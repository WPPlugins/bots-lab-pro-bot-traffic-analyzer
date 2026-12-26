<?php
defined( 'ABSPATH' ) || exit;

/**
 * IP helpers: secure client IP resolution, CIDR matching (IPv4 + IPv6).
 *
 * Security note: headers such as X-Forwarded-For can be forged by anyone.
 * We only trust them when the direct peer (REMOTE_ADDR) is a known proxy
 * (Cloudflare ranges, private/loopback reverse proxy, or user-defined).
 */
class WPBL_IP {

	/** Cloudflare published ranges (https://www.cloudflare.com/ips/). */
	const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** @var string|null */
	private static $cached = null;

	public static function is_valid( $ip ) {
		return is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP );
	}

	public static function is_v6( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
	}

	public static function is_public( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Normalise: lowercase, compress IPv6, unwrap IPv4-mapped IPv6.
	 */
	public static function normalize( $ip ) {
		$ip = trim( (string) $ip );
		if ( ! self::is_valid( $ip ) ) {
			return '';
		}
		$bin = inet_pton( $ip );
		if ( false === $bin ) {
			return '';
		}
		if ( 16 === strlen( $bin ) && substr( $bin, 0, 12 ) === "\0\0\0\0\0\0\0\0\0\0\xff\xff" ) {
			return inet_ntop( substr( $bin, 12 ) );
		}
		return inet_ntop( $bin );
	}

	/**
	 * Accepts "1.2.3.4", "1.2.3.0/24", "2001:db8::/32".
	 */
	public static function is_valid_cidr( $cidr ) {
		$cidr = trim( (string) $cidr );
		if ( strpos( $cidr, '/' ) === false ) {
			return self::is_valid( $cidr );
		}
		list( $net, $bits ) = explode( '/', $cidr, 2 );
		if ( ! self::is_valid( $net ) || ! ctype_digit( $bits ) ) {
			return false;
		}
		$max = self::is_v6( $net ) ? 128 : 32;
		return (int) $bits >= 0 && (int) $bits <= $max;
	}

	public static function in_cidr( $ip, $cidr ) {
		$ip   = self::normalize( $ip );
		$cidr = trim( (string) $cidr );
		if ( '' === $ip || '' === $cidr ) {
			return false;
		}
		if ( strpos( $cidr, '/' ) === false ) {
			return self::normalize( $cidr ) === $ip;
		}
		list( $net, $bits ) = explode( '/', $cidr, 2 );
		$ip_bin  = inet_pton( $ip );
		$net_bin = inet_pton( self::normalize( $net ) ?: '0.0.0.0' );
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes && substr( $ip_bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem ) {
			$mask = ( 0xff << ( 8 - $rem ) ) & 0xff;
			return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $net_bin[ $bytes ] ) & $mask );
		}
		return true;
	}

	public static function in_any( $ip, array $cidrs ) {
		foreach ( $cidrs as $c ) {
			if ( self::in_cidr( $ip, $c ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * "/24" network for IPv4, "/64" for IPv6 – handy for range bans.
	 */
	public static function network_of( $ip ) {
		$ip = self::normalize( $ip );
		if ( '' === $ip ) {
			return '';
		}
		if ( self::is_v6( $ip ) ) {
			$bin = substr( inet_pton( $ip ), 0, 8 ) . str_repeat( "\0", 8 );
			return inet_ntop( $bin ) . '/64';
		}
		$p = explode( '.', $ip );
		return $p[0] . '.' . $p[1] . '.' . $p[2] . '.0/24';
	}

	private static function header( $name ) {
		$key = 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) );
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}

	/**
	 * Resolve the real visitor IP according to settings.
	 */
	public static function client_ip() {
		if ( null !== self::$cached ) {
			return self::$cached;
		}
		$remote = self::normalize( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$opts   = get_option( 'wpbl_shield_settings', array() );
		$source = isset( $opts['ip_source'] ) ? $opts['ip_source'] : 'auto';
		$trusted = array();
		if ( ! empty( $opts['trusted_proxies'] ) ) {
			$trusted = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) $opts['trusted_proxies'] ) ) );
		}

		$ip = $remote;

		$peer_trusted = '' !== $remote && ( ! self::is_public( $remote ) || self::in_any( $remote, $trusted ) );
		$peer_is_cf   = '' !== $remote && self::in_any( $remote, self::CLOUDFLARE );

		switch ( $source ) {
			case 'remote_addr':
				break;
			case 'cloudflare':
				$cf = self::normalize( self::header( 'CF-Connecting-IP' ) );
				if ( $cf && ( $peer_is_cf || $peer_trusted ) ) {
					$ip = $cf;
				}
				break;
			case 'x_real_ip':
				$xr = self::normalize( self::header( 'X-Real-IP' ) );
				if ( $xr && $peer_trusted ) {
					$ip = $xr;
				}
				break;
			case 'x_forwarded_for':
				if ( $peer_trusted || $peer_is_cf ) {
					$ip = self::from_xff( self::header( 'X-Forwarded-For' ), $trusted ) ?: $ip;
				}
				break;
			case 'auto':
			default:
				$cf = self::normalize( self::header( 'CF-Connecting-IP' ) );
				if ( $cf && $peer_is_cf ) {
					$ip = $cf;
				} elseif ( $peer_trusted ) {
					$xff = self::from_xff( self::header( 'X-Forwarded-For' ), $trusted );
					$xr  = self::normalize( self::header( 'X-Real-IP' ) );
					if ( $cf ) {
						$ip = $cf; // CF behind a local proxy (e.g. nginx -> php-fpm).
					} elseif ( $xff ) {
						$ip = $xff;
					} elseif ( $xr ) {
						$ip = $xr;
					}
				}
				break;
		}

		self::$cached = $ip ?: '0.0.0.0';
		return self::$cached;
	}

	/**
	 * Walk X-Forwarded-For right-to-left and return the first hop that is
	 * not a trusted/private proxy. That is the only part we can trust.
	 */
	private static function from_xff( $xff, array $trusted ) {
		if ( '' === $xff ) {
			return '';
		}
		$parts = array_reverse( array_map( 'trim', explode( ',', $xff ) ) );
		foreach ( $parts as $p ) {
			$p = self::normalize( $p );
			if ( '' === $p ) {
				continue;
			}
			if ( ! self::is_public( $p ) || self::in_any( $p, $trusted ) || self::in_any( $p, self::CLOUDFLARE ) ) {
				continue;
			}
			return $p;
		}
		return '';
	}

	/** For tests. */
	public static function reset_cache() {
		self::$cached = null;
	}
}
