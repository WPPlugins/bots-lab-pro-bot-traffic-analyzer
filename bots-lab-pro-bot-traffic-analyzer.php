<?php
/**
 * Plugin Name:       Bots Lab Pro - Bot Traffic Analyzer
 * Plugin URI:        https://wp-store.net/bots-lab-pro-anti-bot-protection/
 * Description:       Análisis completo de los bots que visitan tu web: cuántos son, quiénes son y lo peligrosos que son, con verificación opcional de buscadores y monitor del servidor. Para bloquearlos, Bots Lab Pro. Por WP Pro Lab.
 * Version:           2.3.31
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            WP Pro Lab
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bots-lab-pro-bot-traffic-analyzer
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WPBL_FREE', true );
define( 'WPBL_PRO_URL', 'https://wp-store.net/bots-lab-pro-anti-bot-protection/' );
define( 'WPBL_VERSION', '2.3.31' );
define( 'WPBL_FREE_VERSION', '2.3.31' );
define( 'WPBL_DB_VERSION', '2.5.0' );
define( 'WPBL_PLUGIN_FILE', __FILE__ );
define( 'WPBL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPBL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPBL_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoload classes: WPBL_Bot_Rules -> includes/class-wpbl-bot-rules.php
 */
spl_autoload_register( function ( $class ) {
	if ( strpos( $class, 'WPBL_' ) !== 0 ) {
		return;
	}
	$file = WPBL_PLUGIN_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

register_activation_hook( __FILE__, array( 'WPBL_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPBL_Deactivator', 'deactivate' ) );

/**
 * Custom cron intervals (must be available early).
 */
add_filter( 'cron_schedules', function ( $schedules ) {
	foreach ( array( 1, 3, 5, 10, 15 ) as $m ) {
		$schedules[ 'wpbl_every_' . $m . '_minutes' ] = array(
			'interval' => $m * 60,
			/* translators: %d: minutes */
			'display'  => sprintf( __( 'Cada %d minutos', 'bots-lab-pro-bot-traffic-analyzer' ), $m ),
		);
	}
	return $schedules;
} );

/**
 * Firewall runs as early as possible (before other plugins do work),
 * but never on CLI / cron / when the emergency switch is defined.
 *
 * Emergency switch: define( 'WPBL_SHIELD_DISABLE', true ); in wp-config.php
 */
add_action( 'plugins_loaded', function () {
	WPBL_Firewall::instance()->boot();
}, 1 );

/*
 * Own name for the free version's bootstrap, so it can never collide with Bots Lab Pro's
 * wpbl_init().
 */
function wpbl_free_init() {
	WPBL_Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'wpbl_free_init', 5 );
