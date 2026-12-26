<?php
/**
 * Tests and compatibility (Bots Lab Pro):
 *
 *  - Self-test: the pieces Bots Lab Pro depends on, checked live (database writes, rule engine, background
 *    tasks, loopback, outbound connections, early protection, robots.txt / llms.txt, shop checkout).
 *  - Compatibility: page caches, other security plugins and CDNs that change what Bots Lab Pro sees, with
 *    what to do in each case.
 *  - Request simulator: what Bots Lab Pro would do with a request (URL, user-agent, IP, method), step by
 *    step, without sending it.
 */
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


class WPBL_Selftest {

	public static function run() {
		global $wpdb, $wp_version;
		$out = array();
		$add = function ( $group, $level, $title, $text, $fix = '' ) use ( &$out ) {
			$out[] = compact( 'group', 'level', 'title', 'text', 'fix' );
		};
		$t0 = microtime( true );

		/* ---- Platform ---- */
		$mem = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$add( 'platform', version_compare( PHP_VERSION, '7.4', '>=' ) ? ( version_compare( PHP_VERSION, '8.1', '>=' ) ? 'ok' : 'info' ) : 'critical',
			/* translators: %s: version */
			sprintf( __( 'PHP %s', 'bots-lab-pro-bot-traffic-analyzer' ), PHP_VERSION ),
			version_compare( PHP_VERSION, '8.1', '>=' ) ? __( 'Versión moderna y rápida.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Funciona, pero PHP 8.1 o superior es más rápido y seguro.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		/* translators: %s: version */
		$add( 'platform', version_compare( $wp_version, '6.2', '>=' ) ? 'ok' : 'warning', sprintf( __( 'WordPress %s', 'bots-lab-pro-bot-traffic-analyzer' ), $wp_version ), version_compare( $wp_version, '6.2', '>=' ) ? __( 'Compatible.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Actualiza WordPress: algunas funciones necesitan la 6.2 o superior.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		/* translators: %s: memory */
		$add( 'platform', $mem <= 0 || $mem >= 128 * MB_IN_BYTES ? 'ok' : 'warning', sprintf( __( 'Memoria de PHP: %s', 'bots-lab-pro-bot-traffic-analyzer' ), $mem > 0 ? size_format( $mem ) : __( 'sin límite', 'bots-lab-pro-bot-traffic-analyzer' ) ), $mem <= 0 || $mem >= 128 * MB_IN_BYTES ? __( 'Suficiente para los análisis y los informes.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Los informes y el análisis de logs grandes pueden quedarse sin memoria.', 'bots-lab-pro-bot-traffic-analyzer' ), $mem <= 0 || $mem >= 128 * MB_IN_BYTES ? '' : __( 'Sube memory_limit a 256M en tu hosting.', 'bots-lab-pro-bot-traffic-analyzer' ) );

		/* ---- Database ---- */
		$tables = array( 'bot_visitors', 'bot_requests', 'bot_rules', 'bot_iplist', 'log_jobs', 'log_entries' );
		$miss   = array();
		foreach ( $tables as $tb ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', WPBL_Bot_DB::t( $tb ) ) ) !== WPBL_Bot_DB::t( $tb ) ) {
				$miss[] = $tb;
			}
		}
		$add( 'data', $miss ? 'critical' : 'ok', $miss ? __( 'Faltan tablas', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Tablas completas', 'bots-lab-pro-bot-traffic-analyzer' ), $miss ? implode( ', ', $miss ) : __( 'Las 6 tablas de Bots Lab Pro existen.', 'bots-lab-pro-bot-traffic-analyzer' ), $miss ? __( 'Desactiva y vuelve a activar el plugin.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' );
		$w0 = microtime( true );
		$ok = false !== $wpdb->insert( WPBL_Bot_DB::t( 'bot_iplist' ), array( 'cidr' => '192.0.2.254', 'list' => 'test', 'reason' => 'selftest', 'created_at' => WPBL_Bot_DB::now() ) );
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			$wpdb->delete( WPBL_Bot_DB::t( 'bot_iplist' ), array( 'id' => $id ) );
		}
		$ms = round( ( microtime( true ) - $w0 ) * 1000, 1 );
		/* translators: %s: milliseconds */
		$add( 'data', $ok ? ( $ms < 50 ? 'ok' : 'warning' ) : 'critical', $ok ? __( 'Escritura en base de datos', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'No se puede escribir en la base de datos', 'bots-lab-pro-bot-traffic-analyzer' ), $ok ? sprintf( __( 'Escritura y borrado de prueba en %s ms.', 'bots-lab-pro-bot-traffic-analyzer' ), $ms ) : substr( (string) $wpdb->last_error, 0, 200 ), $ok && $ms >= 50 ? __( 'La base de datos responde lento: activa el muestreo del tráfico normal en Ajustes.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' );

		/* ---- Rule engine ---- */
		$all  = WPBL_Bot_Rules::get_all();
		$on   = count( array_filter( $all, function ( $r ) {
			return $r['enabled'];
		} ) );
		$comp = count( (array) ( WPBL_Bot_Rules::compiled()['rules'] ?? array() ) );
		if ( $comp !== $on ) {
			WPBL_Bot_Rules::compile();
			$comp = count( (array) ( WPBL_Bot_Rules::compiled()['rules'] ?? array() ) );
		}
		/* translators: 1: compiled rules, 2: enabled rules */
		$add( 'engine', $comp === $on ? 'ok' : 'warning', __( 'Motor de reglas', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( '%1$d de %2$d reglas activas compiladas y listas.', 'bots-lab-pro-bot-traffic-analyzer' ), $comp, $on ) );
		$probe = WPBL_Bot_Rules::evaluate( self::context( array( 'url' => '/wp-config.php.bak', 'ua' => 'sqlmap/1.7', 'ip' => '203.0.113.9' ) ) );
		// This edition always runs in monitor mode: a matching rule is detected and logged as simulated, never enforced.
		$add( 'engine', $probe['decision'] ? 'ok' : 'warning', __( 'Prueba de detección simulada', 'bots-lab-pro-bot-traffic-analyzer' ), $probe['decision'] ? __( 'Tus reglas detectan una petición de sqlmap a /wp-config.php.bak. Esta edición solo monitoriza: la petición se registra como simulada y no se bloquea.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Ninguna regla activa detectaría una petición de sqlmap a /wp-config.php.bak.', 'bots-lab-pro-bot-traffic-analyzer' ), $probe['decision'] ? '' : __( 'Activa el escudo básico en Control de amenazas.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		$fake = WPBL_Bot_Detector::identify( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' );
		$add( 'engine', 'search' === $fake['category'] && ! empty( $fake['verify'] ) ? 'ok' : 'warning', __( 'Detección de buscadores', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Googlebot se reconoce y se verifica por DNS antes de confiar en él.', 'bots-lab-pro-bot-traffic-analyzer' ) );

		/* ---- Background tasks ---- */
		$next = wp_next_scheduled( 'wpbl_bot_maintenance' );
		$cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		/* translators: %s: time */
		$add( 'tasks', $next && $next > time() - 30 * MINUTE_IN_SECONDS ? 'ok' : 'warning', __( 'Tareas programadas', 'bots-lab-pro-bot-traffic-analyzer' ), $next ? sprintf( __( 'Próximo mantenimiento: %s.', 'bots-lab-pro-bot-traffic-analyzer' ), wp_date( 'H:i', $next ) ) : __( 'El mantenimiento no está programado.', 'bots-lab-pro-bot-traffic-analyzer' ), $cron ? __( 'WP-Cron está desactivado: asegúrate de tener un cron del sistema llamando a wp-cron.php.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' );

		/* ---- Loopback + outbound ---- */
		$l0 = microtime( true );
		// The certificate is always verified: an invalid certificate on the site itself is a finding, not something to skip.
		$lb = wp_remote_get( home_url( '/?wpbl_selftest=' . wp_generate_password( 6, false ) ), array( 'timeout' => 8, 'redirection' => 2, 'user-agent' => 'BotShield-Selftest' ) );
		$lms = (int) round( ( microtime( true ) - $l0 ) * 1000 );
		if ( is_wp_error( $lb ) && preg_match( '~ssl|certificate|certificado|tls~i', $lb->get_error_message() ) ) {
			$add( 'network', 'warning', __( 'El certificado de la web no es válido para el propio servidor', 'bots-lab-pro-bot-traffic-analyzer' ), $lb->get_error_message(), __( 'Las visitas pueden verlo bien si pasan por un CDN, pero WordPress no confía en él al llamarse a sí mismo (tareas programadas, comprobaciones de salud). Revisa el certificado SSL en tu hosting.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( is_wp_error( $lb ) ) {
			$add( 'network', 'warning', __( 'La web no puede llamarse a sí misma', 'bots-lab-pro-bot-traffic-analyzer' ), $lb->get_error_message(), __( 'No afecta al cortafuegos, pero sí a las tareas programadas de WordPress. Revisa el firewall del servidor.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} else {
			$code = (int) wp_remote_retrieve_response_code( $lb );
			$cached = '' !== (string) wp_remote_retrieve_header( $lb, 'x-cache' ) || '' !== (string) wp_remote_retrieve_header( $lb, 'cf-cache-status' ) || '' !== (string) wp_remote_retrieve_header( $lb, 'x-litespeed-cache' );
			/* translators: 1: status, 2: ms */
			$add( 'network', $code < 400 ? ( $lms < 1500 ? 'ok' : 'warning' ) : 'warning', __( 'Respuesta de la portada', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Código %1$d en %2$d ms.', 'bots-lab-pro-bot-traffic-analyzer' ), $code, $lms ) . ( $cached ? ' ' . __( 'Servida con caché.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' ), $lms >= 1500 ? __( 'La web tarda en responder: los bots que bloquees liberarán servidor.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' );
		}
		$out_ok = wp_http_supports( array( 'ssl' => true ) );
		$add( 'network', $out_ok ? 'ok' : 'warning', __( 'Conexiones seguras salientes', 'bots-lab-pro-bot-traffic-analyzer' ), $out_ok ? __( 'El servidor admite conexiones HTTPS.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'PHP no puede abrir conexiones HTTPS.', 'bots-lab-pro-bot-traffic-analyzer' ), $out_ok ? '' : __( 'Pide a tu hosting que active cURL con OpenSSL.', 'bots-lab-pro-bot-traffic-analyzer' ) );

		/* ---- Files ---- */
		if ( file_exists( ABSPATH . 'robots.txt' ) ) {
			$add( 'files', 'warning', __( 'robots.txt físico', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Hay un archivo robots.txt real: WordPress no puede añadirle las directivas para bots de IA.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Copia las directivas desde Bots de IA → robots.txt y pégalas en tu archivo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} else {
			$add( 'files', 'ok', __( 'robots.txt dinámico', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Bots Lab Pro puede publicar las directivas para bots de IA.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$pol = array();
		if ( ! empty( $pol['llms'] ) && file_exists( ABSPATH . 'llms.txt' ) ) {
			$add( 'files', 'info', __( 'llms.txt físico', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Ya tienes un llms.txt propio: se sirve el tuyo en lugar del generado.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}

		/* ---- Compatibility ---- */
		foreach ( self::compat() as $c ) {
			$add( 'compat', $c['level'], $c['title'], $c['text'], $c['fix'] );
		}

		/* ---- Shop ---- */
		if ( WPBL_Woo::active() ) {
			$blocks = function_exists( 'wc_get_page_id' ) && function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', (int) wc_get_page_id( 'checkout' ) );
			$add( 'shop', 'ok', __( 'WooCommerce detectado', 'bots-lab-pro-bot-traffic-analyzer' ), $blocks ? __( 'Checkout de bloques: se analizan la velocidad de pedidos y los emails desechables; la trampa invisible es del checkout clásico. Esta edición solo monitoriza, no bloquea.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Checkout clásico: se analizan todas las señales antifraude. Esta edición solo monitoriza, no bloquea.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}

		$score = 0;
		$n     = 0;
		foreach ( $out as $c ) {
			$n++;
			$score += array( 'ok' => 100, 'info' => 90, 'warning' => 55, 'critical' => 0 )[ $c['level'] ] ?? 50;
		}
		$res = array( 'checks' => $out, 'score' => $n ? (int) round( $score / $n ) : 0, 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ), 't' => time() );
		update_option( 'wpbl_selftest_last', array( 't' => time(), 'score' => $res['score'] ), false );
		return $res;
	}

	/** Plugins and services that change what Bots Lab Pro sees. */
	public static function compat() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) { $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ); }
		$caches = array(
			'wp-rocket/wp-rocket.php'                 => 'WP Rocket',
			'litespeed-cache/litespeed-cache.php'     => 'LiteSpeed Cache',
			'w3-total-cache/w3-total-cache.php'       => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'             => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'     => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'         => 'SiteGround Speed Optimizer',
			'breeze/breeze.php'                       => 'Breeze',
			'cache-enabler/cache-enabler.php'         => 'Cache Enabler',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'nitropack/main.php'                      => 'NitroPack',
		);
		$sec    = array(
			'wordfence/wordfence.php'                                  => 'Wordfence',
			'better-wp-security/better-wp-security.php'                => 'Solid Security',
			'all-in-one-wp-security-and-firewall/wp-security.php'      => 'All-In-One Security',
			'sucuri-scanner/sucuri.php'                                => 'Sucuri',
			'ninjafirewall/ninjafirewall.php'                          => 'NinjaFirewall',
			'wp-cerber/wp-cerber.php'                                  => 'WP Cerber',
			'wp-simple-firewall/icwp-wpsf.php'                         => 'Shield Security',
			'jetpack-protect/jetpack-protect.php'                      => 'Jetpack Protect',
			'blackhole-bad-bots/blackhole.php'                         => 'Blackhole for Bad Bots',
			'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts',
		);
		$out = array();
		$fc  = array();
		foreach ( $caches as $f => $n ) {
			if ( in_array( $f, $active, true ) ) {
				$fc[] = $n;
			}
		}
		if ( $fc || ( defined( 'WP_CACHE' ) && WP_CACHE ) ) {
			$out[] = array( 'level' => 'info', 'title' => __( 'Caché de página', 'bots-lab-pro-bot-traffic-analyzer' ) . ( $fc ? ': ' . implode( ', ', $fc ) : '' ), 'text' => __( 'Las páginas servidas desde caché no pasan por PHP: Bots Lab Pro no las ve ni las filtra. Login, XML-RPC, API, carrito y formularios sí pasan siempre.', 'bots-lab-pro-bot-traffic-analyzer' ), 'fix' => __( 'Para frenar también las páginas cacheadas, exporta las reglas para tu servidor o Cloudflare (Ajustes → Reglas para el servidor) o activa la protección temprana.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		foreach ( $sec as $f => $n ) {
			if ( in_array( $f, $active, true ) ) {
				/* translators: %s: plugin */
				$out[] = array( 'level' => 'info', 'title' => sprintf( __( '%s también está activo', 'bots-lab-pro-bot-traffic-analyzer' ), $n ), 'text' => __( 'Son compatibles. Si los dos bloquean bots o limitan el login, verás bloqueos en ambos registros: es normal.', 'bots-lab-pro-bot-traffic-analyzer' ), 'fix' => __( 'Para no duplicar trabajo, deja la protección contra bots y del login en Bots Lab Pro y desactiva esas funciones en el otro plugin.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
		}
		if ( ! empty( $_SERVER['HTTP_CF_RAY'] ) ) { // phpcs:ignore
			$out[] = array( 'level' => 'ok', 'title' => 'Cloudflare', 'text' => __( 'Bots Lab Pro usa la IP real que envía Cloudflare. Puedes exportar tus bloqueos como regla WAF de Cloudflare.', 'bots-lab-pro-bot-traffic-analyzer' ), 'fix' => '' );
		}
		if ( ! $out ) {
			$out[] = array( 'level' => 'ok', 'title' => __( 'Sin conflictos conocidos', 'bots-lab-pro-bot-traffic-analyzer' ), 'text' => __( 'No hay cachés de página ni otros plugins de seguridad que cambien lo que ve Bots Lab Pro.', 'bots-lab-pro-bot-traffic-analyzer' ), 'fix' => '' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Request simulator
	 * ------------------------------------------------------------------ */

	private static function context( array $in ) {
		$url   = (string) ( $in['url'] ?? '/' );
		$url   = '' === $url ? '/' : $url;
		$parts = wp_parse_url( $url );
		$path  = isset( $parts['path'] ) ? $parts['path'] : '/';
		$query = isset( $parts['query'] ) ? $parts['query'] : '';
		$ua    = substr( (string) ( $in['ua'] ?? '' ), 0, 512 );
		$a     = WPBL_Bot_Detector::analyze( array( 'ua' => $ua, 'method' => strtoupper( (string) ( $in['method'] ?? 'GET' ) ), 'path' => $path, 'query' => $query, 'protocol' => 'HTTP/1.1', 'accept' => 'text/html', 'accept_language' => ( $in['lang'] ?? 'es-ES' ), 'accept_encoding' => 'gzip' ) );
		$ver   = (string) ( $in['verified'] ?? 'auto' );
		$state = 'verified' === $ver ? 'verified' : ( 'fake' === $ver ? 'fake' : ( $a['verify'] ? 'pending' : ( in_array( $a['category'], array( 'search', 'ads' ), true ) ? 'unverifiable' : 'na' ) ) );
		$map   = array( 'verified' => WPBL_Bot_Detector::V_OK, 'fake' => WPBL_Bot_Detector::V_FAKE, 'pending' => WPBL_Bot_Detector::V_PENDING, 'unverifiable' => WPBL_Bot_Detector::V_UNVERIFIABLE, 'na' => WPBL_Bot_Detector::V_NA );
		$flags = $a['flags'];
		$risk  = $a['risk'];
		if ( 'fake' === $state ) {
			$flags[] = 'fake_search';
			$risk    = 100;
		}
		return array(
			'ip' => WPBL_IP::normalize( (string) ( $in['ip'] ?? '203.0.113.10' ) ) ?: '203.0.113.10', 'user_agent' => $ua, 'method' => strtoupper( (string) ( $in['method'] ?? 'GET' ) ),
			'path' => substr( $path, 0, 255 ), 'query' => substr( $query, 0, 255 ), 'uri' => substr( $path . ( '' !== $query ? '?' . $query : '' ), 0, 512 ), 'referer' => (string) ( $in['referer'] ?? '' ),
			'accept_language' => (string) ( $in['lang'] ?? 'es-ES' ), 'logged_in' => ! empty( $in['logged'] ), 'hour' => (string) (int) wp_date( 'G' ),
			'is_bot' => $a['is_bot'], 'bot_name' => $a['bot_name'], 'category' => $a['category'], 'browser' => $a['browser'], 'os' => $a['os'], 'device' => $a['device'],
			'verify_domains' => $a['verify'], 'req_flags' => $flags, 'req_risk' => $risk, 'flags' => $flags, 'risk' => $risk, 'country' => strtoupper( substr( (string) ( $in['country'] ?? '' ), 0, 2 ) ),
			'asn' => (string) ( $in['asn'] ?? '' ), 'rdns' => '', 'datacenter' => ! empty( $in['datacenter'] ), 'js_ok' => ! empty( $in['js'] ), 'hits' => 1, 'sessions' => 1,
			'verified' => $state, '_vstate' => $map[ $state ],
		);
	}

	public static function simulate( array $in ) {
		$c     = self::context( $in );
		$s     = WPBL_Firewall::settings();
		$steps = array();
		$final = null;
		$step  = function ( $key, $result, $text ) use ( &$steps ) {
			$steps[] = array( 'key' => $key, 'result' => $result, 'text' => $text );
		};
		$cats  = WPBL_Bot_Signatures::categories();
		/* translators: 1: visitor type, 2: risk */
		$step( 'identify', 'info', sprintf( __( 'Identificado como %1$s · riesgo %2$d/100', 'bots-lab-pro-bot-traffic-analyzer' ), ( $c['bot_name'] ? $c['bot_name'] . ' · ' : '' ) . ( $cats[ $c['category'] ]['label'] ?? $c['category'] ), $c['risk'] ) );
		if ( 'off' === $s['mode'] ) {
			$step( 'mode', 'stop', __( 'El cortafuegos está apagado: la petición pasa sin analizar.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			return array( 'steps' => $steps, 'final' => array( 'action' => 'allow', 'name' => 'off' ), 'context' => $c, 'enforced' => false );
		}
		if ( $c['logged_in'] && $s['exempt_logged_in'] ) {
			$step( 'logged', 'pass', __( 'Usuario conectado: nunca se le aplican bloqueos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( '' !== trim( (string) $s['excluded_paths'] ) ) {
			foreach ( preg_split( '/\R/', $s['excluded_paths'] ) as $p ) {
				$p = trim( $p );
				if ( '' !== $p && 0 === stripos( $c['path'], $p ) ) {
					/* translators: %s: path */
					$step( 'excluded', 'allow', sprintf( __( 'Ruta excluida (%s): siempre permitida.', 'bots-lab-pro-bot-traffic-analyzer' ), $p ) );
					$final = array( 'action' => 'allow', 'name' => 'excluded_path' );
					break;
				}
			}
		}
		$listed = WPBL_Bot_Rules::list_lookup( $c['ip'] );
		if ( ! $final && $listed && 'allow' === $listed[0] ) {
			$step( 'allowlist', 'allow', __( 'La IP está en la lista de permitidos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			$final = array( 'action' => 'allow', 'name' => 'allowlist' );
		}
		if ( ! $final && $s['seo_safe'] && in_array( $c['category'], array( 'search', 'ads' ), true ) && WPBL_Bot_Detector::V_FAKE !== $c['_vstate'] ) {
			$step( 'seo', 'allow', __( 'Buscador (no falso) con el modo SEO seguro: se permite.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			$final = array( 'action' => 'allow', 'name' => 'seo_safe' );
		}
		if ( ! $final && $listed && 'block' === $listed[0] ) {
			$step( 'blocklist', 'block', __( 'La IP está en la lista de bloqueo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			$final = array( 'action' => 'block', 'name' => 'blocklist' );
		}
		if ( ! $final ) {
			$step( 'lists', 'pass', __( 'La IP no está en ninguna lista.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			$own = null;
			if ( $own ) {
				/* translators: %s: decision */
				$step( 'ai', $own['action'], sprintf( __( 'Política de bots de IA: %s.', 'bots-lab-pro-bot-traffic-analyzer' ), $own['name'] ) );
				$final = $own;
			} elseif ( 'ai' === $c['category'] ) {
				$step( 'ai', 'pass', __( 'Política de bots de IA: permitido, sigue a las reglas.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
		}
		if ( ! $final ) {
			$res = WPBL_Bot_Rules::evaluate( $c, function () {
				return 0;
			} );
			$names = array();
			foreach ( WPBL_Bot_Rules::get_all() as $r ) {
				$names[ $r['id'] ] = $r['name'];
			}
			foreach ( (array) $res['matches'] as $id ) {
				/* translators: %s: rule */
				$step( 'rule', 'match', sprintf( __( 'Coincide con la regla «%s».', 'bots-lab-pro-bot-traffic-analyzer' ), $names[ $id ] ?? '#' . $id ) );
			}
			if ( $res['decision'] ) {
				$final = $res['decision'];
				$final['name'] = $names[ $final['rule_id'] ?? 0 ] ?? ( $final['name'] ?? '' );
				/* translators: %s: action */
				$step( 'decision', $final['action'], sprintf( __( 'Decisión de las reglas: %s.', 'bots-lab-pro-bot-traffic-analyzer' ), $final['action'] ) );
			} else {
				$step( 'rules', 'allow', __( 'Ninguna regla actúa: se permite.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
		}
		$final = $final ? $final : array( 'action' => 'allow', 'name' => '' );
		$enf   = 'protect' === $s['mode'] && ! ( $c['logged_in'] && $s['exempt_logged_in'] );
		if ( 'monitor' === $s['mode'] && 'allow' !== $final['action'] ) {
			$step( 'mode', 'info', __( 'Modo Monitor: solo se registraría, sin aplicar la acción.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( $c['logged_in'] && $s['exempt_logged_in'] && 'allow' !== $final['action'] ) {
			$enf = false;
		}
		return array( 'steps' => $steps, 'final' => $final, 'context' => array_intersect_key( $c, array_flip( array( 'ip', 'bot_name', 'category', 'risk', 'flags', 'verified', 'browser', 'os', 'device', 'path', 'query' ) ) ), 'enforced' => $enf );
	}
}
