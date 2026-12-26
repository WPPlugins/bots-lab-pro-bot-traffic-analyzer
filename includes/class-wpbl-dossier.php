<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Threat dossiers: what the dangerous bots do on the site, explained.
 *
 * Every request of a dangerous visitor (risk >= 75 or fake search engine) is classified into a
 * behaviour (looking for vulnerable files, attacking the login, injecting code, listing users,
 * copying content, spam…). From there: how many times they come in, how long they stay (sessions
 * with a 30-minute gap), the pages they visit and everything they try, request by request.
 */
class WPBL_Dossier {

	const GAP = 1800; // A new session after 30 minutes without requests.

	/** Behaviour of a request. Groups: attack, spam, scrape, noise. */
	public static function behaviour( $method, $path, $qs, $status ) {
		$p  = strtolower( (string) $path );
		$q  = strtolower( rawurldecode( (string) $qs ) );
		$pq = $p . '?' . $q;
		$m  = strtoupper( (string) $method );
		if ( preg_match( '~(union(\s|\+|%20)+select|select.+from|sleep\(|benchmark\(|<script|javascript:|\.\./|\.\.%2f|etc/passwd|base64_decode|eval\(|concat\(|information_schema|cmd=|exec\(|system\(|passthru|wget\s|curl\s|\$\{jndi|\'\s*(or|and)\s+[\'"\d]|\bor\s+1=1|--\s*$|xp_cmdshell|waitfor\s+delay)~', $pq ) ) {
			return 'payload';
		}
		if ( false !== strpos( $p, 'xmlrpc.php' ) ) {
			return 'xmlrpc';
		}
		if ( preg_match( '~wp-login\.php|/login/?$|/wp-signup\.php~', $p ) ) {
			return 'POST' === $m ? 'login' : 'login_page';
		}
		if ( preg_match( '~/wp-json/wp/v2/users|[?&]author=\d~', $pq ) || preg_match( '~(^|&)author=\d~', $q ) ) {
			return 'users';
		}
		if ( preg_match( '~\.(env|git|svn|hg|htaccess|htpasswd|ds_store|sql|bak|backup|old|orig|save|swp|tar|tgz|gz|zip|rar|7z|log|ini|conf|cfg|yml|yaml|pem|key)(/|$)|/\.(git|svn|env|aws|ssh)|wp-config|phpmyadmin|/pma/|adminer|/vendor/|/cgi-bin|phpinfo|shell|webshell|eval-stdin|/(wso|alfa|c99|r57|up|upload|uploader|bypass|mini|indoxploit|marijuana|xleet)\.php|/wp-content/uploads/.+\.ph(p\d?|tml)|/wp-includes/.+\.php|/wp-content/plugins/[^/]+/.+\.php|setup-config\.php|install\.php|/\.well-known/.+\.php|^/wp-content/(plugins|themes)/[^.]*/$|/(readme|changelog|license)\.(txt|html|md)$|/(temp|tmp)/update_extract~', $p ) ) {
			return 'probe';
		}
		if ( 0 === strpos( $p, '/wp-admin' ) && false === strpos( $p, 'admin-ajax.php' ) ) {
			return 'admin';
		}
		// Any other PHP file is not part of a normal WordPress visit: backdoors, old scripts, other CMSs.
		if ( preg_match( '~\.(php\d?|phtml|suspected)$~', $p ) && ! preg_match( '~^/(index|wp-cron|wp-comments-post|wp-trackback|wp-links-opml|wp-activate)\.php$|/wp-admin/(admin-ajax|admin-post|async-upload)\.php$~', $p ) ) {
			return 'probe';
		}
		if ( 'POST' === $m ) {
			if ( 0 === strpos( $p, '/wp-json' ) ) {
				return 'api';
			}
			return preg_match( '~add-to-cart|/cart|/checkout|wc-ajax~', $pq ) ? 'cart' : 'form';
		}
		if ( preg_match( '~add-to-cart|/cart/?$|/checkout|wc-ajax~', $pq ) ) {
			return 'cart';
		}
		if ( preg_match( '~(^|&)s=~', $q ) ) {
			return 'search';
		}
		if ( 404 === (int) $status ) {
			return 'notfound';
		}
		if ( preg_match( '~\.(css|js|mjs|png|jpe?g|gif|svg|webp|avif|woff2?|ttf|eot|ico|map|mp4|webm|pdf)$~', $p ) ) {
			return 'asset';
		}
		if ( 0 === strpos( $p, '/wp-json' ) ) {
			return 'api';
		}
		if ( preg_match( '~/feed/?$|sitemap|robots\.txt$~', $p ) ) {
			return 'feed';
		}
		return 'content';
	}

	public static function group( $b ) {
		switch ( $b ) {
			case 'payload':
			case 'xmlrpc':
			case 'login':
			case 'login_page':
			case 'users':
			case 'probe':
			case 'admin':
				return 'attack';
			case 'form':
			case 'cart':
			case 'search':
				return 'spam';
			case 'notfound':
				return 'noise';
			default:
				return 'scrape';
		}
	}

	private static function since( $period ) {
		$map = array( '24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS );
		return $map[ $period ] ?? 7 * DAY_IN_SECONDS;
	}

	private static function enforced( $r ) {
		return in_array( $r['action'], array( 'block', 'ban', 'challenge', 'throttle' ), true ) && empty( $r['simulated'] );
	}

	private static function would( $r ) {
		return in_array( $r['action'], array( 'block', 'ban', 'challenge', 'throttle' ), true ) && ! empty( $r['simulated'] );
	}

	/** Sessions from requests in time order: count, time inside the site, longest. */
	private static function sessions( array $times ) {
		$out = array();
		$cur = null;
		foreach ( $times as $t ) {
			if ( ! $cur || $t - $cur['end'] > self::GAP ) {
				if ( $cur ) {
					$out[] = $cur;
				}
				$cur = array( 'start' => $t, 'end' => $t, 'hits' => 0 );
			}
			$cur['end'] = $t;
			$cur['hits']++;
		}
		if ( $cur ) {
			$out[] = $cur;
		}
		return $out;
	}

	/** Summary of every dangerous bot in the period. */
	public static function overview( $period = '7d' ) {
		global $wpdb;
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$span = self::since( $period );
		$from = WPBL_Bot_DB::ago( $span );

		$bots = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, ua, bot_name, browser, os, category, is_bot, verified, risk, flags, country, asn, rdns, datacenter, first_seen, last_seen, hits, sessions, pages_404, login_posts, blocked, last_action, last_path
			FROM %i WHERE last_seen >= %s AND (risk >= 75 OR verified = 3) AND verified <> 2
			ORDER BY verified = 3 DESC, risk DESC, hits DESC LIMIT 60', $v, $from ), ARRAY_A );

		$beh_total = array();
		$grp_time  = array();
		$paths     = array();
		$countries = array();
		$nets      = array();
		$tot       = array( 'bots' => count( $bots ), 'hits' => 0, 'time' => 0, 'pages' => 0, 'sessions' => 0, 'blocked' => 0, 'would' => 0, 'open' => 0, 'rt' => 0, 'attack' => 0 );
		$bucket    = $span <= DAY_IN_SECONDS ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$off       = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$start     = (int) ( floor( ( time() - $span + $off ) / $bucket ) * $bucket ) - $off;
		$nb        = (int) ceil( ( time() - $start ) / $bucket );
		$all_pages = array();
		$heat      = array_fill( 0, 7, array_fill( 0, 24, 0 ) );

		if ( $bots ) {
			$ids  = array_map( 'intval', wp_list_pluck( $bots, 'id' ) );
			$reqs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT visitor_id, ts, method, path, qs, status, action, simulated, rt_ms, w FROM %i WHERE visitor_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND ts >= %s ORDER BY id ASC LIMIT 40000", $r, ...array_merge( $ids, array( $from ) ) ), ARRAY_A );
			$by   = array();
			foreach ( $reqs as $q ) {
				$by[ (int) $q['visitor_id'] ][] = $q;
			}
			foreach ( $bots as &$b ) {
				$list  = $by[ (int) $b['id'] ] ?? array();
				$times = array();
				$beh   = array();
				$pg    = array();
				$days  = array_fill( 0, $nb, 0 );
				$st    = array( 'hits' => 0, 'blocked' => 0, 'would' => 0, 'rt' => 0 );
				$top   = array();
				foreach ( $list as $q ) {
					$w   = max( 1, (int) $q['w'] );
					$t   = strtotime( $q['ts'] . ' UTC' );
					$k   = self::behaviour( $q['method'], $q['path'], $q['qs'], $q['status'] );
					$g   = self::group( $k );
					$i   = (int) floor( ( $t - $start ) / $bucket );
					$times[]      = $t;
					$beh[ $k ]    = ( $beh[ $k ] ?? 0 ) + $w;
					$st['hits']  += $w;
					$st['rt']    += (int) $q['rt_ms'] * $w;
					if ( self::enforced( $q ) ) {
						$st['blocked'] += $w;
					} elseif ( self::would( $q ) ) {
						$st['would'] += $w;
					}
					if ( 'asset' !== $k ) {
						$pg[ $q['path'] ] = 1;
						$all_pages[ $q['path'] ] = 1;
					}
					if ( $i >= 0 && $i < $nb ) {
						$days[ $i ] += $w;
						$grp_time[ $g ][ $i ] = ( $grp_time[ $g ][ $i ] ?? 0 ) + $w;
					}
					$beh_total[ $k ] = ( $beh_total[ $k ] ?? 0 ) + $w;
					$heat[ ( (int) gmdate( 'N', $t + $off ) ) - 1 ][ (int) gmdate( 'G', $t + $off ) ] += $w;
					if ( 'asset' !== $k ) {
						$pk = $q['path'];
						if ( ! isset( $paths[ $pk ] ) ) {
							$paths[ $pk ] = array( 'path' => $pk, 'n' => 0, 'bots' => array(), 'beh' => array(), 'last' => 0 );
						}
						$paths[ $pk ]['n']                    += $w;
						$paths[ $pk ]['bots'][ $b['id'] ]      = 1;
						$paths[ $pk ]['beh'][ $k ]             = ( $paths[ $pk ]['beh'][ $k ] ?? 0 ) + $w;
						$paths[ $pk ]['last']                  = max( $paths[ $pk ]['last'], $t );
						$top[ $pk ]                            = ( $top[ $pk ] ?? 0 ) + $w;
					}
				}
				$ses  = self::sessions( $times );
				$time = 0;
				$long = 0;
				foreach ( $ses as $s ) {
					$d     = $s['end'] - $s['start'];
					$time += $d;
					$long  = max( $long, $d );
				}
				arsort( $beh );
				arsort( $top );
				$b['period'] = array(
					'hits'     => $st['hits'],
					'sessions' => count( $ses ),
					'time'     => $time,
					'longest'  => $long,
					'pages'    => count( $pg ),
					'blocked'  => $st['blocked'],
					'would'    => $st['would'],
					'rt'       => $st['rt'],
					'first'    => $times ? min( $times ) : 0,
					'last'     => $times ? max( $times ) : 0,
					'beh'      => $beh,
					'top'      => array_slice( array_keys( $top ), 0, 3 ),
					'spark'    => $days,
				);
				$b['listed'] = WPBL_Bot_Rules::list_lookup( $b['ip'] ) ? 1 : 0;
				$b['flags']  = array_values( array_filter( explode( ',', (string) $b['flags'] ) ) );
				$tot['hits']     += $st['hits'];
				$tot['time']     += $time;
				$tot['sessions'] += count( $ses );
				$tot['blocked']  += $st['blocked'];
				$tot['would']    += $st['would'];
				$tot['rt']       += $st['rt'];
				if ( ! $b['listed'] && ! $st['blocked'] ) {
					$tot['open']++;
				}
				$c               = $b['country'] ? $b['country'] : '—';
				$countries[ $c ] = ( $countries[ $c ] ?? 0 ) + $st['hits'];
				$net             = WPBL_IP::network_of( $b['ip'] );
				$nets[ $net ]    = ( $nets[ $net ] ?? 0 ) + 1;
			}
			unset( $b );
			// Only bots with activity in the period (old requests may have been cleaned up).
			$bots        = array_values( array_filter( $bots, function ( $b ) {
				return $b['period']['hits'] > 0;
			} ) );
			$tot['bots'] = count( $bots );
		}
		$tot['pages'] = count( $all_pages );
		foreach ( $beh_total as $k => $n ) {
			if ( 'attack' === self::group( $k ) ) {
				$tot['attack'] += $n;
			}
		}
		arsort( $beh_total );
		arsort( $countries );
		arsort( $nets );
		uasort( $paths, function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		} );
		$top_paths = array();
		foreach ( array_slice( $paths, 0, 15 ) as $p ) {
			arsort( $p['beh'] );
			$top_paths[] = array( 'path' => $p['path'], 'n' => $p['n'], 'bots' => count( $p['bots'] ), 'beh' => (string) key( $p['beh'] ), 'last' => $p['last'] );
		}
		$timeline = array( 't' => array() );
		foreach ( array( 'attack', 'spam', 'scrape', 'noise' ) as $g ) {
			$timeline[ $g ] = array();
		}
		for ( $i = 0; $i < $nb; $i++ ) {
			$timeline['t'][] = $start + $i * $bucket;
			foreach ( array( 'attack', 'spam', 'scrape', 'noise' ) as $g ) {
				$timeline[ $g ][] = (int) ( $grp_time[ $g ][ $i ] ?? 0 );
			}
		}
		return array(
			'period'    => $period,
			'bucket'    => $bucket,
			'totals'    => $tot,
			'behaviour' => $beh_total,
			'timeline'  => $timeline,
			'heat'      => $heat,
			'paths'     => $top_paths,
			'countries' => array_slice( $countries, 0, 8, true ),
			'networks'  => array_slice( array_filter( $nets, function ( $n ) {
				return $n > 1;
			} ), 0, 6, true ),
			'bots'      => $bots,
			'mode'      => WPBL_Firewall::settings()['mode'],
		);
	}

	/** Full dossier of one visitor: every session, page and request, explained. */
	public static function bot( $id ) {
		global $wpdb;
		$v   = WPBL_Bot_DB::t( 'bot_visitors' );
		$r   = WPBL_Bot_DB::t( 'bot_requests' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $v, absint( $id ) ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'nf', __( 'Visitante no encontrado.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$reqs = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT q.id, q.ts, q.method, q.path, q.qs, q.status, q.referer, q.action, q.simulated, q.rule_id, q.rt_ms, q.w, ru.name rule
			FROM %i q LEFT JOIN %i ru ON ru.id = q.rule_id WHERE q.visitor_id = %d ORDER BY q.id DESC LIMIT 3000', $r, WPBL_Bot_DB::t( 'bot_rules' ), $row['id'] ), ARRAY_A ) );

		$beh      = array();
		$pages    = array();
		$rules    = array();
		$status   = array();
		$methods  = array();
		$times    = array();
		$events   = array();
		$tot      = array( 'hits' => 0, 'blocked' => 0, 'would' => 0, 'rt' => 0, 'errors' => 0 );
		$off      = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$hours    = array_fill( 0, 24, 0 );
		$attempts = array();
		foreach ( $reqs as $q ) {
			$w = max( 1, (int) $q['w'] );
			$t = strtotime( $q['ts'] . ' UTC' );
			$k = self::behaviour( $q['method'], $q['path'], $q['qs'], $q['status'] );
			$times[] = $t;
			$beh[ $k ]                 = ( $beh[ $k ] ?? 0 ) + $w;
			$status[ $q['status'] ]    = ( $status[ $q['status'] ] ?? 0 ) + $w;
			$methods[ $q['method'] ]   = ( $methods[ $q['method'] ] ?? 0 ) + $w;
			$hours[ (int) gmdate( 'G', $t + $off ) ] += $w;
			$tot['hits'] += $w;
			$tot['rt']   += (int) $q['rt_ms'] * $w;
			if ( (int) $q['status'] >= 400 ) {
				$tot['errors'] += $w;
			}
			if ( self::enforced( $q ) ) {
				$tot['blocked'] += $w;
			} elseif ( self::would( $q ) ) {
				$tot['would'] += $w;
			}
			if ( $q['rule'] ) {
				$rules[ $q['rule'] ] = ( $rules[ $q['rule'] ] ?? 0 ) + $w;
			}
			$pk = $q['path'];
			if ( ! isset( $pages[ $pk ] ) ) {
				$pages[ $pk ] = array( 'path' => $pk, 'n' => 0, 'beh' => $k, 'status' => array(), 'methods' => array(), 'first' => $t, 'last' => $t );
			}
			$pages[ $pk ]['n']                         += $w;
			$pages[ $pk ]['status'][ $q['status'] ]    = 1;
			$pages[ $pk ]['methods'][ $q['method'] ]   = 1;
			$pages[ $pk ]['last']                       = $t;
			if ( 'attack' === self::group( $k ) && $q['qs'] && count( $attempts ) < 30 ) {
				$attempts[] = array( 't' => $t, 'beh' => $k, 'method' => $q['method'], 'path' => $q['path'], 'qs' => mb_substr( (string) $q['qs'], 0, 300 ), 'status' => (int) $q['status'] );
			}
			$events[] = array(
				't'      => $t,
				'method' => $q['method'],
				'path'   => $q['path'],
				'qs'     => mb_substr( (string) $q['qs'], 0, 200 ),
				'status' => (int) $q['status'],
				'beh'    => $k,
				'action' => $q['action'],
				'sim'    => (int) $q['simulated'],
				'rule'   => (string) $q['rule'],
				'rt'     => (int) $q['rt_ms'],
				'ref'    => mb_substr( (string) $q['referer'], 0, 160 ),
				'w'      => $w,
			);
		}

		// Sessions with their pages, time and what they did.
		$ses = array();
		$cur = null;
		foreach ( $events as $e ) {
			if ( ! $cur || $e['t'] - $cur['end'] > self::GAP ) {
				if ( $cur ) {
					$ses[] = $cur;
				}
				$cur = array( 'start' => $e['t'], 'end' => $e['t'], 'hits' => 0, 'entry' => $e['path'], 'exit' => $e['path'], 'beh' => array(), 'pages' => array(), 'blocked' => 0 );
			}
			$cur['end']               = $e['t'];
			$cur['exit']              = $e['path'];
			$cur['hits']             += $e['w'];
			$cur['beh'][ $e['beh'] ]  = ( $cur['beh'][ $e['beh'] ] ?? 0 ) + $e['w'];
			$cur['pages'][ $e['path'] ] = 1;
			if ( in_array( $e['action'], array( 'block', 'ban', 'challenge', 'throttle' ), true ) && ! $e['sim'] ) {
				$cur['blocked'] += $e['w'];
			}
		}
		if ( $cur ) {
			$ses[] = $cur;
		}
		$time = 0;
		$long = 0;
		foreach ( $ses as &$s ) {
			$s['dur']   = $s['end'] - $s['start'];
			$s['pages'] = count( $s['pages'] );
			arsort( $s['beh'] );
			$time += $s['dur'];
			$long  = max( $long, $s['dur'] );
		}
		unset( $s );

		arsort( $beh );
		arsort( $rules );
		arsort( $status );
		uasort( $pages, function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		} );
		$pages = array_map( function ( $p ) {
			$p['status']  = array_keys( $p['status'] );
			$p['methods'] = array_keys( $p['methods'] );
			return $p;
		}, array_values( array_slice( $pages, 0, 200 ) ) );

		$net_cnt = 0;
		if ( ! WPBL_IP::is_v6( $row['ip'] ) ) {
			$prefix  = implode( '.', array_slice( explode( '.', $row['ip'] ), 0, 3 ) ) . '.';
			$net_cnt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT ip) FROM %i WHERE ip LIKE %s AND (risk >= 75 OR verified = 3)', $v, $wpdb->esc_like( $prefix ) . '%' ) );
		}
		$row['flags'] = array_values( array_filter( explode( ',', (string) $row['flags'] ) ) );
		$listed       = WPBL_Bot_Rules::list_lookup( $row['ip'] );

		return array(
			'visitor'  => $row,
			'listed'   => $listed ? $listed : null,
			'totals'   => array_merge( $tot, array( 'sessions' => count( $ses ), 'time' => $time, 'longest' => $long, 'pages' => count( $pages ), 'first' => $times ? min( $times ) : 0, 'last' => $times ? max( $times ) : 0 ) ),
			'behaviour' => $beh,
			'sessions' => array_slice( array_reverse( $ses ), 0, 40 ),
			'pages'    => $pages,
			'events'   => array_slice( array_reverse( $events ), 0, 400 ),
			'attempts' => array_reverse( $attempts ),
			'rules'    => $rules,
			'status'   => $status,
			'methods'  => $methods,
			'hours'    => $hours,
			'network'  => array( 'net' => WPBL_IP::network_of( $row['ip'] ), 'dangerous' => $net_cnt ),
			'mode'     => WPBL_Firewall::settings()['mode'],
		);
	}
}
