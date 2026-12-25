<?php
/**
 * Small DOM helper shared by the UBL and CII writers.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * XML builder.
 */
class Xml {

	/**
	 * Document.
	 *
	 * @var \DOMDocument
	 */
	public $doc;

	/**
	 * Prefix => namespace URI.
	 *
	 * @var array
	 */
	private $ns;

	/**
	 * New document.
	 *
	 * @param array $ns Prefix => URI; the empty prefix is the default namespace.
	 */
	public function __construct( array $ns ) {
		$this->doc               = new \DOMDocument( '1.0', 'UTF-8' );
		$this->doc->formatOutput = true;
		$this->ns                = $ns;
	}

	/**
	 * Create the root element and declare every namespace on it.
	 *
	 * @param string $qname Qualified name.
	 * @return \DOMElement
	 */
	public function root( $qname ) {
		$root = $this->doc->createElementNS( $this->uri( $qname ), $qname );
		$this->doc->appendChild( $root );
		foreach ( $this->ns as $prefix => $uri ) {
			$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', '' === $prefix ? 'xmlns' : 'xmlns:' . $prefix, $uri );
		}
		return $root;
	}

	/**
	 * Namespace URI of a qualified name.
	 *
	 * @param string $qname Name.
	 * @return string
	 */
	private function uri( $qname ) {
		$prefix = false !== strpos( $qname, ':' ) ? strstr( $qname, ':', true ) : '';
		return $this->ns[ $prefix ];
	}

	/**
	 * Append a child. With a null text it is a container; with an empty string it is skipped.
	 *
	 * @param \DOMElement $node Parent.
	 * @param string      $qname  Qualified name.
	 * @param string|null $text   Text content.
	 * @param array       $attrs  Attributes; empty values are skipped.
	 * @return \DOMElement|null
	 */
	public function add( \DOMElement $node, $qname, $text = null, array $attrs = array() ) {
		if ( null !== $text && '' === trim( (string) $text ) ) {
			return null;
		}
		$el = $this->doc->createElementNS( $this->uri( $qname ), $qname );
		if ( null !== $text ) {
			$el->appendChild( $this->doc->createTextNode( self::clean( $text ) ) );
		}
		foreach ( $attrs as $k => $v ) {
			if ( '' !== (string) $v ) {
				$el->setAttribute( $k, (string) $v );
			}
		}
		$node->appendChild( $el );
		return $el;
	}

	/**
	 * Text safe for XML 1.0: control characters removed, whitespace collapsed.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function clean( $s ) {
		$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $s );
		return trim( preg_replace( '/[ \t]+/', ' ', (string) $s ) );
	}

	/**
	 * Serialised document.
	 *
	 * @return string
	 */
	public function save() {
		return $this->doc->saveXML();
	}
}
