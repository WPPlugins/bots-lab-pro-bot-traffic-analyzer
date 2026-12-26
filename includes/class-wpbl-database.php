<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Database layer + smart retention (SQL-only cleanup).
 */
class WPBL_Database {

	/** @var string */
	private $table_metrics;

	/** @var string */
	private $table_alerts;

	public function __construct() {
		global $wpdb;
		$this->table_metrics = $wpdb->prefix . 'wpbl_metrics';
		$this->table_alerts  = $wpdb->prefix . 'wpbl_alerts';
	}

	public function create_tables() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$sql_metrics = "CREATE TABLE {$this->table_metrics} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			collected_at datetime NOT NULL,
			memory_used bigint(20) unsigned DEFAULT 0,
			memory_peak bigint(20) unsigned DEFAULT 0,
			memory_limit bigint(20) unsigned DEFAULT 0,
			sys_mem_total bigint(20) unsigned DEFAULT 0,
			sys_mem_available bigint(20) unsigned DEFAULT 0,
			cgroup_mem_limit bigint(20) unsigned DEFAULT 0,
			cgroup_mem_usage bigint(20) unsigned DEFAULT 0,
			load_1 float DEFAULT 0,
			load_5 float DEFAULT 0,
			load_15 float DEFAULT 0,
			cpu_count int(11) DEFAULT 1,
			disk_free bigint(20) unsigned DEFAULT 0,
			disk_total bigint(20) unsigned DEFAULT 0,
			mysql_connections int(11) DEFAULT 0,
			mysql_size bigint(20) unsigned DEFAULT 0,
			php_version varchar(20) DEFAULT '',
			server_software varchar(100) DEFAULT '',
			cpu_pct float DEFAULT NULL,
			swap_total bigint(20) unsigned DEFAULT 0,
			swap_free bigint(20) unsigned DEFAULT 0,
			mem_cached bigint(20) unsigned DEFAULT 0,
			procs_running int(11) DEFAULT 0,
			procs_total int(11) DEFAULT 0,
			uptime bigint(20) unsigned DEFAULT 0,
			net_rx_bps bigint(20) unsigned DEFAULT 0,
			net_tx_bps bigint(20) unsigned DEFAULT 0,
			mysql_max_conn int(11) DEFAULT 0,
			mysql_max_used int(11) DEFAULT 0,
			mysql_running int(11) DEFAULT 0,
			mysql_qps float DEFAULT 0,
			opcache_used bigint(20) unsigned DEFAULT 0,
			opcache_total bigint(20) unsigned DEFAULT 0,
			opcache_hit float DEFAULT NULL,
			is_downsampled tinyint(1) DEFAULT 0,
			PRIMARY KEY  (id),
			KEY collected_at (collected_at),
			KEY is_downsampled (is_downsampled)
		) $charset;";

		$sql_alerts = "CREATE TABLE {$this->table_alerts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			level varchar(20) NOT NULL,
			type varchar(50) NOT NULL,
			message text NOT NULL,
			metric_value float DEFAULT NULL,
			notified tinyint(1) DEFAULT 0,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY level (level)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_metrics );
		dbDelta( $sql_alerts );
	}

	/**
	 * Current site-local datetime (WordPress timezone).
	 */
	public static function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Datetime string N days ago (WordPress timezone).
	 */
	public static function days_ago( $days ) {
		return gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( absint( $days ) * DAY_IN_SECONDS ) );
	}

	/**
	 * Datetime string N minutes ago (WordPress timezone).
	 */
	public static function minutes_ago( $minutes ) {
		return gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( absint( $minutes ) * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Timestamp for a wall-clock time tomorrow / next weekday in WP timezone.
	 */
	public static function next_local_timestamp( $modifier ) {
		$tz_string = wp_timezone_string();
		try {
			$tz = new DateTimeZone( $tz_string );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		$dt = new DateTime( 'now', $tz );
		$dt->modify( $modifier );
		return $dt->getTimestamp();
	}

	public function insert_metric( array $data ) {
		global $wpdb;

		$defaults = array(
			'collected_at'       => self::now(),
			'memory_used'        => 0,
			'memory_peak'        => 0,
			'memory_limit'       => 0,
			'sys_mem_total'      => 0,
			'sys_mem_available'  => 0,
			'cgroup_mem_limit'   => 0,
			'cgroup_mem_usage'   => 0,
			'load_1'             => 0,
			'load_5'             => 0,
			'load_15'            => 0,
			'cpu_count'          => 1,
			'disk_free'          => 0,
			'disk_total'         => 0,
			'mysql_connections'  => 0,
			'mysql_size'         => 0,
			'php_version'        => PHP_VERSION,
			'server_software'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ), 0, 100 ) : '',
			'is_downsampled'     => 0,
		);

		$row = wp_parse_args( $data, $defaults );
		// Only keep known columns (forward/backward compatible).
		$known = array_merge( array_keys( $defaults ), array( 'cpu_pct', 'swap_total', 'swap_free', 'mem_cached', 'procs_running', 'procs_total', 'uptime', 'net_rx_bps', 'net_tx_bps', 'mysql_max_conn', 'mysql_max_used', 'mysql_running', 'mysql_qps', 'opcache_used', 'opcache_total', 'opcache_hit' ) );
		$row   = array_intersect_key( $row, array_flip( $known ) );
		return $wpdb->insert( $this->table_metrics, $row );
	}

	public function insert_alert( $level, $type, $message, $metric_value = null ) {
		global $wpdb;
		$result = $wpdb->insert(
			$this->table_alerts,
			array(
				'created_at'   => self::now(),
				'level'        => sanitize_key( $level ),
				'type'         => sanitize_key( $type ),
				'message'      => sanitize_text_field( $message ),
				'metric_value' => $metric_value,
				'notified'     => 0,
			)
		);
		return $result ? (int) $wpdb->insert_id : 0;
	}

	public function mark_alert_notified( $alert_id ) {
		global $wpdb;
		return $wpdb->update(
			$this->table_alerts,
			array( 'notified' => 1 ),
			array( 'id' => absint( $alert_id ) ),
			array( '%d' ),
			array( '%d' )
		);
	}

	public function get_latest_metric() {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY collected_at DESC LIMIT 1', $this->table_metrics )
		);
	}

	/**
	 * Get metrics for charts.
	 * Fetches the MOST RECENT $limit rows in the window, then reverses
	 * so charts are chronological (oldest → newest).
	 */
	public function get_metrics( $days = 30, $limit = 2000 ) {
		global $wpdb;

		$days  = absint( $days );
		$limit = absint( $limit );
		$from  = self::days_ago( $days );

		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i
				WHERE collected_at >= %s
				ORDER BY collected_at DESC
				LIMIT %d', $this->table_metrics, $from, $limit )
		);

		if ( empty( $rows ) ) {
			return array();
		}

		return array_reverse( $rows );
	}

	public function get_alerts( $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d', $this->table_alerts, $limit )
		);
	}

	/**
	 * SQL-only cleanup + downsampling.
	 */
	public function cleanup_old_data() {
		global $wpdb;

		$settings  = get_option( 'wpbl_settings', array() );
		$retention = isset( $settings['retention_days'] ) ? absint( $settings['retention_days'] ) : 90;
		$display   = isset( $settings['display_days'] ) ? absint( $settings['display_days'] ) : 30;

		$cutoff_retention = self::days_ago( $retention );
		$cutoff_display   = self::days_ago( $display );

		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE collected_at < %s', $this->table_metrics, $cutoff_retention )
		);

		$wpdb->query(
			$wpdb->prepare( "DELETE m FROM %i m
				LEFT JOIN (
					SELECT MIN(id) AS keep_id
					FROM %i
					WHERE collected_at < %s
					  AND collected_at >= %s
					  AND is_downsampled = 0
					GROUP BY DATE_FORMAT(collected_at, '%%Y-%%m-%%d %%H')
				) k ON m.id = k.keep_id
				WHERE m.collected_at < %s
				  AND m.collected_at >= %s
				  AND m.is_downsampled = 0
				  AND k.keep_id IS NULL", $this->table_metrics, $this->table_metrics, $cutoff_display, $cutoff_retention, $cutoff_display, $cutoff_retention )
		);

		$wpdb->query(
			$wpdb->prepare( 'UPDATE %i
				SET is_downsampled = 1
				WHERE collected_at < %s
				  AND collected_at >= %s
				  AND is_downsampled = 0', $this->table_metrics, $cutoff_display, $cutoff_retention )
		);

		$alert_cutoff = self::days_ago( 90 );
		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->table_alerts, $alert_cutoff )
		);
	}

	/**
	 * Period stats for digests – prefers cgroup/system RAM.
	 */
	public function get_period_stats( $days = 1 ) {
		global $wpdb;
		$from = self::days_ago( $days );

		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT
					AVG(memory_used) as avg_php_memory,
					MAX(memory_used) as max_php_memory,
					AVG( CASE WHEN cgroup_mem_limit > 0 THEN cgroup_mem_usage / cgroup_mem_limit * 100
					          WHEN sys_mem_total > 0 THEN (sys_mem_total - sys_mem_available) / sys_mem_total * 100
					          WHEN memory_limit > 0 THEN memory_used / memory_limit * 100
					          ELSE NULL END ) as avg_mem_pct,
					MAX( CASE WHEN cgroup_mem_limit > 0 THEN cgroup_mem_usage / cgroup_mem_limit * 100
					          WHEN sys_mem_total > 0 THEN (sys_mem_total - sys_mem_available) / sys_mem_total * 100
					          WHEN memory_limit > 0 THEN memory_used / memory_limit * 100
					          ELSE NULL END ) as max_mem_pct,
					AVG(load_1) as avg_load,
					MAX(load_1) as max_load,
					AVG(cpu_count) as avg_cpu,
					AVG( CASE WHEN disk_total > 0 THEN (disk_total - disk_free) / disk_total * 100 ELSE 0 END ) as avg_disk_pct,
					MAX( CASE WHEN disk_total > 0 THEN (disk_total - disk_free) / disk_total * 100 ELSE 0 END ) as max_disk_pct,
					COUNT(*) as samples
				FROM %i
				WHERE collected_at >= %s', $this->table_metrics, $from )
		);
	}

	public function get_table_metrics() {
		return $this->table_metrics;
	}

	public function get_table_alerts() {
		return $this->table_alerts;
	}
}
