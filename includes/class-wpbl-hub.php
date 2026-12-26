<?php
/**
 * Agency panel (Bots Lab Pro): control 5, 50 or 100 websites from one WordPress.
 *
 *  - Every site with Bots Lab Pro exposes a small signed REST endpoint (summary + a few remote actions).
 *    The connection code holds the site address and a secret key; requests are signed with HMAC-SHA256
 *    and a timestamp, so the key never travels and an old request cannot be replayed.
 *  - The agency site keeps the list of connected sites, fetches all of them in parallel and shows the
 *    status of each one (protection level, attacks, mode, autopilot, last contact).
 *  - In a WordPress multisite network, the sites of the network appear on their own (no code needed).
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Hub {



	/* ==================================================================
	 * Agent side (every site)
	 * ================================================================== */

	/** Status of this site (also used for the sites of a multisite network). */
	public static function summary() {
		global $wpdb;
		$r   = WPBL_Bot_DB::t( 'bot_requests' );
		$c   = WPBL_Threat_Intel::compare( 7 );
		$lv  = WPBL_Threat_Intel::level();
		$s   = WPBL_Firewall::settings();
		$o   = WPBL_Threats::overview();
		$day = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(w),0) n, COALESCE(SUM(w * (is_bot = 1)),0) bots, COALESCE(SUM(w * (action IN ('block','ban','throttle','challenge') AND simulated = 0)),0) stopped FROM %i WHERE ts >= %s", $r, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ), ARRAY_A );
		$sp  = array_fill( 0, 24, 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((UNIX_TIMESTAMP(%s) - UNIX_TIMESTAMP(ts)) / 3600) h, SUM(w * (risk >= 50 OR action <> 'allow')) n FROM %i WHERE ts >= %s GROUP BY h", WPBL_Bot_DB::now(), $r, WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ), ARRAY_A ) as $h ) {
			$i = 23 - (int) $h['h'];
			if ( $i >= 0 && $i < 24 ) {
				$sp[ $i ] = (int) $h['n'];
			}
		}
		return array(
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'       => home_url( '/' ),
			'admin'     => admin_url( 'admin.php?page=wpbl-shield' ),
			'version'   => WPBL_VERSION,
			'wp'        => get_bloginfo( 'version' ),
			'mode'      => $s['mode'],
			'autopilot' => false,
			'healthy'   => false,
			'score'     => (int) $o['score'],
			'unlisted'  => (int) $o['counts']['unlisted'],
			'level'     => (int) $lv['level'],
			'hostile15' => (int) $lv['now'],
			'day'       => array( 'requests' => (int) $day['n'], 'bots' => (int) $day['bots'], 'stopped' => (int) $day['stopped'] ),
			'week'      => array(
				'requests' => $c['requests'],
				'attacks'  => $c['attacks'],
				'stopped'  => $c['stopped'],
				'logins'   => $c['logins'],
				'auto'     => $c['auto'],
			),
			'spark'     => $sp,
			'woo'       => WPBL_Woo::active(),
			'license'   => true,
			't'         => time(),
		);
	}

	/* ==================================================================
	 * Agency side
	 * ================================================================== */


	/** Sites of this multisite network that run Bots Lab Pro (their own tables exist). */
	public static function network() {
		if ( ! is_multisite() || ! is_super_admin() || ! function_exists( 'get_sites' ) ) {
			return array();
		}
		global $wpdb;
		$out = array();
		foreach ( get_sites( array( 'number' => 200, 'deleted' => 0, 'archived' => 0 ) ) as $site ) {
			if ( (int) $site->blog_id === get_current_blog_id() ) {
				continue;
			}
			switch_to_blog( $site->blog_id );
			$t = WPBL_Bot_DB::t( 'bot_requests' );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) {
				$cache = get_transient( 'wpbl_hub_local' );
				if ( ! is_array( $cache ) ) {
					WPBL_Firewall::flush_settings();
					try {
						$cache = self::summary();
					} catch ( \Throwable $e ) {
						$cache = array( 'error' => $e->getMessage() );
					}
					set_transient( 'wpbl_hub_local', $cache, 5 * MINUTE_IN_SECONDS );
				}
				$cache['network'] = (int) $site->blog_id;
				$out[]            = $cache;
			}
			restore_current_blog();
		}
		WPBL_Firewall::flush_settings();
		return $out;
	}

	/** Everything the agency panel shows. */
	public static function panel( $fresh = false ) {
		$sites = array();
		$st    = array(); // Connecting other sites is part of Bots Lab Pro.
		$rows  = array();
		$self  = get_transient( 'wpbl_hub_self' );
		if ( ! is_array( $self ) || $fresh ) {
			$self = self::summary();
			set_transient( 'wpbl_hub_self', $self, MINUTE_IN_SECONDS );
		}
		$self['id']   = 'self';
		$self['self'] = 1;
		$rows[]       = $self;
		foreach ( self::network() as $n ) {
			$n['id'] = 'net' . $n['network'];
			$rows[]  = $n;
		}
		foreach ( $sites as $id => $s ) {
			$x             = $st[ $id ] ?? array( 'error' => __( 'Sin datos todavía', 'bots-lab-pro-bot-traffic-analyzer' ) );
			$x['id']       = $id;
			$x['label']    = $s['name'];
			$x['site_url'] = $s['url'];
			$x['tags']     = $s['tags'] ?? '';
			$x['added']    = $s['added'];
			$rows[]        = $x;
		}
		$tot = array( 'sites' => count( $rows ), 'ok' => 0, 'risk' => 0, 'offline' => 0, 'monitor' => 0, 'attack' => 0, 'requests' => 0, 'attacks' => 0, 'stopped' => 0, 'auto' => 0 );
		foreach ( $rows as $x ) {
			if ( ! empty( $x['error'] ) ) {
				$tot['offline']++;
				continue;
			}
			$risk = 'protect' !== $x['mode'] || $x['score'] < 70 || $x['level'] >= 4 || ( $x['autopilot'] && ! $x['healthy'] );
			$tot[ $risk ? 'risk' : 'ok' ]++;
			$tot['monitor']  += 'protect' !== $x['mode'] ? 1 : 0;
			$tot['attack']   += $x['level'] >= 4 ? 1 : 0;
			$tot['requests'] += (int) $x['week']['requests']['cur'];
			$tot['attacks']  += (int) $x['week']['attacks']['cur'];
			$tot['stopped']  += (int) $x['week']['stopped']['cur'];
			$tot['auto']     += (int) $x['week']['auto']['cur'];
		}
		return array(
			'rows'      => $rows,
			'totals'    => $tot,
			'code'      => '',
			'seen'      => 0,
			'multisite' => is_multisite(),
		);
	}
}
