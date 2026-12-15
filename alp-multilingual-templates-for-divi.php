<?php
/**
 * Plugin Name:       ALP Multilingual Templates for Divi
 * Plugin URI:        https://alpplugins.com/
 * Description:       Manage language-specific Divi 5 Theme Builder templates for Polylang.
 * Version:           1.0.3
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            ALP Plugins
 * Author URI:        https://alpplugins.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       alp-multilingual-templates-for-divi
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( version_compare( PHP_VERSION, '8.2', '<' ) || version_compare( get_bloginfo( 'version' ), '6.5', '<' ) ) {
	return;
}

define( 'ALPMTD_VERSION', '1.0.3' );
define( 'ALPMTD_FILE', __FILE__ );
define( 'ALPMTD_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALPMTD_URL', plugin_dir_url( __FILE__ ) );

require_once ALPMTD_DIR . 'includes/interface-alpmtd-language-provider.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-polylang-provider.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-provider-manager.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-divi-conditions.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-content-conditions.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-woocommerce-conditions.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-template-composer.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-write-guard.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-template-manager.php';
require_once ALPMTD_DIR . 'includes/class-alpmtd-admin.php';

/**
 * Boots the plugin after other plugins are available.
 *
 * @return void
 */
function alpmtd_bootstrap() {
	$provider_manager = new ALPMTD_Provider_Manager();

	new ALPMTD_Divi_Conditions( $provider_manager );
	new ALPMTD_Content_Conditions( $provider_manager );
	new ALPMTD_WooCommerce_Conditions( $provider_manager );
	new ALPMTD_Template_Composer( $provider_manager );

	if ( is_admin() ) {
		ALPMTD_Write_Guard::register();
		$template_manager = new ALPMTD_Template_Manager( $provider_manager );
		new ALPMTD_Admin( $provider_manager, $template_manager );
	}
}
add_action( 'plugins_loaded', 'alpmtd_bootstrap', 20 );
