<?php
// Real WooCommerce orders for each case; the status change issues the invoice like a checkout would.
$sku = static function ( $s ) { return wc_get_product( wc_get_product_id_by_sku( $s ) ); };
$cases = array(
	'be-b2b'   => array( 'addr' => array( 'company' => 'Brasserie Nord NV', 'first_name' => 'Jan', 'last_name' => 'Claes', 'address_1' => 'Meir 1', 'city' => 'Antwerpen', 'postcode' => '2000', 'country' => 'BE', 'email' => 'jan@example.test', 'phone' => '+32 3 000 00 00' ), 'vat' => 'BE0477472701', 'items' => array( 'LAMP-01' => 2, 'BOOK-07' => 3 ), 'ship' => true, 'coupon' => 10, 'pay' => 'bacs', 'paid' => false, 'tax' => true ),
	'be-b2c'   => array( 'addr' => array( 'first_name' => 'Lotte', 'last_name' => 'Janssens', 'address_1' => 'Veldstraat 5', 'city' => 'Gent', 'postcode' => '9000', 'country' => 'BE', 'email' => 'lotte@example.test' ), 'items' => array( 'NOTE-A5' => 3 ), 'ship' => false, 'pay' => 'stripe', 'paid' => true, 'tax' => true, 'customer' => 'buyer' ),
	'de-b2g'   => array( 'addr' => array( 'company' => 'Stadt Musterhausen', 'first_name' => 'Petra', 'last_name' => 'Schmidt', 'address_1' => 'Rathausplatz 1', 'city' => 'Musterhausen', 'postcode' => '12345', 'country' => 'DE', 'email' => 'rechnung@example.test', 'phone' => '+49 30 1234567' ), 'vat' => 'DE136695976', 'ref' => '04011000-12345-34', 'items' => array( 'LAMP-01' => 1 ), 'ship' => true, 'pay' => 'bacs', 'paid' => false, 'tax' => false ),
	'fr-b2b'   => array( 'addr' => array( 'company' => 'Maison Bleue SARL', 'first_name' => 'Claire', 'last_name' => 'Martin', 'address_1' => '10 rue de Rivoli', 'city' => 'Paris', 'postcode' => '75001', 'country' => 'FR', 'email' => 'claire@example.test' ), 'vat' => 'FR40303265045', 'items' => array( 'LAMP-01' => 4 ), 'ship' => true, 'pay' => 'stripe', 'paid' => true, 'tax' => false ),
	'nl-peppol'=> array( 'addr' => array( 'company' => 'Groen BV', 'first_name' => 'Daan', 'last_name' => 'de Vries', 'address_1' => 'Damrak 1', 'city' => 'Amsterdam', 'postcode' => '1012 LG', 'country' => 'NL', 'email' => 'daan@example.test' ), 'vat' => 'NL004495445B01', 'peppol' => '0106:12345678', 'items' => array( 'BOOK-07' => 2, 'NOTE-A5' => 5 ), 'ship' => false, 'pay' => 'cheque', 'paid' => false, 'tax' => false ),
	'ch-export'=> array( 'addr' => array( 'company' => 'Alpen AG', 'first_name' => 'Urs', 'last_name' => 'Meier', 'address_1' => 'Bahnhofstrasse 1', 'city' => 'Zürich', 'postcode' => '8001', 'country' => 'CH', 'email' => 'urs@example.test' ), 'items' => array( 'LAMP-01' => 1, 'BOOK-07' => 1 ), 'ship' => true, 'pay' => 'cod', 'paid' => false, 'tax' => false ),
);
$out = array();
foreach ( $cases as $key => $c ) {
	$order = wc_create_order( array( 'customer_id' => ! empty( $c['customer'] ) ? get_user_by( 'login', $c['customer'] )->ID : 0 ) );
	foreach ( $c['items'] as $s => $q ) { $order->add_product( $sku( $s ), $q ); }
	$order->set_address( $c['addr'], 'billing' );
	$order->set_address( $c['addr'], 'shipping' );
	if ( ! empty( $c['vat'] ) ) { $order->update_meta_data( '_billing_paperwing_vat_id', $c['vat'] ); }
	if ( ! empty( $c['ref'] ) ) { $order->update_meta_data( '_billing_paperwing_buyer_ref', $c['ref'] ); }
	if ( ! empty( $c['peppol'] ) ) { $order->update_meta_data( '_billing_paperwing_peppol_id', $c['peppol'] ); }
	if ( $c['ship'] ) {
		$ship = new WC_Order_Item_Shipping();
		$ship->set_method_title( 'Standard shipping' ); $ship->set_method_id( 'flat_rate' ); $ship->set_total( 5.95 );
		$order->add_item( $ship );
	}
	$order->set_payment_method( $c['pay'] );
	$order->set_payment_method_title( 'stripe' === $c['pay'] ? 'Credit card' : ucfirst( $c['pay'] ) );
	$order->calculate_totals( $c['tax'] );
	if ( ! empty( $c['coupon'] ) ) {
		$code = 'paperwing' . $c['coupon'];
		if ( ! wc_get_coupon_id_by_code( $code ) ) { $cp = new WC_Coupon(); $cp->set_code( $code ); $cp->set_discount_type( 'percent' ); $cp->set_amount( $c['coupon'] ); $cp->save(); }
		$order->apply_coupon( $code );
	}
	if ( $c['paid'] ) { $order->set_date_paid( time() ); }
	$order->save();
	$order->update_status( 'processing' );
	$order = wc_get_order( $order->get_id() );
	$out[ $key ] = array( $order->get_id(), $order->get_meta( '_paperwing_number' ), $order->get_total() );
}
foreach ( $out as $k => $v ) { echo $k . ' order ' . $v[0] . ' invoice ' . $v[1] . ' total ' . $v[2] . "\n"; }
