=== Blokbay – Decentralized Crypto Payment Gateway (USDT, USDC) ===
Contributors: blokbay
Tags: crypto payment gateway, crypto payments, usdt, usdc, bitcoin
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Decentralized Crypto Payment Gateway: accept USDT, USDC, Bitcoin, ETH and SOL straight to your own wallet. Non-custodial, 1% fee.

== Description ==

Decentralized Crypto Payment Gateway. Blokbay is a non-custodial crypto payment gateway for WooCommerce. Accept stablecoins (USDT and USDC), Ethereum (ETH), Bitcoin (BTC) and Solana (SOL), and receive every payment directly in your own wallet: no balance to withdraw, no monthly fee.

Try it first: the "Live Preview" button on this page opens a demo store with the plugin installed, no account needed.

Blokbay adds a "Pay with crypto" method to your WooCommerce checkout. Your customer pays on a Blokbay payment page with your store name and logo, then returns to your store. On that page the customer chooses the coin and the network (and can change them before paying), then pays from a connected wallet, or by address and QR code from any wallet or exchange. A confirmation page opens as soon as the payment arrives. The order is marked as paid when the signed confirmation (webhook) arrives.

= Connect with Blokbay in one click =

Setting up the gateway takes one click: press "Connect with Blokbay" in the plugin settings, sign in to Blokbay (or create your account with your email, Google or Apple), confirm the wallet address where you want to be paid and you are back in WooCommerce with everything set up. The plugin receives its API keys and its webhook by itself: nothing to copy and paste.

In a hurry? Use "Start with just a wallet": enter your wallet address and your email in the plugin settings and press Activate. Crypto payments work right away and go straight to that wallet, and you get an email with the link to your Blokbay dashboard.

Developers can still paste the API keys by hand in the advanced settings.

= Funds go directly to your wallet =

Blokbay never holds your money. When the buyer pays from a connected wallet, each payment is split in the same transaction (by a public smart contract on the EVM networks): you receive your share in your own wallet the moment the buyer pays. When the buyer pays by address and QR code, they make two exact transfers, one of them to your address (Bitcoin always works this way). On Base, orders from 10 USD can also be paid with a single transfer to a one-time payment address: a public contract with no owner and no withdrawal function, which forwards your share to your wallet. There is no balance on our side, so there are no funds to be held, frozen or released later.

= Simple pricing =

* 1% of each payment, withheld automatically: you receive 99%.
* No monthly fee, no setup fee, no fixed cost per transaction.
* The buyer pays the network fee of their own transfer. With the one-time payment address on Base the buyer also pays a small network cost for the split, which they avoid by connecting a wallet.

= Coins and networks =

* USDT and USDC on Ethereum, BNB Smart Chain (BSC), Arbitrum, Polygon and Solana.
* USDC on Base.
* ETH on Ethereum, Base and Arbitrum.
* SOL on Solana.
* Bitcoin (BTC), for orders from the equivalent of 100 USD.
* Payment from a connected wallet (browser or phone), or by address and QR code from any wallet or exchange.

= Final payments =

Blockchain transfers cannot be reversed by the payer, so there are no chargebacks. Refunds, when you decide to give one, are sent by you from your wallet.

= Start right away =

Press "Connect with Blokbay", sign in with your email, confirm your wallet address and you are ready. No keys to copy, no paperwork and no documents to send.

= Features =

* Classic checkout and the Cart and Checkout blocks.
* Compatible with High-Performance Order Storage (HPOS).
* Signed webhooks (HMAC SHA-256 with a 5 minute tolerance), checked in constant time; the order amount is checked before the order is marked as paid.
* If the webhook is late, the order received page asks the Blokbay API for the payment status.
* An expired payment cancels the pending order; a payment that arrives after expiry is still applied, because the funds are already in your wallet.
* Idempotent payment creation: a repeated checkout for the same order and amount reuses the same payment.

= Requirements =

* Store currency: USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The buyer pays in crypto at the current exchange rate.
* A Blokbay account (free) and a wallet address for each coin you want to accept: an EVM address (USDT, USDC and ETH), a Solana address (USDT, USDC and SOL on Solana) and a Bitcoin address.

You remain the seller: you are responsible for your store, your products and your obligations towards your customers, including taxes and invoices.

== External services ==

This plugin connects to the Blokbay payments service (https://blokbay.com), which is needed to create and confirm crypto payments. No customer data is sent until a customer chooses "Pay with crypto" at checkout, and nothing is sent when an administrator opens the settings page.

What is sent and when:

* Opening the plugin settings page sends nothing. In the admin area the plugin contacts Blokbay only when an administrator presses one of the buttons below.
* "Connect with Blokbay" (button in the settings): the plugin first asks `https://blokbay.com/api/v1/connect/status` whether the one-click connection is available (no store or user data is sent; the answer is cached for up to 6 hours). The browser is then sent to `https://blokbay.com/connect` with the address of the store, the address to come back to, the webhook address of the store, the platform name ("woocommerce"), the language of the administrator, a random state and a code challenge. After the administrator confirms on blokbay.com, the plugin sends the one-time code and its code verifier to `https://blokbay.com/api/v1/connect/token` and receives the API keys of the account, which it saves in the plugin settings.
* "Start with just a wallet" (Activate button): the plugin sends to `https://blokbay.com/api/v1/connect/express` the address of the store, its webhook address, the platform name, the language, and the email and wallet address typed in the form. Blokbay creates an account for that email and answers with the API keys.
* "Check connection" (button in the Status panel of the settings; it also runs once right after a successful "Connect with Blokbay" or "Activate"): the plugin asks `https://blokbay.com/api/v1/connect/status` (no data is sent) and `https://blokbay.com/api/v1/account` with your secret key. Blokbay answers with yes/no flags (wallet set, webhook set and its host name), the coins the account can receive and the amount and date of the last payment received. No customer data is sent. The answer is kept for one day to show the panel.
* When the customer places an order with this method, the plugin sends to `https://blokbay.com/api/v1/payments`, with your secret key: the order total in the store currency, the currency, the order number, a description ("Order 123"), the billing email of the customer, the address of the order received page and the address of the cancel page (both contain the order key), and an `Idempotency-Key` header built from the order id, the order key and the amount, so that a repeated checkout reuses the same payment. The customer is then redirected to the Blokbay payment page `https://blokbay.com/pay/<payment id>`.
* When the customer returns to the order received page and the order is not yet paid, the plugin asks `https://blokbay.com/api/v1/payments/<payment id>` for the payment status (no customer data is sent).
* Blokbay sends signed webhook requests to your store (`https://your-store/?wc-api=blokbay`) when a payment is paid or expires. The plugin only reads them.

No data is sent to any other service, and the plugin does not collect usage statistics.

* Terms of service: https://blokbay.com/terms
* Privacy policy: https://blokbay.com/privacy
* API documentation: https://blokbay.com/docs/api

== Installation ==

1. Install the plugin from Plugins > Add New (search "Blokbay"), or upload the zip in Plugins > Add New > Upload plugin, then activate it. WooCommerce must be active.
2. Open WooCommerce > Settings > Payments > Crypto (Blokbay) and press "Connect with Blokbay".
3. On blokbay.com sign in or create your account (email link, Google or Apple), check the wallet address where you want to be paid and press "Confirm and connect". You come back to WooCommerce: the keys, the webhook and the payment method are set up, and a test event confirms that payment notifications work.
4. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, place an order and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales.

Alternative without leaving WooCommerce: under "Or start with just a wallet" enter your wallet address and your email, then press Activate.

Manual setup for developers: open "Advanced settings: API keys", paste the secret key, the public key and the webhook signing secret from https://blokbay.com/dashboard/gateway, and set the webhook URL shown there (`https://your-store/?wc-api=blokbay`) in the Blokbay dashboard. Stores on a local or non-https address use the manual setup.

== Frequently Asked Questions ==

= How do I connect my WooCommerce store to Blokbay? =

Press "Connect with Blokbay" in the plugin settings, sign in to Blokbay, confirm your wallet address and you are sent back to WooCommerce with the gateway ready. It takes about a minute and there are no keys to copy.

= Do I have to copy and paste API keys? =

No. With "Connect with Blokbay" the plugin receives the secret key, the public key and the webhook signing secret by itself, and Blokbay sets the webhook address of your store. The manual fields stay available in the advanced settings.

= Can I start with only a wallet address? =

Yes. Enter your wallet address (an EVM address that starts with 0x) and your email under "Or start with just a wallet" and press Activate. Payments go straight to that wallet from the first order. If that email already has a Blokbay account, use "Connect with Blokbay" instead.

= I already use my Blokbay account on another site. What happens when I connect this store? =

A Blokbay account has one secret key and one webhook address. Before connecting, Blokbay tells you that the keys are in use on the other site and asks you to confirm: a new secret key is created and the other site stops taking payments until you connect it again. To run several stores at the same time, use one Blokbay account per store.

= Does Blokbay hold my money? =

No. Payments from a connected wallet are split in the same transaction and your share goes straight to your wallet. Payments by address and QR code are two exact transfers made by the buyer, one of them to your address (Bitcoin always works this way); the one-time payment address on Base is a public contract with no owner and no withdrawal function, which forwards your share to your wallet. Blokbay has no balance in your name.

= How much does it cost? =

1% of each payment, withheld automatically. There is no monthly fee and no fixed cost.

= Which currency must my store use? =

USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The amount is converted to crypto at the current public exchange rate, locked when the buyer chooses the coin. For other store currencies the method is hidden at checkout and the settings page shows a notice.

= Which coins can my customers use? =

USDT and USDC on Ethereum, BNB Smart Chain, Arbitrum, Polygon and Solana, USDC on Base, ETH on Ethereum, Base and Arbitrum, SOL on Solana and Bitcoin (from the equivalent of 100 USD). The customer can pay from a connected wallet or by address and QR code from any wallet or exchange, and sees only the coins for which you added an address.

= Can a buyer reverse a payment? =

No. A confirmed blockchain transfer cannot be charged back by the payer. If you want to refund a customer, you send the refund from your wallet.

= When is the order marked as paid? =

When the payment is confirmed on the blockchain and the signed webhook reaches your store. If the webhook is late, the order received page checks the status with the Blokbay API.

= What happens if the customer does not pay? =

The payment page stays open for 24 hours. Once the customer picks a coin, the page shows how long the amount is locked (from 15 minutes to a few hours, depending on the coin and on how the customer pays). If nothing arrives in time, the payment expires and the pending order is cancelled.

= Does it work with the checkout block and HPOS? =

Yes. The plugin supports the classic checkout, the Cart and Checkout blocks and High-Performance Order Storage.

= Is Blokbay a non-custodial crypto payment gateway? =

Yes. Blokbay never receives your share of a payment: it goes from the buyer to your wallet, and you keep full control of your keys and funds. Blokbay only withholds its 1% fee.

= Can I accept USDT and USDC stablecoins? =

Yes. USDT (Tether) and USDC are accepted on Ethereum, BNB Smart Chain, Arbitrum, Polygon and Solana, and USDC also on Base. Stablecoins keep the value of the order in US dollars, so the amount you receive does not move with the crypto market.

= Can I accept Bitcoin? =

Yes, for orders from the equivalent of 100 USD. The buyer pays by address and QR code from any Bitcoin wallet or exchange.

= Can I try the plugin before opening an account? =

Yes. Use the "Live Preview" button on this page: it opens a temporary demo store with WooCommerce and this plugin. Without keys the plugin runs as a demo: the checkout shows "Pay with crypto" and no real payment is requested. In your own store, the method appears at checkout once the store is connected to Blokbay.

= Is there a test mode? =

Yes. In the Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

= Where do I get support? =

Use the support forum of this plugin or write to mail@blokbay.com.

== Screenshots ==

1. "Pay with crypto" in the WooCommerce checkout block.
2. The Blokbay payment page: the customer chooses the coin and pays from their wallet.
3. Plugin settings in WooCommerce > Settings > Payments.
4. Keys and webhook in the Blokbay dashboard.

== Changelog ==

= 1.3.2 =
* Privacy: opening the settings page no longer contacts Blokbay. The connection check runs only when you press "Check connection" (new button in the Status panel), "Connect with Blokbay" or "Activate".
* Translations are no longer bundled in the plugin: WordPress loads them from translate.wordpress.org. The .pot file stays in /languages.
* The "External services" section of this readme lists every request to blokbay.com, with what is sent and when.

= 1.3.1 =
* New plugin title and description: Decentralized Crypto Payment Gateway. No change to how payments work.

= 1.3.0 =
* Connect with Blokbay in one click: a single button in the settings signs you in to Blokbay, lets you confirm your wallet address and brings you back with the API keys, the webhook and the payment method set up. Nothing to copy.
* Start with just a wallet: enter a wallet address and an email in the settings and press Activate; payments go straight to that wallet.
* The settings page shows when the store is connected and when the signed test event from Blokbay has arrived.
* The API key fields move to "Advanced settings: API keys (for developers)". Saved keys keep working and nothing changes for stores already set up.
* New Blokbay logo on the checkout icon and on the connect button.

= 1.2.2 =
* Readme only: short description and tags for people searching for a crypto payment gateway. No code changes.

= 1.2.1 =
* Live Preview on WordPress.org: without keys, in the preview only, the checkout shows the method as a demo and no payment is requested.
* Settings page: a clear "Connect your Blokbay account" notice while no secret key is saved.
* A single invitation to leave a review, shown only to administrators after the first 3 payments completed with Blokbay and 7 days after activation. It can be dismissed for good.
* Italian translation.
* Updated plugin name, short description and FAQ.

= 1.2.0 =
* Updated texts: USDT, USDC, ETH, BTC and SOL, all the networks of the payment page, payment from a connected wallet or by address and QR code from any wallet or exchange.
* New default checkout description for new installations: "Pay in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange". A description you already saved is not changed.
* No change to how the plugin works.

= 1.1.2 =
* Hardening: every value received from the Blokbay API and from webhooks is sanitized and validated before use (payment id, payment page address, order note fields); the keys saved in the settings are sanitized on save.
* Uninstall removes the settings on every site of a multisite network.

= 1.1.1 =
* Webhook: the raw body is read through the WordPress core helper, limited in size and validated (signature format, HMAC, JSON) before use.

= 1.1.0 =
* Store currencies USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD and AED: the order total is sent in the store currency and checked in the same currency on every webhook. Notice in the settings for other currencies.

= 1.0.0 =
* First release: classic checkout and checkout block, HPOS, signed webhooks, status check on the order received page.

== Upgrade Notice ==

= 1.3.2 =
The settings page makes no request to Blokbay until you press a button. Translations now come from translate.wordpress.org.

= 1.3.0 =
New one-click setup: Connect with Blokbay. Stores already connected with API keys keep working and need no action.

= 1.2.2 =
Text update only (description and tags). Your saved settings and how payments work are not changed.

= 1.2.1 =
Clearer setup notice, Live Preview support and Italian translation. Your saved settings and how payments work are not changed.

= 1.2.0 =
Text update only (coins, networks and ways to pay). Your saved settings are not changed.

= 1.1.2 =
Stricter sanitization and validation of API answers, webhooks and settings.

= 1.1.1 =
Webhook input hardening.

= 1.1.0 =
Stores in EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD and AED can now accept crypto payments.

= 1.0.0 =
First release.
