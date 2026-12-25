<?php
/**
 * E-invoice box on the order screen (HPOS and legacy), and an orders-list column.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Admin order.
 */
class Admin_Order {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'box' ), 30 );
		add_action( 'admin_post_paperwing_order_action', array( __CLASS__, 'action' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
	}

	/**
	 * Order screen id (HPOS or posts).
	 *
	 * @return string
	 */
	private static function screen() {
		return function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	/**
	 * Register the box.
	 */
	public static function box() {
		add_meta_box( 'paperwing-order', __( 'E-invoice', 'paperwing' ), array( __CLASS__, 'render' ), self::screen(), 'side', 'high' );
	}

	/**
	 * Styles for the box.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || ( self::screen() !== $screen->id && 'edit-shop_order' !== $screen->id && 'woocommerce_page_wc-orders' !== $screen->id ) ) {
			return;
		}
		$deps = array();
		if ( self::screen() === $screen->id ) {
			// The kit styles only our own box (it is scoped to .cb); the orders list keeps WooCommerce's look.
			Admin_UI::enqueue();
			$deps = array( 'paperwing-cb-ui' );
		}
		wp_enqueue_style( 'paperwing-admin', PAPERWING_URL . 'assets/admin/order.css', $deps, PAPERWING_VERSION );
	}

	/**
	 * Box content.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Post or order.
	 */
	public static function render( $post_or_order ) {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		echo '<div class="cb paperwing-box" data-theme="light">';
		$rec = Documents::get( $order );
		if ( ! $rec ) {
			if ( ! Documents::eligible( $order ) ) {
				echo '<p>' . esc_html__( 'This order does not get an e-invoice.', 'paperwing' ) . '</p></div>';
				return;
			}
			// (array) '' is array( '' ): drop empty entries so an unticked setting never shows an empty status.
			$statuses = array_map( 'wc_get_order_status_name', array_filter( (array) Settings::get( 'issue_on' ), 'strlen' ) );
			if ( $statuses ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: order statuses, comma separated. */
						__( 'No invoice yet. One is issued when the order becomes %s.', 'paperwing' ),
						implode( ', ', $statuses )
					)
				) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'No invoice yet. Automatic issuing is off, so issue it here.', 'paperwing' ) . '</p>';
			}
			self::button( $order, 'issue', __( 'Issue invoice now', 'paperwing' ), '' );
			echo '</div>';
			return;
		}
		$m = Model::finalize( $rec['model'] );
		echo '<p class="paperwing-num"><strong>' . esc_html( $rec['number'] ) . '</strong> <span>' . esc_html( ! empty( $rec['date'] ) && strtotime( $rec['date'] ) ? date_i18n( get_option( 'date_format' ), strtotime( $rec['date'] ) ) : '' ) . '</span></p>';
		echo '<ul class="paperwing-files">';
		$formats = Settings::formats();
		foreach ( Documents::available( $m ) as $f ) {
			echo '<li><a href="' . esc_url( Documents::url( $order, $f ) ) . '">' . esc_html( $formats[ $f ]['short'] ) . '</a>';
			$checks = Model::check( $m, self::check_profile( $f ) );
			$errors = array_filter(
				$checks,
				static function ( $c ) {
					return 'error' === $c['level'];
				}
			);
			if ( $errors ) {
				/* translators: %d: number of problems. */
				echo ' <span class="paperwing-warn">' . esc_html( sprintf( _n( '%d problem', '%d problems', count( $errors ), 'paperwing' ), count( $errors ) ) ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';

		$all = array();
		foreach ( Documents::available( $m ) as $f ) {
			foreach ( Model::check( $m, self::check_profile( $f ) ) as $c ) {
				$all[ $c['rule'] ] = $c;
			}
		}
		if ( $all ) {
			echo '<ul class="paperwing-checks">';
			foreach ( $all as $c ) {
				echo '<li class="paperwing-' . esc_attr( $c['level'] ) . '"><code>' . esc_html( $c['rule'] ) . '</code> ' . esc_html( $c['message'] ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="paperwing-ok">' . esc_html__( 'All checks passed.', 'paperwing' ) . '</p>';
		}
		echo '<p class="paperwing-total">' . esc_html__( 'Total', 'paperwing' ) . ' <strong>' . esc_html( Model::money( $m['totals']['inclusive'] ) . ' ' . $m['currency'] ) . '</strong></p>';
		self::button( $order, 'rebuild', __( 'Rebuild from order', 'paperwing' ), 'cb-btn--secondary' );
		echo '<p class="cb-hint">' . esc_html__( 'Rebuild reads the order and your settings again. The number and date stay the same.', 'paperwing' ) . '</p>';
		/**
		 * Fires at the end of the e-invoice box (Pro adds sending and status here).
		 *
		 * @param \WC_Order $order Order.
		 * @param array     $m     Finalized model.
		 */
		do_action( 'paperwing_order_box', $order, $m );
		echo '</div>';
	}

	/**
	 * The check profile for a format.
	 *
	 * @param string $format Format id.
	 * @return string
	 */
	private static function check_profile( $format ) {
		return 0 === strpos( $format, 'xrechnung' ) ? 'xrechnung' : ( 'peppol' === $format ? 'peppol' : 'facturx' );
	}

	/**
	 * An action link styled as a button.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $act   Action.
	 * @param string    $label Label.
	 * @param string    $css   Extra class.
	 */
	private static function button( $order, $act, $label, $css ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'paperwing_order_action',
					'do'     => $act,
					'order'  => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'paperwing_order_' . $order->get_id()
		);
		echo '<p><a class="' . esc_attr( trim( 'cb-btn cb-btn--sm ' . $css ) ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * Issue or rebuild.
	 */
	public static function action() {
		$id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		check_admin_referer( 'paperwing_order_' . $id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You cannot change this order.', 'paperwing' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'paperwing' ), '', array( 'response' => 404 ) );
		}
		$do  = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		$msg = '';
		if ( 'issue' === $do && Documents::eligible( $order ) ) {
			Documents::issue( $order );
			$msg = 'issued';
		} elseif ( 'rebuild' === $do ) {
			Documents::rebuild( $order );
			$msg = 'rebuilt';
		}
		wp_safe_redirect( add_query_arg( 'paperwing_msg', $msg, $order->get_edit_order_url() ) );
		exit;
	}

	/**
	 * Notice after an action.
	 */
	public static function notice() {
		$msg = isset( $_GET['paperwing_msg'] ) ? sanitize_key( $_GET['paperwing_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$map = array(
			'issued'  => __( 'Invoice issued.', 'paperwing' ),
			'rebuilt' => __( 'Invoice rebuilt from the order. The number and date are unchanged.', 'paperwing' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
	}

	/**
	 * Orders list column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function column( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_total' === $k ) {
				$out['paperwing'] = __( 'Invoice', 'paperwing' );
			}
		}
		if ( ! isset( $out['paperwing'] ) ) {
			$out['paperwing'] = __( 'Invoice', 'paperwing' );
		}
		return $out;
	}

	/**
	 * Orders list cell.
	 *
	 * @param string        $col           Column.
	 * @param int|\WC_Order $post_or_order Post id or order.
	 */
	public static function cell( $col, $post_or_order ) {
		if ( 'paperwing' !== $col ) {
			return;
		}
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order );
		$rec   = $order ? Documents::get( $order ) : null;
		if ( ! $rec ) {
			echo '<span class="paperwing-none" aria-label="' . esc_attr__( 'No invoice', 'paperwing' ) . '">–</span>';
			return;
		}
		echo '<a href="' . esc_url( Documents::url( $order, 'facturx' ) ) . '">' . esc_html( $rec['number'] ) . '</a>';
	}
}
