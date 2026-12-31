<?php
/**
 * Removes the plugin settings (with the connection state and the review invitation state) when the plugin is deleted. Orders and their notes stay untouched.
 *
 * @package Blokbay_Crypto_Gateway
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	$blokbay_wc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $blokbay_wc_site_ids as $blokbay_wc_site_id ) {
		foreach ( array( 'woocommerce_blokbay_settings', 'blokbay_wc_activated', 'blokbay_wc_paid_count', 'blokbay_wc_demo', 'blokbay_wc_connected', 'blokbay_wc_webhook_ok', 'blokbay_wc_coins', '_transient_blokbay_wc_connect_status', '_transient_timeout_blokbay_wc_connect_status', '_transient_blokbay_wc_account', '_transient_timeout_blokbay_wc_account' ) as $blokbay_wc_option ) {
			delete_blog_option( (int) $blokbay_wc_site_id, $blokbay_wc_option );
		}
	}
} else {
	foreach ( array( 'woocommerce_blokbay_settings', 'blokbay_wc_activated', 'blokbay_wc_paid_count', 'blokbay_wc_demo', 'blokbay_wc_connected', 'blokbay_wc_webhook_ok', 'blokbay_wc_coins', '_transient_blokbay_wc_connect_status', '_transient_timeout_blokbay_wc_connect_status', '_transient_blokbay_wc_account', '_transient_timeout_blokbay_wc_account' ) as $blokbay_wc_option ) {
		delete_option( $blokbay_wc_option );
	}
}
delete_metadata( 'user', 0, 'blokbay_wc_review_dismissed', '', true );
delete_metadata( 'user', 0, 'blokbay_wc_setup_dismissed', '', true );

require_once __DIR__ . '/includes/class-blokbay-wc-chat.php';
Blokbay_WC_Chat::uninstall( WP_UNINSTALL_PLUGIN );
