<?php
/**
 * Vectro Performance Module: 11 free features.
 *
 *  1.  Database cleanup (revisions, auto-drafts, trash, spam, transients, orphaned meta)
 *  2.  Database table optimisation
 *  3.  Scheduled auto-cleanup (daily or weekly)
 *  4.  Defer/delay JavaScript loading
 *  5.  Remove query strings from static assets
 *  6.  Disable WordPress emojis
 *  7.  Disable oEmbed/embeds
 *  8.  Disable Dashicons on frontend (non-logged-in visitors)
 *  9.  Header cleanup (RSD, WLW manifest, shortlink, feed links)
 * 10.  Lazy load images and iframes (native)
 * 11.  Heartbeat control
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Performance
 */
class Vectro_Performance {

	/**
	 * Module slug.
	 *
	 * @var string
	 */
	private $slug = 'performance';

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
	);

	/**
	 * Constructor: wire up all enabled features.
	 */
	public function __construct() {
		$this->s = Vectro_Settings::get_all( $this->slug, self::$defaults );

		$compat = 'performance';

		// Feature 6: Disable emojis.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'disable_emojis' ) && ! empty( $this->s['disable_emojis'] ) ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}

		// Feature 7: Disable embeds.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'disable_embeds' ) && ! empty( $this->s['disable_embeds'] ) ) {
			add_action( 'init', array( $this, 'disable_embeds' ), 9999 );
		}

		// Feature 5: Remove query strings.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'remove_query_strings' ) && ! empty( $this->s['remove_query_strings'] ) ) {
			add_filter( 'style_loader_src', array( $this, 'strip_query_strings' ), 15 );
			add_filter( 'script_loader_src', array( $this, 'strip_query_strings' ), 15 );
		}

		// Feature 4: Defer JS.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'defer_js' ) && ! empty( $this->s['defer_js'] ) ) {
			add_filter( 'script_loader_tag', array( $this, 'add_defer_attribute' ), 10, 2 );
		}

		// Feature 10: Lazy load images.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'lazy_load_images' ) && ! empty( $this->s['lazy_load_images'] ) ) {
			add_filter( 'wp_lazy_loading_enabled', '__return_true' );
		}

		// Feature 10: Lazy load iframes (post content filter).
		if ( ! empty( $this->s['lazy_load_iframes'] ) ) {
			add_filter( 'the_content', array( $this, 'add_lazy_load_iframes' ) );
		}

		// Feature 8: Disable Dashicons on frontend.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'disable_dashicons' ) && ! empty( $this->s['disable_dashicons'] ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_dashicons' ) );
		}

		// Feature 9: Header cleanup (hooked only when at least one item is on).
		if ( ! empty( $this->s['remove_rsd_link'] ) || ! empty( $this->s['remove_wlwmanifest'] ) || ! empty( $this->s['remove_shortlink'] ) || ! empty( $this->s['remove_feed_links'] ) ) {
			add_action( 'init', array( $this, 'cleanup_head' ) );
		}

		// Feature 11: Heartbeat control.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'heartbeat_control' ) && ! empty( $this->s['heartbeat_control'] ) ) {
			add_action( 'init', array( $this, 'control_heartbeat' ) );
		}

		// Features 1, 2, 3: Revisions limit + scheduled cleanup.
		if ( ! Vectro_Compat::is_feature_blocked( $compat, 'clean_revisions' ) && ! empty( $this->s['clean_revisions'] ) ) {
			$keep = absint( $this->s['revisions_to_keep'] );
			add_filter(
				'wp_revisions_to_keep',
				function ( $_num, $_post ) use ( $keep ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress filter passes these; only $keep is needed.
					return $keep;
				},
				10,
				2
			);
		}

		$this->schedule_cleanup();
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
	// Feature 6: Disable emojis
	// =========================================================================

	/**
	 * Remove all WordPress emoji scripts, styles, and filters.
	 */
	public function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
			}
		);

		// No emoji SVG URL, so core never adds its emoji dns-prefetch hint.
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	// =========================================================================
	// Feature 7: Disable embeds
	// =========================================================================

	/**
	 * Remove oEmbed discovery links, scripts, and the public oEmbed endpoint.
	 *
	 * The oembed/1.0/proxy route is deliberately kept: the block editor
	 * fetches embed previews through it, so removing it breaks embed blocks.
	 * WordPress's wp_filter_oembed_result() sanitiser is also left in place,
	 * since it only acts on HTML from untrusted providers.
	 */
	public function disable_embeds() {
		add_filter( 'rest_endpoints', array( $this, 'remove_oembed_embed_endpoint' ) );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_filter( 'embed_oembed_discover', '__return_false' );

		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return array_diff( (array) $plugins, array( 'wpembed' ) );
			}
		);

		add_action(
			'wp_footer',
			function () {
				wp_dequeue_script( 'wp-embed' );
			}
		);
	}

	/**
	 * Remove the public oEmbed endpoint that lets other sites embed this site's posts.
	 *
	 * @param array $endpoints Registered REST endpoints.
	 * @return array
	 */
	public function remove_oembed_embed_endpoint( $endpoints ) {
		unset( $endpoints['/oembed/1.0/embed'] );
		return $endpoints;
	}

	// =========================================================================
	// Feature 5: Remove query strings
	// =========================================================================

	/**
	 * Strip ?ver= query arg from CSS/JS URLs.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_query_strings( $src ) {
		if ( false !== strpos( $src, '?ver=' ) || false !== strpos( $src, '&ver=' ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	// =========================================================================
	// Feature 4: Defer JS
	// =========================================================================

	/**
	 * Add defer attribute to script tags, excluding jQuery and admin scripts.
	 *
	 * @param string $tag    Script HTML tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_defer_attribute( $tag, $handle ) {
		$exclude = array( 'jquery', 'jquery-core', 'jquery-migrate' );

		if ( is_admin() ) {
			return $tag;
		}

		if ( in_array( $handle, $exclude, true ) ) {
			return $tag;
		}

		if ( false !== strpos( $tag, ' defer' ) ) {
			return $tag;
		}

		return str_replace( ' src=', ' defer src=', $tag );
	}

	// =========================================================================
	// Feature 10: Lazy load iframes
	// =========================================================================

	/**
	 * Add loading="lazy" to iframe tags in post content that lack a loading attribute.
	 *
	 * Only each <iframe ...> opening tag is touched; everything else in the
	 * post is returned byte for byte. Nothing user-supplied is inserted, so
	 * there is nothing to escape: the only addition is the fixed string
	 * loading="lazy".
	 *
	 * When WordPress core is already lazy-loading iframes in post content
	 * (wp_lazy_loading_enabled( 'iframe', 'the_content' )), core adds the
	 * attribute itself in wp_filter_content_tags() at priority 12, including
	 * its own above-the-fold exemptions. This filter then steps aside so the
	 * attribute is never added twice or ahead of core's decision.
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public function add_lazy_load_iframes( $content ) {
		if ( false === stripos( $content, '<iframe' ) ) {
			return $content;
		}

		if ( wp_lazy_loading_enabled( 'iframe', 'the_content' ) ) {
			return $content;
		}

		$filtered = preg_replace_callback(
			'/<iframe\b[^>]*>/i',
			function ( $matches ) {
				if ( preg_match( '/\sloading\s*=/i', $matches[0] ) ) {
					return $matches[0];
				}
				// Keep the tag name exactly as written; only the attribute is inserted.
				return preg_replace( '/^<(iframe)\b/i', '<$1 loading="lazy"', $matches[0], 1 );
			},
			$content
		);

		// preg_replace_callback() returns null on a PCRE failure; never lose the post.
		return null === $filtered ? $content : $filtered;
	}

	// =========================================================================
	// Feature 8: Disable Dashicons on frontend
	// =========================================================================

	/**
	 * Dequeue Dashicons stylesheet for non-logged-in visitors.
	 *
	 * Dequeue only, never deregister: a deregistered handle makes WordPress
	 * silently drop every front-end stylesheet that declares 'dashicons' as a
	 * dependency. Dequeued, it still loads when such a stylesheet needs it.
	 */
	public function disable_dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
		}
	}

	// =========================================================================
	// Feature 9: Header cleanup
	// =========================================================================

	/**
	 * Remove unnecessary tags from wp_head based on settings.
	 */
	public function cleanup_head() {
		if ( ! empty( $this->s['remove_rsd_link'] ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( ! empty( $this->s['remove_wlwmanifest'] ) ) {
			remove_action( 'wp_head', 'wlwmanifest_link' );
		}
		if ( ! empty( $this->s['remove_shortlink'] ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( ! empty( $this->s['remove_feed_links'] ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
	}

	// =========================================================================
	// Feature 11: Heartbeat control
	// =========================================================================

	/**
	 * Reduce or disable the WordPress heartbeat.
	 */
	public function control_heartbeat() {
		// WordPress itself refuses intervals below 15s, so a lower saved
		// value would otherwise be silently ignored with no feedback.
		$freq     = max( 15, absint( $this->s['heartbeat_frequency'] ) );
		$no_front = ! empty( $this->s['heartbeat_disable_frontend'] );

		if ( $no_front && ! is_admin() ) {
			wp_deregister_script( 'heartbeat' );
			return;
		}

		add_filter(
			'heartbeat_settings',
			function ( $settings ) use ( $freq ) {
				$settings['interval'] = $freq;
				return $settings;
			}
		);
	}

	// =========================================================================
	// Features 1, 2, 3: Database cleanup + scheduling
	// =========================================================================

	/**
	 * Schedule (or unschedule) the cleanup cron event.
	 */
	private function schedule_cleanup() {
		if ( empty( $this->s['auto_cleanup'] ) ) {
			if ( wp_next_scheduled( 'vectro_scheduled_cleanup' ) ) {
				wp_clear_scheduled_hook( 'vectro_scheduled_cleanup' );
			}
			return;
		}

		add_action( 'vectro_scheduled_cleanup', array( $this, 'run_scheduled_cleanup' ) );

		$frequency = ( 'daily' === $this->s['cleanup_frequency'] ) ? 'daily' : 'weekly';

		if ( ! wp_next_scheduled( 'vectro_scheduled_cleanup' ) ) {
			wp_schedule_event( time(), $frequency, 'vectro_scheduled_cleanup' );
		}
	}

	/**
	 * Run cleanup tasks on cron schedule.
	 */
	public function run_scheduled_cleanup() {
		$results = $this->run_cleanup();
		Vectro_Settings::log( 'performance', 'Scheduled cleanup complete: ' . implode( ', ', $results ), 'info' );
		update_option( 'wn_vectro_last_cleanup', array( 'time' => current_time( 'mysql' ) ) );
	}

	/**
	 * Run all enabled cleanup tasks and return a summary array.
	 *
	 * @return string[] Summary of each task result.
	 */
	public function run_cleanup() {
		global $wpdb;
		$results = array();

		// Post revisions.
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'clean_revisions' ) && ! empty( $this->s['clean_revisions'] ) ) {
			$keep = absint( $this->s['revisions_to_keep'] );
			if ( 0 === $keep ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$count = $wpdb->query( "DELETE FROM `{$wpdb->posts}` WHERE post_type = 'revision'" );
			} else {
				// Keep the N newest revisions per parent post.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$parent_ids = $wpdb->get_col( "SELECT DISTINCT post_parent FROM `{$wpdb->posts}` WHERE post_type = 'revision'" );
				$count      = 0;
				foreach ( $parent_ids as $parent_id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$old_ids = $wpdb->get_col(
						$wpdb->prepare(
							"SELECT ID FROM `{$wpdb->posts}` WHERE post_type = 'revision' AND post_parent = %d ORDER BY post_date DESC LIMIT %d, 999999",
							$parent_id,
							$keep
						)
					);
					if ( ! empty( $old_ids ) ) {
						$placeholders = implode( ',', array_fill( 0, count( $old_ids ), '%d' ) );
						// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
						$count += $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->posts}` WHERE ID IN ($placeholders)", $old_ids ) );
						// phpcs:enable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
					}
				}
			}
			/* translators: %d: number deleted */
			$results[] = sprintf( _n( '%d revision deleted.', '%d revisions deleted.', $count, 'vectro' ), $count );
		}

		// Auto-drafts older than 7 days, the same rule as core's
		// wp_delete_auto_drafts(). A post someone opened with "Add New" is an
		// auto-draft until its first save, so recent ones are never touched.
		if ( ! empty( $this->s['clean_auto_drafts'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids   = $wpdb->get_col( "SELECT ID FROM `{$wpdb->posts}` WHERE post_status = 'auto-draft' AND DATE_SUB( NOW(), INTERVAL 7 DAY ) > post_date" );
			$count = $this->delete_posts( $ids );
			/* translators: %d: number of auto-drafts deleted */
			$results[] = sprintf( _n( '%d auto-draft deleted.', '%d auto-drafts deleted.', $count, 'vectro' ), $count );
		}

		// Trashed posts, through wp_delete_post() so their comments, meta,
		// term relationships and attachments go with them, and other plugins
		// (e.g. WooCommerce) see the usual delete hooks.
		if ( ! empty( $this->s['clean_trashed_posts'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids   = $wpdb->get_col( "SELECT ID FROM `{$wpdb->posts}` WHERE post_status = 'trash'" );
			$count = $this->delete_posts( $ids );
			/* translators: %d: number of trashed posts deleted */
			$results[] = sprintf( _n( '%d trashed post deleted.', '%d trashed posts deleted.', $count, 'vectro' ), $count );
		}

		// Spam comments.
		if ( ! empty( $this->s['clean_spam_comments'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$count = $wpdb->query( "DELETE FROM `{$wpdb->comments}` WHERE comment_approved = 'spam'" );
			/* translators: %d: number of spam comments deleted */
			$results[] = sprintf( _n( '%d spam comment deleted.', '%d spam comments deleted.', $count, 'vectro' ), $count );
		}

		// Trashed comments.
		if ( ! empty( $this->s['clean_trash_comments'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$count = $wpdb->query( "DELETE FROM `{$wpdb->comments}` WHERE comment_approved = 'trash'" );
			/* translators: %d: number of trashed comments deleted */
			$results[] = sprintf( _n( '%d trashed comment deleted.', '%d trashed comments deleted.', $count, 'vectro' ), $count );
		}

		// Expired transients.
		if ( ! empty( $this->s['clean_transients'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$count = $wpdb->query(
				"DELETE a, b FROM `{$wpdb->options}` a LEFT JOIN `{$wpdb->options}` b
				 ON b.option_name = REPLACE(a.option_name, '_timeout_', '_')
				 WHERE a.option_name LIKE '_transient_timeout_%'
				 AND a.option_value < UNIX_TIMESTAMP()"
			);
			/* translators: %d: number of expired transients deleted */
			$results[] = sprintf( _n( '%d expired transient cleaned.', '%d expired transients cleaned.', $count, 'vectro' ), $count );
		}

		// Orphaned post meta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = $wpdb->query(
			"DELETE pm FROM `{$wpdb->postmeta}` pm
			 LEFT JOIN `{$wpdb->posts}` p ON p.ID = pm.post_id
			 WHERE p.ID IS NULL"
		);
		/* translators: %d: number of orphaned meta rows deleted */
		$results[] = sprintf( _n( '%d orphaned meta row deleted.', '%d orphaned meta rows deleted.', $count, 'vectro' ), $count );

		// Optimise tables (Feature 2).
		if ( ! Vectro_Compat::is_feature_blocked( $this->slug, 'optimize_tables' ) && ! empty( $this->s['optimize_tables'] ) ) {
			// TODO: Multisite: On the network main site $wpdb->prefix is 'wp_',
			// so LIKE 'wp_%' matches every subsite's tables (wp_2_posts, wp_3_posts,
			// etc.). This would optimize tables belonging to other sites, which is
			// beyond the scope of a per-site activation. Before enabling on Multisite,
			// scope the LIKE pattern to tables that truly belong to the current site
			// (e.g. use get_blog_prefix() and exclude global network tables).
			$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tables    = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
			$optimised = 0;
			foreach ( $tables as $table_row ) {
				$table_name = array_values( (array) $table_row )[0];
				$wpdb->query( $wpdb->prepare( 'OPTIMIZE TABLE %i', $table_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				++$optimised;
			}
			/* translators: %d: number of database tables optimised */
			$results[] = sprintf( _n( '%d table optimised.', '%d tables optimised.', $optimised, 'vectro' ), $optimised );
		}

		update_option( 'wn_vectro_last_cleanup', array( 'time' => current_time( 'mysql' ) ) );

		return $results;
	}

	/**
	 * Permanently delete posts with wp_delete_post().
	 *
	 * @param int[] $ids Post IDs.
	 * @return int Number deleted.
	 */
	private function delete_posts( $ids ) {
		$count = 0;
		foreach ( (array) $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Return a quick stat summary of cleanable items in the database.
	 *
	 * @return array
	 */
	public function get_db_stats() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$revisions   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->posts}` WHERE post_type = 'revision'" );
		$auto_drafts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->posts}` WHERE post_status = 'auto-draft' AND DATE_SUB( NOW(), INTERVAL 7 DAY ) > post_date" );
		$trash_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->posts}` WHERE post_status = 'trash'" );
		$spam        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->comments}` WHERE comment_approved = 'spam'" );
		$transients  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->options}` WHERE option_name LIKE '_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()" );
		// TODO: Multisite: This query returns the total size of ALL tables in the
		// database (filtered only by DB_NAME), not just the tables belonging to the
		// current site. On a large Multisite network the reported size will be the
		// entire network's database size, which is misleading. To report per-site
		// size, filter by table names that match the current site's prefix via an
		// additional LIKE condition on TABLE_NAME.
		$db_size_raw = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s',
				DB_NAME
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$db_size = $db_size_raw ? size_format( (float) $db_size_raw ) : __( 'N/A', 'vectro' );

		return array(
			'revisions'   => $revisions,
			'auto_drafts' => $auto_drafts,
			'trash_posts' => $trash_posts,
			'spam'        => $spam,
			'transients'  => $transients,
			'db_size'     => $db_size,
		);
	}
}
