<?php
/**
 * Plugin Name:          Blokbay – Decentralized Crypto Payment Gateway (USDT, USDC)
 * Plugin URI:           https://blokbay.com/crypto-payment-gateway
 * Description:          Decentralized Crypto Payment Gateway. Accept USDT, USDC, ETH, Bitcoin and SOL. Funds go from the buyer directly to your wallet. 1% per payment, no monthly fee.
 * Version:              1.5.0
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Blokbay
 * Author URI:           https://blokbay.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          blokbay-crypto-gateway
 * Domain Path:          /languages
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package Blokbay_Crypto_Gateway
 */

defined( 'ABSPATH' ) || exit;

define( 'BLOKBAY_WC_VERSION', '1.5.0' );
define( 'BLOKBAY_WC_FILE', __FILE__ );

/**
 * Declares compatibility with High-Performance Order Storage and with the Cart and Checkout blocks.
 */
function blokbay_wc_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'blokbay_wc_declare_compatibility' );

/**
 * Remembers when the plugin was first activated (used only to delay the review invitation).
 */
function blokbay_wc_activate() {
	add_option( 'blokbay_wc_activated', time(), '', false );
}
register_activation_hook( __FILE__, 'blokbay_wc_activate' );

/**
 * Loads the gateway once WooCommerce is available.
 */
function blokbay_wc_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-blokbay-api.php';
	require_once __DIR__ . '/includes/class-blokbay-wc-gateway.php';
	require_once __DIR__ . '/includes/class-blokbay-wc-connect.php';
	add_filter( 'woocommerce_payment_gateways', 'blokbay_wc_add_gateway' );
	require_once __DIR__ . '/includes/class-blokbay-wc-chat.php';
	Blokbay_WC_Chat::init( __FILE__, BLOKBAY_WC_VERSION );
	if ( is_admin() ) {
		require_once __DIR__ . '/includes/class-blokbay-wc-admin.php';
		require_once __DIR__ . '/includes/class-blokbay-wc-setup.php';
		Blokbay_WC_Admin::init();
		Blokbay_WC_Connect::init();
		Blokbay_WC_Setup::init();
		add_action( 'woocommerce_settings_checkout', 'blokbay_wc_chat_row', 20 );
	}
}
add_action( 'plugins_loaded', 'blokbay_wc_init' );

/**
 * One line under the settings of the payment method, with the link to the settings of the optional chat button.
 */
function blokbay_wc_chat_row() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current screen.
	$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( 'blokbay' !== $section || ! current_user_can( Blokbay_WC_Chat::CAPABILITY ) ) {
		return;
	}
	echo '<p id="blokbay-chat-row"><strong>' . esc_html__( 'Chat button', 'blokbay-crypto-gateway' ) . ':</strong> ' . esc_html__( 'Give your customers a private way to write to you. It is optional and off until you turn it on.', 'blokbay-crypto-gateway' ) . ' <a href="' . esc_url( Blokbay_WC_Chat::settings_url() ) . '">' . esc_html__( 'Set up the chat button', 'blokbay-crypto-gateway' ) . '</a></p>';
}

/**
 * Adds the gateway to the WooCommerce list.
 *
 * @param array $methods Gateway class names.
 * @return array
 */
function blokbay_wc_add_gateway( $methods ) {
	$methods[] = 'Blokbay_WC_Gateway';
	return $methods;
}

/**
 * Registers the payment method for the checkout block.
 */
function blokbay_wc_blocks_init() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-blokbay-wc-blocks.php';
	add_action( 'woocommerce_blocks_payment_method_type_registration', 'blokbay_wc_register_block_method' );
}
add_action( 'woocommerce_blocks_loaded', 'blokbay_wc_blocks_init' );

/**
 * Registers the block integration.
 *
 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Payment method registry.
 */
function blokbay_wc_register_block_method( $registry ) {
	$registry->register( new Blokbay_WC_Blocks() );
}

/**
 * Adds a "Settings" link on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function blokbay_wc_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay' ) ) . '">' . esc_html__( 'Settings', 'blokbay-crypto-gateway' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'blokbay_wc_action_links' );
