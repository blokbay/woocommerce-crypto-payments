<?php
/**
 * Admin only: connects the store to Blokbay without copying keys.
 *
 * Two ways, both started by an administrator from the plugin settings:
 * - "Connect with Blokbay": the administrator is sent to blokbay.com with a random state and a PKCE code challenge, signs in,
 *   confirms the wallet and comes back with a one-time code. The plugin exchanges the code from the server
 *   (POST /api/v1/connect/token with the code verifier) and saves the keys it receives. No key ever travels in a URL.
 * - "Just a wallet": the plugin sends the store address, an email and a wallet address (POST /api/v1/connect/express). Blokbay
 *   creates a new account for that email and answers with the keys.
 *
 * No request leaves the store when the settings page is opened (WordPress.org guideline 7): Blokbay is contacted only after an
 * action of the administrator, that is "Connect with Blokbay" (GET /api/v1/connect/status, then the redirect), "Activate" of
 * "Just a wallet", or "Check connection" (GET /api/v1/connect/status and GET /api/v1/account with the secret key: yes/no flags and
 * dates only). The answers are cached and the settings page only reads the cache. The buttons are hidden only when the last answer
 * of Blokbay said that the one-click connection is off; then the settings page shows the manual key fields, as before.
 *
 * @package Blokbay_Crypto_Gateway
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-click connection.
 */
final class Blokbay_WC_Connect {
	const NONCE             = 'blokbay_wc_connect';
	const STATUS_TRANSIENT  = 'blokbay_wc_connect_status';
	const STATE_TRANSIENT   = 'blokbay_wc_connect_state_';
	const CONNECTED_OPTION  = 'blokbay_wc_connected';
	const WEBHOOK_OK_OPTION = 'blokbay_wc_webhook_ok'; // Same option as Blokbay_WC_Gateway::WEBHOOK_OK_OPTION.
	const SETTINGS_OPTION   = 'woocommerce_blokbay_settings';
	const CAPABILITY        = 'manage_woocommerce';
	const ACCOUNT_TRANSIENT = 'blokbay_wc_account';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_blokbay_wc_connect_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_blokbay_wc_connect', array( __CLASS__, 'finish' ) );
		add_action( 'admin_post_blokbay_wc_express', array( __CLASS__, 'express' ) );
		add_action( 'admin_post_blokbay_wc_check', array( __CLASS__, 'check' ) );
		add_action( 'admin_post_blokbay_wc_test_order', array( __CLASS__, 'test_order' ) );
	}

	/**
	 * Address on blokbay.com (or the API address of the settings) for a link that the administrator clicks. It carries where it
	 * comes from: ref=plugin-woocommerce, the plugin version and the screen (declared in the readme, "External services"). These
	 * parameters are added only to links opened by a click: the plugin never calls blokbay.com by itself.
	 *
	 * @param string $path Path that starts with a slash, optionally with a #fragment.
	 * @param string $from Screen of the link: settings, status, local, connected.
	 * @return string
	 */
	public static function link( $path, $from = 'settings' ) {
		return add_query_arg(
			array(
				'ref'  => 'plugin-woocommerce',
				'v'    => BLOKBAY_WC_VERSION,
				'from' => sanitize_key( $from ),
			),
			self::base_url() . $path
		);
	}

	/**
	 * Why this store cannot use the one-click connection: Blokbay must reach the store on a public https address to confirm
	 * the connection and to send payment notifications. Local, private and non-https addresses (localhost, .local, .test, IP
	 * addresses, http) cannot be reached. Only reads home_url(): no remote call. When the API address of the settings is itself
	 * a local test server (development), nothing is blocked.
	 *
	 * @param string|null $url Store address (default: home_url()).
	 * @return string Empty string for a public https store, otherwise "http", "ip" or "local".
	 */
	public static function local_site( $url = null ) {
		$url = null === $url ? home_url() : (string) $url;
		$api = strtolower( (string) wp_parse_url( self::base_url(), PHP_URL_HOST ) );
		if ( in_array( $api, array( 'localhost', '127.0.0.1' ), true ) ) {
			$reason = '';
		} else {
			$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
			$host   = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
			$reason = '';
			if ( '' === $host || 'localhost' === $host || ( false === strpos( $host, '.' ) && false === strpos( $host, ':' ) ) ) {
				$reason = 'local';
			} elseif ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
				$reason = 'ip';
			} elseif ( preg_match( '/\.(localhost|local|test|example|invalid|internal|lan|home|corp|arpa)$/', $host ) ) {
				$reason = 'local';
			} elseif ( 'https' !== $scheme ) {
				$reason = 'http';
			}
		}
		/**
		 * Filters the result of the local address check ("" means a public https store).
		 *
		 * @param string $reason Empty, "http", "ip" or "local".
		 * @param string $url    Store address.
		 */
		return (string) apply_filters( 'blokbay_wc_local_site', $reason, $url );
	}

	/**
	 * Address of "Create a test order" (nonce protected).
	 *
	 * @return string
	 */
	public static function test_order_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blokbay_wc_test_order' ), self::NONCE );
	}

	/**
	 * Amount of the test order in the store currency: a round amount worth at least 1 USD (the minimum of a Blokbay payment).
	 *
	 * @param string $currency Store currency.
	 * @return string
	 */
	public static function test_amount( $currency ) {
		$amounts = array(
			'USD' => '1.00',
			'EUR' => '1.00',
			'GBP' => '1.00',
			'CHF' => '1.00',
			'CAD' => '1.50',
			'AUD' => '1.60',
			'SGD' => '1.40',
			'HKD' => '8.00',
			'AED' => '4.00',
			'JPY' => '170',
		);
		$code    = strtoupper( (string) $currency );
		return isset( $amounts[ $code ] ) ? $amounts[ $code ] : '1.00';
	}

	/**
	 * "Create a test order": creates a WooCommerce order of about 1 USD with this payment method, creates its Blokbay payment
	 * (POST /api/v1/payments, like a checkout) and opens the Blokbay payment page. It is a real payment: the administrator pays it
	 * from a wallet and the order is marked as paid by the usual signed notification. Nothing is simulated.
	 */
	public static function test_order() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$gateway  = isset( $gateways['blokbay'] ) ? $gateways['blokbay'] : null;
		$currency = get_woocommerce_currency();
		if ( ! $gateway instanceof Blokbay_WC_Gateway || '' === (string) $gateway->get_option( 'secret_key' ) || ! Blokbay_API::supported( $currency ) ) {
			self::back( 'test_failed' );
		}
		$user  = wp_get_current_user();
		$order = wc_create_order(
			array(
				'customer_id' => get_current_user_id(),
				'created_via' => 'blokbay-test',
			)
		);
		if ( is_wp_error( $order ) || ! $order ) {
			self::back( 'test_failed' );
		}
		$amount = self::test_amount( $currency );
		$fee    = new WC_Order_Item_Fee();
		$fee->set_name( __( 'Blokbay test payment', 'blokbay-crypto-gateway' ) );
		$fee->set_amount( $amount );
		$fee->set_total( $amount );
		$fee->set_tax_status( 'none' );
		$order->add_item( $fee );
		$order->set_currency( $currency );
		$order->set_billing_email( $user && $user->exists() ? (string) $user->user_email : (string) get_option( 'admin_email' ) );
		$order->set_payment_method( $gateway );
		$order->update_meta_data( Blokbay_WC_Gateway::TEST_ORDER_META, 1 );
		$order->calculate_totals( false );
		$order->add_order_note( __( 'Test order created from the Blokbay settings: a real crypto payment of about 1 USD to your own wallet.', 'blokbay-crypto-gateway' ) );
		$order->save();
		$url = $gateway->start_payment( $order );
		if ( '' === $url ) {
			$order->update_status( 'cancelled', __( 'Blokbay: the test payment could not be created.', 'blokbay-crypto-gateway' ) );
			self::back( 'test_failed' );
		}
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_blokbay_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Saved gateway settings.
	 *
	 * @return array
	 */
	private static function settings() {
		$settings = get_option( self::SETTINGS_OPTION, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * API address from the settings: https only (http for a local test server), default https://blokbay.com.
	 *
	 * @return string
	 */
	public static function base_url() {
		$settings = self::settings();
		$url      = isset( $settings['base_url'] ) ? esc_url_raw( (string) $settings['base_url'], array( 'https', 'http' ) ) : '';
		$scheme   = $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
		$host     = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		$local    = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $url || ! $host || ( 'https' !== $scheme && ! $local ) ) {
			return Blokbay_API::DEFAULT_BASE;
		}
		return untrailingslashit( $url );
	}

	/**
	 * Address of the plugin settings page.
	 *
	 * @param string $result Optional result code shown as a notice.
	 * @return string
	 */
	public static function settings_url( $result = '' ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay' );
		return $result ? add_query_arg( 'blokbay_connect', $result, $url ) : $url;
	}

	/**
	 * Address that starts "Connect with Blokbay" (nonce protected).
	 *
	 * @return string
	 */
	public static function start_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blokbay_wc_connect_start' ), self::NONCE );
	}

	/**
	 * Address of "Check connection" (nonce protected).
	 *
	 * @return string
	 */
	public static function check_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blokbay_wc_check' ), self::NONCE );
	}

	/**
	 * Last known answer of Blokbay about the one-click connection. It only reads the cache: no remote call. Before the first
	 * answer the buttons are shown (Blokbay is asked when the administrator presses one of them).
	 *
	 * @return array{connect: bool, express: bool}
	 */
	public static function status() {
		$base   = self::base_url();
		$cached = get_transient( self::STATUS_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['base'], $cached['connect'], $cached['express'] ) && $cached['base'] === $base ) {
			return $cached;
		}
		return array(
			'base'    => $base,
			'connect' => true,
			'express' => true,
		);
	}

	/**
	 * Asks Blokbay whether the one-click connection is on. Called only after an action of the administrator (a button), never
	 * when a page is opened. No store data is sent. The answer is cached (6 hours when on, 15 minutes when off or unreachable).
	 *
	 * @return array{connect: bool, express: bool}
	 */
	private static function fetch_status() {
		$base   = self::base_url();
		$status = array(
			'base'    => $base,
			'connect' => false,
			'express' => false,
		);
		$res    = wp_remote_get(
			$base . '/api/v1/connect/status',
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $json ) ) {
				$status['connect'] = ! empty( $json['connect'] );
				$status['express'] = ! empty( $json['express'] );
			}
		}
		set_transient( self::STATUS_TRANSIENT, $status, $status['connect'] ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
		return $status;
	}

	/**
	 * Only administrators of the store can connect it.
	 */
	private static function require_capability() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'blokbay-crypto-gateway' ), 403 );
		}
	}

	/**
	 * Redirect to the settings page with a result code.
	 *
	 * @param string $result Result code.
	 */
	private static function back( $result ) {
		wp_safe_redirect( self::settings_url( $result ) );
		exit;
	}

	/**
	 * Lets wp_safe_redirect() go to the Blokbay host of the settings.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_blokbay_host( $hosts ) {
		$host = wp_parse_url( self::base_url(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Step 1 of "Connect with Blokbay": creates the state and the code verifier, keeps them for 30 minutes for this
	 * administrator and sends the browser to blokbay.com/connect.
	 */
	public static function start() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		$on = self::fetch_status();
		if ( empty( $on['connect'] ) ) {
			self::back( 'failed' );
		}
		$base     = self::base_url();
		$state    = wp_generate_password( 40, false );
		$verifier = wp_generate_password( 64, false );
		set_transient(
			self::STATE_TRANSIENT . get_current_user_id(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
				'base'     => $base,
			),
			30 * MINUTE_IN_SECONDS
		);
		$query = array(
			'site'           => untrailingslashit( home_url() ),
			'return'         => admin_url( 'admin-post.php?action=blokbay_wc_connect' ),
			'webhook'        => Blokbay_WC_Gateway::webhook_url(),
			'platform'       => 'woocommerce',
			'state'          => $state,
			'code_challenge' => hash( 'sha256', $verifier ),
			'lang'           => substr( (string) get_user_locale(), 0, 2 ),
			'ref'            => 'plugin-woocommerce',
			'v'              => BLOKBAY_WC_VERSION,
		);
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_blokbay_host' ) );
		wp_safe_redirect( $base . '/connect?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
		exit;
	}

	/**
	 * Step 2 of "Connect with Blokbay": the administrator comes back from blokbay.com with ?code=...&state=... The state
	 * saved in step 1 is the proof that this browser started the connection (it plays the role of a nonce: the request
	 * arrives from another site, so a WordPress nonce cannot travel with it). The code is exchanged from the server.
	 */
	public static function finish() {
		self::require_capability();
		$key   = self::STATE_TRANSIENT . get_current_user_id();
		$saved = get_transient( $key );
		delete_transient( $key );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random state checked below with hash_equals() is the nonce of this request.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! is_array( $saved ) || empty( $saved['state'] ) || empty( $saved['verifier'] ) || '' === $state || ! hash_equals( (string) $saved['state'], $state ) ) {
			self::back( 'state' );
		}
		if ( '' !== $error ) {
			self::back( 'cancelled' );
		}
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $code ) ) {
			self::back( 'failed' );
		}
		$base = isset( $saved['base'] ) && self::base_url() === $saved['base'] ? $saved['base'] : self::base_url();
		$res  = self::post(
			$base . '/api/v1/connect/token',
			array(
				'code'          => $code,
				'code_verifier' => (string) $saved['verifier'],
			)
		);
		if ( ! self::save_keys( $res, 'connect' ) ) {
			self::back( 'failed' );
		}
		self::refresh();
		self::back( 'connected' );
	}

	/**
	 * "Just a wallet": sends the store address, the email and the wallet address, and saves the keys of the new account.
	 */
	public static function express() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		$wallet = isset( $_POST['blokbay_wallet'] ) ? sanitize_text_field( wp_unslash( $_POST['blokbay_wallet'] ) ) : '';
		$email  = isset( $_POST['blokbay_email'] ) ? sanitize_email( wp_unslash( $_POST['blokbay_email'] ) ) : '';
		if ( ! preg_match( '/^0x[0-9a-fA-F]{40}$/', $wallet ) ) {
			self::back( 'wallet' );
		}
		if ( ! is_email( $email ) ) {
			self::back( 'email' );
		}
		$res = self::post(
			self::base_url() . '/api/v1/connect/express',
			array(
				'site'     => untrailingslashit( home_url() ),
				'email'    => $email,
				'wallet'   => $wallet,
				'platform' => 'woocommerce',
				'webhook'  => Blokbay_WC_Gateway::webhook_url(),
				'lang'     => substr( (string) get_user_locale(), 0, 2 ),
			)
		);
		if ( self::save_keys( $res, 'express' ) ) {
			self::refresh();
			self::back( 'activated' );
		}
		$error = isset( $res['error'] ) && is_string( $res['error'] ) ? sanitize_key( $res['error'] ) : '';
		self::back( in_array( $error, array( 'account_exists', 'rate_limited', 'wallet', 'email', 'site' ), true ) ? $error : 'failed' );
	}

	/**
	 * "Check connection": asks Blokbay, with the saved secret key, for the status of the account, then goes back to the settings.
	 */
	public static function check() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		self::refresh();
		self::back( 'checked' );
	}

	/**
	 * Reads from Blokbay the one-click status and, when a secret key is saved, the account (GET /api/v1/account), and caches
	 * both for the settings page. Called only after an action of the administrator.
	 */
	private static function refresh() {
		self::fetch_status();
		$settings = self::settings();
		$secret   = isset( $settings['secret_key'] ) && is_scalar( $settings['secret_key'] ) ? (string) $settings['secret_key'] : '';
		if ( '' === $secret ) {
			delete_transient( self::ACCOUNT_TRANSIENT );
			return;
		}
		$api = new Blokbay_API( $secret, self::base_url() );
		$acc = $api->get_account();
		set_transient(
			self::ACCOUNT_TRANSIENT,
			array(
				'key' => hash( 'sha256', $secret ),
				'acc' => is_array( $acc ) ? $acc : array(),
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Account data of the last "Check connection" for the secret key saved now, or null when it was never checked (or the key
	 * changed since).
	 *
	 * @return array|null
	 */
	private static function cached_account() {
		$cache    = get_transient( self::ACCOUNT_TRANSIENT );
		$settings = self::settings();
		$secret   = isset( $settings['secret_key'] ) && is_scalar( $settings['secret_key'] ) ? (string) $settings['secret_key'] : '';
		if ( '' === $secret || ! is_array( $cache ) || ! isset( $cache['key'], $cache['acc'] ) || ! is_array( $cache['acc'] ) || ! hash_equals( (string) $cache['key'], hash( 'sha256', $secret ) ) ) {
			return null;
		}
		return $cache['acc'];
	}

	/**
	 * POST with a JSON body, from the server. The answer is decoded and never logged.
	 *
	 * @param string $url  Address.
	 * @param array  $body Body.
	 * @return array
	 */
	private static function post( $url, array $body ) {
		$res = wp_remote_post(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 16384,
				'headers'             => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'                => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( 'error' => 'unreachable' );
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $json ) ? $json : array( 'error' => 'bad_response' );
	}

	/**
	 * Validates the keys received from Blokbay and saves them in the gateway settings. The method is enabled.
	 *
	 * @param array  $res Answer of the API.
	 * @param string $via "connect" or "express".
	 * @return bool
	 */
	private static function save_keys( array $res, $via ) {
		$sk = isset( $res['secret_key'] ) && is_string( $res['secret_key'] ) ? $res['secret_key'] : '';
		$pk = isset( $res['public_key'] ) && is_string( $res['public_key'] ) ? $res['public_key'] : '';
		$wh = isset( $res['webhook_secret'] ) && is_string( $res['webhook_secret'] ) ? $res['webhook_secret'] : '';
		if ( ! preg_match( '/^sk_live_[0-9a-f]{48}$/', $sk ) || ! preg_match( '/^pk_live_[0-9a-f]{8,64}$/', $pk ) || ! preg_match( '/^whsec_[0-9a-f]{16,128}$/', $wh ) ) {
			return false;
		}
		$settings                   = self::settings();
		$settings['secret_key']     = $sk;
		$settings['public_key']     = $pk;
		$settings['webhook_secret'] = $wh;
		$settings['enabled']        = 'yes';
		update_option( self::SETTINGS_OPTION, $settings );
		$email = isset( $res['account']['email'] ) && is_string( $res['account']['email'] ) ? sanitize_email( $res['account']['email'] ) : '';
		update_option(
			self::CONNECTED_OPTION,
			array(
				'email' => $email,
				'via'   => 'express' === $via ? 'express' : 'connect',
				'time'  => time(),
			),
			false
		);
		delete_option( self::WEBHOOK_OK_OPTION );
		delete_transient( self::ACCOUNT_TRANSIENT );
		return true;
	}

	/**
	 * Address on the Blokbay site of the settings (dashboard pages, guides).
	 *
	 * @param string $path Path that starts with a slash.
	 * @return string
	 */
	private static function blokbay_url( $path ) {
		return self::link( $path, 'status' );
	}

	/**
	 * One row of the status panel: green when fine, red with what to do and a link.
	 *
	 * @param string $id    Row id.
	 * @param bool   $ok    True for a green row.
	 * @param string $text  Text.
	 * @param string $label Optional link label.
	 * @param string $url   Optional link address.
	 * @return string
	 */
	private static function row( $id, $ok, $text, $label = '', $url = '' ) {
		$html  = '<li id="blokbay-status-' . esc_attr( $id ) . '" data-ok="' . ( $ok ? '1' : '0' ) . '" style="display:flex;gap:10px;align-items:flex-start;margin:0;padding:8px 0;border-top:1px solid #f0f0f1">';
		$html .= '<span aria-hidden="true" style="flex:none;width:12px;height:12px;border-radius:50%;margin-top:4px;background:' . ( $ok ? '#00a32a' : '#d63638' ) . '"></span>';
		$html .= '<span><span class="screen-reader-text">' . ( $ok ? esc_html__( 'OK:', 'blokbay-crypto-gateway' ) : esc_html__( 'To do:', 'blokbay-crypto-gateway' ) ) . ' </span>' . esc_html( $text );
		if ( $label && $url ) {
			$html .= ' <a href="' . esc_url( $url ) . '"' . ( 0 === strpos( $url, admin_url() ) ? '' : ' target="_blank" rel="noopener noreferrer"' ) . '>' . esc_html( $label ) . '</a>';
		}
		return $html . '</span></li>';
	}

	/**
	 * Status panel of the settings page: connection, wallet, payment notifications, last payment. The data come from the last
	 * "Check connection" (GET /api/v1/account, yes/no flags and dates, read with the secret key from the server; cached) and from
	 * the last signed event this store received. Opening the page makes no remote call: before the first check the panel only
	 * shows the "Check connection" button. The coins the account can receive are saved for the default checkout description.
	 *
	 * @param Blokbay_API|null $api Not used any more (kept for the callers): the panel reads the cache.
	 * @return string HTML.
	 */
	public static function status_panel( $api = null ) {
		unset( $api );
		$acc = self::cached_account();
		if ( null === $acc ) {
			return self::panel( '', false );
		}
		$code   = isset( $acc['_code'] ) ? (int) $acc['_code'] : 0;
		$status = get_transient( self::STATUS_TRANSIENT );
		$again  = is_array( $status ) && ! empty( $status['connect'] ) ? self::start_url() : self::blokbay_url( '/dashboard/gateway#keys' );
		$date   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$rows   = '';
		if ( 200 !== $code || empty( $acc['public_key'] ) ) {
			if ( 401 === $code ) {
				$rows .= self::row( 'keys', false, __( 'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.', 'blokbay-crypto-gateway' ), __( 'Connect again', 'blokbay-crypto-gateway' ), $again );
			} else {
				$rows .= self::row( 'keys', false, __( 'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.', 'blokbay-crypto-gateway' ) );
			}
			return self::panel( $rows, false );
		}
		$rows .= self::row( 'keys', true, __( 'Connected: the API keys are valid.', 'blokbay-crypto-gateway' ) );
		// Wallet and coins.
		$coins = array();
		foreach ( isset( $acc['coins'] ) && is_array( $acc['coins'] ) ? $acc['coins'] : array() as $coin ) {
			if ( is_string( $coin ) && preg_match( '/^[A-Z]{2,6}$/', $coin ) ) {
				$coins[] = $coin;
			}
		}
		update_option( Blokbay_WC_Gateway::COINS_OPTION, $coins, false );
		if ( ! empty( $acc['can_receive'] ) && $coins ) {
			/* translators: %s: list of coins, for example "USDT, USDC, ETH". */
			$rows .= self::row( 'wallet', true, sprintf( __( 'Wallet set: your customers can pay with %s.', 'blokbay-crypto-gateway' ), implode( ', ', $coins ) ) );
		} else {
			$rows .= self::row( 'wallet', false, __( 'No wallet address yet: customers cannot pay until you add the address where you want to be paid.', 'blokbay-crypto-gateway' ), __( 'Add your wallet', 'blokbay-crypto-gateway' ), self::blokbay_url( '/dashboard/settings' ) );
		}
		// Payment notifications (webhook).
		$seen    = (int) get_option( self::WEBHOOK_OK_OPTION, 0 );
		$here    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port    = wp_parse_url( home_url(), PHP_URL_PORT );
		$here    = $port ? $here . ':' . $port : $here;
		$wh_host = isset( $acc['webhook']['host'] ) && is_string( $acc['webhook']['host'] ) ? $acc['webhook']['host'] : '';
		if ( empty( $acc['webhook']['set'] ) ) {
			$rows .= self::row( 'webhook', false, __( 'Payment notifications are not set up: Blokbay does not know the address of this store, so orders are marked as paid only when the customer comes back.', 'blokbay-crypto-gateway' ), __( 'Connect again', 'blokbay-crypto-gateway' ), $again );
		} elseif ( $wh_host && strtolower( $wh_host ) !== strtolower( $here ) ) {
			/* translators: %s: host name of another site. */
			$rows .= self::row( 'webhook', false, sprintf( __( 'Payment notifications go to another site (%s), not to this store.', 'blokbay-crypto-gateway' ), $wh_host ), __( 'Connect again', 'blokbay-crypto-gateway' ), $again );
		} elseif ( $seen ) {
			/* translators: %s: date and time. */
			$rows .= self::row( 'webhook', true, sprintf( __( 'Payment notifications work: last event received on %s.', 'blokbay-crypto-gateway' ), wp_date( $date, $seen ) ) );
		} else {
			$rows .= self::row( 'webhook', false, __( 'No payment notification has reached this store yet. Send a test event from your Blokbay dashboard and reload this page.', 'blokbay-crypto-gateway' ), __( 'Send a test event', 'blokbay-crypto-gateway' ), self::blokbay_url( '/dashboard/gateway#webhook' ) );
		}
		// Last payment.
		$paid = isset( $acc['last_paid_payment'] ) && is_array( $acc['last_paid_payment'] ) ? Blokbay_WC_Gateway::clean_payment( $acc['last_paid_payment'] ) : array();
		$when = isset( $acc['last_paid_payment']['paid_at'] ) && is_string( $acc['last_paid_payment']['paid_at'] ) ? strtotime( $acc['last_paid_payment']['paid_at'] ) : 0;
		$has  = ! empty( $paid['amount'] ) && ! empty( $paid['currency'] ) && $when;
		if ( $has ) {
			/* translators: 1: amount, 2: currency, 3: date and time. */
			$rows .= self::row( 'payment', true, sprintf( __( 'Last payment received: %1$s %2$s on %3$s.', 'blokbay-crypto-gateway' ), $paid['amount'], $paid['currency'], wp_date( $date, $when ) ) );
		} else {
			$rows .= self::row( 'payment', false, __( 'No payment received yet. Create a test order and pay it: a real payment of about 1 USD that arrives in your wallet.', 'blokbay-crypto-gateway' ), __( 'Create a test order', 'blokbay-crypto-gateway' ), self::test_order_url() );
		}
		return self::panel( $rows, true );
	}

	/**
	 * Wraps the rows of the status panel, with the "Check connection" button.
	 *
	 * @param string $rows   Rows (empty before the first check).
	 * @param bool   $button Not used any more (the test order has its own box).
	 * @return string
	 */
	private static function panel( $rows, $button ) {
		unset( $button );
		$html  = '<div id="blokbay-status" style="background:#fff;border:1px solid #c3c4c7;padding:14px 20px;max-width:760px;margin:0 0 14px"><h3 style="margin:0 0 8px">' . esc_html__( 'Status', 'blokbay-crypto-gateway' ) . '</h3>';
		$html .= $rows ? '<ul style="margin:0">' . $rows . '</ul>' : '';
		$html .= '<p class="description" style="margin:8px 0 0">' . esc_html__( 'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.', 'blokbay-crypto-gateway' ) . '</p>';
		$html .= '<p style="margin:12px 0 0"><a class="button" id="blokbay-check-button" href="' . esc_url( self::check_url() ) . '">' . esc_html__( 'Check connection', 'blokbay-crypto-gateway' ) . '</a>';
		return $html . '</p></div>';
	}

	/**
	 * Box "Try it with a real test order", shown once the store is connected.
	 *
	 * @return string HTML.
	 */
	public static function test_order_box() {
		$currency = get_woocommerce_currency();
		if ( ! Blokbay_API::supported( $currency ) ) {
			return '';
		}
		$amount = self::test_amount( $currency ) . ' ' . strtoupper( $currency );
		$html   = '<div id="blokbay-test-order" style="margin:16px 0 0;padding:14px 0 0;border-top:1px solid #f0f0f1">';
		$html  .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Try it with a real test order', 'blokbay-crypto-gateway' ) . '</h3>';
		/* translators: %s: amount and currency of the test order, for example "1.00 USD". */
		$html .= '<p>' . esc_html( sprintf( __( 'Creates a WooCommerce order of %s with this payment method and opens its Blokbay payment page. Pay it from your wallet, for example with USDC on Polygon or Base, where the network cost is a few cents.', 'blokbay-crypto-gateway' ), $amount ) ) . '</p>';
		$html .= '<p class="description">' . esc_html__( 'It is a real payment, not a simulation: the amount goes to your own wallet minus the 1% fee, and the wallet that sends it pays the network cost. When the payment is confirmed, the order is marked as paid. You can delete the test order afterwards. If Test mode is on in your Blokbay dashboard, the payment page offers a simulated payment instead.', 'blokbay-crypto-gateway' ) . '</p>';
		$html .= '<p><a class="button button-primary" id="blokbay-test-order-button" href="' . esc_url( self::test_order_url() ) . '">' . esc_html__( 'Create a test order', 'blokbay-crypto-gateway' ) . '</a></p>';
		return $html . '</div>';
	}

	/**
	 * Message for a result code, with its notice class.
	 *
	 * @param string $result Result code.
	 * @return array{0: string, 1: string}|null
	 */
	public static function message( $result ) {
		$messages = array(
			'connected'      => array( 'success', __( 'Your store is connected to Blokbay. Crypto payments are enabled at checkout.', 'blokbay-crypto-gateway' ) ),
			'activated'      => array( 'success', __( 'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.', 'blokbay-crypto-gateway' ) ),
			'cancelled'      => array( 'warning', __( 'The connection was cancelled. Nothing was changed.', 'blokbay-crypto-gateway' ) ),
			'state'          => array( 'error', __( 'The connection could not be verified (it expired or was started in another browser). Click the button again.', 'blokbay-crypto-gateway' ) ),
			'failed'         => array( 'error', __( 'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.', 'blokbay-crypto-gateway' ) ),
			'account_exists' => array( 'warning', __( 'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this store to it.', 'blokbay-crypto-gateway' ) ),
			'rate_limited'   => array( 'warning', __( 'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.', 'blokbay-crypto-gateway' ) ),
			'wallet'         => array( 'error', __( 'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).', 'blokbay-crypto-gateway' ) ),
			'email'          => array( 'error', __( 'Enter a valid email address.', 'blokbay-crypto-gateway' ) ),
			'site'           => array( 'error', __( 'One-click activation needs a public https address for this store. Paste your API keys in the advanced settings instead.', 'blokbay-crypto-gateway' ) ),
			'test_failed'    => array( 'error', __( 'The test order could not be created. Press "Check connection", then try again.', 'blokbay-crypto-gateway' ) ),
		);
		return isset( $messages[ $result ] ) ? $messages[ $result ] : null;
	}

	/**
	 * The connection box of the settings page.
	 *
	 * @param bool  $connected True when a secret key is saved.
	 * @param array $status    Answer of status().
	 * @return string HTML.
	 */
	public static function box( $connected, array $status ) {
		$logo = plugins_url( 'assets/images/crypto.svg', BLOKBAY_WC_FILE );
		$html = '<div id="blokbay-connect-box" style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #b8935a;padding:16px 20px;max-width:760px">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result code of the redirect, compared with a fixed list.
		$result = isset( $_GET['blokbay_connect'] ) ? sanitize_key( wp_unslash( $_GET['blokbay_connect'] ) ) : '';
		$notice = $result ? self::message( $result ) : null;
		if ( $notice ) {
			$html .= '<div class="notice notice-' . esc_attr( $notice[0] ) . ' inline" id="blokbay-connect-result" data-result="' . esc_attr( $result ) . '" style="margin:0 0 14px"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
		$connect = '<a class="button ' . ( empty( $status['express'] ) ? 'button-primary button-hero' : 'button-secondary' ) . '" id="blokbay-connect-button" href="' . esc_url( self::start_url() ) . '" style="display:inline-flex;align-items:center;gap:10px">'
			. '<img src="' . esc_url( $logo ) . '" alt="" width="24" height="24" style="border-radius:4px">' . esc_html__( 'Connect with Blokbay', 'blokbay-crypto-gateway' ) . '</a>';
		if ( $connected ) {
			$info  = get_option( self::CONNECTED_OPTION );
			$email = is_array( $info ) && ! empty( $info['email'] ) ? (string) $info['email'] : '';
			$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Connected to Blokbay', 'blokbay-crypto-gateway' ) . '</h3>';
			if ( $email ) {
				/* translators: %s: email address of the Blokbay account. */
				$html .= '<p id="blokbay-connect-account">' . esc_html( sprintf( __( 'Blokbay account: %s', 'blokbay-crypto-gateway' ), $email ) ) . '</p>';
			}
			$html .= '<p><a class="button" id="blokbay-dashboard-link" href="' . esc_url( self::link( '/dashboard/gateway', 'connected' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the Blokbay dashboard', 'blokbay-crypto-gateway' ) . '</a> ';
			$html .= '<a class="button" id="blokbay-reconnect-button" href="' . esc_url( self::start_url() ) . '">' . esc_html__( 'Connect again', 'blokbay-crypto-gateway' ) . '</a></p>';
			return $html . self::test_order_box() . '</div>';
		}
		$local = self::local_site();
		if ( '' !== $local ) {
			return $html . self::local_box( $local ) . '</div>';
		}
		if ( ! empty( $status['express'] ) ) {
			$user  = wp_get_current_user();
			$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Start with just a wallet', 'blokbay-crypto-gateway' ) . '</h3>';
			$html .= '<p>' . esc_html__( 'The fastest way, without leaving WordPress: enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.', 'blokbay-crypto-gateway' ) . '</p>';
			$html .= '<p><label for="blokbay-express-wallet"><strong>' . esc_html__( 'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)', 'blokbay-crypto-gateway' ) . '</strong></label><br>';
			$html .= '<input type="text" class="regular-text code" id="blokbay-express-wallet" name="blokbay_wallet" form="blokbay-express-form" placeholder="0x..." maxlength="42" pattern="0x[0-9a-fA-F]{40}" autocomplete="off" spellcheck="false" style="width:100%;max-width:420px"></p>';
			$html .= '<p><label for="blokbay-express-email"><strong>' . esc_html__( 'Email', 'blokbay-crypto-gateway' ) . '</strong></label><br>';
			$html .= '<input type="email" class="regular-text" id="blokbay-express-email" name="blokbay_email" form="blokbay-express-form" value="' . esc_attr( $user && $user->exists() ? (string) $user->user_email : '' ) . '" autocomplete="email" style="width:100%;max-width:420px"></p>';
			$html .= '<p><button type="submit" class="button button-primary button-hero" id="blokbay-express-button" form="blokbay-express-form">' . esc_html__( 'Activate', 'blokbay-crypto-gateway' ) . '</button></p>';
			$html .= '<p class="description">' . esc_html__( 'Only the public address: Blokbay never asks for private keys or recovery phrases.', 'blokbay-crypto-gateway' ) . '</p>';
			$html .= '<p class="description" id="blokbay-no-wallet"><strong>' . esc_html__( 'No wallet yet? Create one in 2 minutes.', 'blokbay-crypto-gateway' ) . '</strong> ' . esc_html__( 'Do not use the deposit address of an exchange: use a wallet whose keys you hold.', 'blokbay-crypto-gateway' ) . ' <a href="' . esc_url( self::link( '/guides/which-wallet-receive-crypto-payments-seller', 'settings' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Which wallet to choose', 'blokbay-crypto-gateway' ) . '</a></p>';
			$html .= '<hr style="margin:18px 0"><h3 style="margin:0 0 6px">' . esc_html__( 'Already have a Blokbay account?', 'blokbay-crypto-gateway' ) . '</h3>';
			$html .= '<p>' . esc_html__( 'Connect with Blokbay: sign in, confirm the wallet where you want to be paid and come back here. The keys and the payment notifications are set up for you.', 'blokbay-crypto-gateway' ) . '</p>';
			$html .= '<p>' . $connect . '</p>';
			return $html . '</div>';
		}
		$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Connect with Blokbay in one click', 'blokbay-crypto-gateway' ) . '</h3>';
		$html .= '<p>' . esc_html__( 'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.', 'blokbay-crypto-gateway' ) . '</p>';
		$html .= '<p>' . $connect . '</p>';
		return $html . '</div>';
	}

	/**
	 * Message for a store on a local, private or non-https address: one-click connection cannot work there, so it says what to
	 * do instead (keys by hand, or the live site).
	 *
	 * @param string $reason Answer of local_site().
	 * @return string HTML.
	 */
	public static function local_box( $reason ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$html  = '<div id="blokbay-local-site" data-reason="' . esc_attr( $reason ) . '">';
		$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'This store is on a local or test address', 'blokbay-crypto-gateway' ) . '</h3>';
		/* translators: %s: host name of this store, for example "mystore.local". */
		$html .= '<p>' . esc_html( sprintf( __( 'Blokbay cannot reach %s. One-click connection and "just a wallet" need a public https address, because Blokbay confirms the connection and sends payment notifications to the store.', 'blokbay-crypto-gateway' ), $host ? $host : home_url() ) ) . '</p>';
		$html .= '<p>' . esc_html__( 'What you can do: paste your API keys in "Advanced settings" below. Customers can then pay, and an order is marked as paid when the customer comes back from the payment page. Or install the plugin on your live site (public, with https) and connect there in one click.', 'blokbay-crypto-gateway' ) . '</p>';
		$html .= '<p><a class="button button-primary" id="blokbay-local-keys" href="' . esc_url( self::link( '/dashboard/gateway#keys', 'local' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get your API keys', 'blokbay-crypto-gateway' ) . '</a> ';
		$html .= '<a class="button" href="#blokbay-advanced">' . esc_html__( 'Open Advanced settings', 'blokbay-crypto-gateway' ) . '</a></p>';
		return $html . '</div>';
	}

	/**
	 * The form of "Just a wallet", printed in the page footer: the fields of the box point to it with the form attribute,
	 * because the WooCommerce settings page is itself a form.
	 */
	public static function express_form() {
		echo '<form id="blokbay-express-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:none">';
		echo '<input type="hidden" name="action" value="blokbay_wc_express">';
		wp_nonce_field( self::NONCE );
		echo '</form>';
	}
}
