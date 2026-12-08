<?php
/**
 * WooCommerce payment method "Crypto (Blokbay)": creates a Blokbay payment, sends the customer to the hosted payment page
 * and marks the order paid when the signed webhook payment.paid arrives (or when the customer returns and the API says paid).
 *
 * @package Blokbay_Crypto_Gateway
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment gateway "blokbay".
 */
class Blokbay_WC_Gateway extends WC_Payment_Gateway {
	const META_ID = '_blokbay_payment_id';

	/**
	 * Order meta of the orders created by the "Create a test order" button (not counted for the review invitation).
	 */
	const TEST_ORDER_META = '_blokbay_test_order';

	/**
	 * HTML of the status panel of the settings page (built once per request).
	 *
	 * @var string
	 */
	private $status_panel = '';

	/**
	 * Option set only by the WordPress Playground preview (Live Preview on WordPress.org): without keys the method can be
	 * tried at checkout and no payment is requested.
	 */
	const DEMO_OPTION = 'blokbay_wc_demo';

	/**
	 * Option that counts the payments completed through Blokbay (used only for the review invitation).
	 */
	const PAID_COUNT_OPTION = 'blokbay_wc_paid_count';

	/**
	 * Option that remembers when the last signed test event (ping) arrived from Blokbay.
	 */
	const WEBHOOK_OK_OPTION = 'blokbay_wc_webhook_ok';

	/**
	 * Option with the coins the Blokbay account can receive (from the account status), used for the default checkout description.
	 */
	const COINS_OPTION = 'blokbay_wc_coins';

	/**
	 * Settings that hold the API keys: with the one-click connection they are filled in automatically and move to the advanced section.
	 */
	const ADVANCED_FIELDS = array( 'secret_key', 'public_key', 'webhook_secret', 'base_url' );

	/**
	 * Sets up the gateway, its settings and its hooks.
	 */
	public function __construct() {
		$this->id                 = 'blokbay';
		$this->method_title       = __( 'Crypto (Blokbay)', 'blokbay-crypto-gateway' );
		$this->method_description = __( 'Accept USDT, USDC, ETH, BTC and SOL, paid from a wallet or an exchange. Funds go directly to your wallet. 1% per payment, no fixed costs.', 'blokbay-crypto-gateway' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->icon               = plugins_url( 'assets/images/crypto.svg', BLOKBAY_WC_FILE );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title', __( 'Pay with crypto', 'blokbay-crypto-gateway' ) );
		$this->description = self::checkout_description( $this->get_option( 'description', __( 'Pay in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange', 'blokbay-crypto-gateway' ) ) );
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		if ( $this->is_demo() ) {
			$this->description = __( 'Demo preview: no real payment is requested. Connect your Blokbay account to accept crypto payments.', 'blokbay-crypto-gateway' );
		}
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_blokbay', array( $this, 'webhook' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_check' ) );
	}

	/**
	 * Checkout description: while the merchant keeps the default text, the coins listed are the ones the account can really
	 * receive (Bitcoin only with a Bitcoin address, SOL only with a Solana address). The list comes from the Blokbay account
	 * status, saved when an administrator opens the settings page. A description written by the merchant is never changed.
	 *
	 * @param string $saved Saved description.
	 * @return string
	 */
	public static function checkout_description( $saved ) {
		$saved    = (string) $saved;
		$defaults = array(
			'Pay in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange',
			__( 'Pay in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange', 'blokbay-crypto-gateway' ),
		);
		$coins    = get_option( self::COINS_OPTION );
		if ( ! in_array( $saved, $defaults, true ) || ! is_array( $coins ) || ! $coins ) {
			return $saved;
		}
		$known = array_values( array_intersect( array( 'USDT', 'USDC', 'ETH', 'BTC', 'SOL' ), array_map( 'strval', $coins ) ) );
		if ( ! $known || 5 === count( $known ) ) {
			return $saved;
		}
		/* translators: %s: list of coins the store accepts, for example "USDT, USDC, ETH". */
		return sprintf( __( 'Pay in crypto: %s, from your wallet or an exchange', 'blokbay-crypto-gateway' ), implode( ', ', $known ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Enable', 'blokbay-crypto-gateway' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable crypto payments with Blokbay', 'blokbay-crypto-gateway' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'   => __( 'Title', 'blokbay-crypto-gateway' ),
				'type'    => 'text',
				'default' => __( 'Pay with crypto', 'blokbay-crypto-gateway' ),
			),
			'description'    => array(
				'title'   => __( 'Description', 'blokbay-crypto-gateway' ),
				'type'    => 'textarea',
				'default' => __( 'Pay in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange', 'blokbay-crypto-gateway' ),
			),
			'secret_key'     => array(
				'title'       => __( 'Secret key', 'blokbay-crypto-gateway' ),
				'type'        => 'password',
				'description' => __( 'sk_live_... from Blokbay, Payments on your site.', 'blokbay-crypto-gateway' ),
			),
			'public_key'     => array(
				'title'       => __( 'Public key', 'blokbay-crypto-gateway' ),
				'type'        => 'text',
				'description' => __( 'pk_live_... (checked on every webhook).', 'blokbay-crypto-gateway' ),
			),
			'webhook_secret' => array(
				'title'       => __( 'Webhook signing secret', 'blokbay-crypto-gateway' ),
				'type'        => 'password',
				/* translators: %s: webhook address of this store, to paste in the Blokbay dashboard. */
				'description' => sprintf( __( 'whsec_... In Blokbay set the webhook URL to: %s', 'blokbay-crypto-gateway' ), '<code>' . esc_html( self::webhook_url() ) . '</code>' ),
			),
			'base_url'       => array(
				'title'       => __( 'API address', 'blokbay-crypto-gateway' ),
				'type'        => 'text',
				'default'     => Blokbay_API::DEFAULT_BASE,
				'description' => __( 'Leave as it is.', 'blokbay-crypto-gateway' ),
			),
		);
	}

	/**
	 * Secret key: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_secret_key_field( $key, $value ) {
		return self::clean_key( $value );
	}

	/**
	 * Public key: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_public_key_field( $key, $value ) {
		return self::clean_key( $value );
	}

	/**
	 * Webhook signing secret: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_webhook_secret_field( $key, $value ) {
		return self::clean_key( $value );
	}

	/**
	 * Blokbay keys (sk_live_..., pk_live_..., whsec_...) are made of letters, digits and underscores.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	private static function clean_key( $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '';
		return substr( (string) preg_replace( '/[^A-Za-z0-9_]/', '', $value ), 0, 128 );
	}

	/**
	 * Keeps the API address on https (http only for a local test server).
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_base_url_field( $key, $value ) {
		$url    = esc_url_raw( trim( is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '' ), array( 'https', 'http' ) );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$local  = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $url || ! $host || ( 'https' !== $scheme && ! $local ) ) {
			return Blokbay_API::DEFAULT_BASE;
		}
		return untrailingslashit( $url );
	}

	/**
	 * Webhook address of this store.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return add_query_arg( 'wc-api', 'blokbay', home_url( '/' ) );
	}

	/**
	 * Only for stores priced in a currency accepted by Blokbay (USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD, AED).
	 *
	 * @return bool
	 */
	public function is_available() {
		return 'yes' === $this->enabled && ( $this->get_option( 'secret_key' ) || $this->is_demo() ) && Blokbay_API::supported( get_woocommerce_currency() ) && parent::is_available();
	}

	/**
	 * Demo preview: only when the preview option is set and no secret key has been saved. A store with keys is never in demo.
	 *
	 * @return bool
	 */
	public function is_demo() {
		return 'yes' === get_option( self::DEMO_OPTION ) && '' === (string) $this->get_option( 'secret_key' );
	}

	/**
	 * Settings page, with a notice when the store currency is not accepted by Blokbay (the method stays hidden at checkout).
	 */
	public function admin_options() {
		$currency = get_woocommerce_currency();
		if ( ! Blokbay_API::supported( $currency ) ) {
			/* translators: 1: store currency, 2: list of accepted currencies. */
			echo '<div class="notice notice-warning inline" id="blokbay-currency-warning"><p>' . esc_html( sprintf( __( 'Blokbay accepts prices in %2$s. This store works in %1$s, so the crypto payment method stays hidden at checkout.', 'blokbay-crypto-gateway' ), $currency, implode( ', ', array_keys( Blokbay_API::CURRENCIES ) ) ) ) . '</p></div>';
		}
		$connected = '' !== (string) $this->get_option( 'secret_key' );
		if ( $connected && class_exists( 'Blokbay_WC_Connect' ) ) {
			$this->status_panel = Blokbay_WC_Connect::status_panel( $this->api() );
		}
		$status    = class_exists( 'Blokbay_WC_Connect' ) && ! $this->is_demo() ? Blokbay_WC_Connect::status() : array( 'connect' => false );
		if ( ! empty( $status['connect'] ) ) {
			$this->connect_options( $connected, $status );
			return;
		}
		echo wp_kses_post( $this->status_panel );
		if ( $connected && class_exists( 'Blokbay_WC_Connect' ) ) {
			echo wp_kses_post( Blokbay_WC_Connect::test_order_box() );
		}
		if ( ! $connected ) {
			$first = $this->is_demo()
				? __( 'Demo preview: this store is not connected to Blokbay, so the checkout shows the crypto method but no real payment is requested.', 'blokbay-crypto-gateway' )
				: __( 'Connect your Blokbay account: until the secret key is saved, the crypto payment method stays hidden at checkout.', 'blokbay-crypto-gateway' );
			$steps = __( 'Create a free account, add your wallet addresses in "Payments on your site", then paste the secret key, the public key and the webhook signing secret below.', 'blokbay-crypto-gateway' );
			echo '<div class="notice notice-info inline" id="blokbay-connect"><p><strong>' . esc_html( $first ) . '</strong></p><p>' . esc_html( $steps ) . '</p><p><a class="button button-primary" href="' . esc_url( Blokbay_WC_Connect::link( '/dashboard/gateway', 'settings' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect your Blokbay account', 'blokbay-crypto-gateway' ) . '</a></p></div>';
		}
		parent::admin_options();
	}

	/**
	 * Settings page when the one-click connection is available: the connection box first, then the checkout settings, then
	 * the API keys in an advanced section (they are filled in automatically; developers can still paste them by hand).
	 *
	 * @param bool  $connected True when a secret key is saved.
	 * @param array $status    Answer of Blokbay_WC_Connect::status().
	 */
	private function connect_options( $connected, array $status ) {
		$all      = $this->form_fields;
		$advanced = array_intersect_key( $all, array_flip( self::ADVANCED_FIELDS ) );
		$box      = array(
			'blokbay_connect' => array(
				'type'      => 'blokbay_connect',
				'connected' => $connected,
				'status'    => $status,
			),
		);
		// The box is a display-only row added for this rendering: it is not part of the saved settings.
		$this->form_fields = array_merge( $box, array_diff_key( $all, $advanced ) );
		parent::admin_options();
		$this->form_fields = $all;
		$open = ! $connected && '' !== Blokbay_WC_Connect::local_site();
		echo '<details id="blokbay-advanced"' . ( $open ? ' open' : '' ) . ' style="margin:8px 0 16px"><summary style="cursor:pointer;font-weight:600">' . esc_html__( 'Advanced settings: API keys (for developers)', 'blokbay-crypto-gateway' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.', 'blokbay-crypto-gateway' ) . '</p>';
		echo '<table class="form-table">' . $this->generate_settings_html( $advanced, false ) . '</table></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- settings rows built and escaped by WooCommerce (WC_Settings_API), as in the parent method.
		if ( ! $connected && ! empty( $status['express'] ) ) {
			add_action( 'admin_footer', array( 'Blokbay_WC_Connect', 'express_form' ) );
		}
	}

	/**
	 * Row of the settings table with the connection box (custom field type "blokbay_connect").
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_blokbay_connect_html( $key, $data ) {
		unset( $key );
		return '<tr valign="top"><td colspan="2" class="forminp" style="padding-left:0">' . wp_kses_post( $this->status_panel ) . Blokbay_WC_Connect::box( ! empty( $data['connected'] ), isset( $data['status'] ) && is_array( $data['status'] ) ? $data['status'] : array() ) . '</td></tr>';
	}

	/**
	 * API client with the saved secret key.
	 *
	 * @return Blokbay_API
	 */
	public function api() {
		return new Blokbay_API( $this->get_option( 'secret_key' ), esc_url_raw( (string) $this->get_option( 'base_url', Blokbay_API::DEFAULT_BASE ), array( 'https', 'http' ) ) );
	}

	/**
	 * Creates the Blokbay payment and sends the customer to the payment page.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Blokbay_API::supported( $order->get_currency() ) ) {
			wc_add_notice( __( 'Crypto payments are not available for orders in this currency.', 'blokbay-crypto-gateway' ), 'error' );
			return array( 'result' => 'failure' );
		}
		if ( $this->is_demo() ) {
			return $this->demo_payment( $order );
		}
		$pay_url = $this->start_payment( $order );
		if ( '' === $pay_url ) {
			wc_add_notice( __( 'The crypto payment could not be created. Please try again or choose another method.', 'blokbay-crypto-gateway' ), 'error' );
			return array( 'result' => 'failure' );
		}
		return array(
			'result'   => 'success',
			'redirect' => $pay_url,
		);
	}

	/**
	 * Creates (or reuses) the Blokbay payment of an order and puts the order in "pending payment". Used by the checkout and by
	 * the "Create a test order" button of the settings.
	 *
	 * @param WC_Order $order Order.
	 * @return string Address of the Blokbay payment page, or an empty string when the payment could not be created.
	 */
	public function start_payment( $order ) {
		$currency = strtoupper( $order->get_currency() );
		$fields   = array(
			'amount'         => Blokbay_API::amount( $order->get_total(), $currency ),
			'currency'       => $currency,
			'reference'      => (string) $order->get_order_number(),
			/* translators: %s: order number. */
			'description'    => sprintf( __( 'Order %s', 'blokbay-crypto-gateway' ), $order->get_order_number() ),
			'customer_email' => sanitize_email( (string) $order->get_billing_email() ),
			'url_success'    => $this->get_return_url( $order ),
			'url_cancel'     => $order->get_cancel_order_url_raw(),
		);
		// Same order, same amount and currency: the same payment (safe retries). If that payment has expired, a new one.
		$key = 'wc-' . $order->get_id() . '-' . $order->get_order_key() . '-' . $fields['amount'] . ( 'USD' === $currency ? '' : '-' . $currency );
		$res = $this->api()->create_payment( $fields, $key );
		// The order key is random, so the key is unique per store; a payment of another order is still never used.
		$foreign = ! empty( $res['id'] ) && ! self::matches_order( $res, $fields );
		if ( $foreign || ( isset( $res['status'] ) && 'expired' === $res['status'] ) ) {
			$res = $this->api()->create_payment( $fields, $key . '-' . time() );
		}
		// The answer of the API is validated before use: payment id format, payment page on the API host, same order.
		$payment_id = isset( $res['id'] ) && is_string( $res['id'] ) && preg_match( '/^gp_[a-z0-9]{1,64}$/', $res['id'] ) ? $res['id'] : '';
		$pay_url    = $this->payment_page_url( isset( $res['url'] ) ? $res['url'] : '' );
		if ( '' === $payment_id || '' === $pay_url || ! self::matches_order( $res, $fields ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				$error = isset( $res['error'] ) && is_scalar( $res['error'] ) ? sanitize_text_field( (string) $res['error'] ) : 'error';
				wc_get_logger()->warning( 'Blokbay: ' . $error, array( 'source' => 'blokbay' ) );
			}
			return '';
		}
		$order->update_meta_data( self::META_ID, $payment_id );
		$order->update_status( 'pending', __( 'Waiting for the crypto payment (Blokbay).', 'blokbay-crypto-gateway' ) );
		$order->save();
		return $pay_url;
	}

	/**
	 * Demo preview: the order is put on hold with a note and the customer sees the order received page. Nothing is sent anywhere.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function demo_payment( $order ) {
		$order->update_status( 'on-hold', __( 'Blokbay demo preview: no payment was requested. In a connected store the customer pays on the Blokbay payment page.', 'blokbay-crypto-gateway' ) );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Address of the payment page returned by the API: a clean http(s) URL on the same host as the API, or an empty string.
	 *
	 * @param mixed $url Address returned by the API.
	 * @return string
	 */
	private function payment_page_url( $url ) {
		$url  = is_string( $url ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
		$host = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		$base = wp_parse_url( (string) $this->get_option( 'base_url', Blokbay_API::DEFAULT_BASE ), PHP_URL_HOST );
		if ( ! $base ) {
			$base = wp_parse_url( Blokbay_API::DEFAULT_BASE, PHP_URL_HOST );
		}
		return ( $host && strtolower( $host ) === strtolower( $base ) ) ? $url : '';
	}

	/**
	 * Keeps only the fields of a Blokbay payment that the plugin uses, each one sanitized as plain text.
	 *
	 * @param mixed $payment Payment decoded from a webhook or from an API answer.
	 * @return array
	 */
	public static function clean_payment( $payment ) {
		$clean = array();
		if ( ! is_array( $payment ) ) {
			return $clean;
		}
		foreach ( array( 'id', 'status', 'amount', 'currency', 'reference', 'coin', 'network', 'tx' ) as $field ) {
			if ( isset( $payment[ $field ] ) && is_scalar( $payment[ $field ] ) ) {
				$clean[ $field ] = sanitize_text_field( (string) $payment[ $field ] );
			}
		}
		return $clean;
	}

	/**
	 * True when the payment returned by the API belongs to this order (same reference, amount and currency).
	 *
	 * @param array $payment Blokbay payment.
	 * @param array $fields  Fields sent for this order.
	 * @return bool
	 */
	public static function matches_order( array $payment, array $fields ) {
		return isset( $payment['reference'], $payment['amount'], $payment['currency'] )
			&& (string) $payment['reference'] === (string) $fields['reference']
			&& (string) $payment['amount'] === (string) $fields['amount']
			&& (string) $payment['currency'] === (string) $fields['currency'];
	}

	/**
	 * Webhook endpoint: https://your-site/?wc-api=blokbay (authenticated by the HMAC signature, not by a nonce:
	 * the request comes from the Blokbay server, not from a logged-in user).
	 */
	public function webhook() {
		// The HMAC signature is computed on the exact raw body, so it is read unmodified (through the WordPress core helper) and then
		// validated: size limit, signature check and JSON decoding happen in handle_webhook() before any value is used.
		$raw    = self::raw_body();
		$header = isset( $_SERVER['HTTP_BLOKBAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_BLOKBAY_SIGNATURE'] ) ) : '';
		if ( ! preg_match( '/^t=\d{1,12},v1=[0-9a-f]{64}$/', $header ) ) {
			$header = '';
		}
		list( $code, $msg ) = $this->handle_webhook( $raw, $header );
		status_header( $code );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $msg );
		exit;
	}

	/**
	 * Raw request body of the webhook, at most 64 KB (Blokbay events are a few hundred bytes).
	 *
	 * @return string
	 */
	private static function raw_body() {
		if ( ! class_exists( 'WP_REST_Server' ) ) {
			require_once ABSPATH . WPINC . '/rest-api/class-wp-rest-server.php';
		}
		$raw = (string) WP_REST_Server::get_raw_data();
		return strlen( $raw ) > 65536 ? '' : $raw;
	}

	/**
	 * Checks and applies a webhook event.
	 *
	 * @param string   $raw    Raw body.
	 * @param string   $header Blokbay-Signature header.
	 * @param int|null $now    Current time (tests).
	 * @return array{0: int, 1: string} HTTP code and message.
	 */
	public function handle_webhook( $raw, $header, $now = null ) {
		if ( ! Blokbay_API::verify_signature( $raw, $header, $this->get_option( 'webhook_secret' ), $now ) ) {
			return array( 400, 'bad signature' );
		}
		$ev = json_decode( $raw, true );
		if ( ! is_array( $ev ) || empty( $ev['type'] ) || ! is_string( $ev['type'] ) ) {
			return array( 400, 'bad payload' );
		}
		// Every value of the event is sanitized here, before it is compared, stored or shown.
		$type    = sanitize_text_field( $ev['type'] );
		$account = isset( $ev['account'] ) && is_string( $ev['account'] ) ? sanitize_text_field( $ev['account'] ) : '';
		$pk      = trim( (string) $this->get_option( 'public_key' ) );
		if ( $pk && ! hash_equals( $pk, $account ) ) {
			return array( 400, 'other account' );
		}
		// A signed event of this account arrived: the status panel of the settings page shows that payment notifications work.
		update_option( self::WEBHOOK_OK_OPTION, time(), false );
		if ( 'ping' === $type ) {
			return array( 200, 'pong' );
		}
		$p = self::clean_payment( isset( $ev['data'] ) ? $ev['data'] : array() );
		if ( empty( $p['id'] ) ) {
			return array( 400, 'no payment' );
		}
		$order = $this->find_order( $p['id'] );
		// A previous payment of the same order (expired and then paid late): found by the order reference.
		if ( ! $order && ! empty( $p['reference'] ) && ctype_digit( (string) $p['reference'] ) ) {
			$o     = wc_get_order( (int) $p['reference'] );
			$order = ( $o && $o->get_payment_method() === $this->id && (string) $o->get_order_number() === (string) $p['reference'] ) ? $o : null;
			// Only a late "paid" counts here: the expiry of an old payment must not cancel the order while a newer payment is open.
			if ( $order && ( ! isset( $p['status'] ) || 'paid' !== $p['status'] ) ) {
				return array( 200, 'old payment' );
			}
		}
		if ( ! $order ) {
			return array( 200, 'unknown payment' ); // Not an order of this store (payment link, test): nothing to do.
		}
		return $this->apply_payment( $order, $p );
	}

	/**
	 * Same rules for the webhook and for the check on the thank-you page.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $p     Blokbay payment.
	 * @return array{0: int, 1: string}
	 */
	public function apply_payment( $order, array $p ) {
		$p      = self::clean_payment( $p );
		$status = isset( $p['status'] ) ? $p['status'] : '';
		if ( 'paid' === $status ) {
			$currency = strtoupper( $order->get_currency() );
			if ( Blokbay_API::amount( $order->get_total(), $currency ) !== ( isset( $p['amount'] ) ? (string) $p['amount'] : '' ) || $currency !== ( isset( $p['currency'] ) ? $p['currency'] : '' ) ) {
				$order->add_order_note( __( 'Blokbay: amount does not match the order, check it in the Blokbay dashboard.', 'blokbay-crypto-gateway' ) );
				return array( 200, 'amount mismatch' );
			}
			if ( $order->is_paid() ) {
				return array( 200, 'already paid' );
			}
			$tx = isset( $p['tx'] ) ? (string) $p['tx'] : '';
			/* translators: 1: coin (USDT, USDC, ETH, BTC, SOL), 2: network, 3: transaction hash. */
			$order->add_order_note( sprintf( __( 'Blokbay: paid in %1$s on %2$s. Transaction %3$s', 'blokbay-crypto-gateway' ), isset( $p['coin'] ) ? $p['coin'] : '', isset( $p['network'] ) ? $p['network'] : '', $tx ) );
			$order->payment_complete( $tx );
			if ( ! $order->get_meta( self::TEST_ORDER_META ) ) {
				update_option( self::PAID_COUNT_OPTION, (int) get_option( self::PAID_COUNT_OPTION, 0 ) + 1, false );
			}
			return array( 200, 'paid' );
		}
		if ( 'expired' === $status && $order->has_status( 'pending' ) ) {
			$order->update_status( 'cancelled', __( 'Blokbay: the crypto payment was not made in time.', 'blokbay-crypto-gateway' ) );
			return array( 200, 'expired' );
		}
		return array( 200, 'ok' );
	}

	/**
	 * Order that holds this Blokbay payment id. HPOS: meta_query of wc_get_orders. Posts storage: wc_get_orders ignores
	 * meta_query there (it would return the latest order), so a direct meta lookup. Always re-checked on the order itself.
	 * The lookup runs only when a signed webhook arrives, on one indexed meta key.
	 *
	 * @param string $payment_id Blokbay payment id.
	 * @return WC_Order|null
	 */
	public function find_order( $payment_id ) {
		$payment_id = (string) $payment_id;
		if ( '' === $payment_id ) {
			return null;
		}
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			$orders = wc_get_orders(
				array(
					'limit'          => 1,
					'payment_method' => $this->id,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on a signed webhook.
						array(
							'key'   => self::META_ID,
							'value' => $payment_id,
						),
					),
				)
			);
		} else {
			$ids    = get_posts(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on a signed webhook.
					'meta_value'     => $payment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- only on a signed webhook.
				)
			);
			$orders = $ids ? array( wc_get_order( $ids[0] ) ) : array();
		}
		foreach ( $orders as $o ) {
			if ( $o && $o->get_payment_method() === $this->id && (string) $o->get_meta( self::META_ID ) === $payment_id ) {
				return $o;
			}
		}
		return null;
	}

	/**
	 * If the webhook is late, the thank-you page asks the API (only with the secret key, from the server).
	 *
	 * @param int $order_id Order id.
	 */
	public function thankyou_check( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && $this->is_demo() ) {
			echo '<p class="woocommerce-info" id="blokbay-demo-thankyou">' . esc_html__( 'Demo preview: no payment was requested. In a store connected to Blokbay the customer now pays in crypto (USDT, USDC, ETH, BTC or SOL) on the Blokbay payment page, and the order is marked as paid when the payment arrives in the store wallet.', 'blokbay-crypto-gateway' ) . '</p>';
			return;
		}
		if ( ! $order || $order->is_paid() ) {
			return;
		}
		$id = (string) $order->get_meta( self::META_ID );
		if ( ! preg_match( '/^gp_[a-z0-9]{1,64}$/', $id ) ) {
			return;
		}
		$p = $this->api()->get_payment( $id );
		if ( isset( $p['id'] ) && $p['id'] === $id ) {
			$this->apply_payment( $order, $p );
		}
	}
}
