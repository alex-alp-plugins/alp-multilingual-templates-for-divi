<?php
/**
 * Polylang language provider.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapts Polylang language APIs.
 */
final class ALPMTD_Polylang_Provider implements ALPMTD_Language_Provider_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'polylang';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return 'Polylang';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available() {
		return function_exists( 'pll_languages_list' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_languages() {
		if ( ! $this->is_available() ) {
			return array();
		}

		$languages = pll_languages_list( array( 'fields' => '' ) );
		$results   = array();

		if ( ! is_array( $languages ) ) {
			return $results;
		}

		foreach ( $languages as $language ) {
			if ( ! is_object( $language ) || empty( $language->slug ) || empty( $language->name ) ) {
				continue;
			}

			$results[] = array(
				'slug'     => sanitize_key( $language->slug ),
				'name'     => sanitize_text_field( $language->name ),
				'locale'   => isset( $language->locale ) ? sanitize_text_field( $language->locale ) : '',
				'flag_url' => isset( $language->flag_url ) ? esc_url_raw( $language->flag_url ) : '',
			);
		}

		return $results;
	}

	/**
	 * Returns the configured default language slug.
	 *
	 * @return string
	 */
	public function get_default_language() {
		if ( ! function_exists( 'pll_default_language' ) ) {
			return '';
		}

		$language = pll_default_language( 'slug' );

		return is_string( $language ) ? sanitize_key( $language ) : '';
	}

	/**
	 * Resolve the language for the current Divi request.
	 *
	 * @param string $type Divi request type.
	 * @param string $subtype Divi request subtype.
	 * @param int    $object_id Requested object ID.
	 * @return string
	 */
	public function get_request_language( $type, $subtype, $object_id ) {
		unset( $type, $subtype );

		$object_id = absint( $object_id );
		$queried   = function_exists( 'get_queried_object' ) ? get_queried_object() : null;

		if ( $queried instanceof WP_Post && function_exists( 'pll_get_post_language' ) ) {
			$post_language = pll_get_post_language( $queried->ID );
			if ( is_string( $post_language ) && '' !== $post_language ) {
				return sanitize_key( $post_language );
			}
		}

		if ( $queried instanceof WP_Term && function_exists( 'pll_get_term_language' ) ) {
			$term_language = pll_get_term_language( $queried->term_id );
			if ( is_string( $term_language ) && '' !== $term_language ) {
				return sanitize_key( $term_language );
			}
		}

		if ( $object_id > 0 && function_exists( 'pll_get_post_language' ) ) {
			$post_language = pll_get_post_language( $object_id );
			if ( is_string( $post_language ) && '' !== $post_language ) {
				return sanitize_key( $post_language );
			}
		}

		if ( $object_id > 0 && function_exists( 'pll_get_term_language' ) ) {
			$term_language = pll_get_term_language( $object_id );
			if ( is_string( $term_language ) && '' !== $term_language ) {
				return sanitize_key( $term_language );
			}
		}

		if ( ! function_exists( 'pll_current_language' ) ) {
			return '';
		}

		$current_language = pll_current_language();

		return is_string( $current_language ) ? sanitize_key( $current_language ) : '';
	}
}
