<?php
/**
 * Composes language-specific Theme Builder chrome with more specific templates.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a language-specific Header/Footer active when Divi selects a more
 * specific template, such as Cart — English or a single-page exception.
 */
final class ALPMTD_Template_Composer {

	/**
	 * Language provider manager.
	 *
	 * @var ALPMTD_Provider_Manager
	 */
	private $provider_manager;

	/**
	 * Sets up Theme Builder layout composition.
	 *
	 * @param ALPMTD_Provider_Manager $provider_manager Provider manager.
	 */
	public function __construct( ALPMTD_Provider_Manager $provider_manager ) {
		$this->provider_manager = $provider_manager;

		add_filter( 'et_theme_builder_template_layouts', array( $this, 'compose_language_areas' ), 100 );
	}

	/**
	 * Inherits Header/Footer from the matching language template without replacing
	 * a more-specific template's Body or any explicit Header/Footer override.
	 *
	 * Divi resolves one Theme Builder template per request. This composition step
	 * lets a specific template keep its Body while borrowing the language shell.
	 *
	 * @param array $layouts Effective Divi Theme Builder layouts.
	 * @return array
	 */
	public function compose_language_areas( $layouts ) {
		if ( ! is_array( $layouts ) || empty( $layouts ) || is_admin() ) {
			return $layouts;
		}

		if ( ! $this->divi_composition_api_available() ) {
			return $layouts;
		}

		$current_template_id = isset( $layouts[ ET_THEME_BUILDER_TEMPLATE_POST_TYPE ] )
			? absint( $layouts[ ET_THEME_BUILDER_TEMPLATE_POST_TYPE ] )
			: 0;

		$provider = $this->provider_manager->get_active_provider();
		if ( ! $provider ) {
			return $layouts;
		}

		$request = ET_Theme_Builder_Request::from_current();
		if ( ! $request ) {
			return $layouts;
		}

		$language_slug = sanitize_key(
			$provider->get_request_language(
				$request->get_type(),
				$request->get_subtype(),
				absint( $request->get_id() )
			)
		);

		if ( '' === $language_slug ) {
			return $layouts;
		}

		$provider_id = sanitize_key( $provider->get_id() );
		if ( '' === $provider_id ) {
			return $layouts;
		}

		$condition_id = 'language:' . $provider_id . ':' . $language_slug;
		$templates    = et_theme_builder_get_theme_builder_templates( true );

		if ( ! is_array( $templates ) || empty( $templates ) ) {
			return $layouts;
		}

		$language_templates = array_values(
			array_filter(
				$templates,
				static function ( $template ) use ( $condition_id ) {
					return is_array( $template )
						&& ! empty( $template['enabled'] )
						&& ! empty( $template['use_on'] )
						&& is_array( $template['use_on'] )
						&& in_array( $condition_id, $template['use_on'], true );
				}
			)
		);

		if ( empty( $language_templates ) ) {
			return $layouts;
		}

		$settings = et_theme_builder_get_flat_template_settings_options();
		// Divi 5 can pass false instead of the template ID on non-singular
		// requests (404, search, blog and archives). Resolve the same winning
		// template through Divi's request selector rather than guessing by URL.
		if ( $current_template_id < 1 ) {
			$selected            = $request->get_template( $templates, $settings );
			$current_template_id = is_array( $selected ) && ! empty( $selected['id'] ) ? absint( $selected['id'] ) : 0;
			if ( $current_template_id < 1 ) {
				return $layouts;
			}
		}

		$default_template = $this->get_default_template( $templates );

		foreach ( $this->get_composable_layout_types() as $layout_type => $layout_key ) {
			$current_layout = isset( $layouts[ $layout_type ] ) && is_array( $layouts[ $layout_type ] )
				? $layouts[ $layout_type ]
				: array(
					'id'       => 0,
					'enabled'  => true,
					'override' => false,
				);

			if ( $this->has_explicit_area_override( $current_layout, $default_template, $layout_key ) ) {
				continue;
			}

			$area_templates = array_values(
				array_filter(
					$language_templates,
					static function ( $template ) use ( $layout_key ) {
						return isset( $template['layouts'][ $layout_key ] )
							&& is_array( $template['layouts'][ $layout_key ] )
							&& ! empty( $template['layouts'][ $layout_key ]['override'] );
					}
				)
			);

			if ( empty( $area_templates ) ) {
				continue;
			}

			// Resolve the best applicable language source independently for each
			// area. This supports separate Header and Footer templates assigned
			// to the same language while still honoring Divi exclusions/priority.
			$source_template = $request->get_template( $area_templates, $settings );

			if ( empty( $source_template ) || empty( $source_template['id'] ) ) {
				continue;
			}

			if ( absint( $source_template['id'] ) === $current_template_id ) {
				continue;
			}

			$source_layout           = $source_template['layouts'][ $layout_key ];
			$layouts[ $layout_type ] = $source_layout;
		}

		return $layouts;
	}

	/**
	 * Whether the Divi APIs used for safe template composition are available.
	 *
	 * @return bool
	 */
	private function divi_composition_api_available() {
		return class_exists( 'ET_Theme_Builder_Request' )
			&& method_exists( 'ET_Theme_Builder_Request', 'from_current' )
			&& method_exists( 'ET_Theme_Builder_Request', 'get_template' )
			&& function_exists( 'et_theme_builder_get_theme_builder_templates' )
			&& function_exists( 'et_theme_builder_get_flat_template_settings_options' )
			&& defined( 'ET_THEME_BUILDER_TEMPLATE_POST_TYPE' )
			&& defined( 'ET_THEME_BUILDER_HEADER_LAYOUT_POST_TYPE' )
			&& defined( 'ET_THEME_BUILDER_FOOTER_LAYOUT_POST_TYPE' );
	}

	/**
	 * Returns the enabled Default Website Template, when present.
	 *
	 * @param array $templates Theme Builder templates.
	 * @return array
	 */
	private function get_default_template( $templates ) {
		foreach ( $templates as $template ) {
			if ( is_array( $template ) && ! empty( $template['default'] ) && ! empty( $template['enabled'] ) ) {
				return $template;
			}
		}

		return array();
	}

	/**
	 * Maps Divi layout post types to template layout keys.
	 *
	 * Body is intentionally excluded: specific templates always keep their Body.
	 *
	 * @return array<string, string>
	 */
	private function get_composable_layout_types() {
		return array(
			ET_THEME_BUILDER_HEADER_LAYOUT_POST_TYPE => 'header',
			ET_THEME_BUILDER_FOOTER_LAYOUT_POST_TYPE => 'footer',
		);
	}

	/**
	 * Checks whether the winning specific template intentionally owns this area.
	 *
	 * A layout is treated as inherited when it is empty or still points at the
	 * Default Website Template's global layout. An explicitly disabled area or a
	 * different custom layout remains untouched.
	 *
	 * @param array  $current_layout   Current effective area.
	 * @param array  $default_template Default Website Template.
	 * @param string $layout_key       header or footer.
	 * @return bool
	 */
	private function has_explicit_area_override( $current_layout, $default_template, $layout_key ) {
		$current_enabled  = isset( $current_layout['enabled'] ) ? (bool) $current_layout['enabled'] : true;
		$current_override = ! empty( $current_layout['override'] );
		$current_id       = isset( $current_layout['id'] ) ? absint( $current_layout['id'] ) : 0;

		// Disabling an area is an explicit choice and must win over inheritance.
		if ( ! $current_enabled && $current_override ) {
			return true;
		}

		if ( ! $current_override || $current_id < 1 ) {
			return false;
		}

		$default_id = 0;
		if ( isset( $default_template['layouts'][ $layout_key ]['id'] ) ) {
			$default_id = absint( $default_template['layouts'][ $layout_key ]['id'] );
		}

		// Divi can copy the Default Website Template's global area into a new
		// specific template. Treat that shared ID as inherited, not custom.
		if ( $default_id > 0 && $current_id === $default_id ) {
			return false;
		}

		return true;
	}
}
