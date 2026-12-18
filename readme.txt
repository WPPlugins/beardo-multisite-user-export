=== Beardo Multisite User Export ===
Contributors: beardotools
Donate link: https://beardo.tools/donate/
Tags: multisite, export users, user export, csv, network
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Export users from your whole multisite network, or one site, by role, status, and date. CSV or Excel. Deduplicated, audited, HTTPS-only.

== Description ==

**A user export tool built for multisite network admins.**

Beardo Multisite User Export treats your network as a whole rather than as a set of separate sites. Pick a site and export its users, or pick roles and export every matching user across the entire network in a single file, with each person listed exactly once and every site they belong to in the same row.

Everything runs inside your own WordPress installation. There is no account to create, no API key, and no third-party service. The plugin makes zero external requests, and the only thing that ever leaves your server is the file you download.

= Export the network, or export one site =

* **Export by Role** exports across the entire network. Choose one or more roles, see a live count of unique users for each, and download one deduplicated list with a Sites column showing everywhere each user belongs.
* **Export by Site** exports a single subsite. Select the site and the plugin loads the roles that actually exist there, including custom roles that only that site's theme or plugins define, so you export precisely the users you meant to.

= Filter to exactly the users you need =

* One or more roles, each with a user count
* Account status: active, spam, or deleted
* Registration date range
* Your choice of fields: user ID, username, email, first name, last name, role(s), registration date, sites, and status

= Formats that open cleanly =

* **CSV**, UTF-8 with BOM, so accented names and non-Latin scripts open correctly in Excel, Numbers, and Google Sheets
* **Excel** (.xlsx), a genuine Office Open XML workbook that opens directly in Microsoft Excel, LibreOffice, Numbers, and Google Sheets with no format warning

= Security built in, not bolted on =

User exports are personal data. This plugin was written to keep them safe by default and hardened against the mistakes that have gotten other export plugins removed from the directory.

* Exports are available only to super admins, only over HTTPS, and only with a valid security nonce
* Every submitted value is validated server-side against an allowlist: roles, fields, format, site ID, and dates
* Every exported cell is protected against CSV formula injection, so a username like `=HYPERLINK(...)` opens as text, not as a live formula
* Role names coming from subsites are escaped before they reach the admin screen
* No external requests, ever. Nothing is uploaded, synced, or phoned home

= Built for real networks =

* Users are queried in batches of 1,000, so large networks export without timeouts
* Role lists are gathered from every subsite, not just the main site
* Users who belong to several sites appear once, with all of their sites listed
* The admin screen follows your admin color scheme, including dark-mode themes

= A complete audit trail =

Every export is recorded: who ran it, which roles, which site, how many users, and in which format. The Export History tab shows the log, lets you download it as CSV or Excel, and prunes entries older than 90 days automatically. Developers can change the retention window through the `beardo_mue_history_retention_days` network option.

= What it does not do (yet) =

This is a focused export tool. It does not import users, and it exports the core user fields listed above rather than arbitrary user meta or WooCommerce data. If you need those, a general-purpose import/export plugin is a better fit. If you run a network and need a clean, safe, network-aware export, this plugin is built for that.

= Part of the Beardo.Tools family =

Beardo Multisite User Export is one of a set of lightweight, security-first tools for WordPress multisite networks from Beardo.Tools. Each does one job well, follows WordPress coding standards, and ships with a full test suite.

== Installation ==

1. In **Network Admin > Plugins > Add New**, search for "Beardo Multisite User Export" and install it, or upload the `beardo-multisite-user-export` folder to `/wp-content/plugins/`.
2. **Network Activate** the plugin.
3. Go to **Network Admin > Users > Export Users**.

Requirements: WordPress Multisite, HTTPS enabled on the network admin, and a super admin account.

== Frequently Asked Questions ==

= Does this work on a single-site WordPress install? =

No. It is built specifically for multisite networks and requires multisite to be enabled. On a single site it shows an admin notice and does nothing else.

= Why is the Export button disabled? =

Exports require HTTPS. Enable SSL/TLS on your network and the button becomes available. This is deliberate: user data should never travel over an unencrypted connection.

= Who can export users? =

Only super admins, meaning users with the `manage_network` capability. Administrators of individual subsites cannot see or use the export tool.

= What happens with users who belong to several sites? =

In network-wide exports each user appears exactly once, with a Sites column listing every site they belong to. Site-specific exports list only that site's users.

= A subsite uses custom roles. Will they show up? =

Yes. Role lists are collected from every subsite in the network, so roles that a theme or plugin defines on one site only are included, with their correct labels.

= Can I export custom user meta or WooCommerce customer data? =

Not in this version. The export covers user ID, username, email, first name, last name, roles, registration date, sites, and account status.

= Can I import users with this plugin? =

No. It is export-only by design.

= Are exports logged? =

Yes. Every export is recorded in the Export History tab with the user who ran it, the roles, the site, the row count, and the format. Entries are kept for 90 days by default, and the log itself can be downloaded as CSV or Excel. Developers can change the retention window through the `beardo_mue_history_retention_days` network option.

= Does any user data leave my server? =

No. The plugin makes no external requests of any kind. Exports are generated on your server and streamed straight to your browser as a download.

= Is the CSV safe to open in Excel? =

Yes. Every cell is checked for formula-injection characters (`=`, `+`, `-`, `@`, tab, and carriage return) and escaped so spreadsheet applications treat them as text rather than executable formulas.

= Which Excel format is the .xlsx file? =

A standard Office Open XML workbook (.xlsx), the same format Excel itself saves. It opens directly in Excel, LibreOffice, Numbers, and Google Sheets with no format-mismatch notice. Every cell is stored as text, so nothing is ever evaluated as a formula. Excel export requires PHP's zip extension; a clear message is shown if it is missing, and CSV always works.

= What happens when I uninstall the plugin? =

All plugin data is removed: its network options (retention setting, batch size, cache expiry, export history) and cached transients. Nothing is left behind. Files you already downloaded are of course unaffected.

= What versions of WordPress and PHP are required? =

WordPress 5.8 or later and PHP 8.0 or later, with multisite enabled.

== Screenshots ==

1. Export by Site: choose a site and its real roles load, with user counts
2. Export by Role: network-wide role selection with unique user counts
3. Status filter, registration date range, field selection, and CSV or Excel (.xlsx) format
4. Export History: the full audit trail, downloadable as CSV or Excel

== Changelog ==

= 1.4.0 =
* Change: New admin look shared with the other Beardo network plugins: sections down the left (Export by Site, Export by Role, Export History), each setting in its own card, and role and field checkboxes as tiles that highlight when selected
* Change: Buttons, focus rings and highlights follow the user's admin colour scheme
* Change: Export history shows its table and totals in one card; an empty history shows a plain message instead of a notice
* Change: An unknown section in the page URL now opens Export by Site instead of Export History
* Theming: The screen's colours are CSS custom properties scoped to the plugin, so admin themes can re-theme it without overriding selectors

= 1.3.2 =
* Security: CSV exports now use RFC 4180 quoting (quotes doubled, no backslash escape), so a user-supplied name containing a \" sequence can no longer break out of its cell and slip unescaped values past formula-injection protection
* Security: The user status filter now reads the network spam/deleted flags from the user account instead of user meta, where they never exist; previously "Active Users Only" (the default) also exported spam and deleted accounts, the Spam and Deleted filters returned nothing, and the Status column always showed Active
* Hardening: Release workflows pin third-party GitHub Actions to commit SHAs, and CI runs `composer audit`

= 1.3.1 =
* Feature: Export History can now be downloaded as Excel as well as CSV
* Change: Excel exports are now genuine .xlsx workbooks instead of Excel 2003 XML saved as .xls, so Excel opens them without the "file format and extension don't match" warning and Protected View no longer rejects them
* Note: Excel export requires PHP's zip extension; a clear message is shown if it is missing, and CSV is unaffected
* Refactor: CSV and Excel output for both the user export and the history export now share one spreadsheet writer, so every cell in every format is escaped by the same code path

= 1.3 =
* Rebrand: Plugin is now **Beardo Multisite User Export**, published by Beardo.Tools; the slug and text domain are now `beardo-multisite-user-export`
* Rename: All classes, constants, options, transients, hooks, and asset handles now use the `Beardo_MUE` / `beardo_mue_` prefix, matching the Beardo plugin family
* Cleanup: Removed six obsolete `class_alias()` backwards-compatibility shims
* Fix: Corrected the minimum PHP version in composer.json to 8.0, matching the plugin header
* Note: Because the option keys changed, settings and export history from earlier versions are not carried over
* Fix: Export, history-export, and site-roles AJAX handlers were registered under the old `msue_` action names after the rename, so every request silently did nothing; all three now match the `beardo_mue_` actions the forms and script send, with a test that pins them together
* Improvement: All admin-script messages are now translatable via wp_localize_script instead of hardcoded English
* Improvement: Uninstall cleanup now also runs under WP-CLI, which has no logged-in user
* Cleanup: Removed unused sub-tab CSS and prefixed the required-field marker class

= 1.2.1 =
* Improvement: Admin screen now inherits colors from WordPress core and admin themes (dark-mode compatible) — removed hardcoded palette colors from plugin CSS
* Improvement: Export information box now renders as a native WordPress notice

= 1.2 =
* Security: Escape role names/keys/counts at the HTML insertion point in admin JS (prevents stored XSS via subsite-defined role names)
* Security: Validate posted site IDs against existing network sites (AJAX and export paths)
* Security: Apply CSV formula-injection escaping to the history CSV export (matching the main export)
* Security: Unslash and strictly sanitize all request input; strict Y-m-d validation for date filters
* Compliance: Full WordPress Coding Standards alignment — naming, escaping, and i18n on all output; class files renamed to WPCS conventions with previous class names aliased for backwards compatibility
* Compliance: All user-facing strings internationalized with the beardo-multisite-user-export text domain
* Refactor: New Beardo_MUE_Security class centralizes capability/nonce constants, CSV escaping, and site validation
* Performance: Site dropdown no longer switches blogs per site; network role counts cached for 5 minutes; per-site role counts use count_users()
* Cleanup: Removed dead transient references, a no-op JS branch, and inline styles (moved to CSS classes)
* Requires PHP 8.0

= 1.1 =
* Maintenance: Updated plugin tooling baseline and test coverage pipeline

= 1.0.3 =
* Maintenance: Minor revision update

= 1.0.2 =
* Maintenance: Minor revision update

= 1.0.1 =
* Fix: Plugin Check/PHPCS escaping warnings in Excel export output
* Fix: Removed direct database query from uninstall routine

= 1.0.0 =
* Initial release
* CSV and Excel export support
* Multi-role and multi-site filtering with per-role user counts
* User status filtering (active, spam, deleted)
* Registration date range filtering
* Export history tracking with configurable retention
* CSV formula-injection prevention and HTTPS enforcement
* Chunked query processing for large networks

== Upgrade Notice ==

= 1.4.0 =
Interface release: the export screen adopts the shared Beardo network admin look. No change to export files or settings; safe to update.

= 1.3.2 =
Security hardening release: fixes CSV quoting so user-supplied names cannot spill into adjacent cells, and fixes the status filter so "Active Users Only" no longer includes spam and deleted accounts. Update recommended for all networks.

= 1.3.1 =
Feature release: Export History now downloads as Excel too, and all Excel exports are genuine .xlsx files that open with no format warning. Safe to update; no action required. Excel export needs PHP's zip extension, CSV works everywhere.

= 1.3 =
Rebrand release: the plugin is now Beardo Multisite User Export. Internal option keys changed, so the export history from earlier versions is not carried over and the retention window returns to its 90-day default.

= 1.2.1 =
Visual polish: the admin screen now follows your admin color scheme, including dark-mode admin themes.

= 1.2 =
Security hardening release (admin XSS fix, input validation, CSV escaping). Update recommended for all networks.
