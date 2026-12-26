<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Start-up diagnostics: tells the admin in plain words whether Bots Lab Pro can do its job on this
 * hosting (real IP, Cloudflare, search-engine verification, protection mode, logging, cron, limits).
 * Every check returns a level (ok | warning | critical | info), a sentence and, when needed, a fix.
 */
class WPBL_Diagnostics {

	public static function run() {
		$checks = array();
		$add    = function ( $key, $group, $level, $title, $text, $fix = '', $action = '' ) use ( &$checks ) {
			$checks[] = compact( 'key', 'group', 'level', 'title', 'text', 'fix', 'action' );
		};
		$s = WPBL_Firewall::settings();

		/* ---------- 1. Real IP ---------- */
		$remote   = WPBL_IP::normalize( isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '' ); // phpcs:ignore
		$ip       = WPBL_IP::client_ip();
		$cf_hdr   = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || isset( $_SERVER['HTTP_CF_RAY'] );
		$peer_cf  = '' !== $remote && WPBL_IP::in_any( $remote, WPBL_IP::CLOUDFLARE );
		$xff      = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || isset( $_SERVER['HTTP_X_REAL_IP'] );
		$priv     = '' !== $remote && ! WPBL_IP::is_public( $remote );
		if ( ! WPBL_IP::is_public( $ip ) ) {
			$add( 'ip', 'ip', 'critical', __( 'La IP real de los visitantes no se detecta', 'bots-lab-pro-bot-traffic-analyzer' ),
				/* translators: %s: IP */
				sprintf( __( 'Todas las visitas llegan con la IP interna %s (tu proxy o balanceador). Bloquear esa IP bloquearía a todo el mundo.', 'bots-lab-pro-bot-traffic-analyzer' ), $ip ),
				__( 'En Ajustes → Origen de la IP elige la cabecera que usa tu proxy (X-Forwarded-For o X-Real-IP) y añade su IP como proxy de confianza.', 'bots-lab-pro-bot-traffic-analyzer' ), 'settings' );
		} elseif ( $ip === $remote && ( $peer_cf || ( $priv && $xff ) ) ) {
			$add( 'ip', 'ip', 'critical', __( 'Se está usando la IP del proxy, no la del visitante', 'bots-lab-pro-bot-traffic-analyzer' ),
				/* translators: %s: IP */
				sprintf( __( 'La IP detectada (%s) pertenece a un proxy. Todas las visitas parecerían venir del mismo sitio.', 'bots-lab-pro-bot-traffic-analyzer' ), $ip ),
				__( 'En Ajustes → Origen de la IP elige "Automático" o la cabecera de tu proxy.', 'bots-lab-pro-bot-traffic-analyzer' ), 'settings' );
		} else {
			$add( 'ip', 'ip', 'ok', __( 'La IP real se detecta correctamente', 'bots-lab-pro-bot-traffic-analyzer' ),
				/* translators: 1: IP, 2: source */
				sprintf( __( 'Tu IP vista por Bots Lab Pro: %1$s (origen: %2$s). Compárala con la que te muestra cualquier web de "cuál es mi IP".', 'bots-lab-pro-bot-traffic-analyzer' ), $ip, $s['ip_source'] ) );
		}

		/* ---------- 2. Cloudflare ---------- */
		if ( $peer_cf || $cf_hdr ) {
			if ( $peer_cf && in_array( $s['ip_source'], array( 'auto', 'cloudflare' ), true ) ) {
				$add( 'cf', 'ip', 'ok', __( 'Cloudflare detectado y bien configurado', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Las visitas llegan a través de Cloudflare y se usa la IP real (CF-Connecting-IP). Bots Lab Pro y Cloudflare se complementan.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			} elseif ( $cf_hdr && ! $peer_cf && ! $priv ) {
				$add( 'cf', 'ip', 'warning', __( 'Cabecera de Cloudflare desde una IP que no es de Cloudflare', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Alguien envía cabeceras de Cloudflare sin pasar por Cloudflare, o tu servidor no está detrás de él. Por seguridad esa cabecera se ignora.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Si usas Cloudflare, cierra tu servidor para que solo acepte conexiones de sus IPs.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			} elseif ( $cf_hdr && $priv ) {
				$add( 'cf', 'ip', 'info', __( 'Cloudflare detrás de un proxy local', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Cloudflare → proxy local → WordPress. Se usa CF-Connecting-IP porque el proxy es de confianza.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			} else {
				$add( 'cf', 'ip', 'warning', __( 'Cloudflare detectado pero no se usa su IP', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Con el origen de IP actual todas las visitas parecen venir de Cloudflare.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'En Ajustes → Origen de la IP elige "Automático" o "Cloudflare".', 'bots-lab-pro-bot-traffic-analyzer' ), 'settings' );
			}
		} else {
			$add( 'cf', 'ip', 'info', __( 'No usas Cloudflare (o no en esta petición)', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Bots Lab Pro funciona sin Cloudflare. Si recibes ataques masivos, ponerlo delante filtra el tráfico antes de que llegue a tu servidor.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}

		/* ---------- 3. Search-engine verification ---------- */
		$dns_fn = function_exists( 'dns_get_record' ) && function_exists( 'gethostbynamel' );
		$dns_on = WPBL_Bot_Verifier::auto_enabled();
		$res_ok = $dns_on && $dns_fn && WPBL_Bot_Verifier::resolver_ok();
		$st     = (array) get_option( 'wpbl_dns_stats', array() );
		if ( ! $dns_on ) {
			$add( 'dns', 'seo', 'info', __( 'Verificación automática de buscadores desactivada', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'No se envía ninguna IP al DNS de forma automática. Puedes activarla en Ajustes o verificar un visitante concreto con el botón "Verificar DNS".', 'bots-lab-pro-bot-traffic-analyzer' ), '', 'settings' );
		} elseif ( ! $dns_fn ) {
			$add( 'dns', 'seo', 'critical', __( 'No se pueden verificar los buscadores', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Tu hosting ha deshabilitado las funciones DNS de PHP. Los buscadores quedan "sin confirmar": nunca se bloquean por suplantación, pero los Googlebots falsos tampoco se detectan.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Pide a tu hosting que habilite dns_get_record() y gethostbynamel().', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( ! $res_ok ) {
			$add( 'dns', 'seo', 'warning', __( 'El DNS del servidor no responde ahora mismo', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Mientras el DNS falle, ningún buscador se marca como falso: quedan "sin confirmar" y se reintenta cada 15 minutos. Tu SEO está a salvo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} else {
			$txt = __( 'Google, Bing, Apple, Yandex… se verifican por DNS inverso y directo. Un fallo de DNS nunca marca a un buscador como falso.', 'bots-lab-pro-bot-traffic-analyzer' );
			if ( ! empty( $st['d'] ) ) {
				/* translators: 1: confirmed, 2: fake, 3: inconclusive */
				$txt .= ' ' . sprintf( __( 'Hoy: %1$d confirmados, %2$d falsos, %3$d sin confirmar.', 'bots-lab-pro-bot-traffic-analyzer' ), (int) ( $st['ok'] ?? 0 ), (int) ( $st['fake'] ?? 0 ), (int) ( $st['inc'] ?? 0 ) );
			}
			$add( 'dns', 'seo', 'ok', __( 'Los buscadores se pueden verificar', 'bots-lab-pro-bot-traffic-analyzer' ), $txt );
		}
		$rep = get_option( 'wpbl_dns_repaired' );
		if ( is_array( $rep ) && $rep['n'] > 0 && $rep['t'] > time() - 30 * DAY_IN_SECONDS ) {
			/* translators: %d: visitors */
			$add( 'dns_fix', 'seo', 'info', __( 'Verificaciones antiguas corregidas', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'Al actualizar se revisaron %d visitantes marcados como buscador falso sin prueba suficiente. Se han vuelto a comprobar y se deshicieron sus bloqueos automáticos.', 'bots-lab-pro-bot-traffic-analyzer' ), (int) $rep['n'] ) );
		}
		$add( 'seo', 'seo', ! empty( $s['seo_safe'] ) ? 'ok' : 'warning',
			! empty( $s['seo_safe'] ) ? __( 'Modo SEO seguro activado', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Modo SEO seguro desactivado', 'bots-lab-pro-bot-traffic-analyzer' ),
			! empty( $s['seo_safe'] ) ? __( 'Buscadores verificados, robots.txt y sitemaps pasan siempre, pase lo que pase con las reglas.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Una regla mal hecha podría bloquear a Google.', 'bots-lab-pro-bot-traffic-analyzer' ),
			! empty( $s['seo_safe'] ) ? '' : __( 'Actívalo en Ajustes.', 'bots-lab-pro-bot-traffic-analyzer' ), ! empty( $s['seo_safe'] ) ? '' : 'settings' );

		/* ---------- 4. Protection state ---------- */
		if ( defined( 'WPBL_SHIELD_DISABLE' ) && WPBL_SHIELD_DISABLE ) {
			$add( 'mode', 'protect', 'critical', __( 'Análisis de tráfico desactivado', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'WPBL_SHIELD_DISABLE está activo: no se filtra ni se registra nada.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'El análisis está desactivado por la configuración del sitio.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( 'protect' === $s['mode'] ) {
			$add( 'mode', 'protect', 'ok', __( 'Protección activa', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Las reglas bloquean de verdad.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( 'monitor' === $s['mode'] ) {
			$add( 'mode', 'protect', 'warning', __( 'Solo simulando (modo Monitor)', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Se registra lo que se bloquearía, pero no se bloquea a nadie.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'La protección activa está disponible únicamente en el plugin Pro independiente.', 'bots-lab-pro-bot-traffic-analyzer' ), 'protect' );
		} else {
			$add( 'mode', 'protect', 'critical', __( 'Cortafuegos apagado', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'No se filtra ni se registra nada.', 'bots-lab-pro-bot-traffic-analyzer' ), '', 'protect' );
		}
		$add( 'auto', 'protect', ! empty( $s['auto_block'] ) ? 'ok' : 'info',
			! empty( $s['auto_block'] ) ? __( 'Bloqueo automático activado', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Bloqueo automático desactivado', 'bots-lab-pro-bot-traffic-analyzer' ),
			! empty( $s['auto_block'] ) ? __( 'Las amenazas nuevas se bloquean solas y recibes un resumen por email.', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Las amenazas nuevas se registran, pero tienes que bloquearlas tú.', 'bots-lab-pro-bot-traffic-analyzer' ) );

		/* ---------- 5. Logging, cron, database ---------- */
		global $wpdb;
		$r    = WPBL_Bot_DB::t( 'bot_requests' );
		$has  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $r ) ) === $r;
		$last = $has ? $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(ts) FROM %i', $r ) ) : null;
		if ( ! $has ) {
			$add( 'log', 'data', 'critical', __( 'Faltan las tablas de Bots Lab Pro', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'No se puede registrar el tráfico.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Desactiva y vuelve a activar el plugin para crearlas.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( 'off' !== $s['mode'] && ( ! $last || strtotime( $last . ' UTC' ) < time() - 6 * HOUR_IN_SECONDS ) ) {
			$add( 'log', 'data', 'warning', __( 'No se ha registrado tráfico en las últimas 6 horas', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Puede que la web no tenga visitas, o que una caché de página completa sirva las páginas sin ejecutar WordPress.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Las páginas servidas desde caché (LiteSpeed, Varnish, WP Rocket, Cloudflare APO…) no pasan por PHP: Bots Lab Pro no las ve. Es normal; los ataques a wp-login, xmlrpc o la API sí se ven.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} else {
			/* translators: %s: time ago */
			$add( 'log', 'data', 'ok', __( 'El registro funciona', 'bots-lab-pro-bot-traffic-analyzer' ), $last ? sprintf( __( 'Última petición registrada hace %s.', 'bots-lab-pro-bot-traffic-analyzer' ), human_time_diff( strtotime( $last . ' UTC' ) ) ) : __( 'Todavía sin peticiones.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( $wpdb->last_error ) {
			$add( 'dberr', 'data', 'warning', __( 'Error de base de datos', 'bots-lab-pro-bot-traffic-analyzer' ), substr( $wpdb->last_error, 0, 200 ) );
		}
		$ml = (int) get_option( 'wpbl_maint_last', 0 );
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && ( ! $ml || $ml < time() - HOUR_IN_SECONDS ) ) {
			$add( 'cron', 'data', 'warning', __( 'Las tareas en segundo plano no se ejecutan', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'WP-Cron está desactivado y no hay un cron del sistema llamándolo: la verificación de buscadores, el bloqueo automático y la limpieza no corren.', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Configura un cron del sistema que llame a wp-cron.php cada 5 minutos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} elseif ( $ml && $ml < time() - 2 * HOUR_IN_SECONDS ) {
			/* translators: %s: time ago */
			$add( 'cron', 'data', 'warning', __( 'Tareas en segundo plano retrasadas', 'bots-lab-pro-bot-traffic-analyzer' ), sprintf( __( 'La última ejecución fue hace %s. WP-Cron solo corre cuando hay visitas.', 'bots-lab-pro-bot-traffic-analyzer' ), human_time_diff( $ml ) ), __( 'En webs con poco tráfico conviene un cron del sistema cada 5 minutos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		} else {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			$add( 'cron', 'data', 'ok', __( 'Tareas en segundo plano al día', 'bots-lab-pro-bot-traffic-analyzer' ), $ml ? sprintf( __( 'Última ejecución hace %s.', 'bots-lab-pro-bot-traffic-analyzer' ), human_time_diff( $ml ) ) : __( 'Se ejecutarán en los próximos minutos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$em = WPBL_Firewall::emergency_state();
		if ( $em['active'] ) {
			$add( 'em', 'data', 'warning', __( 'Modo de emergencia activo', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Se está guardando solo una muestra mínima del tráfico para proteger la base de datos. El cortafuegos sigue bloqueando igual.', 'bots-lab-pro-bot-traffic-analyzer' ), '', 'data' );
		}
		if ( ! wp_using_ext_object_cache() ) {
			$add( 'oc', 'data', 'info', __( 'Sin caché de objetos persistente', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Bots Lab Pro funciona igual. Con Redis o Memcached, WordPress (y Bots Lab Pro) hacen menos consultas por visita.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}

		/* ---------- 6. What this hosting does not allow ---------- */
		$caps  = WPBL_Collector::capabilities();
		$names = array( 'memory' => __( 'Memoria del sistema', 'bots-lab-pro-bot-traffic-analyzer' ), 'cpu' => __( 'Uso de CPU', 'bots-lab-pro-bot-traffic-analyzer' ), 'load' => __( 'Carga media', 'bots-lab-pro-bot-traffic-analyzer' ), 'disk' => __( 'Disco', 'bots-lab-pro-bot-traffic-analyzer' ), 'mysql' => __( 'Estado de MySQL', 'bots-lab-pro-bot-traffic-analyzer' ), 'opcache' => 'OPcache', 'net' => __( 'Tráfico de red', 'bots-lab-pro-bot-traffic-analyzer' ), 'procs' => __( 'Procesos del servidor', 'bots-lab-pro-bot-traffic-analyzer' ) );
		$miss  = array();
		foreach ( $names as $k => $n ) {
			if ( isset( $caps[ $k ] ) && ! $caps[ $k ]['ok'] ) {
				$miss[] = $n;
			}
		}
		$geo = WPBL_Geo::mmdb_path( 'country' );
		if ( ! $geo && ! isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$miss[] = __( 'País de las visitas (sube una base GeoLite2 en Ajustes o usa Cloudflare)', 'bots-lab-pro-bot-traffic-analyzer' );
		}
		$add( 'caps', 'host', $miss ? 'info' : 'ok', $miss ? __( 'Funciones limitadas por tu hosting', 'bots-lab-pro-bot-traffic-analyzer' ) : __( 'Tu hosting permite todas las mediciones', 'bots-lab-pro-bot-traffic-analyzer' ),
			$miss ? implode( ' · ', $miss ) : __( 'Memoria, CPU, disco, MySQL, OPcache, red y procesos disponibles.', 'bots-lab-pro-bot-traffic-analyzer' ),
			$miss ? __( 'Estos datos aparecen como "No disponible", nunca como cero. El cortafuegos funciona igual.', 'bots-lab-pro-bot-traffic-analyzer' ) : '' );

		/* ---------- 7. What Bots Lab Pro is (and is not) ---------- */
		$add( 'scope', 'host', 'info', __( 'Cortafuegos de aplicación, complementario a Cloudflare', 'bots-lab-pro-bot-traffic-analyzer' ),
			__( 'Bots Lab Pro actúa dentro de WordPress: la petición tiene que llegar a tu servidor y ejecutar PHP antes de que pueda decidir. Es muy eficaz contra bots, scrapers, fuerza bruta, escáneres y abuso de la API, y te da el detalle de cada visitante. No puede frenar ataques de saturación de conexiones (DDoS), tráfico que consume ancho de banda antes de llegar a PHP ni ataques contra el servidor web: para eso necesitas un WAF externo o un CDN como Cloudflare delante.', 'bots-lab-pro-bot-traffic-analyzer' ) );

		$score = array( 'ok' => 0, 'info' => 0, 'warning' => 0, 'critical' => 0 );
		foreach ( $checks as $c ) {
			$score[ $c['level'] ]++;
		}
		return array( 'checks' => $checks, 'summary' => $score, 'ip' => $ip, 'remote' => $remote );
	}
}
