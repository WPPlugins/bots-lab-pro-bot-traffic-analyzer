<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Bots Lab Pro storage. All datetimes are stored in UTC.
 */
class WPBL_Bot_DB {

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'wpbl_' . $name;
	}

	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function ago( $seconds ) {
		return gmdate( 'Y-m-d H:i:s', time() - (int) $seconds );
	}

	public static function create_tables() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();

		$visitors = "CREATE TABLE " . self::t( 'bot_visitors' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vkey char(40) NOT NULL,
			ip varchar(45) NOT NULL DEFAULT '',
			ua varchar(512) NOT NULL DEFAULT '',
			browser varchar(60) NOT NULL DEFAULT '',
			os varchar(40) NOT NULL DEFAULT '',
			device varchar(20) NOT NULL DEFAULT '',
			bot_name varchar(80) NOT NULL DEFAULT '',
			category varchar(20) NOT NULL DEFAULT 'human',
			is_bot tinyint(1) NOT NULL DEFAULT 0,
			verified tinyint(1) NOT NULL DEFAULT 0,
			risk smallint(5) NOT NULL DEFAULT 0,
			flags varchar(255) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			asn varchar(160) NOT NULL DEFAULT '',
			rdns varchar(255) NOT NULL DEFAULT '',
			datacenter tinyint(1) NOT NULL DEFAULT 0,
			js_ok tinyint(1) NOT NULL DEFAULT 0,
			geo_done tinyint(1) NOT NULL DEFAULT 0,
			rdns_done tinyint(1) NOT NULL DEFAULT 0,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			session_start datetime NULL,
			session_hits int(10) unsigned NOT NULL DEFAULT 1,
			rt_total bigint(20) unsigned NOT NULL DEFAULT 0,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			sessions int(10) unsigned NOT NULL DEFAULT 1,
			pages_404 int(10) unsigned NOT NULL DEFAULT 0,
			blocked int(10) unsigned NOT NULL DEFAULT 0,
			login_posts int(10) unsigned NOT NULL DEFAULT 0,
			last_path varchar(255) NOT NULL DEFAULT '',
			last_status smallint(5) NOT NULL DEFAULT 0,
			last_action varchar(16) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY vkey (vkey),
			KEY ip (ip),
			KEY last_seen (last_seen),
			KEY category (category),
			KEY risk (risk),
			KEY country (country)
		) $c;";

		$requests = "CREATE TABLE " . self::t( 'bot_requests' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ts datetime NOT NULL,
			visitor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip varchar(45) NOT NULL DEFAULT '',
			is_bot tinyint(1) NOT NULL DEFAULT 0,
			category varchar(20) NOT NULL DEFAULT '',
			risk smallint(5) NOT NULL DEFAULT 0,
			country char(2) NOT NULL DEFAULT '',
			method varchar(10) NOT NULL DEFAULT 'GET',
			path varchar(255) NOT NULL DEFAULT '',
			qs varchar(255) NOT NULL DEFAULT '',
			status smallint(5) NOT NULL DEFAULT 0,
			referer varchar(255) NOT NULL DEFAULT '',
			action varchar(16) NOT NULL DEFAULT 'allow',
			simulated tinyint(1) NOT NULL DEFAULT 0,
			rule_id int(10) unsigned NOT NULL DEFAULT 0,
			rt_ms int(10) unsigned NOT NULL DEFAULT 0,
			mem_kb int(10) unsigned NOT NULL DEFAULT 0,
			dbq smallint(5) unsigned NOT NULL DEFAULT 0,
			w smallint(5) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			KEY ts (ts),
			KEY ip_ts (ip,ts),
			KEY visitor_id (visitor_id),
			KEY action_ts (action,ts)
		) $c;";

		$rules = "CREATE TABLE " . self::t( 'bot_rules' ) . " (
			id int(10) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL DEFAULT '',
			description text NULL,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			priority int(11) NOT NULL DEFAULT 100,
			match_type varchar(3) NOT NULL DEFAULT 'all',
			conditions longtext NULL,
			action varchar(16) NOT NULL DEFAULT 'log',
			action_param int(11) NOT NULL DEFAULT 0,
			preset varchar(60) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY preset (preset),
			KEY priority (priority)
		) $c;";

		$iplist = "CREATE TABLE " . self::t( 'bot_iplist' ) . " (
			id int(10) unsigned NOT NULL AUTO_INCREMENT,
			cidr varchar(64) NOT NULL,
			list varchar(5) NOT NULL DEFAULT 'block',
			reason varchar(255) NOT NULL DEFAULT '',
			expires_at datetime NULL,
			created_at datetime NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY list (list),
			KEY cidr (cidr)
		) $c;";

		$jobs = "CREATE TABLE " . self::t( 'log_jobs' ) . " (
			id int(10) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			status varchar(16) NOT NULL DEFAULT 'uploading',
			file varchar(255) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			pos bigint(20) unsigned NOT NULL DEFAULT 0,
			lines_total bigint(20) unsigned NOT NULL DEFAULT 0,
			lines_parsed bigint(20) unsigned NOT NULL DEFAULT 0,
			lines_skipped bigint(20) unsigned NOT NULL DEFAULT 0,
			format varchar(20) NOT NULL DEFAULT '',
			error varchar(255) NOT NULL DEFAULT '',
			summary longtext NULL,
			created_at datetime NOT NULL,
			finished_at datetime NULL,
			PRIMARY KEY  (id)
		) $c;";

		$entries = "CREATE TABLE " . self::t( 'log_entries' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id int(10) unsigned NOT NULL,
			ekey char(40) NOT NULL,
			ip varchar(45) NOT NULL DEFAULT '',
			ua varchar(512) NOT NULL DEFAULT '',
			bot_name varchar(80) NOT NULL DEFAULT '',
			category varchar(20) NOT NULL DEFAULT '',
			browser varchar(60) NOT NULL DEFAULT '',
			os varchar(40) NOT NULL DEFAULT '',
			cls varchar(12) NOT NULL DEFAULT '',
			score smallint(5) NOT NULL DEFAULT 0,
			reasons varchar(255) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			hits int(10) unsigned NOT NULL DEFAULT 0,
			pages int(10) unsigned NOT NULL DEFAULT 0,
			assets int(10) unsigned NOT NULL DEFAULT 0,
			posts int(10) unsigned NOT NULL DEFAULT 0,
			s2xx int(10) unsigned NOT NULL DEFAULT 0,
			s3xx int(10) unsigned NOT NULL DEFAULT 0,
			s4xx int(10) unsigned NOT NULL DEFAULT 0,
			s404 int(10) unsigned NOT NULL DEFAULT 0,
			s5xx int(10) unsigned NOT NULL DEFAULT 0,
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			first_ts int(10) unsigned NOT NULL DEFAULT 0,
			last_ts int(10) unsigned NOT NULL DEFAULT 0,
			sessions int(10) unsigned NOT NULL DEFAULT 0,
			cur_min int(10) unsigned NOT NULL DEFAULT 0,
			cur_min_count int(10) unsigned NOT NULL DEFAULT 0,
			max_rpm int(10) unsigned NOT NULL DEFAULT 0,
			login_posts int(10) unsigned NOT NULL DEFAULT 0,
			xmlrpc int(10) unsigned NOT NULL DEFAULT 0,
			exploit_hits int(10) unsigned NOT NULL DEFAULT 0,
			attack_hits int(10) unsigned NOT NULL DEFAULT 0,
			robots int(10) unsigned NOT NULL DEFAULT 0,
			referer_hits int(10) unsigned NOT NULL DEFAULT 0,
			paths text NULL,
			hours varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY job_key (job_id,ekey),
			KEY job_cls (job_id,cls),
			KEY job_hits (job_id,hits)
		) $c;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $visitors );
		dbDelta( $requests );
		dbDelta( $rules );
		dbDelta( $iplist );
		dbDelta( $jobs );
		dbDelta( $entries );
	}

	public static function drop_tables() {
		global $wpdb;
		foreach ( array( 'bot_visitors', 'bot_requests', 'bot_rules', 'bot_iplist', 'log_jobs', 'log_entries' ) as $t ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::t( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping the plugin's own tables.
		}
	}

	/**
	 * Retention cleanup (daily cron).
	 */
	public static function cleanup() {
		global $wpdb;
		$s    = WPBL_Firewall::settings();
		$req   = max( 1, (int) $s['retention_requests'] );
		$vis   = max( 7, (int) $s['retention_visitors'] );
		$legit = max( 1, min( $req, (int) $s['retention_legit'] ) );
		// Normal traffic (allowed, low risk, no errors) is kept for less time than threats.
		if ( $legit < $req ) {
			for ( $i = 0; $i < 50; $i++ ) {
				$n = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE ts < %s AND action = 'allow' AND risk < 25 AND status < 400 LIMIT 5000", self::t( 'bot_requests' ), self::ago( $legit * DAY_IN_SECONDS ) ) );
				if ( ! $n ) {
					break;
				}
			}
		}
		self::enforce_row_cap( 50 );
		// Delete in batches to avoid long locks.
		for ( $i = 0; $i < 50; $i++ ) {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ts < %s LIMIT 5000', self::t( 'bot_requests' ), self::ago( $req * DAY_IN_SECONDS ) ) );
			if ( ! $n ) {
				break;
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::t( 'bot_visitors' ), self::ago( $vis * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at IS NOT NULL AND expires_at < %s', self::t( 'bot_iplist' ), self::now() ) );
		WPBL_Bot_Rules::compile_lists();
		WPBL_Log_Analyzer::cleanup_old_jobs();
	}

	/**
	 * Storage cap: keeps at most "max_rows" request rows, deleting the oldest in small batches.
	 */
	public static function enforce_row_cap( $batches = 10 ) {
		global $wpdb;
		$max = (int) WPBL_Firewall::settings()['max_rows'];
		if ( $max <= 0 ) {
			return 0;
		}
		$t   = self::t( 'bot_requests' );
		$mx  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $t ) );
		$mn  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i', $t ) );
		$del = 0;
		if ( $mx - $mn + 1 > $max ) {
			$cut = $mx - $max;
			for ( $i = 0; $i < $batches; $i++ ) {
				$n = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d LIMIT 5000', $t, $cut ) );
				$del += $n;
				if ( $n < 5000 ) {
					break;
				}
			}
		}
		return $del;
	}

	/**
	 * Database footprint and write activity of Bots Lab Pro (settings panel).
	 */
	public static function usage() {
		global $wpdb;
		$tables = array();
		foreach ( array( 'bot_requests', 'bot_visitors', 'bot_iplist', 'bot_rules', 'log_entries' ) as $k ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT TABLE_ROWS r, DATA_LENGTH + INDEX_LENGTH b FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, self::t( $k ) ) );
			$tables[ $k ] = array( 'rows' => $row ? (int) $row->r : null, 'bytes' => $row ? (int) $row->b : null );
		}
		$r    = self::t( 'bot_requests' );
		$h1   = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) rows_n, COALESCE(SUM(w),0) req FROM %i WHERE ts >= %s', $r, self::ago( HOUR_IN_SECONDS ) ) );
		$d1   = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) rows_n, COALESCE(SUM(w),0) req FROM %i WHERE ts >= %s', $r, self::ago( DAY_IN_SECONDS ) ) );
		$peak = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(n) FROM (SELECT COUNT(*) n FROM %i WHERE ts >= %s GROUP BY FLOOR(UNIX_TIMESTAMP(ts) / 60)) x', $r, self::ago( DAY_IN_SECONDS ) ) );
		// Each stored request = 1 insert + 1 visitor upsert. A request skipped by sampling writes nothing.
		$w = function ( $x ) {
			return array(
				'requests' => (int) $x->req,
				'rows'     => (int) $x->rows_n,
				'writes'   => 2 * (int) $x->rows_n,
				'avoided'  => 2 * max( 0, (int) $x->req - (int) $x->rows_n ),
			);
		};
		return array(
			'tables'    => $tables,
			'hour'      => $w( $h1 ),
			'day'       => $w( $d1 ),
			'peak_min'  => $peak,
			'emergency' => WPBL_Firewall::emergency_state(),
		);
	}
}
