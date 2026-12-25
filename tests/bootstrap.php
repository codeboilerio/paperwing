<?php
/**
 * Test bootstrap: loads the pure classes (model, writers, PDF) with the few WordPress functions they use stubbed.
 *
 * @package Paperwing
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'PAPERWING_DIR' ) ) {
	define( 'PAPERWING_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! function_exists( '__' ) ) {
	function __( $text ) { return $text; }
	function esc_html__( $text ) { return $text; }
	function wp_list_pluck( $list, $field ) { return array_map( function ( $r ) use ( $field ) { return $r[ $field ]; }, $list ); }
	function apply_filters( $hook, $value ) { return $value; }
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key ) { return 'date_format' === $key ? 'F j, Y' : ''; }
}
if ( ! function_exists( 'date_i18n' ) ) {
	function date_i18n( $format, $ts ) { return gmdate( $format, $ts ); }
}

require_once PAPERWING_DIR . 'includes/class-admin-ui.php';
require_once PAPERWING_DIR . 'includes/class-model.php';
require_once PAPERWING_DIR . 'includes/class-xml.php';
require_once PAPERWING_DIR . 'includes/class-ubl.php';
require_once PAPERWING_DIR . 'includes/class-endpoint.php';
require_once PAPERWING_DIR . 'includes/class-cii.php';
foreach ( array( 'class-font.php', 'class-pdf.php', 'class-invoice-pdf.php' ) as $f ) {
	if ( file_exists( PAPERWING_DIR . 'includes/' . $f ) ) {
		require_once PAPERWING_DIR . 'includes/' . $f;
	}
}
require_once __DIR__ . '/fixtures.php';
