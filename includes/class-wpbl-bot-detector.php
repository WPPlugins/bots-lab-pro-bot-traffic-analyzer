<?php
defined( 'ABSPATH' ) || exit;

/**
 * Classifies a user agent + request into bot/human, category, risk score and flags.
 * Pure logic: no DB access, so it is shared by the live firewall and the log analyzer.
 */
class WPBL_Bot_Detector {

	/** Verification states (stored in visitors.verified). */
	const V_NA           = 0; // not a verifiable bot
	const V_PENDING      = 1; // claims to be a verifiable bot, check pending
	const V_OK           = 2; // forward-confirmed reverse DNS passed
	const V_FAKE         = 3; // claims to be e.g. Googlebot but DNS says no
	const V_UNVERIFIABLE = 4; // claimed bot without public DNS verification method
	const V_INCONCLUSIVE = 5; // DNS check failed or got no answer: unconfirmed, NEVER treated as fake

	/** @var array */
	private static $ua_cache = array();

	/** Risk weight of each signal (no translations: used on every request). */
	const WEIGHTS = array( 'empty_ua' => 40, 'no_accept_lang' => 12, 'no_accept' => 8, 'no_encoding' => 8, 'headless' => 30, 'old_browser' => 15, 'exploit_path' => 55, 'attack_payload' => 65, 'http10' => 10, 'bad_method' => 30, 'fake_search' => 60, 'datacenter' => 20, 'webdriver' => 40, 'js_ok' => -15, 'many_404' => 20, 'login_brute' => 35, 'high_rate' => 20, 'no_assets' => 20, 'robots_txt' => 15, 'honeypot' => 60, 'no_referer' => 10, 'assets_ok' => -10, 'proxy' => 15 );

	public static function base_risk() {
		return array(
			'human'    => 0,
			'search'   => 0,
			'ads'      => 0,
			'social'   => 3,
			'monitor'  => 3,
			'feed'     => 3,
			'archiver' => 10,
			'seo'      => 15,
			'ai'       => 20,
			'bot'      => 35,
			'tool'     => 45,
			'scanner'  => 85,
		);
	}

	/**
	 * Flag catalogue: code => [ weight, label ].
	 */
	public static function flags() {
		return array(
			'empty_ua'       => array( 40, __( 'User-Agent vacío', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'no_accept_lang' => array( 12, __( 'Navegador sin Accept-Language', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'no_accept'      => array( 8, __( 'Navegador sin cabecera Accept', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'no_encoding'    => array( 8, __( 'Navegador sin Accept-Encoding', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'headless'       => array( 30, __( 'Navegador headless / automatizado', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'old_browser'    => array( 15, __( 'Versión de navegador obsoleta', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'exploit_path'   => array( 55, __( 'Ruta de explotación conocida', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'attack_payload' => array( 65, __( 'Carga de ataque (SQLi/XSS/RCE)', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'http10'         => array( 10, __( 'HTTP/1.0 con UA de navegador', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'bad_method'     => array( 30, __( 'Método HTTP inusual', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'fake_search'    => array( 60, __( 'Se hace pasar por buscador (DNS falso)', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'datacenter'     => array( 20, __( 'Navegador desde IP de datacenter', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'webdriver'      => array( 40, __( 'navigator.webdriver activo', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'js_ok'          => array( -15, __( 'Ejecuta JavaScript (señal humana)', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'many_404'       => array( 20, __( 'Muchos errores 404', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'login_brute'    => array( 35, __( 'Intentos repetidos de login', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'high_rate'      => array( 20, __( 'Ritmo de peticiones muy alto', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'no_assets'      => array( 20, __( 'No carga CSS/JS/imágenes', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'robots_txt'     => array( 15, __( 'Navegador que lee robots.txt', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'honeypot'       => array( 60, __( 'Ha caído en la trampa (honeypot)', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'no_referer'     => array( 10, __( 'Navega sin referer', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'assets_ok'      => array( -10, __( 'Carga recursos como un navegador', 'bots-lab-pro-bot-traffic-analyzer' ) ),
			'proxy'          => array( 15, __( 'IP de proxy / VPN', 'bots-lab-pro-bot-traffic-analyzer' ) ),
		);
	}

	public static function level( $risk ) {
		$risk = (int) $risk;
		if ( $risk >= 75 ) {
			return 'high';
		}
		if ( $risk >= 50 ) {
			return 'medium';
		}
		if ( $risk >= 25 ) {
			return 'low';
		}
		return 'safe';
	}

	/**
	 * Identify the user agent (cached).
	 *
	 * @return array{is_bot:bool,bot_name:string,category:string,verify:array|null,browser:string,os:string,device:string,browser_like:bool,old:bool,headless:bool}
	 */
	public static function identify( $ua ) {
		$ua  = (string) $ua;
		$key = md5( $ua );
		if ( isset( self::$ua_cache[ $key ] ) ) {
			return self::$ua_cache[ $key ];
		}

		$r = array(
			'is_bot'       => false,
			'bot_name'     => '',
			'category'     => 'human',
			'verify'       => null,
			'browser'      => '',
			'os'           => '',
			'device'       => '',
			'browser_like' => false,
			'old'          => false,
			'headless'     => false,
		);

		$trim = trim( $ua );
		if ( '' === $trim || '-' === $trim ) {
			$r['is_bot']   = true;
			$r['bot_name'] = 'Sin User-Agent'; // Stored data: translated on display.
			$r['category'] = 'bot';
		} else {
			foreach ( WPBL_Bot_Signatures::all() as $sig ) {
				if ( preg_match( '~' . $sig[0] . '~i', $ua ) ) {
					$r['is_bot']   = true;
					$r['bot_name'] = $sig[1];
					$r['category'] = $sig[2];
					$r['verify']   = $sig[3];
					break;
				}
			}
			if ( ! $r['is_bot'] && preg_match( WPBL_Bot_Signatures::generic_pattern(), $ua ) ) {
				$r['is_bot']   = true;
				$r['category'] = 'bot';
				$r['bot_name'] = self::guess_bot_name( $ua );
			}
			if ( stripos( $ua, 'headless' ) !== false || stripos( $ua, 'phantomjs' ) !== false ) {
				$r['headless'] = true;
			}
		}

		self::parse_browser( $ua, $r );

		// Browser-looking UA that is not a known bot.
		if ( ! $r['is_bot'] && '' !== $r['browser'] && stripos( $ua, 'mozilla/' ) === 0 ) {
			$r['browser_like'] = true;
		}

		// No bot signature and no recognizable browser: likely a custom script.
		if ( ! $r['is_bot'] && '' === $r['browser'] ) {
			$r['is_bot']   = true;
			$r['category'] = 'bot';
			$r['bot_name'] = self::guess_bot_name( $ua );
		}

		if ( count( self::$ua_cache ) > 500 ) {
			self::$ua_cache = array();
		}
		self::$ua_cache[ $key ] = $r;
		return $r;
	}

	private static function guess_bot_name( $ua ) {
		if ( preg_match( '~([A-Za-z][\w\-\.]{2,40}(?:bot|crawler|spider|scraper|fetcher))~i', $ua, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^([A-Za-z][\w\-\.]{1,40})/~', $ua, $m ) && strtolower( $m[1] ) !== 'mozilla' ) {
			return $m[1];
		}
		return 'Bot no identificado'; // Stored data: translated on display.
	}

	private static function parse_browser( $ua, array &$r ) {
		$v = 0;
		if ( preg_match( '~Edg(?:e|A|iOS)?/(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Edge';
			$v            = (int) $m[1];
			$r['old']     = $v > 0 && $v < 100;
		} elseif ( preg_match( '~(?:OPR|Opera)/(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Opera';
			$v            = (int) $m[1];
		} elseif ( preg_match( '~SamsungBrowser/(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Samsung Internet';
			$v            = (int) $m[1];
		} elseif ( preg_match( '~(?:Chrome|CriOS|HeadlessChrome)/(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Chrome';
			$v            = (int) $m[1];
			$r['old']     = $v > 0 && $v < 100;
		} elseif ( preg_match( '~(?:Firefox|FxiOS)/(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Firefox';
			$v            = (int) $m[1];
			$r['old']     = $v > 0 && $v < 100 && stripos( $ua, 'FxiOS' ) === false;
		} elseif ( preg_match( '~Version/(\d+)[\d\.]* (?:Mobile/\S+ )?Safari/~', $ua, $m ) ) {
			$r['browser'] = 'Safari';
			$v            = (int) $m[1];
			$r['old']     = $v > 0 && $v < 13;
		} elseif ( preg_match( '~MSIE (\d+)|Trident/.*rv:(\d+)~', $ua, $m ) ) {
			$r['browser'] = 'Internet Explorer';
			$r['old']     = true;
		}
		if ( '' !== $r['browser'] && $v ) {
			$r['browser'] .= ' ' . $v;
		}

		if ( preg_match( '~iPhone|iPad|iPod~', $ua ) ) {
			$r['os'] = 'iOS';
		} elseif ( preg_match( '~Android~', $ua ) ) {
			$r['os'] = 'Android';
		} elseif ( preg_match( '~Windows NT~', $ua ) ) {
			$r['os'] = 'Windows';
		} elseif ( preg_match( '~Mac OS X|Macintosh~', $ua ) ) {
			$r['os'] = 'macOS';
		} elseif ( preg_match( '~CrOS~', $ua ) ) {
			$r['os'] = 'ChromeOS';
		} elseif ( preg_match( '~Linux~', $ua ) ) {
			$r['os'] = 'Linux';
		}

		if ( preg_match( '~iPad|Tablet|Android(?!.*Mobile)~', $ua ) ) {
			$r['device'] = 'tablet';
		} elseif ( preg_match( '~Mobile|iPhone|iPod|Android.*Mobile~', $ua ) ) {
			$r['device'] = 'mobile';
		} elseif ( '' !== $r['os'] ) {
			$r['device'] = 'desktop';
		}
	}

	/**
	 * Full request analysis.
	 *
	 * @param array $ctx { ua, method, path, query, protocol, accept, accept_language, accept_encoding }
	 * @return array identify() + flags[] + risk
	 */
	public static function analyze( array $ctx ) {
		$ua = isset( $ctx['ua'] ) ? (string) $ctx['ua'] : '';
		$id = self::identify( $ua );

		$flags = array();
		if ( '' === trim( $ua ) || '-' === trim( $ua ) ) {
			$flags[] = 'empty_ua';
		}
		if ( $id['headless'] ) {
			$flags[] = 'headless';
		}
		if ( $id['browser_like'] ) {
			if ( isset( $ctx['accept_language'] ) && '' === trim( (string) $ctx['accept_language'] ) ) {
				$flags[] = 'no_accept_lang';
			}
			if ( isset( $ctx['accept'] ) && '' === trim( (string) $ctx['accept'] ) ) {
				$flags[] = 'no_accept';
			}
			if ( isset( $ctx['accept_encoding'] ) && '' === trim( (string) $ctx['accept_encoding'] ) ) {
				$flags[] = 'no_encoding';
			}
			if ( $id['old'] ) {
				$flags[] = 'old_browser';
			}
			if ( isset( $ctx['protocol'] ) && 'HTTP/1.0' === strtoupper( (string) $ctx['protocol'] ) ) {
				$flags[] = 'http10';
			}
		}

		$path  = isset( $ctx['path'] ) ? (string) $ctx['path'] : '';
		$query = isset( $ctx['query'] ) ? (string) $ctx['query'] : '';
		$flags = array_merge( $flags, self::payload_flags( $path, $query ) );

		$method = isset( $ctx['method'] ) ? strtoupper( (string) $ctx['method'] ) : 'GET';
		if ( in_array( $method, array( 'TRACE', 'TRACK', 'CONNECT', 'PROPFIND', 'DEBUG', 'MOVE', 'COPY' ), true ) ) {
			$flags[] = 'bad_method';
		}

		$id['flags'] = array_values( array_unique( $flags ) );
		$id['risk']  = self::score( $id['category'], $id['flags'] );
		return $id;
	}

	/**
	 * Exploit path / attack payload checks on path + query.
	 */
	public static function payload_flags( $path, $query ) {
		$flags   = array();
		$dpath   = self::deep_decode( $path );
		$dquery  = self::deep_decode( $query );
		if ( '' !== $dpath && preg_match( WPBL_Bot_Signatures::exploit_path_pattern(), $dpath ) ) {
			$flags[] = 'exploit_path';
		}
		$hay = $dpath . ( '' !== $dquery ? '?' . $dquery : '' );
		if ( '' !== $hay && preg_match( WPBL_Bot_Signatures::attack_pattern(), $hay ) ) {
			$flags[] = 'attack_payload';
		}
		return $flags;
	}

	/**
	 * Decode up to 3 times to defeat double encoding; capped length for safety.
	 */
	public static function deep_decode( $s ) {
		$s = substr( (string) $s, 0, 2048 );
		for ( $i = 0; $i < 3; $i++ ) {
			$d = rawurldecode( str_replace( '+', ' ', $s ) );
			if ( $d === $s ) {
				break;
			}
			$s = $d;
		}
		return $s;
	}

	public static function score( $category, array $flags ) {
		$base  = self::base_risk();
		$score = isset( $base[ $category ] ) ? $base[ $category ] : 30;
		foreach ( $flags as $f ) {
			if ( isset( self::WEIGHTS[ $f ] ) ) {
				$score += self::WEIGHTS[ $f ];
			}
		}
		return max( 0, min( 100, (int) $score ) );
	}

	/**
	 * Static asset? (used by the log analyzer: humans load assets, most bots do not).
	 */
	public static function is_asset( $path ) {
		return (bool) preg_match( '~\.(?:css|js|mjs|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|map|mp4|webm|mp3)(?:$|\?)~i', (string) $path );
	}
}
