<?php
/**
 * A small PDF/A-3b writer: A4 pages with text, lines and filled rectangles, embedded TrueType
 * fonts (Type 0 / Identity-H, subset), an sRGB output intent, XMP metadata with the Factur-X
 * extension schema, and the invoice XML as an associated file. Written from ISO 32000-1,
 * ISO 19005-3 and the Factur-X 1.0 / ZUGFeRD 2 specification.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * PDF/A-3 document.
 */
class Pdf {

	const W = 595.28;
	const H = 841.89;

	/**
	 * Fonts: key => Font.
	 *
	 * @var Font[]
	 */
	private $fonts = array();

	/**
	 * Page content streams.
	 *
	 * @var string[]
	 */
	private $pages = array();

	/**
	 * Current page index.
	 *
	 * @var int
	 */
	private $page = -1;

	/**
	 * Document metadata: title, author, subject, created (timestamp).
	 *
	 * @var array
	 */
	public $meta = array();

	/**
	 * Attachment: name, data, mime, description, relationship, modified, and Factur-X fields.
	 *
	 * @var array|null
	 */
	private $attachment = null;

	/**
	 * Objects, 1-based.
	 *
	 * @var string[]
	 */
	private $objects = array();

	/**
	 * New document.
	 *
	 * @param array $fonts key => path to .ttf.
	 */
	public function __construct( array $fonts ) {
		foreach ( $fonts as $key => $file ) {
			$this->fonts[ $key ] = new Font( $file );
		}
		$this->meta = array(
			'title'   => 'Invoice',
			'author'  => '',
			'subject' => '',
			'created' => time(),
		);
	}

	/**
	 * Font by key.
	 *
	 * @param string $key Key.
	 * @return Font
	 */
	public function font( $key ) {
		return $this->fonts[ $key ];
	}

	/**
	 * Start a page.
	 */
	public function add_page() {
		$this->pages[] = '';
		$this->page    = count( $this->pages ) - 1;
	}

	/**
	 * Number of pages.
	 *
	 * @return int
	 */
	public function page_count() {
		return count( $this->pages );
	}

	/**
	 * Switch to a page (for footers written after layout).
	 *
	 * @param int $i Index.
	 */
	public function set_page( $i ) {
		$this->page = $i;
	}

	/**
	 * Number for a content stream.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	private static function n( $n ) {
		return Model::decimal( $n, 3 );
	}

	/**
	 * Colour operator.
	 *
	 * @param string $hex    #RRGGBB.
	 * @param bool   $stroke Stroke colour.
	 * @return string
	 */
	private static function rgb( $hex, $stroke = false ) {
		$hex = ltrim( $hex, '#' );
		$c   = array( hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
		return self::n( $c[0] ) . ' ' . self::n( $c[1] ) . ' ' . self::n( $c[2] ) . ( $stroke ? ' RG' : ' rg' );
	}

	/**
	 * Text at a position; y is measured from the top of the page to the baseline.
	 *
	 * @param float  $x     Left.
	 * @param float  $y     Baseline from top.
	 * @param string $text  UTF-8 text.
	 * @param string $font  Font key.
	 * @param float  $size  Size in points.
	 * @param string $color #RRGGBB.
	 * @param string $align left, right or center (x is then the right edge or centre).
	 */
	public function text( $x, $y, $text, $font = 'regular', $size = 9, $color = '#0E1433', $align = 'left' ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return;
		}
		$f = $this->fonts[ $font ];
		if ( 'right' === $align ) {
			$x -= $f->width( $text, $size );
		} elseif ( 'center' === $align ) {
			$x -= $f->width( $text, $size ) / 2;
		}
		$hex = '';
		foreach ( $f->glyphs( $text ) as $g ) {
			$hex .= sprintf( '%04X', $g );
		}
		$this->pages[ $this->page ] .= 'BT ' . self::rgb( $color ) . ' /F' . $font . ' ' . self::n( $size ) . ' Tf ' . self::n( $x ) . ' ' . self::n( self::H - $y ) . ' Td <' . $hex . "> Tj ET\n";
	}

	/**
	 * Filled rectangle; y is the top edge from the top of the page.
	 *
	 * @param float  $x     Left.
	 * @param float  $y     Top.
	 * @param float  $w     Width.
	 * @param float  $h     Height.
	 * @param string $color Fill.
	 */
	public function rect( $x, $y, $w, $h, $color ) {
		$this->pages[ $this->page ] .= self::rgb( $color ) . ' ' . self::n( $x ) . ' ' . self::n( self::H - $y - $h ) . ' ' . self::n( $w ) . ' ' . self::n( $h ) . " re f\n";
	}

	/**
	 * Horizontal line.
	 *
	 * @param float  $x1    Start.
	 * @param float  $x2    End.
	 * @param float  $y     From top.
	 * @param string $color Colour.
	 * @param float  $width Line width.
	 */
	public function hline( $x1, $x2, $y, $color = '#C9CEE6', $width = 0.6 ) {
		$this->pages[ $this->page ] .= self::rgb( $color, true ) . ' ' . self::n( $width ) . ' w ' . self::n( $x1 ) . ' ' . self::n( self::H - $y ) . ' m ' . self::n( $x2 ) . ' ' . self::n( self::H - $y ) . " l S\n";
	}

	/**
	 * Wrap text to a width.
	 *
	 * @param string $text  Text.
	 * @param string $font  Font key.
	 * @param float  $size  Size.
	 * @param float  $width Max width.
	 * @return string[]
	 */
	public function wrap( $text, $font, $size, $width ) {
		$f     = $this->fonts[ $font ];
		$lines = array();
		foreach ( preg_split( "/\r\n|\n|\r/", (string) $text ) as $para ) {
			$line = '';
			foreach ( preg_split( '/ +/', $para ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $f->width( $try, $size ) <= $width || '' === $line ) {
					$line = $try;
					// A single word wider than the column is cut.
					while ( $f->width( $line, $size ) > $width && mb_strlen( $line ) > 1 ) {
						$cut = mb_strlen( $line ) - 1;
						while ( $cut > 1 && $f->width( mb_substr( $line, 0, $cut ), $size ) > $width ) {
							--$cut;
						}
						$lines[] = mb_substr( $line, 0, $cut );
						$line    = mb_substr( $line, $cut );
					}
				} else {
					$lines[] = $line;
					$line    = $word;
				}
			}
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * Attach the structured invoice (one associated file).
	 *
	 * @param string $name     File name.
	 * @param string $data     Content.
	 * @param array  $facturx  conformance (e.g. "EN 16931"), version, type (INVOICE), or empty for none.
	 */
	public function attach( $name, $data, array $facturx = array() ) {
		$this->attachment = array(
			'name'    => $name,
			'data'    => $data,
			'facturx' => $facturx,
		);
	}

	/**
	 * Add an object.
	 *
	 * @param string $body Object body.
	 * @return int Object number.
	 */
	private function obj( $body ) {
		$this->objects[] = $body;
		return count( $this->objects );
	}

	/**
	 * Reserve an object number to fill later.
	 *
	 * @return int
	 */
	private function reserve() {
		$this->objects[] = '';
		return count( $this->objects );
	}

	/**
	 * Stream object body.
	 *
	 * @param string $data     Data.
	 * @param string $dict     Extra dictionary entries.
	 * @param bool   $compress Flate-compress.
	 * @return string
	 */
	private static function stream( $data, $dict = '', $compress = true ) {
		if ( $compress && function_exists( 'gzcompress' ) ) {
			$data  = gzcompress( $data, 9 );
			$dict .= ' /Filter /FlateDecode';
		}
		return '<< ' . trim( $dict ) . ' /Length ' . strlen( $data ) . " >>\nstream\n" . $data . "\nendstream";
	}

	/**
	 * PDF text string: ASCII as a literal, anything else as UTF-16BE hex with a BOM.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function pdf_string( $s ) {
		$s = (string) $s;
		if ( preg_match( '/^[\x20-\x7E]*$/', $s ) ) {
			return '(' . strtr(
				$s,
				array(
					'\\' => '\\\\',
					'('  => '\\(',
					')'  => '\\)',
				)
			) . ')';
		}
		return '<FEFF' . strtoupper( bin2hex( mb_convert_encoding( $s, 'UTF-16BE', 'UTF-8' ) ) ) . '>';
	}

	/**
	 * PDF date and the matching XMP date.
	 *
	 * @param int $ts Timestamp.
	 * @return array [ pdf, xmp ].
	 */
	private static function dates( $ts ) {
		return array( 'D:' . gmdate( 'YmdHis', $ts ) . "+00'00'", gmdate( 'Y-m-d\TH:i:s', $ts ) . '+00:00' );
	}

	/**
	 * XML-escaped text.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function x( $s ) {
		return htmlspecialchars( Xml::clean( $s ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * XMP packet: PDF/A-3B identification, Dublin Core, and the Factur-X extension schema.
	 *
	 * @return string
	 */
	private function xmp() {
		list( , $date ) = self::dates( $this->meta['created'] );
		$fx             = $this->attachment ? $this->attachment['facturx'] : array();
		$x              = '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>' . "\n"
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">' . "\n"
			. '<rdf:Description rdf:about="" xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/"><pdfaid:part>3</pdfaid:part><pdfaid:conformance>B</pdfaid:conformance></rdf:Description>' . "\n"
			. '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:format>application/pdf</dc:format>'
			. '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . self::x( $this->meta['title'] ) . '</rdf:li></rdf:Alt></dc:title>'
			. ( '' !== $this->meta['author'] ? '<dc:creator><rdf:Seq><rdf:li>' . self::x( $this->meta['author'] ) . '</rdf:li></rdf:Seq></dc:creator>' : '' )
			. ( '' !== $this->meta['subject'] ? '<dc:description><rdf:Alt><rdf:li xml:lang="x-default">' . self::x( $this->meta['subject'] ) . '</rdf:li></rdf:Alt></dc:description>' : '' )
			. '</rdf:Description>' . "\n"
			. '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/"><xmp:CreatorTool>Paperwing</xmp:CreatorTool><xmp:CreateDate>' . $date . '</xmp:CreateDate><xmp:ModifyDate>' . $date . '</xmp:ModifyDate><xmp:MetadataDate>' . $date . '</xmp:MetadataDate></rdf:Description>' . "\n"
			. '<rdf:Description rdf:about="" xmlns:pdf="http://ns.adobe.com/pdf/1.3/"><pdf:Producer>Paperwing</pdf:Producer></rdf:Description>' . "\n";
		if ( $fx ) {
			$x .= '<rdf:Description rdf:about="" xmlns:fx="urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#">'
				. '<fx:DocumentType>' . self::x( $fx['type'] ) . '</fx:DocumentType><fx:DocumentFileName>' . self::x( $this->attachment['name'] ) . '</fx:DocumentFileName>'
				. '<fx:Version>' . self::x( $fx['version'] ) . '</fx:Version><fx:ConformanceLevel>' . self::x( $fx['conformance'] ) . '</fx:ConformanceLevel></rdf:Description>' . "\n"
				. '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">'
				. '<pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'
				. '<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>'
				. '<pdfaSchema:namespaceURI>urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#</pdfaSchema:namespaceURI>'
				. '<pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>';
			foreach (
				array(
					'DocumentFileName' => 'The name of the embedded XML document',
					'DocumentType'     => 'The type of the hybrid document in capital letters, e.g. INVOICE or ORDER',
					'Version'          => 'The actual version of the standard applying to the embedded XML document',
					'ConformanceLevel' => 'The conformance level of the embedded XML document',
				) as $prop => $desc
			) {
				$x .= '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>' . $prop . '</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType>'
					. '<pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>' . $desc . '</pdfaProperty:description></rdf:li>';
			}
			$x .= '</rdf:Seq></pdfaSchema:property></rdf:li></rdf:Bag></pdfaExtension:schemas></rdf:Description>' . "\n";
		}
		$x .= '</rdf:RDF></x:xmpmeta>' . "\n" . str_repeat( str_repeat( ' ', 99 ) . "\n", 20 ) . '<?xpacket end="w"?>';
		return $x;
	}

	/**
	 * Font objects for one font: Type0 → CIDFontType2 → descriptor → subset program, ToUnicode.
	 *
	 * @param string $key Font key.
	 * @return int Type0 font object number.
	 */
	private function font_objects( $key ) {
		$f    = $this->fonts[ $key ];
		$m    = $f->metrics;
		$k    = 1000 / $m['units'];
		$tag  = strtoupper( substr( str_pad( base_convert( substr( md5( $key . implode( ',', array_keys( $f->used ) ) ), 0, 8 ), 16, 26 ), 6, '0' ), 0, 6 ) );
		$tag  = strtr( $tag, '0123456789ABCDEFGHIJKLMNOP', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
		$name = $tag . '+' . $m['name'];

		$program = $f->subset();
		$file    = $this->obj( self::stream( $program, '/Length1 ' . strlen( $program ) ) );

		$flags = 32 | ( $m['italic_angle'] ? 64 : 0 );
		$bbox  = array_map(
			static function ( $v ) use ( $k ) {
				return (int) round( $v * $k );
			},
			$m['bbox']
		);
		$desc  = $this->obj(
			'<< /Type /FontDescriptor /FontName /' . $name . ' /Flags ' . $flags . ' /FontBBox [' . implode( ' ', $bbox ) . ']'
			. ' /ItalicAngle ' . self::n( $m['italic_angle'] ) . ' /Ascent ' . (int) round( $m['ascent'] * $k ) . ' /Descent ' . (int) round( $m['descent'] * $k )
			. ' /CapHeight ' . (int) round( $m['cap_height'] * $k ) . ' /StemV ' . ( 'bold' === $key ? 120 : 80 ) . ' /FontFile2 ' . $file . ' 0 R >>'
		);

		$gids = array_keys( $f->used );
		sort( $gids );
		$w = '';
		foreach ( $gids as $g ) {
			$w .= $g . ' [' . $f->pdf_width( $g ) . '] ';
		}
		$cid = $this->obj(
			'<< /Type /Font /Subtype /CIDFontType2 /BaseFont /' . $name . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >>'
			. ' /FontDescriptor ' . $desc . ' 0 R /DW ' . $f->pdf_width( 0 ) . ' /W [' . trim( $w ) . '] /CIDToGIDMap /Identity >>'
		);

		$cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
		foreach ( array_chunk( $gids, 100 ) as $chunk ) {
			$cmap .= count( $chunk ) . " beginbfchar\n";
			foreach ( $chunk as $g ) {
				$u     = mb_convert_encoding( pack( 'N', $f->used[ $g ] ), 'UTF-16BE', 'UCS-4BE' );
				$cmap .= sprintf( '<%04X> <%s>', $g, strtoupper( bin2hex( $u ) ) ) . "\n";
			}
			$cmap .= "endbfchar\n";
		}
		$cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
		$tu    = $this->obj( self::stream( $cmap ) );

		return $this->obj( '<< /Type /Font /Subtype /Type0 /BaseFont /' . $name . ' /Encoding /Identity-H /DescendantFonts [' . $cid . ' 0 R] /ToUnicode ' . $tu . ' 0 R >>' );
	}

	/**
	 * The finished file.
	 *
	 * @param string $icc Path to an sRGB ICC profile.
	 * @return string
	 */
	public function output( $icc ) {
		$this->objects     = array();
		$catalog           = $this->reserve();
		$pages             = $this->reserve();
		list( $pdf_date, ) = self::dates( $this->meta['created'] );

		$font_refs = '';
		foreach ( array_keys( $this->fonts ) as $key ) {
			if ( empty( $this->fonts[ $key ]->used ) ) {
				continue;
			}
			$font_refs .= '/F' . $key . ' ' . $this->font_objects( $key ) . ' 0 R ';
		}
		$kids = array();
		foreach ( $this->pages as $content ) {
			$c      = $this->obj( self::stream( $content ) );
			$kids[] = $this->obj(
				'<< /Type /Page /Parent ' . $pages . ' 0 R /MediaBox [0 0 ' . self::n( self::W ) . ' ' . self::n( self::H ) . ']'
				. ' /Resources << /Font << ' . $font_refs . '>> >> /Contents ' . $c . ' 0 R >>'
			);
		}
		$this->objects[ $pages - 1 ] = '<< /Type /Pages /Kids [' . implode(
			' ',
			array_map(
				static function ( $k ) {
					return $k . ' 0 R';
				},
				$kids
			)
		) . '] /Count ' . count( $kids ) . ' >>';

		$profile = file_get_contents( $icc ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- ICC profile shipped with the plugin.
		$icc_obj = $this->obj( self::stream( (string) $profile, '/N 3' ) );
		$intent  = $this->obj( '<< /Type /OutputIntent /S /GTS_PDFA1 /OutputConditionIdentifier (sRGB) /Info (sRGB IEC61966-2.1) /RegistryName (http://www.color.org) /DestOutputProfile ' . $icc_obj . ' 0 R >>' );

		$xmp  = $this->xmp();
		$meta = $this->obj( '<< /Type /Metadata /Subtype /XML /Length ' . strlen( $xmp ) . " >>\nstream\n" . $xmp . "\nendstream" );

		$extra = '';
		if ( $this->attachment ) {
			$a     = $this->attachment;
			$ef    = $this->obj( self::stream( $a['data'], '/Type /EmbeddedFile /Subtype /text#2Fxml /Params << /ModDate (' . $pdf_date . ') /Size ' . strlen( $a['data'] ) . ' >>' ) );
			$spec  = $this->obj(
				'<< /Type /Filespec /F ' . self::pdf_string( $a['name'] ) . ' /UF ' . self::pdf_string( $a['name'] ) . ' /EF << /F ' . $ef . ' 0 R /UF ' . $ef . ' 0 R >>'
				. ' /Desc (Invoice data in the Factur-X / ZUGFeRD format) /AFRelationship /Alternative >>'
			);
			$extra = ' /AF [' . $spec . ' 0 R] /Names << /EmbeddedFiles << /Names [' . self::pdf_string( $a['name'] ) . ' ' . $spec . ' 0 R] >> >> /PageMode /UseAttachments';
		}
		$this->objects[ $catalog - 1 ] = '<< /Type /Catalog /Pages ' . $pages . ' 0 R /Metadata ' . $meta . ' 0 R /OutputIntents [' . $intent . ' 0 R]' . $extra . ' >>';

		$info = $this->obj(
			'<< /Title ' . self::pdf_string( $this->meta['title'] )
			. ( '' !== $this->meta['author'] ? ' /Author ' . self::pdf_string( $this->meta['author'] ) : '' )
			. ( '' !== $this->meta['subject'] ? ' /Subject ' . self::pdf_string( $this->meta['subject'] ) : '' )
			. ' /Creator (Paperwing) /Producer (Paperwing) /CreationDate (' . $pdf_date . ') /ModDate (' . $pdf_date . ') >>'
		);

		$out     = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $this->objects as $i => $body ) {
			$offsets[ $i + 1 ] = strlen( $out );
			$out              .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen( $out );
		$out .= "xref\n0 " . ( count( $this->objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $o ) {
			$out .= sprintf( '%010d 00000 n ', $o ) . "\n";
		}
		$id   = md5( $out . $this->meta['title'] );
		$out .= "trailer\n<< /Size " . ( count( $this->objects ) + 1 ) . ' /Root ' . $catalog . ' 0 R /Info ' . $info . ' 0 R /ID [<' . $id . '> <' . $id . "> ] >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $out;
	}
}
