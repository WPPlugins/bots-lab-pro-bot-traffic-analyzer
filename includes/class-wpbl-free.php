<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Bots Lab Pro - Bot Traffic Analyzer: complete analysis, no actions.
 *
 *  - Every request is analysed exactly as in Pro (detection, risk, search engine verification,
 *    rules evaluated in monitor mode), so the totals, charts and threat messages are real.
 *  - Only analysis routes of the API answer. Every action (block, allow, rules, automation,
 *    settings…) is refused on the server with code "pro"; the panel explains what Pro would do.
 *  - Every visitor is shown with its full detail: nothing is hidden or replaced.
 */
class WPBL_Free {

	/**
	 * Autopilot card (Pro feature, not included): always shown as off, with the same fields the panel reads.
	 */
	public static function autopilot_status() {
		$s = WPBL_Firewall::settings();
		return array(
			'on'      => false,
			'since'   => 0,
			'last'    => 0,
			'healthy' => false,
			'week'    => 0,
			'day'     => 0,
			'total'   => 0,
			'nets'    => 0,
			'next'    => (int) wp_next_scheduled( 'wpbl_bot_maintenance' ),
			'report'  => 0,
			'mode'    => $s['mode'],
		);
	}


	public static function client_data() { return array( 'url' => WPBL_PRO_URL ); }
}
