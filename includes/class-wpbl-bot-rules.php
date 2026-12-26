<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Rules engine: field/operator conditions, built-in preset library, IP lists.
 *
 * Rules and lists are compiled into autoloaded options so the firewall never needs
 * a DB query to load them on each request.
 */
class WPBL_Bot_Rules {

	const OPT_RULES = 'wpbl_shield_rules_c';
	const OPT_LISTS = 'wpbl_shield_lists_c';

	/* ------------------------------------------------------------------
	 * Definitions
	 * ------------------------------------------------------------------ */

	public static function operators() {
		return array(
			'eq'          => __( 'es igual a', 'bots-lab-pro-bot-traffic-analyzer' ),
			'neq'         => __( 'no es igual a', 'bots-lab-pro-bot-traffic-analyzer' ),
			'contains'    => __( 'contiene', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_contains'=> __( 'no contiene', 'bots-lab-pro-bot-traffic-analyzer' ),
			'starts_with' => __( 'empieza por', 'bots-lab-pro-bot-traffic-analyzer' ),
			'ends_with'   => __( 'termina en', 'bots-lab-pro-bot-traffic-analyzer' ),
			'regex'       => __( 'coincide con regex', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_regex'   => __( 'no coincide con regex', 'bots-lab-pro-bot-traffic-analyzer' ),
			'in'          => __( 'es uno de', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_in'      => __( 'no es ninguno de', 'bots-lab-pro-bot-traffic-analyzer' ),
			'in_cidr'     => __( 'está en rango (CIDR)', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_in_cidr' => __( 'no está en rango (CIDR)', 'bots-lab-pro-bot-traffic-analyzer' ),
			'gt'          => '>',
			'gte'         => '≥',
			'lt'          => '<',
			'lte'         => '≤',
			'empty'       => __( 'está vacío', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_empty'   => __( 'no está vacío', 'bots-lab-pro-bot-traffic-analyzer' ),
			'is'          => __( 'es', 'bots-lab-pro-bot-traffic-analyzer' ),
			'has'         => __( 'tiene la señal', 'bots-lab-pro-bot-traffic-analyzer' ),
			'not_has'     => __( 'no tiene la señal', 'bots-lab-pro-bot-traffic-analyzer' ),
		);
	}

	public static function fields() {
		$str  = array( 'eq', 'neq', 'contains', 'not_contains', 'starts_with', 'ends_with', 'regex', 'not_regex', 'empty', 'not_empty' );
		$num  = array( 'gt', 'gte', 'lt', 'lte', 'eq' );
		$bool = array( 'is' );
		$cats = array();
		foreach ( WPBL_Bot_Signatures::categories() as $k => $c ) {
			$cats[ $k ] = $c['label'];
		}
		$flags = array();
		foreach ( WPBL_Bot_Detector::flags() as $k => $f ) {
			$flags[ $k ] = $f[1];
		}
		return array(
			'ip'              => array( 'label' => __( 'IP', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'origin', 'type' => 'ip', 'ops' => array( 'eq', 'neq', 'in_cidr', 'not_in_cidr' ) ),
			'country'         => array( 'label' => __( 'País (ISO)', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'origin', 'type' => 'list', 'ops' => array( 'in', 'not_in', 'empty' ), 'hint' => 'ES, FR, CN, T1' ),
			'asn'             => array( 'label' => __( 'ASN / proveedor', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'origin', 'type' => 'string', 'ops' => array( 'contains', 'not_contains', 'regex', 'empty' ) ),
			'rdns'            => array( 'label' => __( 'Hostname (rDNS)', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'origin', 'type' => 'string', 'ops' => array( 'contains', 'ends_with', 'regex', 'empty', 'not_empty' ) ),
			'datacenter'      => array( 'label' => __( 'IP de datacenter', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'origin', 'type' => 'bool', 'ops' => $bool ),
			'user_agent'      => array( 'label' => __( 'User-Agent', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'string', 'ops' => $str ),
			'bot_name'        => array( 'label' => __( 'Nombre del bot', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'string', 'ops' => array( 'eq', 'contains', 'in', 'not_in', 'empty' ) ),
			'category'        => array( 'label' => __( 'Tipo / categoría', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'enum', 'ops' => array( 'in', 'not_in' ), 'options' => $cats ),
			'is_bot'          => array( 'label' => __( 'Es un bot', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'bool', 'ops' => $bool ),
			'verified'        => array( 'label' => __( 'Verificación DNS', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'enum', 'ops' => array( 'in', 'not_in' ), 'options' => array(
				'verified'     => __( 'Verificado', 'bots-lab-pro-bot-traffic-analyzer' ),
				'fake'         => __( 'Falso', 'bots-lab-pro-bot-traffic-analyzer' ),
				'pending'      => __( 'Pendiente', 'bots-lab-pro-bot-traffic-analyzer' ),
				'inconclusive' => __( 'Sin confirmar (DNS no respondió)', 'bots-lab-pro-bot-traffic-analyzer' ),
				'unverifiable' => __( 'No verificable', 'bots-lab-pro-bot-traffic-analyzer' ),
				'na'           => __( 'No aplica', 'bots-lab-pro-bot-traffic-analyzer' ),
			) ),
			'risk'            => array( 'label' => __( 'Puntuación de riesgo', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'number', 'ops' => $num ),
			'flags'           => array( 'label' => __( 'Señales detectadas', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'enum', 'ops' => array( 'has', 'not_has' ), 'options' => $flags ),
			'js_ok'           => array( 'label' => __( 'Ejecuta JavaScript', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'bool', 'ops' => $bool ),
			'accept_language' => array( 'label' => __( 'Accept-Language', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'string', 'ops' => array( 'empty', 'not_empty', 'contains', 'not_contains' ) ),
			'logged_in'       => array( 'label' => __( 'Usuario conectado', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'client', 'type' => 'bool', 'ops' => $bool ),
			'path'            => array( 'label' => __( 'Ruta (path)', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'string', 'ops' => $str ),
			'query'           => array( 'label' => __( 'Query string', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'string', 'ops' => $str ),
			'uri'             => array( 'label' => __( 'URI completa', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'string', 'ops' => array( 'contains', 'not_contains', 'regex', 'not_regex' ) ),
			'method'          => array( 'label' => __( 'Método HTTP', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'enum', 'ops' => array( 'in', 'not_in' ), 'options' => array_combine( array( 'GET', 'POST', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' ), array( 'GET', 'POST', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' ) ) ),
			'referer'         => array( 'label' => __( 'Referer', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'string', 'ops' => $str ),
			'hour'            => array( 'label' => __( 'Hora local (0-23)', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'request', 'type' => 'list', 'ops' => array( 'in', 'not_in' ), 'hint' => '0,1,2,3,4,5' ),
			'rate_1m'         => array( 'label' => __( 'Peticiones de la IP en 1 min', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'behaviour', 'type' => 'number', 'ops' => $num ),
			'rate_10m_404'    => array( 'label' => __( 'Errores 404 de la IP en 10 min', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'behaviour', 'type' => 'number', 'ops' => $num ),
			'login_10m'       => array( 'label' => __( 'Intentos de login de la IP en 10 min', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'behaviour', 'type' => 'number', 'ops' => $num ),
			'hits'            => array( 'label' => __( 'Peticiones totales del visitante', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'behaviour', 'type' => 'number', 'ops' => $num ),
			'sessions'        => array( 'label' => __( 'Sesiones del visitante', 'bots-lab-pro-bot-traffic-analyzer' ), 'group' => 'behaviour', 'type' => 'number', 'ops' => $num ),
		);
	}

	public static function actions() {
		return array(
			'allow'     => array( 'label' => __( 'Permitir (y no evaluar más reglas)', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Permitir', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => true ),
			'block'     => array( 'label' => __( 'Bloquear (403)', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Bloquear', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => true ),
			'challenge' => array( 'label' => __( 'Desafío JavaScript (humanos pasan)', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Desafío', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => true ),
			'throttle'  => array( 'label' => __( 'Frenar (429 + Retry-After)', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Frenar', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => true, 'param' => __( 'segundos', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'ban'       => array( 'label' => __( 'Bloquear y banear la IP temporalmente', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Banear', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => true, 'param' => __( 'minutos', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'log'       => array( 'label' => __( 'Solo registrar (seguir evaluando)', 'bots-lab-pro-bot-traffic-analyzer' ), 'short' => __( 'Registrar', 'bots-lab-pro-bot-traffic-analyzer' ), 'terminal' => false ),
		);
	}

	/**
	 * Curated preset library. Safe defaults: only rules with ~zero false positives are on.
	 */
	public static function presets() {
		$c = function ( $f, $o, $v = '' ) {
			return array( 'f' => $f, 'o' => $o, 'v' => $v );
		};
		return array(
			array( 'preset' => 'allow_verified_search', 'priority' => 1, 'enabled' => 1, 'action' => 'allow', 'param' => 0, 'match_type' => 'all', 'locked' => true,
				'name' => __( 'Permitir buscadores verificados', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Googlebot, Bingbot, Applebot, Yandex… verificados por DNS siempre pasan. Protege tu posicionamiento.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'seo', 'conditions' => array( $c( 'verified', 'in', array( 'verified' ) ) ) ),
			array( 'preset' => 'block_fake_search', 'priority' => 5, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear buscadores falsos', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Bots que dicen ser Googlebot/Bingbot pero su DNS no pertenece a Google/Microsoft. Son scrapers o atacantes.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'verified', 'in', array( 'fake' ) ) ) ),
			array( 'preset' => 'block_scanners', 'priority' => 10, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear escáneres de vulnerabilidades', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'sqlmap, Nikto, WPScan, Nuclei, Masscan, ZGrab, Acunetix y similares.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'category', 'in', array( 'scanner' ) ) ) ),
			array( 'preset' => 'ban_exploit_paths', 'priority' => 12, 'enabled' => 1, 'action' => 'ban', 'param' => 60, 'match_type' => 'all',
				'name' => __( 'Banear sondeo de rutas sensibles', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Accesos a /.env, /.git, copias de wp-config, phpMyAdmin, shells PHP, backups .sql… Ban de 60 minutos.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'flags', 'has', 'exploit_path' ) ) ),
			array( 'preset' => 'block_attack_payloads', 'priority' => 13, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear inyecciones (SQLi, XSS, RCE, Log4Shell)', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Peticiones con cargas de ataque en la URL.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'flags', 'has', 'attack_payload' ) ) ),
			array( 'preset' => 'ban_honeypot', 'priority' => 11, 'enabled' => 1, 'action' => 'ban', 'param' => 1440, 'match_type' => 'all',
				'name' => __( 'Banear a quien cae en la trampa (honeypot)', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Un enlace invisible para personas y prohibido en robots.txt: solo lo siguen scrapers maleducados. Ban de 24 h.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'flags', 'has', 'honeypot' ) ) ),
			array( 'preset' => 'block_bad_methods', 'priority' => 14, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear métodos HTTP peligrosos', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'TRACE, TRACK, CONNECT, PROPFIND, DEBUG…', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'flags', 'has', 'bad_method' ) ) ),
			array( 'preset' => 'login_bruteforce', 'priority' => 20, 'enabled' => 1, 'action' => 'ban', 'param' => 30, 'match_type' => 'all',
				'name' => __( 'Frenar fuerza bruta en el login', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Más de 6 intentos de login (wp-login.php o XML-RPC) en 10 minutos desde la misma IP → ban 30 min.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'method', 'in', array( 'POST' ) ), $c( 'uri', 'regex', '(wp-login\.php|xmlrpc\.php)' ), $c( 'login_10m', 'gt', 6 ) ) ),
			array( 'preset' => 'block_author_enum', 'priority' => 25, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear enumeración de autores a bots', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Bots que piden ?author=N para descubrir nombres de usuario.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'query', 'regex', '(^|&)author=\d' ), $c( 'is_bot', 'is', true ) ) ),
			array( 'preset' => 'block_rest_users', 'priority' => 26, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Ocultar la lista de usuarios de la REST API', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Bloquea /wp-json/wp/v2/users a visitantes no conectados (el editor sigue funcionando).', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'uri', 'regex', 'wp/v2/users' ), $c( 'logged_in', 'is', false ) ) ),
			array( 'preset' => 'block_empty_ua', 'priority' => 30, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear peticiones sin User-Agent', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Ningún navegador real ni buscador legítimo navega sin User-Agent.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'user_agent', 'empty' ) ) ),
			array( 'preset' => 'throttle_aggressive', 'priority' => 40, 'enabled' => 1, 'action' => 'throttle', 'param' => 60, 'match_type' => 'all',
				'name' => __( 'Frenar crawlers agresivos', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Más de 120 peticiones/minuto desde una IP → 429 durante 60 s. El 429 es el código que los bots legítimos entienden como "ve más despacio" (no afecta al SEO).', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'performance', 'conditions' => array( $c( 'rate_1m', 'gt', 120 ) ) ),
			array( 'preset' => 'ban_404_flood', 'priority' => 41, 'enabled' => 1, 'action' => 'ban', 'param' => 60, 'match_type' => 'all',
				'name' => __( 'Banear inundación de errores 404', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Más de 30 páginas no encontradas en 10 minutos: típico de escáneres que prueban rutas.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'rate_10m_404', 'gt', 30 ) ) ),
			array( 'preset' => 'block_high_risk_bots', 'priority' => 50, 'enabled' => 1, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear bots de riesgo alto', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Bots con puntuación de riesgo ≥ 75.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'security', 'conditions' => array( $c( 'is_bot', 'is', true ), $c( 'risk', 'gte', 75 ) ) ),
			array( 'preset' => 'challenge_suspicious', 'priority' => 55, 'enabled' => 1, 'action' => 'challenge', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Desafío a navegadores sospechosos', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Parecen navegadores pero acumulan señales raras (riesgo ≥ 60). Las personas pasan el desafío en ~1 s sin hacer nada.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'is_bot', 'is', false ), $c( 'risk', 'gte', 60 ) ) ),
			array( 'preset' => 'block_http_libraries', 'priority' => 60, 'enabled' => 0, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear scripts y librerías (curl, python, Go…)', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Muy eficaz contra scrapers. Revisa antes que ninguna integración tuya (webhooks, apps) use estas librerías.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'category', 'in', array( 'tool' ) ) ) ),
			array( 'preset' => 'block_unknown_bots', 'priority' => 61, 'enabled' => 0, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear bots no identificados', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Bots que se declaran como tales pero no están en la base de datos de bots conocidos.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'category', 'in', array( 'bot' ) ) ) ),
			array( 'preset' => 'block_ai_crawlers', 'priority' => 70, 'enabled' => 0, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear crawlers de IA', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'GPTBot, ClaudeBot, CCBot, Bytespider, PerplexityBot, Meta AI… No afecta a Google Search. Ten en cuenta que dejarás de aparecer en respuestas de esas IA.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'content', 'conditions' => array( $c( 'category', 'in', array( 'ai' ) ) ) ),
			array( 'preset' => 'throttle_seo_tools', 'priority' => 71, 'enabled' => 0, 'action' => 'throttle', 'param' => 120, 'match_type' => 'all',
				'name' => __( 'Frenar herramientas SEO', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Ahrefs, Semrush, Majestic, Moz… a más de 20 peticiones/minuto reciben 429.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'performance', 'conditions' => array( $c( 'category', 'in', array( 'seo' ) ), $c( 'rate_1m', 'gt', 20 ) ) ),
			array( 'preset' => 'block_seo_tools', 'priority' => 72, 'enabled' => 0, 'action' => 'block', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Bloquear herramientas SEO de terceros', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Evita que la competencia analice tus enlaces y contenido. No afecta a Google; sí a tus propias auditorías con esas herramientas.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'content', 'conditions' => array( $c( 'category', 'in', array( 'seo' ) ) ) ),
			array( 'preset' => 'challenge_datacenter', 'priority' => 75, 'enabled' => 0, 'action' => 'challenge', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Desafío a "navegadores" desde datacenters', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Las personas navegan desde casa o el móvil, no desde AWS/OVH/Hetzner. Requiere enriquecimiento rDNS o geolocalización.', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'is_bot', 'is', false ), $c( 'datacenter', 'is', true ) ) ),
			array( 'preset' => 'challenge_tor', 'priority' => 76, 'enabled' => 0, 'action' => 'challenge', 'param' => 0, 'match_type' => 'all',
				'name' => __( 'Desafío a la red Tor', 'bots-lab-pro-bot-traffic-analyzer' ),
				'description' => __( 'Requiere Cloudflare (país T1).', 'bots-lab-pro-bot-traffic-analyzer' ),
				'tag' => 'quality', 'conditions' => array( $c( 'country', 'in', array( 'T1' ) ) ) ),
		);
	}

	/* ------------------------------------------------------------------
	 * Persistence
	 * ------------------------------------------------------------------ */

	public static function install_presets( $only_missing = true ) {
		global $wpdb;
		$t        = WPBL_Bot_DB::t( 'bot_rules' );
		$existing = $wpdb->get_col( $wpdb->prepare( "SELECT preset FROM %i WHERE preset <> ''", $t ) );
		$now      = WPBL_Bot_DB::now();
		foreach ( self::presets() as $p ) {
			if ( $only_missing && in_array( $p['preset'], (array) $existing, true ) ) {
				continue;
			}
			$wpdb->insert( $t, array(
				'name'         => $p['name'],
				'description'  => $p['description'],
				'enabled'      => $p['enabled'],
				'priority'     => $p['priority'],
				'match_type'   => $p['match_type'],
				'conditions'   => wp_json_encode( $p['conditions'] ),
				'action'       => $p['action'],
				'action_param' => $p['param'],
				'preset'       => $p['preset'],
				'created_at'   => $now,
				'updated_at'   => $now,
			) );
		}
		self::compile();
	}

	public static function preset_meta( $key ) {
		foreach ( self::presets() as $p ) {
			if ( $p['preset'] === $key ) {
				return $p;
			}
		}
		return null;
	}

	public static function get_all() {
		global $wpdb;
		$t    = WPBL_Bot_DB::t( 'bot_rules' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY priority ASC, id ASC', $t ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = self::format( $r );
		}
		return $out;
	}

	public static function format( $r ) {
		$meta = $r->preset ? self::preset_meta( $r->preset ) : null;
		$cond = json_decode( (string) $r->conditions, true );
		return array(
			'id'          => (int) $r->id,
			// Built-in rules: name and description always in the admin's language.
			'name'        => $meta ? $meta['name'] : $r->name,
			'description' => $meta ? $meta['description'] : (string) $r->description,
			'enabled'     => (int) $r->enabled,
			'priority'    => (int) $r->priority,
			'match_type'  => $r->match_type,
			'conditions'  => is_array( $cond ) ? $cond : array(),
			'action'      => $r->action,
			'param'       => (int) $r->action_param,
			'preset'      => $r->preset,
			'locked'      => $meta && ! empty( $meta['locked'] ),
			'tag'         => $meta ? $meta['tag'] : 'custom',
			'hits'        => (int) $r->hits,
			'last_hit'    => $r->last_hit,
		);
	}

	/**
	 * Validate + normalise conditions. Returns WP_Error on invalid input.
	 */
	public static function sanitize_conditions( $raw ) {
		if ( ! is_array( $raw ) || ! $raw ) {
			return new WP_Error( 'cond', __( 'La regla necesita al menos una condición.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( count( $raw ) > 12 ) {
			return new WP_Error( 'cond', __( 'Máximo 12 condiciones por regla.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$fields = self::fields();
		$out    = array();
		foreach ( $raw as $c ) {
			$f = isset( $c['f'] ) ? sanitize_key( $c['f'] ) : '';
			$o = isset( $c['o'] ) ? sanitize_key( $c['o'] ) : '';
			$v = isset( $c['v'] ) ? $c['v'] : '';
			if ( ! isset( $fields[ $f ] ) ) {
				return new WP_Error( 'cond', __( 'Campo no válido.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
			$def = $fields[ $f ];
			if ( ! in_array( $o, $def['ops'], true ) ) {
				/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
				return new WP_Error( 'cond', sprintf( __( 'Operador no válido para "%s".', 'bots-lab-pro-bot-traffic-analyzer' ), $def['label'] ) );
			}
			if ( in_array( $o, array( 'empty', 'not_empty' ), true ) ) {
				$v = '';
			} elseif ( 'is' === $o ) {
				$v = ( true === $v || 'true' === $v || '1' === (string) $v || 1 === $v );
			} elseif ( in_array( $o, array( 'gt', 'gte', 'lt', 'lte' ), true ) || ( 'number' === $def['type'] && 'eq' === $o ) ) {
				if ( ! is_numeric( $v ) ) {
					/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
					return new WP_Error( 'cond', sprintf( __( '"%s" necesita un número.', 'bots-lab-pro-bot-traffic-analyzer' ), $def['label'] ) );
				}
				$v = 0 + $v;
			} elseif ( in_array( $o, array( 'in', 'not_in' ), true ) ) {
				$list = is_array( $v ) ? $v : preg_split( '/[\s,]+/', (string) $v );
				$list = array_values( array_filter( array_map( function ( $x ) {
					return substr( sanitize_text_field( (string) $x ), 0, 120 );
				}, $list ), 'strlen' ) );
				if ( 'country' === $f ) {
					$list = array_map( 'strtoupper', $list );
				}
				if ( isset( $def['options'] ) ) {
					$list = array_values( array_intersect( $list, array_keys( $def['options'] ) ) );
				}
				if ( ! $list ) {
					/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
					return new WP_Error( 'cond', sprintf( __( '"%s" necesita al menos un valor.', 'bots-lab-pro-bot-traffic-analyzer' ), $def['label'] ) );
				}
				$v = $list;
			} elseif ( in_array( $o, array( 'in_cidr', 'not_in_cidr' ), true ) || ( 'ip' === $def['type'] ) ) {
				$list = array_values( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) $v ) ) ) );
				foreach ( $list as $cidr ) {
					if ( ! WPBL_IP::is_valid_cidr( $cidr ) ) {
						/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
						return new WP_Error( 'cond', sprintf( __( 'IP o rango no válido: %s', 'bots-lab-pro-bot-traffic-analyzer' ), esc_html( $cidr ) ) );
					}
				}
				if ( ! $list ) {
					return new WP_Error( 'cond', __( 'Indica al menos una IP.', 'bots-lab-pro-bot-traffic-analyzer' ) );
				}
				$v = implode( ',', $list );
			} elseif ( in_array( $o, array( 'regex', 'not_regex' ), true ) ) {
				$v = substr( (string) wp_unslash( $v ), 0, 300 );
				if ( '' === $v || false === @preg_match( self::regex( $v ), '' ) ) {
					return new WP_Error( 'cond', __( 'Expresión regular no válida.', 'bots-lab-pro-bot-traffic-analyzer' ) );
				}
			} elseif ( in_array( $o, array( 'has', 'not_has' ), true ) ) {
				$v = sanitize_key( $v );
				if ( ! isset( $def['options'][ $v ] ) ) {
					return new WP_Error( 'cond', __( 'Señal no válida.', 'bots-lab-pro-bot-traffic-analyzer' ) );
				}
			} else {
				$v = substr( sanitize_text_field( (string) $v ), 0, 300 );
				if ( '' === $v ) {
					/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
					return new WP_Error( 'cond', sprintf( __( '"%s" necesita un valor.', 'bots-lab-pro-bot-traffic-analyzer' ), $def['label'] ) );
				}
			}
			$out[] = array( 'f' => $f, 'o' => $o, 'v' => $v );
		}
		return $out;
	}

	public static function regex( $pattern ) {
		return '~' . str_replace( '~', '\~', $pattern ) . '~i';
	}

	public static function compile() {
		global $wpdb;
		$t     = WPBL_Bot_DB::t( 'bot_rules' );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE enabled = 1 ORDER BY priority ASC, id ASC', $t ) );
		$rules = array();
		$needs = array( 'rate_1m' => false, 'rate_10m_404' => false, 'login_10m' => false );
		foreach ( (array) $rows as $r ) {
			$conds = json_decode( (string) $r->conditions, true );
			if ( ! is_array( $conds ) || ! $conds ) {
				continue;
			}
			foreach ( $conds as $c ) {
				if ( isset( $needs[ $c['f'] ] ) ) {
					$needs[ $c['f'] ] = true;
				}
			}
			$rules[] = array(
				'id'    => (int) $r->id,
				'name'  => $r->name,
				'match' => $r->match_type,
				'conds' => $conds,
				'action'=> $r->action,
				'param' => (int) $r->action_param,
			);
		}
		update_option( self::OPT_RULES, array( 'rules' => $rules, 'needs' => $needs, 'v' => time() ), true );
	}

	public static function compiled() {
		$c = get_option( self::OPT_RULES );
		if ( ! is_array( $c ) || ! isset( $c['rules'] ) ) {
			return array( 'rules' => array(), 'needs' => array() );
		}
		return $c;
	}

	/* ------------------------------------------------------------------
	 * Evaluation
	 * ------------------------------------------------------------------ */

	/**
	 * @param array    $ctx   Request context (see WPBL_Firewall::context()).
	 * @param callable $lazy  Called as $lazy( $field ) for expensive fields.
	 * @return array{matches:array,decision:array|null}
	 */
	public static function evaluate( array $ctx, $lazy = null, $rules = null ) {
		if ( null === $rules ) {
			$rules = self::compiled()['rules'];
		}
		$matches  = array();
		$decision = null;
		foreach ( $rules as $rule ) {
			if ( self::rule_matches( $rule, $ctx, $lazy ) ) {
				$matches[] = $rule['id'];
				if ( in_array( $rule['action'], array( 'allow', 'block', 'challenge', 'throttle', 'ban' ), true ) ) {
					$decision = array( 'action' => $rule['action'], 'rule_id' => $rule['id'], 'param' => $rule['param'], 'name' => $rule['name'] );
					break;
				}
			}
		}
		return array( 'matches' => $matches, 'decision' => $decision );
	}

	public static function rule_matches( array $rule, array &$ctx, $lazy = null ) {
		$any = ( 'any' === $rule['match'] );
		foreach ( $rule['conds'] as $c ) {
			$ok = self::cond_matches( $c, $ctx, $lazy );
			if ( $any && $ok ) {
				return true;
			}
			if ( ! $any && ! $ok ) {
				return false;
			}
		}
		return ! $any;
	}

	public static function cond_matches( array $c, array &$ctx, $lazy = null ) {
		$f = $c['f'];
		$o = $c['o'];
		$v = isset( $c['v'] ) ? $c['v'] : '';

		if ( ! array_key_exists( $f, $ctx ) ) {
			if ( $lazy && is_callable( $lazy ) ) {
				$ctx[ $f ] = call_user_func( $lazy, $f );
			} else {
				return false; // Unknown data never matches (fail-open = never block by accident).
			}
		}
		$val = $ctx[ $f ];
		if ( null === $val ) {
			return false;
		}

		switch ( $o ) {
			case 'eq':
				return is_numeric( $v ) && is_numeric( $val ) ? (float) $val === (float) $v : strtolower( (string) $val ) === strtolower( (string) $v );
			case 'neq':
				return strtolower( (string) $val ) !== strtolower( (string) $v );
			case 'contains':
				return '' !== (string) $v && stripos( (string) $val, (string) $v ) !== false;
			case 'not_contains':
				return stripos( (string) $val, (string) $v ) === false;
			case 'starts_with':
				return stripos( (string) $val, (string) $v ) === 0;
			case 'ends_with':
				$s = (string) $val;
				$e = (string) $v;
				return '' !== $e && strtolower( substr( $s, -strlen( $e ) ) ) === strtolower( $e );
			case 'regex':
				return 1 === @preg_match( self::regex( $v ), (string) $val );
			case 'not_regex':
				return 0 === @preg_match( self::regex( $v ), (string) $val );
			case 'in':
			case 'not_in':
				$list = array_map( 'strtolower', (array) $v );
				$hit  = in_array( strtolower( (string) $val ), $list, true );
				return 'in' === $o ? $hit : ! $hit;
			case 'in_cidr':
			case 'not_in_cidr':
				$hit = WPBL_IP::in_any( (string) $val, explode( ',', (string) $v ) );
				return 'in_cidr' === $o ? $hit : ! $hit;
			case 'gt':
				return (float) $val > (float) $v;
			case 'gte':
				return (float) $val >= (float) $v;
			case 'lt':
				return (float) $val < (float) $v;
			case 'lte':
				return (float) $val <= (float) $v;
			case 'empty':
				return '' === trim( (string) $val ) || '-' === trim( (string) $val );
			case 'not_empty':
				return '' !== trim( (string) $val ) && '-' !== trim( (string) $val );
			case 'is':
				return (bool) $val === (bool) $v;
			case 'has':
				return in_array( $v, (array) $val, true );
			case 'not_has':
				return ! in_array( $v, (array) $val, true );
		}
		return false;
	}

	/* ------------------------------------------------------------------
	 * IP lists
	 * ------------------------------------------------------------------ */

	public static function compile_lists() {
		global $wpdb;
		$t    = WPBL_Bot_DB::t( 'bot_iplist' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, cidr, list, expires_at FROM %i WHERE expires_at IS NULL OR expires_at > %s', $t, WPBL_Bot_DB::now() ) );
		$c    = array( 'allow_ip' => array(), 'allow_cidr' => array(), 'block_ip' => array(), 'block_cidr' => array() );
		foreach ( (array) $rows as $r ) {
			$exp = $r->expires_at ? strtotime( $r->expires_at . ' UTC' ) : 0;
			$k   = $r->list . ( strpos( $r->cidr, '/' ) === false ? '_ip' : '_cidr' );
			if ( '_ip' === substr( $k, -3 ) ) {
				$c[ $k ][ $r->cidr ] = array( (int) $r->id, $exp );
			} else {
				$c[ $k ][] = array( $r->cidr, (int) $r->id, $exp );
			}
		}
		update_option( self::OPT_LISTS, $c, true );
	}

	/**
	 * @return array|null [ list, id ] when the IP is listed.
	 */
	public static function list_lookup( $ip ) {
		$c = get_option( self::OPT_LISTS );
		if ( ! is_array( $c ) ) {
			return null;
		}
		$now = time();
		foreach ( array( 'allow', 'block' ) as $list ) {
			if ( isset( $c[ $list . '_ip' ][ $ip ] ) ) {
				$e = $c[ $list . '_ip' ][ $ip ];
				if ( ! $e[1] || $e[1] > $now ) {
					return array( $list, $e[0] );
				}
			}
			if ( ! empty( $c[ $list . '_cidr' ] ) ) {
				foreach ( $c[ $list . '_cidr' ] as $e ) {
					if ( ( ! $e[2] || $e[2] > $now ) && WPBL_IP::in_cidr( $ip, $e[0] ) ) {
						return array( $list, $e[1] );
					}
				}
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Import / export
	 * ------------------------------------------------------------------ */

}
