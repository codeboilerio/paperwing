<?php
/**
 * Electronic addresses (BT-34, BT-49): Peppol participant IDs from VAT numbers, and parsing of
 * "scheme:value" input. Scheme codes are from the Peppol Electronic Address Scheme (EAS) code list.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint helpers.
 */
class Endpoint {

	/**
	 * Peppol EAS scheme for a VAT number, by the VAT number's country prefix.
	 *
	 * @return array country => scheme.
	 */
	public static function vat_schemes() {
		return array(
			'AT' => '9914',
			'BE' => '0208',
			'BG' => '9926',
			'CY' => '9928',
			'CZ' => '9929',
			'DE' => '9930',
			'EE' => '9931',
			'EL' => '9933',
			'ES' => '9920',
			'FR' => '9957',
			'HR' => '9934',
			'HU' => '9910',
			'IE' => '9935',
			'IT' => '0211',
			'LT' => '9937',
			'LU' => '9938',
			'LV' => '9939',
			'MT' => '9943',
			'NL' => '9944',
			'PL' => '9945',
			'PT' => '9946',
			'RO' => '9947',
			'SI' => '9949',
			'SK' => '9950',
		);
	}

	/**
	 * Normalised VAT number: upper case, no spaces, dots or dashes; Greek EL kept.
	 *
	 * @param string $vat VAT number.
	 * @return string
	 */
	public static function clean_vat( $vat ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat ) );
	}

	/**
	 * Whether a VAT number looks valid for its country (format only; no online lookup).
	 *
	 * @param string $vat VAT number.
	 * @return bool
	 */
	public static function vat_format_ok( $vat ) {
		$vat      = self::clean_vat( $vat );
		$patterns = array(
			'AT' => 'U\d{8}',
			'BE' => '[01]\d{9}',
			'BG' => '\d{9,10}',
			'CY' => '\d{8}[A-Z]',
			'CZ' => '\d{8,10}',
			'DE' => '\d{9}',
			'DK' => '\d{8}',
			'EE' => '\d{9}',
			'EL' => '\d{9}',
			'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
			'FI' => '\d{8}',
			'FR' => '[A-HJ-NP-Z0-9]{2}\d{9}',
			'HR' => '\d{11}',
			'HU' => '\d{8}',
			'IE' => '\d[A-Z0-9+*]\d{5}[A-Z]{1,2}',
			'IT' => '\d{11}',
			'LT' => '(\d{9}|\d{12})',
			'LU' => '\d{8}',
			'LV' => '\d{11}',
			'MT' => '\d{8}',
			'NL' => '\d{9}B\d{2}',
			'PL' => '\d{10}',
			'PT' => '\d{9}',
			'RO' => '\d{2,10}',
			'SE' => '\d{12}',
			'SI' => '\d{8}',
			'SK' => '\d{10}',
			'XI' => '(\d{9}|\d{12}|GD\d{3}|HA\d{3})',
			'GB' => '(\d{9}|\d{12}|GD\d{3}|HA\d{3})',
			'CH' => 'E\d{9}(MWST|TVA|IVA)?',
			'NO' => '\d{9}(MVA)?',
		);
		$cc       = substr( $vat, 0, 2 );
		if ( 'CH' === $cc && 0 === strpos( $vat, 'CHE' ) ) {
			$vat = 'CH' . substr( $vat, 2 );
		}
		return isset( $patterns[ $cc ] ) && 1 === preg_match( '/^' . $cc . $patterns[ $cc ] . '$/', $vat );
	}

	/**
	 * ISO country of a VAT number (EL → GR, XI → GB).
	 *
	 * @param string $vat VAT number.
	 * @return string
	 */
	public static function vat_country( $vat ) {
		$cc  = substr( self::clean_vat( $vat ), 0, 2 );
		$map = array(
			'EL' => 'GR',
			'XI' => 'GB',
		);
		return isset( $map[ $cc ] ) ? $map[ $cc ] : $cc;
	}

	/**
	 * Peppol participant ID for a VAT number.
	 *
	 * @param string $vat VAT number.
	 * @return array [ scheme, id ] or empty strings.
	 */
	public static function from_vat( $vat ) {
		$vat     = self::clean_vat( $vat );
		$cc      = substr( $vat, 0, 2 );
		$schemes = self::vat_schemes();
		if ( ! isset( $schemes[ $cc ] ) || ! self::vat_format_ok( $vat ) ) {
			return array( '', '' );
		}
		if ( 'BE' === $cc ) {
			// Belgium: the enterprise number (KBO/BCE), which is the VAT number without BE.
			return array( '0208', substr( $vat, 2 ) );
		}
		if ( 'IT' === $cc ) {
			return array( '0211', $vat );
		}
		return array( $schemes[ $cc ], $vat );
	}

	/**
	 * Parse "0208:0477472701" style input.
	 *
	 * @param string $s Input.
	 * @return array [ scheme, id ] or empty strings.
	 */
	public static function parse( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(?:iso6523-actorid-upis::)?(\d{4}):(.+)$/i', $s, $m ) ) {
			return array( $m[1], trim( $m[2] ) );
		}
		return array( '', '' );
	}

	/**
	 * Whether an endpoint can be used on the Peppol network (any EAS scheme except email).
	 *
	 * @param string $scheme Scheme.
	 * @return bool
	 */
	public static function is_peppol( $scheme ) {
		return 1 === preg_match( '/^\d{4}$/', (string) $scheme );
	}
}
