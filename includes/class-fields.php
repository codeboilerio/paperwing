<?php
/**
 * Buyer fields at checkout (classic and block checkout) and on the admin order screen.
 * Both checkouts save to the same order meta: _billing_paperwing_vat_id, _billing_paperwing_buyer_ref and
 * _billing_paperwing_peppol_id.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Fields.
 */
class Fields {

	/**
	 * Field definitions: key => [ setting, block id, meta key ].
	 *
	 * @return array
	 */
	public static function defs() {
		return array(
			'paperwing_vat_id'    => array(
				'setting'     => 'field_vat',
				'block'       => 'paperwing/vat-id',
				'label'       => __( 'VAT ID', 'paperwing' ),
				'placeholder' => __( 'For business purchases, e.g. BE0123456789…', 'paperwing' ),
			),
			'paperwing_buyer_ref' => array(
				'setting'     => 'field_buyer_ref',
				'block'       => 'paperwing/buyer-reference',
				'label'       => __( 'Purchase order or Leitweg-ID', 'paperwing' ),
				'placeholder' => __( 'Your reference, e.g. PO-1234…', 'paperwing' ),
			),
			'paperwing_peppol_id' => array(
				'setting'     => 'field_peppol',
				'block'       => 'paperwing/peppol-id',
				'label'       => __( 'Peppol ID', 'paperwing' ),
				'placeholder' => __( 'e.g. 0208:0123456789…', 'paperwing' ),
			),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'classic' ), 20 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_fields' ) );
		add_action( 'woocommerce_set_additional_field_value', array( __CLASS__, 'copy_block_value' ), 10, 4 );
		add_filter( 'woocommerce_admin_billing_fields', array( __CLASS__, 'admin' ) );
		// Appended to the formatted address, not added to the address formats: the block checkout formats
		// addresses in the browser and would show an unknown placeholder as text.
		add_filter( 'woocommerce_order_get_formatted_billing_address', array( __CLASS__, 'address' ), 10, 3 );
	}

	/**
	 * Enabled fields.
	 *
	 * @return array
	 */
	private static function enabled() {
		$out = array();
		foreach ( self::defs() as $key => $def ) {
			if ( Settings::on( $def['setting'] ) ) {
				$out[ $key ] = $def;
			}
		}
		return $out;
	}

	/**
	 * Classic checkout billing fields.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function classic( $fields ) {
		$priority = isset( $fields['billing_company']['priority'] ) ? (int) $fields['billing_company']['priority'] : 30;
		foreach ( self::enabled() as $key => $def ) {
			++$priority;
			$fields[ 'billing_' . $key ] = array(
				'label'        => $def['label'],
				'placeholder'  => $def['placeholder'],
				'required'     => false,
				'class'        => array( 'form-row-wide' ),
				'priority'     => $priority,
				'autocomplete' => 'off',
			);
		}
		return $fields;
	}

	/**
	 * Check the VAT ID and Peppol ID format on classic checkout.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public static function validate_classic( $data, $errors ) {
		$vat = isset( $data['billing_paperwing_vat_id'] ) ? (string) $data['billing_paperwing_vat_id'] : '';
		$msg = self::vat_error( $vat );
		if ( '' !== $msg ) {
			$errors->add( 'billing_paperwing_vat_id', $msg );
		}
		$pid = isset( $data['billing_paperwing_peppol_id'] ) ? (string) $data['billing_paperwing_peppol_id'] : '';
		$msg = self::peppol_error( $pid );
		if ( '' !== $msg ) {
			$errors->add( 'billing_paperwing_peppol_id', $msg );
		}
	}

	/**
	 * Error text for a VAT ID, or ''.
	 *
	 * @param string $vat VAT ID.
	 * @return string
	 */
	public static function vat_error( $vat ) {
		$vat = Endpoint::clean_vat( $vat );
		if ( '' === $vat || Endpoint::vat_format_ok( $vat ) ) {
			return '';
		}
		return __( 'The VAT ID does not look right. Start with the country code, for example BE0123456789 or DE123456789.', 'paperwing' );
	}

	/**
	 * Error text for a Peppol ID, or ''.
	 *
	 * @param string $id Peppol ID.
	 * @return string
	 */
	public static function peppol_error( $id ) {
		$id = trim( (string) $id );
		if ( '' === $id ) {
			return '';
		}
		$p = Endpoint::parse( $id );
		if ( Endpoint::is_peppol( $p[0] ) && '' !== $p[1] ) {
			return '';
		}
		return __( 'A Peppol ID is a four-digit scheme, a colon and the number, for example 0208:0123456789.', 'paperwing' );
	}

	/**
	 * Block checkout fields (WooCommerce 8.9 and later).
	 */
	public static function register_block_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		foreach ( self::enabled() as $key => $def ) {
			$args = array(
				'id'                => $def['block'],
				'label'             => $def['label'],
				'optionalLabel'     => $def['label'] . ' ' . __( '(optional)', 'paperwing' ),
				'location'          => 'order',
				'type'              => 'text',
				'required'          => false,
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( (string) $value );
				},
			);
			if ( 'paperwing_vat_id' === $key ) {
				$args['validate_callback'] = static function ( $value ) {
					$msg = Fields::vat_error( (string) $value );
					return '' === $msg ? true : new \WP_Error( 'paperwing_vat_id', $msg );
				};
			} elseif ( 'paperwing_peppol_id' === $key ) {
				$args['validate_callback'] = static function ( $value ) {
					$msg = Fields::peppol_error( (string) $value );
					return '' === $msg ? true : new \WP_Error( 'paperwing_peppol_id', $msg );
				};
			}
			woocommerce_register_additional_checkout_field( $args );
		}
	}

	/**
	 * Copy a block checkout value to the meta key the classic checkout uses.
	 *
	 * @param string $key    Field id.
	 * @param mixed  $value  Value.
	 * @param string $group  Group.
	 * @param object $wc_object Order or customer.
	 */
	public static function copy_block_value( $key, $value, $group, $wc_object ) {
		if ( ! $wc_object instanceof \WC_Order ) {
			return;
		}
		foreach ( self::defs() as $meta => $def ) {
			if ( $def['block'] === $key ) {
				$value = sanitize_text_field( (string) $value );
				if ( 'paperwing_vat_id' === $meta ) {
					$value = Endpoint::clean_vat( $value );
				}
				$wc_object->update_meta_data( '_billing_' . $meta, $value );
			}
		}
	}

	/**
	 * Admin order billing fields, so the shop can add or fix them.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function admin( $fields ) {
		foreach ( self::defs() as $key => $def ) {
			$fields[ $key ] = array(
				'label' => $def['label'],
				'show'  => false,
			);
		}
		return $fields;
	}

	/**
	 * Add the VAT ID under the formatted billing address (admin, emails, thank-you page, My Account).
	 *
	 * @param string    $address Formatted address HTML.
	 * @param array     $raw     Address parts.
	 * @param \WC_Order $order   Order.
	 * @return string
	 */
	public static function address( $address, $raw, $order ) {
		if ( ! $order instanceof \WC_Order || '' === (string) $address ) {
			return $address;
		}
		$vat = Order_Source::buyer_vat( $order );
		if ( '' === (string) $vat ) {
			return $address;
		}
		/* translators: %s: VAT ID. */
		return $address . '<br/>' . esc_html( sprintf( __( 'VAT ID: %s', 'paperwing' ), $vat ) );
	}
}
