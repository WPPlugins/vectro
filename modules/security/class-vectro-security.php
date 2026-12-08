<?php
/**
 * Vectro Security Module: 11 free features.
 *
 *  1. Login attempt limiter with IP lockout
 *  2. Custom login URL
 *  3. Disable XML-RPC
 *  4. Disable file editor
 *  5. Hide WordPress version
 *  6. Security headers
 *  7. Block author enumeration
 *  8. Restrict REST API to authenticated users
 *  9. Hide login error messages
 * 10. Email alerts on lockouts and admin logins
 * 11. Daily security scan with scoring
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Security
 */
class Vectro_Security {

	/**
	 * Module slug.
	 *
	 * @var string
	 */
	private $slug = 'security';

	/**
	 * Cached settings array.
	 *
	 * @var array
	 */
	private $s = array();

	/**
	 * Default settings.
	 *
	 * @var array
	 */
	private static $defaults = array(
		'limit_login'           => true,
		'max_attempts'          => 5,
		'lockout_duration'      => 30,
		'custom_login_url'      => false,
		'custom_login_slug'     => '',
		'hide_login_errors'     => false,
		'disable_xmlrpc'        => true,
		'disable_file_editor'   => true,
		'hide_wp_version'       => true,
		'security_headers'      => true,
		'block_author_scanning' => true,
		'restrict_rest_api'     => false,
		'email_alerts'          => true,
		'alert_email'           => '',
		'daily_scan'            => true,
	);

	/**
	 * Constructor: wire up all enabled features.
	 */
	public function __construct() {
		$this->s = Vectro_Settings::get_all( $this->slug, self::$defaults );

		$this->init_login_limiter();
		$this->init_custom_login_url();
		$this->init_hide_login_errors();
		$this->init_hardening();
		$this->init_author_enumeration_block();
		$this->init_rest_api_restriction();
		$this->init_daily_scan();

		// Successful logins clear the IP's failure count (login limiter) and
		// trigger the admin-login alert. Hooked only when one of them is on.
		if ( $this->limiter_enabled() || ! empty( $this->s['email_alerts'] ) ) {
			add_action( 'wp_login', array( $this, 'on_login_success' ), 10, 2 );
		}
	}

	/**
	 * Failed attempts older than this are forgotten (counting starts again).
	 */
	const ATTEMPT_WINDOW = 43200; // 12 hours.

	/**
	 * Whether the login limiter is on and not deferred to another plugin.
	 *
	 * @return bool
	 */
	private function limiter_enabled() {
		return ! empty( $this->s['limit_login'] ) && ! Vectro_Compat::is_feature_blocked( $this->slug, 'limit_login' );
	}

	/**
	 * The client IP used as the lockout key, or '' when no valid IP can be
	 * determined. The limiter never locks or records anything without one,
	 * so clients with no usable address are never merged under 0.0.0.0.
	 *
	 * @return string
	 */
	private function lockout_ip() {
		$ip = Vectro_Selfguard::get_client_ip();
		return ( '0.0.0.0' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) ? '' : $ip;
	}

	/**
	 * Return module defaults (used by admin to type-cast saves).
	 *
	 * @return array
	 */
	public function get_defaults() {
		return self::$defaults;
	}

	// =========================================================================
	// Feature 1 & 9: Login limiter + email alerts
	// =========================================================================

	/**
	 * Wire up login attempt limiter hooks.
	 */
	private function init_login_limiter() {
		if ( Vectro_Compat::is_feature_blocked( $this->slug, 'limit_login' ) ) {
			return;
		}
		if ( empty( $this->s['limit_login'] ) ) {
			return;
		}

		// Lockout is enforced BEFORE any password is checked:
		// - login_init: a locked IP gets a 403 for wp-login.php (and the
		// custom login slug, which loads wp-login.php), GET or POST.
		// - authenticate @ priority 1: core's password/application-password
		// authenticators (priority 20) are unhooked for the request, so
		// XML-RPC (incl. system.multicall) never checks a password.
		// - application_password_is_api_request: REST application password
		// auth is skipped for a locked IP, and REST answers 403.
		add_action( 'login_init', array( $this, 'block_locked_login_page' ), 1 );
		add_filter( 'authenticate', array( $this, 'check_lockout' ), 1, 3 );
		add_filter( 'authenticate', array( $this, 'enforce_lockout' ), PHP_INT_MAX, 3 );
		add_filter( 'application_password_is_api_request', array( $this, 'skip_application_password_when_locked' ), PHP_INT_MAX );
		add_filter( 'rest_authentication_errors', array( $this, 'rest_lockout_error' ), 1 );

		// One shared failure counter for every login route: the login form
		// and XML-RPC (wp_login_failed) and REST application passwords
		// (application_password_failed_authentication).
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ), 10, 2 );
		add_action( 'application_password_failed_authentication', array( $this, 'on_application_password_failed' ) );
	}

	/**
	 * Per-request cache of the current IP's lockout expiry (0 = not locked).
	 *
	 * @var int|null
	 */
	private $locked_until = null;

	/**
	 * Whether a failure has already been counted during this request.
	 *
	 * One request is one attempt: an XML-RPC failure fires both
	 * application_password_failed_authentication and wp_login_failed, and
	 * core stops authenticating the rest of a system.multicall batch after
	 * the first failure.
	 *
	 * @var bool
	 */
	private $failure_counted = false;

	/**
	 * Return the Unix time the current IP's lockout ends, or 0 if not locked.
	 * An expired lockout row is cleared.
	 *
	 * @return int
	 */
	public function get_lockout_expiry() {
		if ( null !== $this->locked_until ) {
			return $this->locked_until;
		}

		$this->locked_until = 0;

		$ip = $this->lockout_ip();
		if ( '' === $ip ) {
			return 0;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'vectro_lockouts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE ip = %s', $table, $ip )
		);

		if ( $row && ! empty( $row->locked_until ) ) {
			$until = strtotime( $row->locked_until . ' UTC' );
			if ( $until > time() ) {
				$this->locked_until = $until;
			} else {
				// Expired lockout: clear it so counting starts fresh.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->delete( $table, array( 'ip' => $ip ), array( '%s' ) );
			}
		}

		return $this->locked_until;
	}

	/**
	 * The error returned to a locked-out IP.
	 *
	 * @return WP_Error
	 */
	private function lockout_error() {
		return new WP_Error(
			'vectro_lockout',
			sprintf(
				/* translators: %s: time remaining */
				__( '<strong>Error:</strong> Too many failed attempts. Try again in %s.', 'vectro' ),
				human_time_diff( time(), $this->get_lockout_expiry() )
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * Login_init: answer a locked IP with a 403 before the login form renders
	 * or a login POST is processed. Logging out is still allowed.
	 */
	public function block_locked_login_page() {
		if ( ! $this->get_lockout_expiry() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check; logout has its own nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( 'logout' === $action ) {
			return;
		}

		wp_die(
			wp_kses_post( $this->lockout_error()->get_error_message() ),
			esc_html__( 'Too many failed login attempts', 'vectro' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Authenticate filter (priority 1): reject a locked IP before any
	 * credential is checked.
	 *
	 * Core's authenticators at priority 20 run even when an earlier filter
	 * returned a WP_Error, so they are unhooked for the rest of this request;
	 * the password is never compared.
	 *
	 * @param WP_User|WP_Error|null $user     Authenticated user or error.
	 * @param string                $username Login name.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function check_lockout( $user, $username, $password ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress hook signature.
		if ( ! $this->get_lockout_expiry() ) {
			return $user;
		}

		remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
		remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
		remove_filter( 'authenticate', 'wp_authenticate_application_password', 20 );

		return $this->lockout_error();
	}

	/**
	 * Authenticate filter (last): keep the lockout error even if another
	 * plugin's authenticator returned a user for a locked IP.
	 *
	 * @param WP_User|WP_Error|null $user     Authenticated user or error.
	 * @param string                $username Login name.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function enforce_lockout( $user, $username, $password ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress hook signature.
		return $this->get_lockout_expiry() ? $this->lockout_error() : $user;
	}

	/**
	 * Skip REST application password authentication for a locked IP, so the
	 * password is never checked.
	 *
	 * @param bool $is_api_request Whether this is an API request.
	 * @return bool
	 */
	public function skip_application_password_when_locked( $is_api_request ) {
		if ( $is_api_request && $this->has_basic_auth_credentials() && $this->get_lockout_expiry() ) {
			return false;
		}
		return $is_api_request;
	}

	/**
	 * REST: a locked IP sending credentials gets a 403.
	 *
	 * @param WP_Error|null|bool $result Existing result.
	 * @return WP_Error|null|bool
	 */
	public function rest_lockout_error( $result ) {
		if ( $this->has_basic_auth_credentials() && $this->get_lockout_expiry() ) {
			return $this->lockout_error();
		}
		return $result;
	}

	/**
	 * Whether the request carries HTTP Basic credentials (application passwords).
	 *
	 * @return bool
	 */
	private function has_basic_auth_credentials() {
		return ! empty( $_SERVER['PHP_AUTH_USER'] );
	}

	/**
	 * Application_password_failed_authentication: count a failed REST /
	 * application-password login against the same per-IP counter.
	 *
	 * @param WP_Error $error Authentication error.
	 */
	public function on_application_password_failed( $error ) {
		$username = isset( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_user( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) ) : '';
		$this->on_login_failed( $username, $error );
	}

	/**
	 * Track a failed login attempt; lock out IP if threshold is reached.
	 *
	 * Shared by every login route. Counted at most once per request, and
	 * never for a request that was rejected because the IP is already locked.
	 *
	 * @param string        $username The attempted username.
	 * @param WP_Error|null $error    The failure reason (WP 5.4+).
	 */
	public function on_login_failed( $username, $error = null ) {
		if ( $this->failure_counted ) {
			return;
		}
		if ( is_wp_error( $error ) && 'vectro_lockout' === $error->get_error_code() ) {
			return;
		}
		$this->failure_counted = true;

		// No valid client IP: never lock, never record under a shared key.
		$ip = $this->lockout_ip();
		if ( '' === $ip ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'vectro_lockouts';
		$max   = max( 1, absint( $this->s['max_attempts'] ) );
		$dur   = absint( $this->s['lockout_duration'] );
		$now   = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE ip = %s', $table, $ip )
		);

		// created_at marks the first failure of the current window (UTC).
		// Failures older than ATTEMPT_WINDOW are forgotten.
		$window_start = $row && ! empty( $row->created_at ) ? strtotime( $row->created_at . ' UTC' ) : 0;
		$in_window    = $row && $window_start && ( $now - $window_start ) < self::ATTEMPT_WINDOW;

		$attempts     = $in_window ? (int) $row->attempts + 1 : 1;
		$locked_until = null;

		if ( $attempts >= $max ) {
			$this->locked_until = $now + ( $dur * MINUTE_IN_SECONDS );
			$locked_until       = gmdate( 'Y-m-d H:i:s', $this->locked_until );
			$this->send_lockout_alert( $ip, $username, $attempts, $dur );
		}

		$data = array(
			'attempts'     => $attempts,
			'locked_until' => $locked_until,
			'created_at'   => $in_window ? $row->created_at : gmdate( 'Y-m-d H:i:s', $now ),
		);

		if ( $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, $data, array( 'ip' => $ip ), array( '%d', '%s', '%s' ), array( '%s' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( $table, array( 'ip' => $ip ) + $data, array( '%s', '%d', '%s', '%s' ) );
		}
	}

	/**
	 * Delete lockout rows that are neither locked nor inside the attempt
	 * window. Runs from the daily vectro_daily_scan cron.
	 */
	public function prune_lockouts() {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE ( locked_until IS NULL OR locked_until < %s ) AND created_at < %s',
				$wpdb->prefix . 'vectro_lockouts',
				$now,
				gmdate( 'Y-m-d H:i:s', time() - self::ATTEMPT_WINDOW )
			)
		);
	}

	/**
	 * On successful login: clear lockout record and optionally send admin alert.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 */
	public function on_login_success( $user_login, $user ) {
		$ip = Vectro_Selfguard::get_client_ip();

		if ( $this->limiter_enabled() && '' !== $this->lockout_ip() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->prefix . 'vectro_lockouts', array( 'ip' => $ip ), array( '%s' ) );
		}

		// Email alert for admin logins.
		if ( ! empty( $this->s['email_alerts'] ) && user_can( $user, 'manage_options' ) ) {
			$this->send_admin_login_alert( $ip, $user_login );
		}
	}

	/**
	 * Send lockout notification email.
	 *
	 * @param string $ip       Locked IP.
	 * @param string $username Attempted username.
	 * @param int    $attempts Number of attempts.
	 * @param int    $dur      Lockout duration in minutes.
	 */
	private function send_lockout_alert( $ip, $username, $attempts, $dur ) {
		if ( empty( $this->s['email_alerts'] ) ) {
			return;
		}

		$email   = ! empty( $this->s['alert_email'] ) ? $this->s['alert_email'] : get_option( 'admin_email' );
		$site    = get_bloginfo( 'name' );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[Vectro] Login lockout on %s', 'vectro' ),
			$site
		);
		$body = sprintf(
			/* translators: 1: IP, 2: attempts, 3: username, 4: duration, 5: date/time */
			__( "IP address %1\$s has been locked out after %2\$d failed login attempts.\n\nUsername attempted: %3\$s\nLocked for: %4\$d minutes\nTime: %5\$s\n\n-- Vectro Security", 'vectro' ),
			$ip,
			$attempts,
			$username,
			$dur,
			current_time( 'mysql' )
		);

		wp_mail( sanitize_email( $email ), $subject, $body );
	}

	/**
	 * Send admin login notification email.
	 *
	 * @param string $ip         Client IP.
	 * @param string $user_login Username.
	 */
	private function send_admin_login_alert( $ip, $user_login ) {
		$email   = ! empty( $this->s['alert_email'] ) ? $this->s['alert_email'] : get_option( 'admin_email' );
		$site    = get_bloginfo( 'name' );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[Vectro] Admin login on %s', 'vectro' ),
			$site
		);
		$body = sprintf(
			/* translators: 1: username, 2: IP, 3: date/time */
			__( "Administrator login detected.\n\nUser: %1\$s\nIP: %2\$s\nTime: %3\$s\n\n-- Vectro Security", 'vectro' ),
			$user_login,
			$ip,
			current_time( 'mysql' )
		);

		wp_mail( sanitize_email( $email ), $subject, $body );
	}

	// =========================================================================
	// Feature 2: Custom login URL
	// =========================================================================

	/**
	 * Wire up custom login URL hooks.
	 */
	private function init_custom_login_url() {
		if ( Vectro_Compat::is_feature_blocked( $this->slug, 'custom_login_url' ) ) {
			return;
		}
		if ( empty( $this->s['custom_login_url'] ) || empty( $this->s['custom_login_slug'] ) ) {
			return;
		}

		// Never apply a slug that fails validation (e.g. saved before
		// validation existed), and never without pretty permalinks: the
		// server would answer /slug itself and nobody could log in.
		if ( ! self::is_valid_slug_format( $this->s['custom_login_slug'] ) || ! self::pretty_permalinks_enabled() ) {
			return;
		}

		// Recovery: define( 'VECTRO_DISABLE_LOGIN_URL', true ); in wp-config.php
		// switches the custom login URL off, so wp-login.php works normally.
		if ( self::login_url_disabled_by_constant() ) {
			return;
		}

		// Core redirects /login, /admin and /dashboard to the login page
		// (wp_redirect_admin_locations), which would reveal the custom slug.
		// Unhooked so those paths fall through to a normal 404.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		// TODO: Multisite: On Multisite the login URL is shared across the network
		// (mapped to the main site or a domain-mapped URL). Filtering network_site_url
		// here rewrites login links network-wide, which can break logins for subsites
		// that do not have this plugin active. On subdomain installs the request path
		// check in handle_custom_login_url() may also fail to match correctly.
		// Needs per-site / network-aware rewrite logic before enabling on Multisite.
		add_action( 'init', array( $this, 'handle_custom_login_url' ), 1 );
		add_filter( 'site_url', array( $this, 'rewrite_login_url' ), 10, 4 );
		add_filter( 'network_site_url', array( $this, 'rewrite_login_url' ), 10, 3 );
		// Priority 1: intercept wp-admin → login redirects before they reveal the slug.
		add_filter( 'wp_redirect', array( $this, 'intercept_admin_login_redirect' ), 1, 2 );
		// Priority 10: rewrite any remaining wp-login.php occurrences in redirect URLs.
		add_filter( 'wp_redirect', array( $this, 'rewrite_login_redirect' ), 10, 2 );
	}

	/**
	 * Whether the VECTRO_DISABLE_LOGIN_URL recovery constant is defined and true.
	 *
	 * @return bool
	 */
	public static function login_url_disabled_by_constant() {
		return defined( 'VECTRO_DISABLE_LOGIN_URL' ) && true === (bool) constant( 'VECTRO_DISABLE_LOGIN_URL' );
	}

	/**
	 * Shortest allowed custom login slug.
	 */
	const MIN_SLUG_LENGTH = 4;

	/**
	 * Longest allowed custom login slug.
	 */
	const MAX_SLUG_LENGTH = 50;

	/**
	 * Slugs that are WordPress paths or common front-end routes. Any slug
	 * starting with "wp-" is reserved as well.
	 *
	 * @var string[]
	 */
	private static $reserved_slugs = array(
		'admin',
		'login',
		'logout',
		'dashboard',
		'register',
		'lostpassword',
		'feed',
		'rss',
		'rss2',
		'atom',
		'rdf',
		'comments',
		'embed',
		'trackback',
		'search',
		'page',
		'author',
		'category',
		'tag',
		'sitemap',
	);

	/**
	 * Format and reserved-word check, safe to run on every request
	 * (no database lookups): lowercase letters, numbers and single hyphens,
	 * MIN_SLUG_LENGTH to MAX_SLUG_LENGTH characters, not reserved.
	 *
	 * @param string $slug Slug as saved.
	 * @return bool
	 */
	public static function is_valid_slug_format( $slug ) {
		$slug = (string) $slug;
		return 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug )
			&& strlen( $slug ) >= self::MIN_SLUG_LENGTH
			&& strlen( $slug ) <= self::MAX_SLUG_LENGTH
			&& ! in_array( $slug, self::$reserved_slugs, true )
			&& 0 !== strpos( $slug, 'wp-' );
	}

	/**
	 * Full validation for saving a slug: format, reserved words, and no
	 * existing page, post (any post type) or term with the same slug.
	 *
	 * @param string $slug Lowercased, trimmed slug.
	 * @return true|WP_Error
	 */
	public static function validate_login_slug( $slug ) {
		if ( 1 !== preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
			return new WP_Error( 'vectro_slug_format', __( 'Login URL slug: use lowercase letters, numbers and single hyphens only (no spaces or other characters).', 'vectro' ) );
		}
		if ( strlen( $slug ) < self::MIN_SLUG_LENGTH || strlen( $slug ) > self::MAX_SLUG_LENGTH ) {
			return new WP_Error(
				'vectro_slug_length',
				sprintf(
					/* translators: 1: minimum length, 2: maximum length */
					__( 'Login URL slug must be %1$d to %2$d characters long.', 'vectro' ),
					self::MIN_SLUG_LENGTH,
					self::MAX_SLUG_LENGTH
				)
			);
		}
		if ( ! self::is_valid_slug_format( $slug ) ) {
			return new WP_Error( 'vectro_slug_reserved', __( 'Login URL slug is a reserved WordPress path. Choose a different one.', 'vectro' ) );
		}
		if ( get_page_by_path( $slug, OBJECT, get_post_types() ) || term_exists( $slug ) ) {
			return new WP_Error( 'vectro_slug_taken', __( 'Login URL slug is already used by a page, post or term on this site. Choose a different one.', 'vectro' ) );
		}
		return true;
	}

	/**
	 * Whether pretty permalinks are on. With plain or PATHINFO
	 * (/index.php/...) permalinks the web server never routes /slug to
	 * WordPress, so a custom login URL would lock everyone out.
	 *
	 * @return bool
	 */
	public static function pretty_permalinks_enabled() {
		$structure = (string) get_option( 'permalink_structure' );
		return '' !== $structure && 0 !== strpos( ltrim( $structure, '/' ), 'index.php' );
	}

	/**
	 * The raw request path, URL-decoded. Deliberately not passed through
	 * sanitize_text_field(), which strips percent-encoded octets: the path
	 * is only ever compared with a validated [a-z0-9-] slug or fixed strings.
	 *
	 * @return string
	 */
	private function request_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only against a validated slug / fixed strings; see docblock.
		return rawurldecode( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) );
	}

	/**
	 * A path relative to the site's home path and to its WordPress path
	 * (they differ when WordPress lives in its own directory), so
	 * subdirectory installs match the same way as root installs.
	 *
	 * @param string $path URL path.
	 * @return string[] Relative forms, without leading/trailing slashes.
	 */
	private static function relative_paths( $path ) {
		$path = trim( (string) $path, '/' );
		$out  = array();
		foreach ( array( home_url(), site_url() ) as $base ) {
			$base_path = trim( (string) wp_parse_url( $base, PHP_URL_PATH ), '/' );
			if ( '' === $base_path ) {
				$out[] = $path;
			} elseif ( $path === $base_path ) {
				$out[] = '';
			} elseif ( 0 === strpos( $path, $base_path . '/' ) ) {
				$out[] = substr( $path, strlen( $base_path ) + 1 );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Scripts that are never a browser-driven page view of wp-login.php or
	 * wp-admin: admin-ajax.php/admin-post.php expect a JSON/plain response
	 * or a legitimate redirect back to the caller, and wp-cron.php must
	 * never have its output/exit path altered. None of the custom-login-URL
	 * enforcement (redirect rewriting, the 404 responder) should run for
	 * these, since it would either corrupt an AJAX response or interrupt cron.
	 *
	 * @return bool
	 */
	private function is_noninteractive_script() {
		global $pagenow;
		return in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php', 'wp-cron.php' ), true );
	}

	/**
	 * Handle requests at the custom login slug and block direct wp-login.php access.
	 *
	 * - Custom slug  → load wp-login.php (login form, login POST, logout, etc.)
	 * - wp-login.php → the site's normal 404 for logged-out visitors (see
	 *   respond_not_found()), without revealing the slug. Logged-in users
	 *   (e.g. clicking Log Out) are left alone.
	 */
	public function handle_custom_login_url() {
		if ( $this->is_noninteractive_script() ) {
			return;
		}

		$slug  = (string) $this->s['custom_login_slug'];
		$paths = self::relative_paths( $this->request_path() );

		if ( in_array( 'wp-login.php', $paths, true ) ) {
			if ( is_user_logged_in() ) {
				return;
			}
			$this->respond_not_found();
			return;
		}

		if ( in_array( $slug, $paths, true ) ) {
			// wp-login.php sets these at file scope and reads them back as
			// globals (login_header(), login_footer()). Required from inside
			// a method they would otherwise be local, breaking e.g. the
			// session-expired re-login popup (interim login).
			global $error, $interim_login, $action, $user_login;

			// Serve the real login page at the custom slug.
			require_once ABSPATH . 'wp-login.php';
			exit;
		}
	}

	/**
	 * Answer a logged-out hit on the default login location with the site's
	 * normal 404, produced by WordPress's own pipeline, so whatever the site
	 * does for 404s (theme or page-builder 404, template_redirect handlers,
	 * conditionally loaded styles) happens here too.
	 *
	 * - Requests that will reach the template loader (routed through the
	 *   theme's index.php, WP_USE_THEMES): the main query is marked as a 404
	 *   via pre_handle_404 and WordPress carries on as usual.
	 * - wp-login.php itself never runs the template loader, so it gets a
	 *   no-cache redirect to a path that does not exist on the site, where
	 *   WordPress renders its normal 404. The slug is never in the response.
	 */
	private function respond_not_found() {
		if ( defined( 'WP_USE_THEMES' ) && WP_USE_THEMES ) {
			add_filter( 'pre_handle_404', array( $this, 'force_404' ), 10, 2 );
			return;
		}

		nocache_headers();
		wp_safe_redirect( self::not_found_url(), 302 );
		exit;
	}

	/**
	 * Pre_handle_404 filter: mark the main query as a 404 and send the 404
	 * status, exactly as core's WP::handle_404() would.
	 *
	 * @param bool     $preempt  Whether to short-circuit core's handling.
	 * @param WP_Query $wp_query The main query.
	 * @return bool
	 */
	public function force_404( $preempt, $wp_query ) {
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
		return true;
	}

	/**
	 * A path on this site that does not exist, used as the redirect target
	 * for wp-login.php and wp-admin. Stable per site, unrelated to the slug.
	 *
	 * @return string
	 */
	public static function not_found_url() {
		return home_url( '/' . substr( md5( 'vectro-not-found|' . home_url() ), 0, 16 ) . '/' );
	}

	/**
	 * Rewrite wp-login.php occurrences in site_url output.
	 *
	 * @param string $url    URL string.
	 * @param string $path   Path.
	 * @param string $scheme Scheme.
	 * @param int    $blog   Blog ID.
	 * @return string
	 */
	public function rewrite_login_url( $url, $path, $scheme, $blog = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassAfterLastUsed,Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress filter signature.
		$slug = sanitize_title( $this->s['custom_login_slug'] );
		if ( false !== strpos( $url, 'wp-login.php' ) ) {
			$url = str_replace( 'wp-login.php', $slug, $url );
		}
		return $url;
	}

	/**
	 * Rewrite login redirects.
	 *
	 * @param string $location Redirect URL.
	 * @param int    $status   HTTP status.
	 * @return string
	 */
	public function rewrite_login_redirect( $location, $status ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress filter signature.
		$slug = sanitize_title( $this->s['custom_login_slug'] );
		if ( false !== strpos( $location, 'wp-login.php' ) ) {
			$location = str_replace( 'wp-login.php', $slug, $location );
		}
		return $location;
	}

	/**
	 * Prevent wp-admin from leaking the custom login slug to logged-out visitors.
	 *
	 * When auth_redirect() fires in wp-admin it calls wp_login_url(), which
	 * already goes through our site_url filter and returns the custom slug URL.
	 * That URL would be sent as the Location header, revealing the slug.
	 * At priority 1 (before rewrite_login_redirect at priority 10) we detect
	 * this wp-admin → login-slug redirect and send it to not_found_url()
	 * instead, where WordPress renders the site's normal 404. wp-admin never
	 * runs the template loader, so it gets the same no-cache redirect as a
	 * direct hit on wp-login.php.
	 *
	 * The redirect_to parameter still works after successful login: the user
	 * POSTs to the custom slug (not wp-admin), so REQUEST_URI is the slug at
	 * that point and this filter does not fire.
	 *
	 * @param string $location Redirect destination URL.
	 * @param int    $status   HTTP status code.
	 * @return string
	 */
	public function intercept_admin_login_redirect( $location, $status ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress filter signature.
		if ( $this->is_noninteractive_script() ) {
			return $location;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		// Only intercept redirects whose origin is wp-admin.
		if ( false === strpos( $request_uri, '/wp-admin' ) ) {
			return $location;
		}

		$slug = (string) $this->s['custom_login_slug'];
		if ( '' === $slug ) {
			return $location;
		}

		// Match /secret exactly (not /secret-other or /secret/sub), relative
		// to the home/WordPress path so subdirectory installs match too.
		$parsed_path = (string) wp_parse_url( $location, PHP_URL_PATH );
		if ( '' !== $parsed_path && in_array( $slug, self::relative_paths( rawurldecode( $parsed_path ) ), true ) ) {
			nocache_headers();
			return wp_validate_redirect( self::not_found_url(), home_url( '/' ) );
		}

		return $location;
	}

	// =========================================================================
	// Feature: Hide login error messages
	// =========================================================================

	/**
	 * Replace specific login error messages with a generic one.
	 *
	 * Prevents username enumeration via the login form error text.
	 */
	private function init_hide_login_errors() {
		if ( empty( $this->s['hide_login_errors'] ) ) {
			return;
		}

		add_filter( 'login_errors', array( $this, 'generic_login_error' ) );
	}

	/**
	 * Return a generic error message for all login failures.
	 *
	 * @return string
	 */
	public function generic_login_error() {
		return __( 'Incorrect username or password. Please try again.', 'vectro' );
	}

	// =========================================================================
	// Features 3, 4, 5, 6: Hardening
	// =========================================================================

	/**
	 * Wire up hardening hooks.
	 */
	private function init_hardening() {
		// Feature 3: Disable XML-RPC.
		// Blocks XML-RPC fully, not just its login methods. Skipped when a
		// plugin that needs XML-RPC (e.g. Jetpack) is detected, unless the
		// site owner overrides that on the Compatibility tab.
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'disable_xmlrpc' ) && ! empty( $this->s['disable_xmlrpc'] ) ) {
			add_action( 'init', array( $this, 'block_xmlrpc_request' ), 0 );
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array', PHP_INT_MAX );
			add_filter( 'wp_headers', array( $this, 'remove_x_pingback' ) );
			add_action( 'send_headers', array( $this, 'remove_x_pingback_header' ), PHP_INT_MAX );
			add_filter( 'bloginfo_url', array( $this, 'remove_pingback_url' ), 10, 2 );
			remove_action( 'wp_head', 'rsd_link' );
		}

		// Feature 4: Disable file editor (must be set before WP loads editor).
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'disable_file_editor' ) && ! empty( $this->s['disable_file_editor'] ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}

		// Feature 5: Hide WordPress version.
		if ( ! empty( $this->s['hide_wp_version'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_filter( 'style_loader_src', array( $this, 'strip_version_query' ), 9999 );
			add_filter( 'script_loader_src', array( $this, 'strip_version_query' ), 9999 );
		}

		// Feature 6: Security headers.
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'security_headers' ) && ! empty( $this->s['security_headers'] ) ) {
			add_action( 'send_headers', array( $this, 'send_security_headers' ) );
		}
	}

	/**
	 * Remove X-Pingback response header.
	 *
	 * @param string[] $headers Response headers.
	 * @return string[]
	 */
	public function remove_x_pingback( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Remove an X-Pingback header a theme or plugin sent with header().
	 */
	public function remove_x_pingback_header() {
		if ( ! headers_sent() ) {
			header_remove( 'X-Pingback' );
		}
	}

	/**
	 * Return an empty pingback URL so themes print no xmlrpc.php pingback link.
	 *
	 * @param string $output URL being returned by bloginfo().
	 * @param string $show   Requested bloginfo key.
	 * @return string
	 */
	public function remove_pingback_url( $output, $show ) {
		return 'pingback_url' === $show ? '' : $output;
	}

	/**
	 * Answer every request to xmlrpc.php with a 403 before any method,
	 * including system.multicall, is dispatched.
	 */
	public function block_xmlrpc_request() {
		if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
			return;
		}

		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html__( 'XML-RPC services are disabled on this site.', 'vectro' );
		exit;
	}

	/**
	 * Strip ?ver= from a CSS/JS URL only when it equals the WordPress core
	 * version, so the core version isn't exposed. Plugin and theme asset
	 * versions are left intact so browsers still fetch updated files.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_version_query( $src ) {
		if ( ! is_string( $src ) || false === strpos( $src, 'ver=' ) ) {
			return $src;
		}

		$query = wp_parse_url( $src, PHP_URL_QUERY );
		if ( ! is_string( $query ) ) {
			return $src;
		}

		parse_str( $query, $args );
		if ( isset( $args['ver'] ) && get_bloginfo( 'version' ) === $args['ver'] ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	/**
	 * Output security response headers.
	 */
	public function send_security_headers() {
		// TODO: Multisite : Headers are sent per-request for the current subsite only.
		// If a network admin expects headers to apply across all subsites they must
		// activate Vectro (and enable this feature) on each site individually.
		// X-Frame-Options: SAMEORIGIN may also need review for cross-domain multisite
		// setups where the admin bar is embedded from the main site.
		if ( headers_sent() ) {
			return;
		}

		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-XSS-Protection: 1; mode=block' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: geolocation=(), microphone=(), camera=()' );
	}

	// =========================================================================
	// Feature 7: Block author enumeration
	// =========================================================================

	/**
	 * Wire up author enumeration blocking.
	 */
	private function init_author_enumeration_block() {
		if ( Vectro_Compat::is_feature_blocked( $this->slug, 'block_author_scanning' ) ) {
			return;
		}
		if ( empty( $this->s['block_author_scanning'] ) ) {
			return;
		}

		add_action( 'init', array( $this, 'block_author_scan' ), 1 );

		// Runs after REST authentication has finished, so cookie (with nonce)
		// and application password requests already have a current user.
		add_filter( 'rest_request_before_callbacks', array( $this, 'block_rest_user_enumeration' ), 10, 3 );
	}

	/**
	 * Return a 401 for logged-out requests to the /wp/v2/users routes.
	 *
	 * Matched on the users controller and, as a fallback, on the route
	 * (case-insensitive, like core's own route matching). Authenticated
	 * requests, including the block editor and application password
	 * clients, are passed through unchanged.
	 *
	 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result so far.
	 * @param array                                            $handler  Route handler.
	 * @param WP_REST_Request                                  $request  Request.
	 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
	 */
	public function block_rest_user_enumeration( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || is_user_logged_in() ) {
			return $response;
		}

		$callback = isset( $handler['callback'] ) ? $handler['callback'] : null;
		$is_users = is_array( $callback ) && isset( $callback[0] ) && $callback[0] instanceof WP_REST_Users_Controller;

		if ( ! $is_users && is_object( $request ) && method_exists( $request, 'get_route' ) ) {
			$is_users = 1 === preg_match( '#^/+wp/v2/users(/|$)#i', (string) $request->get_route() );
		}

		if ( ! $is_users ) {
			return $response;
		}

		return new WP_Error(
			'rest_user_cannot_view',
			__( 'Sorry, you are not allowed to list users.', 'vectro' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Redirect ?author=N requests to the homepage.
	 */
	public function block_author_scan() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- detecting ?author= in URL, no form submission.
		if ( ! is_admin() && isset( $_GET['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	// =========================================================================
	// Feature 8: Restrict REST API
	// =========================================================================

	/**
	 * Wire up REST API restriction.
	 */
	private function init_rest_api_restriction() {
		if ( empty( $this->s['restrict_rest_api'] ) ) {
			return;
		}

		add_filter( 'rest_authentication_errors', array( $this, 'restrict_rest_api' ) );
	}

	/**
	 * Return a WP_Error for unauthenticated REST requests.
	 *
	 * @param WP_Error|null|bool $result Existing result.
	 * @return WP_Error|null|bool
	 */
	public function restrict_rest_api( $result ) {
		if ( ! empty( $result ) ) {
			return $result;
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'REST API access is restricted to authenticated users.', 'vectro' ),
				array( 'status' => 401 )
			);
		}

		return $result;
	}

	// =========================================================================
	// Feature 10: Daily security scan
	// =========================================================================

	/**
	 * Schedule the daily scan cron if auto-scan is enabled.
	 */
	private function init_daily_scan() {
		// The daily event runs the scan (when on) and prunes stale login
		// limiter rows (when the limiter is on).
		if ( empty( $this->s['daily_scan'] ) && ! $this->limiter_enabled() ) {
			if ( wp_next_scheduled( 'vectro_daily_scan' ) ) {
				wp_clear_scheduled_hook( 'vectro_daily_scan' );
			}
			return;
		}

		add_action( 'vectro_daily_scan', array( $this, 'run_daily_tasks' ) );

		if ( ! wp_next_scheduled( 'vectro_daily_scan' ) ) {
			wp_schedule_event( time(), 'daily', 'vectro_daily_scan' );
		}
	}

	/**
	 * Daily cron callback: security scan (if enabled) and lockout pruning
	 * (if the login limiter is enabled).
	 */
	public function run_daily_tasks() {
		if ( $this->limiter_enabled() ) {
			$this->prune_lockouts();
		}
		if ( ! empty( $this->s['daily_scan'] ) ) {
			$this->run_security_scan();
		}
	}

	/**
	 * Run the security scan, score the site, and persist results.
	 *
	 * @return array Array with 'score' (0-100) and 'issues' (string[]).
	 */
	public function run_security_scan() {
		$issues   = array();
		$deducts  = 0;
		$per_item = 15;

		// Check: debug mode enabled.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$issues[] = __( 'WP_DEBUG is enabled. Disable on production.', 'vectro' );
			$deducts += $per_item;
		}

		// Check: default "admin" username exists.
		if ( get_user_by( 'login', 'admin' ) ) {
			$issues[] = __( 'A user with the login "admin" exists. Rename it to something unique.', 'vectro' );
			$deducts += $per_item;
		}

		// Check: DB prefix is default.
		global $wpdb;
		if ( 'wp_' === $wpdb->prefix ) {
			$issues[] = __( 'Database table prefix is set to "wp_". Consider changing it.', 'vectro' );
			$deducts += 10;
		}

		// Check: SSL not in use. Skipped when a dedicated SSL plugin (e.g.
		// Really Simple SSL) is active — all other checks still run.
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'ssl_check' ) && ! is_ssl() ) {
			$issues[] = __( 'Site is not served over HTTPS. Enable SSL to protect data in transit.', 'vectro' );
			$deducts += $per_item;
		}

		// Check: file editor still enabled (feature 4 not used).
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$issues[] = __( 'Theme/plugin file editor is enabled. Disable it via Vectro Security settings.', 'vectro' );
			$deducts += 10;
		}

		// Check: wp-config.php permissions (Unix only).
		$config = ABSPATH . 'wp-config.php';
		if ( file_exists( $config ) && function_exists( 'fileperms' ) ) {
			$perms = substr( sprintf( '%o', fileperms( $config ) ), -4 );
			if ( in_array( $perms, array( '0777', '0666', '0644' ), true ) ) {
				$issues[] = sprintf(
					/* translators: %s: file permissions */
					__( 'wp-config.php has loose permissions (%s). Recommended: 0400 or 0440.', 'vectro' ),
					$perms
				);
				$deducts += 10;
			}
		}

		$score   = max( 0, 100 - $deducts );
		$results = array(
			'score'  => $score,
			'issues' => $issues,
			'time'   => current_time( 'mysql' ),
		);

		update_option( 'wn_vectro_security_scan_results', $results );
		Vectro_Settings::log( 'security', "Security scan complete. Score: {$score}/100.", 'info' );

		return $results;
	}

	/**
	 * Return the most recent scan results (or an empty array).
	 *
	 * @return array
	 */
	public function get_scan_results() {
		return get_option( 'wn_vectro_security_scan_results', array() );
	}
}
