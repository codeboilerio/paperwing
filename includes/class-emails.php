<?php
/**
 * Attach invoice files to WooCommerce emails.
 *
 * Files are written to a private folder in uploads just long enough for wp_mail() to read them and
 * removed by an hourly clean-up.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
class Emails {

	const CLEANUP = 'paperwing_cleanup_tmp';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach' ), 10, 4 );
		add_action( self::CLEANUP, array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( self::CLEANUP ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP );
		}
	}

	/**
	 * Emails that can carry the invoice: id => title.
	 *
	 * @return array
	 */
	public static function choices() {
		$out = array(
			'customer_processing_order' => __( 'Processing order', 'paperwing' ),
			'customer_completed_order'  => __( 'Completed order', 'paperwing' ),
			'customer_invoice'          => __( 'Order details (sent from the order screen)', 'paperwing' ),
			'customer_on_hold_order'    => __( 'Order on hold', 'paperwing' ),
			'new_order'                 => __( 'New order (to the shop)', 'paperwing' ),
		);
		/**
		 * Filter the emails offered for attachments.
		 *
		 * @param array $out Email id => title.
		 */
		return apply_filters( 'paperwing_email_choices', $out );
	}

	/**
	 * Add the files.
	 *
	 * @param array  $attachments Paths.
	 * @param string $email_id    Email id.
	 * @param mixed  $wc_object      Order or other object.
	 * @param mixed  $email       Email object.
	 * @return array
	 */
	public static function attach( $attachments, $email_id, $wc_object = null, $email = null ) {
		if ( ! $wc_object instanceof \WC_Order || $wc_object instanceof \WC_Order_Refund ) {
			return $attachments;
		}
		if ( ! in_array( $email_id, (array) Settings::get( 'email_ids' ), true ) ) {
			return $attachments;
		}
		$formats = (array) Settings::get( 'email_formats' );
		if ( ! $formats ) {
			return $attachments;
		}
		$order = $wc_object;
		if ( ! Documents::get( $order ) ) {
			// The email may be sent before our status hook runs; issue now when the status qualifies.
			if ( ! Documents::eligible( $order ) || ! in_array( $order->get_status(), (array) Settings::get( 'issue_on' ), true ) ) {
				return $attachments;
			}
			Documents::issue( $order );
		}
		$m = Documents::model( $order );
		if ( ! $m ) {
			return $attachments;
		}
		$dir = self::dir();
		if ( ! $dir ) {
			return $attachments;
		}
		foreach ( array_intersect( $formats, Documents::available( $m ) ) as $f ) {
			$sub = $dir . '/' . wp_generate_password( 20, false );
			if ( ! wp_mkdir_p( $sub ) ) {
				continue;
			}
			$path = $sub . '/' . Documents::filename( $m, $f );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file for wp_mail().
			if ( false !== file_put_contents( $path, Documents::render( $m, $f ) ) ) {
				$attachments[] = $path;
			}
		}
		return $attachments;
	}

	/**
	 * The private temp folder, created with deny rules.
	 *
	 * @return string|false
	 */
	public static function dir() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return false;
		}
		$dir = trailingslashit( $up['basedir'] ) . 'paperwing-tmp';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protect the folder.
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Remove temp files older than one hour.
	 */
	public static function cleanup() {
		$dir = self::dir();
		if ( ! $dir ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*', GLOB_ONLYDIR ) as $sub ) {
			if ( filemtime( $sub ) > time() - HOUR_IN_SECONDS ) {
				continue;
			}
			foreach ( (array) glob( $sub . '/*' ) as $file ) {
				wp_delete_file( $file );
			}
			rmdir( $sub ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty temp folder.
		}
	}
}
