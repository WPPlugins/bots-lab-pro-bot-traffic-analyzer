<?php
/**
 * Security reports (Bots Lab Pro): a PDF with the protection level, the comparison with the previous
 * period, attacks, origins, the most dangerous visitors, AI crawlers, the shop and what is left to do.
 * Downloadable at any time and sent automatically (weekly or monthly) to the chosen recipients, with the
 * agency's brand (white label) when configured.
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Reports {



	public static function defaults() {
		return array(
			'freq'       => 'off', // off | weekly | monthly
			'days'       => 7,
			'recipients' => '',
			'brand'      => '',
			'color'      => '#b3f05a',
			'logo'       => 0,
			'footer'     => '',
			'white'      => 0,   // Hide every mention of Bots Lab Pro.
			'client'     => '',  // Client name printed on the cover.
			'last'       => 0,
		);
	}

	public static function get() {
		return self::defaults();
	}

	public static function panel() {
		$s = self::get();
		return array(
			'settings' => $s,
			'logo_url' => $s['logo'] ? (string) wp_get_attachment_image_url( $s['logo'], 'medium' ) : '',
			'next'     => 0,
			'history'  => array(),
			'preview'  => self::data( (int) $s['days'] ),
		);
	}



	/** Everything the report shows (also used by the panel preview and the agency panel). */
	public static function data( $days = 7 ) {
		global $wpdb;
		$days = in_array( (int) $days, array( 1, 7, 30 ), true ) ? (int) $days : 7;
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$ti   = WPBL_Threat_Intel::all( $days );
		$o    = WPBL_Threats::overview();
		$top  = $wpdb->get_results( $wpdb->prepare( 'SELECT ip, bot_name, browser, os, category, risk, country, hits, verified, last_seen FROM %i WHERE last_seen >= %s AND (risk >= 75 OR verified = 3) ORDER BY risk DESC, hits DESC LIMIT 8', $v, WPBL_Bot_DB::ago( $days * DAY_IN_SECONDS ) ), ARRAY_A );
		foreach ( $top as &$t ) {
			$l           = WPBL_Bot_Rules::list_lookup( $t['ip'] );
			$t['listed'] = $l ? $l[0] : '';
		}
		unset( $t );
		$ai    = WPBL_AI::overview( 1 === $days ? '24h' : ( 30 === $days ? '30d' : '7d' ) );
		$woo   = WPBL_Woo::active() ? WPBL_Woo::overview( 1 === $days ? '24h' : ( 30 === $days ? '30d' : '7d' ) ) : null;
		$todo  = array();
		foreach ( $o['steps'] as $st ) {
			if ( ! $st['done'] && empty( $st['optional'] ) && empty( $st['repeat'] ) ) {
				$todo[] = array( 'title' => $st['title'], 'level' => $st['level'] );
			}
		}
		return array(
			'days'      => $days,
			'site'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'       => home_url( '/' ),
			'score'     => (int) $o['score'],
			'mode'      => $o['mode'],
			'autopilot' => ! empty( $o['autopilot']['on'] ),
			'compare'   => $ti['compare'],
			'level'     => $ti['level'],
			'types'     => array_slice( $ti['types'], 0, 8 ),
			'countries' => array_slice( $ti['countries'], 0, 8 ),
			'timeline'  => $ti['timeline'],
			'top'       => $top,
			'ai'        => array( 'hits' => $ai['totals']['hits'], 'bots' => $ai['totals']['bots'], 'companies' => $ai['totals']['companies'], 'blocked' => $ai['totals']['blocked'] + $ai['totals']['limited'], 'sent' => $ai['totals']['sent'], 'top' => array_slice( array_map( function ( $b ) {
				return array( 'name' => $b['name'], 'hits' => $b['hits'] );
			}, $ai['bots'] ), 0, 5 ) ),
			'woo'       => $woo ? array( 'hits' => $woo['totals']['hits'], 'bot' => $woo['totals']['bot'], 'offenders' => $woo['totals']['offenders'], 'stopped' => $woo['totals']['stopped'], 'failed' => $woo['orders']['failed'], 'failed_total' => $woo['orders']['failed_total'], 'currency' => $woo['orders']['currency'] ) : null,
			'todo'      => array_slice( $todo, 0, 6 ),
			'active'    => self::active_protection(),
			'generated' => time(),
		);
	}

	private static function active_protection() {
		$lists = get_option( WPBL_Bot_Rules::OPT_LISTS, array() );
		$pol   = array();
		return array(
			'rules'   => count( (array) ( WPBL_Bot_Rules::compiled()['rules'] ?? array() ) ),
			'blocked' => count( (array) ( $lists['block_ip'] ?? array() ) ) + count( (array) ( $lists['block_cidr'] ?? array() ) ),
			'ai'      => ! empty( $pol['configured'] ),
			'early'   => false,
		);
	}

	/* ------------------------------------------------------------------
	 * PDF
	 * ------------------------------------------------------------------ */

	private static function delta_txt( $d ) {
		$d = (int) $d;
		return ( $d > 0 ? '+' : '' ) . $d . '%';
	}

	public static function behaviour_labels() {
		return array(
			'payload'    => __( 'Inyección de código (SQL, XSS…)', 'bots-lab-pro-bot-traffic-analyzer' ),
			'xmlrpc'     => __( 'Ataques a XML-RPC', 'bots-lab-pro-bot-traffic-analyzer' ),
			'login'      => __( 'Fuerza bruta en el login', 'bots-lab-pro-bot-traffic-analyzer' ),
			'login_page' => __( 'Visitas al login', 'bots-lab-pro-bot-traffic-analyzer' ),
			'users'      => __( 'Listado de usuarios', 'bots-lab-pro-bot-traffic-analyzer' ),
			'probe'      => __( 'Búsqueda de archivos vulnerables', 'bots-lab-pro-bot-traffic-analyzer' ),
			'admin'      => __( 'Intentos de entrar al panel', 'bots-lab-pro-bot-traffic-analyzer' ),
			'form'       => __( 'Envío de formularios (spam)', 'bots-lab-pro-bot-traffic-analyzer' ),
			'cart'       => __( 'Abuso del carrito', 'bots-lab-pro-bot-traffic-analyzer' ),
			'search'     => __( 'Abuso del buscador', 'bots-lab-pro-bot-traffic-analyzer' ),
			'notfound'   => __( 'Páginas inexistentes', 'bots-lab-pro-bot-traffic-analyzer' ),
			'asset'      => __( 'Archivos estáticos', 'bots-lab-pro-bot-traffic-analyzer' ),
			'api'        => __( 'API de WordPress', 'bots-lab-pro-bot-traffic-analyzer' ),
			'feed'       => __( 'Feeds y sitemaps', 'bots-lab-pro-bot-traffic-analyzer' ),
			'content'    => __( 'Copia de contenido', 'bots-lab-pro-bot-traffic-analyzer' ),
		);
	}
}
