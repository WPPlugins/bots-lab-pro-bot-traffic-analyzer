<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * The web-level firewall.
 *
 * Order of decisions for each request:
 *   0. Emergency switch / mode off / CLI / cron            → do nothing
 *   1. Admins, admin IPs, the server itself                → do nothing (never logged, never blocked)
 *   2. Logged-in users (optional)                          → logged, never blocked
 *   3. IP allowlist                                        → allow
 *   4. SEO safe mode: real/pending search engines,
 *      robots.txt, sitemaps                                → allow
 *   5. IP blocklist / temporary bans                       → block
 *   6. Rules (priority order, first terminal action wins)  → allow|block|challenge|throttle|ban
 *   7. Default                                             → allow
 *
 * In "monitor" mode every decision is computed and logged as simulated, nothing is enforced.
 * Any internal error falls back to "allow" (fail-open): the firewall can never take the site down.
 */
class WPBL_Firewall {

	/** @var WPBL_Firewall|null */
	private static $instance = null;

	/** @var array|null */
	private static $settings = null;

	private $ctx      = null;
	private $visitor  = null;
	private $decision = null;
	private $matches  = array();
	private $logged_in_exempt = false;
	private $done     = false;
	private $no_log   = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function defaults() {
		return array(
			'mode'               => 'monitor', // off | monitor
			'admin_menu_position'=> '80', // Standard unless explicitly changed by an administrator.
			'wizard_done'        => 0,
			'seo_safe'           => 1,
			'exempt_logged_in'   => 1,
			'auto_allow_admin_ip'=> 1,
			'ip_source'          => 'auto',
			'trusted_proxies'    => '',
			'log_requests'       => 'all', // all | suspicious
			'retention_requests' => 30,
			'retention_visitors' => 90,
			'retention_legit'    => 7,       // normal traffic is kept less than threats
			'sample_legit'       => 100,     // % of normal traffic stored (threats: always 100%)
			'max_rows'           => 1000000, // request rows cap (0 = no cap)





			'js_beacon'          => 0,
			'dns_verify'         => 0, // automatic search-engine verification by DNS: opt-in
			'rdns_enrich'        => 0,
			'geo_provider'       => 'local', // local (headers + mmdb) | api
			'geo_api_key'        => '', // HTTPS-compatible ip-api key


			'excluded_paths'     => '',
			'ignored_paths'      => '',
			'delete_on_uninstall'=> 0,
			'honeypot'           => 1,







		);
	}

	public static function settings() {
		if ( null === self::$settings ) {
			$s = get_option( 'wpbl_shield_settings', array() );
			self::$settings = wp_parse_args( array_intersect_key( is_array( $s ) ? $s : array(), self::defaults() ), self::defaults() );
			// Free version: analysis only. Nothing is ever blocked, challenged or throttled; the
			// rules still evaluate every request so the panel shows what Pro would have stopped.
			if ( ! get_option( 'wpbl_beacon_opt_in', false ) ) { self::$settings['js_beacon'] = 0; }
			if ( empty( self::$settings['geo_api_key'] ) ) { self::$settings['geo_provider'] = 'local'; }
			self::$settings['mode'] = 'off' === self::$settings['mode'] ? 'off' : 'monitor';
		}
		return self::$settings;
	}

	public static function flush_settings() {
		self::$settings = null;
	}

	/* ------------------------------------------------------------------
	 * Boot
	 * ------------------------------------------------------------------ */

	public function boot() {
		// Hooks that must exist whatever happens below.
		add_action( 'wp_login', array( $this, 'remember_admin_ip' ), 10, 2 );
		add_action( 'wp_ajax_wpbl_beacon', array( $this, 'ajax_beacon' ) );
		add_action( 'wp_ajax_nopriv_wpbl_beacon', array( $this, 'ajax_beacon' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'print_beacon' ) );
		add_action( 'wp_footer', array( $this, 'print_honeypot' ), 100 );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 99, 2 );

		if ( defined( 'WPBL_SHIELD_DISABLE' ) && WPBL_SHIELD_DISABLE ) {
			return;
		}
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || PHP_SAPI === 'cli' ) {
			return;
		}
		$s = self::settings();
		if ( 'off' === $s['mode'] ) {
			return;
		}

		try {
			$this->run();
		} catch ( \Throwable $e ) {
			// Fail open – never break the site.
			$this->decision = null;
		}
	}

	private function run() {
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		if ( substr( $script, -11 ) === 'wp-cron.php' ) {
			return;
		}
		if ( isset( $_REQUEST['action'] ) && 'wpbl_beacon' === sanitize_key( wp_unslash( $_REQUEST['action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compares the action name to skip analysis of the plugin's own anonymous beacon.
			return;
		}

		$ip = WPBL_IP::client_ip();

		// The server itself (loopback requests, wp_remote_get to self…).
		if ( in_array( $ip, array( '127.0.0.1', '::1', '0.0.0.0' ), true ) ) {
			return;
		}
		if ( ! empty( $_SERVER['SERVER_ADDR'] ) && WPBL_IP::normalize( sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) ) === $ip ) {
			return;
		}

		// Logged-in users.
		$uid = $this->current_user_id();
		if ( $uid ) {
			if ( user_can( $uid, 'manage_options' ) ) {
				return; // Admins are never logged nor filtered.
			}
			if ( self::settings()['exempt_logged_in'] ) {
				$this->logged_in_exempt = true;
			}
		}
		if ( $this->is_admin_ip( $ip ) ) {
			return;
		}

		$this->ctx = $this->context( $ip, (bool) $uid );

		// Paths the admin chose not to log (own analytics beacons, heartbeats…): filtered, never stored.
		$ign = trim( (string) self::settings()['ignored_paths'] );
		if ( '' !== $ign ) {
			foreach ( preg_split( '/\R/', $ign ) as $p ) {
				$p = trim( $p );
				if ( '' !== $p && 0 === stripos( $this->ctx['path'], $p ) ) {
					$this->no_log = true;
					break;
				}
			}
		}
		$this->load_visitor();
		$this->decide();

		register_shutdown_function( array( $this, 'log' ) );

	}

	private function current_user_id() {
		if ( ! function_exists( 'wp_validate_auth_cookie' ) ) {
			return 0;
		}
		$uid = wp_validate_auth_cookie( '', 'logged_in' );
		return $uid ? (int) $uid : 0;
	}

	public function remember_admin_ip( $login, $user ) {
		if ( 'off' === self::settings()['mode'] || ! self::settings()['auto_allow_admin_ip'] || ! $user || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$ips = get_option( 'wpbl_admin_ips', array() );
		$ips = is_array( $ips ) ? $ips : array();
		$now = time();
		foreach ( $ips as $k => $exp ) {
			if ( $exp < $now ) {
				unset( $ips[ $k ] );
			}
		}
		$ips[ WPBL_IP::client_ip() ] = $now + 30 * DAY_IN_SECONDS;
		if ( count( $ips ) > 50 ) {
			asort( $ips );
			$ips = array_slice( $ips, -50, null, true );
		}
		update_option( 'wpbl_admin_ips', $ips, true );
	}

	private function is_admin_ip( $ip ) {
		if ( 'off' === self::settings()['mode'] || ! self::settings()['auto_allow_admin_ip'] ) {
			return false;
		}
		$ips = get_option( 'wpbl_admin_ips', array() );
		return is_array( $ips ) && isset( $ips[ $ip ] ) && $ips[ $ip ] > time();
	}

	private static function header( $name ) {
		$k = 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) );
		return isset( $_SERVER[ $k ] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ), 0, 1024 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw header is needed for bot detection; it is only stored via $wpdb->prepare() and always escaped on output.
	}

	/**
	 * Build the evaluation context for the current request.
	 */
	public function context( $ip, $logged_in ) {
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw URI is needed to detect attack patterns; stored via $wpdb->prepare() and escaped on output.
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$query = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw query string is needed to detect attack patterns; stored via $wpdb->prepare() and escaped on output.
			 (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$ua    = substr( self::header( 'User-Agent' ), 0, 512 );
		// admin-ajax.php sends its action in the body: keep it with the query so the log and the
		// shop analysis know which AJAX call it was (only the action name, nothing else).
		if ( preg_match( '~/admin-ajax\.php$~i', $path ) && ! preg_match( '~(?:^|&)action=~', $query ) && isset( $_POST['action'] ) && is_string( $_POST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$query = ( '' !== $query ? $query . '&' : '' ) . 'action=' . sanitize_key( wp_unslash( $_POST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		// Comments: keep which post it is for, so shop reviews (products) are told apart from blog comments.
		if ( preg_match( '~/wp-comments-post\.php$~i', $path ) && isset( $_POST['comment_post_ID'] ) && ! preg_match( '~(?:^|&)comment_post_ID=~', $query ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$query = ( '' !== $query ? $query . '&' : '' ) . 'comment_post_ID=' . absint( $_POST['comment_post_ID'] ); // phpcs:ignore WordPress.Security.NonceVerification
		}

		$req = array(
			'ua'              => $ua,
			'method'          => isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ), 0, 10 ) ) : 'GET',
			'path'            => substr( $path ?: '/', 0, 255 ),
			'query'           => substr( $query, 0, 255 ),
			'protocol'        => isset( $_SERVER['SERVER_PROTOCOL'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_PROTOCOL'] ) ) : '',
			'accept'          => self::header( 'Accept' ),
			'accept_language' => self::header( 'Accept-Language' ),
			'accept_encoding' => self::header( 'Accept-Encoding' ),
		);
		$a = WPBL_Bot_Detector::analyze( $req );
		$hp = get_option( 'wpbl_honeypot_slug' );
		if ( $hp && self::settings()['honeypot'] && rtrim( strtolower( $req['path'] ), '/' ) === '/' . $hp ) {
			$a['flags'][] = 'honeypot';
			$a['risk']    = 100;
		}

		return array(
			'ip'              => $ip,
			'user_agent'      => $ua,
			'method'          => $req['method'],
			'path'            => $req['path'],
			'query'           => $req['query'],
			'uri'             => substr( $req['path'] . ( '' !== $req['query'] ? '?' . $req['query'] : '' ), 0, 512 ),
			'referer'         => substr( self::header( 'Referer' ), 0, 255 ),
			'accept_language' => $req['accept_language'],
			'logged_in'       => $logged_in,
			'hour'            => (string) (int) wp_date( 'G' ),
			'is_bot'          => $a['is_bot'],
			'bot_name'        => $a['bot_name'],
			'category'        => $a['category'],
			'browser'         => $a['browser'],
			'os'              => $a['os'],
			'device'          => $a['device'],
			'verify_domains'  => $a['verify'],
			'req_flags'       => $a['flags'],
			'req_risk'        => $a['risk'],
			'flags'           => $a['flags'],
			'risk'            => $a['risk'],
			'country'         => WPBL_Geo::country_from_headers(),
			'asn'             => '',
			'rdns'            => '',
			'datacenter'      => false,
			'js_ok'           => false,
			'hits'            => 0,
			'sessions'        => 0,
			'verified'        => $a['verify'] ? 'pending' : ( in_array( $a['category'], array( 'search', 'ads' ), true ) ? 'unverifiable' : 'na' ),
			'_vstate'         => $a['verify'] ? WPBL_Bot_Detector::V_PENDING : ( in_array( $a['category'], array( 'search', 'ads' ), true ) ? WPBL_Bot_Detector::V_UNVERIFIABLE : WPBL_Bot_Detector::V_NA ),
		);
	}

	public static function vkey( $ip, $ua ) {
		return sha1( $ip . '|' . $ua );
	}

	public static function verified_label( $state ) {
		$map = array(
			WPBL_Bot_Detector::V_NA           => 'na',
			WPBL_Bot_Detector::V_PENDING      => 'pending',
			WPBL_Bot_Detector::V_OK           => 'verified',
			WPBL_Bot_Detector::V_FAKE         => 'fake',
			WPBL_Bot_Detector::V_UNVERIFIABLE => 'unverifiable',
			WPBL_Bot_Detector::V_INCONCLUSIVE => 'inconclusive',
		);
		return isset( $map[ (int) $state ] ) ? $map[ (int) $state ] : 'na';
	}

	private function load_visitor() {
		global $wpdb;
		$t   = WPBL_Bot_DB::t( 'bot_visitors' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, verified, risk, flags, country, asn, rdns, datacenter, js_ok, hits, sessions, last_seen FROM %i WHERE vkey = %s', $t, self::vkey( $this->ctx['ip'], $this->ctx['user_agent'] ) ) );
		$c = &$this->ctx;

		if ( $row ) {
			$this->visitor = $row;
			$state         = (int) $row->verified;
			// The identity may have been re-evaluated (e.g. claimed bot). Keep stored verification.
			if ( $c['verify_domains'] || in_array( $state, array( WPBL_Bot_Detector::V_OK, WPBL_Bot_Detector::V_FAKE ), true ) ) {
				$c['_vstate'] = $state ?: $c['_vstate'];
			}
			$stored_flags = array_filter( explode( ',', (string) $row->flags ) );
			$c['flags']   = array_values( array_unique( array_merge( $stored_flags, $c['req_flags'] ) ) );
			$c['risk']    = max( (int) $row->risk, (int) $c['req_risk'] );
			if ( '' === $c['country'] ) {
				$c['country'] = (string) $row->country;
			}
			$c['asn']        = (string) $row->asn;
			$c['rdns']       = (string) $row->rdns;
			$c['datacenter'] = (bool) $row->datacenter;
			$c['js_ok']      = (bool) $row->js_ok;
			$c['hits']       = (int) $row->hits + 1;
			$c['sessions']   = (int) $row->sessions;
		} else {
			$c['hits']     = 1;
			$c['sessions'] = 1;
			if ( '' === $c['country'] || '' === $c['asn'] ) {
				$g = WPBL_Geo::lookup_local( $c['ip'] );
				if ( '' === $c['country'] ) {
					$c['country'] = $g['country'];
				}
				$c['asn'] = $g['asn'];
			}
		}

		// Instant verification when the DNS result is already cached.
		if ( WPBL_Bot_Detector::V_PENDING === $c['_vstate'] && $c['verify_domains'] ) {
			$cached = get_transient( 'wpbl_fcr_' . md5( $c['ip'] . '|' . implode( ',', $c['verify_domains'] ) ) );
			if ( is_array( $cached ) && isset( $cached[2] ) ) {
				$c['_vstate'] = (int) $cached[0];
				$c['rdns']    = (string) $cached[1];
			}
		}
		if ( WPBL_Bot_Detector::V_FAKE === $c['_vstate'] && ! in_array( 'fake_search', $c['flags'], true ) ) {
			$c['flags'][] = 'fake_search';
			$c['risk']    = max( 95, $c['risk'] );
		}
		$c['verified'] = self::verified_label( $c['_vstate'] );
	}

	/* ------------------------------------------------------------------
	 * Decision
	 * ------------------------------------------------------------------ */

	private function decide() {
		$c = $this->ctx;
		$s = self::settings();

		// Excluded paths (webhooks, integrations): always allowed.
		if ( '' !== trim( $s['excluded_paths'] ) ) {
			foreach ( preg_split( '/\R/', $s['excluded_paths'] ) as $p ) {
				$p = trim( $p );
				if ( '' !== $p && stripos( $c['path'], $p ) === 0 ) {
					$this->decision = array( 'action' => 'allow', 'rule_id' => 0, 'param' => 0, 'name' => 'excluded_path', 'system' => true );
					return;
				}
			}
		}

		$listed = WPBL_Bot_Rules::list_lookup( $c['ip'] );
		if ( $listed && 'allow' === $listed[0] ) {
			$this->decision = array( 'action' => 'allow', 'rule_id' => 0, 'param' => 0, 'name' => 'allowlist', 'list_id' => $listed[1], 'system' => true );
			return;
		}

		if ( $s['seo_safe'] ) {
			$is_search = in_array( $c['category'], array( 'search', 'ads' ), true );
			if ( $is_search && WPBL_Bot_Detector::V_FAKE !== $c['_vstate'] ) {
				$this->decision = array( 'action' => 'allow', 'rule_id' => 0, 'param' => 0, 'name' => 'seo_safe', 'system' => true );
				return;
			}
			if ( preg_match( '~^/(?:robots\.txt|ads\.txt|app-ads\.txt|(?:[a-z0-9_\-]*sitemap[a-z0-9_\-]*\.xml(?:\.gz)?)|\.well-known/security\.txt)$~i', $c['path'] ) && ! $listed ) {
				$this->decision = array( 'action' => 'allow', 'rule_id' => 0, 'param' => 0, 'name' => 'seo_path', 'system' => true );
				return;
			}
		}

		if ( $listed && 'block' === $listed[0] ) {
			$this->decision = array( 'action' => 'block', 'rule_id' => 0, 'param' => 0, 'name' => 'blocklist', 'list_id' => $listed[1], 'system' => true );
			return;
		}

		$res            = WPBL_Bot_Rules::evaluate( $this->ctx, array( $this, 'lazy_field' ) );
		$this->matches  = $res['matches'];
		$this->decision = $res['decision'];

	}

	/**
	 * Expensive fields, computed only if an enabled rule needs them.
	 */
	public function lazy_field( $field ) {
		global $wpdb;
		$t  = WPBL_Bot_DB::t( 'bot_requests' );
		$ip = $this->ctx['ip'];
		switch ( $field ) {
			case 'rate_1m':
				return 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE ip = %s AND ts >= %s', $t, $ip, WPBL_Bot_DB::ago( 60 ) ) );
			case 'rate_10m_404':
				return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE ip = %s AND ts >= %s AND status = 404', $t, $ip, WPBL_Bot_DB::ago( 600 ) ) );
			case 'login_10m':
				$cur = ( 'POST' === $this->ctx['method'] && preg_match( '~(wp-login\.php|xmlrpc\.php)$~', $this->ctx['path'] ) ) ? 1 : 0;
				return $cur + (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(w) FROM %i WHERE ip = %s AND ts >= %s AND method = 'POST' AND (path LIKE %s OR path LIKE %s)", $t, $ip, WPBL_Bot_DB::ago( 600 ), '%wp-login.php', '%xmlrpc.php' ) );
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Enforcement
	 * ------------------------------------------------------------------ */

	public function log() {
		if ( ! $this->ctx || $this->no_log ) {
			return;
		}
		try {
			$this->write_log();
		} catch ( \Throwable $e ) {
			// Never surface errors to visitors.
		}
	}

	private function write_log() {
		global $wpdb;
		$c   = $this->ctx;
		$s   = self::settings();
		$d   = $this->decision;
		$now = WPBL_Bot_DB::now();

		$status = (int) http_response_code();
		if ( ! $status ) {
			$status = 200;
		}
		$rt = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (int) round( ( microtime( true ) - (float) $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000 ) : 0;

		$action    = $d ? $d['action'] : 'allow';
		$simulated = 0;
		if ( $d && in_array( $action, array( 'block', 'ban', 'throttle', 'challenge' ), true )  ) {
			$simulated = 1;
		}
		$enforced_block = false;
		$is_login_post  = 'POST' === $c['method'] && preg_match( '~(wp-login\.php|xmlrpc\.php)$~', $c['path'] );

		// Sampling: weight of this request (1 = stored as is, N = stored once for N, 0 = nothing written).
		$w = $this->sample_weight( $action, $status, (int) $c['risk'], $is_login_post, $enforced_block );
		if ( 0 === $w ) {
			return;
		}

		// --- Visitor upsert ---
		$v      = WPBL_Bot_DB::t( 'bot_visitors' );
		$vkey   = self::vkey( $c['ip'], $c['user_agent'] );
		$flags  = substr( implode( ',', array_unique( $c['flags'] ) ), 0, 255 );
		$risk   = (int) min( 100, $c['risk'] );
		$sess_cut = WPBL_Bot_DB::ago( 30 * MINUTE_IN_SECONDS );

		$wpdb->query( $wpdb->prepare( "INSERT INTO %i
			(vkey, ip, ua, browser, os, device, bot_name, category, is_bot, verified, risk, flags, country, asn, rdns, first_seen, last_seen, session_start, session_hits, rt_total, hits, sessions, pages_404, blocked, login_posts, last_path, last_status, last_action)
			VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%d,%d,%d,%s,%s,%s,%s,%s,%s,%s,1,%d,%d,1,%d,%d,%d,%s,%d,%s)
			ON DUPLICATE KEY UPDATE
				id = LAST_INSERT_ID(id),
				sessions = sessions + IF(last_seen < %s, 1, 0),
				session_hits = IF(last_seen < %s OR session_start IS NULL, VALUES(hits), session_hits + VALUES(hits)),
				session_start = IF(last_seen < %s OR session_start IS NULL, VALUES(last_seen), session_start),
				rt_total = rt_total + VALUES(rt_total),
				last_seen = VALUES(last_seen),
				hits = hits + VALUES(hits),
				pages_404 = pages_404 + VALUES(pages_404),
				blocked = blocked + VALUES(blocked),
				login_posts = login_posts + VALUES(login_posts),
				risk = GREATEST(risk, VALUES(risk)),
				flags = VALUES(flags),
				verified = IF(verified IN (2,3), verified, VALUES(verified)),
				country = IF(country = '', VALUES(country), country),
				rdns = IF(rdns = '', VALUES(rdns), rdns),
				last_path = VALUES(last_path),
				last_status = VALUES(last_status),
				last_action = VALUES(last_action)", $v, $vkey, $c['ip'], $c['user_agent'], $c['browser'], $c['os'], $c['device'], substr( $c['bot_name'], 0, 80 ), $c['category'], $c['is_bot'] ? 1 : 0, (int) $c['_vstate'], $risk, $flags, substr( $c['country'], 0, 2 ), substr( $c['asn'], 0, 160 ), substr( $c['rdns'], 0, 255 ), $now, $now, $now, max( 0, $rt ) * $w, $w, 404 === $status ? $w : 0, $enforced_block ? $w : 0, $is_login_post ? $w : 0, $c['path'], $status, $action, $sess_cut, $sess_cut, $sess_cut ) );
		$visitor_id = (int) $wpdb->insert_id;

		// --- Request row ---
		$log = true;
		if ( 'suspicious' === $s['log_requests'] ) {
			$log = $c['is_bot'] || $risk >= 25 || 'allow' !== $action || $status >= 400 || $is_login_post;
		}
		if ( $log ) {
			$wpdb->insert( WPBL_Bot_DB::t( 'bot_requests' ), array(
				'ts'         => $now,
				'visitor_id' => $visitor_id,
				'ip'         => $c['ip'],
				'is_bot'     => $c['is_bot'] ? 1 : 0,
				'category'   => $c['category'],
				'risk'       => $risk,
				'country'    => substr( $c['country'], 0, 2 ),
				'method'     => $c['method'],
				'path'       => $c['path'],
				'qs'         => $c['query'],
				'status'     => $status,
				'referer'    => $c['referer'],
				'action'     => $action,
				'simulated'  => $simulated,
				'rule_id'    => $d && ! empty( $d['rule_id'] ) ? (int) $d['rule_id'] : 0,
				'rt_ms'      => max( 0, $rt ),
				'mem_kb'     => (int) round( memory_get_peak_usage() / 1024 ),
				'dbq'        => function_exists( 'get_num_queries' ) ? min( 65535, (int) get_num_queries() ) : 0,
				'w'          => $w,
			) );
		}

		// --- Rule counters ---
		if ( $this->matches ) {
			$ids = array_values( array_unique( array_map( 'absint', $this->matches ) ) );
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + %d, last_hit = %s WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", WPBL_Bot_DB::t( 'bot_rules' ), $w, $now, ...$ids ) );
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
		if ( $d && ! empty( $d['list_id'] ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + %d WHERE id = %d', WPBL_Bot_DB::t( 'bot_iplist' ), $w, $d['list_id'] ) );
		}

		// Kick background verification soon for new claimed bots (only if the admin opted in).
		if ( WPBL_Bot_Verifier::auto_enabled() && WPBL_Bot_Detector::V_PENDING === (int) $c['_vstate'] && ! wp_next_scheduled( 'wpbl_bot_verify_soon' ) ) {
			wp_schedule_single_event( time() + 30, 'wpbl_bot_verify_soon' );
		}
	}

	/**
	 * How many real requests this stored row represents.
	 * Threats, rule matches, errors, logins and new visitors are ALWAYS stored (weight 1).
	 * Normal traffic can be sampled. Counters stay unbiased because every stored row carries its weight.
	 */
	private function sample_weight( $action, $status, $risk, $login, $enforced ) {
		$s  = self::settings();
		$legit = 'allow' === $action && ! $this->matches && $risk < 25 && $status < 400 && ! $login && $this->visitor;
		if ( ! $legit ) {
			return 1;
		}
		$pct = max( 1, min( 100, (int) $s['sample_legit'] ) );
		if ( $pct >= 100 ) {
			return 1;
		}
		$n = (int) round( 100 / $pct );
		return 1 === wp_rand( 1, $n ) ? $n : 0;
	}

	/** Emergency mode is part of Bots Lab Pro: in the free version it is always off. */
	public static function emergency_state() {
		return array( 'setting' => 0, 'active' => false, 'until' => 0, 'log' => array() );
	}

	/* ------------------------------------------------------------------
	 * Passive JS beacon (human signal + webdriver detection)
	 * ------------------------------------------------------------------ */

	public static function honeypot_slug() {
		$s = get_option( 'wpbl_honeypot_slug' );
		if ( ! $s ) {
			$s = 'wpbl-' . strtolower( wp_generate_password( 10, false ) );
			update_option( 'wpbl_honeypot_slug', $s, true );
		}
		return $s;
	}

	/**
	 * Invisible trap link. Humans never see it, well-behaved crawlers obey robots.txt,
	 * verified search engines are always allowed anyway. Whoever follows it is a scraper.
	 */
	public function print_honeypot() {
		$s = self::settings();
		if ( 'off' === $s['mode'] || empty( $s['honeypot'] ) || is_user_logged_in() ) {
			return;
		}
		echo '<a href="' . esc_url( home_url( '/' . self::honeypot_slug() . '/' ) ) . '" rel="nofollow noindex" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden">&#8203;</a>' . "\n";
	}

	public function robots_txt( $out, $public ) {
		if ( 'off' !== self::settings()['mode'] && ! empty( self::settings()['honeypot'] ) ) {
			$out .= "\nUser-agent: *\nDisallow: /" . self::honeypot_slug() . "/\n";
		}
		return $out;
	}

	public function print_beacon() {
		$s = self::settings();
		if ( 'off' === $s['mode'] || ! $s['js_beacon'] || is_user_logged_in() ) {
			return;
		}
		$url = esc_url_raw( admin_url( 'admin-ajax.php' ) );
		wp_register_script( 'wpbl-beacon', false, array(), WPBL_FREE_VERSION, true );
		wp_enqueue_script( 'wpbl-beacon' );
		wp_add_inline_script( 'wpbl-beacon', "(function(){try{if(!navigator.sendBeacon||sessionStorage.getItem('wpbl_beacon'))return;sessionStorage.setItem('wpbl_beacon','1');setTimeout(function(){var d=new FormData();d.append('action','wpbl_beacon');d.append('nonce'," . wp_json_encode( wp_create_nonce( 'wpbl_beacon' ) ) . ");d.append('wd',navigator.webdriver?1:0);navigator.sendBeacon(" . wp_json_encode( $url ) . ",d);},1500);}catch(e){}})();" );
	}

	public function ajax_beacon() {
		if ( ! check_ajax_referer( 'wpbl_beacon', 'nonce', false ) || 'off' === self::settings()['mode'] || empty( self::settings()['js_beacon'] ) || is_user_logged_in() ) { wp_send_json_error( null, 403 ); }
		global $wpdb;
		$ip = WPBL_IP::client_ip();
		$ua = substr( self::header( 'User-Agent' ), 0, 512 );
		$wd = ! empty( $_POST['wd'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Anonymous visitor beacon (no session, no state change for the visitor); the value is only read as a boolean.
		$v  = WPBL_Bot_DB::t( 'bot_visitors' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, risk, flags, js_ok FROM %i WHERE vkey = %s', $v, self::vkey( $ip, $ua ) ) );
		if ( $row ) {
			$flags = array_filter( explode( ',', (string) $row->flags ) );
			$risk  = (int) $row->risk;
			if ( $wd ) {
				if ( ! in_array( 'webdriver', $flags, true ) ) {
					$flags[] = 'webdriver';
					$risk   += 40;
				}
			} elseif ( ! $row->js_ok && $risk < 75 ) {
				$flags[] = 'js_ok';
				$risk    = max( 0, $risk - 15 );
			}
			$wpdb->update( $v, array(
				'js_ok' => $wd ? 0 : 1,
				'flags' => substr( implode( ',', array_unique( $flags ) ), 0, 255 ),
				'risk'  => min( 100, $risk ),
			), array( 'id' => $row->id ) );
		}
		status_header( 204 );
		exit;
	}
}
