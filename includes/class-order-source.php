<?php
/**
 * Builds the EN 16931 model from a WooCommerce order.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Order source.
 */
class Order_Source {

	/**
	 * Buyer VAT ID on the order.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function buyer_vat( $order ) {
		$vat = (string) $order->get_meta( '_billing_paperwing_vat_id' );
		if ( '' === $vat ) {
			// Read the keys other VAT plugins use, so existing orders still work.
			foreach ( array( '_billing_vat_number', '_vat_number', '_billing_vat', 'vat_number', '_billing_eu_vat_number' ) as $key ) {
				$vat = (string) $order->get_meta( $key );
				if ( '' !== $vat ) {
					break;
				}
			}
		}
		/**
		 * Filter the buyer VAT ID used on the invoice.
		 *
		 * @param string    $vat   VAT ID.
		 * @param \WC_Order $order Order.
		 */
		return Endpoint::clean_vat( (string) apply_filters( 'paperwing_buyer_vat_id', $vat, $order ) );
	}

	/**
	 * Raw model input for an order (not finalized).
	 *
	 * @param \WC_Order             $order  Order.
	 * @param string                $number Invoice number.
	 * @param string                $date   Issue date, Y-m-d.
	 * @param \WC_Order_Refund|null $refund A refund of this order: build a credit note from its items.
	 * @return array
	 */
	public static function build( $order, $number, $date, $refund = null ) {
		$src      = $refund ? $refund : $order;
		$sign     = $refund ? -1 : 1;
		$s        = Settings::all();
		$seller   = Settings::seller();
		$buyer    = self::buyer( $order );
		$currency = $order->get_currency();
		$m        = array(
			'type'                 => Model::INVOICE,
			'number'               => (string) $number,
			'issue_date'           => $date,
			'currency'             => $currency,
			'order_reference'      => (string) $order->get_order_number(),
			'order_number'         => (string) $order->get_order_number(),
			'buyer_reference'      => self::buyer_reference( $order ),
			'note'                 => '',
			'payment_terms'        => (string) $s['payment_terms'],
			'seller'               => $seller,
			'buyer'                => $buyer,
			'unit_code'            => '' !== $s['unit_code'] ? $s['unit_code'] : 'C62',
			'lines'                => array(),
			'allowances'           => array(),
			'charges'              => array(),
			'exemptions'           => array(),
			'expected_total_cents' => $sign * Model::cents( $src->get_total() ),
			'display'              => array(
				'decimal'  => wc_get_price_decimal_separator(),
				'thousand' => wc_get_price_thousand_separator(),
			),
		);

		$paid      = ! $refund && null !== $order->get_date_paid() && Settings::on( 'paid_as_prepaid' );
		$m['paid'] = $paid;
		if ( $paid ) {
			// Terms like "payable within 14 days" contradict an amount due of zero.
			$m['payment_terms'] = __( 'Paid in full. Thank you.', 'paperwing' );
		}
		if ( ! $paid && (int) $s['due_days'] > 0 ) {
			$m['due_date'] = gmdate( 'Y-m-d', strtotime( $date . ' +' . (int) $s['due_days'] . ' days' ) );
		}
		$m['payment'] = self::payment( $order, $number, $s );

		// Date of supply (BT-72): when the order was completed, else paid, else placed. Required for
		// intra-community supplies (BR-IC-11) and by German invoicing law (Leistungsdatum).
		$supplied      = $order->get_date_completed() ? $order->get_date_completed() : ( $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created() );
		$m['delivery'] = array( 'date' => $supplied ? $supplied->date_i18n( 'Y-m-d' ) : $date );
		if ( $order->has_shipping_address() ) {
			$m['delivery'] += array(
				'name'    => trim( $order->get_shipping_company() ) ? $order->get_shipping_company() : $order->get_formatted_shipping_full_name(),
				'address' => array(
					'line1'    => $order->get_shipping_address_1(),
					'line2'    => $order->get_shipping_address_2(),
					'city'     => $order->get_shipping_city(),
					'postcode' => $order->get_shipping_postcode(),
					'region'   => $order->get_shipping_state(),
					'country'  => $order->get_shipping_country(),
				),
			);
		}

		$rates  = self::rates( $order );
		$ctx    = self::zero_context( $seller, $buyer, $s );
		$reason = array();

		foreach ( $src->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			$qty     = abs( (float) $item->get_quantity() );
			if ( 0.0 === $qty ) {
				continue;
			}
			list( $cat, $rate ) = self::category( $item, $rates, $ctx );
			$m['lines'][]       = array(
				'id'          => (string) $item->get_id(),
				'name'        => wp_strip_all_tags( $item->get_name() ),
				'description' => self::meta_text( $item ),
				'sku'         => $product ? (string) $product->get_sku() : '',
				'quantity'    => $qty,
				'net_cents'   => $sign * Model::cents( $item->get_total() ),
				'category'    => $cat,
				'rate'        => $rate,
			);
			$reason[ $cat ]     = true;
		}

		foreach ( $src->get_items( 'shipping' ) as $item ) {
			if ( 0.0 === (float) $item->get_total() && 0.0 === (float) $item->get_total_tax() ) {
				continue;
			}
			list( $cat, $rate ) = self::category( $item, $rates, $ctx );
			$m['lines'][]       = array(
				'id'        => (string) $item->get_id(),
				/* translators: %s: shipping method name. */
				'name'      => sprintf( __( 'Shipping: %s', 'paperwing' ), wp_strip_all_tags( $item->get_name() ) ),
				'quantity'  => 1,
				'net_cents' => $sign * Model::cents( $item->get_total() ),
				'category'  => $cat,
				'rate'      => $rate,
			);
			$reason[ $cat ]     = true;
		}

		foreach ( $src->get_items( 'fee' ) as $item ) {
			$total              = $sign * (float) $item->get_total();
			list( $cat, $rate ) = self::category( $item, $rates, $ctx );
			if ( $total < 0 ) {
				$m['allowances'][] = array(
					'amount_cents' => -Model::cents( $total ),
					'reason'       => wp_strip_all_tags( $item->get_name() ),
					'category'     => $cat,
					'rate'         => $rate,
				);
			} elseif ( $total > 0 ) {
				$m['lines'][] = array(
					'id'        => (string) $item->get_id(),
					'name'      => wp_strip_all_tags( $item->get_name() ),
					'quantity'  => 1,
					'net_cents' => Model::cents( $total ),
					'category'  => $cat,
					'rate'      => $rate,
				);
			}
			$reason[ $cat ] = true;
		}

		if ( '' !== trim( (string) $s['zero_reason'] ) ) {
			foreach ( array( 'E', 'Z', 'O' ) as $cat ) {
				if ( isset( $reason[ $cat ] ) && 'Z' !== $cat ) {
					$m['exemptions'][ $cat ] = array( '', $s['zero_reason'] );
				}
			}
		}
		if ( 'small' === $ctx['mode'] && '' !== trim( (string) $s['small_business_reason'] ) ) {
			$m['exemptions']['E'] = array( '', $s['small_business_reason'] );
		}

		if ( $refund ) {
			$m['type']            = Model::CREDIT_NOTE;
			$m['due_date']        = '';
			$m['payment']['code'] = '30' === $m['payment']['code'] || '58' === $m['payment']['code'] ? $m['payment']['code'] : '1';
			if ( ! $m['lines'] ) {
				// A refund of an amount only: one line at the order's main VAT rate.
				$main = array( 'S', 0.0 );
				foreach ( $order->get_items( 'line_item' ) as $item ) {
					$main = self::category( $item, $rates, $ctx );
					break;
				}
				$gross        = Model::cents( abs( (float) $refund->get_amount() ) );
				$m['lines'][] = array(
					'id'        => (string) $refund->get_id(),
					'name'      => '' !== trim( (string) $refund->get_reason() ) ? wp_strip_all_tags( $refund->get_reason() ) : __( 'Refund', 'paperwing' ),
					'quantity'  => 1,
					'net_cents' => (int) round( $gross / ( 1 + (float) $main[1] / 100 ) ),
					'category'  => $main[0],
					'rate'      => $main[1],
				);
			}
		}

		$note = trim( (string) $order->get_customer_note() );
		if ( '' !== $note ) {
			/* translators: %s: customer's note. */
			$m['note'] = sprintf( __( 'Customer note: %s', 'paperwing' ), $note );
		}

		/**
		 * Filter the invoice data built from an order, before totals are computed.
		 *
		 * @param array     $m     Model input.
		 * @param \WC_Order $order Order.
		 */
		return apply_filters( 'paperwing_order_model', $m, $order );
	}

	/**
	 * Buyer party.
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public static function buyer( $order ) {
		$company = trim( (string) $order->get_billing_company() );
		$person  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$vat     = self::buyer_vat( $order );
		$email   = (string) $order->get_billing_email();
		$ep      = Endpoint::parse( (string) $order->get_meta( '_billing_paperwing_peppol_id' ) );
		if ( '' === $ep[0] && '' !== $vat ) {
			$ep = Endpoint::from_vat( $vat );
		}
		if ( '' === $ep[0] && '' !== $email ) {
			$ep = array( 'EM', $email );
		}
		return Model::party(
			array(
				'name'            => '' !== $company ? $company : $person,
				'vat_id'          => $vat,
				'endpoint_scheme' => $ep[0],
				'endpoint_id'     => $ep[1],
				'address'         => array(
					'line1'    => $order->get_billing_address_1(),
					'line2'    => $order->get_billing_address_2(),
					'city'     => $order->get_billing_city(),
					'postcode' => $order->get_billing_postcode(),
					'region'   => $order->get_billing_state(),
					'country'  => $order->get_billing_country(),
				),
				'contact'         => array(
					'name'  => '' !== $company ? $person : '',
					'phone' => (string) $order->get_billing_phone(),
					'email' => $email,
				),
			)
		);
	}

	/**
	 * Buyer reference (BT-10): the Leitweg-ID or purchase order the buyer gave, else the order number.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function buyer_reference( $order ) {
		$ref = trim( (string) $order->get_meta( '_billing_paperwing_buyer_ref' ) );
		return '' !== $ref ? $ref : (string) $order->get_order_number();
	}

	/**
	 * Payment means (BG-16).
	 *
	 * @param \WC_Order $order  Order.
	 * @param string    $number Invoice number, the payment reference.
	 * @param array     $s      Settings.
	 * @return array
	 */
	private static function payment( $order, $number, array $s ) {
		$method = (string) $order->get_payment_method();
		$map    = array(
			'bacs'   => '58',
			'cheque' => '20',
			'cod'    => '10',
		);
		if ( isset( $map[ $method ] ) ) {
			$code = $map[ $method ];
		} elseif ( '' !== $s['iban'] && null === $order->get_date_paid() ) {
			$code = '58';
		} else {
			$code = '68';
		}
		/**
		 * Filter the UNTDID 4461 payment means code.
		 *
		 * @param string    $code   Code.
		 * @param string    $method WooCommerce payment method id.
		 * @param \WC_Order $order  Order.
		 */
		$code = (string) apply_filters( 'paperwing_payment_means_code', $code, $method, $order );
		$bank = in_array( $code, array( '30', '58' ), true );
		return array(
			'code'         => $code,
			'iban'         => $bank ? preg_replace( '/\s+/', '', (string) $s['iban'] ) : '',
			'bic'          => $bank ? preg_replace( '/\s+/', '', (string) $s['bic'] ) : '',
			'account_name' => $bank ? (string) $s['bank_account_name'] : '',
			'reference'    => (string) $number,
			'name'         => (string) $order->get_payment_method_title(),
		);
	}

	/**
	 * Tax rate id => percent for the order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	private static function rates( $order ) {
		$out = array();
		foreach ( $order->get_items( 'tax' ) as $tax ) {
			$pct = method_exists( $tax, 'get_rate_percent' ) ? $tax->get_rate_percent() : null;
			if ( null === $pct || '' === $pct ) {
				$pct = class_exists( 'WC_Tax' ) ? \WC_Tax::get_rate_percent_value( $tax->get_rate_id() ) : 0;
			}
			$out[ $tax->get_rate_id() ] = (float) $pct;
		}
		return $out;
	}

	/**
	 * How untaxed lines are classed for this buyer.
	 *
	 * @param array $seller Seller party.
	 * @param array $buyer  Buyer party.
	 * @param array $s      Settings.
	 * @return array
	 */
	private static function zero_context( array $seller, array $buyer, array $s ) {
		$from = $seller['address']['country'];
		$to   = $buyer['address']['country'];
		$eu   = Model::eu();
		if ( 'yes' === $s['small_business'] ) {
			$mode = 'small';
		} elseif ( '' !== $to && $to !== $from && ! in_array( $to, $eu, true ) && 'XI' !== $to ) {
			$mode = 'export';
		} elseif ( '' !== $to && $to !== $from && in_array( $to, $eu, true ) && '' !== $buyer['vat_id'] ) {
			$mode = 'eu_b2b';
		} else {
			$mode = 'default';
		}
		return array(
			'mode'    => $mode,
			'eu_b2b'  => in_array( $s['zero_eu_b2b'], array( 'K', 'AE' ), true ) ? $s['zero_eu_b2b'] : 'K',
			'default' => in_array( $s['zero_default'], array( 'Z', 'E', 'O' ), true ) ? $s['zero_default'] : 'Z',
		);
	}

	/**
	 * VAT category and rate of an order item.
	 *
	 * @param \WC_Order_Item $item  Item.
	 * @param array          $rates Rate id => percent.
	 * @param array          $ctx   Zero context.
	 * @return array [ category, rate ]
	 */
	private static function category( $item, array $rates, array $ctx ) {
		$taxes = $item->get_taxes();
		$pct   = 0.0;
		if ( ! empty( $taxes['total'] ) ) {
			foreach ( $taxes['total'] as $rate_id => $amount ) {
				if ( '' !== $amount && 0.0 !== (float) $amount && isset( $rates[ $rate_id ] ) ) {
					$pct += $rates[ $rate_id ];
				}
			}
		}
		if ( $pct > 0 ) {
			$result = array( 'S', round( $pct, 2 ) );
		} else {
			switch ( $ctx['mode'] ) {
				case 'small':
					$result = array( 'E', 0 );
					break;
				case 'export':
					$result = array( 'G', 0 );
					break;
				case 'eu_b2b':
					$result = array( $ctx['eu_b2b'], 0 );
					break;
				default:
					$result = array( $ctx['default'], 0 );
			}
		}
		/**
		 * Filter the VAT category and rate of one order item.
		 *
		 * @param array          $result [ category code, rate ].
		 * @param \WC_Order_Item $item   Item.
		 */
		return apply_filters( 'paperwing_item_category', $result, $item );
	}

	/**
	 * Visible item meta (variation attributes, options) as one line of text.
	 *
	 * @param \WC_Order_Item_Product $item Item.
	 * @return string
	 */
	private static function meta_text( $item ) {
		$parts = array();
		foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
			$parts[] = wp_strip_all_tags( $meta->display_key ) . ': ' . trim( wp_strip_all_tags( $meta->display_value ) );
		}
		return implode( '; ', $parts );
	}
}
