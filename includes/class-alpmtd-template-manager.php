<?php
/**
 * Template Translation Manager for Divi Theme Builder variants.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads ALP Multilingual Templates-managed Theme Builder language slots and duplicates a default-language
 * slot into another language without altering multilingual-plugin translation data.
 */
final class ALPMTD_Template_Manager {

	/**
	 * Provider manager.
	 *
	 * @var ALPMTD_Provider_Manager
	 */
	private $provider_manager;

	/**
	 * Per-request cache of live Theme Builder templates.
	 *
	 * @var array<int, array>|null
	 */
	private $templates_cache = null;

	/**
	 * IDs returned by Divi during this copy, keyed by post ID.
	 *
	 * @var array<int, string>
	 */
	private array $created_posts = array();

	/**
	 * Persisted source layout snapshots, keyed by copied layout ID.
	 *
	 * @var array<int, array>
	 */
	private array $layout_expectations = array();

	/**
	 * Constructor.
	 *
	 * @param ALPMTD_Provider_Manager $provider_manager Provider manager.
	 */
	public function __construct( ALPMTD_Provider_Manager $provider_manager ) {
		$this->provider_manager = $provider_manager;
	}

	/**
	 * Whether the guarded Divi APIs needed by the manager are available.
	 *
	 * @return bool
	 */
	public function is_available() {
		return function_exists( 'et_theme_builder_get_theme_builder_templates' )
			&& function_exists( 'et_theme_builder_get_theme_builder_post_id' )
			&& function_exists( 'et_theme_builder_store_template' )
			&& function_exists( 'et_theme_builder_insert_layout' )
			&& function_exists( 'et_core_get_post_builder_meta' )
			&& defined( 'ET_THEME_BUILDER_TEMPLATE_POST_TYPE' )
			&& defined( 'ET_THEME_BUILDER_HEADER_LAYOUT_POST_TYPE' )
			&& defined( 'ET_THEME_BUILDER_BODY_LAYOUT_POST_TYPE' )
			&& defined( 'ET_THEME_BUILDER_FOOTER_LAYOUT_POST_TYPE' );
	}

	/**
	 * Checks for a Divi draft that could hide or overwrite a new live variant.
	 *
	 * @return bool
	 */
	public function has_pending_draft(): bool {
		return 0 !== ALPMTD_Write_Guard::builder_id( false );
	}

	/**
	 * Returns the configured default language slug.
	 *
	 * The base provider contract remains unchanged for third-party adapters. Built-in
	 * providers expose get_default_language() as an optional capability.
	 *
	 * @return string
	 */
	public function get_default_language_slug() {
		$provider = $this->provider_manager->get_active_provider();
		if ( ! $provider ) {
			return '';
		}

		if ( method_exists( $provider, 'get_default_language' ) ) {
			$default = sanitize_key( (string) $provider->get_default_language() );
			if ( '' !== $default && $this->language_exists( $default ) ) {
				return $default;
			}
		}

		$languages = $provider->get_languages();

		return ! empty( $languages[0]['slug'] ) ? sanitize_key( $languages[0]['slug'] ) : '';
	}

	/**
	 * Returns manager scopes grouped for display.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function get_scopes() {
		$scopes = array(
			'language' => array(
				'label'       => __( 'Language shell', 'alp-multilingual-templates-for-divi' ),
				'group'       => __( 'Global language areas', 'alp-multilingual-templates-for-divi' ),
				'description' => __( 'Language-wide Header, Footer or Body templates.', 'alp-multilingual-templates-for-divi' ),
				'type'        => 'language',
				'context'     => '',
			),
		);

		foreach ( ALPMTD_Content_Conditions::get_contexts() as $context => $label ) {
			$context     = (string) $context; // PHP normalizes numeric array keys, including 404.
			$description = __( 'A specific Divi Theme Builder context combined with language.', 'alp-multilingual-templates-for-divi' );
			if ( 'pages' === $context ) {
				$label       = __( 'All Pages (optional)', 'alp-multilingual-templates-for-divi' );
				$description = __( 'Optional broad scope: use only when one Divi Body template should apply to all WordPress pages in that language.', 'alp-multilingual-templates-for-divi' );
			} elseif ( 'products' === $context ) {
				$label       = __( 'All Products (optional)', 'alp-multilingual-templates-for-divi' );
				$description = __( 'Optional broad scope for single product pages. It is not the WooCommerce Shop archive.', 'alp-multilingual-templates-for-divi' );
			}

			$scopes[ 'content_' . $context ] = array(
				'label'       => $label,
				'group'       => __( 'Content templates', 'alp-multilingual-templates-for-divi' ),
				'description' => $description,
				'type'        => 'content',
				'context'     => $context,
			);
		}

		if ( ALPMTD_WooCommerce_Conditions::is_woocommerce_available() ) {
			foreach ( ALPMTD_WooCommerce_Conditions::get_contexts() as $context => $label ) {
				$scopes[ 'woocommerce_' . $context ] = array(
					'label'       => $label,
					'group'       => __( 'WooCommerce templates', 'alp-multilingual-templates-for-divi' ),
					'description' => __( 'WooCommerce special page combined with language.', 'alp-multilingual-templates-for-divi' ),
					'type'        => 'woocommerce',
					'context'     => $context,
				);
			}
		}

		return $scopes;
	}

	/**
	 * Returns live Theme Builder templates assigned to a manager slot.
	 *
	 * @param string $scope_key     Manager scope key.
	 * @param string $language_slug Language slug.
	 * @return array<int, array>
	 */
	public function get_templates_for_slot( $scope_key, $language_slug ) {
		if ( ! $this->is_available() ) {
			return array();
		}

		$condition_id = $this->get_condition_id( $scope_key, $language_slug );
		if ( '' === $condition_id ) {
			return array();
		}

		$templates = $this->get_live_templates();

		$matches = array();
		foreach ( $templates as $template ) {
			if ( ! is_array( $template ) || empty( $template['use_on'] ) || ! is_array( $template['use_on'] ) ) {
				continue;
			}

			if ( in_array( $condition_id, $template['use_on'], true ) ) {
				$matches[] = $template;
			}
		}

		return $matches;
	}

	/**
	 * Classifies an existing slot without treating disabled templates as absent.
	 *
	 * @param array $templates Matching templates, including disabled templates.
	 * @return string
	 */
	public function get_slot_availability( $templates ) {
		if ( empty( $templates ) ) {
			return 'empty';
		}

		$enabled = count(
			array_filter(
				$templates,
				static function ( $template ) {
					return ! empty( $template['enabled'] );
				}
			)
		);

		if ( 0 === $enabled ) {
			return 'disabled';
		}

		return count( $templates ) === $enabled ? 'ready' : 'partial';
	}

	/**
	 * Duplicates all default-language templates in a scope to a target language.
	 *
	 * Existing target slots are never overwritten.
	 *
	 * @param string   $scope_key             Manager scope key.
	 * @param string   $target_language_slug  Target language slug.
	 * @param int|null $expected_source_count Confirmed source count, if provided.
	 * @return array<int, int>|WP_Error New template IDs or error.
	 */
	public function duplicate_scope_to_language( $scope_key, $target_language_slug, $expected_source_count = null ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'alpmtd_divi_api_unavailable', __( 'The required Divi Theme Builder APIs are not available.', 'alp-multilingual-templates-for-divi' ) );
		}
		if ( ! ALPMTD_Write_Guard::acquire() ) {
			return new WP_Error( 'alpmtd_collection_busy', __( 'Theme Builder is being updated by another request. Please try again.', 'alp-multilingual-templates-for-divi' ) );
		}
		try {
			if ( null === ALPMTD_Write_Guard::verified_live_ids() ) {
				return new WP_Error( 'alpmtd_collection_busy', __( 'The Theme Builder collection could not be verified. Refresh and try again.', 'alp-multilingual-templates-for-divi' ) );
			}
			$this->templates_cache     = null;
			$this->created_posts       = array();
			$this->layout_expectations = array();
			$result                    = $this->duplicate_locked( $scope_key, $target_language_slug, $expected_source_count );
			if ( is_wp_error( $result ) && 'alpmtd_recovery_required' !== $result->get_error_code() && ( ! $this->rollback_created_posts() || ! ALPMTD_Write_Guard::finish_copy( false ) ) ) {
				return new WP_Error( 'alpmtd_recovery_required', __( 'An interrupted or incomplete copy needs administrator recovery. No further collection writes are allowed.', 'alp-multilingual-templates-for-divi' ) );
			}
			return $result;
		} finally {
			ALPMTD_Write_Guard::release();
		}
	}

	/**
	 * Perform the original duplication while the collection lock is held.
	 *
	 * @param string   $scope_key Manager scope.
	 * @param string   $target_language_slug Target language.
	 * @param int|null $expected_source_count Confirmed number of source templates.
	 * @return array|WP_Error
	 */
	private function duplicate_locked( $scope_key, $target_language_slug, $expected_source_count ) {
		$scope_key            = sanitize_key( $scope_key );
		$target_language_slug = sanitize_key( $target_language_slug );

		if ( ! $this->is_available() ) {
			return new WP_Error( 'alpmtd_divi_api_unavailable', __( 'The required Divi Theme Builder APIs are not available.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( $this->has_pending_draft() ) {
			return new WP_Error( 'alpmtd_pending_draft', __( 'Save or discard the existing Theme Builder draft first.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( ! isset( $this->get_scopes()[ $scope_key ] ) || ! $this->language_exists( $target_language_slug ) ) {
			return new WP_Error( 'alpmtd_invalid_slot', __( 'The selected language template slot is not valid.', 'alp-multilingual-templates-for-divi' ) );
		}

		$default_language = $this->get_default_language_slug();
		if ( '' === $default_language || $default_language === $target_language_slug ) {
			return new WP_Error( 'alpmtd_invalid_target_language', __( 'Choose a non-default language to create a translated variant.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( ! $this->verify_live_templates() ) {
			return new WP_Error( 'alpmtd_collection_busy', __( 'The Theme Builder collection could not be verified. Refresh and try again.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( ! empty( $this->get_templates_for_slot( $scope_key, $target_language_slug ) ) ) {
			return new WP_Error( 'alpmtd_target_exists', __( 'That language slot already contains a template. Nothing was overwritten.', 'alp-multilingual-templates-for-divi' ) );
		}

		$source_templates = $this->get_templates_for_slot( $scope_key, $default_language );
		if ( null !== $expected_source_count && count( $source_templates ) !== (int) $expected_source_count ) {
			return new WP_Error( 'alpmtd_configuration_changed', __( 'The source templates changed. Refresh and confirm the new count.', 'alp-multilingual-templates-for-divi' ) );
		}
		if ( empty( $source_templates ) ) {
			return new WP_Error( 'alpmtd_source_missing', __( 'Create or assign the default-language template first, then duplicate it.', 'alp-multilingual-templates-for-divi' ) );
		}

		$target_condition = $this->get_condition_id( $scope_key, $target_language_slug );
		$theme_builder_id = ALPMTD_Write_Guard::builder_id( true );
		if ( null === $theme_builder_id || $theme_builder_id < 1 || '' === $target_condition ) {
			return new WP_Error( 'alpmtd_theme_builder_missing', __( 'Divi Theme Builder could not be prepared for the new language variant.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( ! ALPMTD_Write_Guard::begin_copy( $theme_builder_id, $scope_key, $target_language_slug ) ) {
			return new WP_Error( 'alpmtd_recovery_required', __( 'The copy could not be safely prepared. No further collection writes are allowed while an incomplete intent exists.', 'alp-multilingual-templates-for-divi' ) );
		}

		$source_name      = $this->get_language_name( $default_language );
		$target_name      = $this->get_language_name( $target_language_slug );
		$default_template = $this->get_default_website_template();
		$source_shells    = 'language' === $scope_key ? array() : $this->get_templates_for_slot( 'language', $default_language );
		$new_ids          = array();
		$payloads         = array();

		foreach ( $source_templates as $source_template ) {
			$duplicate = $this->build_duplicate_template_payload(
				$source_template,
				$scope_key,
				$target_condition,
				$source_name,
				$target_name,
				$default_template,
				$source_shells
			);

			if ( is_wp_error( $duplicate ) ) {
				return $duplicate;
			}

			$payloads[] = $duplicate['payload'];
		}

		if ( $this->has_pending_draft() ) {
			return new WP_Error( 'alpmtd_pending_draft', __( 'Save or discard the existing Theme Builder draft first.', 'alp-multilingual-templates-for-divi' ) );
		}

		$this->templates_cache = null;
		if ( ! ALPMTD_Write_Guard::owns_copy() || ! $this->verify_live_templates() || ALPMTD_Write_Guard::builder_id( true ) !== $theme_builder_id || ! empty( $this->get_templates_for_slot( $scope_key, $target_language_slug ) ) ) {
			return new WP_Error( 'alpmtd_configuration_changed', __( 'The Theme Builder configuration changed during duplication. Refresh and try again.', 'alp-multilingual-templates-for-divi' ) );
		}

		foreach ( $payloads as $new_template ) {
			if ( ! ALPMTD_Write_Guard::owns_copy() ) {
				return new WP_Error( 'alpmtd_recovery_required', __( 'The copy reservation could not be verified.', 'alp-multilingual-templates-for-divi' ) );
			}
			add_filter( 'wp_insert_post_data', array( 'ALPMTD_Write_Guard', 'mark_copy_post' ), PHP_INT_MAX, 2 );
			try {
				$new_id = et_theme_builder_store_template( $theme_builder_id, $new_template, false );
			} finally {
				remove_filter( 'wp_insert_post_data', array( 'ALPMTD_Write_Guard', 'mark_copy_post' ), PHP_INT_MAX );
			}
			if ( ! is_numeric( $new_id ) || (int) $new_id < 1 ) {
				return new WP_Error( 'alpmtd_template_create_failed', __( 'Divi could not save the duplicated Theme Builder template.', 'alp-multilingual-templates-for-divi' ) );
			}

			$new_id                         = (int) $new_id;
			$new_ids[]                      = $new_id;
			$this->created_posts[ $new_id ] = ET_THEME_BUILDER_TEMPLATE_POST_TYPE;
			clean_post_cache( $new_id );

			// Some Divi 5 versions store the template without appending it to
			// the live Theme Builder set. Preserve every existing association.
			// WordPress returns scalar post meta as strings, so compare IDs as integers.
			$linked_ids = array_map( 'absint', get_post_meta( $theme_builder_id, '_et_template', false ) );
			if ( ET_THEME_BUILDER_TEMPLATE_POST_TYPE === get_post_type( $new_id ) && 'publish' === get_post_status( $new_id ) && ! in_array( $new_id, $linked_ids, true ) ) {
				add_post_meta( $theme_builder_id, '_et_template', $new_id );
			}
		}

		clean_post_cache( $theme_builder_id );
		$this->templates_cache = null;

		// A numeric post ID alone is not proof that Divi registered the template.
		if ( ! $this->verify_live_templates() ) {
			return new WP_Error( 'alpmtd_registration_failed', __( 'Divi could not confirm the saved language variant.', 'alp-multilingual-templates-for-divi' ) );
		}
		$registered = array();
		foreach ( $this->get_templates_for_slot( $scope_key, $target_language_slug ) as $template ) {
			if ( isset( $template['id'] ) ) {
				$registered[ absint( $template['id'] ) ] = $template;
			}
		}
		$verification_error = '';
		foreach ( $new_ids as $index => $new_id ) {
			if ( ! in_array( $new_id, array_map( 'absint', get_post_meta( $theme_builder_id, '_et_template', false ) ), true ) ) {
				$verification_error = 'alpmtd_membership_failed';
				break;
			}
			if ( ! isset( $registered[ $new_id ] ) || 'publish' !== get_post_status( $new_id ) || ET_THEME_BUILDER_TEMPLATE_POST_TYPE !== get_post_type( $new_id ) ) {
				$verification_error = 'alpmtd_registration_failed';
				break;
			}
			$expected_template = $payloads[ $index ];
			$actual_template   = $registered[ $new_id ];
			if ( ! empty( $actual_template['enabled'] ) !== (bool) $expected_template['enabled'] || ! empty( $actual_template['default'] ) || array_values( $expected_template['use_on'] ) !== array_values( $actual_template['use_on'] ?? array() ) || array_values( $expected_template['exclude_from'] ) !== array_values( $actual_template['exclude_from'] ?? array() ) ) {
				$verification_error = 'alpmtd_registration_failed';
				break;
			}
			foreach ( $payloads[ $index ]['layouts'] as $area => $expected ) {
				$actual = $registered[ $new_id ]['layouts'][ $area ] ?? array();
				if ( ! isset( $actual['id'], $actual['enabled'] ) || (int) $actual['id'] !== (int) $expected['id'] || (bool) $actual['enabled'] !== (bool) $expected['enabled'] ) {
					$verification_error = 'alpmtd_layout_readback_failed';
					break 2;
				}
			}
		}
		if ( '' === $verification_error && ! $this->verify_copied_layouts() ) {
			$verification_error = 'alpmtd_layout_integrity_failed';
		}
		if ( '' === $verification_error && ! ALPMTD_Write_Guard::record_copy( $new_ids ) ) {
			$verification_error = 'alpmtd_revision_failed';
		}
		if ( '' !== $verification_error ) {
			clean_post_cache( $theme_builder_id );
			$this->templates_cache = null;
			return new WP_Error( $verification_error, __( 'Divi could not confirm the saved language variant.', 'alp-multilingual-templates-for-divi' ) );
		}

		if ( ! ALPMTD_Write_Guard::finish_copy( true ) ) {
			return new WP_Error( 'alpmtd_recovery_required', __( 'The saved copy needs administrator recovery before further Theme Builder writes.', 'alp-multilingual-templates-for-divi' ) );
		}

		/**
		 * Fires after ALP Multilingual Templates creates a Theme Builder language variant.
		 *
		 * @param array<int, int> $new_ids        New Theme Builder template IDs.
		 * @param string          $scope_key      Manager scope key.
		 * @param string          $target_language Target language slug.
		 */
		do_action( 'alpmtd_after_duplicate_language_templates', $new_ids, $scope_key, $target_language_slug );

		return $new_ids;
	}

	/**
	 * Builds the edit URL for a Theme Builder area layout.
	 *
	 * @param int $layout_id Layout post ID.
	 * @return string
	 */
	public function get_layout_edit_url( $layout_id ) {
		$layout_id = absint( $layout_id );
		if ( $layout_id < 1 || ! get_post( $layout_id ) ) {
			return '';
		}

		if ( function_exists( 'et_fb_get_builder_url' ) ) {
			$url = et_fb_get_builder_url( get_permalink( $layout_id ) );
			if ( is_string( $url ) && '' !== $url ) {
				$url = add_query_arg( 'et_tb', '1', $url );
				return set_url_scheme( $url, is_ssl() ? 'https' : 'http' );
			}
		}

		return get_edit_post_link( $layout_id, 'raw' );
	}

	/**
	 * Returns the exact ALP Multilingual Templates condition ID for a manager slot.
	 *
	 * @param string $scope_key     Manager scope key.
	 * @param string $language_slug Language slug.
	 * @return string
	 */
	public function get_condition_id( $scope_key, $language_slug ) {
		$provider = $this->provider_manager->get_active_provider();
		if ( ! $provider ) {
			return '';
		}

		$provider_id = sanitize_key( $provider->get_id() );
		$language    = sanitize_key( $language_slug );
		$scopes      = $this->get_scopes();
		$scope_key   = sanitize_key( $scope_key );

		if ( '' === $provider_id || '' === $language || ! isset( $scopes[ $scope_key ] ) ) {
			return '';
		}

		$scope = $scopes[ $scope_key ];

		if ( 'language' === $scope['type'] ) {
			return 'language:' . $provider_id . ':' . $language;
		}

		if ( 'content' === $scope['type'] ) {
			return ALPMTD_Content_Conditions::get_condition_id( $scope['context'], $provider_id, $language );
		}

		if ( 'woocommerce' === $scope['type'] ) {
			return ALPMTD_WooCommerce_Conditions::get_condition_id( $scope['context'], $provider_id, $language );
		}

		return '';
	}

	/**
	 * Builds a duplicate template payload for Divi's store helper.
	 *
	 * @param array  $source_template  Source template data.
	 * @param string $scope_key        Manager scope key.
	 * @param string $target_condition Target ALP Multilingual Templates condition.
	 * @param string $source_name      Source language name.
	 * @param string $target_name      Target language name.
	 * @param array  $default_template Default Website Template.
	 * @param array  $source_shells    Source-language shell templates.
	 * @return array{payload: array}|WP_Error
	 */
	private function build_duplicate_template_payload( $source_template, $scope_key, $target_condition, $source_name, $target_name, $default_template, $source_shells ) {
		$source_id = ! empty( $source_template['id'] ) ? absint( $source_template['id'] ) : 0;
		if ( $source_id < 1 ) {
			return new WP_Error( 'alpmtd_invalid_source_template', __( 'A source Theme Builder template is invalid.', 'alp-multilingual-templates-for-divi' ) );
		}

		$source_post = get_post( $source_id );
		$title       = $source_post instanceof WP_Post ? $source_post->post_title : '';
		if ( '' === trim( (string) $title ) ) {
			$title = __( 'Theme Builder Template', 'alp-multilingual-templates-for-divi' );
		}

		$title = $this->build_language_variant_title( $title, $source_name, $target_name );

		$payload = array(
			'id'                  => 0,
			'title'               => sanitize_text_field( $title ),
			'autogenerated_title' => '0',
			'default'             => '0',
			'enabled'             => ! empty( $source_template['enabled'] ) ? '1' : '0',
			'use_on'              => array( $target_condition ),
			'exclude_from'        => $this->sanitize_duplicate_exclusions( isset( $source_template['exclude_from'] ) ? $source_template['exclude_from'] : array() ),
			'layouts'             => array(),
		);

		foreach ( array( 'header', 'body', 'footer' ) as $area ) {
			$source_area = isset( $source_template['layouts'][ $area ] ) && is_array( $source_template['layouts'][ $area ] )
				? $source_template['layouts'][ $area ]
				: array();

			$enabled   = isset( $source_area['enabled'] ) ? (bool) $source_area['enabled'] : true;
			$source_id = isset( $source_area['id'] ) ? absint( $source_area['id'] ) : 0;
			$new_id    = 0;

			if ( $source_id > 0 ) {
				$inherit_area = 'language' !== $scope_key
					&& in_array( $area, array( 'header', 'footer' ), true )
					&& $this->is_inherited_source_area( $source_id, $area, $default_template, $source_shells );

				if ( ! $inherit_area ) {
					$new_id = $this->duplicate_layout( $source_id, $source_name, $target_name );
					if ( is_wp_error( $new_id ) ) {
						return $new_id;
					}
				}
			}

			$payload['layouts'][ $area ] = array(
				'id'      => $new_id,
				'enabled' => $enabled,
			);
		}

		return array(
			'payload' => $payload,
		);
	}

	/**
	 * Roll back only known operation-owned posts, in dependency order.
	 * Keep the durable journal and all remaining records on uncertainty.
	 *
	 * @return bool Whether rollback may be finalized.
	 */
	private function rollback_created_posts(): bool {
		$journal = ALPMTD_Write_Guard::pending_copy();
		if ( false === $journal ) {
			return empty( $this->created_posts );
		}
		if ( ! is_array( $journal ) || ! ALPMTD_Write_Guard::owns_copy() ) {
			return false;
		}
		$marked = ALPMTD_Write_Guard::marked_ids( $journal['token'] );
		if ( null === $marked || array_diff( $marked, array_keys( $this->created_posts ) ) || array_diff( array_keys( $this->created_posts ), $marked ) ) {
			// An ambiguous insert or unexpected hook may have created another post.
			return false;
		}
		$builder   = (int) $journal['builder'];
		$templates = array_keys( array_filter( $this->created_posts, static fn( $type ) => ET_THEME_BUILDER_TEMPLATE_POST_TYPE === $type ) );
		if ( array_intersect( $templates, $journal['baseline'] ) || ! ALPMTD_Write_Guard::prepare_rollback( array_keys( $this->created_posts ) ) ) {
			return false;
		}
		foreach ( $templates as $id ) {
			if ( ! ALPMTD_Write_Guard::owns_copy() ) {
				return false;
			}
			delete_post_meta( $builder, '_et_template', $id );
		}
		// Independently read all collection and area references, including drafts.
		// A false API result can mean either a failed write or a committed retry.
		foreach ( $templates as $id ) {
			if ( ! $this->is_unreferenced( $id ) ) {
				return false;
			}
		}
		foreach ( $templates as $id ) {
			if ( ! $this->delete_unreferenced_copy( $id ) ) {
				return false;
			}
		}
		foreach ( array_diff( array_keys( $this->created_posts ), $templates ) as $id ) {
			if ( ! $this->delete_unreferenced_copy( $id ) ) {
				return false;
			}
		}
		clean_post_cache( $builder );
		$this->templates_cache = null;
		return true;
	}

	/**
	 * Read references from the primary database without post-meta cache.
	 *
	 * @param int $id Candidate post ID.
	 * @return bool True only when no Divi reference exists and the read succeeds.
	 */
	private function is_unreferenced( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached or failed read must never authorize destructive rollback.
		$references = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE meta_key IN ('_et_template','_et_header_layout_id','_et_body_layout_id','_et_footer_layout_id') AND meta_value = %s LIMIT 1", $wpdb->postmeta, (string) $id ) );
		return empty( $wpdb->last_error ) && array() === $references;
	}

	/**
	 * Delete a known, unreferenced copy and confirm absence from the primary.
	 *
	 * @param int $id Candidate post ID.
	 * @return bool
	 */
	private function delete_unreferenced_copy( int $id ): bool {
		global $wpdb;
		if ( ! ALPMTD_Write_Guard::owns_copy() || ! $this->is_unreferenced( $id ) || false !== ALPMTD_Write_Guard::has_copy_dependents( $id ) ) {
			return false;
		}
		$journal = ALPMTD_Write_Guard::pending_copy();
		$marked  = is_array( $journal ) ? ALPMTD_Write_Guard::marked_ids( $journal['token'] ) : null;
		if ( null === $marked || ! in_array( $id, $marked, true ) ) {
			return false;
		}
		if ( ! $this->clear_copy_terms( $id ) || ! ALPMTD_Write_Guard::owns_copy() || ! $this->is_unreferenced( $id ) || false !== ALPMTD_Write_Guard::has_copy_dependents( $id ) ) {
			return false;
		}
		wp_delete_post( $id, true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify deletion independently before deleting dependent layouts.
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d', $wpdb->posts, $id ) );
		return empty( $wpdb->last_error ) && null === $remaining && false === ALPMTD_Write_Guard::has_residual_data( $id );
	}

	/**
	 * Remove only the operation-owned post's actual taxonomy relationships.
	 * Divi can attach layout_type even when it is not registered for this CPT;
	 * wp_delete_post() only enumerates taxonomies registered for its post type.
	 * Verify the relationship read and cleanup before removing its parent.
	 *
	 * @param int $id Operation-owned and unreferenced post ID.
	 * @return bool
	 */
	private function clear_copy_terms( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect actual relationships, including taxonomies not associated with the CPT.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT tt.term_id, tt.taxonomy FROM %i AS tr LEFT JOIN %i AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tr.object_id = %d', $wpdb->term_relationships, $wpdb->term_taxonomy, $id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return false;
		}
		$terms = array();
		foreach ( $rows as $row ) {
			$taxonomy = $row['taxonomy'] ?? '';
			$term_id  = absint( $row['term_id'] ?? 0 );
			if ( ! is_string( $taxonomy ) || '' === $taxonomy || ! $term_id || ! taxonomy_exists( $taxonomy ) ) {
				return false;
			}
			$terms[ $taxonomy ][] = $term_id;
		}
		foreach ( $terms as $taxonomy => $ids ) {
			if ( ! ALPMTD_Write_Guard::owns_copy() || ! $this->is_unreferenced( $id ) ) {
				return false;
			}
			// Keep native term count updates and cache invalidation. Never delete terms themselves.
			wp_remove_object_terms( $id, $ids, $taxonomy );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not delete the parent until every relationship is confirmed absent.
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT object_id FROM %i WHERE object_id = %d LIMIT 1', $wpdb->term_relationships, $id ) );
		return empty( $wpdb->last_error ) && null === $remaining;
	}

	/**
	 * Read layout content and native builder metadata directly from storage.
	 * The key selection follows et_core_get_post_builder_meta (excludes A/B data).
	 * Raw values preserve serialization and repeated metadata rows for readback.
	 *
	 * @param int $id Layout post ID.
	 * @return array|null Snapshot or null on read failure.
	 */
	private function layout_snapshot( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify actual persisted layout data, not potentially stale metadata caches.
		$post = $wpdb->get_row( $wpdb->prepare( 'SELECT post_type, post_status, post_content FROM %i WHERE ID = %d', $wpdb->posts, $id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $post ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read raw values and multiplicity from the primary database.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE post_id = %d ORDER BY meta_id', $wpdb->postmeta, $id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return null;
		}
		$meta = array();
		foreach ( $rows as $row ) {
			$key = $row['meta_key'];
			if ( ( str_starts_with( $key, '_et_pb_' ) || str_starts_with( $key, '_et_builder_' ) ) && ! str_starts_with( $key, '_et_pb_ab_' ) ) {
				$meta[ $key ][] = $row['meta_value'];
			}
		}
		return array(
			'post' => $post,
			'meta' => $meta,
		);
	}

	/**
	 * Confirm content and every source builder metadata value and row count.
	 * Divi may seed additional native defaults on a new layout.
	 *
	 * @param int   $id       Copied layout ID.
	 * @param array $expected Source snapshot.
	 * @return bool
	 */
	private function layout_matches( int $id, array $expected ): bool {
		$actual = $this->layout_snapshot( $id );
		if ( null === $actual || $expected['post'] !== $actual['post'] ) {
			return false;
		}
		foreach ( $expected['meta'] as $key => $values ) {
			if ( ( $actual['meta'][ $key ] ?? null ) !== $values ) {
				return false;
			}
		}
		return true;
	}

	/** Confirm every copied layout again before recording the collection revision. */
	private function verify_copied_layouts(): bool {
		foreach ( $this->layout_expectations as $id => $expected ) {
			if ( ! $this->layout_matches( $id, $expected ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Replaces a trailing source-language label without changing a custom base title.
	 *
	 * @param string $title       Original template or layout title.
	 * @param string $source_name Configured source language name.
	 * @param string $target_name Configured target language name.
	 * @return string
	 */
	private function build_language_variant_title( $title, $source_name, $target_name ): string {
		$title       = trim( sanitize_text_field( $title ) );
		$source_name = trim( sanitize_text_field( $source_name ) );
		$target_name = trim( sanitize_text_field( $target_name ) );

		if ( '' !== $source_name ) {
			if ( $title === $source_name ) {
				return $target_name;
			}

			$pattern = '/\s+(?:—|–|-)\s+' . preg_quote( $source_name, '/' ) . '$/u';
			$base    = preg_replace( $pattern, '', $title );
			if ( is_string( $base ) ) {
				$title = trim( $base );
			}
		}

		if ( '' === $title ) {
			return $target_name;
		}

		/* translators: 1: template or layout title, 2: target language name. */
		return sanitize_text_field( sprintf( __( '%1$s — %2$s', 'alp-multilingual-templates-for-divi' ), $title, $target_name ) );
	}

	/**
	 * Duplicates one Divi Theme Builder area layout and its builder metadata.
	 *
	 * @param int    $layout_id   Source layout ID.
	 * @param string $source_name Source language display name.
	 * @param string $target_name Target language display name.
	 * @return int|WP_Error
	 */
	private function duplicate_layout( $layout_id, $source_name, $target_name ) {
		if ( ! ALPMTD_Write_Guard::owns_copy() ) {
			return new WP_Error( 'alpmtd_recovery_required', __( 'The copy reservation could not be verified.', 'alp-multilingual-templates-for-divi' ) );
		}
		$layout_id = absint( $layout_id );
		$layout    = get_post( $layout_id );

		if ( ! $layout instanceof WP_Post ) {
			return new WP_Error( 'alpmtd_source_layout_missing', __( 'A source Theme Builder layout could not be loaded.', 'alp-multilingual-templates-for-divi' ) );
		}

		$expected = $this->layout_snapshot( $layout_id );
		if ( null === $expected ) {
			return new WP_Error( 'alpmtd_layout_integrity_failed', __( 'The source layout could not be verified.', 'alp-multilingual-templates-for-divi' ) );
		}
		$expected['post']['post_status'] = 'publish';

		$title = $this->build_language_variant_title( $layout->post_title, $source_name, $target_name );

		add_filter( 'wp_insert_post_data', array( 'ALPMTD_Write_Guard', 'mark_copy_post' ), PHP_INT_MAX, 2 );
		try {
			$new_id = et_theme_builder_insert_layout(
				array(
					'post_type'    => $layout->post_type,
					'post_status'  => 'publish',
					'post_title'   => sanitize_text_field( $title ),
					'post_content' => wp_slash( $expected['post']['post_content'] ),
				)
			);
		} finally {
			remove_filter( 'wp_insert_post_data', array( 'ALPMTD_Write_Guard', 'mark_copy_post' ), PHP_INT_MAX );
		}

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		if ( ! is_numeric( $new_id ) || (int) $new_id < 1 ) {
			return new WP_Error( 'alpmtd_template_create_failed', __( 'Divi could not copy the source layout.', 'alp-multilingual-templates-for-divi' ) );
		}

		$new_id                         = (int) $new_id;
		$this->created_posts[ $new_id ] = $layout->post_type;
		foreach ( $expected['meta'] as $key => $values ) {
			if ( ! ALPMTD_Write_Guard::owns_copy() ) {
				return new WP_Error( 'alpmtd_recovery_required', __( 'The copy reservation could not be verified.', 'alp-multilingual-templates-for-divi' ) );
			}
			// Preserve serialized values without constructing PHP objects or unslashing their properties.
			if ( array_filter( $values, 'is_serialized' ) ) {
				if ( ! $this->copy_serialized_meta( $new_id, $key, $values ) ) {
					return new WP_Error( 'alpmtd_layout_integrity_failed', __( 'The copied layout content or builder metadata could not be verified.', 'alp-multilingual-templates-for-divi' ) );
				}
				continue;
			}
			// Plain strings use the native metadata API with its usual hooks.
			// Do not collapse repeated rows into one value or double-serialize arrays.
			if ( 1 === count( $values ) ) {
				update_post_meta( $new_id, $key, wp_slash( $values[0] ) );
			} else {
				delete_post_meta( $new_id, $key );
				foreach ( $values as $value ) {
					add_post_meta( $new_id, $key, wp_slash( $value ) );
				}
			}
		}
		clean_post_cache( $new_id );
		if ( ! $this->layout_matches( $new_id, $expected ) ) {
			return new WP_Error( 'alpmtd_layout_integrity_failed', __( 'The copied layout content or builder metadata could not be verified.', 'alp-multilingual-templates-for-divi' ) );
		}
		$this->layout_expectations[ $new_id ] = $expected;

		return (int) $new_id;
	}

	/**
	 * Preserve raw serialized builder metadata on a new, operation-owned layout.
	 * WordPress metadata APIs would deserialize/unslash objects or double serialize
	 * raw strings. Only already-persisted builder keys from layout_snapshot enter here.
	 * Native metadata deletion and final byte-for-byte readback remain mandatory.
	 *
	 * @param int    $id     New layout ID.
	 * @param string $key    Builder metadata key.
	 * @param array  $values Ordered raw database values.
	 * @return bool
	 */
	private function copy_serialized_meta( int $id, string $key, array $values ): bool {
		global $wpdb;
		if ( ! isset( $this->created_posts[ $id ] ) || ! ALPMTD_Write_Guard::owns_copy() ) {
			return false;
		}
		delete_post_meta( $id, $key );
		$empty = $this->layout_snapshot( $id );
		if ( null === $empty || isset( $empty['meta'][ $key ] ) ) {
			return false;
		}
		foreach ( $values as $value ) {
			if ( ! ALPMTD_Write_Guard::owns_copy() ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Copy existing native serialized bytes without object hydration or transformation; verified below.
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $id,
					// These are INSERT data columns, not unindexed query predicates.
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				),
				array( '%d', '%s', '%s' )
			);
		}
		wp_cache_delete( $id, 'post_meta' );
		$actual = $this->layout_snapshot( $id );
		return null !== $actual && ( $actual['meta'][ $key ] ?? null ) === $values;
	}

	/**
	 * Checks whether a source Header/Footer should be inherited instead of copied.
	 *
	 * @param int    $layout_id        Source layout ID.
	 * @param string $area             header or footer.
	 * @param array  $default_template Default Website Template.
	 * @param array  $source_shells    Source language shell templates.
	 * @return bool
	 */
	private function is_inherited_source_area( $layout_id, $area, $default_template, $source_shells ) {
		$layout_id = absint( $layout_id );
		if ( $layout_id < 1 ) {
			return true;
		}

		if ( isset( $default_template['layouts'][ $area ]['id'] ) && absint( $default_template['layouts'][ $area ]['id'] ) === $layout_id ) {
			return true;
		}

		foreach ( $source_shells as $shell ) {
			if ( isset( $shell['layouts'][ $area ]['id'] ) && absint( $shell['layouts'][ $area ]['id'] ) === $layout_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Removes language-routing exclusions from a duplicated template.
	 *
	 * Other explicit Divi exclusions are preserved.
	 *
	 * @param mixed $exclusions Source exclusions.
	 * @return array<int, string>
	 */
	private function sanitize_duplicate_exclusions( $exclusions ) {
		if ( ! is_array( $exclusions ) ) {
			return array();
		}

		$clean = array();
		foreach ( $exclusions as $condition ) {
			$condition = sanitize_text_field( (string) $condition );
			if ( '' === $condition ) {
				continue;
			}

			if ( 0 === strpos( $condition, 'language:' ) || 0 === strpos( $condition, 'content-language:' ) || 0 === strpos( $condition, 'woocommerce-language:' ) ) {
				continue;
			}

			$clean[] = $condition;
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Reject a partial native collection snapshot before it can authorize a copy.
	 *
	 * @return bool
	 */
	private function verify_live_templates(): bool {
		global $wpdb;
		$live = ALPMTD_Write_Guard::verified_live_ids();
		if ( null === $live ) {
			return false;
		}
		foreach ( $live as $id ) {
			wp_cache_delete( $id, 'post_meta' );
		}
		$templates = et_theme_builder_get_theme_builder_templates( true );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $templates ) ) {
			return false;
		}
		$ids = array();
		foreach ( $templates as $template ) {
			if ( ! is_array( $template ) || empty( $template['id'] ) ) {
				return false;
			}
			$ids[] = absint( $template['id'] );
		}
		if ( array_diff( $ids, $live ) || array_diff( $live, $ids ) ) {
			return false;
		}
		$this->templates_cache = $templates;
		return true;
	}

	/**
	 * Returns live Theme Builder templates once per admin request.
	 *
	 * @return array<int, array>
	 */
	private function get_live_templates() {
		if ( null !== $this->templates_cache ) {
			return $this->templates_cache;
		}

		$templates             = et_theme_builder_get_theme_builder_templates( true );
		$this->templates_cache = is_array( $templates ) ? $templates : array();

		return $this->templates_cache;
	}

	/**
	 * Returns the Default Website Template if available.
	 *
	 * @return array
	 */
	private function get_default_website_template() {
		$templates = $this->get_live_templates();

		foreach ( $templates as $template ) {
			if ( is_array( $template ) && ! empty( $template['default'] ) ) {
				return $template;
			}
		}

		return array();
	}

	/**
	 * Whether an active provider language exists.
	 *
	 * @param string $slug Language slug.
	 * @return bool
	 */
	private function language_exists( $slug ) {
		$slug     = sanitize_key( $slug );
		$provider = $this->provider_manager->get_active_provider();
		if ( '' === $slug || ! $provider ) {
			return false;
		}

		foreach ( $provider->get_languages() as $language ) {
			if ( ! empty( $language['slug'] ) && sanitize_key( $language['slug'] ) === $slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns a language display name.
	 *
	 * @param string $slug Language slug.
	 * @return string
	 */
	private function get_language_name( $slug ) {
		$provider = $this->provider_manager->get_active_provider();
		if ( $provider ) {
			foreach ( $provider->get_languages() as $language ) {
				if ( ! empty( $language['slug'] ) && sanitize_key( $language['slug'] ) === sanitize_key( $slug ) ) {
					return ! empty( $language['name'] ) ? sanitize_text_field( $language['name'] ) : strtoupper( sanitize_key( $slug ) );
				}
			}
		}

		return strtoupper( sanitize_key( $slug ) );
	}
}
