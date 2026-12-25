<?php
/**
 * Plugin Name:       Paperwing – EU E-Invoices for WooCommerce
 * Description:       Turns every WooCommerce order into an EN 16931 e-invoice: Peppol BIS Billing 3.0, XRechnung (UBL and CII) and ZUGFeRD / Factur-X PDF/A-3.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Codeboiler
 * Author URI:        https://codeboiler.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paperwing
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package Paperwing
 */

defined( 'ABSPATH' ) || exit;

define( 'PAPERWING_VERSION', '0.1.0' );
define( 'PAPERWING_FILE', __FILE__ );
define( 'PAPERWING_DIR', plugin_dir_path( __FILE__ ) );
define( 'PAPERWING_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'model', 'xml', 'endpoint', 'ubl', 'cii', 'font', 'pdf', 'invoice-pdf', 'settings', 'numbering', 'order-source', 'fields', 'documents', 'admin-ui', 'admin-order', 'account', 'emails', 'settings-page', 'plugin' ) as $paperwing_part ) {
	require_once PAPERWING_DIR . 'includes/class-' . $paperwing_part . '.php';
}
unset( $paperwing_part );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( '\Paperwing\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Paperwing\Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( '\Paperwing\Plugin', 'boot' ) );
