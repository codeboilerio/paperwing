<?php
/**
 * Invoice downloads in My Account.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Account.
 */
class Account {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'list_action' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'details' ) );
	}

	/**
	 * "Invoice" button in the orders list.
	 *
	 * @param array     $actions Actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
	public static function list_action( $actions, $order ) {
		if ( Documents::get( $order ) ) {
			$actions['paperwing'] = array(
				'url'  => Documents::url( $order, 'facturx', false ),
				'name' => __( 'Invoice', 'paperwing' ),
			);
		}
		return $actions;
	}

	/**
	 * Download links on the order page.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function details( $order ) {
		if ( ! is_user_logged_in() || ! Documents::can_download( $order ) ) {
			return;
		}
		$m = Documents::model( $order );
		if ( ! $m ) {
			return;
		}
		$formats = Settings::formats();
		/* translators: %s: invoice number. */
		echo '<section class="paperwing-account"><h2>' . esc_html( sprintf( __( 'Invoice %s', 'paperwing' ), $m['number'] ) ) . '</h2><ul>';
		foreach ( Documents::available( $m ) as $f ) {
			echo '<li><a href="' . esc_url( Documents::url( $order, $f, false ) ) . '">' . esc_html( $formats[ $f ]['label'] ) . '</a></li>';
		}
		echo '</ul></section>';
	}
}
