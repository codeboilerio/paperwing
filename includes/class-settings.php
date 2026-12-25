<?php
/**
 * Settings: one option, with defaults taken from the WooCommerce store address.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Settings store and schema.
 */
class Settings {

	const OPTION = 'paperwing_settings';

	/**
	 * Cached values.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Formats: id => label, extension, mime.
	 *
	 * @return array
	 */
	public static function formats() {
		return array(
			'facturx'       => array(
				'label' => __( 'PDF with ZUGFeRD / Factur-X data', 'paperwing' ),
				'short' => __( 'PDF (ZUGFeRD)', 'paperwing' ),
				'ext'   => 'pdf',
				'mime'  => 'application/pdf',
			),
			'peppol'        => array(
				'label' => __( 'Peppol BIS Billing 3.0 (UBL XML)', 'paperwing' ),
				'short' => __( 'Peppol UBL', 'paperwing' ),
				'ext'   => 'xml',
				'mime'  => 'application/xml',
			),
			'xrechnung_ubl' => array(
				'label' => __( 'XRechnung 3.0 (UBL XML)', 'paperwing' ),
				'short' => __( 'XRechnung UBL', 'paperwing' ),
				'ext'   => 'xml',
				'mime'  => 'application/xml',
			),
			'xrechnung_cii' => array(
				'label' => __( 'XRechnung 3.0 (CII XML)', 'paperwing' ),
				'short' => __( 'XRechnung CII', 'paperwing' ),
				'ext'   => 'xml',
				'mime'  => 'application/xml',
			),
		);
	}

	/**
	 * Legal registration schemes offered for BT-30 (ISO 6523 ICD).
	 *
	 * @return array
	 */
	public static function legal_schemes() {
		return array(
			''     => __( 'None or other', 'paperwing' ),
			'0208' => __( 'Belgium: enterprise number (KBO/BCE)', 'paperwing' ),
			'0002' => __( 'France: SIREN', 'paperwing' ),
			'0009' => __( 'France: SIRET', 'paperwing' ),
			'0106' => __( 'Netherlands: KvK number', 'paperwing' ),
			'0190' => __( 'Netherlands: OIN', 'paperwing' ),
			'0007' => __( 'Sweden: organisation number', 'paperwing' ),
			'0192' => __( 'Norway: organisation number', 'paperwing' ),
			'0184' => __( 'Denmark: CVR', 'paperwing' ),
			'0216' => __( 'Finland: OVT', 'paperwing' ),
			'0088' => __( 'GLN (GS1)', 'paperwing' ),
			'0060' => __( 'DUNS', 'paperwing' ),
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$country = '';
		if ( function_exists( 'wc_get_base_location' ) ) {
			$base    = wc_get_base_location();
			$country = isset( $base['country'] ) ? $base['country'] : '';
		}
		return array(
			'seller_name'           => get_bloginfo( 'name' ),
			'seller_trading_name'   => '',
			'seller_vat_id'         => '',
			'seller_tax_number'     => '',
			'seller_legal_id'       => '',
			'seller_legal_scheme'   => '',
			'seller_legal_info'     => '',
			'seller_peppol_id'      => '',
			'seller_address1'       => get_option( 'woocommerce_store_address', '' ),
			'seller_address2'       => get_option( 'woocommerce_store_address_2', '' ),
			'seller_city'           => get_option( 'woocommerce_store_city', '' ),
			'seller_postcode'       => get_option( 'woocommerce_store_postcode', '' ),
			'seller_country'        => $country,
			'contact_name'          => '',
			'contact_phone'         => '',
			'contact_email'         => get_option( 'admin_email', '' ),
			'iban'                  => '',
			'bic'                   => '',
			'bank_account_name'     => '',
			'payment_terms'         => '',
			'due_days'              => 14,
			'number_format'         => '{year}-{number}',
			'number_padding'        => 5,
			'number_reset_yearly'   => 'yes',
			'issue_on'              => array( 'processing', 'completed' ),
			'paid_as_prepaid'       => 'yes',
			'unit_code'             => 'C62',
			'zero_eu_b2b'           => 'K',
			'zero_default'          => 'Z',
			'zero_reason'           => '',
			'small_business'        => 'no',
			'small_business_reason' => '',
			'field_vat'             => 'yes',
			'field_buyer_ref'       => 'yes',
			'field_peppol'          => 'no',
			'email_formats'         => array( 'facturx' ),
			'email_ids'             => array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ),
			'delete_data'           => 'no',
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether a yes/no setting is on.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Save settings (already sanitised).
	 *
	 * @param array $values Values.
	 */
	public static function save( array $values ) {
		$saved = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_merge( is_array( $saved ) ? $saved : array(), $values ), false );
		self::$cache = null;
	}

	/**
	 * Forget the cache (tests, after direct option changes).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * The seller as a model party.
	 *
	 * @return array
	 */
	public static function seller() {
		$s   = self::all();
		$vat = Endpoint::clean_vat( $s['seller_vat_id'] );
		$ep  = Endpoint::parse( $s['seller_peppol_id'] );
		if ( '' === $ep[0] && '' !== $vat ) {
			$ep = Endpoint::from_vat( $vat );
		}
		if ( '' === $ep[0] && '' !== $s['contact_email'] ) {
			$ep = array( 'EM', $s['contact_email'] );
		}
		return Model::party(
			array(
				'name'            => $s['seller_name'],
				'trading_name'    => $s['seller_trading_name'],
				'vat_id'          => $vat,
				'tax_number'      => $s['seller_tax_number'],
				'legal_id'        => $s['seller_legal_id'],
				'legal_scheme'    => $s['seller_legal_scheme'],
				'legal_info'      => $s['seller_legal_info'],
				'endpoint_scheme' => $ep[0],
				'endpoint_id'     => $ep[1],
				'address'         => array(
					'line1'    => $s['seller_address1'],
					'line2'    => $s['seller_address2'],
					'city'     => $s['seller_city'],
					'postcode' => $s['seller_postcode'],
					'country'  => $s['seller_country'],
				),
				'contact'         => array(
					'name'  => $s['contact_name'],
					'phone' => $s['contact_phone'],
					'email' => $s['contact_email'],
				),
			)
		);
	}
}
