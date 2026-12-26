<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Collects server metrics.
 *
 * Accuracy notes:
 * - PHP Memory     → current PHP process (memory_get_usage)
 * - System RAM     → /proc/meminfo when readable
 * - Container RAM  → cgroups v1/v2 when available (limit + usage)
 * - Load           → sys_getloadavg + CPU count for relative load
 * - Disk           → filesystem that holds ABSPATH
 * - MySQL          → Threads_connected + approx DB size
 */
class WPBL_Collector {

	/** @var WPBL_Database */
	private $db;

	public function __construct( WPBL_Database $db ) {
		$this->db = $db;
	}

	/**
	 * Main collection method (called by cron).
	 */
	public function collect() {
		$metrics = $this->gather_metrics();
		$this->db->insert_metric( $metrics );
		$this->evaluate_thresholds( $metrics );
	}

	/**
	 * Gather all available metrics.
	 */
	public function gather_metrics() {
		$php_memory = $this->get_php_memory();
		$sys_memory = $this->get_system_memory();
		$cgroup     = $this->get_cgroup_memory();
		$load       = $this->get_load_average();
		$cpu_count  = $this->get_cpu_count();
		$disk       = $this->get_disk_space();
		$mysql      = $this->get_mysql_stats();
		$extra      = $this->get_extended();

		return array_merge( $extra, array(
			'memory_used'       => $php_memory['used'],
			'memory_peak'       => $php_memory['peak'],
			'memory_limit'      => $php_memory['limit'],
			'sys_mem_total'     => $sys_memory['total'],
			'sys_mem_available' => $sys_memory['available'],
			'cgroup_mem_limit'  => $cgroup['limit'],
			'cgroup_mem_usage'  => $cgroup['usage'],
			'load_1'            => $load[0],
			'load_5'            => $load[1],
			'load_15'           => $load[2],
			'cpu_count'         => $cpu_count,
			'disk_free'         => $disk['free'],
			'disk_total'        => $disk['total'],
			'mysql_connections' => $mysql['connections'],
			'mysql_size'        => $mysql['size'],
			'php_version'       => PHP_VERSION,
			'server_software'   => isset( $_SERVER['SERVER_SOFTWARE'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ), 0, 100 ) : '',
		) );
	}

	/* ------------------------------------------------------------------
	 * Extended metrics (all read from /proc or PHP/MySQL, no shell commands)
	 * ------------------------------------------------------------------ */

	private static function read_proc( $file ) {
		if ( ! @is_readable( $file ) ) {
			return '';
		}
		$c = @file_get_contents( $file );
		return is_string( $c ) ? $c : '';
	}

	/**
	 * CPU jiffies: [ total, idle ] from /proc/stat.
	 */
	public static function cpu_times() {
		$stat = self::read_proc( '/proc/stat' );
		if ( ! preg_match( '/^cpu\s+(.+)$/m', $stat, $m ) ) {
			return null;
		}
		$v = array_map( 'floatval', preg_split( '/\s+/', trim( $m[1] ) ) );
		if ( count( $v ) < 4 ) {
			return null;
		}
		$idle  = $v[3] + ( isset( $v[4] ) ? $v[4] : 0 ); // idle + iowait
		$total = array_sum( array_slice( $v, 0, 8 ) ); // exclude guest columns
		return array( $total, $idle );
	}

	/**
	 * CPU % since the previous call (stored in an option) – average over the interval.
	 */
	private function cpu_since_last() {
		$now = self::cpu_times();
		if ( ! $now ) {
			return null;
		}
		$prev = get_option( 'wpbl_cpu_prev' );
		update_option( 'wpbl_cpu_prev', $now, false );
		if ( ! is_array( $prev ) || $now[0] <= $prev[0] ) {
			return self::cpu_instant();
		}
		$dt = $now[0] - $prev[0];
		$di = $now[1] - $prev[1];
		return round( max( 0, min( 100, ( 1 - $di / $dt ) * 100 ) ), 1 );
	}

	/**
	 * Instant CPU % (two samples 250 ms apart).
	 */
	public static function cpu_instant() {
		$a = self::cpu_times();
		if ( ! $a ) {
			return null;
		}
		usleep( 250000 );
		$b = self::cpu_times();
		if ( ! $b || $b[0] <= $a[0] ) {
			return null;
		}
		return round( max( 0, min( 100, ( 1 - ( $b[1] - $a[1] ) / ( $b[0] - $a[0] ) ) * 100 ) ), 1 );
	}

	public static function net_totals() {
		$dev = self::read_proc( '/proc/net/dev' );
		if ( '' === $dev ) {
			return null;
		}
		$rx = 0;
		$tx = 0;
		foreach ( explode( "\n", $dev ) as $line ) {
			if ( ! preg_match( '/^\s*([^:\s]+):\s*(.*)$/', $line, $m ) || 'lo' === $m[1] ) {
				continue;
			}
			$f = preg_split( '/\s+/', trim( $m[2] ) );
			if ( count( $f ) >= 9 ) {
				$rx += (float) $f[0];
				$tx += (float) $f[8];
			}
		}
		return array( $rx, $tx, microtime( true ) );
	}

	private function net_rate() {
		$now = self::net_totals();
		if ( ! $now ) {
			return array( 0, 0 );
		}
		$prev = get_option( 'wpbl_net_prev' );
		update_option( 'wpbl_net_prev', $now, false );
		if ( ! is_array( $prev ) || $now[2] <= $prev[2] || $now[0] < $prev[0] ) {
			return array( 0, 0 );
		}
		$dt = $now[2] - $prev[2];
		return array( (int) max( 0, ( $now[0] - $prev[0] ) / $dt ), (int) max( 0, ( $now[1] - $prev[1] ) / $dt ) );
	}

	public static function mysql_status() {
		global $wpdb;
		$out  = array();
		$rows = $wpdb->get_results( "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Max_used_connections','Questions','Uptime','Slow_queries','Aborted_connects','Created_tmp_disk_tables','Innodb_buffer_pool_pages_total','Innodb_buffer_pool_pages_free','Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads','Connections')", ARRAY_N );
		foreach ( (array) $rows as $r ) {
			$out[ $r[0] ] = $r[1];
		}
		$vars = $wpdb->get_results( "SHOW VARIABLES WHERE Variable_name IN ('max_connections','innodb_buffer_pool_size','version','version_comment','wait_timeout','max_allowed_packet','innodb_page_size')", ARRAY_N );
		foreach ( (array) $vars as $r ) {
			$out[ $r[0] ] = $r[1];
		}
		return $out;
	}

	public static function opcache() {
		if ( ! function_exists( 'opcache_get_status' ) ) {
			return null;
		}
		$s = @opcache_get_status( false );
		if ( ! is_array( $s ) || empty( $s['opcache_enabled'] ) ) {
			return null;
		}
		$mem  = isset( $s['memory_usage'] ) ? $s['memory_usage'] : array();
		$st   = isset( $s['opcache_statistics'] ) ? $s['opcache_statistics'] : array();
		$used = (int) ( $mem['used_memory'] ?? 0 );
		$free = (int) ( $mem['free_memory'] ?? 0 );
		$wast = (int) ( $mem['wasted_memory'] ?? 0 );
		return array(
			'used'    => $used,
			'free'    => $free,
			'wasted'  => $wast,
			'total'   => $used + $free + $wast,
			'hit'     => isset( $st['opcache_hit_rate'] ) ? round( (float) $st['opcache_hit_rate'], 2 ) : null,
			'scripts' => (int) ( $st['num_cached_scripts'] ?? 0 ),
			'max_keys'=> (int) ( $st['max_cached_keys'] ?? 0 ),
			'restarts'=> (int) ( $st['oom_restarts'] ?? 0 ) + (int) ( $st['hash_restarts'] ?? 0 ),
		);
	}

	/**
	 * What this hosting lets us measure. Shared hostings often hide /proc, MySQL global status or OPcache:
	 * the UI shows "not available" for those instead of a misleading zero. Cached for 1 hour.
	 *
	 * @return array key => [ 'ok' => bool, 'why' => string ]
	 */
	public static function capabilities( $fresh = false ) {
		$c = $fresh ? false : get_transient( 'wpbl_caps' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$no  = function ( $why ) {
			return array( 'ok' => false, 'why' => $why );
		};
		$yes = array( 'ok' => true, 'why' => '' );
		$mi  = self::meminfo();
		$ms  = self::mysql_status();
		$la  = function_exists( 'sys_getloadavg' ) ? @sys_getloadavg() : false;
		$oc  = self::opcache();
		$cg  = '' !== self::read_proc( '/sys/fs/cgroup/memory.max' ) || '' !== self::read_proc( '/sys/fs/cgroup/memory/memory.limit_in_bytes' );
		$out = array(
			'memory'  => ! empty( $mi['MemTotal'] ) ? $yes : $no( __( 'El hosting no permite leer /proc/meminfo. Se usa la memoria de PHP como referencia.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'cpu'     => self::cpu_times() ? $yes : $no( __( 'El hosting no permite leer /proc/stat.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'load'    => is_array( $la ) && count( $la ) >= 3 ? $yes : $no( __( 'sys_getloadavg() está deshabilitada.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'disk'    => @disk_total_space( ABSPATH ) ? $yes : $no( __( 'disk_total_space() está deshabilitada o sin permisos.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'mysql'   => isset( $ms['Threads_connected'] ) ? $yes : $no( __( 'Tu usuario de MySQL no puede leer el estado global del servidor.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'innodb'  => ! empty( $ms['Innodb_buffer_pool_pages_total'] ) ? $yes : $no( __( 'Estadísticas de InnoDB no accesibles.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'opcache' => $oc ? $yes : $no( function_exists( 'opcache_get_status' ) ? __( 'OPcache desactivado o restringido (opcache.restrict_api).', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'OPcache no está instalado.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'net'     => null !== self::net_totals() ? $yes : $no( __( 'El hosting no permite leer /proc/net/dev.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'procs'   => self::procs_visible() > 1 ? $yes : $no( __( 'El hosting no deja ver los procesos del servidor.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'swap'    => ! empty( $mi['SwapTotal'] ) ? $yes : $no( empty( $mi ) ? __( 'El hosting no permite leer /proc/meminfo.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'El servidor no tiene swap.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'cgroup'  => $cg ? $yes : $no( __( 'No es un contenedor con límite de memoria propio.', 'bots-lab-pro-bot-traffic-analyzer' ) ),
		);
		set_transient( 'wpbl_caps', $out, HOUR_IN_SECONDS );
		return $out;
	}

	private static function procs_visible() {
		$n = 0;
		$d = @opendir( '/proc' );
		if ( ! $d ) {
			return 0;
		}
		while ( false !== ( $e = readdir( $d ) ) ) {
			if ( ctype_digit( $e ) && @is_readable( "/proc/{$e}/stat" ) && ++$n > 5 ) {
				break;
			}
		}
		closedir( $d );
		return $n;
	}

	/**
	 * Processes using the most CPU and memory, grouped by program (php-fpm, mysqld, nginx…).
	 * Read only from /proc (no shell). CPU % is measured over 400 ms.
	 *
	 * @return array|null null when the hosting hides processes.
	 */
	public static function top_processes() {
		if ( self::procs_visible() < 2 ) {
			return null;
		}
		$read = function () {
			$out = array();
			$d   = @opendir( '/proc' );
			if ( ! $d ) {
				return $out;
			}
			$n = 0;
			while ( false !== ( $e = readdir( $d ) ) && $n < 3000 ) {
				if ( ! ctype_digit( $e ) ) {
					continue;
				}
				++$n;
				$st = @file_get_contents( "/proc/{$e}/stat" );
				if ( ! $st || ! preg_match( '/^\d+ \((.*)\) \S+ (.+)$/s', $st, $m ) ) {
					continue;
				}
				$f          = preg_split( '/\s+/', trim( $m[2] ) );
				$out[ $e ]  = array(
					'name'  => substr( $m[1], 0, 32 ),
					'ticks' => (float) $f[11] + (float) $f[12], // utime + stime
					'rss'   => (float) $f[21] * 4096,          // pages
				);
			}
			closedir( $d );
			return $out;
		};
		$t0 = self::cpu_times();
		$a  = $read();
		usleep( 400000 );
		$b  = $read();
		$t1 = self::cpu_times();
		$cores = max( 1, (int) preg_match_all( '/^processor\s*:/mi', self::read_proc( '/proc/cpuinfo' ) ) );
		$total = $t0 && $t1 ? max( 1, $t1[0] - $t0[0] ) : 0; // jiffies of all cores
		$g     = array();
		foreach ( $b as $pid => $p ) {
			if ( $p['rss'] <= 0 ) {
				continue; // Kernel threads: no memory of their own, not a "service".
			}
			$k = preg_replace( '/[:\/].*$/', '', $p['name'] );
			if ( ! isset( $g[ $k ] ) ) {
				$g[ $k ] = array( 'name' => $k, 'procs' => 0, 'cpu' => 0.0, 'rss' => 0.0 );
			}
			$g[ $k ]['procs']++;
			$g[ $k ]['rss'] += $p['rss'];
			if ( $total && isset( $a[ $pid ] ) ) {
				// Share of the whole machine (all cores = 100%).
				$g[ $k ]['cpu'] += max( 0, $p['ticks'] - $a[ $pid ]['ticks'] ) / $total * 100;
			}
		}
		$g = array_values( $g );
		usort( $g, function ( $x, $y ) {
			return ( $y['cpu'] <=> $x['cpu'] ) ?: ( $y['rss'] <=> $x['rss'] );
		} );
		foreach ( $g as &$x ) {
			$x['cpu'] = round( $x['cpu'], 1 );
			$x['rss'] = (int) $x['rss'];
		}
		return array( 'list' => array_slice( $g, 0, 12 ), 'visible' => count( $b ), 'cores' => $cores, 'measured' => $total > 0 );
	}

	/**
	 * Queries running right now in MySQL (needs PROCESS privilege to see other users' queries).
	 */
	public static function mysql_running() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SHOW FULL PROCESSLIST', ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $r ) {
			if ( 'Sleep' === $r['Command'] || empty( $r['Info'] ) || false !== stripos( $r['Info'], 'PROCESSLIST' ) ) {
				continue;
			}
			$out[] = array( 'time' => (int) $r['Time'], 'db' => (string) $r['db'], 'state' => (string) $r['State'], 'sql' => substr( preg_replace( '/\s+/', ' ', $r['Info'] ), 0, 300 ) );
		}
		usort( $out, function ( $x, $y ) {
			return $y['time'] <=> $x['time'];
		} );
		return array_slice( $out, 0, 10 );
	}

	public static function meminfo() {
		$c   = self::read_proc( '/proc/meminfo' );
		$out = array();
		if ( '' !== $c && preg_match_all( '/^(\w+):\s+(\d+)\s*kB/m', $c, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$out[ $x[1] ] = (int) $x[2] * 1024;
			}
		}
		return $out;
	}

	private function get_extended() {
		$mi   = self::meminfo();
		$la   = self::read_proc( '/proc/loadavg' );
		$run  = 0;
		$tot  = 0;
		if ( preg_match( '~\s(\d+)/(\d+)\s~', $la, $m ) ) {
			$run = (int) $m[1];
			$tot = (int) $m[2];
		}
		$up = 0;
		$u  = self::read_proc( '/proc/uptime' );
		if ( '' !== $u ) {
			$up = (int) floatval( $u );
		}
		list( $rx, $tx ) = $this->net_rate();

		$ms  = self::mysql_status();
		$qps = 0;
		if ( isset( $ms['Questions'], $ms['Uptime'] ) ) {
			$prev = get_option( 'wpbl_mysql_prev' );
			$cur  = array( (float) $ms['Questions'], (float) $ms['Uptime'] );
			update_option( 'wpbl_mysql_prev', $cur, false );
			if ( is_array( $prev ) && $cur[1] > $prev[1] && $cur[0] >= $prev[0] ) {
				$qps = ( $cur[0] - $prev[0] ) / ( $cur[1] - $prev[1] );
			} elseif ( $cur[1] > 0 ) {
				$qps = $cur[0] / $cur[1];
			}
		}
		$oc = self::opcache();

		return array(
			'cpu_pct'        => $this->cpu_since_last(),
			'swap_total'     => (int) ( $mi['SwapTotal'] ?? 0 ),
			'swap_free'      => (int) ( $mi['SwapFree'] ?? 0 ),
			'mem_cached'     => (int) ( $mi['Cached'] ?? 0 ) + (int) ( $mi['Buffers'] ?? 0 ),
			'procs_running'  => $run,
			'procs_total'    => $tot,
			'uptime'         => $up,
			'net_rx_bps'     => $rx,
			'net_tx_bps'     => $tx,
			'mysql_max_conn' => (int) ( $ms['max_connections'] ?? 0 ),
			'mysql_max_used' => (int) ( $ms['Max_used_connections'] ?? 0 ),
			'mysql_running'  => (int) ( $ms['Threads_running'] ?? 0 ),
			'mysql_qps'      => round( $qps, 2 ),
			'opcache_used'   => $oc ? $oc['used'] + $oc['wasted'] : 0,
			'opcache_total'  => $oc ? $oc['total'] : 0,
			'opcache_hit'    => $oc ? $oc['hit'] : null,
		);
	}

	private function get_php_memory() {
		return array(
			'used'  => memory_get_usage( true ),
			'peak'  => memory_get_peak_usage( true ),
			'limit' => $this->parse_ini_bytes( ini_get( 'memory_limit' ) ),
		);
	}

	private function get_system_memory() {
		$total     = 0;
		$available = 0;

		if ( is_readable( '/proc/meminfo' ) ) {
			$content = @file_get_contents( '/proc/meminfo' );
			if ( $content ) {
				if ( preg_match( '/^MemTotal:\s+(\d+)\s+kB/mi', $content, $m ) ) {
					$total = (int) $m[1] * 1024;
				}
				if ( preg_match( '/^MemAvailable:\s+(\d+)\s+kB/mi', $content, $m ) ) {
					$available = (int) $m[1] * 1024;
				} else {
					$free = $buffers = $cached = 0;
					if ( preg_match( '/^MemFree:\s+(\d+)\s+kB/mi', $content, $m ) ) {
						$free = (int) $m[1] * 1024;
					}
					if ( preg_match( '/^Buffers:\s+(\d+)\s+kB/mi', $content, $m ) ) {
						$buffers = (int) $m[1] * 1024;
					}
					if ( preg_match( '/^Cached:\s+(\d+)\s+kB/mi', $content, $m ) ) {
						$cached = (int) $m[1] * 1024;
					}
					$available = $free + $buffers + $cached;
				}
			}
		}

		return array(
			'total'     => $total,
			'available' => $available,
		);
	}

	/**
	 * Container / cgroup memory limit and usage (v1 and v2).
	 */
	private function get_cgroup_memory() {
		$limit = 0;
		$usage = 0;

		$v2_max_paths = array(
			'/sys/fs/cgroup/memory.max',
			'/sys/fs/cgroup/user.slice/memory.max',
		);
		$v2_cur_paths = array(
			'/sys/fs/cgroup/memory.current',
			'/sys/fs/cgroup/user.slice/memory.current',
		);

		foreach ( $v2_max_paths as $path ) {
			if ( is_readable( $path ) ) {
				$raw = trim( (string) @file_get_contents( $path ) );
				if ( $raw !== '' && $raw !== 'max' && ctype_digit( $raw ) ) {
					$val = (int) $raw;
					if ( $val > 0 && $val < 1125899906842624 ) {
						$limit = $val;
						break;
					}
				}
			}
		}
		if ( $limit > 0 ) {
			foreach ( $v2_cur_paths as $path ) {
				if ( is_readable( $path ) ) {
					$raw = trim( (string) @file_get_contents( $path ) );
					if ( $raw !== '' && ctype_digit( $raw ) ) {
						$usage = (int) $raw;
						break;
					}
				}
			}
		}

		if ( $limit <= 0 ) {
			$v1_limit = '/sys/fs/cgroup/memory/memory.limit_in_bytes';
			$v1_usage = '/sys/fs/cgroup/memory/memory.usage_in_bytes';
			if ( is_readable( $v1_limit ) ) {
				$raw = trim( (string) @file_get_contents( $v1_limit ) );
				if ( $raw !== '' && ctype_digit( $raw ) ) {
					$val = (int) $raw;
					if ( $val > 0 && $val < 1125899906842624 ) {
						$limit = $val;
					}
				}
			}
			if ( $limit > 0 && is_readable( $v1_usage ) ) {
				$raw = trim( (string) @file_get_contents( $v1_usage ) );
				if ( $raw !== '' && ctype_digit( $raw ) ) {
					$usage = (int) $raw;
				}
			}
		}

		return array(
			'limit' => $limit,
			'usage' => $usage,
		);
	}

	private function parse_ini_bytes( $value ) {
		if ( ! $value || $value === '-1' ) {
			return 0;
		}
		$value = trim( $value );
		$last  = strtolower( substr( $value, -1 ) );
		$num   = (int) $value;
		switch ( $last ) {
			case 'g':
				$num *= 1024;
				// fall through
			case 'm':
				$num *= 1024;
				// fall through
			case 'k':
				$num *= 1024;
		}
		return $num;
	}

	private function get_load_average() {
		if ( function_exists( 'sys_getloadavg' ) ) {
			$load = @sys_getloadavg();
			if ( is_array( $load ) && count( $load ) >= 3 ) {
				return array(
					round( (float) $load[0], 2 ),
					round( (float) $load[1], 2 ),
					round( (float) $load[2], 2 ),
				);
			}
		}
		return array( 0, 0, 0 );
	}

	/**
	 * Detect CPU core count without executing any external process.
	 * Sources (in order): /proc/cpuinfo, Windows env, PHP fallback.
	 */
	private function get_cpu_count() {
		// Linux / most Unix: count processor entries in /proc/cpuinfo
		if ( is_readable( '/proc/cpuinfo' ) ) {
			$content = @file_get_contents( '/proc/cpuinfo' );
			if ( is_string( $content ) && $content !== '' ) {
				if ( preg_match_all( '/^processor\s*:/mi', $content, $m ) ) {
					$count = count( $m[0] );
					if ( $count > 0 ) {
						return $count;
					}
				}
			}
		}

		// Windows: environment variable set by the OS (no process spawn)
		if ( function_exists( 'getenv' ) ) {
			$n = getenv( 'NUMBER_OF_PROCESSORS' );
			if ( $n !== false && $n !== '' && is_numeric( $n ) ) {
				$count = (int) $n;
				if ( $count > 0 ) {
					return $count;
				}
			}
		}

		return 1;
	}

	private function get_disk_space() {
		$path  = ABSPATH;
		$free  = @disk_free_space( $path );
		$total = @disk_total_space( $path );
		return array(
			'free'  => $free ? (int) $free : 0,
			'total' => $total ? (int) $total : 0,
		);
	}

	private function get_mysql_stats() {
		global $wpdb;
		$connections = 0;
		$size        = 0;

		$row = $wpdb->get_row( "SHOW STATUS LIKE 'Threads_connected'" );
		if ( $row && isset( $row->Value ) ) {
			$connections = (int) $row->Value;
		}

		$result = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(data_length + index_length)
				FROM information_schema.TABLES
				WHERE table_schema = %s",
				DB_NAME
			)
		);
		if ( $result ) {
			$size = (int) $result;
		}

		return array(
			'connections' => $connections,
			'size'        => $size,
		);
	}

	/**
	 * Best available memory % for status/alerts.
	 * Priority: cgroup → system RAM → PHP process.
	 *
	 * @param array|object $metrics
	 * @return array{pct: float, source: string, label: string}
	 */
	public static function best_memory_pct( $metrics ) {
		$m = is_object( $metrics ) ? (array) $metrics : $metrics;

		if ( ! empty( $m['cgroup_mem_limit'] ) && $m['cgroup_mem_limit'] > 0 ) {
			$usage = isset( $m['cgroup_mem_usage'] ) ? (float) $m['cgroup_mem_usage'] : 0;
			$pct   = ( $usage / $m['cgroup_mem_limit'] ) * 100;
			return array(
				'pct'    => $pct,
				'source' => 'cgroup',
				'label'  => __( 'RAM del contenedor', 'bots-lab-pro-bot-traffic-analyzer' ),
			);
		}
		if ( ! empty( $m['sys_mem_total'] ) && $m['sys_mem_total'] > 0 ) {
			$used = $m['sys_mem_total'] - ( isset( $m['sys_mem_available'] ) ? $m['sys_mem_available'] : 0 );
			$pct  = ( $used / $m['sys_mem_total'] ) * 100;
			return array(
				'pct'    => $pct,
				'source' => 'system',
				'label'  => __( 'RAM del sistema', 'bots-lab-pro-bot-traffic-analyzer' ),
			);
		}
		if ( ! empty( $m['memory_limit'] ) && $m['memory_limit'] > 0 ) {
			$pct = ( $m['memory_used'] / $m['memory_limit'] ) * 100;
			return array(
				'pct'    => $pct,
				'source' => 'php',
				'label'  => __( 'Memoria PHP', 'bots-lab-pro-bot-traffic-analyzer' ),
			);
		}
		return array(
			'pct'    => 0,
			'source' => 'none',
			'label'  => __( 'Memoria', 'bots-lab-pro-bot-traffic-analyzer' ),
		);
	}

	private function evaluate_thresholds( array $metrics ) {
		$settings = get_option( 'wpbl_settings', array() );
		$t        = WPBL_Server_View::thresholds( $settings );
		foreach ( WPBL_Server_View::resource_values( (object) $metrics ) as $k => $c ) {
			if ( null === $c[0] || empty( $t[ $k . '_on' ] ) ) {
				continue; // Not available on this hosting, or alerts for it switched off.
			}
			$this->check_metric( $k, $c[0], (float) $t[ $k . '_warning' ], (float) $t[ $k . '_critical' ], $c[2] );
		}
	}

	private function check_metric( $type, $value, $warning, $critical, $message ) {
		$level = null;
		if ( $value >= $critical ) {
			$level = 'critical';
		} elseif ( $value >= $warning ) {
			$level = 'warning';
		}
		if ( ! $level ) {
			return;
		}

		global $wpdb;
		$table = $this->db->get_table_alerts();
		$since = WPBL_Database::minutes_ago( 15 );

		$recent = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i
				WHERE type = %s AND level = %s
				AND created_at > %s
				LIMIT 1', $table, $type, $level, $since )
		);

		if ( $recent ) {
			return;
		}

		$alert_id = $this->db->insert_alert( $level, $type, $message, $value );

		// The alert stays recorded and visible in Server → Alerts. Email notices are part of Bots Lab Pro.
	}

	public function get_current_snapshot() {
		return $this->gather_metrics();
	}
}
