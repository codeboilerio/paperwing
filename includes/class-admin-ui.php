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
	 * Open a page: .wrap > .cb, then the header.
	 *
	 * @param string $product Product label, e.g. Paperwing or Paperwing Pro.
	 * @param string $title   Page title.
	 * @param string $desc    One-line description.
	 * @param string $actions Escaped HTML for the main action, shown on the right.
	 */
	public static function open( $product, $title, $desc, $actions = '' ) {
		echo '<div class="wrap paperwing-wrap"><div class="cb" data-theme="light">';
		echo '<header class="cb-header"><div class="cb-header__main">';
		echo '<span class="cb-eyebrow">{ ' . esc_html( $product ) . ' }</span>';
		echo '<div class="cb-header__title"><h1 class="cb-h1">' . esc_html( $title ) . '</h1></div>';
		echo '<p class="cb-header__meta">' . esc_html( $desc ) . '</p></div>';
		if ( '' !== $actions ) {
			echo '<div class="cb-header__actions">' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		}
		echo '</header>';
	}

	/**
	 * Close a page with the support link.
	 */
	public static function close() {
		echo '<p class="cb-sm cb-muted paperwing-support">' . esc_html__( 'Questions or a problem:', 'paperwing' ) . ' <a class="cb-link" href="mailto:support@codeboiler.io">support@codeboiler.io</a></p>';
		echo '</div></div>';
	}
}
