<?php
/**
 * Writes every fixture in every format into a folder, for the official validators.
 * Usage: php bin/make-samples.php <out-dir>
 *
 * @package Paperwing
 */

require dirname( __DIR__ ) . '/tests/bootstrap.php';

$out = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : 'samples';
foreach ( array( 'peppol', 'xrechnung-ubl', 'xrechnung-cii', 'facturx' ) as $d ) {
	if ( ! is_dir( "$out/$d" ) ) {
		mkdir( "$out/$d", 0777, true );
	}
}
foreach ( paperwing_fixtures() as $name => $raw ) {
	$m = \Paperwing\Model::finalize( $raw );
	// Peppol only carries documents between participants: both ends need a Peppol ID.
	if ( \Paperwing\Endpoint::is_peppol( $m['buyer']['endpoint_scheme'] ) && \Paperwing\Endpoint::is_peppol( $m['seller']['endpoint_scheme'] ) ) {
		file_put_contents( "$out/peppol/$name.xml", \Paperwing\Ubl::write( $m, 'peppol' ) );
	}
	if ( 'DE' === $m['seller']['address']['country'] ) {
		file_put_contents( "$out/xrechnung-ubl/$name.xml", \Paperwing\Ubl::write( $m, 'xrechnung' ) );
		file_put_contents( "$out/xrechnung-cii/$name.xml", \Paperwing\Cii::write( $m, 'xrechnung' ) );
	}
	if ( class_exists( '\Paperwing\Invoice_Pdf' ) ) {
		file_put_contents( "$out/facturx/$name.pdf", \Paperwing\Invoice_Pdf::render( $m ) );
	} else {
		file_put_contents( "$out/facturx/$name.xml", \Paperwing\Cii::write( $m, 'facturx' ) );
	}
}
echo "samples written to $out\n";
