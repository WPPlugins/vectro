<?php
/**
 * Vectro Admin: dashboard, module settings, AJAX handlers.
 *
 * Page structure:
 *   Dashboard   - module cards, quick stats, compat notice
 *   Security    - per-feature toggles (free + locked Pro)
 *   Performance - per-feature toggles (free + locked Pro)
 *   Maintenance - per-feature toggles
 *   Compat      - conflict overview + override toggles
 *   Logs        - activity log table (filterable)
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Admin
 */
class Vectro_Admin {

	/**
	 * Core plugin instance.
	 *
	 * @var Vectro_Core
	 */
	private $core;

	/**
	 * Constructor.
	 *
	 * @param Vectro_Core $core Core instance.
	 */
	public function __construct( $core ) {
		$this->core = $core;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_compat_admin_notice' ) );

		// AJAX handlers.
		add_action( 'wp_ajax_vectro_toggle_module', array( $this, 'ajax_toggle_module' ) );
		add_action( 'wp_ajax_vectro_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_vectro_run_cleanup', array( $this, 'ajax_run_cleanup' ) );
		add_action( 'wp_ajax_vectro_run_scan', array( $this, 'ajax_run_scan' ) );
		add_action( 'wp_ajax_vectro_set_compat_override', array( $this, 'ajax_set_compat_override' ) );
		add_action( 'wp_ajax_vectro_clear_logs', array( $this, 'ajax_clear_logs' ) );
		add_action( 'wp_ajax_vectro_clear_debug_log', array( $this, 'ajax_clear_debug_log' ) );
		add_action( 'wp_ajax_vectro_dismiss_multisite_notice', array( $this, 'ajax_dismiss_multisite_notice' ) );
	}

	// =========================================================================
	// Menu + assets
	// =========================================================================

	/**
	 * Register the top-level admin menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Vectro', 'vectro' ),
			__( 'Vectro', 'vectro' ),
			'manage_options',
			'vectro',
			array( $this, 'render_page' ),
			$this->menu_icon_svg(),
			80
		);

		add_submenu_page(
			'vectro',
			__( 'Dashboard', 'vectro' ),
			__( 'Dashboard', 'vectro' ),
			'manage_options',
			'vectro',
			''
		);
	}

	/**
	 * Is the current admin screen one of Vectro's own pages?
	 *
	 * @return bool
	 */
	public static function is_vectro_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && 'toplevel_page_vectro' === $screen->id;
	}

	/**
	 * Output a compatibility notice when conflicts exist.
	 *
	 * Shown only on Vectro's own admin screen (never site-wide), dismissible,
	 * and it disappears by itself once no overlapping plugin is detected.
	 * Not shown on the Compatibility tab, which already lists the details.
	 */
	public function render_compat_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_vectro_screen() ) {
			return;
		}

		if ( 'compat' === self::current_tab() ) {
			return;
		}

		$conflicts = Vectro_Compat::get_detected_plugins();
		if ( empty( $conflicts ) ) {
			return;
		}

		$count = count( $conflicts );
		printf(
			'<div class="notice notice-info is-dismissible"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Vectro:', 'vectro' ),
			esc_html(
				sprintf(
					/* translators: %d: number of detected plugins with overlapping features */
					_n(
						'Detected %d plugin with overlapping features and adjusted automatically.',
						'Detected %d plugins with overlapping features and adjusted automatically.',
						$count,
						'vectro'
					),
					$count
				)
			),
			esc_url( admin_url( 'admin.php?page=vectro&tab=compat' ) ),
			esc_html__( 'View details →', 'vectro' )
		);
	}

	/**
	 * Return the menu SVG icon as a data URI.
	 *
	 * @return string
	 */
	private function menu_icon_svg() {
		$svg = '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="#a7aaad"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Enqueue admin CSS and JS only on Vectro pages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_vectro' !== $hook ) {
			return;
		}

		// Media Library modal for the maintenance page logo picker.
		wp_enqueue_media();

		wp_enqueue_style(
			'vectro-admin',
			VECTRO_URL . 'admin/css/admin.css',
			array(),
			VECTRO_VERSION
		);

		wp_enqueue_script(
			'vectro-admin',
			VECTRO_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			VECTRO_VERSION,
			true
		);

		wp_localize_script(
			'vectro-admin',
			'vectroData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'vectro_admin' ),
				'i18n'    => array(
					'saving'             => __( 'Saving…', 'vectro' ),
					'saved'              => __( 'Saved.', 'vectro' ),
					'error'              => __( 'Error. Please try again.', 'vectro' ),
					'running'            => __( 'Running…', 'vectro' ),
					'confirm_clear_logs' => __( 'Clear all activity logs?', 'vectro' ),
				),
			)
		);
	}

	// =========================================================================
	// Page router
	// =========================================================================

	/**
	 * The tab requested in ?tab=, resolved to a known tab slug.
	 *
	 * "compatibility" is accepted as an alias for the Compatibility tab;
	 * any other unknown value falls back to the Dashboard.
	 *
	 * @return string
	 */
	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab navigation.
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$aliases = array( 'compatibility' => 'compat' );
		if ( isset( $aliases[ $tab ] ) ) {
			$tab = $aliases[ $tab ];
		}
		$allowed = array( 'dashboard', 'security', 'performance', 'maintenance', 'compat', 'logs' );
		return in_array( $tab, $allowed, true ) ? $tab : 'dashboard';
	}

	/**
	 * Main page callback, routes to the correct tab renderer.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'vectro' ) );
		}

		$tab = self::current_tab();
		?>
		<div class="vectro-wrap">

			<header class="vectro-header">
				<div class="vectro-brand">
					<svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="currentColor"/></svg>
					<span class="vectro-brand-name"><?php esc_html_e( 'Vectro', 'vectro' ); ?></span>
					<span class="vectro-version"><?php echo esc_html( VECTRO_VERSION ); ?></span>
				</div>
				<nav class="vectro-nav" aria-label="<?php esc_attr_e( 'Vectro navigation', 'vectro' ); ?>">
					<?php
					$tabs = array(
						'dashboard'   => __( 'Dashboard', 'vectro' ),
						'security'    => __( 'Security', 'vectro' ),
						'performance' => __( 'Performance', 'vectro' ),
						'maintenance' => __( 'Maintenance', 'vectro' ),
						'compat'      => __( 'Compatibility', 'vectro' ),
						'logs'        => __( 'Logs', 'vectro' ),
					);
					foreach ( $tabs as $slug => $label ) {
						printf(
							'<a href="%s" class="vectro-nav-link%s">%s</a>',
							esc_url( admin_url( 'admin.php?page=vectro&tab=' . $slug ) ),
							( $tab === $slug ) ? ' active' : '',
							esc_html( $label )
						);
					}
					?>
				</nav>
			</header>

			<main class="vectro-main">
				<?php
				switch ( $tab ) {
					case 'security':
						$this->render_security_tab();
						break;
					case 'performance':
						$this->render_performance_tab();
						break;
					case 'maintenance':
						$this->render_maintenance_tab();
						break;
					case 'compat':
						$this->render_compat_tab();
						break;
					case 'logs':
						$this->render_logs_tab();
						break;
					default:
						$this->render_dashboard();
				}
				?>
			</main>

		</div>
		<?php
	}

	// =========================================================================
	// Dashboard
	// =========================================================================

	/**
	 * Render the main dashboard: module cards + quick stats.
	 */
	private function render_dashboard() {
		$modules = $this->core->get_modules();
		$loaded  = $this->core->get_loaded_modules();
		$scan    = get_option( 'wn_vectro_security_scan_results', array() );
		$cleanup = get_option( 'wn_vectro_last_cleanup', array() );

		// One-line note that Site Setup and Diagnostics exist in Vectro Pro.
		Vectro_Pro_Bridge::render_dashboard_pro_notice();

		// Modules bundled with this plugin have a tab on this page; modules
		// registered by an add-on via `vectro_modules` link to their own page
		// (or to the `settings_url` they register).
		$bundled_tabs = array( 'security', 'performance', 'maintenance' );
		?>

		<div class="vectro-section">
			<h2><?php esc_html_e( 'Modules', 'vectro' ); ?></h2>
			<p class="vectro-desc"><?php esc_html_e( 'Enable or disable modules. Disabled modules load zero code.', 'vectro' ); ?></p>

			<div class="vectro-module-grid">
				<?php
				foreach ( $modules as $slug => $mod ) :
					$is_active = $this->core->is_module_active( $slug );
					if ( ! empty( $mod['settings_url'] ) ) {
						$settings_url = $mod['settings_url'];
					} elseif ( in_array( $slug, $bundled_tabs, true ) ) {
						$settings_url = admin_url( 'admin.php?page=vectro&tab=' . $slug );
					} else {
						$settings_url = admin_url( 'admin.php?page=vectro-' . $slug );
					}
					?>
				<div class="vectro-module-card<?php echo $is_active ? ' is-active' : ''; ?>">
					<div class="vectro-module-card-top">
						<span class="vectro-module-icon" aria-hidden="true"><?php echo $this->icon_svg( $mod['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<label class="vectro-toggle" title="<?php echo $is_active ? esc_attr__( 'Disable module', 'vectro' ) : esc_attr__( 'Enable module', 'vectro' ); ?>">
							<input type="checkbox"
								class="vectro-module-toggle"
								data-module="<?php echo esc_attr( $slug ); ?>"
								<?php checked( $is_active ); ?> />
							<span class="vectro-toggle-track"></span>
						</label>
					</div>
					<h3 class="vectro-module-name"><?php echo esc_html( $mod['label'] ); ?></h3>
					<p class="vectro-module-desc"><?php echo esc_html( $mod['description'] ); ?></p>
					<a href="<?php echo esc_url( $settings_url ); ?>"
						class="vectro-module-link"
						<?php
						if ( ! $is_active ) :
							?>
							hidden<?php endif; ?>>
						<?php esc_html_e( 'Configure →', 'vectro' ); ?>
					</a>
				</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="vectro-stats-row">
			<div class="vectro-stat-card">
				<div class="vectro-stat-value<?php echo isset( $scan['score'] ) ? ( $scan['score'] >= 70 ? ' is-good' : ' is-warn' ) : ''; ?>">
					<?php if ( isset( $scan['score'] ) ) : ?>
						<?php echo esc_html( absint( $scan['score'] ) . '%' ); ?>
					<?php else : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=vectro&tab=security' ) ); ?>" class="vectro-stat-run-link"><?php esc_html_e( 'Run scan', 'vectro' ); ?></a>
					<?php endif; ?>
				</div>
				<div class="vectro-stat-label"><?php esc_html_e( 'Security Score', 'vectro' ); ?></div>
				<?php if ( isset( $scan['time'] ) ) : ?>
					<div class="vectro-stat-meta">
						<?php
						printf(
							/* translators: %s: time ago */
							esc_html__( 'Last scan: %s ago', 'vectro' ),
							esc_html( human_time_diff( strtotime( $scan['time'] ) ) )
						);
						?>
					</div>
				<?php endif; ?>
			</div>

			<div class="vectro-stat-card">
				<div class="vectro-stat-value" id="vectro-stat-active-modules">
					<?php
					$active_count = $this->core->get_active_registered_count();
					echo esc_html( $active_count . '/' . count( $modules ) );
					?>
				</div>
				<div class="vectro-stat-label"><?php esc_html_e( 'Active Modules', 'vectro' ); ?></div>
			</div>

			<div class="vectro-stat-card">
				<div class="vectro-stat-value">
					<?php
					echo isset( $cleanup['time'] )
					? esc_html(
						sprintf(
							/* translators: %s: time difference, e.g. "5 minutes" */
							__( '%s ago', 'vectro' ),
							human_time_diff( strtotime( $cleanup['time'] ) )
						)
					)
					: esc_html__( 'Never', 'vectro' );
					?>
				</div>
				<div class="vectro-stat-label"><?php esc_html_e( 'Last Cleanup', 'vectro' ); ?></div>
			</div>
		</div>
		<?php
	}

	// =========================================================================
	// Security tab
	// =========================================================================

	/**
	 * Render the Security module settings tab.
	 */
	private function render_security_tab() {
		if ( ! $this->core->is_module_active( 'security' ) ) {
			$this->render_module_disabled_notice( 'security' );
			return;
		}

		$loaded   = $this->core->get_loaded_modules();
		$module   = isset( $loaded['security'] ) ? $loaded['security'] : null;
		$defaults = $module ? $module->get_defaults() : array();
		$s        = Vectro_Settings::get_all( 'security', $defaults );
		$scan     = $module ? $module->get_scan_results() : array();
		$compat   = 'security';
		?>
		<div class="vectro-section">
			<div class="vectro-section-hd">
				<h2><?php esc_html_e( 'Security', 'vectro' ); ?></h2>
				<button type="button" class="vectro-btn vectro-btn-sm" id="vectro-run-scan">
					<?php esc_html_e( 'Run Scan Now', 'vectro' ); ?>
				</button>
			</div>

			<?php if ( ! empty( $scan['score'] ) ) : ?>
			<div class="vectro-scan-summary <?php echo ( $scan['score'] >= 70 ) ? 'is-good' : 'is-warn'; ?>">
				<strong><?php echo esc_html( absint( $scan['score'] ) ); ?>/100</strong>
				<?php if ( ! empty( $scan['issues'] ) ) : ?>
					<ul class="vectro-issue-list">
						<?php foreach ( $scan['issues'] as $issue ) : ?>
							<li><?php echo esc_html( $issue ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<span><?php esc_html_e( 'No issues found.', 'vectro' ); ?></span>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<form id="vectro-security-form" data-module="security">

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Login Protection', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'limit_login', __( 'Limit Login Attempts', 'vectro' ), __( 'Block IPs after repeated failed login attempts.', 'vectro' ), $s, $compat );
					$this->field_number( 'max_attempts', __( 'Max Attempts', 'vectro' ), __( 'Number of failed attempts before lockout.', 'vectro' ), $s, 1, 20 );
					$this->field_number( 'lockout_duration', __( 'Lockout Duration (minutes)', 'vectro' ), __( 'How long to block the IP after too many attempts.', 'vectro' ), $s, 5, 1440 );
					$this->field_toggle( 'custom_login_url', __( 'Custom Login URL', 'vectro' ), __( 'Hide wp-login.php behind a custom URL slug.', 'vectro' ), $s, $compat );
					$this->field_text(
						'custom_login_slug',
						__( 'Login URL Slug', 'vectro' ),
						__( 'e.g. "my-login" → yoursite.com/my-login. Lowercase letters, numbers and hyphens, at least 4 characters; not a WordPress path or an existing page, post or term slug.', 'vectro' ),
						$s,
						__( 'Locked out? Add define( \'VECTRO_DISABLE_LOGIN_URL\', true ); to wp-config.php, or rename the vectro plugin folder.', 'vectro' )
					);
					if ( class_exists( 'Vectro_Security' ) && ! Vectro_Security::pretty_permalinks_enabled() ) {
						printf(
							'<div class="vectro-notice vectro-notice-warn"><p>%s</p></div>',
							esc_html__( 'Custom Login URL is unavailable: your site uses plain permalinks, so the web server would never pass the custom URL to WordPress. Choose any structure except "Plain" under Settings → Permalinks to use it.', 'vectro' )
						);
					}
					if ( defined( 'VECTRO_DISABLE_LOGIN_URL' ) && VECTRO_DISABLE_LOGIN_URL ) {
						printf(
							'<div class="vectro-notice vectro-notice-warn"><p>%s</p></div>',
							esc_html__( 'VECTRO_DISABLE_LOGIN_URL is set in wp-config.php, so the custom login URL is off and wp-login.php works normally. Remove the constant to turn it back on.', 'vectro' )
						);
					}
					$this->field_toggle( 'hide_login_errors', __( 'Hide Login Error Messages', 'vectro' ), __( 'Replaces specific username/password error messages with a generic one so attackers can\'t confirm whether a username exists.', 'vectro' ), $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Hardening', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'disable_xmlrpc', __( 'Disable XML-RPC', 'vectro' ), __( 'Block all XML-RPC requests (403), and remove the X-Pingback header and RSD/pingback links.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'disable_file_editor', __( 'Disable File Editor', 'vectro' ), __( 'Remove the theme/plugin file editor from wp-admin.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'hide_wp_version', __( 'Hide WordPress Version', 'vectro' ), __( 'Removes the generator tag, and removes ?ver= from asset URLs only where it matches the WordPress version. Plugin and theme asset versions are kept.', 'vectro' ), $s );
					$this->field_toggle( 'security_headers', __( 'Security Headers', 'vectro' ), __( 'Adds X-Frame-Options, X-Content-Type-Options, XSS protection, Referrer-Policy, and Permissions-Policy.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'block_author_scanning', __( 'Block Author Enumeration', 'vectro' ), __( 'Redirects ?author=N requests and returns a 401 for logged-out requests to the /wp/v2/users REST routes, so usernames cannot be discovered.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'restrict_rest_api', __( 'Restrict REST API', 'vectro' ), __( 'Require authentication for all REST API requests.', 'vectro' ), $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Alerts & Scan', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'email_alerts', __( 'Email Alerts', 'vectro' ), __( 'Sends an email on every administrator login and on every lockout.', 'vectro' ), $s );
					$this->field_text( 'alert_email', __( 'Alert Email', 'vectro' ), __( 'Leave blank to use the site admin email address.', 'vectro' ), $s );
					$this->field_toggle( 'daily_scan', __( 'Daily Security Scan', 'vectro' ), __( 'Automatically scan and score your site every day.', 'vectro' ), $s );
					?>
				</div>

				<?php
				$this->render_pro_features_card(
					array(
						__( 'Two-factor authentication (email code for admin users)', 'vectro' ),
						__( 'File change monitoring (detect unauthorised modifications)', 'vectro' ),
						__( 'IP blocklist / allowlist (manual IP management)', 'vectro' ),
						__( 'Country blocking via GeoIP', 'vectro' ),
						__( 'Login activity log (full history with details)', 'vectro' ),
						__( 'Password strength enforcement', 'vectro' ),
						__( 'Login page customiser (logo, colours, background)', 'vectro' ),
					),
					'vectro-security-pro',
					__( 'Coming soon to Vectro Pro: malware scanner.', 'vectro' )
				);
				?>

				<div class="vectro-save-bar">
					<button type="submit" class="vectro-btn vectro-btn-primary">
						<?php esc_html_e( 'Save Security Settings', 'vectro' ); ?>
					</button>
					<span class="vectro-save-status" aria-live="polite"></span>
				</div>

			</form>

			<?php Vectro_Pro_Bridge::render_upgrade_prompt(); ?>
		</div>
		<?php
	}

	// =========================================================================
	// Performance tab
	// =========================================================================

	/**
	 * Render the Performance module settings tab.
	 */
	private function render_performance_tab() {
		if ( ! $this->core->is_module_active( 'performance' ) ) {
			$this->render_module_disabled_notice( 'performance' );
			return;
		}

		$loaded   = $this->core->get_loaded_modules();
		$module   = isset( $loaded['performance'] ) ? $loaded['performance'] : null;
		$defaults = $module ? $module->get_defaults() : array();
		$s        = Vectro_Settings::get_all( 'performance', $defaults );
		$stats    = $module ? $module->get_db_stats() : array();
		$cleanup  = get_option( 'wn_vectro_last_cleanup', array() );
		$compat   = 'performance';
		?>
		<div class="vectro-section">
			<div class="vectro-section-hd">
				<h2><?php esc_html_e( 'Performance', 'vectro' ); ?></h2>
				<button type="button" class="vectro-btn vectro-btn-sm" id="vectro-run-cleanup">
					<?php esc_html_e( 'Run Cleanup Now', 'vectro' ); ?>
				</button>
			</div>

			<?php if ( ! empty( $stats ) ) : ?>
			<div class="vectro-db-stats">
				<?php
				$stat_items = array(
					__( 'Revisions', 'vectro' )   => $stats['revisions'],
					__( 'Auto-drafts', 'vectro' ) => $stats['auto_drafts'],
					__( 'Trashed', 'vectro' )     => $stats['trash_posts'],
					__( 'Spam', 'vectro' )        => $stats['spam'],
					__( 'Transients', 'vectro' )  => $stats['transients'],
					__( 'DB Size', 'vectro' )     => $stats['db_size'],
				);
				foreach ( $stat_items as $label => $value ) :
					?>
					<div class="vectro-db-stat">
						<span class="vectro-db-stat-value"><?php echo esc_html( $value ); ?></span>
						<span class="vectro-db-stat-label"><?php echo esc_html( $label ); ?></span>
					</div>
				<?php endforeach; ?>
				<?php if ( ! empty( $cleanup['time'] ) ) : ?>
					<div class="vectro-db-stat">
						<span class="vectro-db-stat-value"><?php echo esc_html( human_time_diff( strtotime( $cleanup['time'] ) ) ); ?> <?php esc_html_e( 'ago', 'vectro' ); ?></span>
						<span class="vectro-db-stat-label"><?php esc_html_e( 'Last Cleanup', 'vectro' ); ?></span>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<form id="vectro-performance-form" data-module="performance">
				<div id="vectro-cleanup-result" class="vectro-inline-result" style="display:none"></div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Database Cleanup', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'clean_revisions', __( 'Clean Post Revisions', 'vectro' ), '', $s, $compat );
					$this->field_number( 'revisions_to_keep', __( 'Revisions to Keep', 'vectro' ), __( '0 = delete all revisions.', 'vectro' ), $s, 0, 50 );
					$this->field_toggle( 'clean_auto_drafts', __( 'Clean Auto-drafts', 'vectro' ), '', $s );
					$this->field_toggle( 'clean_trashed_posts', __( 'Clean Trashed Posts', 'vectro' ), '', $s );
					$this->field_toggle( 'clean_spam_comments', __( 'Clean Spam Comments', 'vectro' ), '', $s );
					$this->field_toggle( 'clean_trash_comments', __( 'Clean Trashed Comments', 'vectro' ), '', $s );
					$this->field_toggle( 'clean_transients', __( 'Clean Expired Transients', 'vectro' ), '', $s );
					$this->field_toggle( 'optimize_tables', __( 'Optimise Database Tables', 'vectro' ), __( 'Runs OPTIMIZE TABLE on all WordPress tables.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'auto_cleanup', __( 'Scheduled Auto-cleanup', 'vectro' ), '', $s );
					$this->field_select(
						'cleanup_frequency',
						__( 'Cleanup Frequency', 'vectro' ),
						'',
						$s,
						array(
							'daily'  => __( 'Daily', 'vectro' ),
							'weekly' => __( 'Weekly', 'vectro' ),
						)
					);
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Asset Optimisation', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'disable_emojis', __( 'Disable WordPress Emojis', 'vectro' ), __( 'Removes the emoji detection script (~10 KB).', 'vectro' ), $s, $compat );
					$this->field_toggle( 'disable_embeds', __( 'Disable oEmbed / Embeds', 'vectro' ), __( 'Removes the wp-embed.js script.', 'vectro' ), $s, $compat );
					$this->field_toggle(
						'remove_query_strings',
						__( 'Remove Query Strings', 'vectro' ),
						__( 'Removes ?ver= from CSS and JS asset URLs.', 'vectro' ),
						$s,
						$compat,
						__( 'Stops browsers from getting updated CSS and JavaScript after updates. Only use this if you have a specific reason.', 'vectro' )
					);
					$this->field_toggle( 'defer_js', __( 'Defer JavaScript', 'vectro' ), __( 'Adds defer attribute to script tags (excludes jQuery).', 'vectro' ), $s, $compat );
					$this->field_toggle( 'disable_dashicons', __( 'Disable Dashicons (Frontend)', 'vectro' ), __( 'Removes Dashicons CSS for non-logged-in visitors.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'remove_rsd_link', __( 'Remove RSD Link', 'vectro' ), '', $s );
					$this->field_toggle( 'remove_wlwmanifest', __( 'Remove WLW Manifest', 'vectro' ), '', $s );
					$this->field_toggle( 'remove_shortlink', __( 'Remove Shortlink', 'vectro' ), '', $s );
					$this->field_toggle( 'remove_feed_links', __( 'Remove RSS Feed Links', 'vectro' ), '', $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Media & Heartbeat', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'lazy_load_images', __( 'Lazy Load Images', 'vectro' ), __( 'Adds native loading="lazy" to images.', 'vectro' ), $s, $compat );
					$this->field_toggle( 'lazy_load_iframes', __( 'Lazy Load iFrames', 'vectro' ), __( 'Fallback only: adds loading="lazy" to iframes in post content when WordPress is not already lazy-loading them.', 'vectro' ), $s );
					$this->field_toggle( 'heartbeat_control', __( 'Heartbeat Control', 'vectro' ), __( 'Reduce the admin heartbeat interval to save server resources.', 'vectro' ), $s, $compat );
					$this->field_number( 'heartbeat_frequency', __( 'Heartbeat Interval (seconds)', 'vectro' ), __( 'Default is 60 s. Minimum is 15 s (the WordPress floor).', 'vectro' ), $s, 15, 300 );
					$this->field_toggle( 'heartbeat_disable_frontend', __( 'Disable Heartbeat on Frontend', 'vectro' ), __( 'Completely disables heartbeat for site visitors.', 'vectro' ), $s, $compat );
					?>
				</div>

				<?php
				$this->render_pro_features_card(
					array(
						__( 'Minify HTML output', 'vectro' ),
						__( 'Minify inline CSS and JS', 'vectro' ),
						__( 'Preload key assets (fonts, critical CSS)', 'vectro' ),
						__( 'DNS prefetch for external resources', 'vectro' ),
						__( 'Serve Google Fonts locally', 'vectro' ),
						__( 'WooCommerce script/style optimisation (shop pages only)', 'vectro' ),
						__( 'Disable cart fragments on non-shop pages', 'vectro' ),
					),
					'vectro-performance-pro'
				);
				?>

				<div class="vectro-save-bar">
					<button type="submit" class="vectro-btn vectro-btn-primary">
						<?php esc_html_e( 'Save Performance Settings', 'vectro' ); ?>
					</button>
					<span class="vectro-save-status" aria-live="polite"></span>
				</div>

			</form>

			<?php Vectro_Pro_Bridge::render_upgrade_prompt(); ?>
		</div>
		<?php
	}

	// =========================================================================
	// Maintenance tab
	// =========================================================================

	/**
	 * Render the Maintenance module settings tab.
	 */
	private function render_maintenance_tab() {
		if ( ! $this->core->is_module_active( 'maintenance' ) ) {
			$this->render_module_disabled_notice( 'maintenance' );
			return;
		}

		$loaded   = $this->core->get_loaded_modules();
		$module   = isset( $loaded['maintenance'] ) ? $loaded['maintenance'] : null;
		$defaults = $module ? $module->get_defaults() : array();
		$s        = Vectro_Settings::get_all( 'maintenance', $defaults );
		?>
		<div class="vectro-section">
			<h2><?php esc_html_e( 'Maintenance', 'vectro' ); ?></h2>

			<form id="vectro-maintenance-form" data-module="maintenance">

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Auto-updates', 'vectro' ); ?></h3>
					<?php
					if ( Vectro_Compat::is_feature_blocked( 'maintenance', 'auto_updates' ) ) {
						printf(
							'<p class="vectro-field-managed">%s</p>',
							esc_html(
								sprintf(
									/* translators: %s: plugin name, e.g. "Easy Updates Manager" */
									__( 'Core Updates: Managed by %s', 'vectro' ),
									Vectro_Compat::get_blocking_plugin( 'maintenance', 'auto_updates' )
								)
							)
						);
					}
					$this->field_select(
						'auto_update_core',
						__( 'Core Updates', 'vectro' ),
						__( 'Controls WordPress core automatic updates. Leave on "Use WordPress\'s setting" to let WordPress decide.', 'vectro' ),
						$s,
						array(
							'wordpress' => __( 'Use WordPress\'s setting', 'vectro' ),
							'disabled'  => __( 'Disabled', 'vectro' ),
							'minor'     => __( 'Minor only', 'vectro' ),
							'major'     => __( 'Major + minor', 'vectro' ),
						)
					);
					$this->field_toggle( 'update_emails', __( 'Update Summary Emails', 'vectro' ), __( 'Receive a summary email after automatic updates complete.', 'vectro' ), $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Plugin Auto-updates', 'vectro' ); ?></h3>
					<p class="vectro-field-desc"><?php esc_html_e( 'These read and write the same auto-update settings as the Plugins screen, so this decision is only made in one place.', 'vectro' ); ?></p>
					<?php
					// Source of truth is WordPress's own native option, not a Vectro setting.
					$enabled_plugins = (array) get_option( 'auto_update_plugins', array() );
					$all_plugins     = get_plugins();
					if ( empty( $all_plugins ) ) {
						echo '<div class="vectro-field"><span class="vectro-field-desc">' . esc_html__( 'No plugins installed.', 'vectro' ) . '</span></div>';
					} else {
						foreach ( $all_plugins as $plugin_file => $plugin_data ) {
							$checked = in_array( $plugin_file, $enabled_plugins, true );
							?>
							<div class="vectro-field vectro-field-toggle">
								<div class="vectro-field-info">
									<label for="vectro_plugin_<?php echo esc_attr( md5( $plugin_file ) ); ?>">
										<?php echo esc_html( $plugin_data['Name'] ); ?>
									</label>
									<span class="vectro-field-desc"><?php echo esc_html( $plugin_file ); ?></span>
								</div>
								<label class="vectro-toggle">
									<input type="checkbox"
										id="vectro_plugin_<?php echo esc_attr( md5( $plugin_file ) ); ?>"
										name="plugin_auto_updates[]"
										value="<?php echo esc_attr( $plugin_file ); ?>"
										<?php checked( $checked ); ?> />
									<span class="vectro-toggle-track"></span>
								</label>
							</div>
							<?php
						}
					}
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Theme Auto-updates', 'vectro' ); ?></h3>
					<p class="vectro-field-desc"><?php esc_html_e( 'These read and write the same auto-update settings as the Themes screen, so this decision is only made in one place.', 'vectro' ); ?></p>
					<?php
					// Source of truth is WordPress's own native option, not a Vectro setting.
					$enabled_themes = (array) get_option( 'auto_update_themes', array() );
					$all_themes     = wp_get_themes();
					if ( empty( $all_themes ) ) {
						echo '<div class="vectro-field"><span class="vectro-field-desc">' . esc_html__( 'No themes installed.', 'vectro' ) . '</span></div>';
					} else {
						foreach ( $all_themes as $theme_slug => $theme_obj ) {
							$checked = in_array( $theme_slug, $enabled_themes, true );
							?>
							<div class="vectro-field vectro-field-toggle">
								<div class="vectro-field-info">
									<label for="vectro_theme_<?php echo esc_attr( $theme_slug ); ?>">
										<?php echo esc_html( $theme_obj->get( 'Name' ) ); ?>
									</label>
									<span class="vectro-field-desc"><?php echo esc_html( $theme_slug ); ?></span>
								</div>
								<label class="vectro-toggle">
									<input type="checkbox"
										id="vectro_theme_<?php echo esc_attr( $theme_slug ); ?>"
										name="theme_auto_updates[]"
										value="<?php echo esc_attr( $theme_slug ); ?>"
										<?php checked( $checked ); ?> />
									<span class="vectro-toggle-track"></span>
								</label>
							</div>
							<?php
						}
					}
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Maintenance Mode', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'maintenance_mode', __( 'Enable Maintenance Mode', 'vectro' ), __( 'Show a 503 page to non-admin visitors while the site is being updated.', 'vectro' ), $s );
					$this->field_text(
						'maintenance_heading',
						__( 'Page Heading', 'vectro' ),
						/* translators: shown as placeholder hint for the heading field */
						__( 'Large heading on the maintenance page. Default: "Back shortly."', 'vectro' ),
						$s
					);
					$this->field_text(
						'maintenance_description',
						__( 'Description', 'vectro' ),
						__( 'Body text shown below the heading. Default: "We\'re making improvements…"', 'vectro' ),
						$s
					);
					$this->field_text(
						'maintenance_estimated_time',
						__( 'Estimated Time', 'vectro' ),
						__( 'Shown next to "Estimated:" in the progress bar row. Default: "a few minutes"', 'vectro' ),
						$s
					);
					$this->field_toggle( 'maintenance_show_progress', __( 'Show Progress Bar', 'vectro' ), __( 'Display the animated progress bar and estimated time row.', 'vectro' ), $s );
					$this->field_image( 'custom_logo_id', __( 'Maintenance Page Logo', 'vectro' ), __( 'Shown on the maintenance page. Without one, the site logo is used, or the site name if there is no site logo.', 'vectro' ), $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Site Tweaks', 'vectro' ); ?></h3>
					<?php
					$this->field_toggle( 'disable_comments', __( 'Disable Comments Globally', 'vectro' ), __( 'Closes all comment forms, hides existing comments, and removes the Comments menu.', 'vectro' ), $s );
					?>
				</div>

				<div class="vectro-card">
					<h3><?php esc_html_e( 'Debug Log', 'vectro' ); ?></h3>
					<?php if ( $module && $module->debug_log_exists() ) : ?>
						<div class="vectro-debug-log-toolbar">
							<button type="button" class="vectro-btn vectro-btn-sm" id="vectro-clear-debug-log">
								<?php esc_html_e( 'Clear Debug Log', 'vectro' ); ?>
							</button>
						</div>
						<pre class="vectro-debug-log"><?php echo esc_html( $module->get_debug_log( 200 ) ); ?></pre>
					<?php else : ?>
						<p class="vectro-field-desc"><?php esc_html_e( 'No debug.log file found in wp-content/. Enable WP_DEBUG_LOG in wp-config.php to start one.', 'vectro' ); ?></p>
					<?php endif; ?>
				</div>

				<?php
				$this->render_pro_features_card(
					array(),
					'',
					__( 'Coming soon to Vectro Pro: scheduled and full backups, cloud backup storage, uptime monitoring with downtime alerts, and safe mode.', 'vectro' )
				);
				?>

				<div class="vectro-save-bar">
					<button type="submit" class="vectro-btn vectro-btn-primary">
						<?php esc_html_e( 'Save Maintenance Settings', 'vectro' ); ?>
					</button>
					<span class="vectro-save-status" aria-live="polite"></span>
				</div>

			</form>

			<?php Vectro_Pro_Bridge::render_upgrade_prompt( __( 'See what Vectro Pro includes.', 'vectro' ) ); ?>
		</div>
		<?php
	}

	// =========================================================================
	// Compatibility tab
	// =========================================================================

	/**
	 * Render the compatibility / conflict overview panel.
	 */
	private function render_compat_tab() {
		$results   = Vectro_Compat::get_results();
		$conflicts = $results['conflicts'];
		$overrides = $results['overrides'];

		// Static map: plugin label → wordpress.org slug (null = not on WP.org).
		$wporg_slugs = array(
			'Wordfence Security'            => 'wordfence',
			'Sucuri Security'               => 'sucuri-scanner',
			'iThemes Security'              => 'better-wp-security',
			'Login Lockdown'                => 'login-lockdown',
			'Limit Login Attempts Reloaded' => 'limit-login-attempts-reloaded',
			'WPS Hide Login'                => 'wps-hide-login',
			'Really Simple SSL'             => 'really-simple-ssl',
			'All In One Security'           => 'all-in-one-wp-security-and-firewall',
			'WP-Optimize'                   => 'wp-optimize',
			'Autoptimize'                   => 'autoptimize',
			'LiteSpeed Cache'               => 'litespeed-cache',
			'W3 Total Cache'                => 'w3-total-cache',
			'EWWW Image Optimizer'          => 'ewww-image-optimizer',
			'Smush'                         => 'wp-smushit',
			'Asset CleanUp'                 => 'wp-asset-clean-up',
			'Easy Updates Manager'          => 'stops-core-theme-and-plugin-updates',
			'Jetpack'                       => 'jetpack',
		);
		?>
		<div class="vectro-section">
			<h2><?php esc_html_e( 'Compatibility', 'vectro' ); ?></h2>
			<p class="vectro-desc">
				<?php esc_html_e( 'When Vectro detects a plugin that handles the same feature, it automatically disables its own version to prevent conflicts. You can override any auto-adjustment below.', 'vectro' ); ?>
			</p>

			<?php if ( empty( $conflicts ) ) : ?>
				<div class="vectro-empty">
					<?php esc_html_e( 'No conflicts detected. All features are active.', 'vectro' ); ?>
				</div>
			<?php else : ?>
				<div class="vectro-compat-list">
					<?php
					foreach ( $conflicts as $plugin_label => $data ) :
						$wporg_slug = isset( $wporg_slugs[ $plugin_label ] ) ? $wporg_slugs[ $plugin_label ] : null;
						?>
					<div class="vectro-compat-item">
						<div class="vectro-compat-plugin">
							<?php if ( $wporg_slug ) : ?>
								<a href="<?php echo esc_url( 'https://wordpress.org/plugins/' . $wporg_slug . '/' ); ?>" target="_blank" rel="noopener noreferrer" class="vectro-compat-plugin-link"><?php echo esc_html( $plugin_label ); ?></a>
							<?php else : ?>
								<strong><?php echo esc_html( $plugin_label ); ?></strong>
							<?php endif; ?>
							<span class="vectro-compat-tag"><?php esc_html_e( 'Active', 'vectro' ); ?></span>
						</div>
						<ul class="vectro-compat-features">
							<?php
							foreach ( $data['blocks'] as $feature_key ) :
								$override = isset( $overrides[ $feature_key ] ) && $overrides[ $feature_key ];
								$parts    = explode( '/', $feature_key, 2 );
								$f_label  = self::feature_label( $feature_key, isset( $parts[1] ) ? $parts[1] : $feature_key );
								?>
							<li class="vectro-compat-feature">
								<span><?php echo esc_html( $f_label ); ?></span>
								<span class="vectro-compat-status <?php echo esc_attr( $override ? 'is-override' : 'is-deferred' ); ?>">
									<?php
									if ( $override ) {
										esc_html_e( 'Force-enabled', 'vectro' );
									} else {
										echo esc_html(
											sprintf(
											/* translators: %s: plugin name, e.g. "Wordfence Security" */
												__( 'Managed by %s', 'vectro' ),
												$plugin_label
											)
										);
									}
									?>
								</span>
								<button type="button"
									class="vectro-btn vectro-btn-xs vectro-compat-override"
									data-feature="<?php echo esc_attr( $feature_key ); ?>"
									data-override="<?php echo esc_attr( $override ? '0' : '1' ); ?>">
									<?php echo $override ? esc_html__( 'Revert', 'vectro' ) : esc_html__( 'Force Enable', 'vectro' ); ?>
								</button>
							</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<p class="vectro-desc vectro-desc-sm">
				<?php
				$scanned_at_display = ! empty( $results['scanned_at'] )
					? esc_html( $results['scanned_at'] )
					: esc_html__( 'never', 'vectro' );
				printf(
					/* translators: %s: scan time */
					esc_html__( 'Last scan: %s', 'vectro' ),
					$scanned_at_display // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Feature label for the Compatibility tab: the same label the feature's
	 * toggle has on its settings tab.
	 *
	 * @param string $feature_key Feature key, e.g. 'performance/defer_js'.
	 * @param string $fallback    Feature slug, used if the key is unknown.
	 * @return string
	 */
	private static function feature_label( $feature_key, $fallback ) {
		$labels = array(
			'security/limit_login'             => __( 'Limit Login Attempts', 'vectro' ),
			'security/custom_login_url'        => __( 'Custom Login URL', 'vectro' ),
			'security/disable_xmlrpc'          => __( 'Disable XML-RPC', 'vectro' ),
			'security/disable_file_editor'     => __( 'Disable File Editor', 'vectro' ),
			'security/security_headers'        => __( 'Security Headers', 'vectro' ),
			'security/block_author_scanning'   => __( 'Block Author Enumeration', 'vectro' ),
			'security/ssl_check'               => __( 'SSL check in the Security Scan', 'vectro' ),
			'performance/clean_revisions'      => __( 'Clean Post Revisions', 'vectro' ),
			'performance/optimize_tables'      => __( 'Optimise Database Tables', 'vectro' ),
			'performance/disable_emojis'       => __( 'Disable WordPress Emojis', 'vectro' ),
			'performance/disable_embeds'       => __( 'Disable oEmbed / Embeds', 'vectro' ),
			'performance/remove_query_strings' => __( 'Remove Query Strings', 'vectro' ),
			'performance/defer_js'             => __( 'Defer JavaScript', 'vectro' ),
			'performance/disable_dashicons'    => __( 'Disable Dashicons (Frontend)', 'vectro' ),
			'performance/lazy_load_images'     => __( 'Lazy Load Images', 'vectro' ),
			'performance/heartbeat_control'    => __( 'Heartbeat Control', 'vectro' ),
			'maintenance/auto_updates'         => __( 'Core Updates', 'vectro' ),
		);
		return isset( $labels[ $feature_key ] ) ? $labels[ $feature_key ] : ucwords( str_replace( '_', ' ', $fallback ) );
	}

	// =========================================================================
	// Logs tab
	// =========================================================================

	/**
	 * Render the activity log tab.
	 */
	private function render_logs_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filters.
		$module_filter = isset( $_GET['log_module'] ) ? sanitize_key( wp_unslash( $_GET['log_module'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filters.
		$level_filter = isset( $_GET['log_level'] ) ? sanitize_key( wp_unslash( $_GET['log_level'] ) ) : '';
		$logs         = Vectro_Settings::get_logs( 100, $module_filter, $level_filter );
		?>
		<div class="vectro-section">
			<div class="vectro-section-hd">
				<h2><?php esc_html_e( 'Activity Log', 'vectro' ); ?></h2>
				<button type="button" class="vectro-btn vectro-btn-sm vectro-btn-danger" id="vectro-clear-logs">
					<?php esc_html_e( 'Clear Logs', 'vectro' ); ?>
				</button>
			</div>
			<p class="vectro-desc"><?php esc_html_e( 'Last 100 entries from all active modules. Stored in wp_options (max 200).', 'vectro' ); ?></p>

			<div class="vectro-log-filters">
				<form method="get" action="">
					<input type="hidden" name="page" value="vectro" />
					<input type="hidden" name="tab" value="logs" />
					<select name="log_module" class="vectro-input-select">
						<option value=""><?php esc_html_e( 'All modules', 'vectro' ); ?></option>
						<?php foreach ( array( 'security', 'performance', 'maintenance', 'selfguard', 'core' ) as $m ) : ?>
							<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $module_filter, $m ); ?>><?php echo esc_html( ucfirst( $m ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="log_level" class="vectro-input-select">
						<option value=""><?php esc_html_e( 'All levels', 'vectro' ); ?></option>
						<option value="info" <?php selected( $level_filter, 'info' ); ?>><?php esc_html_e( 'Info', 'vectro' ); ?></option>
						<option value="warning" <?php selected( $level_filter, 'warning' ); ?>><?php esc_html_e( 'Warning', 'vectro' ); ?></option>
						<option value="error" <?php selected( $level_filter, 'error' ); ?>><?php esc_html_e( 'Error', 'vectro' ); ?></option>
					</select>
					<?php submit_button( __( 'Filter', 'vectro' ), 'secondary vectro-btn vectro-btn-sm', 'submit', false ); ?>
				</form>
			</div>

			<div class="vectro-log-table-wrap">
				<table class="vectro-log-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'vectro' ); ?></th>
							<th><?php esc_html_e( 'Module', 'vectro' ); ?></th>
							<th><?php esc_html_e( 'Message', 'vectro' ); ?></th>
							<th><?php esc_html_e( 'Level', 'vectro' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr><td colspan="4" class="vectro-log-empty"><?php esc_html_e( 'No log entries found.', 'vectro' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $logs as $entry ) : ?>
							<tr class="vectro-log-row vectro-log-<?php echo esc_attr( $entry['level'] ); ?>">
								<td class="vectro-log-time"><?php echo esc_html( $entry['time'] ); ?></td>
								<td><span class="vectro-log-module"><?php echo esc_html( $entry['module'] ); ?></span></td>
								<td><?php echo esc_html( $entry['message'] ); ?></td>
								<td><span class="vectro-log-level vectro-level-<?php echo esc_attr( $entry['level'] ); ?>"><?php echo esc_html( $entry['level'] ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	// =========================================================================
	// Field renderers
	// =========================================================================

	/**
	 * Render a toggle (checkbox) field.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Display label.
	 * @param string $desc    Short description.
	 * @param array  $s       Settings array.
	 * @param string $compat  Module slug for compat check (empty = skip).
	 * @param string $note    Optional one-line note shown under the description.
	 */
	private function field_toggle( $key, $label, $desc, $s, $compat = '', $note = '' ) {
		$checked = ! empty( $s[ $key ] );
		$blocked = $compat ? Vectro_Compat::is_feature_blocked( $compat, $key ) : false;
		$blocker = $blocked ? Vectro_Compat::get_blocking_plugin( $compat, $key ) : '';
		?>
		<div class="vectro-field vectro-field-toggle<?php echo $blocked ? ' is-blocked' : ''; ?>">
			<div class="vectro-field-info">
				<label for="vectro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $blocked ) : ?>
					<span class="vectro-field-managed">
						<?php
						printf(
							/* translators: %s: plugin name, e.g. "Wordfence Security" */
							esc_html__( 'Managed by %s', 'vectro' ),
							esc_html( $blocker )
						);
						?>
					</span>
				<?php else : ?>
					<?php if ( $desc ) : ?>
						<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
					<?php endif; ?>
					<?php if ( $note ) : ?>
						<span class="vectro-field-note"><?php echo esc_html( $note ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<label class="vectro-toggle">
				<input type="checkbox"
					id="vectro_<?php echo esc_attr( $key ); ?>"
					name="<?php echo esc_attr( $key ); ?>"
					value="1"
					<?php checked( $checked && ! $blocked ); ?>
					<?php disabled( $blocked ); ?> />
				<span class="vectro-toggle-track"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render a number input field.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param array  $s     Settings array.
	 * @param int    $min   Minimum value.
	 * @param int    $max   Maximum value.
	 */
	private function field_number( $key, $label, $desc, $s, $min = 0, $max = 9999 ) {
		$value = isset( $s[ $key ] ) ? absint( $s[ $key ] ) : 0;
		?>
		<div class="vectro-field vectro-field-number">
			<div class="vectro-field-info">
				<label for="vectro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $desc ) : ?>
					<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
			</div>
			<input type="number"
				id="vectro_<?php echo esc_attr( $key ); ?>"
				name="<?php echo esc_attr( $key ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				min="<?php echo esc_attr( $min ); ?>"
				max="<?php echo esc_attr( $max ); ?>"
				class="vectro-input-number" />
		</div>
		<?php
	}

	/**
	 * Render a text input field.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param array  $s     Settings array.
	 * @param string $note  Optional one-line note shown under the description.
	 */
	private function field_text( $key, $label, $desc, $s, $note = '' ) {
		$value = isset( $s[ $key ] ) ? sanitize_text_field( $s[ $key ] ) : '';
		?>
		<div class="vectro-field vectro-field-text">
			<div class="vectro-field-info">
				<label for="vectro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $desc ) : ?>
					<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
				<?php if ( $note ) : ?>
					<span class="vectro-field-note"><?php echo esc_html( $note ); ?></span>
				<?php endif; ?>
			</div>
			<input type="text"
				id="vectro_<?php echo esc_attr( $key ); ?>"
				name="<?php echo esc_attr( $key ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				class="vectro-input-text" />
		</div>
		<?php
	}

	/**
	 * Render a textarea field.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param array  $s     Settings array.
	 */
	private function field_textarea( $key, $label, $desc, $s ) {
		$value = isset( $s[ $key ] ) ? wp_kses_post( $s[ $key ] ) : '';
		?>
		<div class="vectro-field vectro-field-textarea">
			<div class="vectro-field-info">
				<label for="vectro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $desc ) : ?>
					<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
			</div>
			<textarea id="vectro_<?php echo esc_attr( $key ); ?>"
				name="<?php echo esc_attr( $key ); ?>"
				class="vectro-input-textarea"
				rows="4"><?php echo esc_textarea( $value ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * Render a select (dropdown) field.
	 *
	 * @param string   $key     Setting key.
	 * @param string   $label   Label.
	 * @param string   $desc    Description.
	 * @param array    $s       Settings array.
	 * @param string[] $options Associative array of value => label.
	 */
	private function field_select( $key, $label, $desc, $s, $options ) {
		$current = isset( $s[ $key ] ) ? $s[ $key ] : '';
		?>
		<div class="vectro-field vectro-field-select">
			<div class="vectro-field-info">
				<label for="vectro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $desc ) : ?>
					<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
			</div>
			<select id="vectro_<?php echo esc_attr( $key ); ?>"
				name="<?php echo esc_attr( $key ); ?>"
				class="vectro-input-select">
				<?php foreach ( $options as $val => $opt_label ) : ?>
					<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current, $val ); ?>>
						<?php echo esc_html( $opt_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Render an image picker (Media Library) storing an attachment ID.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param array  $s     Settings array.
	 */
	private function field_image( $key, $label, $desc, $s ) {
		$id      = isset( $s[ $key ] ) ? absint( $s[ $key ] ) : 0;
		$preview = $id ? wp_get_attachment_image( $id, array( 200, 80 ) ) : '';
		?>
		<div class="vectro-field vectro-field-image">
			<div class="vectro-field-info">
				<span class="vectro-field-label"><?php echo esc_html( $label ); ?></span>
				<?php if ( $desc ) : ?>
					<span class="vectro-field-desc"><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
			</div>
			<div class="vectro-image-picker">
				<input type="hidden"
					id="vectro_<?php echo esc_attr( $key ); ?>"
					name="<?php echo esc_attr( $key ); ?>"
					value="<?php echo esc_attr( $id ); ?>" />
				<span class="vectro-image-preview"><?php echo wp_kses_post( $preview ); ?></span>
				<button type="button" class="vectro-btn vectro-btn-sm vectro-image-select"
					data-target="vectro_<?php echo esc_attr( $key ); ?>"
					data-title="<?php echo esc_attr( $label ); ?>">
					<?php esc_html_e( 'Choose Image', 'vectro' ); ?>
				</button>
				<button type="button" class="vectro-btn vectro-btn-sm vectro-image-remove"
					data-target="vectro_<?php echo esc_attr( $key ); ?>"
					<?php
					if ( ! $id ) :
						?>
						hidden<?php endif; ?>>
					<?php esc_html_e( 'Remove', 'vectro' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a module's "Available in Vectro Pro" card: one plain-text line per
	 * feature that exists in the separate Vectro Pro plugin. No code for these
	 * ships here, and there are no icons, badges or disabled controls.
	 *
	 * When Vectro Pro is active the listing is replaced by a link to Pro's own
	 * settings page, if Pro has registered one (menu_page_url() returns ''
	 * otherwise, so the link never points at a missing page).
	 *
	 * Only features Vectro Pro implements today go in $features; planned
	 * ones go in the single $coming_soon line.
	 *
	 * @param string[] $features      Feature descriptions.
	 * @param string   $pro_page_slug Pro submenu page slug, or '' if none.
	 * @param string   $coming_soon   Optional one-line "Coming soon" note.
	 */
	private function render_pro_features_card( $features, $pro_page_slug = '', $coming_soon = '' ) {
		if ( Vectro_Pro_Bridge::is_pro_active() ) {
			$url = '' !== $pro_page_slug ? menu_page_url( $pro_page_slug, false ) : '';
			if ( '' === $url ) {
				return;
			}
			?>
			<div class="vectro-card">
				<h3><?php esc_html_e( 'Pro Features', 'vectro' ); ?></h3>
				<p class="vectro-desc-sm">
					<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Configure Pro Features →', 'vectro' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}
		?>
		<div class="vectro-card vectro-card-pro">
			<?php if ( ! empty( $features ) ) : ?>
				<h3><?php esc_html_e( 'Available in Vectro Pro', 'vectro' ); ?></h3>
				<ul class="vectro-pro-list">
					<?php foreach ( $features as $f ) : ?>
						<li><?php echo esc_html( $f ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( '' !== $coming_soon ) : ?>
				<p class="vectro-desc-sm vectro-pro-soon"><?php echo esc_html( $coming_soon ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	// =========================================================================
	// Helper renderers
	// =========================================================================

	/**
	 * Render an "module is disabled" notice with a link to the dashboard.
	 *
	 * @param string $slug Module slug.
	 */
	private function render_module_disabled_notice( $slug ) {
		printf(
			'<div class="vectro-notice vectro-notice-info"><p>%s <a href="%s">%s</a></p></div>',
			sprintf(
				/* translators: %s: module name */
				esc_html__( 'The %s module is disabled.', 'vectro' ),
				esc_html( ucfirst( $slug ) )
			),
			esc_url( admin_url( 'admin.php?page=vectro' ) ),
			esc_html__( 'Enable it on the Dashboard →', 'vectro' )
		);
	}

	/**
	 * Return an inline SVG icon by name.
	 *
	 * @param string $name Icon identifier.
	 * @return string SVG HTML.
	 */
	private function icon_svg( $name ) {
		$icons = array(
			'shield'   => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
			'zap'      => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
			'tool'     => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>',
			'activity' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
		);
		return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
	}

	// =========================================================================
	// AJAX handlers
	// =========================================================================

	/**
	 * AJAX: enable or disable a module.
	 */
	public function ajax_toggle_module() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		if ( ! Vectro_Selfguard::check_rate_limit( 'toggle_module' ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a moment.', 'vectro' ) ), 429 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_ajax_request() above.
		$slug = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_ajax_request() above.
		$state = isset( $_POST['state'] ) ? filter_var( wp_unslash( $_POST['state'] ), FILTER_VALIDATE_BOOLEAN ) : false;

		if ( empty( $slug ) ) {
			wp_send_json_error( array( 'message' => __( 'No module specified.', 'vectro' ) ) );
		}

		if ( $state ) {
			$ok = $this->core->activate_module( $slug );
		} else {
			$ok = $this->core->deactivate_module( $slug );
		}
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Unknown module.', 'vectro' ) ) );
		}

		Vectro_Selfguard::audit( 'toggle_module', "{$slug}=" . ( $state ? 'on' : 'off' ) );
		wp_send_json_success(
			array(
				'module' => $slug,
				'active' => $state,
			)
		);
	}

	/**
	 * AJAX: save module settings.
	 */
	public function ajax_save_settings() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		if ( ! Vectro_Selfguard::check_rate_limit( 'save_settings' ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a moment.', 'vectro' ) ), 429 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_ajax_request() above.
		$slug = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		if ( empty( $slug ) ) {
			wp_send_json_error( array( 'message' => __( 'No module specified.', 'vectro' ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		$raw      = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array();
		$loaded   = $this->core->get_loaded_modules();
		$defaults = isset( $loaded[ $slug ] ) && method_exists( $loaded[ $slug ], 'get_defaults' )
			? $loaded[ $slug ]->get_defaults()
			: array();

		// Fields the form did not submit keep their saved value: a toggle
		// that is deferred to a conflicting plugin is disabled in the form,
		// is not sent, and must not be overwritten with OFF.
		$stored = Vectro_Settings::get_all( $slug, $defaults );

		$clean = array();
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $raw ) || Vectro_Compat::is_feature_blocked( $slug, $key ) ) {
				$clean[ $key ] = $stored[ $key ];
				continue;
			}
			if ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $raw[ $key ] );
			} elseif ( is_int( $default ) ) {
				$clean[ $key ] = absint( $raw[ $key ] );
			} elseif ( is_array( $default ) ) {
				$raw_arr       = is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
				$clean[ $key ] = array_values( array_map( 'sanitize_text_field', $raw_arr ) );
			} else {
				$clean[ $key ] = sanitize_text_field( $raw[ $key ] );
			}
		}

		// Login limiter bounds, enforced here as well as in the form.
		if ( isset( $clean['max_attempts'] ) ) {
			$clean['max_attempts'] = min( 20, max( 1, $clean['max_attempts'] ) );
		}
		if ( isset( $clean['lockout_duration'] ) ) {
			$clean['lockout_duration'] = min( 1440, max( 5, $clean['lockout_duration'] ) );
		}

		// Custom login URL: strict slug validation, and pretty permalinks
		// are required to switch it on. Nothing is saved on failure.
		if ( 'security' === $slug && class_exists( 'Vectro_Security' ) ) {
			$clean['custom_login_slug'] = strtolower( trim( $clean['custom_login_slug'] ) );
			$slug_changed               = $clean['custom_login_slug'] !== $stored['custom_login_slug'];
			$enabling                   = ! empty( $clean['custom_login_url'] ) && ! Vectro_Compat::is_feature_blocked( 'security', 'custom_login_url' );

			if ( $enabling && '' === $clean['custom_login_slug'] ) {
				wp_send_json_error( array( 'message' => __( 'Enter a login URL slug before turning on Custom Login URL.', 'vectro' ) ) );
			}
			if ( '' !== $clean['custom_login_slug'] && ( $enabling || $slug_changed ) ) {
				$valid = Vectro_Security::validate_login_slug( $clean['custom_login_slug'] );
				if ( is_wp_error( $valid ) ) {
					wp_send_json_error( array( 'message' => $valid->get_error_message() ) );
				}
			}
			if ( $enabling && ! Vectro_Security::pretty_permalinks_enabled() ) {
				wp_send_json_error( array( 'message' => __( 'Custom Login URL needs pretty permalinks. Choose any structure except "Plain" under Settings → Permalinks, then turn it on again.', 'vectro' ) ) );
			}
		}

		// Only the known core auto-update choices are accepted; anything else
		// falls back to deferring to WordPress's own setting.
		if ( isset( $clean['auto_update_core'] ) && ! in_array( $clean['auto_update_core'], array( 'wordpress', 'disabled', 'minor', 'major' ), true ) ) {
			$clean['auto_update_core'] = $defaults['auto_update_core'];
		}

		// WordPress's own interval floor is 15s; a saved value below that
		// would otherwise be silently ignored at read time with no feedback.
		if ( isset( $clean['heartbeat_frequency'] ) ) {
			$clean['heartbeat_frequency'] = max( 15, absint( $clean['heartbeat_frequency'] ) );
		}

		// The maintenance page logo must be an existing image attachment.
		if ( ! empty( $clean['custom_logo_id'] ) && ! wp_attachment_is_image( $clean['custom_logo_id'] ) ) {
			$clean['custom_logo_id'] = 0;
		}

		// Plugin/theme auto-update selections are no longer Vectro settings;
		// they write straight to WordPress's own native site options.
		if ( 'maintenance' === $slug ) {
			$this->save_native_auto_update_options( $raw );
		}

		$this->core->save_module_settings( $slug, $clean );
		Vectro_Selfguard::audit( 'save_settings', $slug );
		Vectro_Settings::log( $slug, 'Settings updated.', 'info' );

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'vectro' ) ) );
	}

	/**
	 * Persist the Maintenance tab's plugin/theme auto-update checkboxes to
	 * WordPress's own native `auto_update_plugins` / `auto_update_themes`
	 * site options, validated against the currently installed plugins/themes.
	 *
	 * @param array $raw Raw, unslashed $_POST['settings'] array.
	 */
	private function save_native_auto_update_options( $raw ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = array_keys( get_plugins() );
		$raw_plugins = isset( $raw['plugin_auto_updates'] ) && is_array( $raw['plugin_auto_updates'] )
			? array_map( 'sanitize_text_field', $raw['plugin_auto_updates'] )
			: array();
		update_option( 'auto_update_plugins', array_values( array_intersect( $raw_plugins, $all_plugins ) ) );

		$all_themes = array_keys( wp_get_themes() );
		$raw_themes = isset( $raw['theme_auto_updates'] ) && is_array( $raw['theme_auto_updates'] )
			? array_map( 'sanitize_text_field', $raw['theme_auto_updates'] )
			: array();
		update_option( 'auto_update_themes', array_values( array_intersect( $raw_themes, $all_themes ) ) );
	}

	/**
	 * AJAX: run database cleanup.
	 */
	public function ajax_run_cleanup() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		$loaded = $this->core->get_loaded_modules();
		if ( ! isset( $loaded['performance'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Performance module not active.', 'vectro' ) ) );
		}

		$results = $loaded['performance']->run_cleanup();
		Vectro_Selfguard::audit( 'run_cleanup' );

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * AJAX: run security scan.
	 */
	public function ajax_run_scan() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		$loaded = $this->core->get_loaded_modules();
		if ( ! isset( $loaded['security'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Security module not active.', 'vectro' ) ) );
		}

		$results = $loaded['security']->run_security_scan();
		Vectro_Selfguard::audit( 'run_security_scan' );

		wp_send_json_success( $results );
	}

	/**
	 * AJAX: set a compat override for a module/feature.
	 */
	public function ajax_set_compat_override() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_ajax_request() above.
		$feature = isset( $_POST['feature'] ) ? sanitize_text_field( wp_unslash( $_POST['feature'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by verify_ajax_request() above.
		$override = isset( $_POST['override'] ) ? (bool) absint( wp_unslash( $_POST['override'] ) ) : false;

		if ( empty( $feature ) || 1 !== substr_count( $feature, '/' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid feature key.', 'vectro' ) ) );
		}

		$parts = explode( '/', $feature, 2 );
		Vectro_Compat::set_override( $parts[0], $parts[1], $override );
		Vectro_Selfguard::audit( 'compat_override', "{$feature}=" . ( $override ? 'on' : 'off' ) );

		wp_send_json_success();
	}

	/**
	 * AJAX: clear all activity logs.
	 */
	public function ajax_clear_logs() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );
		Vectro_Settings::clear_logs();
		Vectro_Selfguard::audit( 'clear_logs' );
		wp_send_json_success();
	}

	/**
	 * AJAX: clear the debug.log file.
	 */
	public function ajax_clear_debug_log() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_admin' );

		$loaded = $this->core->get_loaded_modules();
		if ( ! isset( $loaded['maintenance'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Maintenance module not active.', 'vectro' ) ) );
		}

		$ok = $loaded['maintenance']->clear_debug_log();
		if ( $ok ) {
			wp_send_json_success();
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not clear the debug log.', 'vectro' ) ) );
		}
	}

	/**
	 * AJAX: permanently dismiss the Multisite compatibility notice for the current user.
	 *
	 * Stores dismissal in user meta so each site admin dismisses independently.
	 */
	public function ajax_dismiss_multisite_notice() {
		Vectro_Selfguard::verify_ajax_request( 'vectro_dismiss_multisite_notice' );
		update_user_meta( get_current_user_id(), 'vectro_multisite_notice_dismissed', '1' );
		wp_send_json_success();
	}
}
