<?php
defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class (Singleton).
 */
class WPBL_Plugin {

	/** @var WPBL_Plugin|null */
	private static $instance = null;

	/** @var WPBL_Database */
	public $db;
	/** @var WPBL_Collector */
	public $collector;
	/** @var WPBL_Admin */
	public $admin;
	/** @var WPBL_Api */
	public $api;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 0 );

		$this->db        = new WPBL_Database();
		$this->collector = new WPBL_Collector( $this->db );

		add_action( 'init', array( $this, 'maybe_upgrade' ), 1 );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( 'WPBL_Geo', 'legacy_storage_notice' ) );
			$this->admin = new WPBL_Admin( $this->db );
			if ( wp_doing_ajax() || is_admin() ) {
				$this->api = new WPBL_Api( $this->db, $this->collector );
			}
		}

		// Server metrics.
		add_action( 'wpbl_collect_metrics', array( $this->collector, 'collect' ) );
		add_action( 'wpbl_cleanup_old_data', array( $this->db, 'cleanup_old_data' ) );

		// Bots Lab Pro background jobs.
		add_action( 'wpbl_bot_maintenance', array( 'WPBL_Bot_Verifier', 'run_maintenance' ) );
		add_action( 'wpbl_bot_verify_soon', array( 'WPBL_Bot_Verifier', 'run_maintenance' ) );
		add_action( 'wpbl_bot_cleanup', array( 'WPBL_Bot_DB', 'cleanup' ) );

		add_action( 'init', array( $this, 'ensure_schedules' ) );
	}

	public function ensure_schedules() {
		if ( ! wp_next_scheduled( 'wpbl_collect_metrics' ) ) {
			$s = get_option( 'wpbl_settings', array() );
			self::reschedule_collection( $s['collection_interval'] ?? 3 );
		}
		if ( ! wp_next_scheduled( 'wpbl_cleanup_old_data' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'wpbl_cleanup_old_data' );
		}
		if ( ! wp_next_scheduled( 'wpbl_bot_maintenance' ) ) {
			wp_schedule_event( time() + 60, 'wpbl_every_5_minutes', 'wpbl_bot_maintenance' );
		}
		if ( ! wp_next_scheduled( 'wpbl_bot_cleanup' ) ) {
			wp_schedule_event( time() + 900, 'daily', 'wpbl_bot_cleanup' );
		}
	}

	/**
	 * Schema + presets upgrade (runs once per version, also covers updates without re-activation).
	 */
	public function maybe_upgrade() {
		$installed = get_option( 'wpbl_db_version', '0' );
		if ( version_compare( $installed, WPBL_DB_VERSION, '>=' ) ) {
			return;
		}
		if ( get_transient( 'wpbl_upgrading' ) ) {
			return;
		}
		set_transient( 'wpbl_upgrading', 1, 60 );
		$this->db->create_tables();
		WPBL_Bot_DB::create_tables();
		WPBL_Bot_Rules::install_presets( true );
		WPBL_Bot_Rules::compile_lists();
		WPBL_Firewall::honeypot_slug();
		if ( version_compare( $installed, '2.5.0', '<' ) && version_compare( $installed, '0', '>' ) ) {
			WPBL_Bot_Verifier::repair_false_fakes();
		}
		if ( false === get_option( 'wpbl_shield_settings', false ) ) {
			add_option( 'wpbl_shield_settings', WPBL_Firewall::defaults(), '', true );
		}
		update_option( 'wpbl_db_version', WPBL_DB_VERSION, false );
		delete_transient( 'wpbl_upgrading' );
	}

	/**
	 * Languages the plugin ships with (Spanish is the original).
	 */
	public static function languages() {
		$out   = array( 'es_ES' => 'Español' );
		$files = array_merge( ( glob( WPBL_PLUGIN_DIR . 'languages/bots-lab-pro-bot-traffic-analyzer-*.mo' ) ?: array() ), ( glob( WP_LANG_DIR . '/plugins/bots-lab-pro-bot-traffic-analyzer-*.mo' ) ?: array() ) );
		foreach ( $files ? $files : array() as $f ) {
			$l         = substr( basename( $f, '.mo' ), strlen( 'bots-lab-pro-bot-traffic-analyzer-' ) );
			$out[ $l ] = self::language_name( $l );
		}
		return $out;
	}

	private static function language_name( $l ) {
		$names = array(
			'es_ES' => 'Español', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'fr_FR' => 'Français', 'de_DE' => 'Deutsch',
			'it_IT' => 'Italiano', 'pt_PT' => 'Português', 'pt_BR' => 'Português (Brasil)', 'nl_NL' => 'Nederlands', 'ca' => 'Català',
		);
		if ( isset( $names[ $l ] ) ) {
			return $names[ $l ];
		}
		if ( function_exists( 'locale_get_display_name' ) ) {
			$n = locale_get_display_name( $l, $l );
			if ( $n ) {
				return $n;
			}
		}
		return $l;
	}

	/** Language chosen in Settings ("auto" = the WordPress language). */
	public static function language_choice() {
		$pick = get_option( 'wpbl_language', 'auto' );
		return ( is_string( $pick ) && 'auto' !== $pick && isset( self::languages()[ $pick ] ) ) ? $pick : 'auto';
	}

	/** Locale the plugin is shown in. */
	public static function locale() {
		$pick = self::language_choice();
		return 'auto' === $pick ? determine_locale() : $pick;
	}

	/**
	 * Spanish is the original language. Any other language without its own translation
	 * falls back to English (en_US), so non-Spanish sites never see Spanish texts.
	 * The language chosen in Settings wins over the WordPress language.
	 */
	public static function load_textdomain() {
		$dir    = WPBL_PLUGIN_DIR . 'languages/';
		$locale = self::locale();
		unload_textdomain( 'bots-lab-pro-bot-traffic-analyzer' );
		if ( 0 === strpos( $locale, 'es' ) ) {
			// Original texts: never load another translation for this plugin.
			add_filter( 'override_load_textdomain', function ( $override, $domain ) {
				return 'bots-lab-pro-bot-traffic-analyzer' === $domain ? true : $override;
			}, 10, 2 );
			return;
		}
		$has  = function ( $mo ) {
			return is_readable( $mo ) || is_readable( preg_replace( '/\.mo$/', '.l10n.php', $mo ) );
		};
		$wp = WP_LANG_DIR . '/plugins/bots-lab-pro-bot-traffic-analyzer-' . $locale . '.mo';
		$file = $has( $wp ) ? $wp : $dir . 'bots-lab-pro-bot-traffic-analyzer-' . $locale . '.mo';
		if ( ! $has( $file ) ) { $file = $dir . 'bots-lab-pro-bot-traffic-analyzer-en_US.mo'; }
		load_textdomain( 'bots-lab-pro-bot-traffic-analyzer', $file, $locale );
		// Keep WordPress from swapping in its own language for this plugin later on.
		add_filter( 'override_load_textdomain', function ( $override, $domain ) {
			return ( 'bots-lab-pro-bot-traffic-analyzer' === $domain && is_textdomain_loaded( 'bots-lab-pro-bot-traffic-analyzer' ) ) ? true : $override;
		}, 10, 2 );
	}

	public static function reschedule_collection( $minutes ) {
		$minutes = absint( $minutes );
		if ( ! in_array( $minutes, array( 1, 3, 5, 10, 15 ), true ) ) {
			$minutes = 3;
		}
		wp_clear_scheduled_hook( 'wpbl_collect_metrics' );
		wp_schedule_event( time() + 30, 'wpbl_every_' . $minutes . '_minutes', 'wpbl_collect_metrics' );
	}
}
