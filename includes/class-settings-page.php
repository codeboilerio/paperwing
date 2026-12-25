<?php
/**
 * Settings screen under WooCommerce, built with the Codeboiler UI kit (scoped to .cb).
 *
 * @package Einvoy
 */

namespace Einvoy;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Settings_Page {

	const SLUG = 'einvoy';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_einvoy_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Page URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Menu item.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'E-invoices', 'einvoy' ), __( 'E-invoices', 'einvoy' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Kit assets on our page only.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		$kit = EINVOY_URL . 'assets/codeboiler-ui/';
		wp_enqueue_style( 'einvoy-cb-ui', $kit . 'codeboiler-ui.css', array(), '0.1.0' );
		wp_enqueue_style( 'einvoy-settings', EINVOY_URL . 'assets/admin/settings.css', array( 'einvoy-cb-ui' ), EINVOY_VERSION );
		wp_enqueue_script( 'einvoy-cb-ui', $kit . 'codeboiler-ui.js', array(), '0.1.0', true );
	}

	/**
	 * Field schema: key => [ type, label, hint, options ].
	 *
	 * @return array Sections: id => [ title, intro, fields ].
	 */
	public static function sections() {
		$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		$statuses  = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$status    = array();
		foreach ( array( 'processing', 'completed', 'on-hold' ) as $st ) {
			if ( isset( $statuses[ 'wc-' . $st ] ) ) {
				$status[ $st ] = $statuses[ 'wc-' . $st ];
			}
		}
		$formats = array();
		foreach ( Settings::formats() as $id => $f ) {
			$formats[ $id ] = $f['label'];
		}
		return array(
			'seller'   => array(
				__( 'Your business', 'einvoy' ),
				__( 'Printed on every invoice and written into the XML. Defaults come from your WooCommerce store address.', 'einvoy' ),
				array(
					'seller_name'         => array( 'text', __( 'Legal name', 'einvoy' ), '', array( 'auto' => 'organization' ) ),
					'seller_trading_name' => array( 'text', __( 'Trading name', 'einvoy' ), __( 'Only if it differs from the legal name.', 'einvoy' ) ),
					'seller_vat_id'       => array( 'text', __( 'VAT ID', 'einvoy' ), __( 'With the country code, e.g. BE0123456789. Also gives your Peppol address when you leave Peppol ID empty.', 'einvoy' ) ),
					'seller_tax_number'   => array( 'text', __( 'Tax number', 'einvoy' ), __( 'Only if you have no VAT ID (e.g. German Steuernummer).', 'einvoy' ) ),
					'seller_legal_id'     => array( 'text', __( 'Company registration number', 'einvoy' ), '' ),
					'seller_legal_scheme' => array( 'select', __( 'Registration type', 'einvoy' ), '', Settings::legal_schemes() ),
					'seller_legal_info'   => array( 'text', __( 'Legal details line', 'einvoy' ), __( 'E.g. registered office, court, share capital. Printed in the footer.', 'einvoy' ) ),
					'seller_peppol_id'    => array( 'text', __( 'Peppol ID', 'einvoy' ), __( 'Scheme and number, e.g. 0208:0123456789. Leave empty to use your VAT ID.', 'einvoy' ) ),
					'seller_address1'     => array( 'text', __( 'Address', 'einvoy' ), '', array( 'auto' => 'address-line1' ) ),
					'seller_address2'     => array( 'text', __( 'Address line 2', 'einvoy' ), '', array( 'auto' => 'address-line2' ) ),
					'seller_postcode'     => array(
						'text',
						__( 'Postcode', 'einvoy' ),
						'',
						array(
							'auto' => 'postal-code',
							'half' => true,
						),
					),
					'seller_city'         => array(
						'text',
						__( 'City', 'einvoy' ),
						'',
						array(
							'auto' => 'address-level2',
							'half' => true,
						),
					),
					'seller_country'      => array( 'select', __( 'Country', 'einvoy' ), '', $countries ),
					'contact_name'        => array( 'text', __( 'Contact name', 'einvoy' ), __( 'XRechnung needs a contact name, phone and email.', 'einvoy' ), array( 'auto' => 'name' ) ),
					'contact_phone'       => array(
						'text',
						__( 'Contact phone', 'einvoy' ),
						'',
						array(
							'auto' => 'tel',
							'half' => true,
							'type' => 'tel',
						),
					),
					'contact_email'       => array(
						'text',
						__( 'Contact email', 'einvoy' ),
						'',
						array(
							'auto' => 'email',
							'half' => true,
							'type' => 'email',
						),
					),
				),
			),
			'payment'  => array(
				__( 'Payment', 'einvoy' ),
				__( 'Bank details for orders paid by bank transfer, and when unpaid invoices are due.', 'einvoy' ),
				array(
					'iban'              => array( 'text', __( 'IBAN', 'einvoy' ), __( 'Needed for bank transfer orders.', 'einvoy' ) ),
					'bic'               => array( 'text', __( 'BIC', 'einvoy' ), '', array( 'half' => true ) ),
					'bank_account_name' => array( 'text', __( 'Account holder', 'einvoy' ), '', array( 'half' => true ) ),
					'due_days'          => array(
						'number',
						__( 'Due after (days)', 'einvoy' ),
						__( 'For orders not yet paid. 0 leaves the due date out.', 'einvoy' ),
						array(
							'min' => 0,
							'max' => 365,
						),
					),
					'payment_terms'     => array( 'text', __( 'Payment terms', 'einvoy' ), __( 'Optional text, e.g. "Payable within 14 days without deduction."', 'einvoy' ) ),
					'paid_as_prepaid'   => array( 'switch', __( 'Show paid orders as paid', 'einvoy' ), __( 'Orders already paid online show the amount as paid, and nothing left to pay.', 'einvoy' ) ),
				),
			),
			'numbers'  => array(
				__( 'Invoice numbers', 'einvoy' ),
				__( 'Numbers are given when the invoice is issued, without gaps. Placeholders: {number}, {year}, {yy}, {month}, {order}.', 'einvoy' ),
				array(
					'number_format'       => array( 'text', __( 'Format', 'einvoy' ), '', array( 'half' => true ) ),
					'number_padding'      => array(
						'number',
						__( 'Digits', 'einvoy' ),
						__( '5 gives 00042.', 'einvoy' ),
						array(
							'min'  => 1,
							'max'  => 12,
							'half' => true,
						),
					),
					'next_number'         => array( 'number', __( 'Next number', 'einvoy' ), __( 'Change only when you move from another invoicing tool.', 'einvoy' ), array( 'min' => 1 ) ),
					'number_reset_yearly' => array( 'switch', __( 'Start again at 1 each year', 'einvoy' ), __( 'Use {year} in the format so numbers stay unique.', 'einvoy' ) ),
					'issue_on'            => array( 'checks', __( 'Issue the invoice when an order is', 'einvoy' ), '', $status ),
				),
			),
			'tax'      => array(
				__( 'VAT', 'einvoy' ),
				__( 'Lines with VAT use the rate WooCommerce charged. These choices are for lines without VAT.', 'einvoy' ),
				array(
					'zero_eu_b2b'           => array(
						'select',
						__( 'Business buyer in another EU country', 'einvoy' ),
						__( 'When the buyer gave a VAT ID and you charged no VAT.', 'einvoy' ),
						array(
							'K'  => __( 'Intra-community supply of goods (K)', 'einvoy' ),
							'AE' => __( 'Reverse charge, e.g. services (AE)', 'einvoy' ),
						),
					),
					'zero_default'          => array(
						'select',
						__( 'Other lines without VAT', 'einvoy' ),
						__( 'Exports outside the EU are always marked as exports (G).', 'einvoy' ),
						array(
							'Z' => __( 'Zero rated (Z)', 'einvoy' ),
							'E' => __( 'Exempt from VAT (E)', 'einvoy' ),
							'O' => __( 'Not subject to VAT (O)', 'einvoy' ),
						),
					),
					'zero_reason'           => array( 'text', __( 'Exemption reason', 'einvoy' ), __( 'Printed and written for exempt lines, e.g. the article of law.', 'einvoy' ) ),
					'small_business'        => array( 'switch', __( 'Small business exemption', 'einvoy' ), __( 'You charge no VAT at all (e.g. Kleinunternehmer, franchise en base).', 'einvoy' ) ),
					'small_business_reason' => array( 'text', __( 'Small business note', 'einvoy' ), __( 'E.g. "Kein Ausweis von Umsatzsteuer, da Kleinunternehmer gemäß § 19 UStG."', 'einvoy' ) ),
					'unit_code'             => array( 'text', __( 'Unit code', 'einvoy' ), __( 'UN/ECE code for quantities. C62 means "piece".', 'einvoy' ), array( 'half' => true ) ),
				),
			),
			'checkout' => array(
				__( 'Checkout', 'einvoy' ),
				__( 'Optional fields buyers fill in. They work on the classic and the block checkout.', 'einvoy' ),
				array(
					'field_vat'       => array( 'switch', __( 'VAT ID', 'einvoy' ), __( 'Checked for the right format.', 'einvoy' ) ),
					'field_buyer_ref' => array( 'switch', __( 'Purchase order or Leitweg-ID', 'einvoy' ), __( 'German public buyers need their Leitweg-ID on the invoice.', 'einvoy' ) ),
					'field_peppol'    => array( 'switch', __( 'Peppol ID', 'einvoy' ), __( 'For buyers whose Peppol address is not their VAT ID.', 'einvoy' ) ),
				),
			),
			'delivery' => array(
				__( 'Emails', 'einvoy' ),
				__( 'Attach the invoice to WooCommerce emails. Buyers can also download it from My Account.', 'einvoy' ),
				array(
					'email_formats' => array( 'checks', __( 'Attach', 'einvoy' ), __( 'Peppol XML is attached only when both you and the buyer have a Peppol address.', 'einvoy' ), $formats ),
					'email_ids'     => array( 'checks', __( 'To these emails', 'einvoy' ), '', Emails::choices() ),
				),
			),
			'data'     => array(
				__( 'Data', 'einvoy' ),
				__( 'Issued invoices stay on their orders.', 'einvoy' ),
				array(
					'delete_data' => array( 'switch', __( 'Delete settings when the plugin is deleted', 'einvoy' ), __( 'Invoice numbers and data on orders are always kept: you must keep invoices for years.', 'einvoy' ) ),
				),
			),
		);
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s                = Settings::all();
		$s['next_number'] = Numbering::peek();
		$saved            = isset( $_GET['saved'] ) ? sanitize_key( $_GET['saved'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

		echo '<div class="wrap einvoy-wrap"><div class="cb" data-theme="light">';
		echo '<header class="einvoy-head"><h1 class="cb-h1">' . esc_html__( 'E-invoices', 'einvoy' ) . '</h1>';
		echo '<p class="cb-muted">' . esc_html__( 'Every order becomes an EN 16931 invoice: a PDF with ZUGFeRD / Factur-X data, Peppol BIS 3.0 and XRechnung XML.', 'einvoy' ) . '</p></header>';
		if ( '1' === $saved ) {
			echo '<div class="cb-alert cb-alert--ok" role="status"><div class="cb-alert__body"><strong>' . esc_html__( 'Settings saved.', 'einvoy' ) . '</strong>' . esc_html__( 'New invoices use them. Use Rebuild on an order to apply them to an issued invoice.', 'einvoy' ) . '</div></div>';
		}
		$missing = self::missing( $s );
		if ( $missing ) {
			echo '<div class="cb-alert cb-alert--info" role="note"><div class="cb-alert__body"><strong>' . esc_html__( 'Before your first invoice', 'einvoy' ) . '</strong>' . esc_html( implode( ' ', $missing ) ) . '</div></div>';
		}
		echo '<form class="cb-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-cb-dirty novalidate>';
		echo '<input type="hidden" name="action" value="einvoy_save">';
		wp_nonce_field( 'einvoy_save' );
		foreach ( self::sections() as $id => $sec ) {
			echo '<div class="cb-form-sec" id="einvoy-' . esc_attr( $id ) . '"><div class="cb-form-sec__head"><h2 class="cb-h3">' . esc_html( $sec[0] ) . '</h2><p>' . esc_html( $sec[1] ) . '</p></div><div class="cb-form-sec__body">';
			$open = false;
			foreach ( $sec[2] as $key => $f ) {
				$half = ! empty( $f[3]['half'] );
				if ( $half && ! $open ) {
					echo '<div class="cb-fields-2">';
					$open = true;
				} elseif ( ! $half && $open ) {
					echo '</div>';
					$open = false;
				}
				self::field( $key, $f, isset( $s[ $key ] ) ? $s[ $key ] : '' );
				if ( $half && $open && self::closes_pair( $sec[2], $key ) ) {
					echo '</div>';
					$open = false;
				}
			}
			if ( $open ) {
				echo '</div>';
			}
			echo '</div></div>';
		}
		if ( ! defined( 'EINVOY_PRO_VERSION' ) ) {
			echo '<div class="cb-form-sec"><div class="cb-form-sec__head"><h2 class="cb-h3">' . esc_html__( 'Send over Peppol', 'einvoy' ) . '</h2><p>' . esc_html__( 'Einvoy Pro', 'einvoy' ) . '</p></div><div class="cb-form-sec__body"><p class="cb-sm">' . esc_html__( 'Einvoy Pro, a separate add-on that is not available yet, will send invoices to your buyers over the Peppol network through an access point you choose, show the delivery status on each order, turn refunds into credit notes, and export invoices in bulk.', 'einvoy' ) . '</p></div></div>';
		}
		/**
		 * Fires after the free settings sections (Pro adds its own).
		 *
		 * @param array $s Settings.
		 */
		do_action( 'einvoy_settings_sections', $s );
		echo '<div class="cb-savebar"><span class="cb-savebar__msg">' . esc_html__( 'You have unsaved changes', 'einvoy' ) . '</span><button type="reset" class="cb-btn cb-btn--ghost">' . esc_html__( 'Discard', 'einvoy' ) . '</button><button type="submit" class="cb-btn cb-btn--save">' . esc_html__( 'Save changes', 'einvoy' ) . '</button></div>';
		echo '</form></div></div>';
	}

	/**
	 * Whether this half-width field is the second of its pair.
	 *
	 * @param array  $fields Fields.
	 * @param string $key    Key.
	 * @return bool
	 */
	private static function closes_pair( array $fields, $key ) {
		$halves = array();
		foreach ( $fields as $k => $f ) {
			if ( ! empty( $f[3]['half'] ) ) {
				$halves[] = $k;
			} else {
				$halves[] = '|';
			}
		}
		$run = 0;
		foreach ( $halves as $k ) {
			if ( '|' === $k ) {
				$run = 0;
				continue;
			}
			++$run;
			if ( $k === $key ) {
				return 0 === $run % 2;
			}
		}
		return true;
	}

	/**
	 * What is still missing for valid invoices.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	private static function missing( array $s ) {
		$out = array();
		if ( '' === trim( $s['seller_vat_id'] ) && '' === trim( $s['seller_tax_number'] ) && 'yes' !== $s['small_business'] ) {
			$out[] = __( 'Add your VAT ID.', 'einvoy' );
		}
		if ( '' === trim( $s['seller_city'] ) || '' === trim( $s['seller_country'] ) ) {
			$out[] = __( 'Complete your address.', 'einvoy' );
		}
		if ( '' === trim( $s['iban'] ) ) {
			$out[] = __( 'Add your IBAN if you take bank transfers.', 'einvoy' );
		}
		return $out;
	}

	/**
	 * One field.
	 *
	 * @param string $key   Key.
	 * @param array  $f     Definition.
	 * @param mixed  $value Value.
	 */
	private static function field( $key, array $f, $value ) {
		list( $type, $label, $hint ) = $f;
		$opts                        = isset( $f[3] ) ? $f[3] : array();
		$id                          = 'einvoy-' . str_replace( '_', '-', $key );
		$name                        = 'einvoy[' . $key . ']';
		$hid                         = '' !== $hint ? ' aria-describedby="' . esc_attr( $id ) . '-hint"' : '';
		$h                           = '' !== $hint ? '<span class="cb-hint" id="' . esc_attr( $id ) . '-hint">' . esc_html( $hint ) . '</span>' : '';

		if ( 'switch' === $type ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="no">';
			echo '<label class="cb-switch"><input type="checkbox" role="switch" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $value, false ) . '><span>' . esc_html( $label );
			if ( '' !== $hint ) {
				echo '<small>' . esc_html( $hint ) . '</small>';
			}
			echo '</span></label>';
			return;
		}
		if ( 'checks' === $type ) {
			echo '<fieldset class="cb-field"><legend class="cb-label">' . esc_html( $label ) . '</legend><input type="hidden" name="' . esc_attr( $name ) . '[]" value=""><div class="cb-stack cb-stack--sm">';
			foreach ( $opts as $v => $text ) {
				echo '<label class="cb-check"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $v ) . '"' . checked( in_array( (string) $v, (array) $value, true ), true, false ) . '><span>' . esc_html( $text ) . '</span></label>';
			}
			echo '</div>' . $h . '</fieldset>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			return;
		}
		echo '<div class="cb-field"><label class="cb-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( 'select' === $type ) {
			echo '<select class="cb-native-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $hid . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			foreach ( $opts as $v => $text ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select>';
		} else {
			$input = 'number' === $type ? 'number' : ( isset( $opts['type'] ) ? $opts['type'] : 'text' );
			$attrs = '';
			foreach ( array( 'min', 'max' ) as $a ) {
				if ( isset( $opts[ $a ] ) ) {
					$attrs .= ' ' . $a . '="' . esc_attr( $opts[ $a ] ) . '"';
				}
			}
			$attrs .= ' autocomplete="' . esc_attr( isset( $opts['auto'] ) ? $opts['auto'] : 'off' ) . '"';
			if ( 'number' === $type ) {
				$attrs .= ' inputmode="numeric"';
			}
			echo '<input class="cb-input" autocomplete="off" type="' . esc_attr( $input ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $attrs . $hid . ' spellcheck="false">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Save.
	 */
	public static function save() {
		check_admin_referer( 'einvoy_save' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'einvoy' ), '', array( 'response' => 403 ) );
		}
		$in  = isset( $_POST['einvoy'] ) && is_array( $_POST['einvoy'] ) ? wp_unslash( $_POST['einvoy'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
		$out = array();
		foreach ( self::sections() as $sec ) {
			foreach ( $sec[2] as $key => $f ) {
				if ( ! array_key_exists( $key, $in ) ) {
					continue;
				}
				$v = $in[ $key ];
				switch ( $f[0] ) {
					case 'switch':
						$out[ $key ] = 'yes' === $v || ( is_array( $v ) && in_array( 'yes', $v, true ) ) ? 'yes' : 'no';
						break;
					case 'checks':
						$out[ $key ] = array_values( array_intersect( array_map( 'sanitize_key', (array) $v ), array_map( 'strval', array_keys( $f[3] ) ) ) );
						break;
					case 'select':
						$v           = sanitize_text_field( (string) $v );
						$out[ $key ] = array_key_exists( $v, $f[3] ) ? $v : '';
						break;
					case 'number':
						$out[ $key ] = max( isset( $f[3]['min'] ) ? (int) $f[3]['min'] : 0, (int) $v );
						if ( isset( $f[3]['max'] ) ) {
							$out[ $key ] = min( (int) $f[3]['max'], $out[ $key ] );
						}
						break;
					default:
						$out[ $key ] = 'contact_email' === $key ? sanitize_email( (string) $v ) : sanitize_text_field( (string) $v );
				}
			}
		}
		if ( isset( $out['seller_vat_id'] ) ) {
			$out['seller_vat_id'] = Endpoint::clean_vat( $out['seller_vat_id'] );
		}
		if ( isset( $out['iban'] ) ) {
			$out['iban'] = strtoupper( preg_replace( '/\s+/', '', $out['iban'] ) );
		}
		if ( isset( $out['bic'] ) ) {
			$out['bic'] = strtoupper( preg_replace( '/\s+/', '', $out['bic'] ) );
		}
		if ( isset( $out['next_number'] ) ) {
			if ( Numbering::peek() !== (int) $out['next_number'] ) {
				Numbering::set( (int) $out['next_number'] );
			}
			unset( $out['next_number'] );
		}
		/**
		 * Filter settings before they are saved (Pro adds its own keys).
		 *
		 * @param array $out Sanitised values.
		 * @param array $in  Raw posted values.
		 */
		$out = apply_filters( 'einvoy_save_settings', $out, $in );
		Settings::save( $out );
		wp_safe_redirect( add_query_arg( 'saved', '1', self::url() ) );
		exit;
	}
}
