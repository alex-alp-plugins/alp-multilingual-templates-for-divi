<?php
/**
 * Content context + language Theme Builder conditions.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers compound Divi content context + language conditions.
 */
final class ALPMTD_Content_Conditions {

	/**
	 * Condition group key.
	 */
	const GROUP_ID = 'alpmtd_content_languages';

	/**
	 * Compound content conditions outrank the broad language-only condition.
	 */
	const CONDITION_PRIORITY = 78;

	/**
	 * Provider manager.
	 *
	 * @var ALPMTD_Provider_Manager|null
	 */
	private static $provider_manager = null;

	/**
	 * Sets up Divi hooks.
	 *
	 * @param ALPMTD_Provider_Manager $provider_manager Provider manager.
	 */
	public function __construct( ALPMTD_Provider_Manager $provider_manager ) {
		self::$provider_manager = $provider_manager;

		add_filter( 'et_theme_builder_template_settings_options', array( $this, 'register_content_language_conditions' ), 24 );
	}

	/**
	 * Returns supported compound content contexts.
	 *
	 * @return array<int|string, string>
	 */
	public static function get_contexts() {
		$contexts = array(
			'404'    => __( '404 Page', 'alp-multilingual-templates-for-divi' ),
			'search' => __( 'Search Results', 'alp-multilingual-templates-for-divi' ),
			'blog'   => __( 'Blog Archive', 'alp-multilingual-templates-for-divi' ),
			'posts'  => __( 'All Posts', 'alp-multilingual-templates-for-divi' ),
			'pages'  => __( 'All Pages', 'alp-multilingual-templates-for-divi' ),
		);

		if ( post_type_exists( 'product' ) || class_exists( 'WooCommerce' ) || function_exists( 'WC' ) ) {
			$contexts['products'] = __( 'All Products', 'alp-multilingual-templates-for-divi' );
		}

		return $contexts;
	}

	/**
	 * Builds a stable condition identifier.
	 *
	 * @param string $context_id  Context identifier.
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

		return 'content-language:' . $context_id . ':' . $provider_id . ':' . $language;
	}

	/**
	 * Adds compound content context + language choices to Divi Theme Builder.
	 *
	 * @param array $options Existing Theme Builder condition options.
	 * @return array
	 */
	public function register_content_language_conditions( $options ) {
		if ( ! is_array( $options ) || ! self::$provider_manager ) {
			return $options;
		}

		$provider = self::$provider_manager->get_active_provider();
		if ( ! $provider ) {
			return $options;
		}

		$languages = $provider->get_languages();
		if ( empty( $languages ) ) {
			return $options;
		}

		$settings    = array();
		$provider_id = sanitize_key( $provider->get_id() );

		foreach ( self::get_contexts() as $context_id => $context_label ) {
			foreach ( $languages as $language ) {
				if ( empty( $language['slug'] ) || empty( $language['name'] ) ) {
					continue;
				}

				$condition_id = self::get_condition_id( $context_id, $provider_id, $language['slug'] );
				if ( '' === $condition_id ) {
					continue;
				}

				/* translators: 1: content context name, 2: language name. */
				$label = sprintf( __( '%1$s — %2$s', 'alp-multilingual-templates-for-divi' ), $context_label, $language['name'] );

				$settings[] = array(
					'id'       => $condition_id,
					'label'    => esc_html( $label ),
					'priority' => self::CONDITION_PRIORITY,
					'validate' => array( __CLASS__, 'validate_content_language_condition' ),
				);
			}
		}

		if ( empty( $settings ) ) {
			return $options;
		}

		/* translators: %s: multilingual provider name, for example Polylang. */
		$group_label = sprintf( __( 'Content by language (%s)', 'alp-multilingual-templates-for-divi' ), $provider->get_name() );

		$options[ self::GROUP_ID ] = array(
			'label'    => esc_html( $group_label ),
			'settings' => $settings,
		);

		return $options;
	}

	/**
	 * Validates a compound content context + language condition.
	 *
	 * @param string $type      Divi request type.
	 * @param string $subtype   Divi request subtype.
	 * @param int    $object_id Current object ID when available.
	 * @param array  $setting   Exploded Divi condition identifier.
	 * @return bool
	 */
	public static function validate_content_language_condition( $type, $subtype, $object_id, $setting ) {
		if ( ! is_array( $setting ) || empty( $setting[1] ) || empty( $setting[2] ) || empty( $setting[3] ) ) {
			return false;
		}

		$context       = sanitize_key( $setting[1] );
		$provider_id   = sanitize_key( $setting[2] );
		$expected_slug = sanitize_key( $setting[3] );

		if ( '' === $context || '' === $provider_id || '' === $expected_slug || ! self::$provider_manager ) {
			return false;
		}

		if ( ! self::matches_context( $context, $type, $subtype ) ) {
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
	 * Checks the Divi request context.
	 *
	 * @param string $context Context key.
	 * @param string $type    Divi request type.
	 * @param string $subtype Divi request subtype.
	 * @return bool
	 */
	private static function matches_context( $context, $type, $subtype ) {
		$type    = sanitize_key( $type );
		$subtype = sanitize_key( $subtype );

		switch ( $context ) {
			case '404':
				return '404' === $type || ( function_exists( 'is_404' ) && is_404() );

			case 'search':
				return 'search' === $type || ( function_exists( 'is_search' ) && is_search() );

			case 'blog':
				return ( 'archive' === $type && 'post' === $subtype ) || ( function_exists( 'is_home' ) && is_home() );

			case 'posts':
				return 'singular' === $type && 'post' === $subtype;

			case 'pages':
				return 'singular' === $type && 'page' === $subtype;

			case 'products':
				return 'singular' === $type && 'product' === $subtype;
		}

		return false;
	}
}
