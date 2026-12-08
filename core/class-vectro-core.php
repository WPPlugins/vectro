<?php
/**
 * Vectro Core: module registry, loader, and plugin lifecycle.
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Core
 */
class Vectro_Core {

	/**
	 * Singleton instance.
	 *
	 * @var Vectro_Core|null
	 */
	private static $instance = null;

	/**
	 * All registered module definitions.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * Instantiated module objects, keyed by slug.
	 *
	 * @var object[]
	 */
	private $loaded = array();

	/**
	 * Slugs of currently active modules.
	 *
	 * @var string[]
	 */
	private $active_slugs = array();

	// -------------------------------------------------------------------------
	// Singleton
	// -------------------------------------------------------------------------

	/**
	 * Return (and create on first call) the singleton instance.
	 *
	 * @return Vectro_Core
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor: call instance() instead.
	 */
	private function __construct() {
		$this->maybe_migrate();
		$this->register_modules();
		$this->load_active_modules();
		add_filter( 'plugin_action_links_' . VECTRO_BASENAME, array( $this, 'add_settings_link' ) );
	}

	// -------------------------------------------------------------------------
	// Version migrations
	// -------------------------------------------------------------------------

	/**
	 * Run one-time migrations when the stored version differs from the
	 * running version. Safe to call on every request: it no-ops once the
	 * stored version matches, so each migration step only ever runs once.
	 */
	private function maybe_migrate() {
		$installed = get_option( 'wn_vectro_version', '' );

		if ( VECTRO_VERSION === $installed ) {
			return;
		}

		$this->migrate_auto_update_settings();

		update_option( 'wn_vectro_version', VECTRO_VERSION );
	}

	/**
	 * Migrate the old per-item auto-update opt-in arrays (Vectro's own
	 * settings) into WordPress's native auto_update_plugins / auto_update_themes
	 * site options, which are now the only source of truth, then remove the
	 * old and dead settings keys.
	 */
	private function migrate_auto_update_settings() {
		$settings = get_option( 'wn_vectro_maintenance_settings', array() );
		if ( ! is_array( $settings ) || empty( $settings ) ) {
			return;
		}

		$changed = false;

		if ( ! empty( $settings['plugin_auto_updates'] ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$all_plugins = array_keys( get_plugins() );
			$to_merge    = array_intersect( (array) $settings['plugin_auto_updates'], $all_plugins );
			$existing    = (array) get_option( 'auto_update_plugins', array() );
			update_option( 'auto_update_plugins', array_values( array_unique( array_merge( $existing, $to_merge ) ) ) );
		}

		if ( ! empty( $settings['theme_auto_updates'] ) ) {
			$all_themes = array_keys( wp_get_themes() );
			$to_merge   = array_intersect( (array) $settings['theme_auto_updates'], $all_themes );
			$existing   = (array) get_option( 'auto_update_themes', array() );
			update_option( 'auto_update_themes', array_values( array_unique( array_merge( $existing, $to_merge ) ) ) );
		}

		// Drop the old opt-in arrays and the mistyped keys an earlier
		// on_activate() seeded (auto_update_plugins/auto_update_themes as
		// booleans, never read by any code path).
		foreach ( array( 'plugin_auto_updates', 'theme_auto_updates', 'auto_update_plugins', 'auto_update_themes', 'debug_log_viewer' ) as $dead_key ) {
			if ( array_key_exists( $dead_key, $settings ) ) {
				unset( $settings[ $dead_key ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( 'wn_vectro_maintenance_settings', $settings );
		}
	}

	// -------------------------------------------------------------------------
	// Module registry
	// -------------------------------------------------------------------------

	/**
	 * Register all bundled modules.
	 * Pro plugin can add its own via the 'vectro_modules' filter.
	 */
	private function register_modules() {
		$this->modules = array(
			'security'    => array(
				'label'       => __( 'Security', 'vectro' ),
				'description' => __( 'Login protection, hardening, security headers, author enumeration blocking, and daily security scan.', 'vectro' ),
				'icon'        => 'shield',
				'file'        => VECTRO_DIR . 'modules/security/class-vectro-security.php',
				'class'       => 'Vectro_Security',
				'version'     => '1.0.0',
				'default_on'  => true,
			),
			'performance' => array(
				'label'       => __( 'Performance', 'vectro' ),
				'description' => __( 'Database cleanup, asset optimisation, lazy loading, heartbeat control, and header cleanup.', 'vectro' ),
				'icon'        => 'zap',
				'file'        => VECTRO_DIR . 'modules/performance/class-vectro-performance.php',
				'class'       => 'Vectro_Performance',
				'version'     => '1.0.0',
				'default_on'  => true,
			),
			'maintenance' => array(
				'label'       => __( 'Maintenance', 'vectro' ),
				'description' => __( 'Auto-update manager, maintenance mode, disable comments, and debug log viewer.', 'vectro' ),
				'icon'        => 'tool',
				'file'        => VECTRO_DIR . 'modules/maintenance/class-vectro-maintenance.php',
				'class'       => 'Vectro_Maintenance',
				'version'     => '1.0.0',
				'default_on'  => false,
			),
		);

		// Add-ons register extra modules via this filter. A registered module
		// is loaded exactly like a bundled one: the free plugin does not
		// check for, or gate on, any add-on.
		$this->modules = apply_filters( 'vectro_modules', $this->modules );
	}

	/**
	 * Load (instantiate) every active module.
	 */
	private function load_active_modules() {
		$defaults           = array_keys(
			array_filter(
				$this->modules,
				function ( $m ) {
					return ! empty( $m['default_on'] );
				}
			)
		);
		$this->active_slugs = get_option( 'wn_vectro_active_modules', $defaults );

		foreach ( $this->active_slugs as $slug ) {
			$this->load_module( $slug );
		}
	}

	/**
	 * Require and instantiate a single module by slug.
	 *
	 * @param string $slug Module slug.
	 */
	private function load_module( $slug ) {
		if ( ! isset( $this->modules[ $slug ] ) ) {
			return;
		}

		$def = $this->modules[ $slug ];

		if ( ! file_exists( $def['file'] ) ) {
			Vectro_Settings::log( 'core', "Module file missing for '{$slug}'.", 'error' );
			return;
		}

		require_once $def['file'];

		if ( ! class_exists( $def['class'] ) ) {
			Vectro_Settings::log( 'core', "Module class '{$def['class']}' not found for '{$slug}'.", 'error' );
			return;
		}

		$this->loaded[ $slug ] = new $def['class']();
	}

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	/**
	 * Return all registered module definitions.
	 *
	 * @return array
	 */
	public function get_modules() {
		return $this->modules;
	}

	/**
	 * Return active module slugs.
	 *
	 * @return string[]
	 */
	public function get_active_slugs() {
		return $this->active_slugs;
	}

	/**
	 * Count modules that are both active and currently registered.
	 *
	 * The saved active list can hold slugs whose module is no longer
	 * registered (e.g. an add-on that was deactivated), so it is
	 * intersected with the registry. The result never exceeds the number of
	 * registered modules.
	 *
	 * @return int
	 */
	public function get_active_registered_count() {
		return count( array_intersect( array_unique( (array) $this->active_slugs ), array_keys( $this->modules ) ) );
	}

	/**
	 * Return instantiated module objects keyed by slug.
	 *
	 * @return object[]
	 */
	public function get_loaded_modules() {
		return $this->loaded;
	}

	/**
	 * Check if a module is currently active.
	 *
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public function is_module_active( $slug ) {
		return in_array( $slug, $this->active_slugs, true );
	}

	/**
	 * Activate a module (persist + load it).
	 *
	 * @param string $slug Module slug.
	 * @return bool False if the slug is unknown.
	 */
	public function activate_module( $slug ) {
		if ( ! isset( $this->modules[ $slug ] ) ) {
			return false;
		}

		if ( $this->is_module_active( $slug ) ) {
			return true;
		}

		$this->active_slugs[] = $slug;
		update_option( 'wn_vectro_active_modules', $this->active_slugs );

		$this->load_module( $slug );

		Vectro_Settings::log( 'core', "Module activated: {$slug}", 'info' );
		do_action( 'vectro_module_activated', $slug );
		do_action( "vectro_module_activated_{$slug}" );

		return true;
	}

	/**
	 * Deactivate a module (persist; the instance remains in memory for this request).
	 *
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public function deactivate_module( $slug ) {
		$this->active_slugs = array_values( array_diff( $this->active_slugs, array( $slug ) ) );
		update_option( 'wn_vectro_active_modules', $this->active_slugs );

		Vectro_Settings::log( 'core', "Module deactivated: {$slug}", 'info' );
		do_action( 'vectro_module_deactivated', $slug );
		do_action( "vectro_module_deactivated_{$slug}" );

		return true;
	}

	/**
	 * Persist sanitised settings for a module.
	 *
	 * @param string $slug     Module slug.
	 * @param array  $settings Sanitised settings array.
	 * @return bool
	 */
	public function save_module_settings( $slug, $settings ) {
		return Vectro_Settings::save( $slug, $settings );
	}

	// -------------------------------------------------------------------------
	// Plugin lifecycle (static, called before instance exists)
	// -------------------------------------------------------------------------

	/**
	 * Plugin activation hook callback.
	 */
	public static function on_activate() {
		// Load helpers that activation needs.
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		// Lockouts table (login limiter).
		$lockouts = $wpdb->prefix . 'vectro_lockouts';
		dbDelta(
			"CREATE TABLE {$lockouts} (
				id          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ip          varchar(45)         NOT NULL,
				attempts    int(11)             NOT NULL DEFAULT 0,
				locked_until datetime                    DEFAULT NULL,
				created_at  datetime            NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				UNIQUE KEY ip (ip)
			) {$charset};"
		);

		// No security event log table: the free plugin keeps no login log.
		// uninstall.php still drops wp_vectro_security_log left by earlier builds.

		// Seed default active modules.
		if ( false === get_option( 'wn_vectro_active_modules' ) ) {
			add_option( 'wn_vectro_active_modules', array( 'security', 'performance' ) );
		}

		// Seed default security settings.
		if ( false === get_option( 'wn_vectro_security_settings' ) ) {
			add_option(
				'wn_vectro_security_settings',
				array(
					'limit_login'           => true,
					'max_attempts'          => 5,
					'lockout_duration'      => 30,
					'custom_login_url'      => false,
					'custom_login_slug'     => '',
					'disable_xmlrpc'        => true,
					'disable_file_editor'   => true,
					'hide_wp_version'       => true,
					'security_headers'      => true,
					'block_author_scanning' => true,
					'restrict_rest_api'     => false,
					'email_alerts'          => true,
					'alert_email'           => '',
					'daily_scan'            => true,
				)
			);
		}

		// Seed default performance settings.
		if ( false === get_option( 'wn_vectro_performance_settings' ) ) {
			add_option(
				'wn_vectro_performance_settings',
				array(
					'disable_emojis'             => true,
					'disable_embeds'             => true,
					'remove_query_strings'       => false,
					'defer_js'                   => false,
					'lazy_load_images'           => true,
					'lazy_load_iframes'          => true,
					'disable_dashicons'          => true,
					'heartbeat_control'          => true,
					'heartbeat_frequency'        => 60,
					'heartbeat_disable_frontend' => false,
					'remove_rsd_link'            => true,
					'remove_wlwmanifest'         => true,
					'remove_shortlink'           => true,
					'remove_feed_links'          => false,
					'clean_revisions'            => false,
					'revisions_to_keep'          => 5,
					'clean_auto_drafts'          => true,
					'clean_trashed_posts'        => true,
					'clean_spam_comments'        => true,
					'clean_trash_comments'       => true,
					'clean_transients'           => true,
					'optimize_tables'            => false,
					'auto_cleanup'               => false,
					'cleanup_frequency'          => 'weekly',
				)
			);
		}

		// Seed default maintenance settings.
		if ( false === get_option( 'wn_vectro_maintenance_settings' ) ) {
			add_option(
				'wn_vectro_maintenance_settings',
				array(
					'auto_update_core'           => 'wordpress',
					'update_emails'              => true,
					'maintenance_mode'           => false,
					'maintenance_heading'        => '',
					'maintenance_description'    => '',
					'maintenance_estimated_time' => '',
					'maintenance_show_progress'  => true,
					'custom_logo_id'             => 0,
					'disable_comments'           => false,
				)
			);
		}

		// A fresh activation has nothing to migrate; record the running
		// version so maybe_migrate() doesn't re-run its checks needlessly.
		update_option( 'wn_vectro_version', VECTRO_VERSION );

		// Flush rewrite rules in case custom login URL was previously set.
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation hook callback.
	 *
	 * Saved settings are never changed: while the plugin is inactive none of
	 * its hooks run, so the custom login URL, maintenance mode, headers and
	 * every other feature simply stop, and come back as configured on
	 * reactivation.
	 */
	public static function on_deactivate() {
		// Clear all Vectro cron events.
		wp_clear_scheduled_hook( 'vectro_daily_scan' );
		wp_clear_scheduled_hook( 'vectro_scheduled_cleanup' );

		// Bust compat cache.
		delete_transient( Vectro_Compat::TRANSIENT );

		// Clear active lockouts; the table itself is kept (uninstall.php drops it).
		// DELETE rather than TRUNCATE: some hosts restrict TRUNCATE (it
		// requires DROP privilege) for the DB user a plugin runs as.
		global $wpdb;
		$lockouts = $wpdb->prefix . 'vectro_lockouts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup of the plugin's own table on deactivation.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $lockouts ) );

		flush_rewrite_rules();
	}

	// -------------------------------------------------------------------------
	// Misc
	// -------------------------------------------------------------------------

	/**
	 * Add a "Settings" link to the plugin list table.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_settings_link( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=vectro' ) ) . '">' . esc_html__( 'Settings', 'vectro' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
