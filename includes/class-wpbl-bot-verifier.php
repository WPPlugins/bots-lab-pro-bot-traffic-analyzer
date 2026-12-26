<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Search-engine verification (forward-confirmed reverse DNS) and background enrichment.
 *
 * Google, Bing, Yandex, Apple, Baidu… officially document FCrDNS as THE way to verify
 * their crawlers: reverse lookup IP -> hostname under their domain, then forward lookup
 * hostname -> must resolve back to the same IP. DNS calls can be slow, so they only run
 * in background cron, never during a visitor's request.
 *
 * Opt-in: automatic lookups only run after an administrator enables "dns_verify" (off by default).
 * The only other trigger is an administrator pressing "Verify DNS" on a single visitor.
 */
class WPBL_Bot_Verifier {

	/** Consistent "no PTR record" answers (with a healthy resolver, spaced in time) needed to call it fake. */
	const NO_PTR_STRIKES = 3;

	/**
	 * Forward-confirmed reverse DNS with three clear outcomes:
	 *  - V_OK           identity confirmed (PTR under the official domain AND it resolves back to the IP).
	 *  - V_FAKE         demonstrably false: the PTR belongs to another domain, the official hostname resolves
	 *                   to other IPs, or the IP has had no PTR record in several checks with a working resolver.
	 *  - V_INCONCLUSIVE the check could not be completed (timeout, resolver failure, no answer). Never treated
	 *                   as fake: the visitor stays "unconfirmed" and is retried later.
	 *
	 * @param bool $manual True only when an administrator explicitly asked to check this visitor.
	 * @return array{0:int,1:string,2:string} [ state, hostname, reason ]
	 */
	public static function fcrdns( $ip, array $domains, $manual = false ) {
		if ( ! $manual && ! self::auto_enabled() ) {
			return array( WPBL_Bot_Detector::V_INCONCLUSIVE, '', 'disabled' ); // No opt-in: no DNS query.
		}
		$cache_key = 'wpbl_fcr_' . md5( $ip . '|' . implode( ',', $domains ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached[2] ) ) {
			return $cached;
		}
		$res = self::evaluate( $ip, $domains );
		$ttl = array(
			WPBL_Bot_Detector::V_OK           => WEEK_IN_SECONDS,
			WPBL_Bot_Detector::V_FAKE         => DAY_IN_SECONDS,
			WPBL_Bot_Detector::V_INCONCLUSIVE => 15 * MINUTE_IN_SECONDS,
		);
		set_transient( $cache_key, $res, $ttl[ $res[0] ] );
		self::stat( $res[0] );
		return $res;
	}

	/** Has an administrator opted in to automatic DNS verification? */
	public static function auto_enabled() {
		$s = WPBL_Firewall::settings();
		return 'off' !== $s['mode'] && ! empty( $s['dns_verify'] );
	}

	private static function evaluate( $ip, array $domains ) {
		$inc = WPBL_Bot_Detector::V_INCONCLUSIVE;
		if ( ! WPBL_IP::is_public( $ip ) ) {
			return array( $inc, '', 'not_public' );
		}
		list( $status, $host ) = self::reverse_ex( $ip );
		if ( 'error' === $status ) {
			return array( $inc, '', 'dns_error' );
		}
		if ( 'none' === $status ) {
			// No PTR at all. Real Google/Bing crawlers always have one, but an empty answer can also be a
			// resolver glitch: only call it fake after several consistent answers with a healthy resolver.
			if ( ! self::resolver_ok() ) {
				return array( $inc, '', 'dns_error' );
			}
			$k       = 'wpbl_noptr_' . md5( $ip );
			$strikes = get_transient( $k );
			$strikes = is_array( $strikes ) ? $strikes : array( 'n' => 0, 't' => 0 );
			if ( time() - (int) $strikes['t'] >= 20 * MINUTE_IN_SECONDS ) {
				$strikes = array( 'n' => (int) $strikes['n'] + 1, 't' => time() );
				set_transient( $k, $strikes, 2 * DAY_IN_SECONDS );
			}
			return (int) $strikes['n'] >= self::NO_PTR_STRIKES
				? array( WPBL_Bot_Detector::V_FAKE, '', 'no_ptr' )
				: array( $inc, '', 'no_ptr_pending' );
		}
		$h      = strtolower( rtrim( $host, '.' ) );
		$in_dom = false;
		foreach ( $domains as $d ) {
			$d = strtolower( $d );
			if ( $h === $d || substr( $h, - ( strlen( $d ) + 1 ) ) === '.' . $d ) {
				$in_dom = true;
				break;
			}
		}
		if ( ! $in_dom ) {
			return array( WPBL_Bot_Detector::V_FAKE, $host, 'ptr_foreign' ); // Proven: the IP owner says it is someone else.
		}
		$fwd = self::forward_ex( $h, WPBL_IP::is_v6( $ip ) );
		if ( null === $fwd || ! $fwd ) {
			return array( $inc, $host, 'fwd_error' ); // Official name, but the confirmation lookup failed.
		}
		return in_array( WPBL_IP::normalize( $ip ), $fwd, true )
			? array( WPBL_Bot_Detector::V_OK, $host, 'ok' )
			: array( WPBL_Bot_Detector::V_FAKE, $host, 'fwd_mismatch' ); // Spoofed PTR: the official name points elsewhere.
	}

	/** Counts outcomes per day (diagnostics panel). */
	private static function stat( $state ) {
		$st = get_option( 'wpbl_dns_stats', array() );
		$d  = gmdate( 'Y-m-d' );
		if ( ! isset( $st['d'] ) || $st['d'] !== $d ) {
			$st = array( 'd' => $d, 'ok' => 0, 'fake' => 0, 'inc' => 0, 'last_ok' => isset( $st['last_ok'] ) ? $st['last_ok'] : 0 );
		}
		$key        = WPBL_Bot_Detector::V_OK === $state ? 'ok' : ( WPBL_Bot_Detector::V_FAKE === $state ? 'fake' : 'inc' );
		$st[ $key ] = (int) $st[ $key ] + 1;
		if ( 'ok' === $key ) {
			$st['last_ok'] = time();
		}
		update_option( 'wpbl_dns_stats', $st, false );
	}

	/**
	 * Is the DNS resolver answering at all? (cached 10 min)
	 */
	public static function resolver_ok() {
		$c = get_transient( 'wpbl_resolver_ok' );
		if ( false !== $c ) {
			return (bool) $c;
		}
		$ok = false;
		foreach ( array( 'google.com', 'cloudflare.com' ) as $probe ) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Only resolves these host names to test that DNS works; nothing is loaded.
			$ips = function_exists( 'gethostbynamel' ) ? @gethostbynamel( $probe ) : false;
			if ( is_array( $ips ) && $ips ) {
				$ok = true;
				break;
			}
		}
		if ( $ok && function_exists( 'dns_get_record' ) ) {
			// The reverse path must work too: Google's public resolver always has a PTR.
			$ok = is_array( @dns_get_record( '8.8.8.8.in-addr.arpa', DNS_PTR ) );
		}
		set_transient( 'wpbl_resolver_ok', $ok ? 1 : 0, 10 * MINUTE_IN_SECONDS );
		return $ok;
	}

	/**
	 * Reverse lookup distinguishing "no record" from "lookup failed".
	 *
	 * @return array{0:string,1:string} [ 'ok'|'none'|'error', hostname ]
	 */
	public static function reverse_ex( $ip ) {
		if ( function_exists( 'dns_get_record' ) ) {
			$arpa = self::arpa( $ip );
			if ( $arpa ) {
				$recs = @dns_get_record( $arpa, DNS_PTR );
				if ( false === $recs ) {
					return array( 'error', '' );
				}
				foreach ( (array) $recs as $r ) {
					if ( ! empty( $r['target'] ) ) {
						return array( 'ok', substr( strtolower( rtrim( $r['target'], '.' ) ), 0, 255 ) );
					}
				}
				return array( 'none', '' );
			}
		}
		if ( ! function_exists( 'gethostbyaddr' ) ) {
			return array( 'error', '' );
		}
		$h = @gethostbyaddr( $ip );
		// gethostbyaddr() cannot tell "no record" from "timeout": always inconclusive on failure.
		return ( ! $h || $h === $ip ) ? array( 'error', '' ) : array( 'ok', substr( strtolower( $h ), 0, 255 ) );
	}

	private static function arpa( $ip ) {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return implode( '.', array_reverse( explode( '.', $ip ) ) ) . '.in-addr.arpa';
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$hex = bin2hex( inet_pton( $ip ) );
			return implode( '.', array_reverse( str_split( $hex ) ) ) . '.ip6.arpa';
		}
		return '';
	}

	/** Hostname shown in the UI (best effort). */
	public static function reverse( $ip ) {
		if ( ! WPBL_IP::is_public( $ip ) ) {
			return '';
		}
		list( $st, $h ) = self::reverse_ex( $ip );
		return 'ok' === $st ? $h : '';
	}

	/**
	 * @return array|null List of IPs, or null when the lookup failed.
	 */
	public static function forward_ex( $host, $v6 ) {
		$ips = array();
		if ( $v6 ) {
			if ( ! function_exists( 'dns_get_record' ) ) {
				return null;
			}
			$recs = @dns_get_record( $host, DNS_AAAA );
			if ( false === $recs ) {
				return null;
			}
			foreach ( (array) $recs as $r ) {
				if ( ! empty( $r['ipv6'] ) ) {
					$ips[] = WPBL_IP::normalize( $r['ipv6'] );
				}
			}
			return $ips;
		}
		$list = @gethostbynamel( $host );
		if ( ! is_array( $list ) ) {
			return null;
		}
		foreach ( $list as $i ) {
			$ips[] = WPBL_IP::normalize( $i );
		}
		return $ips;
	}

	public static function forward( $host, $v6 ) {
		return (array) self::forward_ex( $host, $v6 );
	}

	/**
	 * Background job (every 5 minutes): verification, rDNS, geo enrichment.
	 */
	public static function run_maintenance() {
		if ( 'off' === WPBL_Firewall::settings()['mode'] ) { return; }
		global $wpdb;
		if ( get_transient( 'wpbl_maint_lock' ) ) {
			return;
		}
		set_transient( 'wpbl_maint_lock', 1, 4 * MINUTE_IN_SECONDS );
		update_option( 'wpbl_maint_last', time(), false );

		$t0    = microtime( true );
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		$s     = WPBL_Firewall::settings();
		$sigs  = array();
		foreach ( WPBL_Bot_Signatures::all() as $sig ) {
			$sigs[ $sig[1] ] = $sig[3];
		}

		// 1) Verify claimed search engines (opt-in, off by default).
		// Pending first; inconclusive ones are retried (each IP at most every 15 min thanks to the DNS cache).
		$rows = ! self::auto_enabled() ? array() : $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, bot_name, risk, flags, verified FROM %i WHERE verified IN (%d, %d) ORDER BY verified = %d, hits DESC LIMIT 40', $v, WPBL_Bot_Detector::V_PENDING, WPBL_Bot_Detector::V_INCONCLUSIVE, WPBL_Bot_Detector::V_INCONCLUSIVE ) );
		$checked = 0;
		foreach ( (array) $rows as $r ) {
			if ( microtime( true ) - $t0 > 25 || $checked >= 25 ) {
				break;
			}
			if ( WPBL_Bot_Detector::V_INCONCLUSIVE === (int) $r->verified && get_transient( 'wpbl_fcr_wait_' . md5( $r->ip ) ) ) {
				continue;
			}
			++$checked;
			$domains = isset( $sigs[ $r->bot_name ] ) ? $sigs[ $r->bot_name ] : null;
			if ( ! $domains ) {
				$wpdb->update( $v, array( 'verified' => WPBL_Bot_Detector::V_UNVERIFIABLE ), array( 'id' => $r->id ) );
				continue;
			}
			list( $state, $host ) = self::fcrdns( $r->ip, $domains );
			if ( WPBL_Bot_Detector::V_INCONCLUSIVE === $state ) {
				set_transient( 'wpbl_fcr_wait_' . md5( $r->ip ), 1, 15 * MINUTE_IN_SECONDS );
			}
			$flags = array_filter( explode( ',', (string) $r->flags ) );
			if ( WPBL_Bot_Detector::V_FAKE === $state ) {
				$flags[] = 'fake_search';
				$risk    = max( 95, (int) $r->risk );
			} else {
				$flags = array_diff( $flags, array( 'fake_search' ) );
				$risk  = (int) $r->risk;
			}
			$wpdb->update( $v, array(
				'verified'  => $state,
				'rdns'      => $host,
				'rdns_done' => 1,
				'risk'      => min( 100, $risk ),
				'flags'     => substr( implode( ',', array_unique( $flags ) ), 0, 255 ),
			), array( 'id' => $r->id ) );
		}

		// 2) rDNS of active, unverified visitors (detects browsers coming from datacenters).
		if ( ! empty( $s['rdns_enrich'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, is_bot, risk, flags FROM %i WHERE rdns_done = 0 AND verified IN (0,4) ORDER BY hits DESC LIMIT 20', $v ) );
			foreach ( (array) $rows as $r ) {
				if ( microtime( true ) - $t0 > 40 ) {
					break;
				}
				$host = self::reverse( $r->ip );
				$dc   = $host && preg_match( WPBL_Bot_Signatures::datacenter_rdns_pattern(), $host ) ? 1 : 0;
				$data = array( 'rdns' => $host, 'rdns_done' => 1 );
				if ( $dc ) {
					$data['datacenter'] = 1;
					if ( ! $r->is_bot ) {
						$flags         = array_filter( explode( ',', (string) $r->flags ) );
						$flags[]       = 'datacenter';
						$data['flags'] = substr( implode( ',', array_unique( $flags ) ), 0, 255 );
						$data['risk']  = min( 100, (int) $r->risk + 20 );
					}
				}
				$wpdb->update( $v, $data, array( 'id' => $r->id ) );
			}
		}

		// 3) Remote geo (opt-in). Only visitors that could NOT be located locally (CDN/server headers or the
		// local .mmdb database) are ever sent to ip-api.com; already-located visitors are closed without any transfer.
		if ( 'api' === $s['geo_provider'] ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET geo_done = 1 WHERE geo_done = 0 AND country <> '' LIMIT 1000", $v ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ip, is_bot, risk, flags, country FROM %i WHERE geo_done = 0 AND country = '' ORDER BY hits DESC LIMIT 100", $v ) );
			if ( $rows ) {
				$unlocated = array();
				foreach ( $rows as $r ) {
					if ( '' === (string) $r->country ) {
						$unlocated[] = $r->ip;
					}
				}
				$res = WPBL_Geo::lookup_remote_batch( $unlocated );
				foreach ( $rows as $r ) {
					$data = array( 'geo_done' => 1 );
					if ( isset( $res[ $r->ip ] ) ) {
						$g = $res[ $r->ip ];
						if ( '' === $r->country && $g['country'] ) {
							$data['country'] = $g['country'];
						}
						$data['asn'] = substr( $g['asn'], 0, 160 );
						if ( $g['hosting'] ) {
							$data['datacenter'] = 1;
						}
						if ( ! $r->is_bot && ( $g['hosting'] || $g['proxy'] ) ) {
							$flags         = array_filter( explode( ',', (string) $r->flags ) );
							$flags[]       = $g['hosting'] ? 'datacenter' : 'proxy';
							$data['flags'] = substr( implode( ',', array_unique( $flags ) ), 0, 255 );
							$data['risk']  = min( 100, (int) $r->risk + ( $g['hosting'] ? 20 : 15 ) );
						}
					}
					$wpdb->update( $v, $data, array( 'id' => $r->id ) );
				}
			}
		} else {
			// Nothing to do remotely: mark as done so we do not rescan forever.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET geo_done = 1 WHERE geo_done = 0 LIMIT 1000', $v ) );
		}

		// 4) Behaviour-based flags from recent stats (404 floods).
		$r_t   = WPBL_Bot_DB::t( 'bot_requests' );
		$since = WPBL_Bot_DB::ago( HOUR_IN_SECONDS );
		$bad   = $wpdb->get_results( $wpdb->prepare( 'SELECT visitor_id, COUNT(*) c FROM %i WHERE ts >= %s AND status = 404 GROUP BY visitor_id HAVING c >= 15 LIMIT 200', $r_t, $since ) );
		foreach ( (array) $bad as $b ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, risk, flags FROM %i WHERE id = %d', $v, $b->visitor_id ) );
			if ( $row && strpos( $row->flags, 'many_404' ) === false ) {
				$wpdb->update( $v, array(
					'flags' => substr( trim( $row->flags . ',many_404', ',' ), 0, 255 ),
					'risk'  => min( 100, (int) $row->risk + 20 ),
				), array( 'id' => $row->id ) );
			}
		}

		WPBL_Bot_DB::enforce_row_cap( 10 );
		delete_transient( 'wpbl_maint_lock' );
	}

	/**
	 * Verify a single visitor right now (admin button).
	 */
	public static function verify_now( $visitor_id ) {
		global $wpdb;
		$v   = WPBL_Bot_DB::t( 'bot_visitors' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $v, $visitor_id ) );
		if ( ! $row ) {
			return null;
		}
		$id      = WPBL_Bot_Detector::identify( $row->ua );
		$host    = self::reverse( $row->ip );
		$data    = array( 'rdns' => $host, 'rdns_done' => 1 );
		if ( $id['verify'] ) {
			delete_transient( 'wpbl_fcr_' . md5( $row->ip . '|' . implode( ',', $id['verify'] ) ) );
			delete_transient( 'wpbl_resolver_ok' );
			list( $state, , $reason ) = self::fcrdns( $row->ip, $id['verify'], true );
			$data['verified']   = $state;
			$data['dns_reason'] = $reason;
			$flags            = array_filter( explode( ',', (string) $row->flags ) );
			if ( WPBL_Bot_Detector::V_FAKE === $state ) {
				$flags[]      = 'fake_search';
				$data['risk'] = max( 95, (int) $row->risk );
			} else {
				$flags = array_diff( $flags, array( 'fake_search' ) );
			}
			$data['flags'] = substr( implode( ',', array_unique( $flags ) ), 0, 255 );
		}
		if ( $host && preg_match( WPBL_Bot_Signatures::datacenter_rdns_pattern(), $host ) ) {
			$data['datacenter'] = 1;
		}
		$reason = isset( $data['dns_reason'] ) ? $data['dns_reason'] : '';
		unset( $data['dns_reason'] );
		$wpdb->update( $v, $data, array( 'id' => $row->id ) );
		$data['dns_reason'] = $reason;
		return $data;
	}

	/**
	 * Upgrade repair (2.5.0): before this version a DNS lookup that failed or timed out could label a real
	 * crawler as fake. Re-open every "fake" whose evidence was not conclusive (no hostname, or a hostname under
	 * the official domain whose confirmation failed), undo the automatic blocks made only for that reason and
	 * queue them for a new check.
	 *
	 * @return int Visitors repaired.
	 */
	public static function repair_false_fakes() {
		global $wpdb;
		$v     = WPBL_Bot_DB::t( 'bot_visitors' );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, ua, rdns, flags, risk FROM %i WHERE verified = %d LIMIT 5000', $v, WPBL_Bot_Detector::V_FAKE ) );
		$fixed = 0;
		$ips   = array();
		foreach ( (array) $rows as $r ) {
			$id     = WPBL_Bot_Detector::identify( $r->ua );
			$domain = false;
			$h      = strtolower( (string) $r->rdns );
			foreach ( (array) $id['verify'] as $d ) {
				if ( '' !== $h && ( $h === $d || substr( $h, - ( strlen( $d ) + 1 ) ) === '.' . $d ) ) {
					$domain = true;
				}
			}
			if ( '' !== $h && ! $domain ) {
				continue; // PTR of another domain: that one was a real, proven fake.
			}
			$a     = WPBL_Bot_Detector::analyze( array( 'ua' => $r->ua ) );
			$flags = array_diff( array_filter( explode( ',', (string) $r->flags ) ), array( 'fake_search' ) );
			$wpdb->update( $v, array(
				'verified' => WPBL_Bot_Detector::V_INCONCLUSIVE,
				'flags'    => substr( implode( ',', $flags ), 0, 255 ),
				'risk'     => min( (int) $r->risk, max( (int) $a['risk'], 0 ) ),
			), array( 'id' => $r->id ) );
			$ips[ $r->ip ] = true;
			++$fixed;
		}
		if ( $ips ) {
			WPBL_Bot_Rules::compile_lists();
		}
		update_option( 'wpbl_dns_repaired', array( 't' => time(), 'n' => $fixed ), false );
		return $fixed;
	}
}
