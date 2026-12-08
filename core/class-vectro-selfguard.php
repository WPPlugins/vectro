<?php
/**
 * Vectro SelfGuard: plugin self-security.
 *
 * Responsibilities:
 *  - Nonce + capability verification helper
 *  - Rate-limiting on settings changes (max 10 saves/min per user)
 *  - Audit log of all admin actions
 *  - Client IP resolution (Cloudflare-aware)
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Selfguard
 */
class Vectro_Selfguard {

	/**
	 * Rate-limit window in seconds.
	 */
	const RATE_WINDOW = 60;

	/**
	 * Maximum saves per window per user.
	 */
	const RATE_MAX = 10;

	/**
	 * Bootstrap hooks.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'run_integrity_check' ) );
	}

	// -------------------------------------------------------------------------
	// Request verification
	// -------------------------------------------------------------------------

	/**
	 * Verify nonce and capability for an AJAX or form request.
	 * Calls wp_send_json_error and exits on failure.
	 *
	 * @param string $nonce_action Nonce action string.
	 * @param string $nonce_field  POST/GET field holding the nonce. Default '_wpnonce'.
	 * @param string $capability   Required capability. Default 'manage_options'.
	 */
	public static function verify_ajax_request( $nonce_action, $nonce_field = '_wpnonce', $capability = 'manage_options' ) {
		if ( ! check_ajax_referer( $nonce_action, $nonce_field, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'vectro' ) ), 403 );
		}

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vectro' ) ), 403 );
		}
	}

	/**
	 * Verify a standard form nonce and capability; die on failure.
	 *
	 * @param string $nonce_action Nonce action.
	 * @param string $nonce_field  Field name in $_POST.
	 * @param string $capability   Required capability.
	 */
	public static function verify_form_request( $nonce_action, $nonce_field = '_wpnonce', $capability = 'manage_options' ) {
		if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			wp_die( esc_html__( 'Security check failed.', 'vectro' ), '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'vectro' ), '', array( 'response' => 403 ) );
		}
	}

	// -------------------------------------------------------------------------
	// Rate limiting
	// -------------------------------------------------------------------------

	/**
	 * Check whether the current user has exceeded the rate limit for an action.
	 * Returns false if limit exceeded; true if under limit (and increments counter).
	 *
	 * @param string $action  Identifies the action being rate-limited.
	 * @param int    $user_id User ID (0 = use current user).
	 * @param int    $max     Max attempts in the window.
	 * @param int    $window  Window in seconds.
	 * @return bool
	 */
	public static function check_rate_limit( $action, $user_id = 0, $max = self::RATE_MAX, $window = self::RATE_WINDOW ) {
		if ( 0 === $user_id ) {
			$user_id = get_current_user_id();
		}

		$key   = 'wn_vectro_rl_' . md5( $action . '_' . $user_id );
		$count = (int) get_transient( $key );

		if ( $count >= $max ) {
			return false;
		}

		if ( 0 === $count ) {
			set_transient( $key, 1, $window );
		} else {
			set_transient( $key, $count + 1, $window );
		}

		return true;
	}

	// -------------------------------------------------------------------------
	// Audit log
	// -------------------------------------------------------------------------

	/**
	 * Record an admin action to the audit log.
	 *
	 * @param string $action  Short action identifier.
	 * @param string $details Optional human-readable detail string.
	 */
	public static function audit( $action, $details = '' ) {
		Vectro_Settings::log(
			'selfguard',
			sprintf(
				/* translators: 1: action, 2: user login, 3: IP, 4: details */
				'%1$s | user:%2$s | ip:%3$s%4$s',
				sanitize_text_field( $action ),
				is_user_logged_in() ? wp_get_current_user()->user_login : 'guest',
				self::get_client_ip(),
				$details ? ' | ' . sanitize_text_field( $details ) : ''
			),
			'info'
		);
	}

	// -------------------------------------------------------------------------
	// Integrity check (cached per day)
	// -------------------------------------------------------------------------

	/**
	 * Light integrity check on admin_init: verifies plugin main file is readable.
	 * Extend with file-hash checks for Pro hardening.
	 */
	public function run_integrity_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only run once per day.
		if ( get_transient( 'wn_vectro_integrity_ok' ) ) {
			return;
		}

		$ok = file_exists( VECTRO_FILE ) && is_readable( VECTRO_FILE );

		if ( ! $ok ) {
			Vectro_Settings::log( 'selfguard', 'Integrity check failed: main plugin file unreadable.', 'error' );
		}

		set_transient( 'wn_vectro_integrity_ok', $ok ? '1' : '0', DAY_IN_SECONDS );
	}

	// -------------------------------------------------------------------------
	// Client IP
	// -------------------------------------------------------------------------

	/**
	 * Resolve the client IP address.
	 *
	 * Uses REMOTE_ADDR by default. A proxy/CDN header (e.g. Cloudflare's
	 * HTTP_CF_CONNECTING_IP) is only trusted when a host explicitly opts in
	 * via the 'vectro_trusted_proxy_header' filter, since honouring a
	 * client-supplied header unconditionally lets an attacker forge it to
	 * bypass IP-based lockouts.
	 *
	 * @return string Validated IP or '0.0.0.0'.
	 */
	public static function get_client_ip() {
		/**
		 * Filter the $_SERVER key trusted as the real client IP, for sites
		 * behind a proxy or CDN that sets one reliably (e.g. 'HTTP_CF_CONNECTING_IP').
		 * Returning null (default) disables proxy-header trust entirely.
		 *
		 * @param string|null $header $_SERVER key to trust, or null to use REMOTE_ADDR only.
		 */
		$trusted_header = apply_filters( 'vectro_trusted_proxy_header', null );

		if ( $trusted_header && ! empty( $_SERVER[ $trusted_header ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $trusted_header ] ) );
			// X-Forwarded-For can be a comma-separated list; take the first.
			$ip = trim( explode( ',', $raw )[0] );

			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		return '0.0.0.0';
	}
}
