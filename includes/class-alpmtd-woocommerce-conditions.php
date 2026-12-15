<?php
/**
 * WooCommerce + language Theme Builder conditions.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers compound WooCommerce context + language conditions for Divi.
 */
final class ALPMTD_WooCommerce_Conditions {

	/**
	 * Condition group key.
	 */
	const GROUP_ID = 'alpmtd_woocommerce_languages';

	/**
	 * Compound WooCommerce conditions should outrank broad language-only rules,
	 * while staying below Divi's most specific page/term assignments.
	 */
	const CONDITION_PRIORITY = 79;

	/**
	 * Language provider manager.
	 *
	 * @var ALPMTD_Provider_Manager
	 */
	private static $provider_manager;

	/**
	 * Sets up Divi hooks.
	 *
	 * @param ALPMTD_Provider_Manager $provider_manager Provider manager.
	 */
	public function __construct( ALPMTD_Provider_Manager $provider_manager ) {
		self::$provider_manager = $provider_manager;

		add_filter( 'et_theme_builder_template_settings_options', array( $this, 'register_woocommerce_language_conditions' ), 25 );
	}

	/**
	 * Adds compound WooCommerce context + language choices to Theme Builder.
	 *
	 * These are intentionally single conditions, for example "Cart — English".
	 * Divi's assignment UI does not express an AND relationship between separate
	 * "Cart" and "Language" conditions, so the compound rule performs both checks.
	 *
	 * @param array $options Existing Theme Builder condition options.
	 * @return array
	 */
	public function register_woocommerce_language_conditions( $options ) {
		if ( ! is_array( $options ) || ! self::is_woocommerce_available() ) {
			return $options;
		}

		$provider = self::$provider_manager ? self::$provider_manager->get_active_provider() : null;
		if ( ! $provider ) {
			return $options;
		}

		$languages = $provider->get_languages();
		if ( empty( $languages ) ) {
			return $options;
		}

		$contexts    = self::get_contexts();
		$settings    = array();
		$provider_id = sanitize_key( $provider->get_id() );

		foreach ( $contexts as $context_id => $context_label ) {
			foreach ( $languages as $language ) {
				if ( empty( $language['slug'] ) || empty( $language['name'] ) ) {
					continue;
				}

				$slug = sanitize_key( $language['slug'] );
				if ( '' === $slug ) {
					continue;
				}

				/* translators: 1: WooCommerce page/context name, 2: language name. */
				$label = sprintf( __( '%1$s — %2$s', 'alp-multilingual-templates-for-divi' ), $context_label, $language['name'] );

				$settings[] = array(
					'id'       => self::get_condition_id( $context_id, $provider_id, $slug ),
					'label'    => esc_html( $label ),
					'priority' => self::CONDITION_PRIORITY,
					'validate' => array( __CLASS__, 'validate_woocommerce_language_condition' ),
				);
			}
		}

		if ( empty( $settings ) ) {
			return $options;
		}

		/* translators: %s: multilingual provider name, for example Polylang. */
		$group_label = sprintf( __( 'WooCommerce by language (%s)', 'alp-multilingual-templates-for-divi' ), $provider->get_name() );

		$options[ self::GROUP_ID ] = array(
			'label'    => esc_html( $group_label ),
			'settings' => $settings,
		);

		return $options;
	}

	/**
	 * Validates a compound WooCommerce context + language condition.
	 *
	 * Divi splits an ID such as
	 * woocommerce-language:cart:polylang:es on colons before invoking this callback.
	 *
	 * @param string $type      Divi request type.
	 * @param string $subtype   Divi request subtype.
	 * @param int    $object_id Current post/term ID when available.
	 * @param array  $setting   Exploded Divi condition identifier.
	 * @return bool
	 */
	public static function validate_woocommerce_language_condition( $type, $subtype, $object_id, $setting ) {
		if ( ! is_array( $setting ) || empty( $setting[1] ) || empty( $setting[2] ) || empty( $setting[3] ) ) {
			return false;
		}

		$context       = sanitize_key( $setting[1] );
		$provider_id   = sanitize_key( $setting[2] );
		$expected_slug = sanitize_key( $setting[3] );

		if ( '' === $context || '' === $provider_id || '' === $expected_slug || ! self::$provider_manager ) {
			return false;
		}

		if ( ! self::matches_woocommerce_context( $context, $type, $subtype, (int) $object_id ) ) {
			return false;
		}

		$provider = self::$provider_manager->get_provider( $provider_id );
		if ( ! $provider || ! $provider->is_available() ) {
			return false;
		}

		$current_slug = $provider->get_request_language( $type, $subtype, absint( $object_id ) );

		return '' !== $current_slug && sanitize_key( $current_slug ) === $expected_slug;
	}


	/**
	 * Returns supported WooCommerce contexts.
	 *
	 * @return array<string, string>
	 */
	public static function get_contexts() {
		return array(
			'cart'     => __( 'Cart', 'alp-multilingual-templates-for-divi' ),
			'checkout' => __( 'Checkout', 'alp-multilingual-templates-for-divi' ),
			'shop'     => __( 'Shop', 'alp-multilingual-templates-for-divi' ),
			'account'  => __( 'My Account', 'alp-multilingual-templates-for-divi' ),
		);
	}

	/**
	 * Builds a stable compound condition identifier.
	 *
	 * @param string $context_id  WooCommerce context.
	 * @param string $provider_id Provider identifier.
	 * @param string $language    Language slug.
	 * @return string
	 */
	public static function get_condition_id( $context_id, $provider_id, $language ) {
		$context_id  = sanitize_key( $context_id );
		$provider_id = sanitize_key( $provider_id );
		$language    = sanitize_key( $language );

		if ( '' === $context_id || '' === $provider_id || '' === $language ) {
			return '';
		}

		return 'woocommerce-language:' . $context_id . ':' . $provider_id . ':' . $language;
	}

	/**
	 * Whether WooCommerce APIs needed by the conditions are available.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_available() {
		return class_exists( 'WooCommerce' ) || function_exists( 'WC' ) || function_exists( 'wc_get_page_id' );
	}

	/**
	 * Match only the typed Divi request, not a coincident numeric term ID.
	 *
	 * @param string $context WooCommerce context.
	 * @param string $type Divi request type.
	 * @param string $subtype Divi request subtype.
	 * @param int    $object_id Divi object ID.
	 * @return bool
	 */
	private static function matches_woocommerce_context( $context, $type, $subtype, $object_id ) {
		$type    = sanitize_key( $type );
		$subtype = sanitize_key( $subtype );
		if ( 'shop' === $context && 'archive' === $type && 'product' === $subtype ) {
			return function_exists( 'is_shop' ) && is_shop();
		}
		if ( ! ( 'singular' === $type && 'page' === $subtype ) && 'front_page' !== $type ) {
			return false;
		}
		$queried = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		$current = $queried instanceof WP_Post && 'page' === $queried->post_type ? (int) $queried->ID : 0;
		$id      = $object_id > 0 ? $object_id : $current;
		if ( $id < 1 || 'page' !== get_post_type( $id ) ) {
			return false;
		}
		$contexts = array(
			'cart'     => array( 'cart', 'is_cart' ),
			'checkout' => array( 'checkout', 'is_checkout' ),
			'shop'     => array( 'shop', 'is_shop' ),
			'account'  => array( 'myaccount', 'is_account_page' ),
		);
		if ( ! isset( $contexts[ $context ] ) ) {
			return false;
		}
		list( $page_key, $predicate ) = $contexts[ $context ];
		// Conditional tags describe the main query, not another post's preview.
		if ( $current === $id && function_exists( $predicate ) && $predicate() ) {
			return true;
		}
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}
		$page_id = (int) wc_get_page_id( $page_key );
		return $page_id > 0 && $page_id === $id;
	}
}
