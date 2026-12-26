<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Threat control: dangerous visitors, one-click hardening steps, watchlist,
 * kick (close session), setup wizard and AI analysis export.
 */
class WPBL_Threats {

	const DANGER = 'risk >= 50 OR verified = 3';

	/* ------------------------------------------------------------------
	 * Watchlist ("investigar y monitorear")
	 * ------------------------------------------------------------------ */

	public static function watchlist() {
		$w = get_option( 'wpbl_watchlist', array() );
		return is_array( $w ) ? $w : array();
	}

	public static function watch_rows() {
		global $wpdb;
		$w   = self::watchlist();
		$out = array();
		$r   = WPBL_Bot_DB::t( 'bot_requests' );
		$v   = WPBL_Bot_DB::t( 'bot_visitors' );
		foreach ( $w as $ip => $info ) {
			$since = gmdate( 'Y-m-d H:i:s', (int) $info['since'] );
			$st    = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(w) n, SUM(w * (status = 404)) s404, SUM(w * (action <> 'allow')) acted, MAX(ts) last, SUM(rt_ms * w) rt FROM %i WHERE ip = %s AND ts >= %s", $r, $ip, $since ), ARRAY_A );
			$vis   = $wpdb->get_row( $wpdb->prepare( 'SELECT id, bot_name, browser, os, category, risk, country, verified, last_seen, hits FROM %i WHERE ip = %s ORDER BY last_seen DESC LIMIT 1', $v, $ip ), ARRAY_A );
			$last  = $wpdb->get_results( $wpdb->prepare( 'SELECT ts, method, path, status, action FROM %i WHERE ip = %s ORDER BY id DESC LIMIT 5', $r, $ip ), ARRAY_A );
			$l     = WPBL_Bot_Rules::list_lookup( $ip );
			$out[] = array( 'ip' => $ip, 'info' => $info, 'stats' => $st, 'visitor' => $vis, 'last' => $last, 'listed' => $l ? $l[0] : '' );
		}
		usort( $out, function ( $a, $b ) {
			return strcmp( (string) $b['stats']['last'], (string) $a['stats']['last'] );
		} );
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Kick = close session: invalidate passed challenges + short ban.
	 * ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------
	 * Threat control overview
	 * ------------------------------------------------------------------ */

	public static function dangerous_ips( $min_risk = 75, $days = 30 ) {
		global $wpdb;
		$v = WPBL_Bot_DB::t( 'bot_visitors' );
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT ip FROM %i WHERE last_seen >= %s AND (risk >= %d OR verified = 3) AND verified <> 2 AND (category NOT IN ('search','ads') OR verified = 3) LIMIT 2000", $v, WPBL_Bot_DB::ago( $days * DAY_IN_SECONDS ), $min_risk ) );
	}

	public static function unlisted( array $ips ) {
		return array_values( array_filter( $ips, function ( $ip ) {
			return ! WPBL_Bot_Rules::list_lookup( $ip );
		} ) );
	}

	public static function ranges( array $ips, $min = 3 ) {
		$n = array();
		foreach ( $ips as $ip ) {
			$net = WPBL_IP::network_of( $ip );
			if ( $net ) {
				$n[ $net ] = ( $n[ $net ] ?? 0 ) + 1;
			}
		}
		$out = array();
		foreach ( $n as $net => $c ) {
			if ( $c >= $min && ! WPBL_Bot_Rules::list_lookup( explode( '/', $net )[0] ) ) {
				$out[ $net ] = $c;
			}
		}
		arsort( $out );
		return $out;
	}

	private static function presets_enabled( array $keys ) {
		global $wpdb;
		$t   = WPBL_Bot_DB::t( 'bot_rules' );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$on  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE enabled = 1 AND preset IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', $t, ...array_values( $keys ) ) );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return array( 'on' => $on, 'total' => count( $keys ) );
	}

	/** Dangerous IPs (30 days) still not blocked – shown as a badge on the tab. */
	public static function badge_count() {
		$c = get_transient( 'wpbl_threat_badge' );
		if ( false === $c ) {
			$c = count( self::unlisted( self::dangerous_ips( 75, 1 ) ) );
			set_transient( 'wpbl_threat_badge', $c, 2 * MINUTE_IN_SECONDS );
		}
		return (int) $c;
	}

	public static function step_defs() {
		return array(
			'core'     => array( 'presets' => array( 'block_fake_search', 'block_scanners', 'ban_honeypot', 'ban_exploit_paths', 'block_attack_payloads', 'block_bad_methods', 'ban_404_flood', 'block_high_risk_bots', 'block_empty_ua' ) ),
			'login'    => array( 'presets' => array( 'login_bruteforce', 'block_author_enum', 'block_rest_users' ) ),
			'scrapers' => array( 'presets' => array( 'challenge_suspicious', 'throttle_aggressive', 'block_http_libraries', 'block_unknown_bots', 'challenge_datacenter' ) ),
			'ai'       => array( 'presets' => array( 'block_ai_crawlers' ) ),
		);
	}

	public static function overview() {
		global $wpdb;
		$v    = WPBL_Bot_DB::t( 'bot_visitors' );
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$from = WPBL_Bot_DB::ago( 30 * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, ua, bot_name, browser, os, category, is_bot, verified, risk, flags, country, asn, rdns, datacenter, first_seen, last_seen, session_start, hits, sessions, pages_404, blocked, login_posts, last_path, last_action, rt_total
			FROM %i WHERE last_seen >= %s AND (risk >= 50 OR verified = 3) AND verified <> 2 ORDER BY risk DESC, last_seen DESC LIMIT 200', $v, $from ), ARRAY_A );
		$watch = self::watchlist();
		foreach ( $rows as &$row ) {
			$l              = WPBL_Bot_Rules::list_lookup( $row['ip'] );
			$row['listed']  = $l ? $l[0] : '';
			$row['watched'] = isset( $watch[ $row['ip'] ] );
			$row['flags']   = array_values( array_filter( explode( ',', (string) $row['flags'] ) ) );
		}
		unset( $row );

		$danger    = self::dangerous_ips( 75 );
		$unlisted  = self::unlisted( $danger );
		$ranges    = self::ranges( $danger );
		$s         = WPBL_Firewall::settings();
		$defs      = self::step_defs();
		$ai_hits   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(w) FROM %i WHERE ts >= %s AND category = 'ai'", $r, WPBL_Bot_DB::ago( 7 * DAY_IN_SECONDS ) ) );
		$attacks   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(w) FROM %i WHERE ts >= %s AND risk >= 75', $r, WPBL_Bot_DB::ago( 7 * DAY_IN_SECONDS ) ) );
		$logins    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(w) FROM %i WHERE ts >= %s AND method = 'POST' AND (path LIKE %s OR path LIKE %s)", $r, WPBL_Bot_DB::ago( 7 * DAY_IN_SECONDS ), '%wp-login.php', '%xmlrpc.php' ) );

		$p = function ( $k ) use ( $defs ) {
			return self::presets_enabled( $defs[ $k ]['presets'] );
		};
		$core  = $p( 'core' );
		$login = $p( 'login' );
		$scr   = $p( 'scrapers' );
		$ai    = $p( 'ai' );

		$steps = array(
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'core', 'title' => __( 'Activar el escudo básico contra ataques', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Escáneres, inyecciones SQL/XSS, rutas sensibles (.env, .git, backups), buscadores falsos, trampa honeypot e inundaciones de 404.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => $core['on'] === $core['total'], 'meta' => sprintf( __( '%1$d de %2$d reglas activas · %3$s peticiones de ataque en 7 días', 'bots-lab-pro-bot-traffic-analyzer' ), $core['on'], $core['total'], number_format_i18n( $attacks ) ), 'level' => 'critical', 'safe' => true ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'login', 'title' => __( 'Blindar el acceso (login, XML-RPC y usuarios)', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Ban automático a la fuerza bruta y oculta los nombres de usuario a los bots.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => $login['on'] === $login['total'], 'meta' => sprintf( __( '%s intentos de login en 7 días', 'bots-lab-pro-bot-traffic-analyzer' ), number_format_i18n( $logins ) ), 'level' => 'critical', 'safe' => true ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'block_dangerous', 'title' => __( 'Bloquear ya a los visitantes peligrosos detectados', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Añade a la lista negra todas las IPs con riesgo alto o que se hacen pasar por Google. Nunca incluye buscadores verificados ni tu IP.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => ! $unlisted, 'meta' => sprintf( __( '%d IPs peligrosas sin bloquear', 'bots-lab-pro-bot-traffic-analyzer' ), count( $unlisted ) ), 'level' => 'critical', 'safe' => true ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'rule_dangerous', 'title' => __( 'Crear una regla fija para estas amenazas', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Guarda las IPs peligrosas actuales en una regla propia ("Amenazas del día"), que puedes revisar, desactivar o borrar cuando quieras.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => false, 'meta' => sprintf( __( '%d IPs', 'bots-lab-pro-bot-traffic-analyzer' ), count( $danger ) ), 'level' => 'warning', 'safe' => true, 'repeat' => true ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'ranges', 'title' => __( 'Cortar redes enteras de atacantes', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Bloquea los rangos /24 desde los que atacan 3 o más IPs distintas (típico de granjas de bots).', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => ! $ranges, 'meta' => sprintf( __( '%d rangos detectados', 'bots-lab-pro-bot-traffic-analyzer' ), count( $ranges ) ), 'level' => 'warning', 'safe' => true, 'items' => array_slice( $ranges, 0, 10, true ) ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'scrapers', 'title' => __( 'Frenar scrapers y bots disfrazados', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Desafío JavaScript a navegadores sospechosos, freno a los agresivos y bloqueo de scripts (curl, python…) y bots sin identificar. Revisa antes si usas webhooks o integraciones.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => $scr['on'] === $scr['total'], 'meta' => sprintf( __( '%1$d de %2$d reglas activas', 'bots-lab-pro-bot-traffic-analyzer' ), $scr['on'], $scr['total'] ), 'level' => 'info', 'safe' => false ),
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			array( 'key' => 'ai', 'title' => __( 'Bloquear crawlers de IA (opcional)', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'GPTBot, ClaudeBot, CCBot, Bytespider… No afecta a Google, pero dejarás de aparecer en respuestas de esas IA.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => $ai['on'] === $ai['total'], 'meta' => sprintf( __( '%s peticiones de IA en 7 días', 'bots-lab-pro-bot-traffic-analyzer' ), number_format_i18n( $ai_hits ) ), 'level' => 'info', 'safe' => false, 'optional' => true ),
			array( 'key' => 'auto', 'title' => __( 'Activar el bloqueo automático de nuevas amenazas', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'A partir de ahora, cada visitante peligroso que aparezca se bloquea solo, al momento, y te llega un email con el resumen. Puedes deshacer cualquier bloqueo con un clic.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => ! empty( $s['auto_block'] ), 'meta' => __( 'Desactivado', 'bots-lab-pro-bot-traffic-analyzer' ), 'level' => 'critical', 'safe' => true ),
			array( 'key' => 'protect', 'title' => __( 'Pasar a modo Protección', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'Hasta ahora todo se simula. Al activarlo, las reglas bloquean de verdad. Buscadores verificados, tu IP y administradores siguen siempre permitidos.', 'bots-lab-pro-bot-traffic-analyzer' ), 'done' => 'protect' === $s['mode'], 'meta' => 'monitor' === $s['mode'] ? __( 'Ahora: modo monitor (simulación)', 'bots-lab-pro-bot-traffic-analyzer' ) : ( 'off' === $s['mode'] ? __( 'Ahora: apagado', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Activo', 'bots-lab-pro-bot-traffic-analyzer' ) ), 'level' => 'critical', 'safe' => true ),
		);

		$steps = array_values( array_filter( $steps, function ( $x ) {
			return empty( $x['hidden'] );
		} ) );

		// These are promotional recommendations, not executable protection steps.
		foreach ( $steps as &$st ) { $st['done'] = false; $st['pro'] = true; }
		unset( $st );
		$observed = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(w) total, SUM(CASE WHEN risk < 50 THEN w ELSE 0 END) low_risk FROM %i WHERE ts >= %s', $r, WPBL_Bot_DB::ago( 7 * DAY_IN_SECONDS ) ), ARRAY_A );
		$score_available = ! empty( $observed['total'] );

		return array(
			'rows'    => $rows,
			'steps'   => $steps,
			'score'   => $score_available ? (int) round( 100 * $observed['low_risk'] / $observed['total'] ) : 0,
			'score_available' => $score_available,
			'badge'   => self::set_badge( count( self::unlisted( self::dangerous_ips( 75, 1 ) ) ) ),
			'autopilot' => WPBL_Free::autopilot_status(),
			'counts'  => array( 'dangerous' => count( $danger ), 'unlisted' => count( $unlisted ), 'watched' => count( self::watchlist() ), 'ranges' => count( $ranges ) ),
			'watch'   => self::watch_rows(),
			'mode'    => $s['mode'],
		);
	}

	private static function set_badge( $n ) {
		set_transient( 'wpbl_threat_badge', (int) $n, 2 * MINUTE_IN_SECONDS );
		return (int) $n;
	}

	/* ------------------------------------------------------------------
	 * Setup wizard
	 * ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------
	 * AI export (markdown with prompt + data)
	 * ------------------------------------------------------------------ */

	private static function csv_rows( array $rows ) {
		if ( ! $rows ) {
			return "(sin datos)\n";
		}
		$out = implode( ';', array_keys( $rows[0] ) ) . "\n";
		foreach ( $rows as $r ) {
			$out .= implode( ';', array_map( function ( $x ) {
				return str_replace( array( ';', "\n", "\r" ), array( ',', ' ', ' ' ), (string) $x );
			}, $r ) ) . "\n";
		}
		return $out;
	}

}
