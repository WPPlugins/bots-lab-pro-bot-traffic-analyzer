<?php
/**
 * Bot Intelligence: finds coordinated attacks. Different IPs that hit the same unusual URLs, share the
 * same user-agent or come from the same network are linked and grouped into one campaign.
 * Analysis only.
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Intel {

	const MIN_IPS = 3;

	/** URLs every visitor asks for: they never link IPs on their own. */
	private static function common_path( $p ) {
		return (bool) preg_match( '~^/($|favicon\.ico$|robots\.txt$|feed/?$|wp-json/?$|[a-z0-9_\-]*sitemap[a-z0-9_\-]*\.xml$|wp-content/(themes|plugins)/[^?]+\.(css|js|woff2?|png|jpe?g|svg|webp)$|wp-includes/[^?]+\.(css|js)$)~i', (string) $p );
	}

	private static function span( $period ) {
		$map = array( '24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS );
		return $map[ $period ] ?? 7 * DAY_IN_SECONDS;
	}

	public static function campaigns( $period = '7d' ) {
		$key    = 'wpbl_intel_' . $period;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = self::build( $period );
		set_transient( $key, $res, 2 * MINUTE_IN_SECONDS );
		return $res;
	}

	public static function flush() {
		foreach ( array( '24h', '7d', '30d' ) as $p ) {
			delete_transient( 'wpbl_intel_' . $p );
		}
	}

	private static function build( $period ) {
		global $wpdb;
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$from = WPBL_Bot_DB::ago( self::span( $period ) );

		// Hostile traffic only: risky requests or bots that are not well-behaved services.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.ip, r.visitor_id, r.method, r.path, r.qs, r.status, r.action, r.simulated, SUM(r.w) hits, MIN(r.ts) first_ts, MAX(r.ts) last_ts
			FROM %i r
			WHERE r.ts >= %s AND ( r.risk >= 50 OR r.category IN ('scanner','tool','bot') OR ( r.status IN (401,403,404) AND r.is_bot = 1 AND r.category NOT IN ('search','ads','social','monitor','feed','ai') ) )
			GROUP BY r.ip, r.visitor_id, r.method, r.path, r.qs, r.status, r.action, r.simulated
			ORDER BY hits DESC LIMIT 40000", $r, $from ), ARRAY_A );
		if ( ! $rows ) {
			return array( 'period' => $period, 'campaigns' => array(), 'totals' => array( 'campaigns' => 0, 'ips' => 0, 'hits' => 0, 'open' => 0 ) );
		}

		$vids = array();
		foreach ( $rows as $q ) {
			$vids[ (int) $q['visitor_id'] ] = true;
		}
		$vis = array();
		foreach ( array_chunk( array_keys( $vids ), 1000 ) as $chunk ) {
			$ids = array_map( 'intval', $chunk );
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
			$found = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, ip, ua, bot_name, browser, os, category, is_bot, verified, risk, flags, country, asn, datacenter, last_seen, hits FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", $v, ...$ids ), ARRAY_A );
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			foreach ( $found as $row ) {
				$vis[ (int) $row['id'] ] = $row;
			}
		}

		// Per IP: what it did and who it said it was.
		$ip     = array();
		$bypath = array();
		$byua   = array();
		$bynet  = array();
		foreach ( $rows as $q ) {
			$a  = (string) $q['ip'];
			$vv = $vis[ (int) $q['visitor_id'] ] ?? null;
			if ( $vv && in_array( $vv['category'], array( 'search', 'ads', 'social', 'monitor', 'feed' ), true ) && 3 !== (int) $vv['verified'] ) {
				continue; // Well-known services (not fakes) are never part of an attack.
			}
			if ( ! isset( $ip[ $a ] ) ) {
				$ip[ $a ] = array( 'ip' => $a, 'id' => $vv ? (int) $vv['id'] : 0, 'hits' => 0, 'paths' => array(), 'ua' => $vv ? (string) $vv['ua'] : '', 'v' => $vv, 'first' => PHP_INT_MAX, 'last' => 0, 'blocked' => 0, 'beh' => array() );
			}
			$h                            = (int) $q['hits'];
			$ip[ $a ]['hits']            += $h;
			$ip[ $a ]['paths'][ $q['path'] ] = ( $ip[ $a ]['paths'][ $q['path'] ] ?? 0 ) + $h;
			$ip[ $a ]['first']            = min( $ip[ $a ]['first'], strtotime( $q['first_ts'] . ' UTC' ) );
			$ip[ $a ]['last']             = max( $ip[ $a ]['last'], strtotime( $q['last_ts'] . ' UTC' ) );
			$k                            = WPBL_Dossier::behaviour( $q['method'], $q['path'], $q['qs'], $q['status'] );
			$ip[ $a ]['beh'][ $k ]        = ( $ip[ $a ]['beh'][ $k ] ?? 0 ) + $h;
			if ( empty( $q['simulated'] ) && in_array( $q['action'], array( 'block', 'ban', 'throttle', 'challenge' ), true ) ) {
				$ip[ $a ]['blocked'] += $h;
			}
			if ( ! self::common_path( $q['path'] ) ) {
				$bypath[ $q['path'] ][ $a ] = true;
			}
		}
		foreach ( $ip as $a => $x ) {
			$ua                 = trim( $x['ua'] );
			$byua[ $ua ][ $a ]  = true;
			$net                = WPBL_IP::network_of( $a );
			if ( $net ) {
				$bynet[ $net ][ $a ] = true;
			}
		}

		// Link IPs that share something (union-find).
		$parent = array();
		$find   = function ( $x ) use ( &$parent, &$find ) {
			if ( ! isset( $parent[ $x ] ) || $parent[ $x ] === $x ) {
				$parent[ $x ] = $x;
				return $x;
			}
			$parent[ $x ] = $find( $parent[ $x ] );
			return $parent[ $x ];
		};
		$link   = function ( array $set, $sig, $label ) use ( &$parent, $find, &$sigs ) {
			$ips = array_keys( $set );
			$f   = $find( $ips[0] );
			foreach ( $ips as $a ) {
				$g = $find( $a );
				if ( $g !== $f ) {
					$parent[ $g ] = $f;
				}
				$sigs[ $a ][ $sig ][] = $label;
			}
		};
		$sigs = array();
		foreach ( $bypath as $p => $set ) {
			if ( count( $set ) >= 5 ) {
				$link( $set, 'paths', $p );
			}
		}
		foreach ( $byua as $ua => $set ) {
			// Generic libraries (python-requests, curl…) and empty user-agents are shared by unrelated
			// attackers: they only count together with other signals.
			if ( count( $set ) >= 5 && '' !== $ua && strlen( $ua ) < 400 && ! preg_match( '~^(python-requests|python-urllib|curl|wget|go-http-client|java/|okhttp|axios|node-fetch|undici|libwww-perl|scrapy|guzzlehttp|php/|ruby|httpclient|aiohttp|mozilla/5\.0$)~i', $ua ) ) {
				$link( $set, 'ua', $ua );
			}
		}
		foreach ( $bynet as $net => $set ) {
			if ( count( $set ) >= self::MIN_IPS ) {
				$link( $set, 'net', $net );
			}
		}

		$groups = array();
		foreach ( $sigs as $a => $s ) {
			$groups[ $find( $a ) ][] = $a;
		}

		$out = array();
		foreach ( $groups as $members ) {
			if ( count( $members ) < self::MIN_IPS ) {
				continue;
			}
			$out[] = self::describe( $members, $ip, $sigs );
		}
		usort( $out, function ( $a, $b ) {
			return ( $b['confidence'] + $b['ips'] * 2 + log( 1 + $b['hits'] ) ) <=> ( $a['confidence'] + $a['ips'] * 2 + log( 1 + $a['hits'] ) );
		} );
		$out = array_slice( $out, 0, 30 );

		$tips = 0;
		$thit = 0;
		$open = 0;
		foreach ( $out as $c ) {
			$tips += $c['ips'];
			$thit += $c['hits'];
			$open += $c['open'] > 0 ? 1 : 0;
		}
		return array(
			'period'    => $period,
			'campaigns' => $out,
			'totals'    => array( 'campaigns' => count( $out ), 'ips' => $tips, 'hits' => $thit, 'open' => $open ),
		);
	}

	/**
	 * How sure we are that the group is one coordinated operation and not a coincidence (0-100).
	 *
	 * A shared /24 network alone is weak (shared hosting, mobile carriers and CGNAT put unrelated
	 * people side by side); unusual URLs requested by every member, the same uncommon user-agent,
	 * activity at the same time and attack behaviour are strong. IPs linked by more than one kind of
	 * signal weigh most.
	 *
	 * @return array{score:int, level:string, evidence:string[]}
	 */
	private static function confidence( array $members, array $ip, array $sigs, array $asns, array $beh, $fake ) {
		$n     = count( $members );
		$kinds = array( 'paths' => 0, 'ua' => 0, 'net' => 0 );
		$multi = 0;
		$risk  = 0;
		$firsts = array();
		foreach ( $members as $a ) {
			$k = array_keys( $sigs[ $a ] ?? array() );
			foreach ( $k as $x ) {
				$kinds[ $x ]++;
			}
			$multi   += count( $k ) >= 2 ? 1 : 0;
			$risk    += $ip[ $a ]['v'] ? (int) $ip[ $a ]['v']['risk'] : 50;
			$firsts[] = (int) $ip[ $a ]['first'];
		}
		$score = 0;
		$ev    = array();
		if ( $kinds['paths'] ) {
			$score += 28;
			$ev[]   = 'paths';
		}
		if ( $kinds['ua'] ) {
			$score += 18;
			$ev[]   = 'ua';
		}
		if ( $kinds['net'] ) {
			$score += $kinds['paths'] || $kinds['ua'] ? 10 : 4;
			$ev[]   = 'net';
		}
		$score += (int) round( 20 * $multi / max( 1, $n ) );
		if ( $multi >= max( 2, $n / 2 ) ) {
			$ev[] = 'multi';
		}
		$avg    = $risk / max( 1, $n );
		$score += (int) round( min( 12, $avg / 100 * 12 ) );
		if ( $avg >= 60 ) {
			$ev[] = 'risk';
		}
		// Started together: most members first seen within the same two hours.
		sort( $firsts );
		$best = 0;
		$j    = 0;
		for ( $i = 0, $c = count( $firsts ); $i < $c; $i++ ) {
			while ( $firsts[ $i ] - $firsts[ $j ] > 2 * HOUR_IN_SECONDS ) {
				$j++;
			}
			$best = max( $best, $i - $j + 1 );
		}
		if ( $best >= 0.7 * $n ) {
			$score += 10;
			$ev[]   = 'time';
		}
		$attack = 0;
		$total  = 0;
		foreach ( $beh as $k => $v ) {
			$total += $v;
			if ( in_array( $k, array( 'payload', 'probe', 'xmlrpc', 'users', 'admin' ), true ) ) {
				$attack += $v;
			}
		}
		if ( $total && $attack / $total >= 0.5 ) {
			$score += 8;
			$ev[]   = 'attack';
		}
		if ( $fake ) {
			$score += 6;
			$ev[]   = 'fake';
		}
		$score += min( 6, max( 0, $n - self::MIN_IPS ) );
		// Only "same network" and nothing else: probably neighbours, not a campaign.
		if ( ! $kinds['paths'] && ! $kinds['ua'] && ! in_array( 'attack', $ev, true ) ) {
			$score = min( $score, 40 );
			$ev[]  = 'net_only';
		}
		$score = max( 0, min( 100, $score ) );
		return array(
			'score'    => $score,
			'level'    => $score >= 70 ? 'high' : ( $score >= 45 ? 'medium' : 'low' ),
			'evidence' => $ev,
		);
	}

	private static function describe( array $members, array $ip, array $sigs ) {
		$paths = array();
		$uas   = array();
		$nets  = array();
		$asns  = array();
		$ctry  = array();
		$beh   = array();
		$hits  = 0;
		$first = PHP_INT_MAX;
		$last  = 0;
		$risk  = 0;
		$fake  = 0;
		$open  = 0;
		$mem   = array();
		$sig   = array( 'paths' => array(), 'ua' => array(), 'net' => array() );

		foreach ( $members as $a ) {
			$x  = $ip[ $a ];
			$vv = $x['v'];
			$hits  += $x['hits'];
			$first  = min( $first, $x['first'] );
			$last   = max( $last, $x['last'] );
			foreach ( $x['paths'] as $p => $n ) {
				if ( ! isset( $paths[ $p ] ) ) {
					$paths[ $p ] = array( 'hits' => 0, 'ips' => 0 );
				}
				$paths[ $p ]['hits'] += $n;
				$paths[ $p ]['ips']++;
			}
			foreach ( $x['beh'] as $k => $n ) {
				$beh[ $k ] = ( $beh[ $k ] ?? 0 ) + $n;
			}
			$uas[ $x['ua'] ] = ( $uas[ $x['ua'] ] ?? 0 ) + 1;
			$net             = WPBL_IP::network_of( $a );
			$nets[ $net ]    = ( $nets[ $net ] ?? 0 ) + 1;
			if ( $vv ) {
				$risk = max( $risk, (int) $vv['risk'] );
				$fake += 3 === (int) $vv['verified'] ? 1 : 0;
				if ( '' !== (string) $vv['asn'] ) {
					$asns[ $vv['asn'] ] = ( $asns[ $vv['asn'] ] ?? 0 ) + 1;
				}
				if ( '' !== (string) $vv['country'] ) {
					$ctry[ $vv['country'] ] = ( $ctry[ $vv['country'] ] ?? 0 ) + 1;
				}
			}
			$listed = WPBL_Bot_Rules::list_lookup( $a );
			$is_blk = ( $listed && 'block' === $listed[0] ) || $x['blocked'] >= $x['hits'];
			if ( ! $is_blk ) {
				$open++;
			}
			foreach ( $sigs[ $a ] ?? array() as $k => $labels ) {
				foreach ( $labels as $l ) {
					$sig[ $k ][ $l ] = true;
				}
			}
			$mem[] = array(
				'id'       => $x['id'],
				'ip'       => $a,
				'hits'     => $x['hits'],
				'risk'     => $vv ? (int) $vv['risk'] : 0,
				'verified' => $vv ? (int) $vv['verified'] : 0,
				'bot_name' => $vv ? (string) $vv['bot_name'] : '',
				'browser'  => $vv ? (string) $vv['browser'] : '',
				'os'       => $vv ? (string) $vv['os'] : '',
				'category' => $vv ? (string) $vv['category'] : 'bot',
				'is_bot'   => $vv ? (int) $vv['is_bot'] : 1,
				'country'  => $vv ? (string) $vv['country'] : '',
				'asn'      => $vv ? (string) $vv['asn'] : '',
				'ua'       => $x['ua'],
				'net'      => $net,
				'first'    => $x['first'],
				'last'     => $x['last'],
				'listed'   => $listed ? $listed[0] : '',
				'blocked'  => $is_blk ? 1 : 0,
			);
		}
		uasort( $paths, function ( $a, $b ) {
			return $b['ips'] <=> $a['ips'] ?: $b['hits'] <=> $a['hits'];
		} );
		arsort( $uas );
		arsort( $nets );
		arsort( $asns );
		arsort( $ctry );
		arsort( $beh );
		usort( $mem, function ( $a, $b ) {
			return $b['risk'] <=> $a['risk'] ?: $b['hits'] <=> $a['hits'];
		} );

		$tp = array();
		foreach ( array_slice( $paths, 0, 10, true ) as $p => $n ) {
			$tp[] = array( 'path' => (string) $p, 'hits' => $n['hits'], 'ips' => $n['ips'] );
		}
		$tu = array();
		foreach ( array_slice( $uas, 0, 6, true ) as $u => $n ) {
			$tu[] = array( 'ua' => (string) $u, 'ips' => $n );
		}
		$tn = array();
		foreach ( array_slice( $nets, 0, 10, true ) as $n => $c ) {
			$tn[] = array( 'net' => (string) $n, 'ips' => $c );
		}
		$ta = array();
		foreach ( array_slice( $asns, 0, 6, true ) as $n => $c ) {
			$ta[] = array( 'asn' => (string) $n, 'ips' => $c );
		}
		$conf = self::confidence( $members, $ip, $sigs, $asns, $beh, $fake );
		sort( $members );
		return array(
			'id'         => substr( md5( implode( ',', $members ) ), 0, 12 ),
			'confidence' => $conf['score'],
			'level'      => $conf['level'],
			'evidence'   => $conf['evidence'],
			'ips'       => count( $members ),
			'hits'      => $hits,
			'first'     => PHP_INT_MAX === $first ? 0 : $first,
			'last'      => $last,
			'risk'      => $risk,
			'fake'      => $fake,
			'open'      => $open,
			'signals'   => array(
				'paths' => array_slice( array_keys( $sig['paths'] ), 0, 8 ),
				'ua'    => count( $sig['ua'] ),
				'net'   => array_slice( array_keys( $sig['net'] ), 0, 8 ),
				'asn'   => count( $asns ) && max( $asns ) >= self::MIN_IPS ? (string) array_key_first( $asns ) : '',
			),
			'behaviour' => array_slice( $beh, 0, 6, true ),
			'paths'     => $tp,
			'uas'       => $tu,
			'nets'      => $tn,
			'asns'      => $ta,
			'countries' => array_slice( $ctry, 0, 8, true ),
			'members'   => array_slice( $mem, 0, 300 ),
		);
	}
}
