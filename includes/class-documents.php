<?php
/**
 * Issues invoices for orders, keeps their data, and serves the files.
 *
 * An invoice is issued once: its number, date and data are stored on the order as a snapshot, so
 * every later download gives the same document even if the order or the settings change. "Rebuild"
 * in the admin reads the order again but keeps the number and date.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Documents.
 */
class Documents {

	const META = '_paperwing_invoice';

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'processing', 'completed', 'on-hold' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'on_status' ), 5, 2 );
		}
		add_action( 'admin_post_paperwing_download', array( __CLASS__, 'download' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'front_download' ) );
	}

	/**
	 * Issue the invoice when the order reaches a chosen status.
	 *
	 * @param int       $order_id Order id.
	 * @param \WC_Order $order    Order.
	 */
	public static function on_status( $order_id, $order = null ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || ! self::eligible( $order ) ) {
			return;
		}
		$status = $order->get_status();
		if ( in_array( $status, (array) Settings::get( 'issue_on' ), true ) ) {
			self::issue( $order );
		}
	}

	/**
	 * Whether this order can have an invoice.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function eligible( $order ) {
		$ok = $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund && $order->get_total() >= 0;
		/**
		 * Filter whether an order gets an invoice.
		 *
		 * @param bool      $ok    Eligible.
		 * @param \WC_Order $order Order.
		 */
		return (bool) apply_filters( 'paperwing_order_eligible', $ok, $order );
	}

	/**
	 * Stored invoice record of an order, or null.
	 *
	 * @param \WC_Order $order Order.
	 * @return array|null
	 */
	public static function get( $order ) {
		$rec = $order->get_meta( self::META );
		return is_array( $rec ) && ! empty( $rec['number'] ) ? $rec : null;
	}

	/**
	 * Issue the invoice (once). Returns the record.
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public static function issue( $order ) {
		$rec = self::get( $order );
		if ( $rec ) {
			return $rec;
		}
		$s      = Settings::all();
		$number = Numbering::next( 'invoice', $s['number_format'], (int) $s['number_padding'], 'yes' === $s['number_reset_yearly'], $order );
		/**
		 * Filter the invoice number given to an order.
		 *
		 * @param string    $number Number.
		 * @param \WC_Order $order  Order.
		 */
		$number = (string) apply_filters( 'paperwing_invoice_number', $number, $order );
		$date   = wp_date( 'Y-m-d' );
		$rec    = array(
			'number'  => $number,
			'date'    => $date,
			'created' => time(),
			'model'   => Order_Source::build( $order, $number, $date ),
		);
		$order->update_meta_data( self::META, $rec );
		$order->update_meta_data( '_paperwing_number', $number );
		$order->save_meta_data();
		/* translators: %s: invoice number. */
		$order->add_order_note( sprintf( __( 'E-invoice %s issued.', 'paperwing' ), $number ) );
		/**
		 * Fires after an invoice is issued.
		 *
		 * @param array     $rec   Record: number, date, model.
		 * @param \WC_Order $order Order.
		 */
		do_action( 'paperwing_invoice_issued', $rec, $order );
		return $rec;
	}

	/**
	 * Read the order again, keeping the number and date.
	 *
	 * @param \WC_Order $order Order.
	 * @return array|null
	 */
	public static function rebuild( $order ) {
		$rec = self::get( $order );
		if ( ! $rec ) {
			return null;
		}
		$rec['model'] = Order_Source::build( $order, $rec['number'], $rec['date'] );
		$order->update_meta_data( self::META, $rec );
		$order->save_meta_data();
		return $rec;
	}

	/**
	 * Finalized model of an issued invoice.
	 *
	 * @param \WC_Order $order Order.
	 * @return array|null
	 */
	public static function model( $order ) {
		$rec = self::get( $order );
		return $rec ? Model::finalize( $rec['model'] ) : null;
	}

	/**
	 * Formats that can be produced for a model. Peppol needs Peppol addresses for both parties;
	 * XRechnung is for German sellers.
	 *
	 * @param array $m Finalized model.
	 * @return string[]
	 */
	public static function available( array $m ) {
		$out = array( 'facturx' );
		if ( Endpoint::is_peppol( $m['seller']['endpoint_scheme'] ) && Endpoint::is_peppol( $m['buyer']['endpoint_scheme'] ) ) {
			$out[] = 'peppol';
		}
		$out[] = 'xrechnung_ubl';
		$out[] = 'xrechnung_cii';
		/**
		 * Filter the formats offered for an invoice.
		 *
		 * @param string[] $out Format ids.
		 * @param array    $m   Model.
		 */
		return array_values( array_intersect( (array) apply_filters( 'paperwing_available_formats', $out, $m ), array_keys( Settings::formats() ) ) );
	}

	/**
	 * Produce one format.
	 *
	 * @param array  $m      Finalized model.
	 * @param string $format Format id.
	 * @return string Bytes.
	 */
	public static function render( array $m, $format ) {
		switch ( $format ) {
			case 'peppol':
				return Ubl::write( $m, 'peppol' );
			case 'xrechnung_ubl':
				return Ubl::write( $m, 'xrechnung' );
			case 'xrechnung_cii':
				return Cii::write( $m, 'xrechnung' );
			default:
				return Invoice_Pdf::render( $m );
		}
	}

	/**
	 * Download file name.
	 *
	 * @param array  $m      Model.
	 * @param string $format Format id.
	 * @return string
	 */
	public static function filename( array $m, $format ) {
		$f    = Settings::formats();
		$base = Model::CREDIT_NOTE === $m['type'] ? __( 'Credit-note', 'paperwing' ) : __( 'Invoice', 'paperwing' );
		$num  = preg_replace( '/[^A-Za-z0-9._-]+/', '-', (string) $m['number'] );
		$tail = array(
			'facturx'       => '',
			'peppol'        => '-peppol',
			'xrechnung_ubl' => '-xrechnung-ubl',
			'xrechnung_cii' => '-xrechnung-cii',
		);
		return sanitize_file_name( $base . '-' . $num . ( isset( $tail[ $format ] ) ? $tail[ $format ] : '' ) . '.' . $f[ $format ]['ext'] );
	}

	/**
	 * Signed download link.
	 *
	 * @param \WC_Order $order  Order.
	 * @param string    $format Format id.
	 * @param bool      $admin  Admin link (admin-post) or customer link.
	 * @return string
	 */
	public static function url( $order, $format, $admin = true ) {
		$args = array(
			'action' => 'paperwing_download',
			'order'  => $order->get_id(),
			'format' => $format,
		);
		if ( $admin ) {
			return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'paperwing_download_' . $order->get_id() );
		}
		$args['paperwing_download'] = 1;
		unset( $args['action'] );
		return wp_nonce_url( add_query_arg( $args, wc_get_page_permalink( 'myaccount' ) ), 'paperwing_download_' . $order->get_id() );
	}

	/**
	 * Whether the current user may download this order's invoice.
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function can_download( $order ) {
		if ( current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		if ( $order instanceof \WC_Order_Refund ) {
			$order = wc_get_order( $order->get_parent_id() );
			if ( ! $order ) {
				return false;
			}
		}
		$uid = get_current_user_id();
		return $uid > 0 && (int) $order->get_customer_id() === $uid;
	}

	/**
	 * Admin download (admin-post.php).
	 */
	public static function download() {
		self::serve();
	}

	/**
	 * Customer download from My Account.
	 */
	public static function front_download() {
		if ( empty( $_GET['paperwing_download'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in serve().
			return;
		}
		self::serve();
	}

	/**
	 * Check the request and send the file.
	 */
	private static function serve() {
		$id     = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'facturx'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		if ( ! $id || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'paperwing_download_' . $id ) ) {
			wp_die( esc_html__( 'This download link has expired. Open the order again and use the new link.', 'paperwing' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( ! $order || ! self::can_download( $order ) ) {
			wp_die( esc_html__( 'You cannot download this invoice.', 'paperwing' ), '', array( 'response' => 403 ) );
		}
		$m = self::model( $order );
		if ( ! $m || ! in_array( $format, self::available( $m ), true ) ) {
			wp_die( esc_html__( 'This invoice is not available in that format.', 'paperwing' ), '', array( 'response' => 404 ) );
		}
		$bytes = self::render( $m, $format );
		$f     = Settings::formats();
		nocache_headers();
		header( 'Content-Type: ' . $f[ $format ]['mime'] );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $m, $format ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
		exit;
	}
}
