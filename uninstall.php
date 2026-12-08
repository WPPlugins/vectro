<?php
/**
 * Vectro Uninstall: runs when the plugin is deleted via WordPress admin.
 *
 * Removes ALL plugin data: options, transients, custom tables, cron events.
 * Leaves zero trace. Settings are NOT preserved (this is a full delete).
 *
 * @package Vectro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove every option, transient, custom table, user meta key and cron
 * event the plugin created.
 *
 * Wrapped in a prefixed function so uninstall leaves no globals behind.
 */
function vectro_uninstall() {
	global $wpdb;

	// ---- Options ------------------------------------------------------------

	$options = array(
		'wn_vectro_active_modules',
		'wn_vectro_security_settings',
		'wn_vectro_performance_settings',
		'wn_vectro_maintenance_settings',
		'wn_vectro_activity_log',
		'wn_vectro_security_scan_results',
		'wn_vectro_last_cleanup',
		'wn_vectro_compat_overrides',
		'wn_vectro_version',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// ---- Transients ---------------------------------------------------------

	delete_transient( 'wn_vectro_compat_scan' );
	delete_transient( 'wn_vectro_integrity_ok' );

	// Delete any rate-limit transients (pattern: wn_vectro_rl_*).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM `{$wpdb->options}`
		 WHERE option_name LIKE '_transient_wn_vectro_%'
		    OR option_name LIKE '_transient_timeout_wn_vectro_%'"
	);

	// ---- Custom tables ------------------------------------------------------

	$tables = array(
		$wpdb->prefix . 'vectro_lockouts',
		$wpdb->prefix . 'vectro_security_log',
	);

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: dropping the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}

	// ---- User meta ----------------------------------------------------------

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- uninstall: intentional full-table sweep to remove all users' dismissal meta.
	$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'vectro_multisite_notice_dismissed' ) );

	// ---- Cron events --------------------------------------------------------

	wp_clear_scheduled_hook( 'vectro_daily_scan' );
	wp_clear_scheduled_hook( 'vectro_scheduled_cleanup' );
}

vectro_uninstall();
