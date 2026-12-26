<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin deactivation. Data and settings are kept.
 */
class WPBL_Deactivator {

	public static function deactivate() {
		foreach ( array( 'wpbl_collect_metrics', 'wpbl_cleanup_old_data', 'wpbl_daily_digest', 'wpbl_weekly_digest', 'wpbl_bot_maintenance', 'wpbl_bot_verify_soon', 'wpbl_bot_cleanup', 'wpbl_auto_notify', 'wpbl_auto_digest', 'wpbl_autopilot_report' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
