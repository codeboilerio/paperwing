<?php
// Test store set-up: Belgium, EUR, VAT 21% standard and 6% reduced, three products, gateways.
update_option( 'woocommerce_default_country', 'BE' );
update_option( 'woocommerce_store_address', 'Rue de la Loi 16' );
update_option( 'woocommerce_store_city', 'Brussels' );
update_option( 'woocommerce_store_postcode', '1000' );
update_option( 'woocommerce_currency', 'EUR' );
update_option( 'woocommerce_price_decimal_sep', ',' );
update_option( 'woocommerce_price_thousand_sep', '.' );
update_option( 'woocommerce_calc_taxes', 'yes' );
update_option( 'woocommerce_prices_include_tax', 'no' );
update_option( 'woocommerce_tax_based_on', 'billing' );
update_option( 'woocommerce_tax_round_at_subtotal', 'no' );
update_option( 'woocommerce_tax_classes', "Reduced rate\nZero rate" );
update_option( 'woocommerce_allowed_countries', 'all' );
update_option( 'woocommerce_ship_to_countries', '' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
WC_Tax::create_tax_class( 'Reduced rate' );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_tax_rates" );
foreach ( array( 'BE' => array( 21, 6 ), 'DE' => array( 19, 7 ), 'NL' => array( 21, 9 ), 'FR' => array( 20, 5.5 ) ) as $c => $r ) {
	WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => $c, 'tax_rate' => $r[0], 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 1, 'tax_rate_class' => '' ) );
	WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => $c, 'tax_rate' => $r[1], 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 0, 'tax_rate_class' => 'reduced-rate' ) );
}
foreach ( array( array( 'Desk lamp', '49.90', '', 'LAMP-01' ), array( 'Cookbook: Belgian kitchen', '24.95', 'reduced-rate', 'BOOK-07' ), array( 'Notebook A5', '4.13', '', 'NOTE-A5' ) ) as $p ) {
	if ( wc_get_product_id_by_sku( $p[3] ) ) { continue; }
	$prod = new WC_Product_Simple();
	$prod->set_name( $p[0] ); $prod->set_regular_price( $p[1] ); $prod->set_tax_class( $p[2] ); $prod->set_sku( $p[3] ); $prod->set_status( 'publish' );
	$prod->save();
}
// Flat rate shipping everywhere.
$zone = new WC_Shipping_Zone( 0 );
if ( ! $zone->get_shipping_methods() ) {
	$iid = $zone->add_shipping_method( 'flat_rate' );
	update_option( 'woocommerce_flat_rate_' . $iid . '_settings', array( 'title' => 'Standard shipping', 'tax_status' => 'taxable', 'cost' => '5.95', 'enabled' => 'yes' ) );
}
foreach ( array( 'bacs', 'cheque', 'cod' ) as $g ) {
	$o = get_option( 'woocommerce_' . $g . '_settings', array() );
	$o['enabled'] = 'yes';
	update_option( 'woocommerce_' . $g . '_settings', $o );
}
// Classic checkout page next to the block one.
if ( ! get_page_by_path( 'classic-checkout' ) ) {
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Classic checkout', 'post_name' => 'classic-checkout', 'post_content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' ) );
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Classic cart', 'post_name' => 'classic-cart', 'post_content' => '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->' ) );
}
// Paperwing settings for a Belgian seller.
\Paperwing\Settings::save( array(
	'seller_name' => 'Atelier Lumen BV', 'seller_vat_id' => 'BE0403019261', 'seller_legal_id' => '0403019261', 'seller_legal_scheme' => '0208',
	'seller_legal_info' => 'RPR Brussels', 'contact_name' => 'Sofie Peeters', 'contact_phone' => '+32 2 555 01 23', 'contact_email' => 'billing@example.test',
	'iban' => 'BE71096123456769', 'bic' => 'GKCCBEBB', 'bank_account_name' => 'Atelier Lumen BV', 'payment_terms' => 'Payable within 14 days.',
	'field_peppol' => 'yes',
) );
// A customer account.
if ( ! get_user_by( 'login', 'buyer' ) ) {
	$uid = wp_create_user( 'buyer', 'paperwing-local-buyer', 'buyer@example.test' );
	( new WP_User( $uid ) )->set_role( 'customer' );
}
echo "shop ready\n";
