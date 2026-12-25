<?php
/**
 * The EN 16931 invoice model: a plain array every writer reads, and the arithmetic the standard asks for.
 *
 * Amounts are kept in cents (integers) while totals are worked out, so the sums match the
 * business rules BR-CO-10 to BR-CO-17 exactly.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Model helpers.
 */
class Model {

	/** Commercial invoice (UNTDID 1001). */
	const INVOICE = '380';

	/** Credit note (UNTDID 1001). */
	const CREDIT_NOTE = '381';

	/**
	 * VAT category codes (UNCL5305 subset used by EN 16931).
	 *
	 * @return array code => label.
	 */
	public static function categories() {
		return array(
			'S'  => __( 'Standard or reduced rate', 'paperwing' ),
			'Z'  => __( 'Zero rated goods', 'paperwing' ),
			'E'  => __( 'Exempt from VAT', 'paperwing' ),
			'AE' => __( 'Reverse charge', 'paperwing' ),
			'K'  => __( 'Intra-community supply (EU, VAT exempt)', 'paperwing' ),
			'G'  => __( 'Export outside the EU', 'paperwing' ),
			'O'  => __( 'Not subject to VAT', 'paperwing' ),
		);
	}

	/**
	 * Default exemption reason text and VATEX code for each zero category.
	 *
	 * @param string $cat Category.
	 * @return array [ code, text ].
	 */
	public static function exemption( $cat ) {
		switch ( $cat ) {
			case 'AE':
				return array( 'VATEX-EU-AE', 'Reverse charge' );
			case 'K':
				return array( 'VATEX-EU-IC', 'Intra-community supply' );
			case 'G':
				return array( 'VATEX-EU-G', 'Export outside the EU' );
			case 'O':
				return array( 'VATEX-EU-O', 'Not subject to VAT' );
			case 'E':
				return array( '', 'Exempt from VAT' );
		}
		return array( '', '' );
	}

	/**
	 * EU member states (ISO 3166-1 alpha-2), for VAT category choices.
	 *
	 * @return string[]
	 */
	public static function eu() {
		return array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
	}

	/**
	 * Amount in cents from a decimal.
	 *
	 * @param float|string $amount Amount.
	 * @return int
	 */
	public static function cents( $amount ) {
		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Decimal string with two places from cents.
	 *
	 * @param int $cents Cents.
	 * @return string
	 */
	public static function money( $cents ) {
		$neg = $cents < 0;
		$c   = abs( (int) $cents );
		return ( $neg ? '-' : '' ) . intdiv( $c, 100 ) . '.' . str_pad( (string) ( $c % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * Decimal string without trailing zeros (quantities, prices, rates).
	 *
	 * @param float $n        Number.
	 * @param int   $decimals Maximum decimals.
	 * @return string
	 */
	public static function decimal( $n, $decimals = 4 ) {
		$s = number_format( (float) $n, $decimals, '.', '' );
		if ( false !== strpos( $s, '.' ) ) {
			$s = rtrim( rtrim( $s, '0' ), '.' );
		}
		if ( '-0' === $s ) {
			$s = '0';
		}
		return $s;
	}

	/**
	 * A party (seller or buyer) with every key present.
	 *
	 * @param array $p Party data.
	 * @return array
	 */
	public static function party( array $p ) {
		$p            = array_merge(
			array(
				'name'            => '',
				'trading_name'    => '',
				'vat_id'          => '',
				'tax_number'      => '',
				'legal_id'        => '',
				'legal_scheme'    => '',
				'legal_info'      => '',
				'endpoint_id'     => '',
				'endpoint_scheme' => '',
				'address'         => array(),
				'contact'         => array(),
			),
			$p
		);
		$p['address'] = array_merge(
			array(
				'line1'    => '',
				'line2'    => '',
				'city'     => '',
				'postcode' => '',
				'region'   => '',
				'country'  => '',
			),
			(array) $p['address']
		);
		$p['contact'] = array_merge(
			array(
				'name'  => '',
				'phone' => '',
				'email' => '',
			),
			(array) $p['contact']
		);
		return $p;
	}

	/**
	 * Fill defaults and compute every total. The result is what all writers read.
	 *
	 * Input keys: type, number, issue_date, due_date, currency, buyer_reference, order_reference,
	 * order_number, note, payment_terms, payment (code, iban, bic, account_name, reference), delivery
	 * (date, name, address), seller, buyer, lines (id, name, description, sku, quantity, unit_code,
	 * net_cents, category, rate), allowances and charges (amount_cents, reason, category, rate),
	 * exemptions (category => [code, text]), paid (bool), expected_total_cents (int|null),
	 * preceding (number, date).
	 *
	 * @param array $in Raw model.
	 * @return array Model with `breakdown` and `totals` added.
	 */
	public static function finalize( array $in ) {
		$m = array_merge(
			array(
				'type'                 => self::INVOICE,
				'number'               => '',
				'issue_date'           => gmdate( 'Y-m-d' ),
				'due_date'             => '',
				'currency'             => 'EUR',
				'buyer_reference'      => '',
				'order_reference'      => '',
				'order_number'         => '',
				'note'                 => '',
				'payment_terms'        => '',
				'payment'              => array(),
				'delivery'             => array(),
				'seller'               => array(),
				'buyer'                => array(),
				'lines'                => array(),
				'allowances'           => array(),
				'charges'              => array(),
				'exemptions'           => array(),
				'paid'                 => false,
				'expected_total_cents' => null,
				'preceding'            => array(),
				'unit_code'            => 'C62',
			),
			$in
		);

		$m['seller']   = self::party( (array) $m['seller'] );
		$m['buyer']    = self::party( (array) $m['buyer'] );
		$m['payment']  = array_merge(
			array(
				'code'         => '1',
				'iban'         => '',
				'bic'          => '',
				'account_name' => '',
				'reference'    => $m['number'],
			),
			(array) $m['payment']
		);
		$m['delivery'] = array_merge(
			array(
				'date'    => '',
				'name'    => '',
				'address' => array(),
			),
			(array) $m['delivery']
		);
		if ( ! empty( $m['delivery']['address'] ) ) {
			$m['delivery']['address'] = self::party( array( 'address' => $m['delivery']['address'] ) )['address'];
		}

		$groups = array();
		$add    = static function ( $cat, $rate, $cents ) use ( &$groups ) {
			$cat  = self::norm_cat( $cat );
			$rate = 'O' === $cat ? 0.0 : (float) $rate;
			$key  = $cat . '|' . self::decimal( $rate, 2 );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'category' => $cat,
					'rate'     => $rate,
					'taxable'  => 0,
				);
			}
			$groups[ $key ]['taxable'] += $cents;
		};

		$line_total = 0;
		$i          = 0;
		foreach ( $m['lines'] as $k => $l ) {
			++$i;
			$l             = array_merge(
				array(
					'id'          => (string) $i,
					'name'        => '',
					'description' => '',
					'sku'         => '',
					'quantity'    => 1,
					'unit_code'   => $m['unit_code'],
					'net_cents'   => 0,
					'category'    => 'S',
					'rate'        => 0,
				),
				$l
			);
			$l['category'] = self::norm_cat( $l['category'] );
			if ( 'S' !== $l['category'] ) {
				$l['rate'] = 0;
			}
			$qty = (float) $l['quantity'];
			if ( 0.0 === $qty ) {
				$qty = 1.0;
			}
			$l['quantity']   = $qty;
			$l['unit_price'] = self::decimal( ( $l['net_cents'] / 100 ) / $qty, 4 );
			if ( (float) $l['unit_price'] < 0 ) {
				// A negative price is not allowed; move the sign to the quantity.
				$l['quantity']   = -$qty;
				$l['unit_price'] = self::decimal( abs( ( $l['net_cents'] / 100 ) / $qty ), 4 );
			}
			$line_total      += (int) $l['net_cents'];
			$m['lines'][ $k ] = $l;
			$add( $l['category'], $l['rate'], (int) $l['net_cents'] );
		}
		$m['lines'] = array_values( $m['lines'] );

		$allow = 0;
		foreach ( $m['allowances'] as $k => $a ) {
			$a                     = self::norm_ac( $a );
			$allow                += $a['amount_cents'];
			$m['allowances'][ $k ] = $a;
			$add( $a['category'], $a['rate'], -$a['amount_cents'] );
		}
		$charge = 0;
		foreach ( $m['charges'] as $k => $c ) {
			$c                  = self::norm_ac( $c );
			$charge            += $c['amount_cents'];
			$m['charges'][ $k ] = $c;
			$add( $c['category'], $c['rate'], $c['amount_cents'] );
		}

		$vat       = 0;
		$breakdown = array();
		ksort( $groups );
		foreach ( $groups as $g ) {
			$tax  = 'S' === $g['category'] ? (int) round( $g['taxable'] * $g['rate'] / 100 ) : 0;
			$vat += $tax;
			$ex   = isset( $m['exemptions'][ $g['category'] ] ) ? (array) $m['exemptions'][ $g['category'] ] : self::exemption( $g['category'] );
			if ( 'S' === $g['category'] || 'Z' === $g['category'] ) {
				$ex = array( '', '' );
			}
			$breakdown[] = array(
				'category'    => $g['category'],
				'rate'        => $g['rate'],
				'taxable'     => $g['taxable'],
				'tax'         => $tax,
				'reason_code' => isset( $ex[0] ) ? (string) $ex[0] : '',
				'reason'      => isset( $ex[1] ) ? (string) $ex[1] : '',
			);
		}

		$exclusive = $line_total - $allow + $charge;
		$inclusive = $exclusive + $vat;
		$rounding  = 0;
		if ( null !== $m['expected_total_cents'] ) {
			$diff = (int) $m['expected_total_cents'] - $inclusive;
			// Shops round tax per line; the standard rounds per VAT rate. Keep what the customer paid.
			if ( 0 !== $diff && abs( $diff ) <= max( 2, count( $m['lines'] ) ) ) {
				$rounding = $diff;
			}
		}
		$prepaid = $m['paid'] ? $inclusive + $rounding : 0;
		$payable = $inclusive - $prepaid + $rounding;

		$m['breakdown'] = $breakdown;
		$m['totals']    = array(
			'lines'      => $line_total,
			'allowances' => $allow,
			'charges'    => $charge,
			'exclusive'  => $exclusive,
			'vat'        => $vat,
			'inclusive'  => $inclusive,
			'prepaid'    => $prepaid,
			'rounding'   => $rounding,
			'payable'    => $payable,
		);
		return $m;
	}

	/**
	 * Normalise a document-level allowance or charge.
	 *
	 * @param array $a Allowance or charge.
	 * @return array
	 */
	private static function norm_ac( array $a ) {
		$a             = array_merge(
			array(
				'amount_cents' => 0,
				'reason'       => '',
				'category'     => 'S',
				'rate'         => 0,
			),
			$a
		);
		$a['category'] = self::norm_cat( $a['category'] );
		if ( 'S' !== $a['category'] ) {
			$a['rate'] = 0;
		}
		$a['amount_cents'] = abs( (int) $a['amount_cents'] );
		return $a;
	}

	/**
	 * Valid category code or S.
	 *
	 * @param string $cat Code.
	 * @return string
	 */
	public static function norm_cat( $cat ) {
		$cat = strtoupper( (string) $cat );
		return array_key_exists( $cat, self::categories() ) ? $cat : 'S';
	}

	/**
	 * Checks the model against the EN 16931 and CIUS rules that depend on shop data, so the
	 * shop owner sees what to fill in before a file is sent anywhere.
	 *
	 * @param array  $m      Finalized model.
	 * @param string $format peppol, xrechnung or facturx.
	 * @return array[] Each: [ 'level' => error|warning, 'rule' => id, 'message' => text ].
	 */
	public static function check( array $m, $format = 'peppol' ) {
		$out = array();
		$err = static function ( $rule, $msg, $level = 'error' ) use ( &$out ) {
			$out[] = array(
				'level'   => $level,
				'rule'    => $rule,
				'message' => $msg,
			);
		};
		$s   = $m['seller'];
		$b   = $m['buyer'];

		if ( '' === $m['number'] ) {
			$err( 'BR-02', __( 'The invoice has no number.', 'paperwing' ) );
		}
		if ( '' === $s['name'] ) {
			$err( 'BR-06', __( 'Seller name is missing (Paperwing settings, Seller).', 'paperwing' ) );
		}
		if ( '' === $s['address']['country'] ) {
			$err( 'BR-09', __( 'Seller country is missing (Paperwing settings, Seller).', 'paperwing' ) );
		}
		if ( '' === $b['name'] ) {
			$err( 'BR-07', __( 'Buyer name is missing on the order.', 'paperwing' ) );
		}
		if ( '' === $b['address']['country'] ) {
			$err( 'BR-11', __( 'Buyer country is missing on the order.', 'paperwing' ) );
		}
		if ( empty( $m['lines'] ) ) {
			$err( 'BR-16', __( 'The invoice has no lines.', 'paperwing' ) );
		}
		$cats = wp_list_pluck( $m['breakdown'], 'category' );
		if ( array_intersect( $cats, array( 'S', 'Z', 'E', 'AE', 'K', 'G' ) ) && '' === $s['vat_id'] && '' === $s['tax_number'] ) {
			$err( 'BR-S-02', __( 'Seller VAT ID or tax number is missing (Paperwing settings, Seller).', 'paperwing' ) );
		}
		if ( array_intersect( $cats, array( 'AE', 'K' ) ) && '' === $b['vat_id'] ) {
			$err( 'BR-AE-02', __( 'Reverse charge and intra-community supply need the buyer\'s VAT ID.', 'paperwing' ) );
		}
		if ( in_array( 'K', $cats, true ) && '' === $m['delivery']['date'] ) {
			$err( 'BR-IC-11', __( 'An intra-community supply needs the delivery date.', 'paperwing' ) );
		}
		if ( in_array( $m['payment']['code'], array( '30', '58' ), true ) && '' === $m['payment']['iban'] ) {
			$err( 'BR-61', __( 'Bank transfer needs your IBAN (Paperwing settings, Payment).', 'paperwing' ) );
		}
		if ( 'peppol' === $format || 'xrechnung' === $format ) {
			if ( '' === $s['endpoint_id'] ) {
				$err( 'PEPPOL-EN16931-R020', __( 'Seller electronic address is missing (Paperwing settings, Seller).', 'paperwing' ) );
			}
			if ( '' === $b['endpoint_id'] ) {
				$err( 'PEPPOL-EN16931-R010', __( 'Buyer electronic address is missing: add the buyer\'s email or Peppol ID.', 'paperwing' ) );
			}
		}
		if ( 'xrechnung' === $format ) {
			if ( '' === $s['contact']['name'] || '' === $s['contact']['phone'] || '' === $s['contact']['email'] ) {
				$err( 'BR-DE-2', __( 'XRechnung needs a seller contact name, phone and email (Paperwing settings, Seller).', 'paperwing' ) );
			}
			if ( '' === $s['address']['city'] || '' === $s['address']['postcode'] ) {
				$err( 'BR-DE-3', __( 'XRechnung needs the seller city and postcode.', 'paperwing' ) );
			}
			if ( '' === $b['address']['city'] || '' === $b['address']['postcode'] ) {
				$err( 'BR-DE-8', __( 'XRechnung needs the buyer city and postcode.', 'paperwing' ) );
			}
		}
		if ( 0 !== $m['totals']['rounding'] ) {
			$err(
				'BT-114',
				/* translators: %s: amount. */
				sprintf( __( 'The shop rounded tax per line; a rounding amount of %s keeps the total equal to what the customer paid.', 'paperwing' ), self::money( $m['totals']['rounding'] ) ),
				'warning'
			);
		}
		return $out;
	}
}
