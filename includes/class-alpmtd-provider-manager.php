<?php
/**
 * Language provider manager.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and selects the Polylang language provider.
 */
final class ALPMTD_Provider_Manager {

	/**
	 * Registered providers.
	 *
	 * @var array<string, ALPMTD_Language_Provider_Interface>
	 */
	private $providers = array();

	/**
	 * Registers the built-in Polylang provider.
	 */
	public function __construct() {
		$providers = array(
			new ALPMTD_Polylang_Provider(),
		);

		/**
		 * Filters multilingual providers available to ALP Multilingual Templates for Divi.
		 *
		 * The hook is retained for Polylang extensions implementing
		 * ALPMTD_Language_Provider_Interface. Only the polylang ID is accepted.
		 *
		 * @param array<int, ALPMTD_Language_Provider_Interface> $providers Providers.
		 */
		$providers = apply_filters( 'alpmtd_language_providers', $providers );

		if ( ! is_array( $providers ) ) {
			return;
		}

		foreach ( $providers as $provider ) {
			if ( ! $provider instanceof ALPMTD_Language_Provider_Interface ) {
				continue;
			}

			$provider_id = sanitize_key( $provider->get_id() );
			if ( 'polylang' !== $provider_id ) {
				continue;
			}

			$this->providers[ $provider_id ] = $provider;
		}
	}

	/**
	 * Returns all registered providers.
	 *
	 * @return array<string, ALPMTD_Language_Provider_Interface>
	 */
	public function get_providers() {
		return $this->providers;
	}

	/**
	 * Returns a provider by ID.
	 *
	 * @param string $provider_id Provider identifier.
	 * @return ALPMTD_Language_Provider_Interface|null
	 */
	public function get_provider( $provider_id ) {
		$provider_id = sanitize_key( $provider_id );

		return isset( $this->providers[ $provider_id ] ) ? $this->providers[ $provider_id ] : null;
	}

	/**
	 * Returns the first available provider.
	 *
	 * Only one multilingual routing provider should control a request at a time.
	 *
	 * @return ALPMTD_Language_Provider_Interface|null
	 */
	public function get_active_provider() {
		foreach ( $this->providers as $provider ) {
			if ( $provider->is_available() ) {
				return $provider;
			}
		}

		return null;
	}
}
