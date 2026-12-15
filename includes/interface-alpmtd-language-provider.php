<?php
/**
 * Language provider contract.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ALPMTD_Language_Provider_Interface {

	/**
	 * Returns the provider identifier used in Divi condition IDs.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Returns the provider display name.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Whether the provider is currently available.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Returns active languages.
	 *
	 * Each language contains slug, name and optional locale/flag_url values.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_languages();

	/**
	 * Resolves the language slug for the current Divi Theme Builder request.
	 *
	 * @param string $type      Divi request type.
	 * @param string $subtype   Divi request subtype.
	 * @param int    $object_id Current object ID when available.
	 * @return string
	 */
	public function get_request_language( $type, $subtype, $object_id );
}
