<?php
/**
 * Vectro Maintenance Module: 5 free features.
 *
 *  1. Auto-update manager (selective control for core, plugins, themes)
 *  2. Update email notifications (summary of what was updated)
 *  3. Maintenance mode toggle (custom "under construction" page)
 *  4. Disable comments globally (single toggle)
 *  5. Debug log viewer (view wp-content/debug.log from admin; UI in admin class)
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Maintenance
 */
class Vectro_Maintenance {

	/**
	 * Module slug.
	 *
	 * @var string
	 */
	private $slug = 'maintenance';

	/**
	 * Cached settings.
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
		'auto_update_core'           => 'wordpress', // Accepted values: wordpress (defer to WordPress), disabled, minor, major.
		'update_emails'              => true,
		'maintenance_mode'           => false,
		'maintenance_heading'        => '',
		'maintenance_description'    => '',
		'maintenance_estimated_time' => '',
		'maintenance_show_progress'  => true,
		'custom_logo_id'             => 0,
		'disable_comments'           => false,
	);

	/**
	 * Constructor: wire up all enabled features.
	 */
	public function __construct() {
		$this->s = Vectro_Settings::get_all( $this->slug, self::$defaults );

		$this->init_auto_updates();
		$this->init_update_emails();
		$this->init_maintenance_mode();
		$this->init_disable_comments();
	}

	/**
	 * Return module defaults.
	 *
	 * @return array
	 */
	public function get_defaults() {
		return self::$defaults;
	}

	// =========================================================================
	// Feature 1: Auto-update manager
	// =========================================================================

	/**
	 * Apply the core auto-update filters based on settings.
	 *
	 * Per-plugin and per-theme auto-updates are NOT controlled by Vectro.
	 * WordPress's own `auto_update_plugins` / `auto_update_themes` site
	 * options (the same ones behind the "Enable auto-updates" links on the
	 * Plugins/Themes list screens) are the only source of truth for those;
	 * Vectro's admin UI reads and writes those same options directly so a
	 * site only has one place making that decision.
	 */
	private function init_auto_updates() {
		if ( Vectro_Compat::is_feature_blocked( $this->slug, 'auto_updates' ) ) {
			return;
		}

		$core = $this->s['auto_update_core'];

		// Core updates. The default ("Use WordPress's setting") registers no
		// filters at all, so WordPress's own setting decides. Filters are added only when the
		// site owner has explicitly chosen disabled, minor or major.
		if ( 'disabled' === $core ) {
			add_filter( 'allow_minor_auto_core_updates', '__return_false' );
			add_filter( 'allow_major_auto_core_updates', '__return_false' );
		} elseif ( 'minor' === $core ) {
			add_filter( 'allow_minor_auto_core_updates', '__return_true' );
			add_filter( 'allow_major_auto_core_updates', '__return_false' );
		} elseif ( 'major' === $core ) {
			add_filter( 'allow_minor_auto_core_updates', '__return_true' );
			add_filter( 'allow_major_auto_core_updates', '__return_true' );
		}
	}

	// =========================================================================
	// Feature 2: Update email notifications
	// =========================================================================

	/**
	 * Send Vectro's own update summary email when enabled.
	 *
	 * When disabled, this only skips Vectro's summary — WordPress's own
	 * native update emails are left untouched.
	 */
	private function init_update_emails() {
		if ( empty( $this->s['update_emails'] ) ) {
			return;
		}

		add_action( 'automatic_updates_complete', array( $this, 'send_update_summary_email' ) );
	}

	/**
	 * Send a summary email after WordPress automatic updates complete.
	 *
	 * @param array $results Auto-update results keyed by type ('core', 'plugin', 'theme').
	 */
	public function send_update_summary_email( $results ) {
		if ( empty( $results ) ) {
			return;
		}

		$to      = get_option( 'admin_email' );
		$site    = get_bloginfo( 'name' );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[Vectro] Auto-update summary for %s', 'vectro' ),
			$site
		);

		$lines = array(
			sprintf(
				/* translators: %s: site URL */
				__( 'Automatic update summary for %s', 'vectro' ),
				home_url()
			),
			'',
		);

		if ( ! empty( $results['core'] ) ) {
			foreach ( $results['core'] as $item ) {
				if ( isset( $item->name ) ) {
					/* translators: %s: WordPress component name, e.g. "WordPress Core" */
					$lines[] = sprintf( __( '  Core: %s updated successfully.', 'vectro' ), $item->name );
				} else {
					$lines[] = __( '  Core: WordPress updated successfully.', 'vectro' );
				}
			}
		}

		if ( ! empty( $results['plugin'] ) ) {
			$lines[] = '';
			$lines[] = __( 'Plugins:', 'vectro' );
			foreach ( $results['plugin'] as $item ) {
				$name    = isset( $item->name ) ? $item->name : __( 'Unknown plugin', 'vectro' );
				$status  = isset( $item->result ) && is_wp_error( $item->result ) ? __( 'FAILED', 'vectro' ) : __( 'updated', 'vectro' );
				$lines[] = "  {$name}: {$status}";
			}
		}

		if ( ! empty( $results['theme'] ) ) {
			$lines[] = '';
			$lines[] = __( 'Themes:', 'vectro' );
			foreach ( $results['theme'] as $item ) {
				$name    = isset( $item->name ) ? $item->name : __( 'Unknown theme', 'vectro' );
				$status  = isset( $item->result ) && is_wp_error( $item->result ) ? __( 'FAILED', 'vectro' ) : __( 'updated', 'vectro' );
				$lines[] = "  {$name}: {$status}";
			}
		}

		$lines[] = '';
		$lines[] = '-- Vectro Maintenance';

		wp_mail( $to, $subject, implode( "\n", $lines ) );
		Vectro_Settings::log( 'maintenance', 'Update summary email sent.', 'info' );
	}

	// =========================================================================
	// Feature 3: Maintenance mode
	// =========================================================================

	/**
	 * Wire up maintenance mode if enabled.
	 */
	private function init_maintenance_mode() {
		if ( empty( $this->s['maintenance_mode'] ) ) {
			return;
		}

		// TODO: Multisite: This implementation gates the current subsite only (via
		// template_redirect). WordPress core's own maintenance mode uses a
		// .maintenance file in ABSPATH which takes the entire network offline.
		// Network admins may expect enabling this on one site to affect only that
		// site (current behaviour, correct) but should be explicitly documented.
		// If a network-wide maintenance mode is ever needed, a separate mechanism
		// targeting wp-settings.php or an mu-plugin approach is required.
		add_action( 'template_redirect', array( $this, 'show_maintenance_page' ) );
	}

	/**
	 * Serve a 503 maintenance page for non-admin visitors.
	 *
	 * Logo priority (resolved before headers are sent):
	 *   1. Maintenance page logo chosen on the Maintenance tab (custom_logo_id)
	 *   2. WordPress custom logo set via Customizer (get_theme_mod 'custom_logo')
	 *   3. The site name as text
	 *
	 * The page carries no Vectro credit, branding or external link. Its
	 * stylesheet is registered and printed with wp_print_styles(), since this
	 * standalone page has no wp_head(). System font stack only.
	 */
	public function show_maintenance_page() {
		// Never show to logged-in admins, WP-CLI, or cron runs.
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		if ( wp_doing_cron() ) {
			return;
		}

		// ── Resolve customisable fields, falling back to translated defaults. ──

		$heading = ! empty( $this->s['maintenance_heading'] )
			? $this->s['maintenance_heading']
			/* translators: Maintenance page default heading. */
			: __( 'Back shortly.', 'vectro' );

		$description = ! empty( $this->s['maintenance_description'] )
			? $this->s['maintenance_description']
			/* translators: Maintenance page default description. */
			: __( "We're making improvements to keep things running smoothly. This won't take long.", 'vectro' );

		$estimated = ! empty( $this->s['maintenance_estimated_time'] )
			? $this->s['maintenance_estimated_time']
			/* translators: Maintenance page default estimated time. */
			: __( 'a few minutes', 'vectro' );

		// When the setting has never been saved, default to showing the bar.
		$show_progress = isset( $this->s['maintenance_show_progress'] )
			? (bool) $this->s['maintenance_show_progress']
			: true;

		// ── Resolve logo (must run before headers so WP functions work). ──────

		$logo_html = '';
		$logo_id   = absint( isset( $this->s['custom_logo_id'] ) ? $this->s['custom_logo_id'] : 0 );

		if ( $logo_id > 0 ) {
			// Priority 1: logo chosen for the maintenance page.
			$logo_html = (string) wp_get_attachment_image(
				$logo_id,
				array( 200, 80 ),
				false,
				array(
					'class' => 'site-logo',
					'alt'   => esc_attr( get_bloginfo( 'name' ) ),
				)
			);
		}

		if ( '' === $logo_html ) {
			// Priority 2: WordPress custom logo from Customizer.
			$wp_logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $wp_logo_id > 0 ) {
				$logo_html = (string) wp_get_attachment_image(
					$wp_logo_id,
					array( 200, 80 ),
					false,
					array(
						'class' => 'site-logo',
						'alt'   => esc_attr( get_bloginfo( 'name' ) ),
					)
				);
			}
		}
		// Priority 3: site name as text, rendered in the template below.

		// ── Stylesheet: registered + printed via the styles API. ─────────────

		wp_register_style(
			'vectro-maintenance-page',
			VECTRO_URL . 'admin/css/maintenance-page.css',
			array(),
			VECTRO_VERSION
		);
		wp_enqueue_style( 'vectro-maintenance-page' );

		// ── Send HTTP headers before any output. ─────────────────────────────

		status_header( 503 );
		header( 'Retry-After: 3600' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		// ── Page output. ─────────────────────────────────────────────────────
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_locale() ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?> &#8212; <?php esc_html_e( 'Maintenance', 'vectro' ); ?></title>
		<?php
		wp_print_styles( 'vectro-maintenance-page' );
		?>
</head>
<body>

<div class="container">

	<div class="logo">
		<?php if ( '' !== $logo_html ) : ?>
			<?php echo wp_kses_post( $logo_html ); ?>
		<?php else : ?>
			<span class="wordmark"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
		<?php endif; ?>
	</div>

	<div class="badge">
		<span class="badge-dot" aria-hidden="true"></span>
		<?php esc_html_e( 'Scheduled Maintenance', 'vectro' ); ?>
	</div>

	<h1><?php echo esc_html( $heading ); ?></h1>

	<p class="description"><?php echo esc_html( $description ); ?></p>

		<?php if ( $show_progress ) : ?>
	<div class="progress-wrap" aria-hidden="true">
		<div class="progress-track">
			<div class="progress-fill"></div>
		</div>
		<div class="progress-meta">
			<span><?php esc_html_e( 'In progress', 'vectro' ); ?></span>
			<span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: estimated time, e.g. "a few minutes" */
						__( 'Estimated: %s', 'vectro' ),
						$estimated
					)
				);
				?>
			</span>
		</div>
	</div>
	<?php endif; ?>

</div><!-- .container -->

</body>
</html>
		<?php
		exit;
	}

	// =========================================================================
	// Feature 4: Disable comments globally
	// =========================================================================

	/**
	 * Wire up comment disabling hooks.
	 */
	private function init_disable_comments() {
		if ( empty( $this->s['disable_comments'] ) ) {
			return;
		}

		// Close comments on all posts.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );

		// Hide existing comments.
		add_filter( 'comments_array', '__return_empty_array', 10 );

		// Remove comment-related menu pages in admin.
		add_action( 'admin_menu', array( $this, 'remove_comments_menu' ) );

		// Remove comment links from the admin bar.
		add_action( 'admin_bar_menu', array( $this, 'remove_comments_admin_bar' ), 999 );

		// Comments are closed above, but a theme that enqueues comment-reply.js
		// unconditionally (not gated on comments_open()) would still load it.
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_comment_reply_script' ), 100 );
	}

	/**
	 * Remove the Comments menu page from the WordPress admin.
	 */
	public function remove_comments_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Dequeue and deregister the front-end comment-reply script.
	 */
	public function dequeue_comment_reply_script() {
		wp_dequeue_script( 'comment-reply' );
		wp_deregister_script( 'comment-reply' );
	}

	/**
	 * Remove comment-related items from the admin bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function remove_comments_admin_bar( $wp_admin_bar ) {
		$wp_admin_bar->remove_node( 'comments' );
	}

	// =========================================================================
	// Feature 5: Debug log viewer (data methods; rendering is in admin class)
	// =========================================================================

	/**
	 * Check if the debug log file exists and is readable.
	 *
	 * @return bool
	 */
	public function debug_log_exists() {
		return file_exists( WP_CONTENT_DIR . '/debug.log' ) && is_readable( WP_CONTENT_DIR . '/debug.log' );
	}

	/**
	 * Initialise and return the WP_Filesystem object, or null on failure.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private function get_wp_filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() ) {
			return null;
		}
		return $wp_filesystem;
	}

	/**
	 * Maximum number of bytes read from the end of the debug log.
	 * Keeps the viewer safe on multi-hundred-MB logs instead of loading them whole.
	 */
	const DEBUG_LOG_TAIL_BYTES = 524288; // 512 KB.

	/**
	 * Return the last N lines of the debug log.
	 *
	 * Reads at most the last 512 KB of the file (seeking past the rest)
	 * rather than loading the whole file into memory, so an unusually large
	 * debug.log cannot exhaust PHP's memory limit.
	 *
	 * @param int $lines Number of lines to return.
	 * @return string Log content or empty string.
	 */
	public function get_debug_log( $lines = 200 ) {
		$path = WP_CONTENT_DIR . '/debug.log';

		if ( ! $this->debug_log_exists() ) {
			return '';
		}

		// Security: ensure the resolved path is within WP_CONTENT_DIR.
		$real = realpath( $path );
		if ( false === $real || 0 !== strpos( $real, realpath( WP_CONTENT_DIR ) ) ) {
			return '';
		}

		$size = filesize( $real );
		if ( false === $size ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem has no seek/tail primitive; reading the whole file here is exactly the memory issue this method exists to avoid.
		$handle = fopen( $real, 'rb' );
		if ( false === $handle ) {
			return '';
		}

		$offset = $size > self::DEBUG_LOG_TAIL_BYTES ? $size - self::DEBUG_LOG_TAIL_BYTES : 0;
		fseek( $handle, $offset );
		$content = stream_get_contents( $handle );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the handle opened above.
		fclose( $handle );

		if ( false === $content || '' === $content ) {
			return '';
		}

		$all_lines = explode( "\n", $content );

		// A mid-file seek can land inside a line; drop that partial first line.
		if ( $offset > 0 ) {
			array_shift( $all_lines );
		}

		return implode( "\n", array_slice( $all_lines, -absint( $lines ) ) );
	}

	/**
	 * Clear the debug log file (truncate to zero bytes).
	 *
	 * @return bool True on success.
	 */
	public function clear_debug_log() {
		$path = WP_CONTENT_DIR . '/debug.log';

		if ( ! $this->debug_log_exists() ) {
			return false;
		}

		$real = realpath( $path );
		if ( false === $real || 0 !== strpos( $real, realpath( WP_CONTENT_DIR ) ) ) {
			return false;
		}

		$fs = $this->get_wp_filesystem();
		if ( ! $fs ) {
			return false;
		}

		if ( $fs->put_contents( $real, '', FS_CHMOD_FILE ) ) {
			Vectro_Settings::log( 'maintenance', 'Debug log cleared.', 'info' );
			return true;
		}

		return false;
	}
}
