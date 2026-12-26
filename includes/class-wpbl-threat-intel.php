<?php
/**
 * Threat intelligence for Threat control: live attack level (now vs the usual), comparison with the
 * previous period, what kind of attacks arrive, from where, at what time, and the coordinated campaigns.
 * Analysis only.
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Threat_Intel {

	const HOSTILE = "(risk >= 50 OR action IN ('block','ban','throttle','challenge'))";

	public static function all( $days = 7 ) {
		$days = in_array( (int) $days, array( 1, 7, 30 ), true ) ? (int) $days : 7;
		$key  = 'wpbl_tintel_' . $days;
		$hit  = get_transient( $key );
		if ( is_array( $hit ) ) {
			$hit['level'] = self::level(); // Always live.
			return $hit;
		}
		$out = array(
			'days'      => $days,
			'compare'   => self::compare( $days ),
			'types'     => self::attack_types( $days ),
			'countries' => self::countries( $days ),
			'heat'      => self::heat( $days ),
			'timeline'  => self::timeline( $days ),
			'networks'  => self::networks( $days ),
			'campaigns' => self::campaigns( $days ),
		);
		set_transient( $key, $out, 90 );
		$out['level'] = self::level();
		return $out;
	}

	public static function flush() {
		foreach ( array( 1, 7, 30 ) as $d ) {
			delete_transient( 'wpbl_tintel_' . $d );
		}
	}

	/**
	 * Attack level now: hostile requests in the last 15 minutes against the average 15 minutes of the
	 * last 7 days. 1 calm · 2 normal · 3 elevated · 4 high · 5 attack in progress.
	 */
	public static function level() {
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$now  = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(w),0) n, COUNT(DISTINCT ip) ips, COALESCE(SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)),0) stopped FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge'))", $r, WPBL_Bot_DB::ago( 15 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$base = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(w),0) FROM %i WHERE ts >= %s AND ts < %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge'))", $r, WPBL_Bot_DB::ago( 7 * DAY_IN_SECONDS ), WPBL_Bot_DB::ago( 15 * MINUTE_IN_SECONDS ) ) );
		$avg  = $base / ( 7 * 96 );
		$n    = (int) $now['n'];
		$ratio = $avg > 0 ? $n / $avg : ( $n > 0 ? 10 : 0 );
		if ( $n < 5 ) {
			$lv = 1;
		} elseif ( $ratio < 1.5 ) {
			$lv = 2;
		} elseif ( $ratio < 3 ) {
			$lv = 3;
		} elseif ( $ratio < 8 || $n < 150 ) {
			$lv = 4;
		} else {
			$lv = 5;
		}
		$top  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, MAX(country) country, SUM(w) n, MAX(risk) risk FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY ip ORDER BY n DESC LIMIT 5", $r, WPBL_Bot_DB::ago( 15 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$what = $wpdb->get_results( $wpdb->prepare( "SELECT method, path, qs, status, SUM(w) n FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY method, path, qs, status ORDER BY n DESC LIMIT 400", $r, WPBL_Bot_DB::ago( 15 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$beh  = array();
		foreach ( (array) $what as $q ) {
			$b         = WPBL_Dossier::behaviour( $q['method'], $q['path'], $q['qs'], $q['status'] );
			$beh[ $b ] = ( $beh[ $b ] ?? 0 ) + (int) $q['n'];
		}
		arsort( $beh );
		$per_min = array_fill( 0, 15, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((UNIX_TIMESTAMP(%s) - UNIX_TIMESTAMP(ts)) / 60) m, SUM(w) n FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY m", WPBL_Bot_DB::now(), $r, WPBL_Bot_DB::ago( 15 * MINUTE_IN_SECONDS ) ), ARRAY_A ) as $m ) {
			$i = 14 - (int) $m['m'];
			if ( $i >= 0 && $i < 15 ) {
				$per_min[ $i ] = (int) $m['n'];
			}
		}
		foreach ( $top as &$t ) {
			$l           = WPBL_Bot_Rules::list_lookup( $t['ip'] );
			$t['listed'] = $l ? $l[0] : '';
		}
		unset( $t );
		return array(
			'level'   => $lv,
			'now'     => $n,
			'ips'     => (int) $now['ips'],
			'stopped' => (int) $now['stopped'],
			'usual'   => round( $avg, 1 ),
			'ratio'   => round( $ratio, 1 ),
			'top'     => $top,
			'kind'    => $beh ? array_key_first( $beh ) : '',
			'kinds'   => array_slice( $beh, 0, 5, true ),
			'per_min' => $per_min,
			'mode'    => WPBL_Firewall::settings()['mode'],
		);
	}

	/** Key figures of the period against the previous one of the same length. */
	public static function compare( $days ) {
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$span = $days * DAY_IN_SECONDS;
		$period = function ( $from, $to ) use ( $wpdb, $r ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(w),0) requests, COALESCE(SUM(w * (is_bot = 1)),0) bots, COALESCE(SUM(w * (is_bot = 0)),0) humans,
			COALESCE(SUM(w * (risk >= 75)),0) attacks, COALESCE(SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)),0) stopped,
			COALESCE(SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 1)),0) simulated,
			COALESCE(SUM(w * (method = 'POST' AND (path LIKE %s OR path LIKE %s))),0) logins,
			COALESCE(SUM(w * (status = 404)),0) s404, COALESCE(SUM(w * (category = 'ai')),0) ai, COUNT(DISTINCT CASE WHEN risk >= 50 THEN ip END) hostile_ips,
			COALESCE(SUM(CASE WHEN is_bot = 1 THEN rt_ms * w ELSE 0 END),0) bot_rt
			FROM %i WHERE ts >= %s AND ts < %s", '%' . $wpdb->esc_like( 'wp-login.php' ), '%' . $wpdb->esc_like( 'xmlrpc.php' ), $r, $from, $to ), ARRAY_A );
		};
		$cur  = $period( WPBL_Bot_DB::ago( $span ), WPBL_Bot_DB::now() );
		$prev = $period( WPBL_Bot_DB::ago( 2 * $span ), WPBL_Bot_DB::ago( $span ) );
		$cur['dangerous']  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE first_seen >= %s AND (risk >= 75 OR verified = 3)', $v, WPBL_Bot_DB::ago( $span ) ) );
		$prev['dangerous'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE first_seen >= %s AND first_seen < %s AND (risk >= 75 OR verified = 3)', $v, WPBL_Bot_DB::ago( 2 * $span ), WPBL_Bot_DB::ago( $span ) ) );
		$out = array();
		foreach ( $cur as $k => $val ) {
			$a          = (int) $val;
			$b          = (int) ( $prev[ $k ] ?? 0 );
			$out[ $k ]  = array( 'cur' => $a, 'prev' => $b, 'delta' => $b ? round( ( $a - $b ) / $b * 100 ) : ( $a ? 100 : 0 ) );
		}
		$auto              = class_exists( 'WPBL_Automation' ) ? (array) get_option( WPBL_Automation::LOG, array() ) : array();
		$ac                = 0;
		$ap                = 0;
		foreach ( $auto as $e ) {
			$t = (int) ( $e['t'] ?? 0 );
			if ( $t >= time() - $span ) {
				$ac++;
			} elseif ( $t >= time() - 2 * $span ) {
				$ap++;
			}
		}
		$out['auto'] = array( 'cur' => $ac, 'prev' => $ap, 'delta' => $ap ? round( ( $ac - $ap ) / $ap * 100 ) : ( $ac ? 100 : 0 ) );
		return $out;
	}

	/** What the attackers try (behaviour of every hostile request). */
	public static function attack_types( $days ) {
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT method, path, qs, status, SUM(w) n, COUNT(DISTINCT ip) ips, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) stopped FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY method, path, qs, status ORDER BY n DESC LIMIT 30000", $r, WPBL_Bot_DB::ago( $days * DAY_IN_SECONDS ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $q ) {
			$b = WPBL_Dossier::behaviour( $q['method'], $q['path'], $q['qs'], $q['status'] );
			if ( ! isset( $out[ $b ] ) ) {
				$out[ $b ] = array( 'key' => $b, 'group' => WPBL_Dossier::group( $b ), 'hits' => 0, 'stopped' => 0, 'paths' => array() );
			}
			$out[ $b ]['hits']    += (int) $q['n'];
			$out[ $b ]['stopped'] += (int) $q['stopped'];
			if ( count( $out[ $b ]['paths'] ) < 4 && ! in_array( $q['path'], $out[ $b ]['paths'], true ) ) {
				$out[ $b ]['paths'][] = $q['path'];
			}
		}
		usort( $out, function ( $a, $b ) {
			return $b['hits'] <=> $a['hits'];
		} );
		return array_values( $out );
	}

	public static function countries( $days ) {
		global $wpdb;
		$r = WPBL_Bot_DB::t( 'bot_requests' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT country, SUM(w) hits, COUNT(DISTINCT ip) ips, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) stopped FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) AND country <> '' GROUP BY country ORDER BY hits DESC LIMIT 12", $r, WPBL_Bot_DB::ago( $days * DAY_IN_SECONDS ) ), ARRAY_A );
	}

	/** Attacks by weekday and hour (site time). */
	public static function heat( $days ) {
		global $wpdb;
		$r   = WPBL_Bot_DB::t( 'bot_requests' );
		$off = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT (DAYOFWEEK(DATE_ADD(ts, INTERVAL %d SECOND)) + 5) %% 7 d, HOUR(DATE_ADD(ts, INTERVAL %d SECOND)) h, SUM(w) n FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY d, h", $off, $off, $r, WPBL_Bot_DB::ago( max( 7, $days ) * DAY_IN_SECONDS ) ), ARRAY_A );
	}

	public static function timeline( $days ) {
		global $wpdb;
		$r      = WPBL_Bot_DB::t( 'bot_requests' );
		$off    = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$span   = $days * DAY_IN_SECONDS;
		$bucket = $days <= 1 ? HOUR_IN_SECONDS : ( $days <= 7 ? 6 * HOUR_IN_SECONDS : DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', ts) + %d) / %d) b, SUM(w) hostile, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) stopped FROM %i WHERE ts >= %s AND (risk >= 50 OR action IN ('block','ban','throttle','challenge')) GROUP BY b", $off, $bucket, $r, WPBL_Bot_DB::ago( $span ) ), ARRAY_A );
		$map    = array();
		foreach ( (array) $rows as $x ) {
			$map[ (int) $x['b'] ] = $x;
		}
		$now   = time() + $off;
		$end   = (int) floor( $now / $bucket );
		$start = (int) floor( ( $now - $span ) / $bucket ) + 1;
		$out   = array( 't' => array(), 'hostile' => array(), 'stopped' => array(), 'bucket' => $bucket );
		for ( $b = $start; $b <= $end; $b++ ) {
			$out['t'][]       = $b * $bucket - $off;
			$out['hostile'][] = isset( $map[ $b ] ) ? (int) $map[ $b ]['hostile'] : 0;
			$out['stopped'][] = isset( $map[ $b ] ) ? (int) $map[ $b ]['stopped'] : 0;
		}
		return $out;
	}

	/** Providers (ASN) behind the attacks. */
	public static function networks( $days ) {
		global $wpdb;
		$v = WPBL_Bot_DB::t( 'bot_visitors' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT asn, COUNT(DISTINCT ip) ips, SUM(hits) hits, MAX(risk) risk, SUM(datacenter) dc FROM %i WHERE last_seen >= %s AND (risk >= 50 OR verified = 3) AND asn <> '' GROUP BY asn ORDER BY ips DESC, hits DESC LIMIT 10", $v, WPBL_Bot_DB::ago( $days * DAY_IN_SECONDS ) ), ARRAY_A );
	}

	public static function campaigns( $days ) {
		if ( ! class_exists( 'WPBL_Intel' ) ) {
			return null;
		}
		$c = WPBL_Intel::campaigns( 1 === $days ? '24h' : ( 30 === $days ? '30d' : '7d' ) );
		$top = array();
		foreach ( array_slice( (array) ( $c['campaigns'] ?? array() ), 0, 3 ) as $k ) {
			$top[] = array( 'id' => $k['id'], 'ips' => (int) $k['ips'], 'hits' => (int) $k['hits'], 'open' => (int) $k['open'], 'behaviour' => $k['behaviour'], 'risk' => (int) $k['risk'] );
		}
		return array( 'totals' => $c['totals'] ?? array(), 'top' => $top );
	}

	/**
	 * Live traffic pulse: last 30 minutes, minute by minute, and who is on the site right now.
	 */
	public static function pulse() {
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$now  = WPBL_Bot_DB::now();
		$keys = array( 'total', 'humans', 'bots', 'hostile', 'stopped' );
		$tl   = array();
		foreach ( $keys as $k ) {
			$tl[ $k ] = array_fill( 0, 30, 0 );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((UNIX_TIMESTAMP(%s) - UNIX_TIMESTAMP(ts)) / 60) m, SUM(w) total, SUM(w * (is_bot = 0)) humans, SUM(w * (is_bot = 1)) bots, SUM(w * (risk >= 50 OR action IN ('block','ban','throttle','challenge'))) hostile, SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)) stopped FROM %i WHERE ts >= %s GROUP BY m", $now, $r, WPBL_Bot_DB::ago( 30 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		foreach ( (array) $rows as $x ) {
			$i = 29 - (int) $x['m'];
			if ( $i < 0 || $i > 29 ) {
				continue;
			}
			foreach ( $keys as $k ) {
				$tl[ $k ][ $i ] = (int) $x[ $k ];
			}
		}
		$on    = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) n, SUM(is_bot = 0) humans, SUM(is_bot = 1) bots, SUM(risk >= 75 OR verified = 3) danger FROM %i WHERE last_seen >= %s', $v, WPBL_Bot_DB::ago( 5 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$paths = $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(w) n, SUM(w * (is_bot = 1)) bots FROM %i WHERE ts >= %s GROUP BY path ORDER BY n DESC LIMIT 6', $r, WPBL_Bot_DB::ago( 5 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$cc    = $wpdb->get_results( $wpdb->prepare( "SELECT country, SUM(w) n FROM %i WHERE ts >= %s AND country <> '' GROUP BY country ORDER BY n DESC LIMIT 6", $r, WPBL_Bot_DB::ago( 5 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$cats  = $wpdb->get_results( $wpdb->prepare( 'SELECT category, SUM(w) n FROM %i WHERE ts >= %s GROUP BY category ORDER BY n DESC', $r, WPBL_Bot_DB::ago( 5 * MINUTE_IN_SECONDS ) ), ARRAY_A );
		$last5 = array_sum( array_slice( $tl['total'], 25, 5 ) );
		return array(
			'timeline' => $tl,
			'rpm'      => round( $last5 / 5, 1 ),
			'online'   => array( 'all' => (int) $on['n'], 'humans' => (int) $on['humans'], 'bots' => (int) $on['bots'], 'danger' => (int) $on['danger'] ),
			'paths'    => $paths,
			'countries'=> $cc,
			'cats'     => $cats,
			'mode'     => WPBL_Firewall::settings()['mode'],
			'now'      => time(),
		);
	}
}
