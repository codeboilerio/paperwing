<?php
/**
 * Gap-free invoice numbers. The counter is increased in one SQL statement, so two orders paid at
 * the same moment never get the same number.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Numbering.
 */
class Numbering {

	/**
	 * Create the counters.
	 */
	public static function install() {
		add_option( self::option( 'invoice' ), '1', '', false );
		add_option( self::option( 'invoice' ) . '_year', gmdate( 'Y' ), '', false );
	}

	/**
	 * Option name for a series.
	 *
	 * @param string $series Series key.
	 * @return string
	 */
	public static function option( $series ) {
		return 'paperwing_next_' . sanitize_key( $series );
	}

	/**
	 * Next number in a series, formatted.
	 *
	 * @param string    $series  Series key (invoice; Pro adds credit_note and others).
	 * @param string    $format  Format with {number}, {year}, {yy}, {month}, {order}.
	 * @param int       $padding Digits for {number}.
	 * @param bool      $yearly  Start again at 1 each year.
	 * @param \WC_Order $order  Order, for {order}.
	 * @return string
	 */
	public static function next( $series, $format, $padding, $yearly, $order = null ) {
		global $wpdb;
		$opt = self::option( $series );
		add_option( $opt, '1', '', false );
		$year = gmdate( 'Y', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local year for the number.
		if ( $yearly ) {
			$last = get_option( $opt . '_year', $year );
			if ( (string) $last !== (string) $year ) {
				update_option( $opt, '1', false );
				update_option( $opt . '_year', $year, false );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic counter, cache cleared below.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s", $opt ) );
		$next = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- value from the statement above.
		wp_cache_delete( $opt, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$n = max( 1, $next - 1 );
		return self::format( $format, $n, $padding, $order );
	}

	/**
	 * Format a number.
	 *
	 * @param string    $format  Format.
	 * @param int       $n       Number.
	 * @param int       $padding Digits.
	 * @param \WC_Order $order   Order.
	 * @return string
	 */
	public static function format( $format, $n, $padding, $order = null ) {
		$ts  = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local date parts.
		$out = strtr(
			'' !== trim( (string) $format ) ? (string) $format : '{number}',
			array(
				'{number}' => str_pad( (string) $n, max( 1, min( 12, (int) $padding ) ), '0', STR_PAD_LEFT ),
				'{year}'   => gmdate( 'Y', $ts ),
				'{yy}'     => gmdate( 'y', $ts ),
				'{month}'  => gmdate( 'm', $ts ),
				'{order}'  => $order ? (string) $order->get_order_number() : '',
			)
		);
		return trim( $out );
	}

	/**
	 * The number the next invoice will get, without using it.
	 *
	 * @param string $series Series.
	 * @return int
	 */
	public static function peek( $series = 'invoice' ) {
		return max( 1, (int) get_option( self::option( $series ), 1 ) );
	}

	/**
	 * Set the next number (settings screen).
	 *
	 * @param int    $n      Next number.
	 * @param string $series Series.
	 */
	public static function set( $n, $series = 'invoice' ) {
		update_option( self::option( $series ), (string) max( 1, (int) $n ), false );
	}
}
