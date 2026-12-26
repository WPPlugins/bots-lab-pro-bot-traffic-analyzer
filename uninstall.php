<?php
/**
 * Uninstall: removes data only if the admin enabled "Delete data on uninstall".
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

// The data is shared with Bots Lab Pro: never delete it while the Pro is installed.
foreach ( (array) glob( WP_PLUGIN_DIR . '/*/bot-shield.php' ) as $wpbl_pro ) {
	if ( $wpbl_pro && false === strpos( $wpbl_pro, '/bot-shield-free/' ) ) {
		return;
	}
}

delete_option( 'wpbl_welcome_pending' );

$wpbl_shield = get_option( 'wpbl_shield_settings', array() );
if ( empty( $wpbl_shield['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'wpbl_metrics', 'wpbl_alerts', 'wpbl_bot_visitors', 'wpbl_bot_requests', 'wpbl_bot_rules', 'wpbl_bot_iplist', 'wpbl_log_jobs', 'wpbl_log_entries' ) as $wpbl_t ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $wpbl_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
}
foreach ( array( 'wpbl_settings', 'wpbl_language', 'wpbl_beacon_opt_in', 'wpbl_shield_settings', 'wpbl_shield_rules_c', 'wpbl_shield_lists_c', 'wpbl_shield_mmdb', 'wpbl_admin_ips', 'wpbl_db_version', 'wpbl_cpu_prev', 'wpbl_net_prev', 'wpbl_mysql_prev', 'wpbl_watchlist', 'wpbl_kicked', 'wpbl_honeypot_slug', 'wpbl_auto_log', 'wpbl_auto_pending' ) as $wpbl_o ) {
	delete_option( $wpbl_o );
}
$wpbl_up  = wp_upload_dir( null, false );
$wpbl_dir = trailingslashit( $wpbl_up['basedir'] ) . 'bots-lab-pro-bot-traffic-analyzer';
if ( is_dir( $wpbl_dir ) ) {
	foreach ( (array) glob( $wpbl_dir . '/{,.}*', GLOB_BRACE ) as $wpbl_f ) {
		if ( is_file( $wpbl_f ) ) {
			wp_delete_file( $wpbl_f );
		}
	}
	@rmdir( $wpbl_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes the plugin's own, now empty, uploads folder on uninstall.
}
