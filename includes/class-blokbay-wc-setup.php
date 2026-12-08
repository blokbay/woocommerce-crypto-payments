<?php
/**
 * Admin only: one dismissible notice after activation that says what to do next and opens the settings of the payment method.
 *
 * It is shown only to users who can manage WooCommerce, only on the Dashboard, the Plugins screen and the WooCommerce screens
 * (not on the settings page of the method itself), and only while the store is not connected. It disappears for good once the
 * store is connected or once the user dismisses it. It makes no remote call.
 *
 * @package Blokbay_Crypto_Gateway
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Setup notice.
 */
final class Blokbay_WC_Setup {
	const DISMISSED_META = 'blokbay_wc_setup_dismissed';
	const NONCE          = 'blokbay_wc_setup';
	const CAPABILITY     = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_blokbay_wc_setup_dismiss', array( __CLASS__, 'handle_link' ) );
		add_action( 'wp_ajax_blokbay_wc_setup_dismiss', array( __CLASS__, 'handle_ajax' ) );
	}

	/**
	 * True when the store has an API secret key (connected with one click, with "just a wallet" or by hand).
	 *
	 * @return bool
	 */
	public static function connected() {
		$settings = get_option( 'woocommerce_blokbay_settings', array() );
		return is_array( $settings ) && ! empty( $settings['secret_key'] ) && is_scalar( $settings['secret_key'] ) && '' !== (string) $settings['secret_key'];
	}

	/**
	 * True when the notice can be shown to the current user on the current screen.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( self::CAPABILITY ) || get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) || self::connected() ) {
			return false;
		}
		if ( 'yes' === get_option( Blokbay_WC_Gateway::DEMO_OPTION ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( ! in_array( $id, array( 'dashboard', 'plugins' ), true ) && false === strpos( $id, 'woocommerce' ) && false === strpos( $id, 'shop_order' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current screen.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		return 'blokbay' !== $section;
	}

	/**
	 * The notice.
	 */
	public static function notice() {
		if ( ! self::should_show() ) {
			return;
		}
		$nonce   = wp_create_nonce( self::NONCE );
		$dismiss = add_query_arg(
			array(
				'action'   => 'blokbay_wc_setup_dismiss',
				'_wpnonce' => $nonce,
			),
			admin_url( 'admin-post.php' )
		);
		echo '<div class="notice notice-info is-dismissible" id="blokbay-setup-notice" data-nonce="' . esc_attr( $nonce ) . '">';
		echo '<p><strong>' . esc_html__( 'Blokbay is active: one step left to accept crypto payments.', 'blokbay-crypto-gateway' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Enter the wallet address where you want to be paid and your email, or connect your Blokbay account. Until then the crypto payment method stays hidden at checkout.', 'blokbay-crypto-gateway' ) . '</p>';
		echo '<p><a class="button button-primary" id="blokbay-setup-button" href="' . esc_url( Blokbay_WC_Connect::settings_url() ) . '">' . esc_html__( 'Set up crypto payments', 'blokbay-crypto-gateway' ) . '</a> ';
		echo '<a class="button" id="blokbay-setup-dismiss" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'blokbay-crypto-gateway' ) . '</a></p>';
		echo '</div>';
		$script = "( function () { var n = document.getElementById( 'blokbay-setup-notice' ); if ( ! n ) { return; } n.addEventListener( 'click', function ( e ) { if ( ! e.target.classList.contains( 'notice-dismiss' ) ) { return; } var b = new FormData(); b.append( 'action', 'blokbay_wc_setup_dismiss' ); b.append( '_wpnonce', n.getAttribute( 'data-nonce' ) ); if ( window.fetch ) { window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: b } ); } } ); } )();";
		wp_register_script( 'blokbay-wc-setup', false, array(), BLOKBAY_WC_VERSION, true );
		wp_enqueue_script( 'blokbay-wc-setup' );
		wp_add_inline_script( 'blokbay-wc-setup', $script );
	}

	/**
	 * Saves the dismissal for the current user.
	 */
	private static function dismiss() {
		update_user_meta( get_current_user_id(), self::DISMISSED_META, time() );
	}

	/**
	 * "Dismiss" button (works without JavaScript).
	 */
	public static function handle_link() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'blokbay-crypto-gateway' ), 403 );
		}
		check_admin_referer( self::NONCE );
		self::dismiss();
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * The X button of the notice (JavaScript).
	 */
	public static function handle_ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		self::dismiss();
		wp_send_json_success();
	}
}
