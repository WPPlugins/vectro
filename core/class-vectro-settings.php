<?php
/**
 * Vectro Settings: shared settings API and activity logger for all modules.
 *
 * Option key pattern: vectro_{$module}_settings
 * Log key:           vectro_activity_log  (last 200 entries)
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Settings
 */
class Vectro_Settings {

	/**
	 * Get a single setting value for a module.
	 *
	 * @param string $module  Module slug.
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public static function get( $module, $key, $fallback = false ) {
		$settings = get_option( 'wn_vectro_' . $module . '_settings', array() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Set a single setting value within a module's option.
	 *
	 * @param string $module Module slug.
	 * @param string $key    Setting key.
	 * @param mixed  $value  New value.
	 * @return bool
	 */
	public static function set( $module, $key, $value ) {
		$settings         = get_option( 'wn_vectro_' . $module . '_settings', array() );
		$settings[ $key ] = $value;
		return update_option( 'wn_vectro_' . $module . '_settings', $settings );
	}

	/**
	 * Get all settings for a module, merged with provided defaults.
	 *
	 * @param string $module   Module slug.
	 * @param array  $defaults Default values.
	 * @return array
	 */
	public static function get_all( $module, $defaults = array() ) {
		$saved = get_option( 'wn_vectro_' . $module . '_settings', array() );
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Save (replace) all settings for a module.
	 *
	 * @param string $module   Module slug.
	 * @param array  $settings Settings array.
	 * @return bool
	 */
	public static function save( $module, $settings ) {
		return update_option( 'wn_vectro_' . $module . '_settings', $settings );
	}

	/**
	 * Reset a module's settings to the provided defaults.
	 *
	 * @param string $module   Module slug.
	 * @param array  $defaults Default values to restore.
	 * @return bool
	 */
	public static function reset( $module, $defaults = array() ) {
		return update_option( 'wn_vectro_' . $module . '_settings', $defaults );
	}

	/**
	 * Append an entry to the activity log (capped at 200 entries).
	 *
	 * @param string $module  Module slug.
	 * @param string $message Human-readable message.
	 * @param string $level   'info' | 'warning' | 'error'.
	 */
	public static function log( $module, $message, $level = 'info' ) {
		$logs = get_option( 'wn_vectro_activity_log', array() );

		$logs[] = array(
			'time'    => current_time( 'mysql' ),
			'module'  => sanitize_key( $module ),
			'message' => sanitize_text_field( $message ),
			'level'   => sanitize_key( $level ),
		);

		// Keep only the last 200 entries.
		if ( count( $logs ) > 200 ) {
			$logs = array_slice( $logs, -200 );
		}

		update_option( 'wn_vectro_activity_log', $logs, false );
	}

	/**
	 * Retrieve log entries, newest first.
	 *
	 * @param int    $limit  Maximum entries to return.
	 * @param string $module Filter by module slug (empty = all).
	 * @param string $level  Filter by level (empty = all).
	 * @return array
	 */
	public static function get_logs( $limit = 50, $module = '', $level = '' ) {
		$logs = get_option( 'wn_vectro_activity_log', array() );
		$logs = array_reverse( $logs );

		if ( '' !== $module ) {
			$logs = array_values(
				array_filter(
					$logs,
					function ( $entry ) use ( $module ) {
						return $entry['module'] === $module;
					}
				)
			);
		}

		if ( '' !== $level ) {
			$logs = array_values(
				array_filter(
					$logs,
					function ( $entry ) use ( $level ) {
						return $entry['level'] === $level;
					}
				)
			);
		}

		return array_slice( $logs, 0, absint( $limit ) );
	}

	/**
	 * Clear all activity log entries.
	 */
	public static function clear_logs() {
		update_option( 'wn_vectro_activity_log', array(), false );
	}
}
