<?php
/**
 * Settings screen under WooCommerce, built with the Codeboiler UI kit (scoped to .cb).
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Settings_Page {

	const SLUG = 'paperwing';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_paperwing_save', array( __CLASS__, 'save' ) );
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
		add_submenu_page( 'woocommerce', __( 'E-invoices', 'paperwing' ), __( 'E-invoices', 'paperwing' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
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
		Admin_UI::enqueue();
		wp_enqueue_style( 'paperwing-settings', PAPERWING_URL . 'assets/admin/settings.css', array( 'paperwing-cb-ui' ), PAPERWING_VERSION );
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
				__( 'Your business', 'paperwing' ),
				__( 'Printed on every invoice and written into the XML. Defaults come from your WooCommerce store address.', 'paperwing' ),
				array(
					'seller_name'         => array( 'text', __( 'Legal name', 'paperwing' ), '', array( 'auto' => 'organization' ) ),
					'seller_trading_name' => array( 'text', __( 'Trading name', 'paperwing' ), __( 'Only if it differs from the legal name.', 'paperwing' ) ),
					'seller_vat_id'       => array( 'text', __( 'VAT ID', 'paperwing' ), __( 'With the country code, e.g. BE0123456789. Also gives your Peppol address when you leave Peppol ID empty.', 'paperwing' ) ),
					'seller_tax_number'   => array( 'text', __( 'Tax number', 'paperwing' ), __( 'Only if you have no VAT ID (e.g. German Steuernummer).', 'paperwing' ) ),
					'seller_legal_id'     => array( 'text', __( 'Company registration number', 'paperwing' ), '' ),
					'seller_legal_scheme' => array( 'select', __( 'Registration type', 'paperwing' ), '', Settings::legal_schemes() ),
					'seller_legal_info'   => array( 'text', __( 'Legal details line', 'paperwing' ), __( 'E.g. registered office, court, share capital. Printed in the footer.', 'paperwing' ) ),
					'seller_peppol_id'    => array( 'text', __( 'Peppol ID', 'paperwing' ), __( 'Scheme and number, e.g. 0208:0123456789. Leave empty to use your VAT ID.', 'paperwing' ) ),
					'seller_address1'     => array( 'text', __( 'Address', 'paperwing' ), '', array( 'auto' => 'address-line1' ) ),
					'seller_address2'     => array( 'text', __( 'Address line 2', 'paperwing' ), '', array( 'auto' => 'address-line2' ) ),
					'seller_postcode'     => array(
						'text',
						__( 'Postcode', 'paperwing' ),
						'',
						array(
							'auto' => 'postal-code',
							'half' => true,
						),
					),
					'seller_city'         => array(
						'text',
						__( 'City', 'paperwing' ),
						'',
						array(
							'auto' => 'address-level2',
							'half' => true,
						),
					),
					'seller_country'      => array( 'select', __( 'Country', 'paperwing' ), '', $countries ),
					'contact_name'        => array( 'text', __( 'Contact name', 'paperwing' ), __( 'XRechnung needs a contact name, phone and email.', 'paperwing' ), array( 'auto' => 'name' ) ),
					'contact_phone'       => array(
						'text',
						__( 'Contact phone', 'paperwing' ),
						'',
						array(
							'auto' => 'tel',
							'half' => true,
							'type' => 'tel',
						),
					),
					'contact_email'       => array(
						'text',
						__( 'Contact email', 'paperwing' ),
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
				__( 'Payment', 'paperwing' ),
				__( 'Bank details for orders paid by bank transfer, and when unpaid invoices are due.', 'paperwing' ),
				array(
					'iban'              => array( 'text', __( 'IBAN', 'paperwing' ), __( 'Needed for bank transfer orders.', 'paperwing' ) ),
					'bic'               => array( 'text', __( 'BIC', 'paperwing' ), '', array( 'half' => true ) ),
					'bank_account_name' => array( 'text', __( 'Account holder', 'paperwing' ), '', array( 'half' => true ) ),
					'due_days'          => array(
						'number',
						__( 'Due after (days)', 'paperwing' ),
						__( 'For orders not yet paid. 0 leaves the due date out.', 'paperwing' ),
						array(
							'min' => 0,
							'max' => 365,
						),
					),
					'payment_terms'     => array( 'text', __( 'Payment terms', 'paperwing' ), __( 'Optional text, e.g. "Payable within 14 days without deduction."', 'paperwing' ) ),
					'paid_as_prepaid'   => array( 'switch', __( 'Show paid orders as paid', 'paperwing' ), __( 'Orders already paid online show the amount as paid, and nothing left to pay.', 'paperwing' ) ),
				),
			),
			'numbers'  => array(
				__( 'Invoice numbers', 'paperwing' ),
				__( 'Numbers are given when the invoice is issued, without gaps. Placeholders: {number}, {year}, {yy}, {month}, {order}.', 'paperwing' ),
				array(
					'number_format'       => array( 'text', __( 'Format', 'paperwing' ), '', array( 'half' => true ) ),
					'number_padding'      => array(
						'number',
						__( 'Digits', 'paperwing' ),
						__( '5 gives 00042.', 'paperwing' ),
						array(
							'min'  => 1,
							'max'  => 12,
							'half' => true,
						),
					),
					'next_number'         => array( 'number', __( 'Next number', 'paperwing' ), __( 'Change only when you move from another invoicing tool.', 'paperwing' ), array( 'min' => 1 ) ),
					'number_reset_yearly' => array( 'switch', __( 'Start again at 1 each year', 'paperwing' ), __( 'Use {year} in the format so numbers stay unique.', 'paperwing' ) ),
					'issue_on'            => array( 'checks', __( 'Issue the invoice when an order is', 'paperwing' ), '', $status ),
				),
			),
			'tax'      => array(
				__( 'VAT', 'paperwing' ),
				__( 'Lines with VAT use the rate WooCommerce charged. These choices are for lines without VAT.', 'paperwing' ),
				array(
					'zero_eu_b2b'           => array(
						'select',
						__( 'Business buyer in another EU country', 'paperwing' ),
						__( 'When the buyer gave a VAT ID and you charged no VAT.', 'paperwing' ),
						array(
							'K'  => __( 'Goods to another EU country (K)', 'paperwing' ),
							'AE' => __( 'Reverse charge (AE)', 'paperwing' ),
						),
					),
					'zero_default'          => array(
						'select',
						__( 'Other lines without VAT', 'paperwing' ),
						__( 'Exports outside the EU are always marked as exports (G).', 'paperwing' ),
						array(
							'Z' => __( 'Zero rated (Z)', 'paperwing' ),
							'E' => __( 'Exempt from VAT (E)', 'paperwing' ),
							'O' => __( 'Not subject to VAT (O)', 'paperwing' ),
						),
					),
					'zero_reason'           => array( 'text', __( 'Exemption reason', 'paperwing' ), __( 'Printed and written for exempt lines, e.g. the article of law.', 'paperwing' ) ),
					'small_business'        => array( 'switch', __( 'Small business exemption', 'paperwing' ), __( 'You charge no VAT at all (e.g. Kleinunternehmer, franchise en base).', 'paperwing' ) ),
					'small_business_reason' => array( 'text', __( 'Small business note', 'paperwing' ), __( 'E.g. "Kein Ausweis von Umsatzsteuer, da Kleinunternehmer gemäß § 19 UStG."', 'paperwing' ) ),
					'unit_code'             => array( 'text', __( 'Unit code', 'paperwing' ), __( 'UN/ECE code for quantities. C62 means "piece".', 'paperwing' ), array( 'half' => true ) ),
				),
			),
			'checkout' => array(
				__( 'Checkout', 'paperwing' ),
				__( 'Optional fields buyers fill in. They work on the classic and the block checkout.', 'paperwing' ),
				array(
					'field_vat'       => array( 'switch', __( 'VAT ID', 'paperwing' ), __( 'Checked for the right format.', 'paperwing' ) ),
					'field_buyer_ref' => array( 'switch', __( 'Purchase order or Leitweg-ID', 'paperwing' ), __( 'German public buyers need their Leitweg-ID on the invoice.', 'paperwing' ) ),
					'field_peppol'    => array( 'switch', __( 'Peppol ID', 'paperwing' ), __( 'For buyers whose Peppol address is not their VAT ID.', 'paperwing' ) ),
				),
			),
			'delivery' => array(
				__( 'Emails', 'paperwing' ),
				__( 'Attach the invoice to WooCommerce emails. Buyers can also download it from My Account.', 'paperwing' ),
				array(
					'email_formats' => array( 'checks', __( 'Attach', 'paperwing' ), __( 'Peppol XML is attached only when both you and the buyer have a Peppol address.', 'paperwing' ), $formats ),
					'email_ids'     => array( 'checks', __( 'To these emails', 'paperwing' ), '', Emails::choices() ),
				),
			),
			'data'     => array(
				__( 'Data', 'paperwing' ),
				__( 'Issued invoices stay on their orders.', 'paperwing' ),
				array(
					'delete_data' => array( 'switch', __( 'Delete settings when the plugin is deleted', 'paperwing' ), __( 'Invoice numbers and data on orders are always kept: you must keep invoices for years.', 'paperwing' ) ),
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

		Admin_UI::open( 'Paperwing', __( 'E-invoices', 'paperwing' ), __( 'Every order becomes an EN 16931 invoice: a PDF with ZUGFeRD / Factur-X data, Peppol BIS 3.0 and XRechnung XML.', 'paperwing' ) );
		if ( '1' === $saved ) {
			echo '<div class="cb-alert cb-alert--ok" role="status"><div class="cb-alert__body"><strong>' . esc_html__( 'Settings saved.', 'paperwing' ) . '</strong>' . esc_html__( 'New invoices use them. Use Rebuild on an order to apply them to an issued invoice.', 'paperwing' ) . '</div></div>';
		}
		$missing = self::missing( $s );
		if ( $missing ) {
			echo '<div class="cb-alert cb-alert--info" role="note"><div class="cb-alert__body"><strong>' . esc_html__( 'Before your first invoice', 'paperwing' ) . '</strong>' . esc_html( implode( ' ', $missing ) ) . '</div></div>';
		}
		echo '<form class="cb-form" id="paperwing-settings-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-cb-dirty novalidate>';
		echo '<input type="hidden" name="action" value="paperwing_save">';
		wp_nonce_field( 'paperwing_save' );
		foreach ( self::sections() as $id => $sec ) {
			echo '<div class="cb-form-sec" id="paperwing-' . esc_attr( $id ) . '"><div class="cb-form-sec__head"><h2 class="cb-h3">' . esc_html( $sec[0] ) . '</h2><p>' . esc_html( $sec[1] ) . '</p></div><div class="cb-form-sec__body">';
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
		if ( ! defined( 'PAPERWING_PRO_VERSION' ) ) {
			echo '<div class="cb-form-sec"><div class="cb-form-sec__head"><h2 class="cb-h3">' . esc_html__( 'Send over Peppol', 'paperwing' ) . '</h2><p>' . esc_html__( 'Paperwing Pro', 'paperwing' ) . '</p></div><div class="cb-form-sec__body"><p class="cb-sm">' . esc_html__( 'Paperwing Pro, a separate add-on that is not available yet, will send invoices to your buyers over the Peppol network through an access point you choose, show the delivery status on each order, turn refunds into credit notes, and export invoices in bulk.', 'paperwing' ) . '</p></div></div>';
		}
		/**
		 * Fires after the free settings sections (Pro adds its own).
		 *
		 * @param array $s Settings.
		 */
		do_action( 'paperwing_settings_sections', $s );
		// The kit's script drives this hidden bar: it marks the form dirty and warns before leaving with unsaved changes.
		echo '<div class="cb-savebar" hidden></div>';
		echo '</form>';
		// Save stays visible on this long page; the message and Discard follow the form's dirty state.
		echo '<div class="cb-savebar is-shown paperwing-savebar"><span class="cb-savebar__msg"><span class="paperwing-saved">' . esc_html__( 'No unsaved changes', 'paperwing' ) . '</span><span class="paperwing-dirty">' . esc_html__( 'You have unsaved changes', 'paperwing' ) . '</span></span><button type="reset" form="paperwing-settings-form" class="cb-btn cb-btn--ghost paperwing-dirty">' . esc_html__( 'Discard', 'paperwing' ) . '</button><button type="submit" form="paperwing-settings-form" class="cb-btn cb-btn--save">' . esc_html__( 'Save changes', 'paperwing' ) . '</button></div>';
		Admin_UI::close();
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
			$out[] = __( 'Add your VAT ID.', 'paperwing' );
		}
		if ( '' === trim( $s['seller_city'] ) || '' === trim( $s['seller_country'] ) ) {
			$out[] = __( 'Complete your address.', 'paperwing' );
		}
		if ( '' === trim( $s['iban'] ) ) {
			$out[] = __( 'Add your IBAN if you take bank transfers.', 'paperwing' );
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
		$id                          = 'paperwing-' . str_replace( '_', '-', $key );
		$name                        = 'paperwing[' . $key . ']';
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
		check_admin_referer( 'paperwing_save' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'paperwing' ), '', array( 'response' => 403 ) );
		}
		$in  = isset( $_POST['paperwing'] ) && is_array( $_POST['paperwing'] ) ? wp_unslash( $_POST['paperwing'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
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
		$out = apply_filters( 'paperwing_save_settings', $out, $in );
		Settings::save( $out );
		wp_safe_redirect( add_query_arg( 'saved', '1', self::url() ) );
		exit;
	}
}
