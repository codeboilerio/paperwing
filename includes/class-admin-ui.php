<?php
/**
 * Codeboiler UI kit: loading it and the shared page frame (header, support link).
 * Paperwing Pro uses the same kit copy and frame.
 *
 * @package Paperwing
 */

namespace Paperwing;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI frame.
 */
class Admin_UI {

	const KIT_VERSION = '0.1.0';

	/**
	 * Load the kit. Call only from an admin_enqueue_scripts callback for one of our own screens.
	 */
	public static function enqueue() {
		$kit = PAPERWING_URL . 'assets/codeboiler-ui/';
		wp_enqueue_style( 'paperwing-cb-ui', $kit . 'codeboiler-ui.css', array(), self::KIT_VERSION );
		wp_enqueue_script( 'paperwing-cb-ui', $kit . 'codeboiler-ui.js', array(), self::KIT_VERSION, true );
	}

	/**
	 * Open a page: .wrap, WordPress notices, then .cb with the approved page header.
	 *
	 * @param string $product Eyebrow, e.g. Paperwing or Paperwing Pro.
	 * @param string $title   Page title.
	 * @param string $desc    One line saying what this screen is for.
	 * @param string $action  Escaped HTML for the one main button, or ''.
	 * @param array  $notice  Optional [ 'success'|'error', message ], shown as a WordPress notice.
	 */
	public static function open( $product, $title, $desc, $action = '', $notice = array() ) {
		echo '<div class="wrap paperwing-wrap"><hr class="wp-header-end">';
		if ( is_array( $notice ) && 2 === count( $notice ) ) {
			$ok = 'success' === $notice[0];
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '" role="' . ( $ok ? 'status' : 'alert' ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
		echo '<div class="cb" data-theme="light"><header class="cb-pagehead paperwing-head"><div>';
		echo '<span class="cb-eyebrow">' . esc_html( $product ) . '</span>';
		echo '<h1 class="cb-h1">' . esc_html( $title ) . '</h1><p>' . esc_html( $desc ) . '</p></div>';
		if ( '' !== $action ) {
			echo '<div class="cb-row">' . wp_kses_post( $action ) . '</div>';
		}
		echo '</header>';
	}

	/**
	 * Close a page with the support line.
	 */
	public static function close() {
		echo '<p class="cb-muted paperwing-support">' . esc_html__( 'Questions or a problem?', 'paperwing' ) . ' <a href="mailto:support@codeboiler.io">' . esc_html__( 'Email Codeboiler support', 'paperwing' ) . '</a></p>';
		echo '</div></div>';
	}

	/**
	 * A stored date in the site's date format, or '' when it is empty or unreadable (never 1 January 1970).
	 *
	 * @param mixed $value Date string, e.g. Y-m-d.
	 * @return string
	 */
	public static function date( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}
		$ts = strtotime( $value );
		return false === $ts ? '' : date_i18n( get_option( 'date_format' ), $ts );
	}

	/**
	 * A stored list without empty entries: (array) '' is array( '' ), which would count as one value.
	 *
	 * @param mixed $value Stored value.
	 * @return array
	 */
	public static function filled( $value ) {
		return array_values( array_filter( array_map( 'strval', (array) $value ), 'strlen' ) );
	}
}
