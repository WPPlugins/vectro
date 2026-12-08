=== Vectro: Modular Site Management ===
Contributors: wondanation
Tags: security, performance, maintenance, optimization, hardening
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modular WordPress site management. Security hardening, performance optimization, and maintenance automation, all in one plugin.

== Description ==

Vectro replaces 5-10 separate WordPress plugins with one lightweight, modular solution. Every feature is toggleable. Disabled modules load zero code. The plugin is smart enough to detect other plugins already handling a task and defer to them automatically, with no conflicts and no duplicated effort.

**Engineered for WordPress.**

= Three Modules. 27 Free Features. =

**Security**
Harden your WordPress installation without touching code. Vectro blocks common attack vectors, limits login attempts, hides sensitive information, and runs a daily security scan to keep your site scored and monitored.

**Performance**
Clean up your database, optimise asset loading, and reduce page weight, all from a single settings tab. Every feature is independently toggleable so you only enable what your site actually needs.

**Maintenance**
Take control of WordPress updates, disable comments globally, manage maintenance mode with a clean holding page, and view your debug log from the admin without FTP. The Maintenance module is off by default. Enable it from the Vectro Dashboard before these features apply.

= Security Features =

* Login attempt limiter with IP lockout: configurable max attempts and lockout duration. One shared counter covers the login form, XML-RPC and REST application passwords, and a locked-out IP is refused (403) before any password is checked. Failed attempts are forgotten after 12 hours, and nothing is recorded or locked when no valid client IP can be determined
* Custom login URL: hide wp-login.php behind a custom slug (lowercase letters, numbers and hyphens, at least 4 characters; reserved WordPress paths and existing page, post or term slugs are refused). Requires pretty permalinks and works in subdirectory installs. Logged-out visitors to wp-login.php and /wp-admin/ see your site's normal 404, and /login, /admin and /dashboard no longer redirect to the login page
* Disable XML-RPC: blocks all XML-RPC requests (403, including system.multicall) and removes the X-Pingback header and RSD/pingback links. Turns itself off automatically when Jetpack is active
* Disable file editor: remove the theme and plugin editor from wp-admin
* Hide WordPress version: removes the generator tag, and removes ?ver= from asset URLs only where it matches the WordPress version (plugin and theme asset versions are kept)
* Security headers: X-Content-Type-Options, X-Frame-Options, X-XSS-Protection, Referrer-Policy, Permissions-Policy
* Block author enumeration: stops ?author=N scanning, and returns a 401 for logged-out requests to the /wp/v2/users REST routes (logged-in users, the block editor and application password clients are unaffected)
* Restrict REST API to authenticated users
* Hide login error messages: replace specific username/password errors with a generic message
* Email alerts: an email on every administrator login and on every lockout, with IP address and timestamp (on by default)
* Daily security scan with scoring: checks wp-config permissions, debug mode, default admin user, SSL, DB prefix, and more

= Performance Features =

* Database cleanup: post revisions (keep the newest N per post; off until you turn it on), auto-drafts older than 7 days, trashed posts (permanently deleted through WordPress, together with their comments and meta), spam and trashed comments, expired transients, orphaned post meta
* Database table optimisation: OPTIMIZE TABLE on all WordPress tables
* Scheduled auto-cleanup: daily or weekly via WP-Cron
* Defer JavaScript loading: excludes jQuery and admin scripts automatically
* Remove query strings from static assets (off by default: it stops browsers from getting updated CSS and JavaScript after updates)
* Disable WordPress emojis: removes script and styles (~10KB saved)
* Disable oEmbed: removes wp-embed.js
* Disable Dashicons on the frontend: for non-logged-in visitors only
* Header cleanup: removes RSD link, WLW manifest, shortlink, and optionally RSS feed links
* Lazy load images and iframes: keeps WordPress's native loading="lazy" on for images, and adds it to iframes in post content only when WordPress is not already doing so
* Heartbeat control: configurable interval in admin, disable on frontend

= Maintenance Features =

(This module is off by default. Enable it from the Vectro Dashboard to use any of the following.)

* Auto-update manager: WordPress core updates follow WordPress's own setting by default; you can instead choose disabled, minor-only, or major+minor. Toggle per-plugin and per-theme auto-updates from the same screen as the native Plugins/Themes list, using the same underlying WordPress settings, in one place
* Update email notifications: summary of what was updated
* Maintenance mode: custom holding page with 503 status. Choose a logo from the Media Library, or it uses your site logo (or site name) automatically
* Disable comments globally: single toggle
* Debug log viewer: view wp-content/debug.log from wp-admin without FTP

= Smart Conflict Detection =

Vectro detects popular plugins already handling the same tasks and adjusts automatically. If Wordfence is active, Vectro disables its own login limiter. If WP Rocket is active, Vectro disables its own JS deferral. No conflicts. No duplicated effort. The dashboard shows a single clean notice when adjustments have been made.

Detected plugins include: Wordfence, Sucuri, iThemes Security, Limit Login Attempts Reloaded, WPS Hide Login, All In One Security, Really Simple SSL, WP Rocket, Autoptimize, LiteSpeed Cache, W3 Total Cache, WP-Optimize, Perfmatters, EWWW Image Optimizer, Smush, Asset CleanUp, Easy Updates Manager, Jetpack, and more. Detection refreshes whenever a plugin is activated or deactivated.

= Lightweight by Design =

Every module and feature in Vectro is independently toggleable. A disabled module loads no code at all. Inside an active module, features you turn off add nothing to your pages; the module itself still reads its settings and runs a few light checks.

= Safe Deactivation =

While Vectro is inactive none of its code runs, so every feature simply stops: wp-login.php works normally, and the maintenance page, security headers and XML-RPC block are gone. Deactivation removes Vectro's scheduled tasks and clears active login lockouts. Your settings are never changed, so everything returns as you configured it when you reactivate.

= Vectro Pro =

Vectro Pro is a separate plugin that adds these features:

* Two-factor authentication for admin users
* File change monitoring
* IP blocklist and allowlist
* Country blocking via GeoIP
* Login activity log
* Password strength enforcement
* HTML, inline CSS and inline JS minification
* Asset preloading and DNS prefetch
* Google Fonts served locally
* WooCommerce script optimisation and cart fragment control
* Custom Post Type creator
* Custom Taxonomy creator
* Custom Fields manager
* Login page branding
* Dashboard widget manager
* Admin menu editor
* Disable the block editor (Classic Editor)
* Custom code snippets
* Redirect manager
* Robots.txt editor
* .htaccess editor
* Site health dashboard
* Error log viewer
* Plugin conflict detector
* Self-repair tools
* Page load time and database size tracking
* PHP error email notifications
* Cron job manager
* REST API endpoint tester
* File permissions checker
* Server environment report

Coming soon to Vectro Pro: malware scanner, backups (including cloud storage), uptime monitoring with downtime alerts, and safe mode.

[Learn more about Vectro Pro](https://wpvectro.com)

== Installation ==

1. Upload the vectro folder to the /wp-content/plugins/ directory, or install directly from the WordPress plugin directory.
2. Activate the plugin through the Plugins menu in WordPress.
3. Navigate to Vectro in your WordPress admin menu.
4. Enable the modules you want to use and configure each one from its settings tab.

== Frequently Asked Questions ==

= Will Vectro slow down my site? =

No. Modules you disable load no code, and features you turn off inside an active module add nothing to your pages. Vectro makes no remote requests and does no heavy work on the front end.

= What happens if I deactivate Vectro? =

Every feature stops while Vectro is inactive: wp-login.php works normally, the maintenance page and security headers stop, and XML-RPC is no longer blocked. Vectro's scheduled tasks are removed and active login lockouts are cleared. Your saved settings are not changed, so when you reactivate everything comes back exactly as you configured it, including the custom login URL and maintenance mode if they were on.

= What happens if I delete Vectro? =

All plugin data is removed on deletion: options, transients, activity logs, and any custom database tables. Vectro leaves zero trace.

= What data does Vectro store? =

Vectro keeps no login log. The login limiter stores the IP address of a client that failed to log in, with a count of its failed attempts. That record is removed after a successful login from that IP, after 12 hours without a lockout, or when a lockout ends. If email alerts are on, lockout and admin-login emails (with IP address, username and time) are sent to your alert address. The Activity Log (Vectro → Logs) records settings changes and other admin actions in the wp_options table, including the acting administrator's username and IP address. Only the most recent 200 entries are kept, and you can clear the log at any time with Clear Logs. Deleting Vectro removes the Activity Log along with all other plugin data. Vectro sends nothing to any external service.

= Will it conflict with my existing plugins? =

Vectro detects popular plugins that handle overlapping features and disables its own versions automatically. If Wordfence is active, Vectro disables its login limiter. If WP Rocket is active, Vectro disables its JS deferral. The Compatibility tab in the dashboard shows you exactly what was detected and adjusted. Advanced users can override any auto-adjustment.

= Is it safe to use the custom login URL feature? =

Yes. If you ever forget your custom login URL, there are two ways back in:

1. Recovery constant (keeps Vectro active): add this line to wp-config.php, above the "That's all, stop editing!" line:
   `define( 'VECTRO_DISABLE_LOGIN_URL', true );`
   The custom login URL stops applying and wp-login.php works normally. Log in, check or change the slug under Vectro → Security, then remove the line to turn the custom URL back on.
2. Folder rename: connect via FTP or your host's file manager and rename the /wp-content/plugins/vectro folder (for example to vectro-off). WordPress deactivates the plugin and wp-login.php works again. Rename the folder back afterwards and reactivate Vectro from the Plugins screen.

= What happens when an IP is locked out? =

After the configured number of failed logins, that IP is refused with a 403 on the login page, XML-RPC and REST application-password logins until the lockout ends. Its password attempts are not checked during the lockout. Failed attempts from all three routes count towards the same limit.

= Is the Maintenance module active by default? =

No. Security and Performance are active out of the box; Maintenance (auto-update manager, update emails, maintenance mode, disable comments, debug log viewer) is off by default. Enable it from the Vectro Dashboard's module list before configuring it.

= Does Vectro work with multisite? =

Multisite support is on the roadmap. For now, Vectro is designed and tested for single-site WordPress installations. Activate it per-site only; do not network-activate.

= Where can I get support? =

Post in the WordPress.org support forum for this plugin. We aim to respond within 24 hours on weekdays.

= Is there a Pro version? =

Yes. Vectro Pro adds advanced security and performance features, plus the Site Setup and Diagnostics modules. Visit [wpvectro.com](https://wpvectro.com) to learn more.

== Screenshots ==

1. Dashboard: module cards with enable/disable toggles, security score, active modules count, and compatibility notice.
2. Security settings: login protection, hardening features, security headers, and daily scan configuration.
3. Performance settings: database cleanup, asset optimisation, heartbeat control, and header cleanup.
4. Maintenance settings: auto-update manager, maintenance mode, and debug log viewer.
5. Compatibility tab: detected plugins and auto-adjusted features with force-enable overrides.

== Changelog ==

= 1.0.1 =
* Fix: every settings toggle the Compatibility tab lists as deferred now shows "Managed by [plugin]", including Lazy Load Images, Disable File Editor, Clean Post Revisions and Optimise Database Tables; Core Updates shows it when Easy Updates Manager is active
* Fix: the Compatibility tab uses the same feature names as the settings tabs (for example "Defer JavaScript")
* Fix: ?tab=compatibility opens the Compatibility tab; any other unknown tab opens the Dashboard
* Fix: setting descriptions for Hide WordPress Version, Block Author Enumeration, Lazy Load iFrames and Maintenance Page Logo now describe what each setting does
* Fix: "Available in Vectro Pro" lists and this readme only list features Vectro Pro has today; planned ones are marked "Coming soon"
* Fix: on large screens the Vectro screen fills the admin content area, and the Dashboard's module cards and stats share one grid
* Improved: Login URL Slug shows how to get back in if you are locked out
* Improved: Email Alerts states that it emails on every administrator login and on every lockout
* Improved: the FAQ explains what the Activity Log records and how long it is kept
* Removed em and en dashes from interface text

= 1.0.0 =
* Initial release
* Security module: 11 free features including login
  limiter, custom login URL, XML-RPC disable, security
  headers, author enumeration blocking, REST API
  restriction, hide login errors, email alerts,
  and daily security scan
* Performance module: 11 free features including
  database cleanup, table optimisation, JS deferral,
  emoji and embed removal, lazy loading, heartbeat
  control, and header cleanup
* Maintenance module: 5 free features including
  auto-update manager, maintenance mode, disable
  comments, and debug log viewer
* Smart conflict detection for 19 popular plugins
* Plugin self-security with rate limiting, nonce
  verification, and audit logging
* Lists features available in the separate Vectro Pro
  plugin as plain text, with one upgrade link per module page
* Safe deactivation and clean uninstall
* Login attempt limiter does not trust a client-supplied
  X-Forwarded-For/X-Real-IP/CF-Connecting-IP header by
  default, so it cannot be forged to bypass IP lockouts
* Debug log viewer reads only the last 512 KB of
  debug.log instead of loading the whole file into
  memory, and shows a plain message when no log file
  exists
* Auto-update manager reads and writes WordPress's own
  native per-plugin/per-theme auto-update settings
  directly, rather than keeping a separate list
* Core auto-updates default to "Use WordPress's setting",
  which adds no core auto-update filters; Vectro only
  changes core auto-update behaviour when you explicitly
  choose disabled, minor-only, or major+minor
* Hide WordPress version only removes ?ver= when it
  matches the WordPress version, so plugin and theme
  asset versions are kept
* Remove query strings is off by default, since it stops
  browsers from getting updated CSS and JavaScript
  after updates
* Block author enumeration also returns a 401 for
  logged-out requests to the /wp/v2/users REST routes
* Turning off update summary emails only skips Vectro's
  own summary; WordPress's native update emails are
  unaffected
* Compatibility deferrals for custom login URL, file
  editor, the SSL check, database cleanup, table
  optimisation, lazy load images, and auto-updates are
  enforced, not just shown in the Compatibility tab
* Custom login URL shows logged-out visitors the site's
  normal 404 at wp-login.php and /wp-admin/ (rendered by
  WordPress and your theme as usual), never reveals the
  custom slug, and never interferes with admin-ajax.php,
  admin-post.php, or wp-cron.php
* Deactivating Vectro clears stored login lockouts
* The daily security scan's cron event is removed when
  the feature is turned off
* Disabling comments also removes the front-end
  comment-reply script
* Heartbeat interval cannot be set below the 15-second
  WordPress floor
* Maintenance page logo can be chosen from the Media
  Library by every user (no add-on needed)
* The public maintenance page has no plugin credits or
  links, and its stylesheet is loaded through the
  WordPress styles API
* Compatibility notice shows only on Vectro's own screen,
  and every admin notice is dismissible
* Custom login URL: /login, /admin and /dashboard return
  a 404 instead of redirecting to the custom slug
* New VECTRO_DISABLE_LOGIN_URL wp-config.php constant
  turns the custom login URL off for recovery
* Disable XML-RPC blocks all XML-RPC requests and removes
  the X-Pingback header and RSD/pingback links; it defers
  to Jetpack automatically
* Locked-out IPs are refused (403) before any password is
  checked, and one failure counter covers the login form,
  XML-RPC and REST application passwords
* Custom login URL: the slug is validated on save
  (lowercase letters, numbers and hyphens, at least 4
  characters, not a reserved WordPress path or an
  existing page, post or term slug), pretty permalinks
  are required, subdirectory installs work, and the
  session-expired login popup works at the custom URL
* Login limiter: failed attempts are forgotten after 12
  hours, stale records are pruned daily, and nothing is
  recorded or locked without a valid client IP
* No login log is kept; lockout emails include the time
* Deactivating Vectro no longer changes saved settings
* Conflict detection refreshes whenever a plugin is
  activated or deactivated, and the Compatibility tab
  lists only features this plugin has
* Saving a settings tab keeps the saved value of any
  toggle that is deferred to another plugin
* Database cleanup only removes auto-drafts older than
  7 days, deletes trashed posts through WordPress, and
  revision limiting is off until you turn it on
