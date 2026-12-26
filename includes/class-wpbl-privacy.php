<?php
/**
 * Privacy and GDPR tools (Bots Lab Pro):
 *
 *  - IP anonymisation of real visitors after N days (or of everyone except the dangerous ones, whose IP
 *    is kept for security, a legitimate interest under GDPR art. 6.1.f and recital 49).
 *  - Retention per type of data (normal traffic, threats, visitors, decisions log, shop fraud log, analysed
 *    log files).
 *  - Find, export and erase everything stored about one IP, and the WordPress privacy tools (Tools →
 *    Export / Erase personal data) for an email address (its IPs come from comments and orders).
 *  - Clear list of the third parties that receive data, and a suggested text for the privacy policy.
 */
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

class WPBL_Privacy {



	public static function defaults() {
		return array(
			'anon'       => 'off', // off | humans | all
			'anon_days'  => 7,
			'auto_days'  => 180,
			'fraud_days' => 90,
			'logs_days'  => 30,
		);
	}

	public static function get() {
		return self::defaults();
	}

	/** Third parties that receive data from this site because of Bots Lab Pro. */
	public static function transfers() {
		$fw  = WPBL_Firewall::settings();
		$out = array(
			array( 'name' => __( 'Servidores DNS', 'bots-lab-pro-bot-traffic-analyzer' ), 'what' => __( 'IP de los visitantes que dicen ser buscadores, si activas la verificación automática o pulsas "Verificar DNS"; también IPs de otros visitantes si se activa el enriquecimiento DNS opcional.', 'bots-lab-pro-bot-traffic-analyzer' ), 'when' => __( 'Solo si lo activas o lo pides manualmente', 'bots-lab-pro-bot-traffic-analyzer' ), 'on' => 'off' !== $fw['mode'] && ( ! empty( $fw['dns_verify'] ) || ! empty( $fw['rdns_enrich'] ) ), 'personal' => true ),
			array( 'name' => 'ip-api.com', 'what' => __( 'IP de los visitantes, para conocer su país y proveedor.', 'bots-lab-pro-bot-traffic-analyzer' ) . ' ' . __( 'Conexión cifrada HTTPS obligatoria.', 'bots-lab-pro-bot-traffic-analyzer' ), 'when' => __( 'Solo si eliges la geolocalización por API', 'bots-lab-pro-bot-traffic-analyzer' ), 'on' => 'api' === $fw['geo_provider'], 'personal' => true ),
		);
		return $out;
	}

	public static function policy_markup() {
		$fw = WPBL_Firewall::settings();
		$s  = self::get();
		/* translators: 1: days of normal traffic, 2: days of threats, 3: days of visitors */
		$t  = '<p>' . sprintf( __( 'Para analizar el tráfico de bots usamos Bots Lab Pro - Bot Traffic Analyzer, que registra de cada visita la dirección IP, el navegador (user-agent), la página pedida, la fecha y el resultado. Lo hacemos por interés legítimo en la seguridad de la web (art. 6.1.f del RGPD). El tráfico normal se conserva %1$d días, las amenazas %2$d días y los perfiles de visitante %3$d días.', 'bots-lab-pro-bot-traffic-analyzer' ), (int) $fw['retention_legit'], (int) $fw['retention_requests'], (int) $fw['retention_visitors'] ) . '</p>';
		if ( 'off' !== $s['anon'] ) {
			/* translators: %d: days */
			$t .= '<p>' . sprintf( __( 'Las direcciones IP de los visitantes legítimos se anonimizan pasados %d días.', 'bots-lab-pro-bot-traffic-analyzer' ), (int) $s['anon_days'] ) . '</p>';
		}
		$third = array();
		foreach ( self::transfers() as $x ) {
			if ( $x['on'] && $x['personal'] ) {
				$third[] = $x['name'];
			}
		}
		if ( $third ) {
			/* translators: %s: list of services */
			$t .= '<p>' . sprintf( __( 'Para ello pueden recibir datos los siguientes servicios: %s.', 'bots-lab-pro-bot-traffic-analyzer' ), implode( ', ', $third ) ) . '</p>';
		}
		$t .= '<p>' . __( 'Puedes pedir el acceso o la supresión de tus datos por los medios de contacto de esta web.', 'bots-lab-pro-bot-traffic-analyzer' ) . '</p>';
		return $t;
	}

	public static function policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Bots Lab Pro', wp_kses_post( self::policy_markup() ) );
		}
	}

	public static function panel() {
		$fw = WPBL_Firewall::settings();
		return array(
			'settings'  => self::get(),
			'retention' => array( 'retention_requests' => (int) $fw['retention_requests'], 'retention_legit' => (int) $fw['retention_legit'], 'retention_visitors' => (int) $fw['retention_visitors'] ),
			'transfers' => self::transfers(),
			'policy'    => self::policy_markup(),
			'policy_url'=> admin_url( 'options-privacy.php?tab=policyguide' ),
		);
	}
}
