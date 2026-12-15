<?php
/**
 * Divi Theme Builder language conditions.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers language-aware Divi template conditions.
 */
final class ALPMTD_Divi_Conditions {

	/**
	 * Condition group key.
	 */
	const GROUP_ID = 'alpmtd_languages';

	/**
	 * Language rules should outrank Divi's broad all-pages/posts conditions while
	 * staying below specific term/post rules.
	 */
	const CONDITION_PRIORITY = 75;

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

		add_filter( 'et_theme_builder_template_settings_options', array( $this, 'register_language_conditions' ), 20 );
	}

	/**
	 * Adds active multilingual languages to Divi's Use On / Exclude From picker.
	 *
	 * @param array $options Existing Divi Theme Builder condition options.
	 * @return array
	 */
	public function register_language_conditions( $options ) {
		if ( ! is_array( $options ) ) {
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

		foreach ( $languages as $language ) {
			if ( empty( $language['slug'] ) || empty( $language['name'] ) ) {
				continue;
			}

			$slug = sanitize_key( $language['slug'] );
			if ( '' === $slug ) {
				continue;
			}

			$settings[] = array(
				'id'       => 'language:' . $provider_id . ':' . $slug,
				'label'    => esc_html( $language['name'] ),
				'priority' => self::CONDITION_PRIORITY,
				'validate' => array( __CLASS__, 'validate_language_condition' ),
			);
		}

		if ( empty( $settings ) ) {
			return $options;
		}

		/* translators: %s: multilingual provider name, for example Polylang. */
		$group_label = sprintf( __( 'Languages (%s)', 'alp-multilingual-templates-for-divi' ), $provider->get_name() );

		$options[ self::GROUP_ID ] = array(
			'label'    => esc_html( $group_label ),
			'settings' => $settings,
		);

		return $options;
	}

	/**
	 * Validates a language condition selected inside the Divi Theme Builder.
	 *
	 * Divi splits IDs such as language:polylang:fr on colons before invoking the
	 * callback. Index 1 identifies the provider and index 2 the language slug.
	 *
	 * @param string $type      Divi request type.
	 * @param string $subtype   Divi request subtype.
	 * @param int    $object_id Current post/term ID when available.
	 * @param array  $setting   Exploded Divi condition identifier.
	 * @return bool
	 */
	public static function validate_language_condition( $type, $subtype, $object_id, $setting ) {
		if ( ! is_array( $setting ) || empty( $setting[1] ) || empty( $setting[2] ) ) {
			return false;
		}

		$provider_id   = sanitize_key( $setting[1] );
		$expected_slug = sanitize_key( $setting[2] );

		if ( '' === $provider_id || '' === $expected_slug || ! self::$provider_manager ) {
			return false;
		}

		$provider = self::$provider_manager->get_provider( $provider_id );
		if ( ! $provider || ! $provider->is_available() ) {
			return false;
		}

		$current_slug = $provider->get_request_language( $type, $subtype, absint( $object_id ) );

		return '' !== $current_slug && sanitize_key( $current_slug ) === $expected_slug;
	}
}
