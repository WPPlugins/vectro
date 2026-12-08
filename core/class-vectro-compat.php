<?php
/**
 * Vectro Compat: conflict detection and auto-resolution.
 *
 * Scans for popular plugins that overlap with Vectro features.
 * When a conflict is found:
 *   1. The overlapping Vectro feature is auto-disabled.
 *   2. A clean notice explains which plugin is handling it.
 *   3. Advanced users can force-enable via the Compatibility panel.
 *
 * Results cached in transient 'wn_vectro_compat_scan' and refreshed:
 *   - Daily (via expiry)
 *   - On plugin activation / deactivation
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Compat
 */
class Vectro_Compat {

	/**
	 * Transient key for scan results.
	 */
	const TRANSIENT = 'wn_vectro_compat_scan';

	/**
	 * Conflict map: plugin label => array of module/feature pairs it covers.
	 *
	 * Format: 'Plugin Label' => array( 'module/feature', ... )
	 *
	 * @var array
	 */
	private static $conflict_map = array(

		// Security conflicts.
		'Wordfence Security'            => array(
			'detect' => array(
				'class'    => 'wfConfig',
				'function' => '',
				'plugin'   => 'wordfence/wordfence.php',
			),
			'blocks' => array( 'security/limit_login' ),
		),
		'Sucuri Security'               => array(
			'detect' => array(
				'class'    => 'SucuriScan',
				'function' => '',
				'plugin'   => 'sucuri-scanner/sucuri.php',
			),
			'blocks' => array( 'security/security_headers' ),
		),
		'iThemes Security'              => array(
			'detect' => array(
				'class'    => 'ITSEC_Core',
				'function' => '',
				'plugin'   => 'better-wp-security/better-wp-security.php',
			),
			'blocks' => array( 'security/limit_login', 'security/custom_login_url' ),
		),
		'Login Lockdown'                => array(
			'detect' => array(
				'class'    => '',
				'function' => '',
				'plugin'   => 'login-lockdown/loginlockdown.php',
			),
			'blocks' => array( 'security/limit_login' ),
		),
		'Limit Login Attempts Reloaded' => array(
			'detect' => array(
				'class'    => 'LimitLoginAttempts',
				'function' => '',
				'plugin'   => 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php',
			),
			'blocks' => array( 'security/limit_login' ),
		),
		'WPS Hide Login'                => array(
			'detect' => array(
				'class'    => '',
				'function' => 'wps_hide_login_wplogin',
				'plugin'   => 'wps-hide-login/wps-hide-login.php',
			),
			'blocks' => array( 'security/custom_login_url' ),
		),
		'Really Simple SSL'             => array(
			'detect' => array(
				'class'    => 'RSSSL',
				'function' => '',
				'plugin'   => 'really-simple-ssl/really-simple-ssl.php',
			),
			'blocks' => array( 'security/ssl_check' ),
		),
		'All In One Security'           => array(
			'detect' => array(
				'class'    => 'AIO_WP_Security',
				'function' => '',
				'plugin'   => 'all-in-one-wp-security-and-firewall/wp-security.php',
			),
			'blocks' => array( 'security/limit_login', 'security/disable_file_editor', 'security/block_author_scanning' ),
		),

		'Jetpack'                       => array(
			'detect' => array(
				'class'    => 'Jetpack',
				'function' => '',
				'plugin'   => 'jetpack/jetpack.php',
			),
			// Jetpack's WordPress.com connection uses XML-RPC.
			'blocks' => array( 'security/disable_xmlrpc' ),
		),

		// Performance conflicts.
		'WP-Optimize'                   => array(
			'detect' => array(
				'class'    => 'WP_Optimize',
				'function' => '',
				'plugin'   => 'wp-optimize/wp-optimize.php',
			),
			'blocks' => array( 'performance/clean_revisions', 'performance/optimize_tables' ),
		),
		'WP Rocket'                     => array(
			'detect' => array(
				'class'    => 'WP_Rocket',
				'function' => '',
				'plugin'   => 'wp-rocket/wp-rocket.php',
			),
			'blocks' => array(
				'performance/defer_js',
				'performance/heartbeat_control',
				'performance/lazy_load_images',
			),
		),
		'Autoptimize'                   => array(
			'detect' => array(
				'class'    => 'autoptimizeBase',
				'function' => '',
				'plugin'   => 'autoptimize/autoptimize.php',
			),
			'blocks' => array( 'performance/defer_js' ),
		),
		'LiteSpeed Cache'               => array(
			'detect' => array(
				'class'    => 'LiteSpeed_Cache',
				'function' => '',
				'plugin'   => 'litespeed-cache/litespeed-cache.php',
			),
			'blocks' => array(
				'performance/defer_js',
				'performance/lazy_load_images',
				'performance/heartbeat_control',
			),
		),
		'W3 Total Cache'                => array(
			'detect' => array(
				'class'    => 'W3_Plugin',
				'function' => '',
				'plugin'   => 'w3-total-cache/w3-total-cache.php',
			),
			'blocks' => array( 'performance/defer_js', 'performance/heartbeat_control' ),
		),
		'Perfmatters'                   => array(
			'detect' => array(
				'class'    => '',
				'function' => 'perfmatters_head',
				'plugin'   => 'perfmatters/perfmatters.php',
			),
			'blocks' => array(
				'performance/disable_emojis',
				'performance/disable_embeds',
				'performance/heartbeat_control',
				'performance/remove_query_strings',
				'performance/defer_js',
			),
		),
		'EWWW Image Optimizer'          => array(
			'detect' => array(
				'class'    => 'EWWW_Image_Optimizer',
				'function' => '',
				'plugin'   => 'ewww-image-optimizer/ewww-image-optimizer.php',
			),
			'blocks' => array( 'performance/lazy_load_images' ),
		),
		'Smush'                         => array(
			'detect' => array(
				'class'    => 'WP_Smush',
				'function' => '',
				'plugin'   => 'wp-smushit/wp-smush.php',
			),
			'blocks' => array( 'performance/lazy_load_images' ),
		),
		'Asset CleanUp'                 => array(
			'detect' => array(
				'class'    => 'WpAssetCleanUp',
				'function' => '',
				'plugin'   => 'wp-asset-clean-up/wpacu.php',
			),
			'blocks' => array(
				'performance/defer_js',
				'performance/disable_emojis',
				'performance/disable_embeds',
				'performance/disable_dashicons',
			),
		),

		// Maintenance conflicts.
		'Easy Updates Manager'          => array(
			'detect' => array(
				'class'    => 'MPSUM_Updates_Manager',
				'function' => '',
				'plugin'   => 'stops-core-theme-and-plugin-updates/main.php',
			),
			'blocks' => array( 'maintenance/auto_updates' ),
		),
	);

	/**
	 * Bootstrap hooks.
	 */
	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'maybe_refresh_scan' ), 20 );
		add_action( 'activated_plugin', array( $this, 'bust_cache' ) );
		add_action( 'deactivated_plugin', array( $this, 'bust_cache' ) );
	}

	/**
	 * Run scan if transient is missing.
	 */
	public function maybe_refresh_scan() {
		if ( false === get_transient( self::TRANSIENT ) ) {
			$this->scan();
		}
	}

	/**
	 * Delete the cached scan result so it refreshes on next load.
	 */
	public function bust_cache() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Run the full conflict scan and cache results for 24 hours.
	 *
	 * @return array Scan results.
	 */
	public static function scan() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$detected = array(); // Keyed by plugin label; each value lists the blocked features.

		foreach ( self::$conflict_map as $label => $config ) {
			$found = false;
			$d     = $config['detect'];

			if ( ! empty( $d['class'] ) && class_exists( $d['class'] ) ) {
				$found = true;
			} elseif ( ! empty( $d['function'] ) && function_exists( $d['function'] ) ) {
				$found = true;
			} elseif ( ! empty( $d['plugin'] ) && is_plugin_active( $d['plugin'] ) ) {
				$found = true;
			}

			if ( $found ) {
				$detected[ $label ] = array( 'blocks' => $config['blocks'] );
			}
		}

		$results = array(
			'scanned_at' => current_time( 'mysql' ),
			'conflicts'  => $detected,
			'overrides'  => get_option( 'wn_vectro_compat_overrides', array() ),
		);

		set_transient( self::TRANSIENT, $results, DAY_IN_SECONDS );
		return $results;
	}

	/**
	 * Get cached scan results (runs scan if cache is cold).
	 *
	 * @return array
	 */
	public static function get_results() {
		$cached = get_transient( self::TRANSIENT );
		if ( false !== $cached ) {
			return $cached;
		}

		// Static: constructing an instance here would register the boot
		// hooks a second time. The single instance is created in vectro.php.
		return self::scan();
	}

	/**
	 * Check whether a specific module/feature is blocked by a conflicting plugin.
	 *
	 * Respects per-feature user overrides.
	 *
	 * @param string $module  Module slug (e.g. 'security').
	 * @param string $feature Feature slug (e.g. 'limit_login').
	 * @return bool
	 */
	public static function is_feature_blocked( $module, $feature ) {
		$key      = $module . '/' . $feature;
		$results  = self::get_results();
		$override = isset( $results['overrides'][ $key ] ) && $results['overrides'][ $key ];

		if ( $override ) {
			return false;
		}

		foreach ( $results['conflicts'] as $blocks_data ) {
			if ( in_array( $key, $blocks_data['blocks'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return the name of the plugin blocking a given feature, or empty string.
	 *
	 * @param string $module  Module slug.
	 * @param string $feature Feature slug.
	 * @return string Plugin label or ''.
	 */
	public static function get_blocking_plugin( $module, $feature ) {
		$key     = $module . '/' . $feature;
		$results = self::get_results();

		foreach ( $results['conflicts'] as $label => $blocks_data ) {
			if ( in_array( $key, $blocks_data['blocks'], true ) ) {
				return $label;
			}
		}

		return '';
	}

	/**
	 * Return all detected conflicts as flat array of plugin labels.
	 *
	 * @return string[]
	 */
	public static function get_detected_plugins() {
		$results = self::get_results();
		return array_keys( $results['conflicts'] );
	}

	/**
	 * Save a user override for a feature (force-enable despite conflict).
	 *
	 * @param string $module  Module slug.
	 * @param string $feature Feature slug.
	 * @param bool   $enable  True to override (force enable), false to clear override.
	 */
	public static function set_override( $module, $feature, $enable ) {
		$key       = $module . '/' . $feature;
		$overrides = get_option( 'wn_vectro_compat_overrides', array() );

		if ( $enable ) {
			$overrides[ $key ] = true;
		} else {
			unset( $overrides[ $key ] );
		}

		update_option( 'wn_vectro_compat_overrides', $overrides );
		delete_transient( self::TRANSIENT );
	}
}
