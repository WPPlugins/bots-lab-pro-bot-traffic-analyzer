<?php
/**
 * WooCommerce: detects automated abuse of the shop (price checks, product scraping, search and filter
 * abuse, automated checkouts, coupon testing, AJAX abuse, cart automation, stock hoarding, fake accounts
 * and review spam), failed payments (card testing) and the revenue at risk, compared with the previous
 * period. Analysis only; the protection lives in WPBL_Woo_Guard and WPBL_Woo_Fraud.
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Woo {

	/** Types of abuse with their default protection (limit = requests per IP and window). */
	public static function types() {
		return array(
			'price'    => array( 'limit' => 60, 'window' => 10, 'ban' => 60 ),
			'scrape'   => array( 'limit' => 120, 'window' => 10, 'ban' => 60 ),
			'search'   => array( 'limit' => 40, 'window' => 5, 'ban' => 30 ),
			'checkout' => array( 'limit' => 8, 'window' => 10, 'ban' => 120 ),
			'coupon'   => array( 'limit' => 6, 'window' => 10, 'ban' => 120 ),
			'ajax'     => array( 'limit' => 150, 'window' => 5, 'ban' => 30 ),
			'cart'     => array( 'limit' => 30, 'window' => 5, 'ban' => 60 ),
			'stock'    => array( 'limit' => 6, 'window' => 10, 'ban' => 120 ),
			'account'  => array( 'limit' => 6, 'window' => 10, 'ban' => 120 ),
			'review'   => array( 'limit' => 5, 'window' => 10, 'ban' => 240 ),
		);
	}

	public static function active() {
		return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
	}

	/**
	 * Payment gateways, webhooks and integrations: never counted, never filtered.
	 *
	 * Endpoints taken from the gateways' own code: WooCommerce core (wc-api, REST v1-v3), Stripe
	 * (wc-ajax=wc_stripe_*, /wc-stripe/), WooPayments (wc-ajax=wcpay_*, /payments/, /wcpay/),
	 * PayPal Payments (wc-ajax=ppc-*, /paypal/v1/, /wc/v3/wc_paypal), Square (wc-ajax=square_*),
	 * Mollie (/mollie/v1/), Braintree and Amazon Pay.
	 */
	public static function default_safe() {
		return implode( "\n", self::safe_list() );
	}

	public static function safe_list() {
		return array( '/wc-api/', 'wc-api=', '/wp-json/wc/v1/', '/wp-json/wc/v2/', '/wp-json/wc/v3/', '/wp-json/wc-analytics/', '/wp-json/wc-stripe/', '/wp-json/wc-paypal/', '/wp-json/paypal/v1/', '/wp-json/wcpay/', '/wp-json/payments/', '/wp-json/mollie/v1/', 'wc-ajax=wc_stripe', 'wc-ajax=wcpay', 'wc-ajax=ppc-', 'wc-ajax=square_', 'wc-ajax=wc_braintree', 'wc-ajax=amazon_pay' );
	}

	public static function is_safe( $path, $qs, $safe = null ) {
		$safe = null === $safe ? self::default_safe() : $safe;
		$q    = strtolower( rawurldecode( (string) $qs ) );
		$uri  = strtolower( (string) $path ) . ( '' !== $q ? '?' . $q : '' );
		// Plain permalinks: ?rest_route=/wc/v3/... is the same endpoint as /wp-json/wc/v3/...
		if ( preg_match( '~(?:^|&)rest_route=(/[^&]*)~', $q, $rm ) ) {
			$uri .= ' /wp-json' . $rm[1];
		}
		foreach ( preg_split( '/\R/', strtolower( (string) $safe ) ) as $s ) {
			$s = trim( $s );
			if ( '' !== $s && ( false !== strpos( $uri, $s ) || ( 0 === strpos( $s, '/?' ) && false !== strpos( $uri, substr( $s, 2 ) ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an admin-ajax.php action belongs to WooCommerce or a shop extension. Any other
	 * admin-ajax call (contact forms, page builders, other plugins) is not shop traffic.
	 */
	public static function is_shop_ajax( $action ) {
		$action = strtolower( (string) $action );
		if ( '' === $action ) {
			return false;
		}
		if ( preg_match( '~^(woocommerce_|wc_|wcpay|yith_wc|yith_woocompare|xoo_wsc|wcpa_|wpc_|woosq_|woosc_|woosw_)~', $action ) ) {
			return true;
		}
		$known = array( 'woodmart_ajax_add_to_cart', 'woodmart_ajax_search', 'woodmart_quick_view', 'woodmart_get_products_shortcode', 'woodmart_get_products_tab_shortcode', 'woodmart_update_cart_item', 'flatsome_quickview', 'flatsome_ajax_add_to_cart', 'flatsome_ajax_search_products', 'porto_add_to_cart', 'porto_product_quickview', 'astra_add_cart_single_product', 'basel_ajax_add_to_cart', 'ajax_add_to_cart', 'add_to_cart', 'get_variation', 'get_refreshed_fragments', 'elementor_menu_cart_fragments', 'ux_quickview' );
		/**
		 * Filters the admin-ajax actions counted as shop traffic.
		 *
		 * @param string[] $known Action names.
		 */
		$known = (array) apply_filters( 'wpbl_woo_ajax_actions', $known );
		return in_array( $action, $known, true );
	}

	/** Whether a post ID is a WooCommerce product (cached per request). */
	public static function is_product( $id ) {
		static $c = array();
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		if ( ! isset( $c[ $id ] ) ) {
			$c[ $id ] = 'product' === get_post_type( $id );
		}
		return $c[ $id ];
	}

	/** Type of shop request ('' = not a shop request). */
	public static function classify( $method, $path, $qs, $ajax_action = null ) {
		$p = strtolower( (string) $path );
		$q = strtolower( rawurldecode( (string) $qs ) );
		$m = strtoupper( (string) $method );
		$ajax = preg_match( '~(?:^|&)wc-ajax=([a-z0-9_\-]+)~', $q, $am ) ? $am[1] : '';

		// admin-ajax.php: only WooCommerce and shop-extension actions are shop traffic. The action
		// comes from the query string or, live, from the request body ($ajax_action).
		if ( preg_match( '~/wp-admin/admin-ajax\.php$~', $p ) ) {
			$act = null !== $ajax_action ? (string) $ajax_action : ( preg_match( '~(?:^|&)action=([a-z0-9_\-]+)~', $q, $xm ) ? $xm[1] : '' );
			if ( ! self::is_shop_ajax( $act ) ) {
				return '';
			}
			if ( false !== strpos( $act, 'add_to_cart' ) || false !== strpos( $act, 'update_cart' ) ) {
				return preg_match( '~(?:^|&)quantity=(\d+)~', $q, $qm ) && (int) $qm[1] >= 10 ? 'stock' : 'cart';
			}
			if ( false !== strpos( $act, 'coupon' ) ) {
				return 'coupon';
			}
			return 'ajax';
		}

		if ( 'POST' === $m && preg_match( '~/wp-comments-post\.php$~', $p ) ) {
			// Only comments on products are shop reviews; comments on posts and pages are not shop traffic.
			return preg_match( '~(?:^|&)comment_post_id=(\d+)~', $q, $cm ) && self::is_product( (int) $cm[1] ) ? 'review' : '';
		}
		if ( preg_match( '~/(my-account|mi-cuenta)/(lost-password|registro|register)~', $p ) || ( 'POST' === $m && preg_match( '~/(my-account|mi-cuenta)(/|$)~', $p ) ) || preg_match( '~(?:^|&)(action=register|register=)~', $q ) ) {
			return 'account';
		}
		if ( preg_match( '~(?:^|&)quantity=(\d+)~', $q, $qm ) && (int) $qm[1] >= 10 && ( false !== strpos( $q, 'add-to-cart=' ) || 'add_to_cart' === $ajax ) ) {
			return 'stock';
		}
		if ( false !== strpos( $ajax, 'coupon' ) || false !== strpos( $q, 'coupon_code=' ) || preg_match( '~/wc/store(/v\d)?/cart/(apply|remove)-coupon~', $p ) ) {
			return 'coupon';
		}
		if ( 'checkout' === $ajax || preg_match( '~/wc/store(/v\d)?/checkout~', $p ) || ( 'POST' === $m && preg_match( '~/(checkout|finalizar-compra|pagar|order-pay)(/|$)~', $p ) ) ) {
			return 'checkout';
		}
		if ( in_array( $ajax, array( 'add_to_cart', 'remove_from_cart', 'update_order_review', 'update_shipping_method' ), true ) || false !== strpos( $q, 'add-to-cart=' ) || preg_match( '~/wc/store(/v\d)?/(cart|batch)~', $p ) ) {
			return 'cart';
		}
		if ( 'get_variation' === $ajax || preg_match( '~/wc/store(/v\d)?/products~', $p ) || preg_match( '~/wp-json/wc/v\d/products~', $p ) ) {
			return 'price';
		}
		if ( '' !== $ajax ) {
			return 'ajax';
		}
		if ( preg_match( '~(?:^|&)(s=[^&]*&post_type=product|post_type=product&s=|filter_[a-z0-9_\-]+=|query_type_[a-z0-9_\-]+=|min_price=|max_price=|rating_filter=|orderby=(price|price-desc|popularity|rating|date))~', $q ) || preg_match( '~/(product-category|categoria-producto|product-tag|etiqueta-producto)/~', $p ) && '' !== $q ) {
			return 'search';
		}
		if ( preg_match( '~^/(product|producto|productos|shop|tienda|store)(/|$)~', $p ) ) {
			return 'scrape';
		}
		return '';
	}

	private static function span( $period ) {
		$map = array( '24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS );
		return $map[ $period ] ?? 7 * DAY_IN_SECONDS;
	}

	public static function settings() {
		return class_exists( 'WPBL_Woo_Guard' ) ? WPBL_Woo_Guard::get() : self::default_settings();
	}

	public static function default_settings() {
		$t = array();
		foreach ( self::types() as $k => $d ) {
			$t[ $k ] = array_merge( array( 'on' => 0 ), $d );
		}
		return array( 'configured' => 0, 'types' => $t, 'safe' => self::default_safe(), 'humans' => 1, 'mode' => 'monitor', 'escalate' => 'progressive', 'preset' => '' );
	}

	/**
	 * Quick-setup presets: limits per type (on, limit, window, ban) built from the recommended
	 * values. Conservative doubles every limit, strict tightens them.
	 */
	public static function presets() {
		$out = array();
		foreach ( array( 'conservative' => array( 2, 1 ), 'balanced' => array( 1, 1 ), 'strict' => array( 0.6, 2 ) ) as $name => $f ) {
			foreach ( self::types() as $k => $d ) {
				$out[ $name ][ $k ] = array(
					'on'     => 1,
					'limit'  => max( 2, (int) ceil( $d['limit'] * $f[0] ) ),
					'window' => $d['window'],
					'ban'    => (int) ( $d['ban'] * $f[1] ),
				);
			}
		}
		return $out;
	}

	/** Most requests inside any sliding window of $secs seconds. */
	private static function peak( array $ev, $secs ) {
		usort( $ev, function ( $a, $b ) {
			return $a[0] <=> $b[0];
		} );
		$best = 0;
		$sum  = 0;
		$j    = 0;
		$n    = count( $ev );
		for ( $i = 0; $i < $n; $i++ ) {
			$sum += $ev[ $i ][1];
			while ( $ev[ $i ][0] - $ev[ $j ][0] >= $secs ) {
				$sum -= $ev[ $j ][1];
				$j++;
			}
			$best = max( $best, $sum );
		}
		return $best;
	}

	/** Shop-looking requests of a window (cheap LIKE filter, exact classification by the caller). */
	private static function fetch( $from, $to = '', $light = false, $limit = 80000 ) {
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$like = array( '%wc-ajax=%', '%add-to-cart=%', '%coupon%', '%filter\_%', '%min\_price=%', '%orderby=%', '%post\_type=product%', '%query\_type\_%', '%quantity=%', '%register%' );
		$path = array( '/product%', '/producto%', '/shop%', '/tienda%', '/store%', '%/wc/store%', '%/wp-json/wc/%', '%checkout%', '%finalizar-compra%', '%admin-ajax.php', '%wp-comments-post.php', '/my-account%', '/mi-cuenta%' );
		// $w only ever receives fixed fragments with placeholders; every value goes into $args and through prepare().
		$w    = array();
		$args = array( $r, $from );
		$end  = '';
		if ( $to ) {
			$end    = ' AND ts < %s';
			$args[] = $to;
		}
		foreach ( $like as $l ) {
			$w[]    = 'qs LIKE %s';
			$args[] = $l;
		}
		foreach ( $path as $l ) {
			$w[]    = 'path LIKE %s';
			$args[] = $l;
		}
		$args[] = (int) $limit;
		$cols = $light ? 'SELECT method, path, qs, w FROM %i WHERE ts >= %s' : 'SELECT ip, visitor_id, method, path, qs, action, simulated, ts, w, rt_ms FROM %i WHERE ts >= %s';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $cols, $end and $w are fixed fragments with placeholders; all values are passed to prepare().
		return (array) $wpdb->get_results( $wpdb->prepare( $cols . $end . ' AND (' . implode( ' OR ', $w ) . ') ORDER BY id DESC LIMIT %d', ...$args ), ARRAY_A );
	}

	/**
	 * Overview of a period, cached two minutes (the analysis reads tens of thousands of rows).
	 * Saving the settings, the "Refresh" button and any action that changes the data clear it.
	 */
	public static function overview( $period = '7d', $fresh = false ) {
		$period = in_array( $period, array( '24h', '7d', '30d' ), true ) ? $period : '7d';
		$key    = 'wpbl_woov_' . $period;
		if ( ! $fresh ) {
			$hit = get_transient( $key );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}
		$out = self::build_overview( $period );
		set_transient( $key, $out, 2 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function flush() {
		foreach ( array( '24h', '7d', '30d' ) as $p ) {
			delete_transient( 'wpbl_woov_' . $p );
		}
	}

	private static function build_overview( $period = '7d' ) {
		global $wpdb;
		$period = in_array( $period, array( '24h', '7d', '30d' ), true ) ? $period : '7d';
		$v      = WPBL_Bot_DB::t( 'bot_visitors' );
		$span   = self::span( $period );
		$from   = WPBL_Bot_DB::ago( $span );
		$set    = self::settings();
		$bucket = $span <= DAY_IN_SECONDS ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$off    = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$start  = (int) ( floor( ( time() - $span + $off ) / $bucket ) * $bucket ) - $off;
		$nb     = max( 1, (int) ceil( ( time() - $start ) / $bucket ) );

		$rows = self::fetch( $from );

		$types  = self::types();
		$by     = array();
		$tl     = array();
		$tot    = array( 'hits' => 0, 'bot' => 0, 'stopped' => 0, 'would' => 0, 'rt' => 0, 'bot_rt' => 0 );
		$ipset  = array();
		$botips = array();
		$hours  = array_fill( 0, 24, 0 );
		$cc     = array();
		foreach ( $types as $k => $d ) {
			$by[ $k ] = array( 'hits' => 0, 'bot' => 0, 'ips' => array(), 'offenders' => 0, 'stopped' => 0, 'prev' => 0 );
			$tl[ $k ] = array_fill( 0, $nb, 0 );
		}
		$per = array(); // ip => type => list of [time, weight]
		$vid = array();
		$rts = array(); // ip => PHP time
		foreach ( $rows as $q ) {
			$type = self::classify( $q['method'], $q['path'], $q['qs'] );
			if ( '' === $type || self::is_safe( $q['path'], $q['qs'], $set['safe'] ) ) {
				continue;
			}
			$w = max( 1, (int) $q['w'] );
			$t = strtotime( $q['ts'] . ' UTC' );
			$i = min( $nb - 1, max( 0, (int) floor( ( $t - $start ) / $bucket ) ) );
			$by[ $type ]['hits']            += $w;
			$by[ $type ]['ips'][ $q['ip'] ] = true;
			$tl[ $type ][ $i ]             += $w;
			$tot['hits']                   += $w;
			$tot['rt']                     += (int) $q['rt_ms'] * $w;
			$hours[ (int) gmdate( 'G', $t + $off ) ] += $w;
			$ipset[ $q['ip'] ]              = true;
			$vid[ $q['ip'] ]                = (int) $q['visitor_id'];
			$rts[ $q['ip'] ]                = ( $rts[ $q['ip'] ] ?? 0 ) + (int) $q['rt_ms'] * $w;
			$per[ $q['ip'] ][ $type ][]     = array( $t, $w );
			if ( empty( $q['simulated'] ) && in_array( $q['action'], array( 'block', 'ban', 'throttle', 'challenge' ), true ) ) {
				$by[ $type ]['stopped'] += $w;
				$tot['stopped']         += $w;
			}
		}

		// Previous period, same length: activity per type (trend).
		$prev_tot = 0;
		foreach ( self::fetch( WPBL_Bot_DB::ago( 2 * $span ), $from, true, 60000 ) as $q ) {
			$type = self::classify( $q['method'], $q['path'], $q['qs'] );
			if ( '' === $type || self::is_safe( $q['path'], $q['qs'], $set['safe'] ) ) {
				continue;
			}
			$by[ $type ]['prev'] += max( 1, (int) $q['w'] );
			$prev_tot            += max( 1, (int) $q['w'] );
		}

		// Visitors behind those IPs.
		$vis = array();
		$ids = array_filter( array_unique( array_values( $vid ) ) );
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in = array_map( 'intval', $chunk );
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
			$found = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, ip, ua, bot_name, browser, os, device, category, is_bot, verified, risk, flags, country, asn, datacenter, js_ok, last_seen, hits FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $in ), '%d' ) ) . ")", $v, ...$in ), ARRAY_A );
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			foreach ( $found as $row ) {
				$vis[ (int) $row['id'] ] = $row;
			}
		}

		// Offenders: IPs that went over the limit in at least one window (humans get 3x room).
		$off_rows = array();
		foreach ( $per as $a => $tt ) {
			$vv    = $vis[ $vid[ $a ] ?? 0 ] ?? null;
			$human = $vv && ! (int) $vv['is_bot'] && (int) $vv['js_ok'] && (int) $vv['risk'] < 50;
			$isbot = ! $vv || (int) $vv['is_bot'] || (int) $vv['risk'] >= 50;
			$hits  = 0;
			$over  = array();
			$cnt   = array();
			foreach ( $tt as $type => $ev ) {
				$sum           = array_sum( array_column( $ev, 1 ) );
				$hits         += $sum;
				$cnt[ $type ]  = $sum;
				$peak          = self::peak( $ev, 60 * $types[ $type ]['window'] );
				$lim           = (int) $set['types'][ $type ]['limit'] * ( $human && $set['humans'] && in_array( $type, array( 'price', 'scrape', 'search', 'ajax' ), true ) ? 3 : 1 );
				$win           = (int) $set['types'][ $type ]['window'];
				$peak          = $win !== (int) $types[ $type ]['window'] ? self::peak( $ev, 60 * $win ) : $peak;
				if ( $isbot ) {
					$by[ $type ]['bot'] += $sum;
				}
				if ( $peak > $lim ) {
					$over[ $type ] = array( 'peak' => $peak, 'limit' => $lim, 'window' => $win );
					$by[ $type ]['offenders']++;
				}
			}
			if ( $isbot ) {
				$tot['bot']    += $hits;
				$tot['bot_rt'] += $rts[ $a ] ?? 0;
				$botips[ $a ]   = true;
				if ( $vv && $vv['country'] ) {
					$cc[ $vv['country'] ] = ( $cc[ $vv['country'] ] ?? 0 ) + $hits;
				}
			}
			if ( ! $over ) {
				continue;
			}
			$tot['would'] += 1;
			arsort( $cnt );
			$listed     = WPBL_Bot_Rules::list_lookup( $a );
			$off_rows[] = array(
				'id'        => $vv ? (int) $vv['id'] : 0,
				'ip'        => $a,
				'risk'      => $vv ? (int) $vv['risk'] : 0,
				'verified'  => $vv ? (int) $vv['verified'] : 0,
				'bot_name'  => $vv ? (string) $vv['bot_name'] : '',
				'browser'   => $vv ? (string) $vv['browser'] : '',
				'os'        => $vv ? (string) $vv['os'] : '',
				'device'    => $vv ? (string) $vv['device'] : '',
				'category'  => $vv ? (string) $vv['category'] : 'bot',
				'is_bot'    => $vv ? (int) $vv['is_bot'] : 1,
				'human'     => $human ? 1 : 0,
				'country'   => $vv ? (string) $vv['country'] : '',
				'asn'       => $vv ? (string) $vv['asn'] : '',
				'datacenter'=> $vv ? (int) $vv['datacenter'] : 0,
				'ua'        => $vv ? (string) $vv['ua'] : '',
				'last_seen' => $vv ? (string) $vv['last_seen'] : '',
				't_last'    => $vv ? strtotime( $vv['last_seen'] . ' UTC' ) : 0,
				'hits'      => $hits,
				'rt'        => (int) ( $rts[ $a ] ?? 0 ),
				'types'     => $cnt,
				'over'      => $over,
				'listed'    => $listed ? $listed[0] : '',
			);
		}
		usort( $off_rows, function ( $a, $b ) {
			return $b['risk'] <=> $a['risk'] ?: $b['hits'] <=> $a['hits'];
		} );

		foreach ( $by as &$b ) {
			$b['ips']   = count( $b['ips'] );
			$b['delta'] = $b['prev'] ? round( ( $b['hits'] - $b['prev'] ) / $b['prev'] * 100 ) : ( $b['hits'] ? 100 : 0 );
		}
		unset( $b );
		$labels = array();
		for ( $i = 0; $i < $nb; $i++ ) {
			$labels[] = $start + $i * $bucket;
		}
		arsort( $cc );
		$countries = array();
		foreach ( array_slice( $cc, 0, 8, true ) as $c => $n ) {
			$countries[] = array( 'country' => $c, 'hits' => $n );
		}

		return array(
			'period'    => $period,
			'bucket'    => $bucket,
			'active'    => self::active(),
			'totals'    => array(
				'hits'      => $tot['hits'],
				'bot'       => $tot['bot'],
				'ips'       => count( $ipset ),
				'bot_ips'   => count( $botips ),
				'offenders' => count( $off_rows ),
				'stopped'   => $tot['stopped'],
				'share'     => $tot['hits'] ? round( $tot['bot'] / $tot['hits'] * 100 ) : 0,
				'prev'      => $prev_tot,
				'delta'     => $prev_tot ? round( ( $tot['hits'] - $prev_tot ) / $prev_tot * 100 ) : ( $tot['hits'] ? 100 : 0 ),
				'rt'        => $tot['rt'],
				'bot_rt'    => $tot['bot_rt'],
			),
			'types'     => $by,
			'timeline'  => array_merge( array( 't' => $labels ), $tl ),
			'hours'     => $hours,
			'countries' => $countries,
			'offenders' => array_slice( $off_rows, 0, 200 ),
			'orders'    => self::orders( $span ),
			'settings'  => $set,
			'presets'   => self::presets(),
			'fraud'     => class_exists( 'WPBL_Woo_Fraud' ) ? WPBL_Woo_Fraud::panel() : null,
			'defaults'  => self::types(),
			'mode'      => WPBL_Firewall::settings()['mode'],
		);
	}

	/**
	 * Payments: failed orders (card testing shows up as many failed payments from the same IP in a short
	 * time), the money they represent and the IPs behind them.
	 */
	public static function orders( $span ) {
		$out = array( 'available' => false, 'failed' => 0, 'failed_total' => 0, 'paid' => 0, 'paid_total' => 0, 'rate' => 0, 'currency' => '', 'ips' => array(), 'testing' => array(), 'timeline' => array() );
		if ( ! self::active() || ! function_exists( 'wc_get_orders' ) ) {
			return $out;
		}
		$cache = get_transient( 'wpbl_woo_orders_' . $span );
		if ( is_array( $cache ) ) {
			return $cache;
		}
		$out['available'] = true;
		$out['currency']  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		try {
			$failed = wc_get_orders( array( 'status' => array( 'failed' ), 'date_created' => '>' . ( time() - $span ), 'limit' => 1000, 'orderby' => 'date', 'order' => 'DESC' ) );
			$paid   = wc_get_orders( array( 'status' => array( 'processing', 'completed', 'on-hold' ), 'date_created' => '>' . ( time() - $span ), 'limit' => 2000, 'return' => 'ids' ) );
		} catch ( \Throwable $e ) {
			return $out;
		}
		$by = array();
		foreach ( (array) $failed as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_customer_ip_address' ) ) {
				continue;
			}
			$ip  = (string) $o->get_customer_ip_address();
			$tot = (float) $o->get_total();
			$t   = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time();
			$out['failed']++;
			$out['failed_total'] += $tot;
			if ( '' === $ip ) {
				continue;
			}
			if ( ! isset( $by[ $ip ] ) ) {
				$by[ $ip ] = array( 'ip' => $ip, 'failed' => 0, 'total' => 0, 'times' => array(), 'emails' => array(), 'last' => 0 );
			}
			$by[ $ip ]['failed']++;
			$by[ $ip ]['total']   += $tot;
			$by[ $ip ]['times'][]  = $t;
			$by[ $ip ]['last']     = max( $by[ $ip ]['last'], $t );
			$em                    = (string) $o->get_billing_email();
			if ( $em ) {
				$by[ $ip ]['emails'][ strtolower( $em ) ] = true;
			}
		}
		$paid_ids          = (array) $paid;
		$out['paid']       = count( $paid_ids );
		foreach ( array_slice( $paid_ids, 0, 2000 ) as $id ) {
			$o = wc_get_order( $id );
			if ( $o ) {
				$out['paid_total'] += (float) $o->get_total();
			}
		}
		$all         = $out['failed'] + $out['paid'];
		$out['rate'] = $all ? round( $out['failed'] / $all * 100, 1 ) : 0;
		foreach ( $by as $ip => $x ) {
			sort( $x['times'] );
			// Card testing: 3 or more failed payments within one hour.
			$burst = 0;
			$j     = 0;
			$n     = count( $x['times'] );
			for ( $i = 0; $i < $n; $i++ ) {
				while ( $x['times'][ $i ] - $x['times'][ $j ] > HOUR_IN_SECONDS ) {
					$j++;
				}
				$burst = max( $burst, $i - $j + 1 );
			}
			$l   = WPBL_Bot_Rules::list_lookup( $ip );
			$row = array( 'ip' => $ip, 'failed' => $x['failed'], 'total' => round( $x['total'], 2 ), 'emails' => count( $x['emails'] ), 'burst' => $burst, 'last' => $x['last'], 'listed' => $l ? $l[0] : '' );
			$out['ips'][] = $row;
			if ( $burst >= 3 || count( $x['emails'] ) >= 3 ) {
				$out['testing'][] = $row;
			}
		}
		usort( $out['ips'], function ( $a, $b ) {
			return $b['failed'] <=> $a['failed'];
		} );
		$out['ips']          = array_slice( $out['ips'], 0, 30 );
		$out['failed_total'] = round( $out['failed_total'], 2 );
		$out['paid_total']   = round( $out['paid_total'], 2 );
		set_transient( 'wpbl_woo_orders_' . $span, $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}
}
