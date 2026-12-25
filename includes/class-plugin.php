<?php
/**
 * Boot.
 *
 * @package Einvoy
 */

namespace Einvoy;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
class Plugin {

	/**
	 * Start, once WooCommerce is loaded.
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'needs_woocommerce' ) );
			return;
		}
		if ( ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_convert_encoding' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'needs_extensions' ) );
			return;
		}
		Fields::init();
		Documents::init();
		Admin_Order::init();
		Account::init();
		Emails::init();
		Settings_Page::init();
		add_filter( 'plugin_action_links_' . plugin_basename( EINVOY_FILE ), array( __CLASS__, 'links' ) );
		do_action( 'einvoy_loaded' );
	}

	/**
	 * Activation: counter option and the protected temp folder.
	 */
	public static function activate() {
		Numbering::install();
	}

	/**
	 * Deactivation: stop the cleanup event.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Emails::CLEANUP );
	}

	/**
	 * Settings and Pro links on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Settings_Page::url() ) . '">' . esc_html__( 'Settings', 'einvoy' ) . '</a>' );
		return $links;
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public static function needs_woocommerce() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Einvoy needs WooCommerce. Install and activate WooCommerce to create e-invoices.', 'einvoy' ) . '</p></div>';
	}

	/**
	 * Notice when PHP lacks DOM or mbstring.
	 */
	public static function needs_extensions() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Einvoy needs the PHP extensions dom and mbstring. Ask your host to turn them on.', 'einvoy' ) . '</p></div>';
	}
}
