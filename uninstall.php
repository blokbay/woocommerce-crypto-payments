<?php
/**
 * Removes the plugin settings (and the review invitation state) when the plugin is deleted. Orders and their notes stay untouched.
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
		foreach ( array( 'woocommerce_blokbay_settings', 'blokbay_wc_activated', 'blokbay_wc_paid_count', 'blokbay_wc_demo' ) as $blokbay_wc_option ) {
			delete_blog_option( (int) $blokbay_wc_site_id, $blokbay_wc_option );
		}
	}
} else {
	foreach ( array( 'woocommerce_blokbay_settings', 'blokbay_wc_activated', 'blokbay_wc_paid_count', 'blokbay_wc_demo' ) as $blokbay_wc_option ) {
		delete_option( $blokbay_wc_option );
	}
}
delete_metadata( 'user', 0, 'blokbay_wc_review_dismissed', '', true );
