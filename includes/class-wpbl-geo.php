<?php
defined( 'ABSPATH' ) || exit;

/**
 * Country / ASN resolution.
 *
 * Priority:
 *  1. CDN / server headers (Cloudflare CF-IPCountry, mod_geoip, etc.) – free, instant.
 *  2. Local MaxMind / DB-IP .mmdb files uploaded by the admin – private, fast.
 *  3. Optional remote API (ip-api.com, batch, in background cron only) – off by default.
 */
class WPBL_Geo {

	/** @var array<string,WPBL_MMDB_Reader|false> */
	private static $readers = array();

	public static function dir() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'bots-lab-pro-bot-traffic-analyzer';
	}

	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) || is_link( $dir ) ) { return self::private_error(); }
		// Deny access on Apache/IIS. Check actual HTTP access before storing private data.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( ! WP_Filesystem( false, $dir, true ) || 'direct' !== $wp_filesystem->method ) { return self::private_error(); }
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			$wp_filesystem->put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			$wp_filesystem->put_contents( $dir . '/index.php', "<?php // Silence.\n" );
		}
		if ( ! file_exists( $dir . '/web.config' ) ) {
			$wp_filesystem->put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
		}
		if ( ! is_dir( $dir ) || is_link( $dir ) ) { return self::private_error(); }
		return $dir;
	}

	private static function private_error() {
		return new WP_Error( 'wpbl_private_storage', __( 'El servidor debe impedir el acceso web directo a los archivos privados antes de subirlos.', 'bots-lab-pro-bot-traffic-analyzer' ) );
	}

	/** Verify denial using harmless probe files, never visitor data. Fail closed. */
	public static function verify_private_dir() {
		$dir = self::ensure_dir();
		if ( is_wp_error( $dir ) ) { return $dir; }
		$up = wp_upload_dir( null, false );
		$base = trailingslashit( $up['baseurl'] ) . 'bots-lab-pro-bot-traffic-analyzer/';
		foreach ( array( 'log-%s.log', 'log-%s.log.tmp', 'country-%s.mmdb', 'asn-%s.mmdb' ) as $pattern ) {
			$name = sprintf( $pattern, wp_generate_password( 32, false, false ) );
			$file = $dir . '/' . $name;
			global $wp_filesystem;
			if ( $wp_filesystem->exists( $file ) || is_link( $file ) ) { return self::private_error(); }
			if ( ! $wp_filesystem->put_contents( $file, 'WPBL harmless access check', FS_CHMOD_FILE ) ) {
				$wp_filesystem->delete( $file );
				return self::private_error();
			}
			$response = wp_remote_get( $base . $name, array( 'timeout' => 5, 'redirection' => 0, 'cookies' => array(), 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			wp_delete_file( $file );
			if ( is_wp_error( $response ) || 403 !== (int) wp_remote_retrieve_response_code( $response ) ) { return self::private_error(); }
		}
		return $dir;
	}

	/** Warn administrators about legacy files if the current storage check fails. */
	public static function legacy_storage_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! is_dir( self::dir() ) ) { return; }
		$status = get_transient( 'wpbl_private_storage_check' );
		if ( false === $status ) {
			$status = is_wp_error( self::verify_private_dir() ) ? 'unsafe' : 'denied';
			set_transient( 'wpbl_private_storage_check', $status, HOUR_IN_SECONDS );
		}
		if ( 'unsafe' === $status ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bots Lab: private storage could not be verified. Existing imported files may be exposed. Configure the web server to deny all access to the plugin uploads directory or remove the imported files.', 'bots-lab-pro-bot-traffic-analyzer' ) . '</p></div>';
		}
	}

	public static function mmdb_path( $kind ) {
		$s = get_option( 'wpbl_shield_mmdb', array() );
		if ( empty( $s[ $kind ]['file'] ) ) {
			return '';
		}
		$f = self::dir() . '/' . basename( $s[ $kind ]['file'] );
		return ! is_link( $f ) && is_readable( $f ) ? $f : '';
	}

	private static function reader( $kind ) {
		if ( array_key_exists( $kind, self::$readers ) ) {
			return self::$readers[ $kind ];
		}
		self::$readers[ $kind ] = false;
		$file = self::mmdb_path( $kind );
		if ( $file ) {
			try {
				self::$readers[ $kind ] = new WPBL_MMDB_Reader( $file );
			} catch ( Exception $e ) {
				self::$readers[ $kind ] = false;
			}
		}
		return self::$readers[ $kind ];
	}

	/**
	 * Country from trusted request headers (current request only).
	 */
	public static function country_from_headers() {
		$keys = array( 'HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE', 'HTTP_X_GEOIP_COUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_APPENGINE_COUNTRY', 'MM_COUNTRY_CODE' );
		foreach ( $keys as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$c = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ) ), 0, 2 ) );
				if ( 2 === strlen( $c ) && 'XX' !== $c && 'ZZ' !== $c ) {
					return $c; // 'T1' = Tor exit node (Cloudflare).
				}
			}
		}
		return '';
	}

	/**
	 * Local lookup using uploaded .mmdb files.
	 *
	 * @return array{country:string,asn:string}
	 */
	public static function lookup_local( $ip ) {
		$out = array( 'country' => '', 'asn' => '' );
		try {
			$r = self::reader( 'country' );
			if ( $r ) {
				$rec = $r->get( $ip );
				if ( is_array( $rec ) ) {
					if ( ! empty( $rec['country']['iso_code'] ) ) {
						$out['country'] = strtoupper( substr( $rec['country']['iso_code'], 0, 2 ) );
					} elseif ( ! empty( $rec['registered_country']['iso_code'] ) ) {
						$out['country'] = strtoupper( substr( $rec['registered_country']['iso_code'], 0, 2 ) );
					} elseif ( ! empty( $rec['country_code'] ) ) {
						$out['country'] = strtoupper( substr( $rec['country_code'], 0, 2 ) );
					}
				}
			}
			$a = self::reader( 'asn' );
			if ( $a ) {
				$rec = $a->get( $ip );
				if ( is_array( $rec ) ) {
					$num = isset( $rec['autonomous_system_number'] ) ? $rec['autonomous_system_number'] : ( isset( $rec['asn'] ) ? $rec['asn'] : '' );
					$org = isset( $rec['autonomous_system_organization'] ) ? $rec['autonomous_system_organization'] : ( isset( $rec['as_name'] ) ? $rec['as_name'] : '' );
					$out['asn'] = trim( ( $num ? 'AS' . preg_replace( '/^AS/i', '', (string) $num ) . ' ' : '' ) . $org );
				}
			}
		} catch ( Exception $e ) {
			// Corrupt DB: fail silently, never break the site.
		}
		return $out;
	}

	/**
	 * Background batch lookup via ip-api.com (only when the admin enables it).
	 *
	 * Callers must pass only IPs that could not be located locally. As a second safeguard,
	 * any IP that the local .mmdb database can locate is dropped here and never sent.
	 *
	 * @param string[] $ips
	 * @return array ip => [country, asn, hosting, proxy]
	 */
	public static function lookup_remote_batch( array $ips ) {
		$settings = WPBL_Firewall::settings();
		$key = (string) ( $settings['geo_api_key'] ?? '' );
		if ( 'off' === $settings['mode'] || 'api' !== $settings['geo_provider'] || '' === $key ) { return array(); }
		$ips = array_values( array_unique( array_filter( $ips, array( 'WPBL_IP', 'is_public' ) ) ) );
		$ips = array_values( array_filter( $ips, function ( $ip ) {
			$local = self::lookup_local( $ip );
			return '' === $local['country'];
		} ) );
		if ( ! $ips ) {
			return array();
		}
		$ips  = array_slice( $ips, 0, 100 );
		$body = array();
		foreach ( $ips as $ip ) {
			$body[] = array( 'query' => $ip, 'fields' => 'status,query,countryCode,as,org,hosting,proxy' );
		}
		$url = 'https://pro.ip-api.com/batch?key=' . rawurlencode( $key );
		$res = wp_remote_post( $url, array(
			'timeout' => 8,
			'redirection' => 0,
			'sslverify' => true,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		if ( is_array( $data ) ) {
			foreach ( $data as $row ) {
				if ( empty( $row['query'] ) || ( isset( $row['status'] ) && 'success' !== $row['status'] ) ) {
					continue;
				}
				$out[ $row['query'] ] = array(
					'country' => isset( $row['countryCode'] ) ? strtoupper( substr( $row['countryCode'], 0, 2 ) ) : '',
					'asn'     => trim( ( isset( $row['as'] ) ? $row['as'] : '' ) ),
					'hosting' => ! empty( $row['hosting'] ),
					'proxy'   => ! empty( $row['proxy'] ),
				);
			}
		}
		return $out;
	}

}
