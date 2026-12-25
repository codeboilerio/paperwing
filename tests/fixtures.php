<?php
/**
 * Sample invoices covering the VAT cases Paperwing handles. Used by the unit tests and by bin/make-samples.php,
 * whose output goes through the official validators in CI.
 *
 * @package Paperwing
 */

/**
 * Fixture models (not finalized).
 *
 * @return array name => model.
 */
function paperwing_fixtures() {
	$be_seller = array(
		'name'            => 'Atelier Lumen BV',
		'trading_name'    => 'Lumen Shop',
		'vat_id'          => 'BE0477472701',
		'legal_id'        => '0477472701',
		'legal_scheme'    => '0208',
		'endpoint_id'     => '0477472701',
		'endpoint_scheme' => '0208',
		'address'         => array( 'line1' => 'Kerkstraat 12', 'city' => 'Gent', 'postcode' => '9000', 'country' => 'BE' ),
		'contact'         => array( 'name' => 'Sales desk', 'phone' => '+32 9 123 45 67', 'email' => 'sales@lumen.example' ),
	);
	$de_seller = array(
		'name'            => 'Werkbank Handel GmbH',
		'vat_id'          => 'DE136695976',
		'tax_number'      => '201/113/40209',
		'legal_id'        => 'HRB 12345',
		'legal_info'      => 'Amtsgericht München HRB 12345, Geschäftsführer: Erika Muster',
		'endpoint_id'     => 'DE136695976',
		'endpoint_scheme' => '9930',
		'address'         => array( 'line1' => 'Lindwurmstraße 5', 'city' => 'München', 'postcode' => '80337', 'country' => 'DE' ),
		'contact'         => array( 'name' => 'Buchhaltung', 'phone' => '+49 89 1234567', 'email' => 'buchhaltung@werkbank.example' ),
	);
	$bank      = array( 'code' => '58', 'iban' => 'DE02120300000000202051', 'bic' => 'BYLADEM1001', 'account_name' => 'Werkbank Handel GmbH' );

	$f = array();

	// Belgium, B2B, Peppol: standard 21% and reduced 6% on one invoice, shipping as a line.
	$f['be-b2b-mixed-rates'] = array(
		'number'               => 'INV-2026-00017',
		'issue_date'           => '2026-12-11',
		'due_date'             => '2026-12-25',
		'currency'             => 'EUR',
		'buyer_reference'      => 'PO-7781',
		'order_reference'      => 'PO-7781',
		'payment_terms'        => 'Payment within 14 days.',
		'seller'               => $be_seller,
		'buyer'                => array(
			'name'            => 'Brasserie Noord NV',
			'vat_id'          => 'BE0403019261',
			'legal_id'        => '0403019261',
			'legal_scheme'    => '0208',
			'endpoint_id'     => '0403019261',
			'endpoint_scheme' => '0208',
			'address'         => array( 'line1' => 'Havenlaan 2', 'city' => 'Antwerpen', 'postcode' => '2000', 'country' => 'BE' ),
			'contact'         => array( 'email' => 'ap@noord.example' ),
		),
		'payment'              => array( 'code' => '58', 'iban' => 'BE71096123456769', 'bic' => 'GKCCBEBB', 'account_name' => 'Atelier Lumen BV' ),
		'delivery'             => array( 'date' => '2026-12-10' ),
		'lines'                => array(
			array( 'name' => 'Oak table lamp', 'sku' => 'LMP-OAK', 'quantity' => 2, 'net_cents' => 15990, 'category' => 'S', 'rate' => 21 ),
			array( 'name' => 'Design book: Light in rooms', 'sku' => 'BK-011', 'quantity' => 3, 'net_cents' => 7497, 'category' => 'S', 'rate' => 6 ),
			array( 'name' => 'Shipping: Bpost', 'quantity' => 1, 'net_cents' => 895, 'category' => 'S', 'rate' => 21 ),
		),
		'allowances'           => array(
			array( 'amount_cents' => 1000, 'reason' => 'Loyalty discount', 'category' => 'S', 'rate' => 21 ),
		),
		'expected_total_cents' => 27168,
	);

	// Germany, B2G, XRechnung: Leitweg-ID as buyer reference, bank transfer, paid later.
	$f['de-b2g-xrechnung'] = array(
		'number'          => 'RE-2026-0042',
		'issue_date'      => '2026-12-11',
		'due_date'        => '2027-01-10',
		'currency'        => 'EUR',
		'buyer_reference' => '04011000-12345-34',
		'payment_terms'   => 'Zahlbar innerhalb von 30 Tagen ohne Abzug.',
		'seller'          => $de_seller,
		'buyer'           => array(
			'name'            => 'Landeshauptstadt Beispielstadt, Amt für Schulen',
			'endpoint_id'     => '04011000-12345-34',
			'endpoint_scheme' => '0204',
			'address'         => array( 'line1' => 'Rathausplatz 1', 'city' => 'Beispielstadt', 'postcode' => '12345', 'country' => 'DE' ),
		),
		'payment'         => $bank,
		'delivery'        => array( 'date' => '2026-12-09' ),
		'lines'           => array(
			array( 'name' => 'Werkbank Pro 180', 'sku' => 'WB-180', 'quantity' => 4, 'net_cents' => 119600, 'category' => 'S', 'rate' => 19 ),
			array( 'name' => 'Schraubensortiment', 'sku' => 'SR-500', 'quantity' => 10, 'net_cents' => 4990, 'category' => 'S', 'rate' => 19 ),
			array( 'name' => 'Fachbuch Holzbearbeitung', 'quantity' => 1, 'net_cents' => 2850, 'category' => 'S', 'rate' => 7 ),
		),
		'charges'         => array(
			array( 'amount_cents' => 2500, 'reason' => 'Versand', 'category' => 'S', 'rate' => 19 ),
		),
	);

	// Germany to a French business: intra-community supply (K), paid online.
	$f['de-fr-intra-community'] = array(
		'number'          => 'RE-2026-0043',
		'issue_date'      => '2026-12-11',
		'currency'        => 'EUR',
		'buyer_reference' => '1043',
		'order_reference' => '1043',
		'payment_terms'   => 'Paid online by card.',
		'paid'            => true,
		'seller'          => $de_seller,
		'buyer'           => array(
			'name'            => 'Menuiserie Dupont SARL',
			'vat_id'          => 'FR40303265045',
			'endpoint_id'     => 'FR40303265045',
			'endpoint_scheme' => '9957',
			'address'         => array( 'line1' => '8 rue des Lilas', 'city' => 'Lyon', 'postcode' => '69003', 'country' => 'FR' ),
		),
		'payment'         => array( 'code' => '68' ),
		'delivery'        => array( 'date' => '2026-12-10', 'name' => 'Menuiserie Dupont SARL', 'address' => array( 'line1' => '8 rue des Lilas', 'city' => 'Lyon', 'postcode' => '69003', 'country' => 'FR' ) ),
		'lines'           => array(
			array( 'name' => 'Werkbank Pro 180', 'sku' => 'WB-180', 'quantity' => 1, 'net_cents' => 29900, 'category' => 'K' ),
			array( 'name' => 'Versand', 'quantity' => 1, 'net_cents' => 1900, 'category' => 'K' ),
		),
	);

	// Germany to a consumer in Switzerland: export (G), paid by PayPal.
	$f['de-ch-export'] = array(
		'number'          => 'RE-2026-0044',
		'issue_date'      => '2026-12-11',
		'currency'        => 'EUR',
		'buyer_reference' => '1044',
		'payment_terms'   => 'Paid online.',
		'paid'            => true,
		'seller'          => $de_seller,
		'buyer'           => array(
			'name'            => 'Anna Keller',
			'endpoint_id'     => 'anna.keller@example.ch',
			'endpoint_scheme' => 'EM',
			'address'         => array( 'line1' => 'Bahnhofstrasse 20', 'city' => 'Zürich', 'postcode' => '8001', 'country' => 'CH' ),
		),
		'payment'         => array( 'code' => '68' ),
		'delivery'        => array( 'date' => '2026-12-10', 'name' => 'Anna Keller', 'address' => array( 'line1' => 'Bahnhofstrasse 20', 'city' => 'Zürich', 'postcode' => '8001', 'country' => 'CH' ) ),
		'lines'           => array(
			array( 'name' => 'Hobel Nr. 4', 'quantity' => 1, 'net_cents' => 8900, 'category' => 'G' ),
		),
	);

	// Belgium to a Dutch business with reverse charge (AE), and a rounding case from per-line tax.
	$f['be-nl-reverse-charge'] = array(
		'number'          => 'INV-2026-00018',
		'issue_date'      => '2026-12-11',
		'due_date'        => '2026-12-25',
		'currency'        => 'EUR',
		'buyer_reference' => '1045',
		'payment_terms'   => 'Payment within 14 days.',
		'seller'          => $be_seller,
		'buyer'           => array(
			'name'            => 'Studio Vlak BV',
			'vat_id'          => 'NL859048691B01',
			'endpoint_id'     => 'NL859048691B01',
			'endpoint_scheme' => '9944',
			'address'         => array( 'line1' => 'Prinsengracht 100', 'city' => 'Amsterdam', 'postcode' => '1015 EA', 'country' => 'NL' ),
		),
		'payment'         => array( 'code' => '58', 'iban' => 'BE71096123456769', 'bic' => 'GKCCBEBB' ),
		'delivery'        => array( 'date' => '2026-12-10' ),
		'lines'           => array(
			array( 'name' => 'Lighting design consult (hours)', 'quantity' => 3, 'net_cents' => 28500, 'category' => 'AE' ),
		),
	);

	// Belgium B2C with per-line rounding: three items at 21% that round differently per line.
	$f['be-b2c-rounding'] = array(
		'number'               => 'INV-2026-00019',
		'issue_date'           => '2026-12-11',
		'currency'             => 'EUR',
		'buyer_reference'      => '1046',
		'payment_terms'        => 'Paid online.',
		'paid'                 => true,
		'seller'               => $be_seller,
		'buyer'                => array(
			'name'            => 'Jan Peeters',
			'endpoint_id'     => 'jan.peeters@example.be',
			'endpoint_scheme' => 'EM',
			'address'         => array( 'line1' => 'Dorpsstraat 3', 'city' => 'Leuven', 'postcode' => '3000', 'country' => 'BE' ),
		),
		'payment'              => array( 'code' => '68' ),
		'delivery'             => array( 'date' => '2026-12-11' ),
		'lines'                => array(
			array( 'name' => 'Candle (Ø 7 cm)', 'quantity' => 1, 'net_cents' => 413, 'category' => 'S', 'rate' => 21 ),
			array( 'name' => 'Wick trimmer', 'quantity' => 1, 'net_cents' => 413, 'category' => 'S', 'rate' => 21 ),
			array( 'name' => 'Matches', 'quantity' => 1, 'net_cents' => 413, 'category' => 'S', 'rate' => 21 ),
		),
		// Per line: 0.87 tax each, 5.00 gross each, 15.00 paid. Per rate: 12.39 x 21% = 2.60, so 14.99.
		'expected_total_cents' => 1500,
	);

	// Credit note for the first Belgian invoice (Pro issues these from refunds).
	$f['be-credit-note'] = array(
		'type'            => '381',
		'number'          => 'CN-2026-00003',
		'issue_date'      => '2026-12-12',
		'currency'        => 'EUR',
		'buyer_reference' => 'PO-7781',
		'payment_terms'   => 'Refunded to the original payment method.',
		'preceding'       => array( 'number' => 'INV-2026-00017', 'date' => '2026-12-11' ),
		'seller'          => $be_seller,
		'buyer'           => $f['be-b2b-mixed-rates']['buyer'],
		'payment'         => array( 'code' => '58', 'iban' => 'BE71096123456769', 'bic' => 'GKCCBEBB' ),
		'lines'           => array(
			array( 'name' => 'Oak table lamp (returned)', 'sku' => 'LMP-OAK', 'quantity' => 1, 'net_cents' => 7995, 'category' => 'S', 'rate' => 21 ),
		),
	);

	return $f;
}
