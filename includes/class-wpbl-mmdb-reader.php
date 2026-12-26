<?php
defined( 'ABSPATH' ) || exit;

// Log files and the GeoIP database can be hundreds of MB: they are read and written in chunks
// with stream functions, which WP_Filesystem does not offer. Only files inside the plugin's own
// uploads folder (or the log path chosen by the admin) are touched.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Minimal pure-PHP reader for MaxMind DB (.mmdb) files.
 * Works with GeoLite2-Country / GeoLite2-ASN / DB-IP Lite (country & ASN) databases.
 * No extensions or Composer packages required.
 *
 * Spec: https://maxmind.github.io/MaxMind-DB/
 */
class WPBL_MMDB_Reader {

	const MARKER = "\xAB\xCD\xEFMaxMind.com";

	/** @var resource */
	private $fh;
	/** @var array */
	public $meta = array();
	/** @var int */
	private $node_count;
	/** @var int */
	private $record_size;
	/** @var int */
	private $node_bytes;
	/** @var int */
	private $tree_size;
	/** @var int */
	private $data_start;
	/** @var int */
	private $ipv4_start = null;
	/** @var int */
	private $file_size;

	public function __construct( $file ) {
		if ( ! is_readable( $file ) ) {
			throw new Exception( 'MMDB not readable' );
		}
		$this->fh        = fopen( $file, 'rb' );
		$this->file_size = filesize( $file );
		if ( ! $this->fh || $this->file_size < 64 ) {
			throw new Exception( 'MMDB invalid' );
		}

		$tail_len = min( 131072, $this->file_size );
		fseek( $this->fh, $this->file_size - $tail_len );
		$tail = fread( $this->fh, $tail_len );
		$pos  = strrpos( $tail, self::MARKER );
		if ( false === $pos ) {
			throw new Exception( 'MMDB metadata not found' );
		}
		$meta_start = $this->file_size - $tail_len + $pos + strlen( self::MARKER );

		list( $meta ) = $this->decode( $meta_start, $meta_start );
		if ( ! is_array( $meta ) || empty( $meta['node_count'] ) || empty( $meta['record_size'] ) ) {
			throw new Exception( 'MMDB metadata invalid' );
		}
		$this->meta        = $meta;
		$this->node_count  = (int) $meta['node_count'];
		$this->record_size = (int) $meta['record_size'];
		if ( ! in_array( $this->record_size, array( 24, 28, 32 ), true ) ) {
			throw new Exception( 'MMDB record size unsupported' );
		}
		$this->node_bytes = (int) ( $this->record_size * 2 / 8 );
		$this->tree_size  = $this->node_bytes * $this->node_count;
		$this->data_start = $this->tree_size + 16;
	}

	public function __destruct() {
		if ( is_resource( $this->fh ) ) {
			fclose( $this->fh );
		}
	}

	public function type() {
		return isset( $this->meta['database_type'] ) ? (string) $this->meta['database_type'] : '';
	}

	/**
	 * @return array|null record or null when not found
	 */
	public function get( $ip ) {
		$bin = @inet_pton( $ip );
		if ( false === $bin ) {
			return null;
		}
		$bits = strlen( $bin ) * 8;
		$node = 0;
		$ipver = isset( $this->meta['ip_version'] ) ? (int) $this->meta['ip_version'] : 6;

		if ( 32 === $bits && 6 === $ipver ) {
			$node = $this->ipv4_start_node();
		} elseif ( 128 === $bits && 4 === $ipver ) {
			return null;
		}

		for ( $i = 0; $i < $bits && $node < $this->node_count; $i++ ) {
			$bit  = ( ord( $bin[ $i >> 3 ] ) >> ( 7 - ( $i % 8 ) ) ) & 1;
			$node = $this->read_node( $node, $bit );
		}
		if ( $node === $this->node_count ) {
			return null;
		}
		if ( $node > $this->node_count ) {
			$offset = ( $node - $this->node_count ) + $this->tree_size;
			list( $rec ) = $this->decode( $offset, $this->data_start );
			return is_array( $rec ) ? $rec : null;
		}
		return null;
	}

	private function ipv4_start_node() {
		if ( null !== $this->ipv4_start ) {
			return $this->ipv4_start;
		}
		$node = 0;
		for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
			$node = $this->read_node( $node, 0 );
		}
		$this->ipv4_start = $node;
		return $node;
	}

	private function read( $offset, $len ) {
		if ( $len <= 0 ) {
			return '';
		}
		if ( $offset < 0 || $offset + $len > $this->file_size ) {
			throw new Exception( 'MMDB read out of bounds' );
		}
		fseek( $this->fh, $offset );
		$s = fread( $this->fh, $len );
		if ( strlen( $s ) !== $len ) {
			throw new Exception( 'MMDB short read' );
		}
		return $s;
	}

	private function read_node( $node, $index ) {
		$b = $this->read( $node * $this->node_bytes, $this->node_bytes );
		switch ( $this->record_size ) {
			case 24:
				$p = 0 === $index ? substr( $b, 0, 3 ) : substr( $b, 3, 3 );
				return unpack( 'N', "\0" . $p )[1];
			case 28:
				if ( 0 === $index ) {
					$n = ( ( ord( $b[3] ) & 0xF0 ) << 20 ) | ( ord( $b[0] ) << 16 ) | ( ord( $b[1] ) << 8 ) | ord( $b[2] );
				} else {
					$n = ( ( ord( $b[3] ) & 0x0F ) << 24 ) | ( ord( $b[4] ) << 16 ) | ( ord( $b[5] ) << 8 ) | ord( $b[6] );
				}
				return $n;
			default:
				return unpack( 'N', 0 === $index ? substr( $b, 0, 4 ) : substr( $b, 4, 4 ) )[1];
		}
	}

	/**
	 * Decode a data field.
	 *
	 * @return array [ value, next_offset ]
	 */
	private function decode( $offset, $base, $depth = 0 ) {
		if ( $depth > 32 ) {
			throw new Exception( 'MMDB nesting too deep' );
		}
		$ctrl = ord( $this->read( $offset, 1 ) );
		$offset++;
		$type = $ctrl >> 5;

		if ( 1 === $type ) { // pointer
			$ss  = ( $ctrl >> 3 ) & 0x3;
			$vvv = $ctrl & 0x7;
			$b   = $this->read( $offset, $ss + 1 );
			$offset += $ss + 1;
			switch ( $ss ) {
				case 0:
					$p = ( $vvv << 8 ) | ord( $b[0] );
					break;
				case 1:
					$p = ( ( $vvv << 16 ) | ( ord( $b[0] ) << 8 ) | ord( $b[1] ) ) + 2048;
					break;
				case 2:
					$p = ( ( $vvv << 24 ) | ( ord( $b[0] ) << 16 ) | ( ord( $b[1] ) << 8 ) | ord( $b[2] ) ) + 526336;
					break;
				default:
					$p = unpack( 'N', $b )[1];
			}
			list( $val ) = $this->decode( $base + $p, $base, $depth + 1 );
			return array( $val, $offset );
		}

		if ( 0 === $type ) { // extended
			$type = 7 + ord( $this->read( $offset, 1 ) );
			$offset++;
		}

		$size = $ctrl & 0x1f;
		if ( $size >= 29 ) {
			$n = $size - 28;
			$b = $this->read( $offset, $n );
			$offset += $n;
			if ( 29 === $size ) {
				$size = 29 + ord( $b[0] );
			} elseif ( 30 === $size ) {
				$size = 285 + unpack( 'n', $b )[1];
			} else {
				$size = 65821 + unpack( 'N', "\0" . $b )[1];
			}
		}

		switch ( $type ) {
			case 2: // utf8 string
				return array( $this->read( $offset, $size ), $offset + $size );
			case 3: // double
				$v = unpack( 'E', $this->read( $offset, 8 ) )[1];
				return array( $v, $offset + 8 );
			case 4: // bytes
				return array( $this->read( $offset, $size ), $offset + $size );
			case 5: // uint16
			case 6: // uint32
			case 9: // uint64
			case 10: // uint128
				$v = 0;
				if ( $size ) {
					$b = $this->read( $offset, $size );
					for ( $i = 0; $i < $size; $i++ ) {
						$v = ( $v * 256 ) + ord( $b[ $i ] );
					}
				}
				return array( $v, $offset + $size );
			case 8: // int32
				$v = 0;
				if ( $size ) {
					$b = str_pad( $this->read( $offset, $size ), 4, "\0", STR_PAD_LEFT );
					$v = unpack( 'l', pack( 'L', unpack( 'N', $b )[1] ) )[1];
				}
				return array( $v, $offset + $size );
			case 7: // map
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $k, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					list( $v, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					$map[ (string) $k ] = $v;
				}
				return array( $map, $offset );
			case 11: // array
				$arr = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $v, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					$arr[] = $v;
				}
				return array( $arr, $offset );
			case 14: // boolean
				return array( 0 !== $size, $offset );
			case 15: // float
				$v = unpack( 'G', $this->read( $offset, 4 ) )[1];
				return array( $v, $offset + 4 );
			default: // 12 container / 13 end marker: unsupported in records
				return array( null, $offset + $size );
		}
	}
}
