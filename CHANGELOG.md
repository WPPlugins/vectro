# Changelog

All notable changes to Vectro are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com).

## [1.0.1] - 2026-12-08
Fixes from the live review of 1.0.0 (docs/LIVE-FINDINGS-2026-12-08.md).

### Fixed
- "Managed by [plugin]" now shows on every settings toggle the
  Compatibility tab lists as deferred: Disable File Editor, Clean Post
  Revisions, Optimise Database Tables and Lazy Load Images were missing
  it. Core Updates shows it when Easy Updates Manager is active.
- Compatibility tab feature names match the settings tabs ("Defer
  JavaScript", not "Defer Js").
- `?tab=compatibility` is accepted as an alias for the Compatibility tab;
  other unknown tab values still fall back to the Dashboard.
- Setting descriptions brought in line with the code: Hide WordPress
  Version, Block Author Enumeration, Lazy Load iFrames, Maintenance Page
  Logo.
- "Available in Vectro Pro" lists (all tabs) and the readme Pro section
  list only features Vectro Pro implements; the malware scanner, backups,
  cloud storage, uptime monitoring, downtime alerts and safe mode are
  under a single "Coming soon to Vectro Pro" line. The Maintenance tab's
  upgrade link reads "See what Vectro Pro includes."
- Large screens: the container fills the admin content area (capped at
  1600px) with WordPress notices on the same edges; the Dashboard's
  module cards and stats row share one auto-fit grid.
- Em and en dashes removed from interface strings and the readme.

### Changed
- Login URL Slug shows a one-line recovery hint
  (VECTRO_DISABLE_LOGIN_URL or renaming the plugin folder).
- Email Alerts description states it emails on every administrator
  login and on every lockout.
- Readme FAQ "What data does Vectro store?" covers the Activity Log
  (username and IP of the acting admin, last 200 entries, removed on
  uninstall).

## [1.0.0] - 2026-04-19
Includes a pre-submission bug-fix pass; see docs/AUDIT-FREE-PLUGIN.md for
the audit that drove it. `wn_vectro_version` (set on activation and
checked by `Vectro_Core::maybe_migrate()`) tracks this as the baseline
version going forward.

### Added
- Core architecture: module registry, settings API,
  conflict detection, self-security, Pro bridge
- Security module: 11 free features including login
  limiter, custom login URL, XML-RPC disable, security
  headers, author enumeration blocking, REST API
  restriction, hide login errors, email alerts,
  and daily security scan
- Performance module: 11 free features including database
  cleanup, table optimisation, JS deferral, emoji and
  embed removal, lazy loading, heartbeat control,
  and header cleanup
- Maintenance module: 5 free features including
  auto-update manager, maintenance mode with branded
  holding page, disable comments, and debug log viewer
- Smart conflict detection for 19 popular plugins
  including Wordfence, WP Rocket, LiteSpeed Cache,
  Sucuri, WP-Optimize, and more
- Plugin self-security with rate limiting, nonce
  verification, and audit logging
- Pro bridge: lists features available in the separate Vectro Pro
  plugin as plain text, with one upgrade link per module page
- Safe deactivation: every feature stops while the plugin is inactive, and saved settings are kept
- Clean uninstall: removes all plugin data on deletion
- Full WPCS compliance
- i18n ready: 225+ strings with vectro text domain

### Fixed (pre-submission hardening)
- Login attempt limiter (`Vectro_Selfguard::get_client_ip()`): trusts
  `REMOTE_ADDR` only by default; a proxy/CDN header is honoured only via
  the `vectro_trusted_proxy_header` filter. Previously trusted
  `X-Forwarded-For`/`X-Real-IP`/`CF-Connecting-IP` unconditionally, which
  a client could forge to bypass IP-based lockouts.
- Debug log viewer: reads at most the last 512 KB of `debug.log` via a
  seeked file read instead of loading the whole file into memory; shows a
  plain "no log file" message instead of rendering nothing when the file
  is absent.
- Auto-update manager: WordPress's native `auto_update_plugins` /
  `auto_update_themes` site options are now the only source of truth for
  per-plugin/per-theme auto-updates. Removed the separate
  `plugin_auto_updates` / `theme_auto_updates` settings arrays; the
  Maintenance tab now reads and writes the native options directly.
  Vectro registers no `auto_update_plugin` / `auto_update_theme`
  filters. A one-time migration merges any existing
  per-item selections into the native options if this ever runs against
  pre-existing settings data.
- Update email notifications: turning the feature off only skips
  Vectro's own summary; it no longer also force-suppresses WordPress's
  native update emails via `auto_core_update_send_email` /
  `send_email_on_update`.
- Compat guards added for several features that were detected as
  conflicting but never actually disabled: custom login URL, file
  editor, the daily scan's SSL check, database cleanup (revisions),
  table optimisation, lazy-load images, and the auto-update manager.
- Custom login URL: logged-out requests to wp-login.php and wp-admin
  get the site's normal 404 (see "404 handling" under the stress-test
  fixes below) instead of a redirect to the homepage. Logged-in users
  are unaffected. Neither this nor the wp-admin redirect interceptor
  fires for admin-ajax.php, admin-post.php, or wp-cron.php
  (`Vectro_Security::is_noninteractive_script()`), so an AJAX response or
  a cron run is never replaced by a 404. wp-login.php's `postpass`, `lostpassword`, `rp`, `resetpass`, and
  `logout` actions are unaffected — they're all reached through the
  custom slug, whose handling was not changed.
- Deactivation deletes all rows from `vectro_lockouts` (`DELETE FROM`,
  not `TRUNCATE`, since some hosts restrict `TRUNCATE` for the DB user a
  plugin runs as); the table itself is kept, uninstall still drops it.
- The daily security scan's cron event is unscheduled when the
  `daily_scan` setting is turned off, matching the pattern already used
  by scheduled cleanup.
- Disabling comments also dequeues/deregisters the front-end
  `comment-reply` script.
- Heartbeat interval is clamped to a 15-second minimum (WordPress's own
  floor) at both save time and read time, instead of silently falling
  back with no feedback.
- Lazy Load iFrames: no longer passes the whole post through `wp_kses()`
  with an iframe-only allowlist, which stripped every other tag from any
  post containing an iframe. It now only inserts `loading="lazy"` into
  `<iframe>` tags that lack a loading attribute and returns everything
  else untouched, and it steps aside entirely when WordPress core is
  already lazy-loading iframes (`wp_lazy_loading_enabled( 'iframe',
  'the_content' )`), so the attribute is never duplicated.
- Disable oEmbed: removes only the public `/oembed/1.0/embed` REST
  endpoint instead of all oEmbed routes, so the `/oembed/1.0/proxy`
  route the block editor uses for embed previews keeps working. Core's
  `wp_filter_oembed_result()` sanitiser for untrusted embed HTML is no
  longer removed.
- Disable Dashicons: dequeues the stylesheet for logged-out visitors
  without deregistering it, so front-end stylesheets that declare
  `dashicons` as a dependency are no longer silently dropped.
- Plugin header `Requires at least` raised from 5.8 to 6.0 to match
  `readme.txt`.

### Removed
- Dead settings keys with no code path: `debug_log_viewer`, and the
  mistyped `auto_update_plugins`/`auto_update_themes` booleans an
  earlier draft of `on_activate()` had seeded.

### Changed
- `readme.txt`: removed the login-URL recovery-key FAQ, the WooCommerce
  exclusion claim, "SureMembers" from the conflict-detection list, and
  "browser details" from the email-alerts description — none matched any
  code in the free plugin. Replaced the recovery-key FAQ with the actual
  recovery path (rename/remove the plugin folder via FTP). Documented
  that the Maintenance module is off by default. Bumped "Tested up to"
  to 7.1.
- Core auto-updates now default to "Use WordPress's setting"
  (`auto_update_core` = `wordpress`), which registers no
  `allow_minor_auto_core_updates` / `allow_major_auto_core_updates`
  filters. Vectro applies those filters only when disabled, minor or
  major is explicitly chosen.
- Admin CSS classes and IDs now use the `vectro-` prefix across the
  admin PHP markup, `admin/css/admin.css` and `admin/js/admin.js`.
- `Requires at least` raised from 6.0 to 6.2 in both the plugin header
  and `readme.txt`, because table-name queries now use the `%i`
  identifier placeholder in `$wpdb->prepare()`, which needs
  WordPress 6.2.
- Hide WordPress version: still removes the generator tag, but now
  strips `?ver=` from CSS/JS URLs only when the value equals the
  WordPress core version (`get_bloginfo( 'version' )`). Plugin and
  theme asset versions are left intact.
- Remove query strings is now off by default (module defaults and the
  activation seed), with a note under the toggle: "Stops browsers from
  getting updated CSS and JavaScript after updates. Only use this if
  you have a specific reason."
- Block author enumeration now also returns a 401 `WP_Error` for
  logged-out requests to the `/wp/v2/users` REST routes, via
  `rest_request_before_callbacks` (after REST authentication), so
  logged-in users, the block editor and application password clients
  are unaffected.

### Review fixes (2026-11-24)
Modules and settings:
- Maintenance page logo: choose any image from the Media Library on the
  Maintenance tab.
- The module loader loads every module registered through the
  `vectro_modules` filter, and dashboard module cards always show the
  enable toggle and the Configure link.

Admin screens and front end:
- Features of the separate Vectro Pro plugin are listed as plain text
  under "Available in Vectro Pro".
- Module upgrade link now reads "More features for this module are
  available in Vectro Pro." (at most one per module page), with no
  `utm_content` parameter.
- The public maintenance page carries no Vectro credit, version, logo
  or wpvectro.com link. With no logo set, it shows the site name.
- The compatibility notice shows only on Vectro's own admin screen and
  disappears when no overlapping plugin is detected. The Multisite
  notice shows only on Vectro's screen and the Plugins screen. Every
  notice is dismissible.

Enqueue:
- The maintenance page stylesheet is registered and printed with
  `wp_print_styles()` instead of a raw `<link>` tag.

Security:
- Custom login URL: `wp_redirect_admin_locations` is unhooked, so
  `/login`, `/admin` and `/dashboard` return a 404 instead of
  redirecting to the custom slug.
- Recovery constant: `define( 'VECTRO_DISABLE_LOGIN_URL', true );` in
  `wp-config.php` turns the custom login URL off, so wp-login.php works
  normally.
- Disable XML-RPC now blocks XML-RPC fully: `xmlrpc.php` answers 403
  before any method (including `system.multicall`) runs, `xmlrpc_methods`
  returns no methods, and the X-Pingback header, RSD link and pingback
  URL are removed. Jetpack is now detected as a compatibility conflict,
  so this feature defers to it automatically (it can be overridden).
- Login lockout is enforced before authentication. A locked IP gets a
  403 on the login page (`login_init`) for GET and POST. On the
  `authenticate` filter (priority 1), core's password authenticators are
  unhooked so the password is never checked. REST application-password
  auth is skipped and answered with a 403.
- One shared failure counter covers every login route: the login form,
  XML-RPC (including `system.multicall`), and REST application passwords
  (`wp_login_failed` + `application_password_failed_authentication`).
  Counted once per request; requests rejected by the lockout itself are
  not counted.

### Stress-test fixes (2026-11-24)
See docs/STRESS-TEST-2026-11-24.md (not shipped).

Custom login URL:
- The slug is validated on save: lowercase letters, numbers and single
  hyphens, 4 to 50 characters; reserved paths (`wp-*`, `admin`, `login`,
  `dashboard`, `feed`, ...) and existing page, post or term slugs are
  refused. Nothing is saved on failure, and the error is shown inline.
- A saved slug that fails the format check is never applied, so a bad
  slug from before can't take over the homepage or `/wp-admin/`.
- Pretty permalinks are required. With plain or `/index.php/`
  permalinks the feature is not applied, can't be switched on, and the
  Security tab explains why.
- Request paths are compared relative to the home path and the WordPress
  path, so subdirectory installs and "WordPress in its own directory"
  work. The raw request path is URL-decoded instead of being passed
  through `sanitize_text_field()`, which stripped percent-encoding.
- wp-login.php is loaded with its globals declared, so the
  session-expired login popup (interim login) works at the custom URL.

Login limiter:
- Failed attempts are forgotten after 12 hours. Stale lockout rows are
  pruned by the daily `vectro_daily_scan` cron, which now also runs
  when only the limiter is on.
- When no valid client IP can be determined, nothing is recorded and no
  lockout applies (no shared `0.0.0.0` record).
- `max_attempts` = 1 locks on the first failure. `max_attempts` and
  `lockout_duration` are clamped server-side (1–20, 5–1440 minutes).
- The free plugin keeps no login log: `wp_vectro_security_log` is no
  longer created or written (uninstall still removes it from earlier
  builds). The lockout email now includes the time.

Conflict detection and settings:
- `Vectro_Compat` is instantiated at boot, so the scan refreshes on
  every plugin activation and deactivation. `Vectro_Selfguard` is
  instantiated too, so its daily integrity check runs.
- The conflict map lists only features this plugin has; entries for
  features it doesn't have were removed.
- Saving a tab no longer overwrites toggles that are deferred to a
  conflicting plugin: disabled inputs aren't sent, and the server keeps
  the saved value of any field not submitted.
- Toggling an unknown module returns an error.

Lifecycle and cleanup:
- Deactivation no longer changes saved settings.
- Revision limiting (`clean_revisions`) is off by default.
- Auto-draft cleanup only removes auto-drafts older than 7 days (core's
  rule). Trashed posts are deleted with `wp_delete_post()`.
- Security and Performance hooks for features that are off are no
  longer registered. `docs/` was added to `.distignore`.

404 handling (custom login URL):
- Logged-out probes of the default login location now get the site's
  normal 404 through WordPress's own pipeline; Vectro no longer includes
  the theme's 404 template itself and exits (which left sites with
  conditionally loaded styles, page-builder 404s or template_redirect
  404 handlers with an unstyled page).
  - wp-login.php (which never runs the template loader): a no-cache
    `wp_safe_redirect()` to a stable path that doesn't exist on the
    site, where WordPress renders its normal 404.
  - /wp-admin/: the `auth_redirect()` Location is replaced with the same
    path, with no-cache headers, so the slug is never revealed.
  - A wp-login.php match on a request that runs the template loader
    (e.g. root /wp-login.php when WordPress lives in its own
    directory): the main query is marked 404 via `pre_handle_404`, with
    404 status and no-cache headers, and WordPress carries on.
  - /login, /admin and /dashboard are left to WordPress (only core's
    redirect to the login page is unhooked), so a real page at one of
    those paths still works and otherwise the site's own 404 shows.
