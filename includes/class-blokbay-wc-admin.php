<?php
/**
 * Admin only: a single, dismissible invitation to review the plugin on WordPress.org.
 *
 * It is shown only to administrators, only after at least 3 payments completed through Blokbay and 7 days after activation,
 * only on the Dashboard, the Plugins screen and the WooCommerce screens. Once dismissed (or once the review link is used)
 * it never comes back for that user. No incentive is offered.
 *
 * @package Blokbay_Crypto_Gateway
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Review invitation.
 */
final class Blokbay_WC_Admin {
	const ACTIVATED_OPTION = 'blokbay_wc_activated';
	const DISMISSED_META   = 'blokbay_wc_review_dismissed';
	const MIN_PAYMENTS     = 3;
	const MIN_DAYS         = 7;
	const REVIEW_URL       = 'https://wordpress.org/support/plugin/blokbay-crypto-gateway/reviews/#new-post';
	const NONCE            = 'blokbay_wc_review';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'remember_activation' ) );
		add_action( 'admin_notices', array( __CLASS__, 'review_notice' ) );
		add_action( 'admin_post_blokbay_wc_review', array( __CLASS__, 'handle_link' ) );
		add_action( 'wp_ajax_blokbay_wc_review_dismiss', array( __CLASS__, 'handle_ajax' ) );
	}

	/**
	 * Sites that updated from a version without the activation date: the 7 days start now.
	 */
	public static function remember_activation() {
		if ( false === get_option( self::ACTIVATED_OPTION ) ) {
			add_option( self::ACTIVATED_OPTION, time(), '', false );
		}
	}

	/**
	 * Number of payments completed through Blokbay. Sites that updated from a version without the counter start from the
	 * orders already paid with this method (at most MIN_PAYMENTS are counted).
	 *
	 * @return int
	 */
	public static function paid_count() {
		$count = get_option( Blokbay_WC_Gateway::PAID_COUNT_OPTION );
		if ( false === $count && function_exists( 'wc_get_orders' ) ) {
			$ids   = wc_get_orders(
				array(
					'payment_method' => 'blokbay',
					'status'         => array( 'wc-processing', 'wc-completed' ),
					'limit'          => self::MIN_PAYMENTS,
					'return'         => 'ids',
				)
			);
			$count = is_array( $ids ) ? count( $ids ) : 0;
			add_option( Blokbay_WC_Gateway::PAID_COUNT_OPTION, $count, '', false );
		}
		return (int) $count;
	}

	/**
	 * True when the invitation can be shown to the current user on the current screen.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( ! in_array( $id, array( 'dashboard', 'plugins' ), true ) && false === strpos( $id, 'woocommerce' ) && false === strpos( $id, 'shop_order' ) ) {
			return false;
		}
		$activated = (int) get_option( self::ACTIVATED_OPTION, time() );
		return ( time() - $activated ) >= self::MIN_DAYS * DAY_IN_SECONDS && self::paid_count() >= self::MIN_PAYMENTS;
	}

	/**
	 * The invitation.
	 */
	public static function review_notice() {
		if ( ! self::should_show() ) {
			return;
		}
		$nonce   = wp_create_nonce( self::NONCE );
		$review  = add_query_arg(
			array(
				'action'   => 'blokbay_wc_review',
				'do'       => 'review',
				'_wpnonce' => $nonce,
			),
			admin_url( 'admin-post.php' )
		);
		$dismiss = add_query_arg(
			array(
				'action'   => 'blokbay_wc_review',
				'do'       => 'dismiss',
				'_wpnonce' => $nonce,
			),
			admin_url( 'admin-post.php' )
		);
		echo '<div class="notice notice-info is-dismissible" id="blokbay-review-notice" data-nonce="' . esc_attr( $nonce ) . '">';
		echo '<p>' . esc_html__( 'Your store has received its first crypto payments with Blokbay. If the plugin is useful to you, a short review on WordPress.org helps other store owners find it.', 'blokbay-crypto-gateway' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $review ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a review', 'blokbay-crypto-gateway' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Do not show again', 'blokbay-crypto-gateway' ) . '</a></p>';
		echo '</div>';
		$script = "( function () { var n = document.getElementById( 'blokbay-review-notice' ); if ( ! n ) { return; } n.addEventListener( 'click', function ( e ) { if ( ! e.target.classList.contains( 'notice-dismiss' ) && ! ( e.target.closest && e.target.closest( '.button-primary' ) ) ) { return; } var b = new FormData(); b.append( 'action', 'blokbay_wc_review_dismiss' ); b.append( '_wpnonce', n.getAttribute( 'data-nonce' ) ); if ( window.fetch ) { window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: b } ); } if ( e.target.closest && e.target.closest( '.button-primary' ) ) { n.style.display = 'none'; } } ); } )();";
		wp_register_script( 'blokbay-wc-review', false, array(), BLOKBAY_WC_VERSION, true );
		wp_enqueue_script( 'blokbay-wc-review' );
		wp_add_inline_script( 'blokbay-wc-review', $script );
	}

	/**
	 * Saves the dismissal for the current user.
	 */
	private static function dismiss() {
		update_user_meta( get_current_user_id(), self::DISMISSED_META, time() );
	}

	/**
	 * Links of the invitation (they work without JavaScript too).
	 */
	public static function handle_link() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'blokbay-crypto-gateway' ), 403 );
		}
		check_admin_referer( self::NONCE );
		self::dismiss();
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( 'review' === $do ) {
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_wordpress_org' ) );
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * The X button of the notice and the review button (JavaScript).
	 */
	public static function handle_ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		self::dismiss();
		wp_send_json_success();
	}

	/**
	 * Allows the redirect to the review form on WordPress.org.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_wordpress_org( $hosts ) {
		$hosts[] = 'wordpress.org';
		return $hosts;
	}
}
