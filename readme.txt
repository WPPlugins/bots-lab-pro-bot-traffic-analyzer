=== Bots Lab Pro - Bot Traffic Analyzer ===
Contributors: wpprolab
Tags: bots, security, bot analyzer, bad bots, server monitor
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.3.30
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which bots visit your WordPress site and how dangerous they are: full analysis, optional search engine checks and threats explained.

== Description ==

Bots Lab Pro - Bot Traffic Analyzer analyses every visit to your site with the same engine as Bots Lab Pro and shows it in the same panel:

* Total visitors, bots and humans, by category (search engines, AI crawlers, SEO tools, scrapers, scanners…).
* Risk score of every visitor and the signals behind it.
* Optional search engine verification by forward-confirmed reverse DNS (off by default) to detect fake Googlebots.
* Threat control with a real protection score and the threats found on your site.
* Live traffic, visitors, rules evaluated in simulation (what would have been blocked), access-log analysis and server monitor.
* AI crawlers: which AI companies read your site, what for and which content they take.
* Coordinated attacks: IPs acting together grouped into one campaign, with the reasons.
* WooCommerce: price checks, catalogue copying, coupon testing, automated checkouts and cart abuse detected.
* Full detail of every visitor: IP, user agent, network, pages, sessions and request log.
* Read-only analytical summaries and informational previews of commercial modules (threat intelligence, reports and alerts, agency dashboard, early protection, server rules, privacy tools and tests), so you can see exactly what you get.
* Informational cards describe the separately distributed commercial plugin and link to its website. No commercial protection action is implemented by this analyzer.

The free version only analyses: it never blocks, challenges or slows down any visitor, and it never enforces simulated protection decisions. It stores analytical data locally.

= Bots Lab Pro =

Everything the free version shows, plus the protection: blocking before your theme and other plugins run (or, with the optional early protection, before regular plugins load), autopilot, 20+ firewall rules, IP/network/country lists, emergency mode, AI crawler policies, WooCommerce anti-fraud, branded PDF reports, Telegram alerts, agency dashboard, GDPR tools and exports.

https://wp-store.net/bots-lab-pro-anti-bot-protection

The analyzer is independently functional and stores its own analytical data.

== External services ==

Bots Lab Pro - Bot Traffic Analyzer only contacts outside services in the cases below. No data is sent to the plugin author or to WP Pro Lab.

* **DNS lookups to verify search engines (optional, OFF by default).** Only if an administrator enables "Verify search engines automatically (DNS)" in the settings or the setup wizard, or presses "Verify DNS" on a specific visitor, the plugin performs a reverse DNS lookup of the IP of a visitor that claims to be a search engine (Googlebot, Bingbot…), or of the visitor you selected, and a forward lookup of the resulting host name, using your server's normal DNS resolver. The resolver is selected by the hosting provider; its terms and privacy policy apply. While the option is off, no visitor IP is queried automatically, neither from live traffic nor from imported logs. Only the IP address and host name are queried. No third-party API is used.
* **Optional reverse DNS enrichment (OFF by default).** When enabled explicitly in the analysis settings, ordinary visitor IP addresses are queried through the server-configured DNS resolver in background batches to identify hosting networks. The resolver is selected by the hosting provider; its terms and privacy policy apply. Disable the option to stop these enrichment queries.
* **ip-api.com geolocation (optional, OFF by default).** Only if you enable it in the settings (and enter an ip-api key), the IP addresses of visitors whose country could not be determined locally (neither by your CDN/server headers nor by the local database) are sent in batches, in a background task, to ip-api.com to get their country and network. IP addresses that were already located locally, and private or reserved addresses, are never sent. Only the encrypted HTTPS endpoint (pro.ip-api.com) is used, and it requires an HTTPS-compatible ip-api key. Without a key no remote IP lookup occurs; local databases and headers remain available. Terms: https://ip-api.com/docs/legal — Privacy policy: https://ip-api.com/docs/legal
* **Self test (only when you run it).** The "Tests" tool makes one request from your server to your own home page to check caching and that the plugin is working. Nothing leaves your site.

The links to Bots Lab Pro in the panel are normal links; nothing is loaded from external servers (no CDN, no external fonts or scripts).

== Privacy ==

The analyzer stores visitor IP addresses, user agents, requested paths and query strings, referrers, timestamps, request status, risk signals and server metrics in local WordPress database tables. Default retention is 7 days for normal requests, 30 days for threat requests and 90 days for visitor profiles. Site administrators are responsible for appropriate notices and legal basis. Traffic analysis can be switched off in the analysis settings. External enrichment is optional as described above.

The optional browser signal is OFF by default (including upgrades until explicitly enabled in Settings). It uses the first-party sessionStorage key wpbl_beacon to send one signal per browser tab/session, containing a WordPress nonce and the navigator.webdriver boolean to this site's AJAX endpoint. The server associates the signal with the existing IP/user-agent visitor record. No screen width or language count is transmitted. The endpoint refuses signals when this feature or analysis is disabled. Site administrators should obtain any required visitor consent before enabling it.

Private log uploads and MMDB databases are stored in the plugin-specific uploads directory. Before writing private files the plugin checks direct HTTP access using harmless probe files and refuses the upload if access denial cannot be confirmed. Apache/IIS deny rules are supplied; Nginx or other servers must deny all direct web access to this directory (including temporary files). Existing files from older installations must be protected by the server as well. A failed or inconclusive check does not affect database-based traffic analysis or reading uncompressed server logs.

== Screenshots ==

1. Main dashboard with total visitors, bots vs humans and category breakdown.
2. Detailed visitor profile with risk score, signals and request log.
3. AI crawlers analysis showing which AI companies are reading the site.
4. Coordinated attack detection with grouped IPs and campaign reasons.
5. Live traffic view and access log analysis.
6. Server monitor with performance metrics.
7. Threat control panel with protection score and detected threats.
8. WooCommerce-specific detections (price checks, cart abuse, automated checkouts).

== Changelog ==

= 2.3.30 =
* Automatic search engine verification by DNS is now opt-in and OFF by default, also after updating. No visitor IP is queried unless an administrator enables it or presses "Verify DNS".
* The same setting now applies to imported access logs and to the diagnostics panel.
* Updated the privacy information and removed the Author URI.

= 2.3.29 =
* Documented the queries whose number of placeholders depends on a runtime list (IN lists and optional filters) for Plugin Check.

= 2.3.28 =
* LIKE wildcards are now passed to $wpdb->prepare() as replacement parameters.
* IN lists and dynamic filters pass their values as individual replacement parameters (Plugin Check clean-up).

= 2.3.27 =
* Requires WordPress 6.2 or later: all database queries now pass table names through the %i identifier placeholder of $wpdb->prepare().
* Dynamic filters, sorting and ID lists are built only from fixed SQL fragments with placeholders; every value goes through $wpdb->prepare().
* ip-api.com (optional, off by default) now only receives IPs that could not be located locally; already-located IPs are never sent.
* The self-test and WooCommerce checks now state that this edition only monitors and does not block.

= 2.3.26 =
* Prefixed all global variables in admin view templates.

= 2.3.25 =
* Tested up to WordPress 7.2.
* Added explicit nonce verification and input sanitization to the MMDB upload handler.

= 2.3.24 =
* Use WordPress upload and filesystem APIs for private MMDB uploads and access checks.

= 2.3.23 =
* Renamed the plugin and updated its slug and text domain.

= 2.3.22 =
* Localize the full protection button.

= 2.3.21 =
* Restore the promotional autopilot modal button.

= 2.3.20 =
* Clarified what the promoted Pro autopilot does.

= 2.3.19 =
* Clearly labeled the optional Pro autopilot promotion and linked directly to the separate product.
* Folded the native WordPress sidebar on plugin screens only, without automatically changing the saved user preference.

= 2.3.18 =
* Corrected the display name and clarified the optional Pro link on the installed plugins screen.

= 2.3.17 =
* Optional administrator-selected menu placement; standard placement remains the default.

= 2.3.15 =
* Added a first-install welcome dialog and removed the duplicate analysis settings banner.

= 2.3.14 =
* Automatic protection cards are informational only. All retained sessions and rule test rows are accessible; IP lists are paginated. The risk indicator describes observed traffic, not site protection.

= 2.3.13 =
* Read-only rule tests against retained traffic and administrator-confirmed analytical data deletion.
* Rule tests report unavailable historical fields separately and scan all retained rows in batches. Visitor profile fields reflect the current profile.

= 2.3.12 =
* Informational protection cards instead of disabled settings fields.
* Opt-in browser signal with endpoint enforcement and HTTPS-only remote geolocation.
* Fail-closed checks before writing private upload files; prefer official translations.

= 2.3.11 =
* Removed residual commercial configuration and server export preparation.
* Restricted cross-site analytics to network administrators; improved archive handling and privacy disclosures.

= 2.3.7 =
* Analysis-only settings and simulated decisions; removed unused commercial configuration and executable early-protection file loading.
* Improved asset loading, documentation and compatibility checks.
* Full visitor details remain available with normal pagination, without commercial quotas.