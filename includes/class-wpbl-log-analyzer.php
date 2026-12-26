<?php
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

// Log files and the GeoIP database can be hundreds of MB: they are read and written in chunks
// with stream functions, which WP_Filesystem does not offer. Only files inside the plugin's own
// uploads folder (or the log path chosen by the admin) are touched.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Server access-log analyzer.
 *
 * - Upload in 1 MB slices (bypasses upload_max_filesize), .gz is decompressed in the browser
 *   when possible, or on the server otherwise.
 * - Parses Apache / Nginx / LiteSpeed "combined" and "common" formats, with or without vhost prefix.
 * - Processes the file in small time-boxed steps (no timeouts on shared hosting).
 * - Aggregates per IP + User-Agent and classifies each visitor as human / bot / suspicious / malicious
 *   using the UA database plus behaviour (assets loaded, 404 ratio, request rate, login attempts,
 *   exploit probing, robots.txt…) and DNS verification of claimed search engines.
 */
class WPBL_Log_Analyzer {

	const SESSION_GAP = 1800;

	public static function max_size() {
		return (int) apply_filters( 'wpbl_log_max_size', 1024 * MB_IN_BYTES );
	}

	private static function jobs_t() {
		return WPBL_Bot_DB::t( 'log_jobs' );
	}

	private static function entries_t() {
		return WPBL_Bot_DB::t( 'log_entries' );
	}

	public static function get_job( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::jobs_t(), $id ) );
	}

	public static function job_file( $job ) {
		if ( ! $job || '' === $job->file ) {
			return '';
		}
		if ( 0 === strpos( $job->file, 'ext:' ) ) {
			return substr( $job->file, 4 );
		}
		return WPBL_Geo::dir() . '/' . basename( $job->file );
	}

	/* ------------------------------------------------------------------
	 * Upload
	 * ------------------------------------------------------------------ */

	public static function start( $name, $size ) {
		global $wpdb;
		$size = (int) $size;
		if ( $size <= 0 ) {
			return new WP_Error( 'size', __( 'El archivo está vacío.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( $size > self::max_size() ) {
			/* translators: %s, %d and numbered placeholders are replaced with dynamic values (numbers, names, IPs, paths). */
			return new WP_Error( 'size', sprintf( __( 'El archivo supera el máximo de %s.', 'bots-lab-pro-bot-traffic-analyzer' ), size_format( self::max_size() ) ) );
		}
		$private = WPBL_Geo::verify_private_dir();
		if ( is_wp_error( $private ) ) { return $private; }
		$file = 'log-' . wp_generate_password( 16, false ) . '.log';
		$wpdb->insert( self::jobs_t(), array(
			'name'       => substr( sanitize_file_name( $name ), 0, 190 ),
			'status'     => 'uploading',
			'file'       => $file,
			'size'       => 0,
			'created_at' => WPBL_Bot_DB::now(),
		) );
		$id = (int) $wpdb->insert_id;
		@touch( WPBL_Geo::dir() . '/' . $file );
		return $id;
	}

	public static function append( $job_id, $tmp_path ) {
		global $wpdb;
		$job = self::get_job( $job_id );
		if ( ! $job || 'uploading' !== $job->status || 0 === strpos( $job->file, 'ext:' ) ) {
			return new WP_Error( 'job', __( 'Trabajo no válido.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$private = WPBL_Geo::verify_private_dir();
		if ( is_wp_error( $private ) ) { return $private; }
		$data = @file_get_contents( $tmp_path );
		if ( false === $data ) {
			return new WP_Error( 'read', __( 'No se pudo leer el fragmento.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( 0 === (int) $job->size ) {
			// First slice: refuse binaries (except gzip, decompressed later).
			$is_gz = "\x1f\x8b" === substr( $data, 0, 2 );
			if ( ! $is_gz && false !== strpos( substr( $data, 0, 4096 ), "\0" ) ) {
				self::fail( $job_id, __( 'El archivo no parece un log de texto.', 'bots-lab-pro-bot-traffic-analyzer' ) );
				return new WP_Error( 'bin', __( 'El archivo no parece un log de texto.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
		}
		$new_size = (int) $job->size + strlen( $data );
		if ( $new_size > self::max_size() ) {
			self::fail( $job_id, 'size' );
			return new WP_Error( 'size', __( 'Tamaño máximo superado.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$ok = @file_put_contents( self::job_file( $job ), $data, FILE_APPEND | LOCK_EX );
		if ( false === $ok ) {
			return new WP_Error( 'write', __( 'No se pudo escribir en la carpeta de subidas.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$wpdb->update( self::jobs_t(), array( 'size' => $new_size ), array( 'id' => $job_id ) );
		return $new_size;
	}

	public static function finish_upload( $job_id ) {
		global $wpdb;
		$job  = self::get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'job', __( 'Trabajo no válido.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( 0 === strpos( $job->file, 'ext:' ) ) { return new WP_Error( 'path', 'External logs are read-only.' ); }
		$file = self::job_file( $job );
		$fh   = @fopen( $file, 'rb' );
		$head = $fh ? fread( $fh, 2 ) : '';
		if ( $fh ) {
			fclose( $fh );
		}
		if ( "\x1f\x8b" === $head ) {
			$res = self::gunzip( $file );
			if ( is_wp_error( $res ) ) {
				self::fail( $job_id, $res->get_error_message() );
				return $res;
			}
		}
		return self::prepare( $job_id );
	}

	private static function gunzip( $file ) {
		$private = WPBL_Geo::verify_private_dir();
		if ( is_wp_error( $private ) ) { return $private; }
		$root = realpath( $private );
		$real = realpath( $file );
		if ( ! $root || ! $real || dirname( $real ) !== $root || is_link( $file ) || is_link( $file . '.tmp' ) ) { return new WP_Error( 'path', 'Invalid upload path.' ); }
		if ( ! function_exists( 'gzopen' ) ) {
			return new WP_Error( 'gz', __( 'El servidor no tiene zlib para descomprimir .gz', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		@set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large access logs are processed in chunks; only extends the time of this admin request.
		$out = $file . '.tmp';
		$in  = gzopen( $file, 'rb' );
		$o   = fopen( $out, 'xb' );
		$ok = (bool) ( $in && $o );
		$n   = 0;
		while ( $in && $o && ! gzeof( $in ) ) {
			$buf = gzread( $in, 1048576 );
			if ( false === $buf ) {
				$ok = false;
				break;
			}
			$n += strlen( $buf );
			if ( $n > self::max_size() * 4 ) {
				$ok = false;
				break;
			}
			if ( fwrite( $o, $buf ) !== strlen( $buf ) ) { $ok = false; break; }
		}
		if ( $in ) {
			gzclose( $in );
		}
		if ( $o ) {
			fclose( $o );
		}
		if ( ! $ok || ! @rename( $out, $file ) ) {
			if ( $o ) { wp_delete_file( $out ); }
			return new WP_Error( 'gz', 'Could not decompress the complete log safely.' );
		}
		// Atomic replacement within the plugin-owned upload directory. // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace of a file inside the plugin's own uploads folder.
		return true;
	}

	/**
	 * Analyse a log that already exists on the server (e.g. /var/log/nginx/access.log).
	 */
	public static function from_path( $path ) {
		global $wpdb;
		$path = wp_normalize_path( trim( (string) $path ) );
		$real = realpath( $path );
		if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) ) {
			return new WP_Error( 'path', __( 'No se puede leer ese archivo (permisos o ruta incorrecta).', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( ! preg_match( '~(access|log)[^/]*$~i', basename( $real ) ) || preg_match( '~\.(php\d?|phtml|ini|conf|env|sql|key|pem)$~i', $real ) ) {
			return new WP_Error( 'path', __( 'Por seguridad solo se aceptan archivos de log de acceso (access.log, *.log, *.log.1, *.gz).', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$size = filesize( $real );
		if ( $size > self::max_size() * 4 ) {
			return new WP_Error( 'size', __( 'El archivo es demasiado grande.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$is_gz = preg_match( '/\.gz$/i', $real );
		$file  = 'ext:' . $real;
		if ( $is_gz ) {
			$private = WPBL_Geo::verify_private_dir();
			if ( is_wp_error( $private ) ) { return $private; }
			$local = 'log-' . wp_generate_password( 16, false ) . '.log';
			if ( ! @copy( $real, WPBL_Geo::dir() . '/' . $local ) ) {
				return new WP_Error( 'copy', __( 'No se pudo copiar el archivo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			}
			$file = $local;
		}
		$wpdb->insert( self::jobs_t(), array(
			'name'       => substr( basename( $real ), 0, 190 ),
			'status'     => 'uploading',
			'file'       => $file,
			'size'       => (int) $size,
			'created_at' => WPBL_Bot_DB::now(),
		) );
		$id = (int) $wpdb->insert_id;
		if ( $is_gz ) {
			$res = self::gunzip( WPBL_Geo::dir() . '/' . $file );
			if ( is_wp_error( $res ) ) {
				self::fail( $id, $res->get_error_message() );
				return $res;
			}
		}
		$p = self::prepare( $id );
		return is_wp_error( $p ) ? $p : $id;
	}

	/**
	 * Detect format on a sample and move the job to "processing".
	 */
	private static function prepare( $job_id ) {
		global $wpdb;
		$job  = self::get_job( $job_id );
		$file = self::job_file( $job );
		clearstatcache();
		$size = @filesize( $file );
		$fh   = @fopen( $file, 'rb' );
		if ( ! $fh || ! $size ) {
			self::fail( $job_id, __( 'Archivo vacío o ilegible.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			return new WP_Error( 'empty', __( 'Archivo vacío o ilegible.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$ok = 0;
		$n  = 0;
		while ( $n < 200 && ( $line = fgets( $fh, 16384 ) ) !== false ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$n++;
			if ( self::parse_line( $line ) ) {
				$ok++;
			}
		}
		fclose( $fh );
		if ( 0 === $n || $ok / $n < 0.3 ) {
			self::fail( $job_id, __( 'Formato no reconocido. Se admiten logs de Apache/Nginx/LiteSpeed en formato "combined" o "common".', 'bots-lab-pro-bot-traffic-analyzer' ) );
			return new WP_Error( 'format', __( 'Formato no reconocido. Se admiten logs de Apache/Nginx/LiteSpeed en formato "combined" o "common".', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		$wpdb->update( self::jobs_t(), array(
			'status' => 'processing',
			'size'   => (int) $size,
			'pos'    => 0,
			'format' => 'combined',
		), array( 'id' => $job_id ) );
		return $job_id;
	}

	private static function fail( $job_id, $msg ) {
		global $wpdb;
		$wpdb->update( self::jobs_t(), array( 'status' => 'error', 'error' => substr( (string) $msg, 0, 255 ) ), array( 'id' => $job_id ) );
	}

	/* ------------------------------------------------------------------
	 * Parsing
	 * ------------------------------------------------------------------ */

	private static $ts_cache = array( '', 0, 0 );

	/**
	 * @return array|null [ip, ts, hour, method, path, query, status, bytes, referer, ua]
	 */
	public static function parse_line( $line ) {
		static $re = '~^(\S+) \S+ (?:\S+|"[^"]*") \[([^\]]+)\] "((?:[^"\\\\]|\\\\.)*)" (\d{3}) (\S+)(?: "((?:[^"\\\\]|\\\\.)*)" "((?:[^"\\\\]|\\\\.)*)")?~';
		$line = rtrim( $line, "\r\n" );
		if ( ! preg_match( $re, $line, $m ) || ! WPBL_IP::is_valid( $m[1] ) ) {
			// vhost-prefixed variants: "example.com:443 1.2.3.4 - - [..." or "example.com 1.2.3.4 …"
			$sp = strpos( $line, ' ' );
			if ( false === $sp || ! preg_match( $re, substr( $line, $sp + 1 ), $m ) || ! WPBL_IP::is_valid( $m[1] ) ) {
				return null;
			}
		}

		// Timestamp (cached per distinct string: logs repeat the same second a lot).
		if ( self::$ts_cache[0] === $m[2] ) {
			$ts   = self::$ts_cache[1];
			$hour = self::$ts_cache[2];
		} else {
			$dt = DateTime::createFromFormat( 'd/M/Y:H:i:s O', $m[2] );
			if ( ! $dt ) {
				return null;
			}
			$ts   = $dt->getTimestamp();
			$hour = (int) $dt->format( 'G' );
			self::$ts_cache = array( $m[2], $ts, $hour );
		}

		$req    = stripcslashes( $m[3] );
		$parts  = explode( ' ', $req );
		$method = 'BAD';
		$target = '';
		if ( count( $parts ) >= 2 && preg_match( '/^[A-Z]{3,10}$/', $parts[0] ) ) {
			$method = $parts[0];
			$target = $parts[1];
		}
		$qpos  = strpos( $target, '?' );
		$path  = false === $qpos ? $target : substr( $target, 0, $qpos );
		$query = false === $qpos ? '' : substr( $target, $qpos + 1 );
		if ( preg_match( '~^https?://[^/]+(/.*)?$~i', $path, $pm ) ) {
			$path = isset( $pm[1] ) ? $pm[1] : '/';
		}

		return array(
			'ip'      => WPBL_IP::normalize( $m[1] ),
			'ts'      => $ts,
			'hour'    => $hour,
			'method'  => $method,
			'path'    => substr( $path, 0, 300 ),
			'query'   => substr( $query, 0, 500 ),
			'status'  => (int) $m[4],
			'bytes'   => ctype_digit( $m[5] ) ? (int) $m[5] : 0,
			'referer' => isset( $m[6] ) && '-' !== $m[6] ? $m[6] : '',
			'ua'      => isset( $m[7] ) ? substr( stripcslashes( $m[7] ), 0, 512 ) : '',
		);
	}

	/* ------------------------------------------------------------------
	 * Processing
	 * ------------------------------------------------------------------ */

	private static function new_agg( $r ) {
		return array(
			'ip' => $r['ip'], 'ua' => $r['ua'], 'hits' => 0, 'pages' => 0, 'assets' => 0, 'posts' => 0,
			's2xx' => 0, 's3xx' => 0, 's4xx' => 0, 's404' => 0, 's5xx' => 0, 'bytes' => 0,
			'first_ts' => $r['ts'], 'last_ts' => $r['ts'], 'sessions' => 1,
			'first_min' => intdiv( $r['ts'], 60 ), 'first_min_count' => 0,
			'cur_min' => intdiv( $r['ts'], 60 ), 'cur_min_count' => 0, 'max_rpm' => 0,
			'login_posts' => 0, 'xmlrpc' => 0, 'exploit_hits' => 0, 'attack_hits' => 0, 'robots' => 0, 'referer_hits' => 0,
			'paths' => array(), 'hours' => array_fill( 0, 24, 0 ),
		);
	}

	private static function add( array &$a, array $r ) {
		$a['hits']++;
		$path = $r['path'];
		if ( WPBL_Bot_Detector::is_asset( $path ) ) {
			$a['assets']++;
		} else {
			$a['pages']++;
			if ( count( $a['paths'] ) < 60 || isset( $a['paths'][ $path ] ) ) {
				$a['paths'][ $path ] = ( isset( $a['paths'][ $path ] ) ? $a['paths'][ $path ] : 0 ) + 1;
			}
		}
		if ( 'POST' === $r['method'] ) {
			$a['posts']++;
			if ( substr( $path, -12 ) === 'wp-login.php' ) {
				$a['login_posts']++;
			}
			if ( substr( $path, -10 ) === 'xmlrpc.php' ) {
				$a['xmlrpc']++;
				$a['login_posts']++;
			}
		}
		$s = $r['status'];
		if ( $s >= 500 ) {
			$a['s5xx']++;
		} elseif ( $s >= 400 ) {
			$a['s4xx']++;
			if ( 404 === $s ) {
				$a['s404']++;
			}
		} elseif ( $s >= 300 ) {
			$a['s3xx']++;
		} else {
			$a['s2xx']++;
		}
		$a['bytes'] += $r['bytes'];
		if ( '' !== $r['referer'] ) {
			$a['referer_hits']++;
		}
		if ( '/robots.txt' === $path ) {
			$a['robots']++;
		}
		$pf = WPBL_Bot_Detector::payload_flags( $path, $r['query'] );
		if ( in_array( 'exploit_path', $pf, true ) ) {
			$a['exploit_hits']++;
		}
		if ( in_array( 'attack_payload', $pf, true ) ) {
			$a['attack_hits']++;
		}
		$a['hours'][ $r['hour'] ]++;

		// Sessions (30-minute inactivity gap).
		if ( $r['ts'] - $a['last_ts'] > self::SESSION_GAP ) {
			$a['sessions']++;
		}
		$a['first_ts'] = min( $a['first_ts'], $r['ts'] );
		$a['last_ts']  = max( $a['last_ts'], $r['ts'] );

		// Requests per minute.
		$min = intdiv( $r['ts'], 60 );
		if ( $min === $a['cur_min'] ) {
			$a['cur_min_count']++;
		} else {
			$a['cur_min']       = $min;
			$a['cur_min_count'] = 1;
		}
		if ( $min === $a['first_min'] ) {
			$a['first_min_count']++;
		}
		$a['max_rpm'] = max( $a['max_rpm'], $a['cur_min_count'] );
	}

	/**
	 * Process one time-boxed step.
	 */
	public static function process( $job_id, $budget = 8.0 ) {
		global $wpdb;
		$job = self::get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'job', __( 'Trabajo no válido.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		if ( 'finalizing' === $job->status ) {
			return self::finalize( $job_id, $budget );
		}
		if ( 'processing' !== $job->status ) {
			return self::progress( $job );
		}

		@set_time_limit( 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large access logs are processed in chunks; only extends the time of this admin request.
		$t0   = microtime( true );
		$file = self::job_file( $job );
		$fh   = @fopen( $file, 'rb' );
		if ( ! $fh ) {
			self::fail( $job_id, __( 'No se puede abrir el archivo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
			return new WP_Error( 'open', __( 'No se puede abrir el archivo.', 'bots-lab-pro-bot-traffic-analyzer' ) );
		}
		fseek( $fh, (int) $job->pos );

		$agg     = array();
		$total   = 0;
		$parsed  = 0;
		$skipped = 0;
		$bytes   = 0;
		$eof     = false;
		while ( true ) {
			$line = fgets( $fh, 32768 );
			if ( false === $line ) {
				$eof = true;
				break;
			}
			$bytes += strlen( $line );
			if ( '' === trim( $line ) ) {
				continue;
			}
			$total++;
			$r = self::parse_line( $line );
			if ( ! $r ) {
				$skipped++;
			} else {
				$parsed++;
				$k = sha1( $r['ip'] . '|' . $r['ua'] );
				if ( ! isset( $agg[ $k ] ) ) {
					$agg[ $k ] = self::new_agg( $r );
				}
				self::add( $agg[ $k ], $r );
			}
			if ( 0 === ( $total % 2000 ) && ( microtime( true ) - $t0 > $budget * 0.6 || count( $agg ) > 20000 ) ) {
				break;
			}
		}
		$pos = ftell( $fh );
		fclose( $fh );

		self::merge( $job_id, $agg );

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET pos = %d, lines_total = lines_total + %d, lines_parsed = lines_parsed + %d, lines_skipped = lines_skipped + %d, status = %s WHERE id = %d', self::jobs_t(), $pos, $total, $parsed, $skipped, $eof ? 'finalizing' : 'processing', $job_id ) );

		return self::progress( self::get_job( $job_id ) );
	}

	/**
	 * Merge a chunk aggregation into stored rows.
	 */
	private static function merge( $job_id, array $agg ) {
		global $wpdb;
		if ( ! $agg ) {
			return;
		}
		$t    = self::entries_t();
		$keys = array_keys( $agg );
		foreach ( array_chunk( $keys, 250 ) as $batch ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
			$existing = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE job_id = %d AND ekey IN (" . implode( ',', array_fill( 0, count( $batch ), '%s' ) ) . ')', $t, $job_id, ...$batch ), OBJECT_K );
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			// OBJECT_K keys by first column (id) – re-key by ekey.
			$by_key = array();
			foreach ( (array) $existing as $row ) {
				$by_key[ $row->ekey ] = $row;
			}

			$tuples = array();
			$vals   = array( $t );
			foreach ( $batch as $k ) {
				$a = $agg[ $k ];
				if ( isset( $by_key[ $k ] ) ) {
					$e = $by_key[ $k ];
					foreach ( array( 'hits', 'pages', 'assets', 'posts', 's2xx', 's3xx', 's4xx', 's404', 's5xx', 'bytes', 'login_posts', 'xmlrpc', 'exploit_hits', 'attack_hits', 'robots', 'referer_hits' ) as $col ) {
						$a[ $col ] += (int) $e->$col;
					}
					$cont           = ( $a['first_ts'] - (int) $e->last_ts ) <= self::SESSION_GAP;
					$a['sessions']  = (int) $e->sessions + $a['sessions'] - ( $cont ? 1 : 0 );
					$merged_first   = ( $a['first_min'] === (int) $e->cur_min ) ? (int) $e->cur_min_count + $a['first_min_count'] : $a['first_min_count'];
					$a['max_rpm']   = max( (int) $e->max_rpm, $a['max_rpm'], $merged_first );
					if ( $a['cur_min'] === $a['first_min'] ) {
						$a['cur_min_count'] = $merged_first;
					}
					$a['first_ts'] = min( (int) $e->first_ts, $a['first_ts'] );
					$a['last_ts']  = max( (int) $e->last_ts, $a['last_ts'] );
					$old_paths     = json_decode( (string) $e->paths, true );
					foreach ( (array) $old_paths as $p => $n ) {
						$a['paths'][ $p ] = ( isset( $a['paths'][ $p ] ) ? $a['paths'][ $p ] : 0 ) + (int) $n;
					}
					$old_hours = json_decode( (string) $e->hours, true );
					if ( is_array( $old_hours ) && 24 === count( $old_hours ) ) {
						for ( $h = 0; $h < 24; $h++ ) {
							$a['hours'][ $h ] += (int) $old_hours[ $h ];
						}
					}
				}
				arsort( $a['paths'] );
				$a['paths'] = array_slice( $a['paths'], 0, 40, true );

				$tuples[] = '(%d,%s,%s,%s,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%s,%s)';
				array_push(
					$vals,
					$job_id, $k, $a['ip'], $a['ua'], $a['hits'], $a['pages'], $a['assets'], $a['posts'],
					$a['s2xx'], $a['s3xx'], $a['s4xx'], $a['s404'], $a['s5xx'], $a['bytes'],
					$a['first_ts'], $a['last_ts'], $a['sessions'], $a['cur_min'], $a['cur_min_count'], $a['max_rpm'],
					$a['login_posts'], $a['xmlrpc'], $a['exploit_hits'], $a['attack_hits'], $a['robots'], $a['referer_hits'],
					0,
					wp_json_encode( $a['paths'] ), wp_json_encode( $a['hours'] )
				);
			}
			if ( $tuples ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $tuples holds only the fixed placeholder tuple above; every value is passed to prepare().
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (job_id,ekey,ip,ua,hits,pages,assets,posts,s2xx,s3xx,s4xx,s404,s5xx,bytes,first_ts,last_ts,sessions,cur_min,cur_min_count,max_rpm,login_posts,xmlrpc,exploit_hits,attack_hits,robots,referer_hits,score,paths,hours) VALUES ' . implode( ',', $tuples ) . ' ON DUPLICATE KEY UPDATE ip = VALUES(ip), ua = VALUES(ua), hits = VALUES(hits), pages = VALUES(pages), assets = VALUES(assets), posts = VALUES(posts), s2xx = VALUES(s2xx), s3xx = VALUES(s3xx), s4xx = VALUES(s4xx), s404 = VALUES(s404), s5xx = VALUES(s5xx), bytes = VALUES(bytes), first_ts = VALUES(first_ts), last_ts = VALUES(last_ts), sessions = VALUES(sessions), cur_min = VALUES(cur_min), cur_min_count = VALUES(cur_min_count), max_rpm = VALUES(max_rpm), login_posts = VALUES(login_posts), xmlrpc = VALUES(xmlrpc), exploit_hits = VALUES(exploit_hits), attack_hits = VALUES(attack_hits), robots = VALUES(robots), referer_hits = VALUES(referer_hits), paths = VALUES(paths), hours = VALUES(hours)', ...$vals ) );
			}
		}
	}

	/**
	 * Classification pass + DNS verification of claimed search engines + summary.
	 */
	public static function finalize( $job_id, $budget = 8.0 ) {
		global $wpdb;
		$t0   = microtime( true );
		$t    = self::entries_t();
		$job  = self::get_job( $job_id );
		$geo_on = (bool) ( WPBL_Geo::mmdb_path( 'country' ) );

		// Classify unscored rows in batches (score = 0 & cls = '' means pending).
		while ( microtime( true ) - $t0 < $budget ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE job_id = %d AND cls = '' ORDER BY hits DESC LIMIT 400", $t, $job_id ) );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$verify_budget = ( microtime( true ) - $t0 ) < $budget * 0.5;
				$c             = self::classify( $row, $verify_budget );
				$data          = array(
					'cls'      => $c['cls'],
					'score'    => $c['score'],
					'reasons'  => substr( implode( ',', $c['reasons'] ), 0, 255 ),
					'category' => $c['category'],
					'bot_name' => substr( $c['bot_name'], 0, 80 ),
					'browser'  => substr( $c['browser'], 0, 60 ),
					'os'       => substr( $c['os'], 0, 40 ),
				);
				if ( $geo_on ) {
					$g               = WPBL_Geo::lookup_local( $row->ip );
					$data['country'] = $g['country'];
				}
				$wpdb->update( $t, $data, array( 'id' => $row->id ) );
			}
		}
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE job_id = %d AND cls = ''", $t, $job_id ) );
		if ( 0 === $left ) {
			$summary = self::build_summary( $job_id );
			$wpdb->update( self::jobs_t(), array(
				'status'      => 'done',
				'summary'     => wp_json_encode( $summary ),
				'finished_at' => WPBL_Bot_DB::now(),
			), array( 'id' => $job_id ) );
			// External logs are not ours to keep a copy of; uploaded copies are deleted after analysis.
			if ( 0 !== strpos( $job->file, 'ext:' ) ) {
				wp_delete_file( self::job_file( $job ) );
			}
		}
		return self::progress( self::get_job( $job_id ), $left );
	}

	public static function classify( $row, $allow_dns = true ) {
		$id      = WPBL_Bot_Detector::identify( $row->ua );
		$reasons = array();
		$hits    = (int) $row->hits;
		$pages   = (int) $row->pages;

		if ( '' === trim( $row->ua ) || '-' === trim( $row->ua ) ) {
			$reasons[] = 'empty_ua';
		}
		if ( $id['headless'] ) {
			$reasons[] = 'headless';
		}
		if ( (int) $row->exploit_hits > 0 ) {
			$reasons[] = 'exploit_path';
		}
		if ( (int) $row->attack_hits > 0 ) {
			$reasons[] = 'attack_payload';
		}
		if ( $hits >= 5 && (int) $row->s404 / max( 1, $hits ) > 0.3 ) {
			$reasons[] = 'many_404';
		}
		if ( (int) $row->max_rpm > 60 ) {
			$reasons[] = 'high_rate';
		}
		if ( (int) $row->login_posts >= 5 ) {
			$reasons[] = 'login_brute';
		}
		if ( $id['browser_like'] ) {
			if ( $pages >= 5 && 0 === (int) $row->assets ) {
				$reasons[] = 'no_assets';
			} elseif ( (int) $row->assets > 0 ) {
				$reasons[] = 'assets_ok';
			}
			if ( (int) $row->robots > 0 ) {
				$reasons[] = 'robots_txt';
			}
			if ( $pages >= 10 && 0 === (int) $row->referer_hits ) {
				$reasons[] = 'no_referer';
			}
			if ( $id['old'] ) {
				$reasons[] = 'old_browser';
			}
		}

		$fake = false;
		if ( $id['verify'] && $allow_dns && WPBL_Bot_Verifier::auto_enabled() && in_array( $id['category'], array( 'search', 'ads' ), true ) ) {
			list( $state ) = WPBL_Bot_Verifier::fcrdns( $row->ip, $id['verify'] );
			if ( WPBL_Bot_Detector::V_FAKE === $state ) {
				$fake      = true;
				$reasons[] = 'fake_search';
			}
		}

		$score = WPBL_Bot_Detector::score( $id['category'], $reasons );

		if ( $fake || $score >= 75 || in_array( 'attack_payload', $reasons, true ) || 'scanner' === $id['category'] ) {
			$cls = 'malicious';
		} elseif ( $id['is_bot'] ) {
			$cls = 'bot';
		} elseif ( $score >= 35 ) {
			$cls = 'suspicious';
		} else {
			$cls = 'human';
		}

		return array(
			'cls'      => $cls,
			'score'    => $score,
			'reasons'  => $reasons,
			'category' => $id['category'],
			'bot_name' => $id['bot_name'],
			'browser'  => $id['browser'],
			'os'       => $id['os'],
		);
	}

	private static function build_summary( $job_id ) {
		global $wpdb;
		$t = self::entries_t();

		$by_cls = $wpdb->get_results( $wpdb->prepare( 'SELECT cls, COUNT(*) visitors, SUM(hits) hits, SUM(bytes) bytes FROM %i WHERE job_id = %d GROUP BY cls', $t, $job_id ), ARRAY_A );
		$by_cat = $wpdb->get_results( $wpdb->prepare( 'SELECT category, COUNT(*) visitors, SUM(hits) hits FROM %i WHERE job_id = %d GROUP BY category ORDER BY hits DESC', $t, $job_id ), ARRAY_A );
		$bots   = $wpdb->get_results( $wpdb->prepare( "SELECT bot_name name, category, COUNT(DISTINCT ip) ips, SUM(hits) hits, MAX(score) score FROM %i WHERE job_id = %d AND bot_name <> '' GROUP BY bot_name, category ORDER BY hits DESC LIMIT 15", $t, $job_id ), ARRAY_A );
		$ips    = $wpdb->get_results( $wpdb->prepare( 'SELECT ip, SUM(hits) hits, MAX(score) score, MAX(cls) cls FROM %i WHERE job_id = %d GROUP BY ip ORDER BY hits DESC LIMIT 15', $t, $job_id ), ARRAY_A );
		$tot    = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) visitors, COUNT(DISTINCT ip) ips, SUM(hits) hits, SUM(bytes) bytes, SUM(s2xx) s2xx, SUM(s3xx) s3xx, SUM(s4xx) s4xx, SUM(s404) s404, SUM(s5xx) s5xx, MIN(first_ts) first_ts, MAX(last_ts) last_ts, SUM(login_posts) login_posts, SUM(exploit_hits) exploit_hits, SUM(attack_hits) attack_hits FROM %i WHERE job_id = %d', $t, $job_id ), ARRAY_A );
		$countries = $wpdb->get_results( $wpdb->prepare( "SELECT country, COUNT(*) visitors, SUM(hits) hits FROM %i WHERE job_id = %d AND country <> '' GROUP BY country ORDER BY hits DESC LIMIT 15", $t, $job_id ), ARRAY_A );

		// Hour-of-day histogram per class.
		$hours = array();
		$off   = 0;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT cls, hours FROM %i WHERE job_id = %d', $t, $job_id ) );
		foreach ( (array) $rows as $r ) {
			$h = json_decode( $r->hours, true );
			if ( ! is_array( $h ) ) {
				continue;
			}
			if ( ! isset( $hours[ $r->cls ] ) ) {
				$hours[ $r->cls ] = array_fill( 0, 24, 0 );
			}
			for ( $i = 0; $i < 24; $i++ ) {
				$hours[ $r->cls ][ $i ] += (int) ( isset( $h[ $i ] ) ? $h[ $i ] : 0 );
			}
		}

		// Suggestions.
		$sugg = array();
		$mal  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT ip) FROM %i WHERE job_id = %d AND cls = 'malicious'", $t, $job_id ) );
		if ( $mal ) {
			$sugg[] = array( 'type' => 'block_malicious', 'count' => $mal );
		}
		$fake = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE job_id = %d AND reasons LIKE %s', $t, $job_id, '%fake_search%' ) );
		if ( $fake ) {
			$sugg[] = array( 'type' => 'fake_search', 'count' => $fake );
		}
		$brute = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT ip) FROM %i WHERE job_id = %d AND login_posts >= 5', $t, $job_id ) );
		if ( $brute ) {
			$sugg[] = array( 'type' => 'login_brute', 'count' => $brute );
		}
		$ai = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(hits) FROM %i WHERE job_id = %d AND category = 'ai'", $t, $job_id ) );
		if ( $ai ) {
			$sugg[] = array( 'type' => 'ai', 'count' => $ai );
		}

		return array(
			'totals'    => $tot,
			'by_cls'    => $by_cls,
			'by_cat'    => $by_cat,
			'bots'      => $bots,
			'ips'       => $ips,
			'countries' => $countries,
			'hours'     => $hours,
			'suggest'   => $sugg,
		);
	}

	public static function progress( $job, $left = null ) {
		if ( ! $job ) {
			return null;
		}
		$pct = 0;
		if ( 'done' === $job->status ) {
			$pct = 100;
		} elseif ( 'finalizing' === $job->status ) {
			$pct = 96;
		} elseif ( $job->size > 0 ) {
			$pct = min( 95, round( ( $job->pos / $job->size ) * 95, 1 ) );
		}
		return array(
			'id'       => (int) $job->id,
			'name'     => $job->name,
			'status'   => $job->status,
			'error'    => $job->error,
			'size'     => (int) $job->size,
			'pos'      => (int) $job->pos,
			'pct'      => $pct,
			'lines'    => (int) $job->lines_total,
			'parsed'   => (int) $job->lines_parsed,
			'skipped'  => (int) $job->lines_skipped,
			'created'  => $job->created_at,
			'finished' => $job->finished_at,
		);
	}

	/* ------------------------------------------------------------------
	 * Results / actions
	 * ------------------------------------------------------------------ */

	public static function jobs() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 30', self::jobs_t() ) );
		return array_map( array( __CLASS__, 'progress' ), (array) $rows );
	}

	public static function summary( $job_id ) {
		$job = self::get_job( $job_id );
		if ( ! $job ) {
			return null;
		}
		$s = json_decode( (string) $job->summary, true );
		return array( 'job' => self::progress( $job ), 'summary' => is_array( $s ) ? $s : null );
	}

	public static function results( $job_id, array $f, $page = 1, $per = 50 ) {
		global $wpdb;
		$t     = self::entries_t();
		// $where only ever receives fixed SQL fragments with placeholders; every value goes into $args and through prepare().
		$where = array( 'job_id = %d' );
		$args  = array( $t, $job_id );
		if ( ! empty( $f['cls'] ) && in_array( $f['cls'], array( 'human', 'bot', 'suspicious', 'malicious' ), true ) ) {
			$where[] = 'cls = %s';
			$args[]  = $f['cls'];
		}
		if ( ! empty( $f['category'] ) ) {
			$where[] = 'category = %s';
			$args[]  = sanitize_key( $f['category'] );
		}
		if ( ! empty( $f['country'] ) ) {
			$where[] = 'country = %s';
			$args[]  = strtoupper( substr( sanitize_text_field( $f['country'] ), 0, 2 ) );
		}
		if ( ! empty( $f['min_score'] ) ) {
			$where[] = 'score >= %d';
			$args[]  = (int) $f['min_score'];
		}
		if ( ! empty( $f['q'] ) ) {
			$like    = '%' . $wpdb->esc_like( sanitize_text_field( $f['q'] ) ) . '%';
			$where[] = '(ip LIKE %s OR ua LIKE %s OR bot_name LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like ) );
		}
		$sorts = array( 'hits' => 'hits', 'score' => 'score', 'last' => 'last_ts', 'pages' => 'pages', 's404' => 's404', 'rpm' => 'max_rpm', 'bytes' => 'bytes' );
		$sort  = isset( $f['sort'], $sorts[ $f['sort'] ] ) ? $sorts[ $f['sort'] ] : 'hits';
		$asc   = isset( $f['dir'] ) && 'asc' === $f['dir'];
		$w     = implode( ' AND ', $where );
		$order = $asc ? ' ORDER BY %i ASC, id ASC LIMIT %d, %d' : ' ORDER BY %i DESC, id ASC LIMIT %d, %d';
		$off   = max( 0, ( (int) $page - 1 ) * $per );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $w and $order are built only from fixed fragments with placeholders; all values are passed to prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $w, ...$args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, ip, ua, bot_name, category, browser, os, cls, score, reasons, country, hits, pages, assets, posts, s2xx, s3xx, s4xx, s404, s5xx, bytes, first_ts, last_ts, sessions, max_rpm, login_posts, exploit_hits, attack_hits, robots, paths, hours FROM %i WHERE ' . $w . $order, ...array_merge( $args, array( $sort, $off, (int) $per ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $rows as &$r ) {
			$r['paths'] = json_decode( (string) $r['paths'], true );
			$r['hours'] = json_decode( (string) $r['hours'], true );
			$r['reasons'] = array_values( array_filter( explode( ',', (string) $r['reasons'] ) ) );
		}
		return array( 'rows' => $rows, 'total' => $total, 'page' => (int) $page, 'per' => $per );
	}

	public static function delete_job( $job_id ) {
		global $wpdb;
		$job = self::get_job( $job_id );
		if ( $job && 0 !== strpos( $job->file, 'ext:' ) ) {
			wp_delete_file( self::job_file( $job ) );
		}
		$wpdb->delete( self::entries_t(), array( 'job_id' => $job_id ) );
		$wpdb->delete( self::jobs_t(), array( 'id' => $job_id ) );
	}

	public static function cleanup_old_jobs() {
		global $wpdb;
		$old = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s', self::jobs_t(), WPBL_Bot_DB::ago( 30 * DAY_IN_SECONDS ) ) );
		foreach ( (array) $old as $id ) {
			self::delete_job( (int) $id );
		}
		// Abandoned uploads (> 1 day).
		$stale = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('uploading','error') AND created_at < %s", self::jobs_t(), WPBL_Bot_DB::ago( DAY_IN_SECONDS ) ) );
		foreach ( (array) $stale as $id ) {
			self::delete_job( (int) $id );
		}
	}

	/**
	 * Common log locations to suggest in the UI (only existing & readable ones).
	 */
	public static function suggested_paths() { return array(); }
}
