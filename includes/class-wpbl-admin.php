<?php
defined( 'ABSPATH' ) || exit;

// This plugin stores its own analytics in custom tables, so direct queries are required (there is
// no WordPress API for custom tables) and results are live data that must not be cached.
// Table names come from $wpdb->prefix plus fixed suffixes and fixed SQL fragments defined in this
// plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange


/**
 * Admin menus, assets and page shells. The native side menu starts folded only on our own screens.
 */
class WPBL_Admin {

	/** @var WPBL_Database */
	private $db;

	/** @var string[] hook suffixes of our pages */
	private $hooks = array();

	public function __construct( WPBL_Database $db ) {
		$this->db = $db;
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
		add_filter( 'plugin_action_links_' . WPBL_PLUGIN_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	public function register_menu() {
		$position = WPBL_Firewall::settings()['admin_menu_position'];
		$position = in_array( $position, array( '3', '26', '80' ), true ) ? (int) $position : 80;
		$this->hooks['shield'] = add_menu_page(
			__( 'Bots Lab Pro', 'bots-lab-pro-bot-traffic-analyzer' ),
			__( 'Bots Lab Pro', 'bots-lab-pro-bot-traffic-analyzer' ),
			'manage_options',
			'wpbl-shield',
			array( $this, 'render_shield' ),
			'dashicons-shield',
			$position
		);
		add_submenu_page( 'wpbl-shield', __( 'Bots Lab Pro', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Bots y seguridad', 'bots-lab-pro-bot-traffic-analyzer' ), 'manage_options', 'wpbl-shield', array( $this, 'render_shield' ) );
		// Server resources page.
		$this->hooks['server'] = add_submenu_page( 'wpbl-shield', __( 'Servidor', 'bots-lab-pro-bot-traffic-analyzer' ), __( 'Servidor', 'bots-lab-pro-bot-traffic-analyzer' ), 'manage_options', 'wpbl-server', array( $this, 'render_server' ) );
		// Free version: link to Bots Lab Pro.
		global $submenu;
		$submenu['wpbl-shield'][] = array( '<span style="color:#b3f05a;font-weight:600">' . esc_html__( 'Conseguir Pro', 'bots-lab-pro-bot-traffic-analyzer' ) . ' ↗</span>', 'manage_options', WPBL_PRO_URL ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}

	public function action_links( $links ) {
		$links[] = '<a href="' . esc_url( WPBL_PRO_URL ) . '" target="_blank" rel="noopener" style="color:#3c8a00;font-weight:600">' . esc_html__( 'Actualizar a Pro', 'bots-lab-pro-bot-traffic-analyzer' ) . '</a>';
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wpbl-shield' ) ) . '">' . esc_html__( 'Panel', 'bots-lab-pro-bot-traffic-analyzer' ) . '</a>' );
		return $links;
	}

	private function current_page() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return '';
		}
		foreach ( $this->hooks as $k => $h ) {
			if ( $h && $screen->id === $h ) {
				return $k;
			}
		}
		return '';
	}

	public function body_class( $classes ) {
		if ( $this->current_page() ) {
			// Use the native WordPress layout without updating the global mfold user setting.
			$classes .= ' wpbl-screen';
			if ( ! in_array( 'folded', preg_split( '/\s+/', trim( $classes ) ), true ) ) {
				$classes .= ' folded';
			}
		}
		return $classes;
	}

	public function register_widget() {
		$settings = get_option( 'wpbl_settings', array() );
		if ( empty( $settings['widget_enabled'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'wpbl_dashboard_widget', __( 'Bots Lab Pro', 'bots-lab-pro-bot-traffic-analyzer' ), array( $this, 'render_widget' ) );
	}

	public function enqueue_assets( $hook ) {
		$page = '';
		foreach ( $this->hooks as $k => $h ) {
			if ( $h === $hook ) {
				$page = $k;
			}
		}
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'wpbl-admin', WPBL_PLUGIN_URL . 'assets/css/admin.css', array(), WPBL_FREE_VERSION );
			return;
		}
		if ( ! $page ) {
			return;
		}

		wp_enqueue_style( 'wpbl-admin', WPBL_PLUGIN_URL . 'assets/css/admin.css', array(), WPBL_FREE_VERSION );
		if ( 'license' === $page ) {
			return;
		}
		wp_enqueue_script( 'wpbl-charts', WPBL_PLUGIN_URL . 'assets/js/wpbl-charts.js', array(), WPBL_FREE_VERSION, true );
		wp_enqueue_script( 'wpbl-core', WPBL_PLUGIN_URL . 'assets/js/wpbl-core.js', array( 'wpbl-charts' ), WPBL_FREE_VERSION, true );
		wp_enqueue_script( 'wpbl-free', WPBL_PLUGIN_URL . 'assets/js/wpbl-free.js', array( 'wpbl-core' ), WPBL_FREE_VERSION, true );
		wp_enqueue_script( 'wpbl-' . $page, WPBL_PLUGIN_URL . 'assets/js/wpbl-' . $page . '.js', array( 'wpbl-free' ), WPBL_FREE_VERSION, true );
		if ( 'shield' === $page ) {
			wp_enqueue_script( 'wpbl-dossier', WPBL_PLUGIN_URL . 'assets/js/wpbl-dossier.js', array( 'wpbl-shield' ), WPBL_FREE_VERSION, true );
			wp_enqueue_script( 'wpbl-intel', WPBL_PLUGIN_URL . 'assets/js/wpbl-intel.js', array( 'wpbl-dossier' ), WPBL_FREE_VERSION, true );
			wp_enqueue_script( 'wpbl-modules', WPBL_PLUGIN_URL . 'assets/js/wpbl-modules.js', array( 'wpbl-shield', 'wpbl-intel' ), WPBL_FREE_VERSION, true );
			wp_enqueue_script( 'wpbl-preview', WPBL_PLUGIN_URL . 'assets/js/wpbl-preview.js', array( 'wpbl-modules', 'wpbl-dossier' ), WPBL_FREE_VERSION, true );
		}

		$cats = WPBL_Bot_Signatures::categories();
		$flags = array();
		foreach ( WPBL_Bot_Detector::flags() as $k => $f ) {
			$flags[ $k ] = array( 'label' => $f[1], 'weight' => $f[0] );
		}
		$server_settings = get_option( 'wpbl_settings', array() );
		$server_settings = is_array( $server_settings ) ? $server_settings : array();
		$server_settings['thresholds'] = WPBL_Server_View::thresholds( $server_settings );

		wp_localize_script( 'wpbl-charts', 'wpblData', array(
			'i18n'       => self::js_i18n(),
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'postUrl'    => admin_url( 'admin-post.php' ),
			'nonce'      => wp_create_nonce( 'wpbl_admin' ),
			'page'       => $page,
			'welcomePending' => (bool) get_option( 'wpbl_welcome_pending', false ),
			'version'    => WPBL_VERSION,
			'urls'       => array(
				'shield' => admin_url( 'admin.php?page=wpbl-shield' ),
				'server' => admin_url( 'admin.php?page=wpbl-server' ),
			),
			'tzOffset'   => (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ),
			'locale'     => str_replace( '_', '-', WPBL_Plugin::locale() ),
			'language'   => WPBL_Plugin::language_choice(),
			'languages'  => WPBL_Plugin::languages(),
			'categories' => $cats,
			'flags'      => $flags,
			'shield'     => WPBL_Firewall::settings(),
			'server'     => array(
				'settings'    => $server_settings,
				'liveRefresh' => isset( $server_settings['live_refresh_seconds'] ) ? (int) $server_settings['live_refresh_seconds'] : 15,
			),
			'yourIp'     => WPBL_IP::client_ip(),
			'mmdb'       => get_option( 'wpbl_shield_mmdb', array() ),
			'uploadMax'  => wp_max_upload_size(),
			'disabledConst' => defined( 'WPBL_SHIELD_DISABLE' ) && WPBL_SHIELD_DISABLE,
			'free'       => WPBL_Free::client_data(),
		) );
	}

	/**
	 * Dictionary for the admin JavaScript (Spanish original => user's language).
	 * Empty for Spanish: the scripts already contain the original texts.
	 */
	public static function js_i18n() {
		if ( 0 === strpos( WPBL_Plugin::locale(), 'es' ) ) {
			return new stdClass();
		}
		$all = include WPBL_PLUGIN_DIR . 'includes/i18n-js.php';
		$out = array();
		foreach ( (array) $all as $k => $v ) {
			if ( $k !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out ? $out : new stdClass();
	}

	public function render_shield() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = 'shield';
		include WPBL_PLUGIN_DIR . 'includes/views/shell.php';
	}

	public function render_server() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = 'server';
		include WPBL_PLUGIN_DIR . 'includes/views/shell.php';
	}

	public function render_widget() {
		global $wpdb;
		$latest   = $this->db->get_latest_metric();
		$settings = get_option( 'wpbl_settings', array() );
		$status   = WPBL_Server_View::status( $latest, $settings );
		$r        = WPBL_Bot_DB::t( 'bot_requests' );
		$since    = WPBL_Bot_DB::ago( DAY_IN_SECONDS );
		$traffic  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total, SUM(is_bot = 1) bots, SUM(action IN ('block','ban','throttle','challenge') AND simulated = 0) blocked FROM %i WHERE ts >= %s", $r, $since ) );
		$mode     = WPBL_Firewall::settings()['mode'];
		include WPBL_PLUGIN_DIR . 'includes/views/widget.php';
	}
}
