<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Single AJAX entry point for the admin UI: action=wpbl_api&route=<name>.
 * Every route requires manage_options + a valid nonce.
 */
class WPBL_Api {

	/** @var WPBL_Database */
	private $db;
	/** @var WPBL_Collector */
	private $collector;

	const GOOD = array( 'search', 'ads', 'social', 'monitor', 'feed' );

	public function __construct( WPBL_Database $db, WPBL_Collector $collector ) {
		$this->db        = $db;
		$this->collector = $collector;
		add_action( 'wp_ajax_wpbl_api', array( $this, 'dispatch' ) );
	}

	private function routes() {
		return array(
			// Shield
			'shield_overview'   => 'shield_overview',
			'visitors'          => 'visitors',
			'visitor'           => 'visitor',
			'visitor_verify'    => 'visitor_verify',
			'requests'          => 'requests',
			'rules'             => 'rules',
			'rule_test'         => 'rule_test',
			'purge_data'        => 'purge_data',
			'db_usage'          => 'db_usage',
			'dossier'           => 'dossier',
			'dossier_bot'       => 'dossier_bot',
			'ai'                => 'ai',
			'intel'             => 'intel',
			'woo'               => 'woo',
			'threat_intel'      => 'r_threat_intel',
			'traffic_pulse'     => 'r_traffic_pulse',

			'reports'           => 'r_reports',
			'hub'               => 'r_hub',


			'privacy'           => 'r_privacy',
			'selftest'          => 'r_selftest',
			'simulate'          => 'r_simulate',
			'server_procs'      => 'server_procs',
			'diagnostics'       => 'diagnostics',
			'lists'             => 'lists',
			'set_language'      => 'set_language',
			'analysis_settings' => 'analysis_settings',
			'welcome_dismiss' => 'welcome_dismiss',
			'server_analysis_settings' => 'server_analysis_settings',
			'mmdb_upload' => 'mmdb_upload',
			'mmdb_delete' => 'mmdb_delete',
			'threats'           => 'threats',
			'savings'           => 'savings',
			'insight'           => 'insight',
			'path_list'         => 'path_list',

			// Logs
			'log_start'         => 'log_start',
			'log_chunk'         => 'log_chunk',
			'log_finish'        => 'log_finish',
			'log_path'          => 'log_path',
			'log_process'       => 'log_process',
			'log_jobs'          => 'log_jobs',
			'log_summary'       => 'log_summary',
			'log_results'       => 'log_results',
			'log_delete'        => 'log_delete',
			// Server
			'server_snapshot'   => 'server_snapshot',
			'server_history'    => 'server_history',
			'server_details'    => 'server_details',
			'server_collect'    => 'server_collect',
			'server_alerts'     => 'server_alerts',
		);
	}

	public function dispatch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'bots-lab-pro-bot-traffic-analyzer' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'wpbl_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'La sesión ha caducado. Recarga la página.', 'bots-lab-pro-bot-traffic-analyzer' ), 'code' => 'nonce' ), 403 );
		}
		$route  = isset( $_REQUEST['route'] ) ? sanitize_key( wp_unslash( $_REQUEST['route'] ) ) : '';
		$routes = $this->routes();
		if ( ! isset( $routes[ $route ] ) ) {
			wp_send_json_error( array( 'message' => 'Unknown route' ), 400 );
		}
		try {
			$res = call_user_func( array( $this, $routes[ $route ] ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 500 );
		}
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}
		wp_send_json_success( $res );
	}

	private function p( $key, $default = '' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce and capability are checked in dispatch() before any route runs; every route sanitizes the values it reads.
		if ( ! isset( $_REQUEST[ $key ] ) ) {
			return $default;
		}
		$v = wp_unslash( $_REQUEST[ $key ] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return is_array( $v ) ? map_deep( $v, 'sanitize_text_field' ) : sanitize_text_field( (string) $v );
	}

	private static function range_seconds( $r ) {
		$map = array( '1h' => HOUR_IN_SECONDS, '24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS );
		return isset( $map[ $r ] ) ? $map[ $r ] : DAY_IN_SECONDS;
	}

	private static function tz_offset() {
		return (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
	}


	/* ==================================================================
	 * SHIELD – overview
	 * ================================================================== */

	private function shield_overview() {
		global $wpdb;
		$range = $this->p( 'range', '24h' );
		$range = in_array( $range, array( '1h', '24h', '7d', '30d' ), true ) ? $range : '24h';
		$cache = 'wpbl_ov_' . $range;
		if ( ! $this->p( 'fresh' ) ) {
			$hit = get_transient( $cache );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}

		$secs  = self::range_seconds( $range );
		$from  = WPBL_Bot_DB::ago( $secs );
		$prev  = WPBL_Bot_DB::ago( $secs * 2 );
		$r     = WPBL_Bot_DB::t( 'bot_requests' );
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		$off   = self::tz_offset();

		$k = $wpdb->get_row( $wpdb->prepare( "SELECT
			SUM(w) total,
			COUNT(DISTINCT visitor_id) visitors,
			COUNT(DISTINCT ip) ips,
			SUM(w * (is_bot = 0)) humans,
			SUM(w * (is_bot = 1 AND category IN ('search','ads','social','monitor','feed'))) good_bots,
			SUM(w * (is_bot = 1 AND category NOT IN ('search','ads','social','monitor','feed'))) bad_bots,
			SUM(w * (category = 'ai')) ai,
			SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) blocked,
			SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 1)) simulated,
			SUM(w * (action = 'passed')) passed,
			SUM(w * (status = 404)) s404,
			SUM(w * (status >= 500)) s5xx,
			AVG(rt_ms) avg_rt,
			SUM(rt_ms * w) sum_rt,
			SUM(CASE WHEN is_bot = 1 THEN rt_ms * w ELSE 0 END) bot_rt,
			COUNT(DISTINCT country) countries
			FROM %i WHERE ts >= %s", $r, $from ), ARRAY_A );

		$kp = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(w) total, SUM(w * (is_bot = 1)) bots, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) blocked, COUNT(DISTINCT visitor_id) visitors
			FROM %i WHERE ts >= %s AND ts < %s", $r, $prev, $from ), ARRAY_A );

		$dangerous = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen >= %s AND risk >= 75', $v, $from ) );
		$fake      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen >= %s AND verified = 3', $v, $from ) );
		$verified  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen >= %s AND verified = 2', $v, $from ) );
		$pending   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE verified = 1', $v ) );

		// Timeline buckets.
		$bucket = $secs <= DAY_IN_SECONDS ? ( $secs <= HOUR_IN_SECONDS ? 120 : HOUR_IN_SECONDS ) : ( $secs <= 7 * DAY_IN_SECONDS ? 3 * HOUR_IN_SECONDS : DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT
			FLOOR((TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', ts) + %d) / %d) b,
			SUM(w * (is_bot = 0)) humans,
			SUM(w * (is_bot = 1 AND category IN ('search','ads','social','monitor','feed'))) good,
			SUM(w * (is_bot = 1 AND category NOT IN ('search','ads','social','monitor','feed'))) bad,
			SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) blocked,
			SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 1)) simulated
			FROM %i WHERE ts >= %s GROUP BY b ORDER BY b", $off, $bucket, $r, $from ), ARRAY_A );
		$timeline = $this->fill_buckets( $rows, $secs, $bucket, $off, array( 'humans', 'good', 'bad', 'blocked', 'simulated' ) );

		$cats = $wpdb->get_results( $wpdb->prepare( 'SELECT category, SUM(w) hits, COUNT(DISTINCT visitor_id) visitors FROM %i WHERE ts >= %s GROUP BY category ORDER BY hits DESC', $r, $from ), ARRAY_A );

		$countries = $wpdb->get_results( $wpdb->prepare( "SELECT country, SUM(w) hits, SUM(w * (is_bot = 1)) bots, SUM(w * (is_bot = 0)) humans, COUNT(DISTINCT visitor_id) visitors, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) blocked
			FROM %i WHERE ts >= %s GROUP BY country ORDER BY hits DESC LIMIT 14", $r, $from ), ARRAY_A );

		$heat = $wpdb->get_results( $wpdb->prepare( 'SELECT
			(DAYOFWEEK(DATE_ADD(ts, INTERVAL %d SECOND)) + 5) %% 7 d,
			HOUR(DATE_ADD(ts, INTERVAL %d SECOND)) h,
			SUM(w * (is_bot = 1)) bots, SUM(w * (is_bot = 0)) humans
			FROM %i WHERE ts >= %s GROUP BY d, h', $off, $off, $r, WPBL_Bot_DB::ago( max( $secs, 7 * DAY_IN_SECONDS ) ) ), ARRAY_A );

		$bots = $wpdb->get_results( $wpdb->prepare( "SELECT v.bot_name name, v.category, SUM(r.w) hits, COUNT(DISTINCT r.visitor_id) visitors, COUNT(DISTINCT r.ip) ips,
			MAX(v.verified) verified, MAX(r.ts) last, SUM(r.w * (r.action IN ('block','ban','throttle','challenge') AND r.simulated = 0)) blocked, AVG(r.rt_ms) rt
			FROM %i r JOIN %i v ON v.id = r.visitor_id
			WHERE r.ts >= %s AND r.is_bot = 1 GROUP BY v.bot_name, v.category ORDER BY hits DESC LIMIT 15", $r, $v, $from ), ARRAY_A );

		$threats = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, bot_name, category, browser, os, risk, flags, country, hits, blocked, last_seen, verified, last_action
			FROM %i WHERE last_seen >= %s AND risk >= 50 ORDER BY risk DESC, hits DESC LIMIT 10', $v, $from ), ARRAY_A );

		$paths = $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(w) hits, SUM(w * (is_bot = 1)) bots, SUM(w * (status = 404)) s404 FROM %i WHERE ts >= %s GROUP BY path ORDER BY hits DESC LIMIT 12', $r, $from ), ARRAY_A );

		$rules = $wpdb->get_results( $wpdb->prepare( 'SELECT r.rule_id id, ru.name, ru.action, SUM(r.w) hits, SUM(r.simulated * r.w) simulated
			FROM %i r JOIN %i ru ON ru.id = r.rule_id WHERE r.ts >= %s AND r.rule_id > 0 GROUP BY r.rule_id ORDER BY hits DESC LIMIT 8', $r, WPBL_Bot_DB::t( 'bot_rules' ), $from ), ARRAY_A );

		$status = $wpdb->get_results( $wpdb->prepare( 'SELECT FLOOR(status / 100) s, SUM(w * (is_bot = 1)) bots, SUM(w * (is_bot = 0)) humans FROM %i WHERE ts >= %s GROUP BY s', $r, $from ), ARRAY_A );

		$browsers = $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING_INDEX(browser, ' ', 1) name, COUNT(*) visitors FROM %i WHERE last_seen >= %s AND is_bot = 0 AND browser <> '' GROUP BY name ORDER BY visitors DESC LIMIT 6", $v, $from ), ARRAY_A );
		$os       = $wpdb->get_results( $wpdb->prepare( "SELECT os name, COUNT(*) visitors FROM %i WHERE last_seen >= %s AND is_bot = 0 AND os <> '' GROUP BY os ORDER BY visitors DESC LIMIT 6", $v, $from ), ARRAY_A );
		$devices  = $wpdb->get_results( $wpdb->prepare( "SELECT device name, COUNT(*) visitors FROM %i WHERE last_seen >= %s AND is_bot = 0 AND device <> '' GROUP BY device ORDER BY visitors DESC", $v, $from ), ARRAY_A );

		$recent = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.ts, r.ip, r.country, r.category, r.method, r.path, r.status, r.action, r.simulated, v.bot_name, v.browser, v.id vid
			FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.action <> 'allow' ORDER BY r.id DESC LIMIT 8", $r, $v ), ARRAY_A );

		$out = array(
			'range'     => $range,
			'bucket'    => $bucket,
			'tz_offset' => $off,
			'kpi'       => $k,
			'prev'      => $kp,
			'dangerous' => $dangerous,
			'fake'      => $fake,
			'verified'  => $verified,
			'pending'   => $pending,
			'timeline'  => $timeline,
			'categories'=> $cats,
			'countries' => $countries,
			'heat'      => $heat,
			'bots'      => $bots,
			'threats'   => $threats,
			'paths'     => $paths,
			'rules'     => $rules,
			'status'    => $status,
			'browsers'  => $browsers,
			'os'        => $os,
			'devices'   => $devices,
			'recent'    => $recent,
			'system'    => $this->shield_system(),
			'generated' => time(),
		);
		set_transient( $cache, $out, 45 );
		return $out;
	}

	private function fill_buckets( array $rows, $secs, $bucket, $off, array $keys ) {
		$now   = time() + $off;
		$end   = (int) floor( $now / $bucket );
		$start = (int) floor( ( $now - $secs ) / $bucket ) + 1;
		$map   = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row['b'] ] = $row;
		}
		$out = array( 't' => array() );
		foreach ( $keys as $k ) {
			$out[ $k ] = array();
		}
		for ( $b = $start; $b <= $end; $b++ ) {
			$out['t'][] = ( $b * $bucket ) - $off; // UTC epoch of bucket start.
			foreach ( $keys as $k ) {
				$out[ $k ][] = isset( $map[ $b ] ) ? (int) $map[ $b ][ $k ] : 0;
			}
		}
		return $out;
	}

	private function shield_system() {
		global $wpdb;
		$s     = WPBL_Firewall::settings();
		$lists = get_option( WPBL_Bot_Rules::OPT_LISTS, array() );
		$comp  = WPBL_Bot_Rules::compiled();
		$mmdb  = get_option( 'wpbl_shield_mmdb', array() );
		$cf    = ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || ! empty( $_SERVER['HTTP_CF_RAY'] );
		return array(
			'mode'         => $s['mode'],
			'seo_safe'     => (int) $s['seo_safe'],
			'rules_active' => count( $comp['rules'] ),
			'blocked_ips'  => ( isset( $lists['block_ip'] ) ? count( $lists['block_ip'] ) : 0 ) + ( isset( $lists['block_cidr'] ) ? count( $lists['block_cidr'] ) : 0 ),
			'allowed_ips'  => ( isset( $lists['allow_ip'] ) ? count( $lists['allow_ip'] ) : 0 ) + ( isset( $lists['allow_cidr'] ) ? count( $lists['allow_cidr'] ) : 0 ),
			'geo'          => array(
				'headers' => '' !== WPBL_Geo::country_from_headers(),
				'country' => ! empty( $mmdb['country'] ) ? $mmdb['country'] : null,
				'asn'     => ! empty( $mmdb['asn'] ) ? $mmdb['asn'] : null,
				'api'     => 'api' === $s['geo_provider'],
			),
			'cloudflare'   => $cf,
			'your_ip'      => WPBL_IP::client_ip(),
			'next_maint'   => wp_next_scheduled( 'wpbl_bot_maintenance' ),
			'disabled_const' => defined( 'WPBL_SHIELD_DISABLE' ) && WPBL_SHIELD_DISABLE,
			'page_cache'   => defined( 'WP_CACHE' ) && WP_CACHE,
			'db_rows'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', WPBL_Bot_DB::t( 'bot_requests' ) ) ),
			'visitors'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', WPBL_Bot_DB::t( 'bot_visitors' ) ) ),
		);
	}

	/* ==================================================================
	 * SHIELD – visitors
	 * ================================================================== */

	private function visitors() {
		global $wpdb;
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		// $where only ever receives fixed SQL fragments with placeholders; every value goes into $args and through prepare().
		$where = array( '1=1' );
		$args  = array();

		$since = $this->p( 'since', '7d' );
		if ( 'all' !== $since ) {
			$where[] = 'last_seen >= %s';
			$args[]  = WPBL_Bot_DB::ago( self::range_seconds( $since ) );
		}
		switch ( $this->p( 'type' ) ) {
			case 'human':
				$where[] = 'is_bot = 0';
				break;
			case 'bot':
				$where[] = 'is_bot = 1';
				break;
			case 'good':
				$where[] = "is_bot = 1 AND category IN ('search','ads','social','monitor','feed')";
				break;
			case 'bad':
				$where[] = "is_bot = 1 AND category NOT IN ('search','ads','social','monitor','feed')";
				break;
			case 'dangerous':
				$where[] = 'risk >= 75';
				break;
			case 'suspicious':
				$where[] = 'risk >= 50 AND risk < 75';
				break;
			case 'blocked':
				$where[] = 'blocked > 0';
				break;
			case 'verified':
				$where[] = 'verified = 2';
				break;
			case 'fake':
				$where[] = 'verified = 3';
				break;
			case 'datacenter':
				$where[] = 'datacenter = 1';
				break;
			case 'js':
				$where[] = 'js_ok = 1';
				break;
			case 'online':
				$where[] = 'last_seen >= %s';
				$args[]  = WPBL_Bot_DB::ago( 5 * MINUTE_IN_SECONDS );
				break;
			case 'ai':
				$where[] = "category = 'ai'";
				break;
			case 'watched':
				$wl = array_map( 'strval', array_keys( WPBL_Threats::watchlist() ) );
				if ( $wl ) {
					$where[] = 'ip IN (' . implode( ',', array_fill( 0, count( $wl ), '%s' ) ) . ')';
					$args    = array_merge( $args, $wl );
				} else {
					$where[] = '1=0';
				}
				break;
		}
		$cat = sanitize_key( $this->p( 'category' ) );
		if ( $cat ) {
			$where[] = 'category = %s';
			$args[]  = $cat;
		}
		$country = strtoupper( substr( preg_replace( '/[^A-Za-z0-9]/', '', $this->p( 'country' ) ), 0, 2 ) );
		if ( $country ) {
			$where[] = 'country = %s';
			$args[]  = $country;
		}
		$risk = (int) $this->p( 'risk_min', 0 );
		if ( $risk > 0 ) {
			$where[] = 'risk >= %d';
			$args[]  = $risk;
		}
		$q = trim( sanitize_text_field( $this->p( 'q' ) ) );
		if ( '' !== $q ) {
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = '(ip LIKE %s OR ua LIKE %s OR bot_name LIKE %s OR rdns LIKE %s OR asn LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like ) );
		}

		$sorts = array( 'last_seen', 'first_seen', 'hits', 'risk', 'sessions', 'blocked', 'pages_404' );
		$sort  = in_array( $this->p( 'sort' ), $sorts, true ) ? $this->p( 'sort' ) : 'last_seen';
		$asc   = 'asc' === $this->p( 'dir' );
		$per   = min( 100, max( 10, (int) $this->p( 'per', 25 ) ) );
		$page  = max( 1, (int) $this->p( 'page', 1 ) );
		$w     = implode( ' AND ', $where );
		$order = $asc ? ' ORDER BY %i ASC, id DESC LIMIT %d, %d' : ' ORDER BY %i DESC, id DESC LIMIT %d, %d';

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $w and $order are built only from fixed fragments with placeholders; all values are passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $w, $v, ...$args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, ua, browser, os, device, bot_name, category, is_bot, verified, risk, flags, country, asn, rdns, datacenter, js_ok, first_seen, last_seen, session_start, session_hits, rt_total, hits, sessions, pages_404, blocked, last_path, last_status, last_action FROM %i WHERE ' . $w . $order, $v, ...array_merge( $args, array( $sort, ( $page - 1 ) * $per, $per ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		foreach ( $rows as &$row ) {
			$l             = WPBL_Bot_Rules::list_lookup( $row['ip'] );
			$row['listed'] = $l ? $l[0] : '';
			$row['flags']  = array_values( array_filter( explode( ',', $row['flags'] ) ) );
			$row['t_first'] = strtotime( $row['first_seen'] . ' UTC' );
			$row['t_last']  = strtotime( $row['last_seen'] . ' UTC' );
		}
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$facets = $wpdb->get_results( $wpdb->prepare( 'SELECT category, COUNT(*) n FROM %i WHERE ' . $w . ' GROUP BY category', $v, ...$args ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		return array( 'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'facets' => $facets );
	}

	private function visitor() {
		global $wpdb;
		$id  = absint( $this->p( 'id' ) );
		$v   = WPBL_Bot_DB::t( 'bot_visitors' );
		$r   = WPBL_Bot_DB::t( 'bot_requests' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $v, $id ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'nf', __( 'Visitante no encontrado.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$off = self::tz_offset();

		$reqs = $wpdb->get_results( $wpdb->prepare( 'SELECT r.id, r.ts, r.method, r.path, r.qs, r.status, r.referer, r.action, r.simulated, r.rule_id, r.rt_ms, ru.name rule
			FROM %i r LEFT JOIN %i ru ON ru.id = r.rule_id WHERE r.visitor_id = %d ORDER BY r.id DESC LIMIT 300', $r, WPBL_Bot_DB::t( 'bot_rules' ), $id ), ARRAY_A );

		$hours = array_fill( 0, 24, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT HOUR(DATE_ADD(ts, INTERVAL %d SECOND)) h, SUM(w) n FROM %i WHERE visitor_id = %d GROUP BY h', $off, $r, $id ), ARRAY_A ) as $h ) {
			$hours[ (int) $h['h'] ] = (int) $h['n'];
		}
		$days = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(DATE_ADD(ts, INTERVAL %d SECOND)) d, SUM(w) n, SUM(w * (status = 404)) s404 FROM %i WHERE visitor_id = %d AND ts >= %s GROUP BY d ORDER BY d', $off, $r, $id, WPBL_Bot_DB::ago( 30 * DAY_IN_SECONDS ) ), ARRAY_A );
		$statuses = $wpdb->get_results( $wpdb->prepare( 'SELECT status, SUM(w) n FROM %i WHERE visitor_id = %d GROUP BY status ORDER BY n DESC LIMIT 10', $r, $id ), ARRAY_A );
		$paths    = $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(w) n, MAX(ts) last FROM %i WHERE visitor_id = %d GROUP BY path ORDER BY n DESC LIMIT 15', $r, $id ), ARRAY_A );
		$methods  = $wpdb->get_results( $wpdb->prepare( 'SELECT method, SUM(w) n FROM %i WHERE visitor_id = %d GROUP BY method', $r, $id ), ARRAY_A );

		// Sessions from all retained requests (30-minute gap).
		$times    = $wpdb->get_results( $wpdb->prepare( 'SELECT ts, path FROM %i WHERE visitor_id = %d ORDER BY ts DESC, id DESC', $r, $id ), ARRAY_A );
		$times    = array_reverse( (array) $times );
		$sessions = array();
		$cur      = null;
		foreach ( $times as $t ) {
			$ts = strtotime( $t['ts'] . ' UTC' );
			if ( ! $cur || $ts - $cur['end'] > 1800 ) {
				if ( $cur ) {
					$sessions[] = $cur;
				}
				$cur = array( 'start' => $ts, 'end' => $ts, 'hits' => 0, 'entry' => $t['path'], 'exit' => $t['path'] );
			}
			$cur['end']  = $ts;
			$cur['exit'] = $t['path'];
			$cur['hits']++;
		}
		if ( $cur ) {
			$sessions[] = $cur;
		}
		$sessions = array_reverse( $sessions );

		$siblings = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ua, bot_name, browser, category, hits, risk, last_seen FROM %i WHERE ip = %s AND id <> %d ORDER BY last_seen DESC, id DESC', $v, $row['ip'], $id ), ARRAY_A );
		$net      = WPBL_IP::network_of( $row['ip'] );
		$net_cnt  = 0;
		if ( ! WPBL_IP::is_v6( $row['ip'] ) ) {
			$prefix  = implode( '.', array_slice( explode( '.', $row['ip'] ), 0, 3 ) ) . '.';
			$net_cnt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT ip) FROM %i WHERE ip LIKE %s', $v, $wpdb->esc_like( $prefix ) . '%' ) );
		}

		$cons = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(w) n, SUM(rt_ms * w) rt, AVG(rt_ms) avg_rt, MAX(rt_ms) max_rt, SUM(w * (status >= 400)) errors, MIN(ts) first_logged FROM %i WHERE visitor_id = %d', $r, $id ), ARRAY_A );
		$site_rt = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(rt_ms * w) FROM %i WHERE ts >= %s', $r, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ) );
		$my_rt   = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(rt_ms * w) FROM %i WHERE visitor_id = %d AND ts >= %s', $r, $id, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ) );
		$my_24   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE visitor_id = %d AND ts >= %s', $r, $id, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ) );
		$site_24 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE ts >= %s', $r, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ) );
		$sess_from = ! empty( $row['session_start'] ) ? $row['session_start'] : $row['last_seen'];
		$current   = $wpdb->get_results( $wpdb->prepare( 'SELECT ts, method, path, qs, status, action, simulated, rt_ms FROM %i WHERE visitor_id = %d AND ts >= %s ORDER BY id ASC LIMIT 500', $r, $id, $sess_from ), ARRAY_A );
		foreach ( $current as &$c ) {
			$c['t'] = strtotime( $c['ts'] . ' UTC' );
		}
		unset( $c );
		$consumption = array(
			'requests'   => (int) $cons['n'],
			'rt_total'   => (int) $cons['rt'],
			'rt_avg'     => (int) round( (float) $cons['avg_rt'] ),
			'rt_max'     => (int) $cons['max_rt'],
			'errors'     => (int) $cons['errors'],
			'share_rt'   => $site_rt > 0 ? round( $my_rt / $site_rt * 100, 2 ) : 0,
			'share_req'  => $site_24 > 0 ? round( $my_24 / $site_24 * 100, 2 ) : 0,
			'req_24h'    => $my_24,
			'rt_24h'     => (int) $my_rt,
		);
		$times_epoch = array(
			'first'   => strtotime( $row['first_seen'] . ' UTC' ),
			'last'    => strtotime( $row['last_seen'] . ' UTC' ),
			'session' => ! empty( $row['session_start'] ) ? strtotime( $row['session_start'] . ' UTC' ) : strtotime( $row['last_seen'] . ' UTC' ),
			'now'     => time(),
		);
		$watch = WPBL_Threats::watchlist();

		$flags_all = WPBL_Bot_Detector::flags();
		$flags     = array();
		foreach ( array_filter( explode( ',', (string) $row['flags'] ) ) as $f ) {
			$flags[] = array( 'code' => $f, 'label' => isset( $flags_all[ $f ] ) ? $flags_all[ $f ][1] : $f, 'weight' => isset( $flags_all[ $f ] ) ? $flags_all[ $f ][0] : 0 );
		}
		$l = WPBL_Bot_Rules::list_lookup( $row['ip'] );

		return array(
			'visitor'  => $row,
			'flags'    => $flags,
			'level'    => WPBL_Bot_Detector::level( $row['risk'] ),
			'listed'   => $l ? $l[0] : '',
			'requests' => $reqs,
			'hours'    => $hours,
			'days'     => $days,
			'statuses' => $statuses,
			'paths'    => $paths,
			'methods'  => $methods,
			'sessions' => $sessions,
			'siblings' => $siblings,
			'network'  => array( 'cidr' => $net, 'ips' => $net_cnt ),
			'tz_offset'=> $off,
			'consumption' => $consumption,
			'current'  => $current,
			'times'    => $times_epoch,
			'watch'    => isset( $watch[ $row['ip'] ] ) ? $watch[ $row['ip'] ] : null,
		);
	}

	/**
	 * Add / remove a path to the "excluded" (never filtered) or "ignored" (not logged) lists.
	 */
	private function path_list() {
		if ( 'ignored' !== $this->p( 'list' ) ) { return new WP_Error( 'list', 'Only analysis exclusions are supported.' ); }
		$list = 'ignored_paths';
		$path = trim( sanitize_text_field( $this->p( 'path' ) ) );
		if ( '' === $path || '/' !== $path[0] || '/' === $path ) {
			return new WP_Error( 'path', __( 'Ruta no válida.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$s     = WPBL_Firewall::settings();
		$items = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $s[ $list ] ) ) ) );
		if ( $this->p( 'remove' ) ) {
			$items = array_values( array_diff( $items, array( $path ) ) );
		} elseif ( ! in_array( $path, $items, true ) ) {
			$items[] = $path;
		}
		$s[ $list ] = implode( "\n", $items );
		update_option( 'wpbl_shield_settings', $s, true );
		WPBL_Firewall::flush_settings();
		$this->flush_overview_cache();
		return array( 'list' => $list, 'items' => $items, 'settings' => WPBL_Firewall::settings() );
	}

	/**
	 * Everything about one URL, country, visitor type or bot, so the admin can act on it.
	 */
	private function insight() {
		global $wpdb;
		$type  = sanitize_key( $this->p( 'type' ) );
		$value = trim( (string) $this->p( 'value' ) );
		$match = 'prefix' === $this->p( 'match' ) ? 'prefix' : 'exact';
		$range = $this->p( 'range', '7d' );
		$secs  = self::range_seconds( $range );
		$from  = WPBL_Bot_DB::ago( $secs );
		$r     = WPBL_Bot_DB::t( 'bot_requests' );
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		$off   = self::tz_offset();

		// $wc is always one of the fixed fragments below; its value goes through prepare() as $wv.
		switch ( $type ) {
			case 'path':
				$value = substr( $value, 0, 255 );
				$wc    = 'prefix' === $match ? 'r.path LIKE %s' : 'r.path = %s';
				$wv    = 'prefix' === $match ? $wpdb->esc_like( $value ) . '%' : $value;
				break;
			case 'country':
				$value = strtoupper( substr( preg_replace( '/[^A-Za-z0-9]/', '', $value ), 0, 2 ) );
				$wc    = 'r.country = %s';
				$wv    = $value;
				break;
			case 'category':
				$value = sanitize_key( $value );
				$wc    = 'r.category = %s';
				$wv    = $value;
				break;
			case 'bot':
				$value = substr( sanitize_text_field( $value ), 0, 80 );
				$wc    = 'v.bot_name = %s';
				$wv    = $value;
				break;
			default:
				return new WP_Error( 'type', __( 'Tipo no válido', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$jargs = array( $r, $v, $from, $wv );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $wc is always one of the fixed fragments above (one %s placeholder); all values are passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$k = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(r.w) total, SUM(r.w * (r.is_bot = 1)) bots, SUM(r.w * (r.is_bot = 0)) humans, COUNT(DISTINCT r.ip) ips, COUNT(DISTINCT r.visitor_id) visitors,
			SUM(r.w * (r.action IN ('block','ban','throttle','challenge') AND r.simulated = 0)) blocked, SUM(r.w * (r.action IN ('block','ban','throttle','challenge') AND r.simulated = 1)) simulated,
			SUM(r.rt_ms * r.w) rt, AVG(r.rt_ms) avg_rt, AVG(NULLIF(r.mem_kb, 0)) mem, SUM(r.dbq * r.w) q, SUM(r.w * (r.status = 404)) s404, SUM(r.w * (r.status >= 500)) s5xx,
			SUM(r.w * (v.verified = 2)) verified, MIN(r.ts) first, MAX(r.ts) last FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND " . $wc, ...$jargs ), ARRAY_A );
		$all = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE ts >= %s', $r, $from ) );
		$all_rt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(rt_ms * w) FROM %i WHERE ts >= %s', $r, $from ) );

		$cats   = $wpdb->get_results( $wpdb->prepare( 'SELECT r.category, SUM(r.w) n, COUNT(DISTINCT r.ip) ips FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND ' . $wc . ' GROUP BY r.category ORDER BY n DESC', ...$jargs ), ARRAY_A );
		$bots   = $wpdb->get_results( $wpdb->prepare( 'SELECT v.bot_name name, MAX(r.category) category, MAX(v.verified) verified, SUM(r.w) n, COUNT(DISTINCT r.ip) ips, SUM(r.rt_ms * r.w) rt FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND ' . $wc . " AND v.bot_name <> '' GROUP BY v.bot_name ORDER BY n DESC LIMIT 12", ...$jargs ), ARRAY_A );
		$top    = $wpdb->get_results( $wpdb->prepare( "SELECT r.visitor_id id, v.ip, v.bot_name, v.browser, v.os, v.category, v.verified, v.risk, v.country, v.is_bot, SUM(r.w) n, MAX(r.ts) last, SUM(r.rt_ms * r.w) rt, SUM(r.w * (r.action IN ('block','ban','throttle','challenge') AND r.simulated = 0)) blocked FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND " . $wc . ' GROUP BY r.visitor_id ORDER BY n DESC LIMIT 15', ...$jargs ), ARRAY_A );
		$status = $wpdb->get_results( $wpdb->prepare( 'SELECT r.status, SUM(r.w) n FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND ' . $wc . ' GROUP BY r.status ORDER BY n DESC LIMIT 8', ...$jargs ), ARRAY_A );
		$paths  = $wpdb->get_results( $wpdb->prepare( 'SELECT r.path, SUM(r.w) n FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND ' . $wc . ' GROUP BY r.path ORDER BY n DESC LIMIT 10', ...$jargs ), ARRAY_A );
		$hours  = array_fill( 0, 24, 0 );
		$hb     = array_fill( 0, 24, 0 );
		$hrows  = $wpdb->get_results( $wpdb->prepare( 'SELECT HOUR(DATE_ADD(r.ts, INTERVAL %d SECOND)) h, SUM(r.w) n, SUM(r.w * (r.is_bot = 1)) b FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND ' . $wc . ' GROUP BY h', $off, ...$jargs ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $hrows as $h ) {
			$hours[ (int) $h['h'] ] = (int) $h['n'] - (int) $h['b'];
			$hb[ (int) $h['h'] ]    = (int) $h['b'];
		}
		foreach ( $top as &$t ) {
			$l          = WPBL_Bot_Rules::list_lookup( $t['ip'] );
			$t['listed'] = $l ? $l[0] : '';
			$t['t_last'] = strtotime( $t['last'] . ' UTC' );
		}
		unset( $t );

		// Rules that already mention this value.
		$rules = array();
		foreach ( WPBL_Bot_Rules::get_all() as $ru ) {
			if ( false !== stripos( wp_json_encode( $ru['conditions'] ), '' === $value ? '~~' : wp_json_encode( $value ) ) || false !== stripos( wp_json_encode( $ru['conditions'] ), '"' . $value . '"' ) ) {
				$rules[] = array( 'id' => $ru['id'], 'name' => $ru['name'], 'action' => $ru['action'], 'enabled' => $ru['enabled'], 'hits' => $ru['hits'] );
			}
		}

		$extra = array();
		if ( 'path' === $type ) {
			$s                  = WPBL_Firewall::settings();
			$in_list            = function ( $list ) use ( $value ) {
				foreach ( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $list ) ) ) as $p ) {
					if ( 0 === stripos( $value, $p ) ) {
						return $p;
					}
				}
				return '';
			};
			$extra['excluded']  = $in_list( $s['excluded_paths'] );
			$extra['ignored']   = $in_list( $s['ignored_paths'] );
			$extra['namespace'] = '';
			$extra['owner']     = '';
			if ( preg_match( '#^/wp-json/([^/]+/[^/]+)#', $value, $m ) || preg_match( '#^/wp-json/([^/]+)#', $value, $m ) ) {
				$extra['namespace'] = $m[1];
				$ns                 = explode( '/', $m[1] )[0];
				$core               = array( 'wp', 'oembed', 'wp-site-health', 'wp-block-editor' );
				$extra['owner']     = in_array( $ns, $core, true ) ? 'core' : 'plugin';
			} elseif ( false !== strpos( $value, 'admin-ajax.php' ) ) {
				$extra['owner'] = 'ajax';
			}
		}

		return array(
			'type'     => $type,
			'value'    => $value,
			'match'    => $match,
			'range'    => $range,
			'kpi'      => $k,
			'share'    => $all ? round( (int) $k['total'] / $all * 100, 2 ) : 0,
			'share_rt' => $all_rt ? round( (int) $k['rt'] / $all_rt * 100, 2 ) : 0,
			'days'     => max( 1, $secs / DAY_IN_SECONDS ),
			'cats'     => $cats,
			'bots'     => $bots,
			'top'      => $top,
			'status'   => $status,
			'paths'    => $paths,
			'hours'    => $hours,
			'hours_b'  => $hb,
			'rules'    => $rules,
			'extra'    => $extra,
			'mode'     => WPBL_Firewall::settings()['mode'],
		);
	}


	private function threats() {
		return WPBL_Threats::overview();
	}

	/**
	 * Resources saved by blocking: blocked requests × the real average cost of an allowed request
	 * (PHP time, peak memory, MySQL queries), minus what the blocked requests themselves cost.
	 */
	private function savings() {
		global $wpdb;
		$range = $this->p( 'range', '7d' );
		$secs  = self::range_seconds( $range );
		$from  = WPBL_Bot_DB::ago( $secs );
		$r     = WPBL_Bot_DB::t( 'bot_requests' );
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		$off   = self::tz_offset();

		// Baseline cost of a request that WordPress fully serves (only rows with measurements).
		$base_all = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(w) n, AVG(rt_ms) rt, AVG(NULLIF(mem_kb,0)) mem, AVG(NULLIF(dbq,0)) q FROM %i WHERE ts >= %s AND (action NOT IN ('block','ban','throttle','challenge') OR simulated = 1) AND mem_kb > 0", $r, WPBL_Bot_DB::ago( max( $secs, 7 * DAY_IN_SECONDS ) ) ), ARRAY_A );
		$base_bot = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(w) n, AVG(rt_ms) rt, AVG(NULLIF(mem_kb,0)) mem, AVG(NULLIF(dbq,0)) q FROM %i WHERE ts >= %s AND (action NOT IN ('block','ban','throttle','challenge') OR simulated = 1) AND mem_kb > 0 AND is_bot = 1", $r, WPBL_Bot_DB::ago( max( $secs, 7 * DAY_IN_SECONDS ) ) ), ARRAY_A );
		$base = ( (int) $base_bot['n'] >= 50 ) ? $base_bot : $base_all;
		$b_rt  = (float) $base['rt'] ?: 0;
		$b_mem = (float) $base['mem'] ?: 0;
		$b_q   = (float) $base['q'] ?: 0;
		if ( ! $b_rt ) { // No measurements yet: fall back to all-time average.
			$b_rt = (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(rt_ms) FROM %i WHERE action = 'allow'", $r ) );
		}

		$agg = function ( $sim ) use ( $wpdb, $r, $from ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT SUM(w) n, COUNT(DISTINCT ip) ips, SUM(rt_ms * w) rt, SUM(mem_kb * w) mem, SUM(dbq * w) q, AVG(NULLIF(mem_kb,0)) avg_mem FROM %i WHERE ts >= %s AND action IN ('block','ban','throttle','challenge') AND simulated = %d", $r, $from, $sim ), ARRAY_A );
		};
		$real = $agg( 0 );
		$sim  = $agg( 1 );
		$tot  = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(w) n, SUM(rt_ms * w) rt, SUM(dbq * w) q, SUM(mem_kb * w) mem FROM %i WHERE ts >= %s', $r, $from ), ARRAY_A );

		$calc = function ( $x ) use ( $b_rt, $b_mem, $b_q ) {
			$n = (int) $x['n'];
			return array(
				'requests'  => $n,
				'ips'       => (int) $x['ips'],
				'cpu_ms'    => max( 0, (int) round( $n * $b_rt - (float) $x['rt'] ) ),
				'queries'   => max( 0, (int) round( $n * $b_q - (float) $x['q'] ) ),
				'mem_kb'    => max( 0, (int) round( $n * $b_mem - (float) $x['mem'] ) ),
				'mem_per_req_kb' => max( 0, (int) round( $b_mem - (float) $x['avg_mem'] ) ),
				'spent_ms'  => (int) $x['rt'],
			);
		};
		$saved     = $calc( $real );
		$potential = $calc( $sim );

		// Timeline.
		$bucket = $secs <= DAY_IN_SECONDS ? HOUR_IN_SECONDS : ( $secs <= 7 * DAY_IN_SECONDS ? 6 * HOUR_IN_SECONDS : DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', ts) + %d) / %d) b,
			SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) blocked, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 1)) simulated, SUM(w) total
			FROM %i WHERE ts >= %s GROUP BY b", $off, $bucket, $r, $from ), ARRAY_A );
		$tl = $this->fill_buckets( $rows, $secs, $bucket, $off, array( 'blocked', 'simulated', 'total' ) );
		$tl['cpu'] = array_map( function ( $n ) use ( $b_rt ) {
			return round( $n * $b_rt / 1000, 2 );
		}, array_map( function ( $a, $b ) {
			return $a + $b;
		}, $tl['blocked'], $tl['simulated'] ) );

		$by_action = $wpdb->get_results( $wpdb->prepare( "SELECT action, simulated, SUM(w) n FROM %i WHERE ts >= %s AND action IN ('block','ban','throttle','challenge') GROUP BY action, simulated", $r, $from ), ARRAY_A );
		$by_rule   = $wpdb->get_results( $wpdb->prepare( "SELECT r.rule_id, COALESCE(ru.name, '') name, SUM(r.w) n, SUM(r.simulated * r.w) sim, COUNT(DISTINCT r.ip) ips FROM %i r LEFT JOIN %i ru ON ru.id = r.rule_id WHERE r.ts >= %s AND r.action IN ('block','ban','throttle','challenge') GROUP BY r.rule_id ORDER BY n DESC LIMIT 12", $r, WPBL_Bot_DB::t( 'bot_rules' ), $from ), ARRAY_A );
		$by_cat    = $wpdb->get_results( $wpdb->prepare( "SELECT category, SUM(w) n, SUM(simulated * w) sim FROM %i WHERE ts >= %s AND action IN ('block','ban','throttle','challenge') GROUP BY category ORDER BY n DESC", $r, $from ), ARRAY_A );
		$top       = $wpdb->get_results( $wpdb->prepare( "SELECT r.ip, MAX(v.bot_name) bot_name, MAX(v.browser) browser, MAX(r.country) country, MAX(r.category) category, SUM(r.w) n, SUM(r.simulated * r.w) sim FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id WHERE r.ts >= %s AND r.action IN ('block','ban','throttle','challenge') GROUP BY r.ip ORDER BY n DESC LIMIT 10", $r, $v, $from ), ARRAY_A );

		// What bots still cost (allowed bot traffic), by category.
		$still = $wpdb->get_results( $wpdb->prepare( "SELECT category, SUM(w) n, SUM(rt_ms * w) rt, SUM(dbq * w) q, AVG(NULLIF(mem_kb,0)) mem FROM %i WHERE ts >= %s AND is_bot = 1 AND (action NOT IN ('block','ban','throttle','challenge') OR simulated = 1) GROUP BY category ORDER BY rt DESC", $r, $from ), ARRAY_A );

		$days = max( 1 / 24, $secs / DAY_IN_SECONDS );
		return array(
			'range'     => $range,
			'bucket'    => $bucket,
			'baseline'  => array( 'rt_ms' => round( $b_rt, 1 ), 'mem_kb' => round( $b_mem ), 'queries' => round( $b_q, 1 ), 'samples' => (int) $base['n'], 'source' => ( (int) $base_bot['n'] >= 50 ) ? 'bots' : 'all' ),
			'saved'     => $saved,
			'potential' => $potential,
			'total'     => array( 'requests' => (int) $tot['n'], 'cpu_ms' => (int) $tot['rt'], 'queries' => (int) $tot['q'] ),
			'per_day'   => array( 'requests' => round( $saved['requests'] / $days ), 'cpu_ms' => round( $saved['cpu_ms'] / $days ), 'queries' => round( $saved['queries'] / $days ) ),
			'timeline'  => $tl,
			'by_action' => $by_action,
			'by_rule'   => $by_rule,
			'by_cat'    => $by_cat,
			'top'       => $top,
			'still'     => $still,
			'mode'      => WPBL_Firewall::settings()['mode'],
		);
	}

	/** DNS verification of a visitor (analysis). Actions on visitors are part of Bots Lab Pro. */
	private function visitor_verify() {
		$id  = absint( $this->p( 'id' ) );
		$res = WPBL_Bot_Verifier::verify_now( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->flush_overview_cache();
		if ( is_array( $res ) ) {
			return array( 'ok' => true, 'verified' => isset( $res['verified'] ) ? (int) $res['verified'] : null, 'reason' => isset( $res['dns_reason'] ) ? $res['dns_reason'] : '', 'rdns' => $res['rdns'] );
		}
		return array( 'ok' => true );
	}

	private function server_procs() {
		return array(
			'procs'   => WPBL_Collector::top_processes(),
			'queries' => WPBL_Collector::mysql_running(),
			'avail'   => WPBL_Collector::capabilities( true ),
		);
	}

	/** Threat dossiers: what the dangerous bots do. */
	private function dossier() {
		$p = sanitize_key( (string) $this->p( 'period', '7d' ) );
		return WPBL_Dossier::overview( in_array( $p, array( '24h', '7d', '30d' ), true ) ? $p : '7d' );
	}

	/* AI crawlers, coordinated attacks and WooCommerce: analysis (the actions are part of Bots Lab Pro). */
	private function ai() {
		$r               = WPBL_AI::overview( sanitize_key( $this->p( 'period', '7d' ) ) );
		$r['robots']     = '';
		$r['robots_url'] = home_url( '/robots.txt' );
		return $r;
	}

	private function intel() {
		return WPBL_Intel::campaigns( sanitize_key( $this->p( 'period', '7d' ) ) );
	}

	private function woo() {
		return WPBL_Woo::overview( sanitize_key( $this->p( 'period', '7d' ) ) );
	}

	/* ---- Real data for the analysis panels shared with Bots Lab Pro (no action code: actions are Pro). ---- */
	private function r_threat_intel() {
		return WPBL_Threat_Intel::all( absint( $this->p( 'days', 7 ) ) );
	}

	private function r_traffic_pulse() {
		return WPBL_Threat_Intel::pulse();
	}

	/** Automatic blocking decisions: the free version never blocks, so this is the real (usually empty) record. */


	/** robots.txt and llms.txt as they are now (the free version publishes no AI policy). */


	private function r_reports() {
		return WPBL_Reports::panel();
	}

	private function r_hub() {
		return WPBL_Hub::panel( (bool) $this->p( 'fresh' ) );
	}



	private function r_privacy() {
		return WPBL_Privacy::panel();
	}

	private function r_selftest() {
		return WPBL_Selftest::run();
	}

	private function r_simulate() {
		$req = json_decode( wp_unslash( (string) ( $_POST['req'] ?? '' ) ), true ); // phpcs:ignore
		return WPBL_Selftest::simulate( is_array( $req ) ? map_deep( $req, 'sanitize_text_field' ) : array() );
	}

	private function dossier_bot() {
		return WPBL_Dossier::bot( absint( $this->p( 'id' ) ) );
	}

	private function db_usage() {
		return WPBL_Bot_DB::usage();
	}

	private function diagnostics() {
		return WPBL_Diagnostics::run();
	}

	private function flush_overview_cache() {
		delete_transient( 'wpbl_threat_badge' );
		foreach ( array( '1h', '24h', '7d', '30d' ) as $r ) {
			delete_transient( 'wpbl_ov_' . $r );
		}
	}

	/* ==================================================================
	 * SHIELD – requests (live feed)
	 * ================================================================== */

	private function requests() {
		global $wpdb;
		$r     = WPBL_Bot_DB::t( 'bot_requests' );
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		// $where only ever receives fixed SQL fragments with placeholders; every value goes into $args and through prepare().
		$where = array( '1=1' );
		$args  = array( $r, $v, WPBL_Bot_DB::t( 'bot_rules' ) );
		$after = absint( $this->p( 'after' ) );
		if ( $after ) {
			$where[] = 'r.id > %d';
			$args[]  = $after;
		}
		$before = absint( $this->p( 'before' ) );
		if ( $before ) {
			$where[] = 'r.id < %d';
			$args[]  = $before;
		}
		switch ( $this->p( 'type' ) ) {
			case 'human':
				$where[] = 'r.is_bot = 0';
				break;
			case 'bot':
				$where[] = 'r.is_bot = 1';
				break;
			case 'actions':
				$where[] = "r.action <> 'allow'";
				break;
			case 'blocked':
				$where[] = "r.action IN ('block','ban','throttle','challenge') AND r.simulated = 0";
				break;
			case 'simulated':
				$where[] = 'r.simulated = 1';
				break;
			case 'errors':
				$where[] = 'r.status >= 400';
				break;
		}
		$cat = sanitize_key( $this->p( 'category' ) );
		if ( $cat ) {
			$where[] = 'r.category = %s';
			$args[]  = $cat;
		}
		$q = trim( sanitize_text_field( $this->p( 'q' ) ) );
		if ( '' !== $q ) {
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = '(r.ip LIKE %s OR r.path LIKE %s OR v.ua LIKE %s OR v.bot_name LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like ) );
		}
		$w    = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $w is built only from fixed fragments with placeholders; all values are passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT r.*, v.ua, v.bot_name, v.browser, v.os, v.device, v.verified, v.risk vrisk, v.flags, v.first_seen, v.last_seen, v.session_start, v.session_hits, v.sessions, v.hits vhits, v.rt_total, v.asn, v.datacenter, ru.name rule
			FROM %i r LEFT JOIN %i v ON v.id = r.visitor_id LEFT JOIN %i ru ON ru.id = r.rule_id
			WHERE ' . $w . ' ORDER BY r.id DESC LIMIT 100', ...$args ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		$watch = WPBL_Threats::watchlist();
		foreach ( $rows as &$row ) {
			$row['t']        = strtotime( $row['ts'] . ' UTC' );
			$row['t_first']  = $row['first_seen'] ? strtotime( $row['first_seen'] . ' UTC' ) : 0;
			$row['t_last']   = $row['last_seen'] ? strtotime( $row['last_seen'] . ' UTC' ) : 0;
			$row['t_session']= $row['session_start'] ? strtotime( $row['session_start'] . ' UTC' ) : $row['t_first'];
			$row['risk']     = max( (int) $row['risk'], (int) $row['vrisk'] );
			$row['flags']    = array_values( array_filter( explode( ',', (string) $row['flags'] ) ) );
			$row['watched']  = isset( $watch[ $row['ip'] ] );
			$l               = WPBL_Bot_Rules::list_lookup( $row['ip'] );
			$row['listed']   = $l ? $l[0] : '';
		}
		return array( 'rows' => $rows, 'now' => time() );
	}

	/* ==================================================================
	 * SHIELD – rules
	 * ================================================================== */

	/** Read-only test against retained requests; never installs or applies a rule. */
	private function rule_test() {
		global $wpdb;
		$raw = $this->p( 'conditions', '' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $raw ) ) { return new WP_Error( 'conditions', 'Invalid conditions.' ); }
		foreach ( $raw as $c ) {
			if ( ! is_array( $c ) || ! isset( $c['f'], $c['o'] ) || ! is_string( $c['f'] ) || ! is_string( $c['o'] ) ) { return new WP_Error( 'conditions', 'Invalid conditions.' ); }
		}
		$conds = WPBL_Bot_Rules::sanitize_conditions( $raw );
		if ( is_wp_error( $conds ) ) { return $conds; }
		$any = 'any' === $this->p( 'match_type' );
		$r = WPBL_Bot_DB::t( 'bot_requests' );
		$v = WPBL_Bot_DB::t( 'bot_visitors' );
		$total = $matched = $unknown = $scanned = 0;
		$cursor = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $r ) );
		do {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT r.*, v.id AS profile_id, v.ua, v.asn, v.rdns, v.datacenter, v.bot_name, v.verified, v.flags, v.js_ok, v.hits, v.sessions FROM %i r LEFT JOIN %i v ON v.id=r.visitor_id WHERE r.id <= %d ORDER BY r.id DESC LIMIT 1000', $r, $v, $cursor ), ARRAY_A );
		if ( null === $rows ) { return new WP_Error( 'query', 'Unable to read traffic.' ); }
		foreach ( $rows as $row ) {
			$cursor = (int) $row['id'] - 1;
			$scanned++;
			$weight = max( 1, (int) $row['w'] ); $total += $weight;
			$ctx = array_intersect_key( $row, WPBL_Bot_Rules::fields() );
			$ctx['query'] = $row['qs'];
			$ctx['uri'] = $row['path'] . ( $row['qs'] ? '?' . $row['qs'] : '' );
			$ctx['hour'] = (int) get_date_from_gmt( $row['ts'], 'G' );
			$ctx['user_agent'] = $row['ua'];
			$ctx['verified'] = $row['profile_id'] ? WPBL_Firewall::verified_label( $row['verified'] ) : null;
			$ctx['flags'] = $row['profile_id'] ? array_filter( explode( ',', (string) $row['flags'] ) ) : null;
			$missing = false; $decided = false; $hit = ! $any;
			foreach ( $conds as $c ) {
				if ( ! isset( $ctx[ $c['f'] ] ) ) { $missing = true; continue; }
				$ok = WPBL_Bot_Rules::cond_matches( $c, $ctx );
				if ( ( $any && $ok ) || ( ! $any && ! $ok ) ) { $hit = $ok; $decided = true; break; }
			}
			if ( $missing && ! $decided ) { $unknown += $weight; } elseif ( $hit ) { $matched += $weight; }
		}
		} while ( count( $rows ) === 1000 && $cursor > 0 );
		return array( 'total' => $total, 'matched' => $matched, 'unknown' => $unknown, 'rows' => $scanned );
	}

	/** Erase only plugin-owned analytical records, never external source logs. */
	private function purge_data() {
		global $wpdb;
		$scope = $this->p( 'scope' );
		if ( '1' !== $this->p( 'confirm' ) || ! in_array( $scope, array( 'requests', 'all' ), true ) ) { return new WP_Error( 'confirm', 'Confirmation required.' ); }
		$tables = array( WPBL_Bot_DB::t( 'bot_requests' ) );
		if ( 'all' === $scope ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i', WPBL_Bot_DB::t( 'log_jobs' ) ) ) as $id ) { WPBL_Log_Analyzer::delete_job( (int) $id ); }
			$tables = array_merge( $tables, array( WPBL_Bot_DB::t( 'bot_visitors' ), WPBL_Bot_DB::t( 'log_entries' ), WPBL_Bot_DB::t( 'log_jobs' ), $this->db->get_table_metrics(), $this->db->get_table_alerts() ) );
		}
		foreach ( $tables as $table ) { if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ) ) { $this->flush_overview_cache(); return new WP_Error( 'purge', 'Unable to complete deletion.' ); } }
		$this->flush_overview_cache();
		return array( 'deleted' => true );
	}

	private function rules() {
		$fields = WPBL_Bot_Rules::fields();
		return array(
			'guard'     => array(),
			'templates' => array_values( (array) get_option( 'wpbl_rule_templates', array() ) ),
			'rules'     => WPBL_Bot_Rules::get_all(),
			'fields'    => $fields,
			'operators' => WPBL_Bot_Rules::operators(),
			'actions'   => WPBL_Bot_Rules::actions(),
			'mode'      => WPBL_Firewall::settings()['mode'],
		);
	}

	/* ==================================================================
	 * SHIELD – IP lists
	 * ================================================================== */

	private function lists() {
		global $wpdb;
		$t     = WPBL_Bot_DB::t( 'bot_iplist' );
		$list  = 'allow' === $this->p( 'list' ) ? 'allow' : ( 'block' === $this->p( 'list' ) ? 'block' : '' );
		// $where only ever receives fixed SQL fragments with placeholders; every value goes into $args and through prepare().
		$where = '(expires_at IS NULL OR expires_at > %s)';
		$args  = array( $t, WPBL_Bot_DB::now() );
		if ( $list ) {
			$where .= ' AND list = %s';
			$args[] = $list;
		}
		$q = trim( sanitize_text_field( $this->p( 'q' ) ) );
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$where .= ' AND (cidr LIKE %s OR reason LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}
		$page = max( 1, absint( $this->p( 'page', 1 ) ) );
		$per = 100;
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $where is built only from fixed fragments with placeholders; all values are passed to prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $where, ...$args ) );
		$page = min( $page, max( 1, (int) ceil( $total / $per ) ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d', ...array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		$cnt  = $wpdb->get_results( $wpdb->prepare( 'SELECT list, COUNT(*) n, SUM(expires_at IS NOT NULL) temp FROM %i WHERE expires_at IS NULL OR expires_at > %s GROUP BY list', $t, WPBL_Bot_DB::now() ), ARRAY_A );
		return array( 'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'counts' => $cnt, 'your_ip' => WPBL_IP::client_ip() );
	}

	/* ==================================================================
	 * SHIELD – settings
	 * ================================================================== */

	/** Plugin language (stored apart from the other settings, which are never touched). */
	private function welcome_dismiss() {
		delete_option( 'wpbl_welcome_pending' );
		return array( 'dismissed' => true );
	}

	private function analysis_settings() {
        $s = WPBL_Firewall::settings();
        $raw = $this->p('settings', '');
        $v = $raw ? json_decode($raw, true) : array('mode'=>$this->p('mode'), 'rdns_enrich'=>$this->p('rdns'));
        if (!is_array($v)) { return new WP_Error('wpbl_invalid', 'Invalid settings'); }
        foreach (array('mode'=>array('off','monitor'), 'admin_menu_position'=>array('3','26','80'), 'ip_source'=>array('auto','remote_addr','cloudflare','x_forwarded_for','x_real_ip'), 'geo_provider'=>array('local','api'), 'log_requests'=>array('all','suspicious')) as $k=>$allowed) {
            if (isset($v[$k]) && in_array($v[$k], $allowed, true)) { $s[$k]=$v[$k]; }
        }
        foreach (array('wizard_done','seo_safe','exempt_logged_in','auto_allow_admin_ip','js_beacon','dns_verify','rdns_enrich','honeypot','delete_on_uninstall') as $k) {
            if (isset($v[$k])) { $s[$k]=empty($v[$k]) ? 0 : 1; }
        }
        foreach (array('retention_requests'=>array(1,180),'retention_legit'=>array(1,180),'retention_visitors'=>array(7,365),'max_rows'=>array(0,5000000),'sample_legit'=>array(1,100)) as $k=>$bounds) {
            if (isset($v[$k]) && is_scalar($v[$k])) { $s[$k]=max($bounds[0],min($bounds[1],absint($v[$k]))); }
        }
        foreach (array('excluded_paths','ignored_paths','trusted_proxies') as $k) { if (isset($v[$k]) && is_string($v[$k])) { $s[$k]=sanitize_textarea_field($v[$k]); } }
        if (isset($v['geo_api_key']) && is_string($v['geo_api_key'])) { $s['geo_api_key']=sanitize_text_field($v['geo_api_key']); }
        if (isset($v['js_beacon'])) { update_option('wpbl_beacon_opt_in', !empty($s['js_beacon'])); }
        if (empty($s['geo_api_key'])) { $s['geo_provider']='local'; }
        update_option('wpbl_shield_settings',$s);
        WPBL_Firewall::flush_settings();
        return array('ok'=>true,'settings'=>$s);
    }

    private function server_analysis_settings() {
        $v=json_decode($this->p('settings',''),true);
        if (!is_array($v)) { return new WP_Error('wpbl_invalid','Invalid settings'); }
        $s=(array)get_option('wpbl_settings',array());
        foreach (array('collection_interval'=>array(1,3,5,10,15),'live_refresh_seconds'=>array(0,5,10,15,30,60)) as $k=>$allowed) { if (isset($v[$k]) && in_array(absint($v[$k]),$allowed,true)) { $s[$k]=absint($v[$k]); } }
        foreach (array('retention_days','display_days') as $k) { if (isset($v[$k])) { $s[$k]=max(1,min(365,absint($v[$k]))); } }
        $s['widget_enabled']=empty($v['widget_enabled'])?0:1;
        $t=WPBL_Server_View::thresholds($s);
        foreach ($t as $k=>$old) { if (isset($v[$k]) && is_numeric($v[$k])) { $t[$k]=max(0,min(1000,(float)$v[$k])); } }
        $s['thresholds']=$t;
        $s['email']=array('enabled'=>false);
        update_option('wpbl_settings',$s);
        WPBL_Plugin::reschedule_collection($s['collection_interval']??3);
        return array('settings'=>$s);
    }

    private function mmdb_upload() {
        // dispatch() already checks capability and nonce; verify again here so the upload handler is self-contained.
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'wpbl_admin', 'nonce', false ) ) { return new WP_Error( 'wpbl_nonce', 'Invalid request' ); }
        $kind=$this->p('kind');
        $tmp        = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( $_FILES['file']['tmp_name'] ) : '';
        $upload_err = isset( $_FILES['file']['error'] ) ? absint( $_FILES['file']['error'] ) : UPLOAD_ERR_NO_FILE;
        if (!in_array($kind,array('country','asn'),true) || '' === $tmp || UPLOAD_ERR_OK !== $upload_err || !is_uploaded_file($tmp)) { return new WP_Error('wpbl_upload','Invalid upload'); }
        try { new WPBL_MMDB_Reader($tmp); } catch (\Throwable $e) { return new WP_Error('wpbl_mmdb','Invalid MMDB database'); }
        $dir=WPBL_Geo::verify_private_dir();
        if (is_wp_error($dir)) { return $dir; }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $name=$kind.'-'.wp_generate_password(24,false,false).'.mmdb';
        // The MMDB reader above validates the binary format; the original client filename and MIME are not trusted.
        $file = array( 'name' => $name, 'type' => 'application/octet-stream', 'tmp_name' => $tmp,
            'error' => $upload_err, 'size' => filesize( $tmp ) );
        $private_upload = static function ( $uploads ) use ( $dir ) {
            $uploads['subdir'] = '/bots-lab-pro-bot-traffic-analyzer';
            $uploads['path'] = $dir;
            $uploads['url'] = untrailingslashit( $uploads['baseurl'] ) . $uploads['subdir'];
            return $uploads;
        };
        add_filter( 'upload_dir', $private_upload, PHP_INT_MAX );
        try {
            // MMDB is a custom binary format, already parsed above; keep WordPress upload and size checks.
            $uploaded = wp_handle_upload( $file, array( 'test_form' => false, 'test_type' => false ) );
        } finally {
            remove_filter( 'upload_dir', $private_upload, PHP_INT_MAX );
        }
        if ( ! empty( $uploaded['error'] ) || empty( $uploaded['file'] ) || is_link( $uploaded['file'] ) || realpath( dirname( $uploaded['file'] ) ) !== realpath( $dir ) || ! preg_match( '/^' . $kind . '-[a-zA-Z0-9-]+\.mmdb$/D', basename( $uploaded['file'] ) ) ) {
            return new WP_Error( 'wpbl_upload', 'Upload failed' );
        }
        $name = basename( $uploaded['file'] );
        $old=WPBL_Geo::mmdb_path($kind);
        $s=(array)get_option('wpbl_shield_mmdb',array());
        $s[$kind]=array('file'=>$name,'type'=>$kind,'size'=>filesize(trailingslashit($dir).$name));
        update_option('wpbl_shield_mmdb',$s);
        if ($old) { wp_delete_file($old); }
        return $s;
    }

    private function mmdb_delete() {
        $kind=$this->p('kind');
        if (!in_array($kind,array('country','asn'),true)) { return new WP_Error('wpbl_mmdb','Invalid database'); }
        $old=WPBL_Geo::mmdb_path($kind);
        $s=(array)get_option('wpbl_shield_mmdb',array()); unset($s[$kind]);
        update_option('wpbl_shield_mmdb',$s);
        if ($old) { wp_delete_file($old); }
        return $s;
    }

	private function set_language() {
		$l = sanitize_text_field( (string) $this->p( 'language' ) );
		if ( 'auto' !== $l && ! isset( WPBL_Plugin::languages()[ $l ] ) ) {
			$l = 'auto';
		}
		update_option( 'wpbl_language', $l, true );
		return array( 'language' => $l );
	}

	/* ==================================================================
	 * LOGS
	 * ================================================================== */

	private function log_start() {
		$id = WPBL_Log_Analyzer::start( sanitize_file_name( $this->p( 'name', 'access.log' ) ), (int) $this->p( 'size' ) );
		return is_wp_error( $id ) ? $id : array( 'job' => $id );
	}

	private function log_chunk() {
		if ( empty( $_FILES['chunk']['tmp_name'] ) || ! is_uploaded_file( $_FILES['chunk']['tmp_name'] ) ) { // phpcs:ignore
			return new WP_Error( 'chunk', __( 'Fragmento no recibido. Revisa post_max_size.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$r = WPBL_Log_Analyzer::append( absint( $this->p( 'job' ) ), $_FILES['chunk']['tmp_name'] ); // phpcs:ignore
		return is_wp_error( $r ) ? $r : array( 'size' => $r );
	}

	private function log_finish() {
		$r = WPBL_Log_Analyzer::finish_upload( absint( $this->p( 'job' ) ) );
		return is_wp_error( $r ) ? $r : WPBL_Log_Analyzer::progress( WPBL_Log_Analyzer::get_job( $r ) );
	}

	private function log_path() {
		$r = WPBL_Log_Analyzer::from_path( $this->p( 'path' ) );
		return is_wp_error( $r ) ? $r : WPBL_Log_Analyzer::progress( WPBL_Log_Analyzer::get_job( $r ) );
	}

	private function log_process() {
		$r = WPBL_Log_Analyzer::process( absint( $this->p( 'job' ) ) );
		return is_wp_error( $r ) ? $r : $r;
	}

	private function log_jobs() {
		return array( 'jobs' => WPBL_Log_Analyzer::jobs(), 'suggested' => WPBL_Log_Analyzer::suggested_paths(), 'max' => WPBL_Log_Analyzer::max_size() );
	}

	private function log_summary() {
		$r = WPBL_Log_Analyzer::summary( absint( $this->p( 'job' ) ) );
		return $r ? $r : new WP_Error( 'nf', __( 'Análisis no encontrado.', 'bots-lab-pro-bot-traffic-analyzer' ) );
	}

	private function log_results() {
		$f = array(
			'cls'       => sanitize_key( $this->p( 'cls' ) ),
			'category'  => sanitize_key( $this->p( 'category' ) ),
			'country'   => $this->p( 'country' ),
			'q'         => $this->p( 'q' ),
			'min_score' => (int) $this->p( 'min_score' ),
			'sort'      => sanitize_key( $this->p( 'sort', 'hits' ) ),
			'dir'       => sanitize_key( $this->p( 'dir', 'desc' ) ),
		);
		return WPBL_Log_Analyzer::results( absint( $this->p( 'job' ) ), $f, max( 1, (int) $this->p( 'page', 1 ) ), 50 );
	}

	private function log_delete() {
		WPBL_Log_Analyzer::delete_job( absint( $this->p( 'job' ) ) );
		return array( 'ok' => true );
	}

	/* ==================================================================
	 * SERVER
	 * ================================================================== */

	private function server_collect() {
		$this->collector->collect();
		return $this->server_snapshot();
	}

	private function server_snapshot() {
		$latest   = $this->db->get_latest_metric();
		$settings = get_option( 'wpbl_settings', array() );
		return WPBL_Server_View::snapshot( $latest, $settings );
	}

	private function server_history() {
		$range = $this->p( 'range', '24h' );
		$range = in_array( $range, array( '6h', '24h', '7d', '30d', '90d' ), true ) ? $range : '24h';
		$map   = array( '6h' => 0.25, '24h' => 1, '7d' => 7, '30d' => 30, '90d' => 90 );
		$days  = isset( $map[ $range ] ) ? $map[ $range ] : 1;
		$out            = WPBL_Server_View::history( $this->db, $days );
		$out['compare'] = WPBL_Server_View::compare( $this->db, $days );
		return $out;
	}

	private function server_details() {
		$fresh = (bool) $this->p( 'fresh' );
		return WPBL_Server_View::details( $fresh );
	}

	private function server_alerts() {
		return array( 'alerts' => $this->db->get_alerts( 100 ) );
	}

}
