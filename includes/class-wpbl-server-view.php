<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Data builders for the Server section: live snapshot, history with stats & forecasts,
 * environment details and recommendations.
 */
class WPBL_Server_View {

	/** Resources with configurable alerts: key => [ default warning, default critical, unit ]. */
	public static function resource_defs() {
		return array(
			'memory' => array( 75, 90, '%' ),
			'cpu'    => array( 85, 95, '%' ),
			'load'   => array( 2.0, 4.0, '' ),
			'disk'   => array( 80, 92, '%' ),
			'mysql'  => array( 75, 90, '%' ),
			'swap'   => array( 50, 80, '%' ),
		);
	}

	public static function thresholds( $settings ) {
		$t   = isset( $settings['thresholds'] ) && is_array( $settings['thresholds'] ) ? $settings['thresholds'] : array();
		$def = array();
		foreach ( self::resource_defs() as $k => $d ) {
			$def[ $k . '_warning' ]  = $d[0];
			$def[ $k . '_critical' ] = $d[1];
			$def[ $k . '_on' ]       = 1;
		}
		return wp_parse_args( $t, $def );
	}

	/**
	 * Current value of every alert resource. null = this hosting does not expose it (never treated as 0).
	 *
	 * @return array key => [ value|null, label, message ]
	 */
	public static function resource_values( $m ) {
		$mem   = WPBL_Collector::best_memory_pct( $m );
		$cores = max( 1, (int) $m->cpu_count );
		$disk  = $m->disk_total > 0 ? ( ( $m->disk_total - $m->disk_free ) / $m->disk_total ) * 100 : null;
		$load  = null !== $m->load_1 && ( (float) $m->load_1 > 0 || WPBL_Collector::capabilities()['load']['ok'] ) ? (float) $m->load_1 / $cores : null;
		$cpu   = null !== $m->cpu_pct ? (float) $m->cpu_pct : null;
		$myc   = (int) $m->mysql_max_conn > 0 ? (int) $m->mysql_connections / (int) $m->mysql_max_conn * 100 : null;
		$swap  = (int) $m->swap_total > 0 ? ( (int) $m->swap_total - (int) $m->swap_free ) / (int) $m->swap_total * 100 : null;
		return array(
			/* translators: 1: memory label, 2: percent */
			'memory' => array( $mem['pct'], __( 'Memoria', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%1$s al %2$.1f%%', 'bots-lab-pro-bot-traffic-analyzer' ), $mem['label'], $mem['pct'] ) ),
			/* translators: %s: percent */
			'cpu'    => array( $cpu, __( 'CPU', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'CPU al %s%%', 'bots-lab-pro-bot-traffic-analyzer' ), number_format_i18n( (float) $cpu, 1 ) ) ),
			/* translators: 1: load, 2: per core, 3: cores */
			'load'   => array( $load, __( 'Carga por núcleo', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Carga media (1 min) de %1$.2f (%2$.2f por núcleo, %3$d núcleos)', 'bots-lab-pro-bot-traffic-analyzer' ), (float) $m->load_1, (float) $load, $cores ) ),
			/* translators: %s: percent */
			'disk'   => array( $disk, __( 'Disco', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Disco al %s%%', 'bots-lab-pro-bot-traffic-analyzer' ), number_format_i18n( (float) $disk, 1 ) ) ),
			/* translators: 1: open connections, 2: max */
			'mysql'  => array( $myc, __( 'Conexiones MySQL', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Conexiones MySQL: %1$d de %2$d', 'bots-lab-pro-bot-traffic-analyzer' ), (int) $m->mysql_connections, (int) $m->mysql_max_conn ) ),
			/* translators: %s: percent */
			'swap'   => array( $swap, __( 'Swap', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Swap al %s%%', 'bots-lab-pro-bot-traffic-analyzer' ), number_format_i18n( (float) $swap, 1 ) ) ),
		);
	}

	public static function status( $m, $settings ) {
		if ( ! $m ) {
			return array( 'level' => 'unknown', 'label' => __( 'Sin datos todavía', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$t      = self::thresholds( $settings );
		$issues = array();
		$level  = 'ok';
		foreach ( self::resource_values( $m ) as $k => $c ) {
			if ( null === $c[0] || empty( $t[ $k . '_on' ] ) ) {
				continue;
			}
			if ( $c[0] >= $t[ $k . '_critical' ] ) {
				$level    = 'critical';
				$issues[] = array( $k, 'critical', $c[1] );
			} elseif ( $c[0] >= $t[ $k . '_warning' ] ) {
				if ( 'critical' !== $level ) {
					$level = 'warning';
				}
				$issues[] = array( $k, 'warning', $c[1] );
			}
		}
		$labels = array(
			'ok'       => __( 'Saludable', 'bots-lab-pro-bot-traffic-analyzer' ),
			'warning'  => __( 'Atención', 'bots-lab-pro-bot-traffic-analyzer' ),
			'critical' => __( 'Crítico', 'bots-lab-pro-bot-traffic-analyzer' ),
		);
		return array( 'level' => $level, 'label' => $labels[ $level ], 'issues' => $issues );
	}

	/**
	 * Everything "used vs available" for the live view.
	 */
	public static function snapshot( $m, $settings ) {
		$live_cpu = WPBL_Collector::cpu_instant();
		$mi       = WPBL_Collector::meminfo();
		$oc       = WPBL_Collector::opcache();
		$out      = array(
			'status'     => self::status( $m, $settings ),
			'thresholds' => self::thresholds( $settings ),
			'collected'  => $m ? $m->collected_at : null,
			'interval'   => (int) ( $settings['collection_interval'] ?? 3 ),
			'now'        => current_time( 'mysql' ),
		);
		if ( ! $m ) {
			return $out;
		}
		$mem = WPBL_Collector::best_memory_pct( $m );

		$sys_total = (int) ( $mi['MemTotal'] ?? $m->sys_mem_total );
		$sys_avail = (int) ( $mi['MemAvailable'] ?? $m->sys_mem_available );
		$cached    = (int) ( $mi['Cached'] ?? 0 ) + (int) ( $mi['Buffers'] ?? 0 );
		$sw_total  = (int) ( $mi['SwapTotal'] ?? $m->swap_total );
		$sw_free   = (int) ( $mi['SwapFree'] ?? $m->swap_free );

		$primary_total = 0;
		$primary_used  = 0;
		if ( 'cgroup' === $mem['source'] ) {
			$primary_total = (int) $m->cgroup_mem_limit;
			$primary_used  = (int) $m->cgroup_mem_usage;
		} elseif ( 'system' === $mem['source'] ) {
			$primary_total = $sys_total;
			$primary_used  = $sys_total - $sys_avail;
		} elseif ( 'php' === $mem['source'] ) {
			$primary_total = (int) $m->memory_limit;
			$primary_used  = (int) $m->memory_used;
		}

		$out['memory'] = array(
			'source'   => $mem['source'],
			'label'    => $mem['label'],
			'pct'      => round( $primary_total ? $primary_used / $primary_total * 100 : $mem['pct'], 1 ),
			'used'     => $primary_used,
			'total'    => $primary_total,
			'free'     => max( 0, $primary_total - $primary_used ),
			'system'   => array( 'total' => $sys_total, 'available' => $sys_avail, 'used' => max( 0, $sys_total - $sys_avail ), 'cached' => $cached, 'free' => (int) ( $mi['MemFree'] ?? 0 ) ),
			'swap'     => array( 'total' => $sw_total, 'free' => $sw_free, 'used' => max( 0, $sw_total - $sw_free ) ),
			'cgroup'   => array( 'limit' => (int) $m->cgroup_mem_limit, 'usage' => (int) $m->cgroup_mem_usage ),
			'php'      => array( 'used' => (int) $m->memory_used, 'peak' => (int) $m->memory_peak, 'limit' => (int) $m->memory_limit, 'wp_limit' => self::to_bytes( defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '' ), 'wp_max' => self::to_bytes( defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : '' ) ),
		);

		$cores        = max( 1, (int) $m->cpu_count );
		$out['cpu']   = array(
			'pct'       => null !== $live_cpu ? $live_cpu : ( null !== $m->cpu_pct ? (float) $m->cpu_pct : null ),
			'avg_pct'   => null !== $m->cpu_pct ? (float) $m->cpu_pct : null,
			'cores'     => $cores,
			'load'      => array( (float) $m->load_1, (float) $m->load_5, (float) $m->load_15 ),
			'per_core'  => round( (float) $m->load_1 / $cores, 2 ),
			'procs'     => array( (int) $m->procs_running, (int) $m->procs_total ),
			'uptime'    => (int) $m->uptime,
			'model'     => self::cpu_model(),
		);

		$disk_total  = (int) $m->disk_total;
		$disk_free   = (int) $m->disk_free;
		$out['disk'] = array(
			'total' => $disk_total,
			'free'  => $disk_free,
			'used'  => max( 0, $disk_total - $disk_free ),
			'pct'   => $disk_total ? round( ( $disk_total - $disk_free ) / $disk_total * 100, 1 ) : null,
			'path'  => ABSPATH,
		);

		$ms           = WPBL_Collector::mysql_status();
		$bp_total     = (int) ( $ms['Innodb_buffer_pool_pages_total'] ?? 0 );
		$bp_free      = (int) ( $ms['Innodb_buffer_pool_pages_free'] ?? 0 );
		$page         = (int) ( $ms['innodb_page_size'] ?? 16384 );
		$rr           = (float) ( $ms['Innodb_buffer_pool_read_requests'] ?? 0 );
		$rd           = (float) ( $ms['Innodb_buffer_pool_reads'] ?? 0 );
		$out['mysql'] = array(
			'connections' => (int) ( $ms['Threads_connected'] ?? $m->mysql_connections ),
			'max'         => (int) ( $ms['max_connections'] ?? $m->mysql_max_conn ),
			'max_used'    => (int) ( $ms['Max_used_connections'] ?? $m->mysql_max_used ),
			'running'     => (int) ( $ms['Threads_running'] ?? 0 ),
			'qps'         => (float) $m->mysql_qps,
			'size'        => (int) $m->mysql_size,
			'slow'        => (int) ( $ms['Slow_queries'] ?? 0 ),
			'uptime'      => (int) ( $ms['Uptime'] ?? 0 ),
			'version'     => trim( ( $ms['version'] ?? '' ) . ' ' . ( $ms['version_comment'] ?? '' ) ),
			'pool_total'  => $bp_total * $page,
			'pool_used'   => max( 0, $bp_total - $bp_free ) * $page,
			'pool_hit'    => $rr > 0 ? round( ( 1 - $rd / $rr ) * 100, 2 ) : null,
			'tmp_disk'    => (int) ( $ms['Created_tmp_disk_tables'] ?? 0 ),
			'aborted'     => (int) ( $ms['Aborted_connects'] ?? 0 ),
		);

		$caps = WPBL_Collector::capabilities();
		if ( ! $caps['mysql']['ok'] ) {
			foreach ( array( 'connections', 'max', 'max_used', 'running', 'slow', 'uptime', 'tmp_disk', 'aborted' ) as $k ) {
				if ( empty( $out['mysql'][ $k ] ) ) {
					$out['mysql'][ $k ] = null;
				}
			}
			if ( ! $out['mysql']['qps'] ) {
				$out['mysql']['qps'] = null;
			}
		}
		if ( ! $caps['innodb']['ok'] ) {
			$out['mysql']['pool_total'] = null;
			$out['mysql']['pool_used']  = null;
		}
		if ( ! $caps['load']['ok'] ) {
			$out['cpu']['load']     = array( null, null, null );
			$out['cpu']['per_core'] = null;
		}
		if ( ! $caps['procs']['ok'] && ! $m->procs_total ) {
			$out['cpu']['procs'] = array( null, null );
		}
		$out['opcache'] = $oc;
		$out['net']     = $caps['net']['ok'] ? array( 'rx' => (int) $m->net_rx_bps, 'tx' => (int) $m->net_tx_bps ) : array( 'rx' => null, 'tx' => null );
		$out['avail']   = $caps;
		$out['php']     = array(
			'version'  => PHP_VERSION,
			'sapi'     => PHP_SAPI,
			'max_exec' => (int) ini_get( 'max_execution_time' ),
		);
		$out['meta'] = array(
			'server' => $m->server_software,
			'php'    => $m->php_version,
		);
		return $out;
	}

	private static function cpu_model() {
		$c = @is_readable( '/proc/cpuinfo' ) ? (string) @file_get_contents( '/proc/cpuinfo' ) : '';
		if ( preg_match( '/^model name\s*:\s*(.+)$/m', $c, $m ) ) {
			return trim( preg_replace( '/\s+/', ' ', $m[1] ) );
		}
		return '';
	}

	public static function to_bytes( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v || '-1' === $v ) {
			return 0;
		}
		$n = (float) $v;
		switch ( strtolower( substr( $v, -1 ) ) ) {
			case 'g':
				$n *= 1024;
				// no break
			case 'm':
				$n *= 1024;
				// no break
			case 'k':
				$n *= 1024;
		}
		return (int) $n;
	}

	private static function point( $r ) {
		$mem = WPBL_Collector::best_memory_pct( $r );
		if ( 'cgroup' === $mem['source'] ) {
			$mu = (int) $r->cgroup_mem_usage;
			$mt = (int) $r->cgroup_mem_limit;
		} elseif ( 'system' === $mem['source'] ) {
			$mu = (int) $r->sys_mem_total - (int) $r->sys_mem_available;
			$mt = (int) $r->sys_mem_total;
		} else {
			$mu = (int) $r->memory_used;
			$mt = (int) $r->memory_limit;
		}
		$cores = max( 1, (int) $r->cpu_count );
		return array(
			't'          => strtotime( $r->collected_at ), // local wall-clock as pseudo-UTC epoch
			'mem_pct'    => round( $mem['pct'], 2 ),
			'mem_used'   => $mu,
			'mem_total'  => $mt,
			'php_pct'    => $r->memory_limit > 0 ? round( $r->memory_used / $r->memory_limit * 100, 2 ) : 0,
			'cpu_pct'    => isset( $r->cpu_pct ) && null !== $r->cpu_pct ? (float) $r->cpu_pct : null,
			'load'       => (float) $r->load_1,
			'load_core'  => round( (float) $r->load_1 / $cores, 3 ),
			'disk_pct'   => $r->disk_total > 0 ? round( ( $r->disk_total - $r->disk_free ) / $r->disk_total * 100, 2 ) : 0,
			'disk_used'  => max( 0, (int) $r->disk_total - (int) $r->disk_free ),
			'swap_pct'   => ! empty( $r->swap_total ) ? round( ( $r->swap_total - $r->swap_free ) / $r->swap_total * 100, 2 ) : 0,
			'mysql_conn' => (int) $r->mysql_connections,
			'mysql_max'  => (int) ( $r->mysql_max_conn ?? 0 ),
			'mysql_qps'  => (float) ( $r->mysql_qps ?? 0 ),
			'net_rx'     => (int) ( $r->net_rx_bps ?? 0 ),
			'net_tx'     => (int) ( $r->net_tx_bps ?? 0 ),
			'opcache_pct'=> ! empty( $r->opcache_total ) ? round( $r->opcache_used / $r->opcache_total * 100, 2 ) : null,
		);
	}

	/**
	 * This period vs the previous one of the same length (averages and peaks).
	 */
	public static function compare( WPBL_Database $db, $days ) {
		$rows = $db->get_metrics( max( 1, (int) ceil( 2 * $days ) ), 40000 );
		$now  = strtotime( current_time( 'mysql' ) );
		$cut  = $now - (int) ( $days * DAY_IN_SECONDS );
		$from = $now - (int) ( 2 * $days * DAY_IN_SECONDS );
		$cur  = array();
		$prev = array();
		foreach ( $rows as $r ) {
			$t = strtotime( $r->collected_at );
			if ( $t >= $cut ) {
				$cur[] = self::point( $r );
			} elseif ( $t >= $from ) {
				$prev[] = self::point( $r );
			}
		}
		$agg = function ( $pts, $k ) {
			$v = array_values( array_filter( array_column( $pts, $k ), function ( $x ) {
				return null !== $x;
			} ) );
			return $v ? array( 'avg' => round( array_sum( $v ) / count( $v ), 3 ), 'max' => max( $v ) ) : null;
		};
		$out = array();
		foreach ( array( 'mem_pct', 'cpu_pct', 'load_core', 'disk_pct', 'mysql_conn', 'mysql_qps', 'swap_pct', 'net_rx', 'net_tx' ) as $k ) {
			$out[ $k ] = array( 'cur' => $agg( $cur, $k ), 'prev' => $agg( $prev, $k ) );
		}
		return array( 'metrics' => $out, 'samples' => array( count( $cur ), count( $prev ) ) );
	}

	/**
	 * History series (downsampled), stats, peaks and forecasts.
	 */
	public static function history( WPBL_Database $db, $days ) {
		$rows = $db->get_metrics( max( 1, (int) ceil( $days ) ), 20000 );
		if ( $days < 1 ) {
			$cut  = strtotime( current_time( 'mysql' ) ) - (int) ( $days * DAY_IN_SECONDS );
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $cut ) {
				return strtotime( $r->collected_at ) >= $cut;
			} ) );
		}
		$keys = array( 'mem_pct', 'mem_used', 'mem_total', 'php_pct', 'cpu_pct', 'load', 'load_core', 'disk_pct', 'disk_used', 'swap_pct', 'mysql_conn', 'mysql_max', 'mysql_qps', 'net_rx', 'net_tx', 'opcache_pct' );
		$pts  = array();
		foreach ( $rows as $r ) {
			$pts[] = self::point( $r );
		}

		// Stats on full resolution.
		$stats = array();
		foreach ( array( 'mem_pct', 'cpu_pct', 'load', 'load_core', 'disk_pct', 'mysql_conn', 'mysql_qps', 'swap_pct', 'net_rx', 'net_tx', 'php_pct' ) as $k ) {
			$vals = array();
			$peak = null;
			foreach ( $pts as $p ) {
				if ( null === $p[ $k ] ) {
					continue;
				}
				$vals[] = $p[ $k ];
				if ( null === $peak || $p[ $k ] > $peak[1] ) {
					$peak = array( $p['t'], $p[ $k ] );
				}
			}
			if ( ! $vals ) {
				$stats[ $k ] = null;
				continue;
			}
			sort( $vals );
			$n           = count( $vals );
			$stats[ $k ] = array(
				'min'  => $vals[0],
				'max'  => $vals[ $n - 1 ],
				'avg'  => round( array_sum( $vals ) / $n, 3 ),
				'p95'  => $vals[ (int) floor( 0.95 * ( $n - 1 ) ) ],
				'peak' => $peak ? $peak[0] : null,
			);
		}

		// Hour-of-day profile (average memory / cpu / load).
		$profile = array();
		for ( $h = 0; $h < 24; $h++ ) {
			$profile[ $h ] = array( 'n' => 0, 'mem' => 0, 'cpu' => 0, 'cpu_n' => 0, 'load' => 0 );
		}
		foreach ( $pts as $p ) {
			$h = (int) gmdate( 'G', $p['t'] );
			$profile[ $h ]['n']++;
			$profile[ $h ]['mem']  += $p['mem_pct'];
			$profile[ $h ]['load'] += $p['load_core'];
			if ( null !== $p['cpu_pct'] ) {
				$profile[ $h ]['cpu'] += $p['cpu_pct'];
				$profile[ $h ]['cpu_n']++;
			}
		}
		$prof = array( 'mem' => array(), 'cpu' => array(), 'load' => array() );
		foreach ( $profile as $h => $p ) {
			$prof['mem'][]  = $p['n'] ? round( $p['mem'] / $p['n'], 1 ) : 0;
			$prof['load'][] = $p['n'] ? round( $p['load'] / $p['n'], 2 ) : 0;
			$prof['cpu'][]  = $p['cpu_n'] ? round( $p['cpu'] / $p['cpu_n'], 1 ) : 0;
		}

		// Forecasts (least squares).
		$forecast = array(
			'disk' => self::forecast( $pts, 'disk_used', end( $pts ) ? self::last_total_disk( $rows ) : 0 ),
			'mem'  => self::trend( $pts, 'mem_pct' ),
		);

		// Downsample to ≤ 500 points for the browser.
		$series = self::downsample( $pts, 500, $keys );

		return array(
			'series'   => $series,
			'stats'    => $stats,
			'profile'  => $prof,
			'forecast' => $forecast,
			'samples'  => count( $pts ),
			'tz_offset'=> 0,
		);
	}

	private static function last_total_disk( $rows ) {
		$last = end( $rows );
		return $last ? (int) $last->disk_total : 0;
	}

	private static function regression( $pts, $key ) {
		$n = 0;
		$sx = $sy = $sxx = $sxy = 0;
		foreach ( $pts as $p ) {
			if ( null === $p[ $key ] ) {
				continue;
			}
			$x    = $p['t'] / DAY_IN_SECONDS;
			$y    = (float) $p[ $key ];
			$sx  += $x;
			$sy  += $y;
			$sxx += $x * $x;
			$sxy += $x * $y;
			$n++;
		}
		if ( $n < 10 ) {
			return null;
		}
		$den = ( $n * $sxx - $sx * $sx );
		if ( abs( $den ) < 1e-9 ) {
			return null;
		}
		$slope = ( $n * $sxy - $sx * $sy ) / $den;
		return array( 'slope' => $slope, 'n' => $n );
	}

	private static function forecast( $pts, $key, $total ) {
		$r = self::regression( $pts, $key );
		if ( ! $r || ! $total ) {
			return null;
		}
		$last  = end( $pts );
		$used  = (float) $last[ $key ];
		$days  = null;
		if ( $r['slope'] > 0 ) {
			$days = (int) floor( ( $total - $used ) / $r['slope'] );
		}
		$span = ( $last['t'] - $pts[0]['t'] ) / DAY_IN_SECONDS;
		return array( 'per_day' => (int) round( $r['slope'] ), 'days_to_full' => $days, 'span_days' => round( $span, 1 ) );
	}

	private static function trend( $pts, $key ) {
		$r = self::regression( $pts, $key );
		return $r ? array( 'per_day' => round( $r['slope'], 3 ) ) : null;
	}

	private static function downsample( array $pts, $max, array $keys ) {
		$n   = count( $pts );
		$out = array( 't' => array() );
		foreach ( $keys as $k ) {
			$out[ $k ] = array();
		}
		if ( ! $n ) {
			return $out;
		}
		$size = max( 1, (int) ceil( $n / $max ) );
		for ( $i = 0; $i < $n; $i += $size ) {
			$chunk       = array_slice( $pts, $i, $size );
			$out['t'][]  = $chunk[ count( $chunk ) - 1 ]['t'];
			foreach ( $keys as $k ) {
				$vals = array_filter( array_column( $chunk, $k ), function ( $v ) {
					return null !== $v;
				} );
				if ( ! $vals ) {
					$out[ $k ][] = null;
					continue;
				}
				// Keep peaks visible: use max for usage metrics, average otherwise.
				$out[ $k ][] = in_array( $k, array( 'mem_total', 'mysql_max' ), true ) ? max( $vals ) : round( array_sum( $vals ) / count( $vals ), 3 );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Environment details (cached – some queries are heavy)
	 * ------------------------------------------------------------------ */

	public static function details( $fresh = false ) {
		$cached = get_transient( 'wpbl_server_details' );
		if ( ! $fresh && is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;

		// Database tables.
		$tables = $wpdb->get_results( $wpdb->prepare(
			'SELECT TABLE_NAME name, ENGINE engine, TABLE_ROWS rows_n, DATA_LENGTH data, INDEX_LENGTH idx, DATA_FREE free FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC',
			DB_NAME
		), ARRAY_A );
		$db_total = 0;
		$db_free  = 0;
		foreach ( (array) $tables as $t ) {
			$db_total += (int) $t['data'] + (int) $t['idx'];
			$db_free  += (int) $t['free'];
		}

		$autoload = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(option_value)) FROM %i WHERE autoload IN ('yes','on','auto-on','auto')", $wpdb->options ) );
		$auto_top = $wpdb->get_results( $wpdb->prepare( "SELECT option_name name, LENGTH(option_value) size FROM %i WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY size DESC LIMIT 10", $wpdb->options ), ARRAY_A );
		$transients = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND option_name NOT LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_transient_timeout_' ) . '%' ) );
		$expired    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND option_value < %d', $wpdb->options, $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
		$revisions  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'revision'", $wpdb->posts ) );
		$autodrafts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_status = 'auto-draft'", $wpdb->posts ) );
		$trash      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_status = 'trash'", $wpdb->posts ) );
		$spam       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE comment_approved = 'spam'", $wpdb->comments ) );
		$orphan_meta = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i pm LEFT JOIN %i p ON p.ID = pm.post_id WHERE p.ID IS NULL', $wpdb->postmeta, $wpdb->posts ) );

		// Cron.
		$cron     = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$events   = 0;
		$overdue  = 0;
		$hooks    = array();
		foreach ( (array) $cron as $ts => $list ) {
			foreach ( (array) $list as $hook => $evs ) {
				$events += count( $evs );
				if ( $ts < time() - 600 ) {
					$overdue += count( $evs );
				}
				$hooks[ $hook ] = ( $hooks[ $hook ] ?? 0 ) + count( $evs );
			}
		}

		// Uploads size (time-boxed).
		$up    = wp_upload_dir( null, false );
		$usize = self::dir_size( $up['basedir'], 4.0 );

		$active = (array) get_option( 'active_plugins', array() );
		$theme  = wp_get_theme();
		$exts   = array();
		foreach ( array( 'curl', 'gd', 'imagick', 'intl', 'mbstring', 'zip', 'redis', 'memcached', 'apcu', 'opcache', 'sodium', 'exif', 'xml', 'mysqli', 'igbinary' ) as $e ) {
			$exts[ $e ] = extension_loaded( 'opcache' === $e ? 'Zend OPcache' : $e );
		}
		$oc = WPBL_Collector::opcache();

		$d = array(
			'php' => array(
				'version'          => PHP_VERSION,
				'sapi'             => PHP_SAPI,
				'memory_limit'     => ini_get( 'memory_limit' ),
				'max_execution'    => (int) ini_get( 'max_execution_time' ),
				'max_input_time'   => (int) ini_get( 'max_input_time' ),
				'max_input_vars'   => (int) ini_get( 'max_input_vars' ),
				'upload_max'       => ini_get( 'upload_max_filesize' ),
				'post_max'         => ini_get( 'post_max_size' ),
				'display_errors'   => (bool) ini_get( 'display_errors' ),
				'disabled_funcs'   => count( array_filter( explode( ',', (string) ini_get( 'disable_functions' ) ) ) ),
				'extensions'       => $exts,
				'opcache'          => $oc,
				'os'               => PHP_OS_FAMILY . ' ' . php_uname( 'r' ),
				'arch'             => php_uname( 'm' ),
			),
			'wp' => array(
				'version'       => get_bloginfo( 'version' ),
				'multisite'     => is_multisite(),
				'plugins'       => count( $active ),
				'theme'         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'debug'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'debug_log'     => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
				'wp_memory'     => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
				'wp_max_memory' => defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : '',
				'object_cache'  => wp_using_ext_object_cache(),
				'page_cache'    => defined( 'WP_CACHE' ) && WP_CACHE,
				'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'autoload'      => $autoload,
				'autoload_top'  => $auto_top,
				'transients'    => $transients,
				'expired'       => $expired,
				'revisions'     => $revisions,
				'autodrafts'    => $autodrafts,
				'trash'         => $trash,
				'spam'          => $spam,
				'orphan_meta'   => $orphan_meta,
				'cron_events'   => $events,
				'cron_overdue'  => $overdue,
				'cron_hooks'    => count( $hooks ),
				'uploads_size'  => $usize['size'],
				'uploads_files' => $usize['files'],
				'uploads_partial' => $usize['partial'],
				'timezone'      => wp_timezone_string(),
				'https'         => is_ssl(),
				'users'         => (int) ( count_users()['total_users'] ?? 0 ),
			),
			'db' => array(
				'tables'      => array_slice( (array) $tables, 0, 25 ),
				'table_count' => count( (array) $tables ),
				'total'       => $db_total,
				'overhead'    => $db_free,
				'prefix'      => $wpdb->prefix,
				'name'        => DB_NAME,
				'charset'     => $wpdb->charset,
			),
			'server' => array(
				'software' => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
				'protocol' => isset( $_SERVER['SERVER_PROTOCOL'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_PROTOCOL'] ) ) : '',
				'hostname' => function_exists( 'gethostname' ) ? (string) @gethostname() : '',
				'ip'       => isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '',
			),
			'generated' => time(),
		);
		$d['tips'] = self::tips( $d );
		set_transient( 'wpbl_server_details', $d, 10 * MINUTE_IN_SECONDS );
		return $d;
	}

	private static function dir_size( $dir, $budget ) {
		$t0    = microtime( true );
		$size  = 0;
		$files = 0;
		$partial = false;
		if ( ! is_dir( $dir ) ) {
			return array( 'size' => 0, 'files' => 0, 'partial' => false );
		}
		try {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() ) {
					$size += $f->getSize();
					$files++;
				}
				if ( 0 === ( $files % 500 ) && microtime( true ) - $t0 > $budget ) {
					$partial = true;
					break;
				}
			}
		} catch ( Exception $e ) {
			$partial = true;
		}
		return array( 'size' => $size, 'files' => $files, 'partial' => $partial );
	}

	private static function tips( $d ) {
		$tips = array();
		$add  = function ( $level, $title, $text ) use ( &$tips ) {
			$tips[] = array( 'level' => $level, 'title' => $title, 'text' => $text );
		};
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'warning', __( 'PHP desactualizado', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Usas PHP %s. PHP 8.2+ es bastante más rápido y sigue recibiendo parches de seguridad.', 'bots-lab-pro-bot-traffic-analyzer' ), PHP_VERSION ) );
		}
		if ( empty( $d['php']['opcache'] ) ) {
			$add( 'critical', __( 'OPcache desactivado', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Activar OPcache suele reducir el uso de CPU de PHP a la mitad. Pídeselo a tu hosting.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( $d['php']['opcache']['total'] > 0 && $d['php']['opcache']['free'] / $d['php']['opcache']['total'] < 0.1 ) {
			$add( 'warning', __( 'OPcache casi lleno', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Sube opcache.memory_consumption para evitar reinicios de caché.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( ! $d['wp']['object_cache'] ) {
			$add( 'info', __( 'Sin caché de objetos persistente', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Redis o Memcached reducen mucho las consultas a MySQL en webs con tráfico o WooCommerce.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( $d['wp']['autoload'] > 1 * MB_IN_BYTES ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( $d['wp']['autoload'] > 3 * MB_IN_BYTES ? 'critical' : 'warning', __( 'Opciones autocargadas pesadas', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Se cargan %s de opciones en cada petición. Lo recomendable es menos de 800 KB.', 'bots-lab-pro-bot-traffic-analyzer' ), size_format( $d['wp']['autoload'] ) ) );
		}
		if ( $d['wp']['expired'] > 100 ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'info', __( 'Transients caducados', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Hay %d transients caducados ocupando la tabla de opciones.', 'bots-lab-pro-bot-traffic-analyzer' ), $d['wp']['expired'] ) );
		}
		if ( $d['wp']['revisions'] > 2000 ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'info', __( 'Muchas revisiones', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%d revisiones. Limítalas con WP_POST_REVISIONS.', 'bots-lab-pro-bot-traffic-analyzer' ), $d['wp']['revisions'] ) );
		}
		if ( $d['wp']['cron_overdue'] > 5 ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'warning', __( 'Tareas cron atrasadas', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%d eventos llevan más de 10 minutos de retraso. Considera un cron real del sistema.', 'bots-lab-pro-bot-traffic-analyzer' ), $d['wp']['cron_overdue'] ) );
		}
		if ( $d['wp']['debug'] && $d['php']['display_errors'] ) {
			$add( 'warning', __( 'Errores visibles en producción', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'WP_DEBUG y display_errors están activos: pueden revelar rutas e información sensible.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( $d['db']['overhead'] > 50 * MB_IN_BYTES ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'info', __( 'Espacio fragmentado en la base de datos', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%s recuperables optimizando tablas.', 'bots-lab-pro-bot-traffic-analyzer' ), size_format( $d['db']['overhead'] ) ) );
		}
		if ( $d['wp']['orphan_meta'] > 1000 ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'info', __( 'Metadatos huérfanos', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%d filas de postmeta sin entrada asociada.', 'bots-lab-pro-bot-traffic-analyzer' ), $d['wp']['orphan_meta'] ) );
		}
		if ( ! $d['wp']['https'] ) {
			$add( 'warning', __( 'Sin HTTPS en el admin', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'La sesión no está cifrada.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		return $tips;
	}

	/* ------------------------------------------------------------------
	 * Settings sanitisation (server section)
	 * ------------------------------------------------------------------ */

}
