<?php
/**
 * TrueType reader and subsetter for the PDF writer: glyph lookup, advance widths, and a subset
 * font program that keeps only the glyphs an invoice uses (other glyph outlines are emptied, so
 * glyph IDs stay the same and the PDF can use them directly as CIDs).
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * TrueType font.
 */
class Font {

	/**
	 * Raw font file.
	 *
	 * @var string
	 */
	private $data;

	/**
	 * Table directory: tag => [ offset, length ].
	 *
	 * @var array
	 */
	private $tables = array();

	/**
	 * Unicode code point => glyph ID.
	 *
	 * @var int[]
	 */
	public $cmap = array();

	/**
	 * Advance width per glyph, font units.
	 *
	 * @var int[]
	 */
	public $advance = array();

	/**
	 * Metrics: units, ascent, descent, cap_height, bbox, italic_angle, name, flags.
	 *
	 * @var array
	 */
	public $metrics = array();

	/**
	 * Glyphs used so far: gid => code point.
	 *
	 * @var int[]
	 */
	public $used = array();

	/**
	 * Load a .ttf file.
	 *
	 * @param string $file Path.
	 * @throws \RuntimeException When the file is not a TrueType font.
	 */
	public function __construct( $file ) {
		$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local font file shipped with the plugin.
		if ( false === $data || strlen( $data ) < 12 ) {
			throw new \RuntimeException( 'Font not readable.' );
		}
		$this->data = $data;
		$n          = $this->u16( 4 );
		for ( $i = 0; $i < $n; $i++ ) {
			$o                    = 12 + 16 * $i;
			$tag                  = substr( $data, $o, 4 );
			$this->tables[ $tag ] = array( $this->u32( $o + 8 ), $this->u32( $o + 12 ) );
		}
		foreach ( array( 'head', 'hhea', 'hmtx', 'cmap', 'glyf', 'loca', 'maxp' ) as $req ) {
			if ( ! isset( $this->tables[ $req ] ) ) {
				throw new \RuntimeException( esc_html( 'Font has no ' . $req . ' table.' ) );
			}
		}
		$this->read_metrics();
		$this->read_cmap();
	}

	/**
	 * Unsigned 16-bit at an offset.
	 *
	 * @param int $o Offset.
	 * @return int
	 */
	private function u16( $o ) {
		return unpack( 'n', $this->data, $o )[1];
	}

	/**
	 * Signed 16-bit.
	 *
	 * @param int $o Offset.
	 * @return int
	 */
	private function s16( $o ) {
		$v = $this->u16( $o );
		return $v >= 0x8000 ? $v - 0x10000 : $v;
	}

	/**
	 * Unsigned 32-bit.
	 *
	 * @param int $o Offset.
	 * @return int
	 */
	private function u32( $o ) {
		return unpack( 'N', $this->data, $o )[1];
	}

	/**
	 * Offset of a table.
	 *
	 * @param string $tag Tag.
	 * @return int
	 */
	private function t( $tag ) {
		return $this->tables[ $tag ][0];
	}

	/**
	 * Read head, hhea, hmtx, OS/2, post and name.
	 */
	private function read_metrics() {
		$h      = $this->t( 'head' );
		$units  = $this->u16( $h + 18 );
		$bbox   = array( $this->s16( $h + 36 ), $this->s16( $h + 38 ), $this->s16( $h + 40 ), $this->s16( $h + 42 ) );
		$hh     = $this->t( 'hhea' );
		$asc    = $this->s16( $hh + 4 );
		$desc   = $this->s16( $hh + 6 );
		$nhm    = $this->u16( $hh + 34 );
		$glyphs = $this->u16( $this->t( 'maxp' ) + 4 );
		$hm     = $this->t( 'hmtx' );
		$last   = 0;
		for ( $g = 0; $g < $glyphs; $g++ ) {
			if ( $g < $nhm ) {
				$last = $this->u16( $hm + 4 * $g );
			}
			$this->advance[ $g ] = $last;
		}
		$cap = $asc;
		if ( isset( $this->tables['OS/2'] ) ) {
			$os = $this->t( 'OS/2' );
			if ( $this->u16( $os ) >= 2 ) {
				$cap = $this->s16( $os + 88 );
			}
		}
		$italic = 0;
		if ( isset( $this->tables['post'] ) ) {
			$p      = $this->t( 'post' );
			$italic = $this->s16( $p + 4 ) + $this->u16( $p + 6 ) / 65536;
		}
		$this->metrics = array(
			'units'        => $units,
			'ascent'       => $asc,
			'descent'      => $desc,
			'cap_height'   => $cap,
			'bbox'         => $bbox,
			'italic_angle' => $italic,
			'name'         => $this->postscript_name(),
			'glyphs'       => $glyphs,
			'long_loca'    => 1 === $this->s16( $h + 50 ),
		);
	}

	/**
	 * PostScript name (name ID 6), letters and digits only.
	 *
	 * @return string
	 */
	private function postscript_name() {
		if ( ! isset( $this->tables['name'] ) ) {
			return 'Font';
		}
		$n     = $this->t( 'name' );
		$count = $this->u16( $n + 2 );
		$str   = $n + $this->u16( $n + 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$r = $n + 6 + 12 * $i;
			if ( 6 !== $this->u16( $r + 6 ) ) {
				continue;
			}
			$raw = substr( $this->data, $str + $this->u16( $r + 10 ), $this->u16( $r + 8 ) );
			if ( 3 === $this->u16( $r ) ) {
				$raw = mb_convert_encoding( $raw, 'UTF-8', 'UTF-16BE' );
			}
			$clean = preg_replace( '/[^A-Za-z0-9-]/', '', $raw );
			if ( '' !== $clean ) {
				return $clean;
			}
		}
		return 'Font';
	}

	/**
	 * Read the Unicode cmap (format 12 preferred, else format 4).
	 */
	private function read_cmap() {
		$c    = $this->t( 'cmap' );
		$n    = $this->u16( $c + 2 );
		$best = null;
		$fmt  = 0;
		for ( $i = 0; $i < $n; $i++ ) {
			$r   = $c + 4 + 8 * $i;
			$pid = $this->u16( $r );
			$eid = $this->u16( $r + 2 );
			$off = $c + $this->u32( $r + 4 );
			$f   = $this->u16( $off );
			if ( 3 === $pid && 10 === $eid && 12 === $f ) {
				$best = $off;
				$fmt  = 12;
				break;
			}
			if ( ( 3 === $pid && 1 === $eid ) || 0 === $pid ) {
				if ( 4 === $f && 12 !== $fmt ) {
					$best = $off;
					$fmt  = 4;
				} elseif ( 12 === $f ) {
					$best = $off;
					$fmt  = 12;
				}
			}
		}
		if ( null === $best ) {
			return;
		}
		if ( 12 === $fmt ) {
			$groups = $this->u32( $best + 12 );
			for ( $i = 0; $i < $groups; $i++ ) {
				$g     = $best + 16 + 12 * $i;
				$start = $this->u32( $g );
				$end   = min( $this->u32( $g + 4 ), $start + 0xFFFF );
				$gid   = $this->u32( $g + 8 );
				for ( $cp = $start; $cp <= $end; $cp++ ) {
					$this->cmap[ $cp ] = $gid + ( $cp - $start );
				}
			}
			return;
		}
		$segx2  = $this->u16( $best + 6 );
		$ends   = $best + 14;
		$starts = $ends + $segx2 + 2;
		$deltas = $starts + $segx2;
		$ranges = $deltas + $segx2;
		for ( $s = 0; $s < $segx2 / 2; $s++ ) {
			$end   = $this->u16( $ends + 2 * $s );
			$start = $this->u16( $starts + 2 * $s );
			$delta = $this->s16( $deltas + 2 * $s );
			$ro    = $this->u16( $ranges + 2 * $s );
			for ( $cp = $start; $cp <= $end && 0xFFFF !== $cp; $cp++ ) {
				if ( 0 === $ro ) {
					$gid = ( $cp + $delta ) & 0xFFFF;
				} else {
					$addr = $ranges + 2 * $s + $ro + 2 * ( $cp - $start );
					$gid  = $this->u16( $addr );
					if ( 0 !== $gid ) {
						$gid = ( $gid + $delta ) & 0xFFFF;
					}
				}
				if ( $gid ) {
					$this->cmap[ $cp ] = $gid;
				}
			}
		}
	}

	/**
	 * Glyph IDs for a UTF-8 string; characters the font lacks become "?". Marks them as used.
	 *
	 * @param string $text Text.
	 * @return int[]
	 */
	public function glyphs( $text ) {
		$out = array();
		$cps = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $cps as $ch ) {
			$cp = self::ord( $ch );
			if ( 0x00A0 === $cp || 0x202F === $cp ) {
				$cp = 0x20;
			}
			$gid = isset( $this->cmap[ $cp ] ) ? $this->cmap[ $cp ] : ( isset( $this->cmap[63] ) ? $this->cmap[63] : 0 );
			if ( 0 === $gid ) {
				continue;
			}
			if ( ! isset( $this->used[ $gid ] ) ) {
				$this->used[ $gid ] = isset( $this->cmap[ $cp ] ) ? $cp : 63;
			}
			$out[] = $gid;
		}
		return $out;
	}

	/**
	 * Width of a string in points.
	 *
	 * @param string $text Text.
	 * @param float  $size Font size.
	 * @return float
	 */
	public function width( $text, $size ) {
		$w   = 0;
		$cps = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $cps as $ch ) {
			$cp  = self::ord( $ch );
			$gid = isset( $this->cmap[ $cp ] ) ? $this->cmap[ $cp ] : ( isset( $this->cmap[63] ) ? $this->cmap[63] : 0 );
			$w  += $this->advance[ $gid ];
		}
		return $w * $size / $this->metrics['units'];
	}

	/**
	 * Width in PDF glyph space (1000 per em).
	 *
	 * @param int $gid Glyph.
	 * @return int
	 */
	public function pdf_width( $gid ) {
		return (int) round( $this->advance[ $gid ] * 1000 / $this->metrics['units'] );
	}

	/**
	 * Font program with only the used glyphs' outlines (and their composite parts).
	 *
	 * @return string TrueType file.
	 */
	public function subset() {
		$glyf  = $this->t( 'glyf' );
		$loca  = $this->t( 'loca' );
		$long  = $this->metrics['long_loca'];
		$count = $this->metrics['glyphs'];
		$off   = function ( $g ) use ( $loca, $long ) {
			return $long ? $this->u32( $loca + 4 * $g ) : 2 * $this->u16( $loca + 2 * $g );
		};

		$keep  = array( 0 => true );
		$queue = array_keys( $this->used );
		while ( $queue ) {
			$g = array_pop( $queue );
			if ( isset( $keep[ $g ] ) && 0 !== $g ) {
				continue;
			}
			$keep[ $g ] = true;
			$start      = $off( $g );
			if ( $off( $g + 1 ) <= $start ) {
				continue;
			}
			$p = $glyf + $start;
			if ( $this->s16( $p ) >= 0 ) {
				continue;
			}
			// Composite glyph: walk its components.
			$p += 10;
			do {
				$flags = $this->u16( $p );
				$comp  = $this->u16( $p + 2 );
				if ( ! isset( $keep[ $comp ] ) ) {
					$queue[] = $comp;
				}
				$p += 4 + ( ( $flags & 0x0001 ) ? 4 : 2 );
				if ( $flags & 0x0008 ) {
					$p += 2;
				} elseif ( $flags & 0x0040 ) {
					$p += 4;
				} elseif ( $flags & 0x0080 ) {
					$p += 8;
				}
			} while ( $flags & 0x0020 );
		}

		$new_glyf = '';
		$new_loca = '';
		for ( $g = 0; $g < $count; $g++ ) {
			$new_loca .= pack( 'N', strlen( $new_glyf ) );
			if ( isset( $keep[ $g ] ) ) {
				$s         = $off( $g );
				$e         = $off( $g + 1 );
				$new_glyf .= substr( $this->data, $glyf + $s, max( 0, $e - $s ) );
				$new_glyf .= str_repeat( "\0", ( 4 - strlen( $new_glyf ) % 4 ) % 4 );
			}
		}
		$new_loca .= pack( 'N', strlen( $new_glyf ) );

		$out = array();
		foreach ( array( 'OS/2', 'cmap', 'cvt ', 'fpgm', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp', 'name', 'post', 'prep' ) as $tag ) {
			if ( 'glyf' === $tag ) {
				$out[ $tag ] = $new_glyf;
			} elseif ( 'loca' === $tag ) {
				$out[ $tag ] = $new_loca;
			} elseif ( isset( $this->tables[ $tag ] ) ) {
				$out[ $tag ] = substr( $this->data, $this->tables[ $tag ][0], $this->tables[ $tag ][1] );
			}
		}
		// head: long loca format, checksum adjustment reset (set below).
		$out['head'] = substr_replace( $out['head'], pack( 'n', 1 ), 50, 2 );
		$out['head'] = substr_replace( $out['head'], pack( 'N', 0 ), 8, 4 );

		$num  = count( $out );
		$es   = (int) floor( log( $num, 2 ) );
		$sr   = ( 1 << $es ) * 16;
		$font = pack( 'Nnnnn', 0x00010000, $num, $sr, $es, $num * 16 - $sr );
		$dir  = '';
		$body = '';
		$pos  = 12 + 16 * $num;
		foreach ( $out as $tag => $bytes ) {
			$len    = strlen( $bytes );
			$bytes .= str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 );
			$dir   .= $tag . pack( 'NNN', self::checksum( $bytes ), $pos, $len );
			$body  .= $bytes;
			$pos   += strlen( $bytes );
		}
		$font .= $dir . $body;
		$adj   = ( 0xB1B0AFBA - self::checksum( $font ) ) & 0xFFFFFFFF;
		$head  = 12 + 16 * $num;
		foreach ( array_keys( $out ) as $tag ) {
			if ( 'head' === $tag ) {
				break;
			}
			$head += ( strlen( $out[ $tag ] ) + 3 ) & ~3;
		}
		return substr_replace( $font, pack( 'N', $adj ), $head + 8, 4 );
	}

	/**
	 * TrueType table checksum.
	 *
	 * @param string $bytes Data padded to 4 bytes.
	 * @return int
	 */
	private static function checksum( $bytes ) {
		$bytes .= str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 );
		$sum    = 0;
		foreach ( unpack( 'N*', $bytes ) as $v ) {
			$sum = ( $sum + $v ) & 0xFFFFFFFF;
		}
		return $sum;
	}

	/**
	 * Code point of one UTF-8 character.
	 *
	 * @param string $ch Character.
	 * @return int
	 */
	public static function ord( $ch ) {
		$u = unpack( 'N', mb_convert_encoding( $ch, 'UCS-4BE', 'UTF-8' ) );
		return $u ? (int) $u[1] : 0;
	}
}
