<?php
/**
 * Uninstall: remove settings only when the shop asked for it. Invoice data on orders is always
 * kept, because invoices must be kept for years.
 *
 * @package Paperwing
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$paperwing_settings = get_option( 'paperwing_settings', array() );
if ( is_array( $paperwing_settings ) && isset( $paperwing_settings['delete_data'] ) && 'yes' === $paperwing_settings['delete_data'] ) {
	delete_option( 'paperwing_settings' );
}
wp_clear_scheduled_hook( 'paperwing_cleanup_tmp' );
