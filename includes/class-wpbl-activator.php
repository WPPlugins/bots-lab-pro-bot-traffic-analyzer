<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin activation.
 */
class WPBL_Activator {

	public static function activate() {
		$db = new WPBL_Database();
		$db->create_tables();
		WPBL_Bot_DB::create_tables();

		$defaults = array(
			'collection_interval'  => 3,
			'live_refresh_seconds' => 15,
			'retention_days'       => 90,
			'display_days'         => 30,
			'thresholds'           => array(
				'memory_warning'  => 75,
				'memory_critical' => 90,
				'load_warning'    => 2.0,
				'load_critical'   => 4.0,
				'disk_warning'    => 80,
				'disk_critical'   => 92,
			),
			'email'                => array(
				'enabled'          => false,
				'recipients'       => get_option( 'admin_email' ),
				'from_name'        => 'Bots Lab Pro',
				'critical_enabled' => true,
				'warning_enabled'  => false,
				'daily_digest'     => false,
				'weekly_digest'    => true,
				'cooldown_minutes' => 60,
				'subject_critical' => '[CRÍTICO] Recursos del servidor altos en {site}',
				'subject_warning'  => '[AVISO] Recursos del servidor elevados en {site}',
				'subject_daily'    => 'Informe diario del servidor – {site}',
				'subject_weekly'   => 'Informe semanal del servidor – {site}',
			),
			'widget_enabled'       => true,
		);
		if ( false === get_option( 'wpbl_settings', false ) ) {
			update_option( 'wpbl_settings', $defaults, false );
		}
		if ( false === get_option( 'wpbl_shield_settings', false ) ) {
			// Always start in monitor mode: nothing is blocked until the admin reviews the data.
			add_option( 'wpbl_shield_settings', WPBL_Firewall::defaults(), '', true );
			add_option( 'wpbl_welcome_pending', 1, '', false );
		}

		WPBL_Bot_Rules::install_presets( true );
		WPBL_Bot_Rules::compile_lists();
		WPBL_Geo::ensure_dir();

		// Whitelist the admin activating the plugin.
		if ( function_exists( 'wp_get_current_user' ) && current_user_can( 'manage_options' ) ) {
			$ips                          = get_option( 'wpbl_admin_ips', array() );
			$ips                          = is_array( $ips ) ? $ips : array();
			$ips[ WPBL_IP::client_ip() ]   = time() + 30 * DAY_IN_SECONDS;
			update_option( 'wpbl_admin_ips', $ips, true );
		}

		$settings = get_option( 'wpbl_settings', $defaults );
		WPBL_Plugin::reschedule_collection( $settings['collection_interval'] ?? 3 );
		foreach ( array( 'wpbl_cleanup_old_data' => 'daily', 'wpbl_bot_cleanup' => 'daily', 'wpbl_bot_maintenance' => 'wpbl_every_5_minutes' ) as $hook => $rec ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 60, $rec, $hook );
			}
		}


		$collector = new WPBL_Collector( $db );
		$collector->collect();

		update_option( 'wpbl_db_version', WPBL_DB_VERSION, false );
	}
}
