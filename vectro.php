<?php
/**
 * Plugin Name:       Vectro: Modular Site Management
 * Plugin URI:        https://wpvectro.com
 * Description:       Modular WordPress site management: security, performance, and maintenance in one lightweight plugin. Disabled modules load zero code.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Wonda Nation Solutions
 * Author URI:        https://wondanation.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vectro
 * Domain Path:       /languages
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Minimum PHP version guard. Shown on the Plugins screen only, dismissible,
// and gone by itself once the site runs a supported PHP version.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error is-dismissible"><p>' .
				esc_html__( 'Vectro requires PHP 7.4 or higher. Please upgrade PHP.', 'vectro' ) .
				'</p></div>';
		}
	);
	return;
}

// Multisite compatibility notice — dismissible, permanent per-user dismissal via user meta.
// Vectro has not been fully tested on Multisite. Warn admins and discourage
// network activation until per-site behaviour of each feature is verified.
// Shown only on Vectro's own page and the Plugins screen, never site-wide.
if ( is_multisite() ) {
	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_vectro', 'plugins' ), true ) ) {
				return;
			}
			if ( get_user_meta( get_current_user_id(), 'vectro_multisite_notice_dismissed', true ) ) {
				return;
			}
			printf(
				'<div class="notice notice-warning is-dismissible vectro-multisite-notice" data-nonce="%s"><p><strong>%s</strong> %s</p></div>',
				esc_attr( wp_create_nonce( 'vectro_dismiss_multisite_notice' ) ),
				esc_html__( 'Vectro Multisite Notice:', 'vectro' ),
				esc_html__( 'Vectro has not been fully tested on Multisite. Activate it per-site only; do not network-activate. Features such as the custom login URL, maintenance mode, and security headers may behave unexpectedly across sites.', 'vectro' )
			);
		}
	);

	add_action(
		'admin_enqueue_scripts',
		function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			if ( get_user_meta( get_current_user_id(), 'vectro_multisite_notice_dismissed', true ) ) {
				return;
			}
			$js = '(function($){'
				. '$(document).on("click",".vectro-multisite-notice .notice-dismiss",function(){'
				. 'var n=$(this).closest(".vectro-multisite-notice").data("nonce");'
				. '$.post(window.ajaxurl,{action:"vectro_dismiss_multisite_notice",_wpnonce:n});'
				. '});'
				. '})(jQuery);';
			wp_add_inline_script( 'jquery', $js );
		}
	);
}

// Core constants.
define( 'VECTRO_VERSION', '1.0.0' );
define( 'VECTRO_FILE', __FILE__ );
define( 'VECTRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'VECTRO_URL', plugin_dir_url( __FILE__ ) );
define( 'VECTRO_BASENAME', plugin_basename( __FILE__ ) );
define( 'VECTRO_MIN_PHP', '7.4' );

// Load core classes in dependency order.
require_once VECTRO_DIR . 'core/class-vectro-settings.php';
require_once VECTRO_DIR . 'core/class-vectro-compat.php';
require_once VECTRO_DIR . 'core/class-vectro-selfguard.php';
require_once VECTRO_DIR . 'core/class-vectro-pro-bridge.php';
require_once VECTRO_DIR . 'core/class-vectro-core.php';

// Conflict detection: refreshes its cached scan when any plugin is activated
// or deactivated. Self-guard: daily integrity check on admin_init.
new Vectro_Compat();
new Vectro_Selfguard();

/**
 * Returns the main Vectro_Core instance.
 *
 * @return Vectro_Core
 */
function vectro() {
	return Vectro_Core::instance();
}

// Boot on plugins_loaded so all plugins are available for compat detection.
add_action(
	'plugins_loaded',
	function () {
		// Boot core (loads active modules).
		vectro();

		// Admin UI.
		if ( is_admin() ) {
			require_once VECTRO_DIR . 'admin/class-vectro-admin.php';
			new Vectro_Admin( vectro() );
		}
	},
	1
);

// Activation / deactivation hooks run before plugins_loaded, so call statically.
register_activation_hook( __FILE__, array( 'Vectro_Core', 'on_activate' ) );
register_deactivation_hook( __FILE__, array( 'Vectro_Core', 'on_deactivate' ) );
