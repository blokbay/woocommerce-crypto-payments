# Blokbay – Decentralized Crypto Payment Gateway (USDT, USDC)

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

Payment method for WooCommerce (WordPress). License GPL-2.0-or-later.

**Recommended: install it from the official WordPress.org plugin directory:** https://wordpress.org/plugins/blokbay-crypto-gateway/
In WordPress go to Plugins > Add New Plugin, search for **Blokbay**, click **Install Now** and then **Activate**. Updates then arrive from WordPress.org like any other plugin.
Want to try it first? The **Live Preview** button on the WordPress.org page opens a temporary demo store (WordPress Playground) with WooCommerce and this plugin in demo mode: no account and no real payment.

## Install
1. WordPress: Plugins > Add New Plugin, search for **Blokbay** > Install Now > Activate (WordPress.org directory). Alternative: download `blokbay-woocommerce.zip` from https://blokbay.com/crypto-payment-gateway/woocommerce and upload it in Plugins > Add New Plugin > Upload Plugin > Activate.
2. WooCommerce > Settings > Payments > **Crypto (Blokbay)**: press **Connect with Blokbay**, sign in to Blokbay (email link, Google, Apple or GitHub), confirm the wallet address where you want to be paid. You come back to WooCommerce with the API keys and the webhook already set: nothing to copy and paste (version 1.3.0 and later).
3. In a hurry? Use **Start with just a wallet**: type your wallet address and your email, press **Activate**. Crypto payments work right away and go straight to that wallet; you get an email with the link to your Blokbay dashboard.
4. Developers can still paste the keys by hand under **Advanced settings** (secret key, public key, webhook signing secret from Blokbay dashboard > **Payments on your site**, webhook URL `https://your-store/?wc-api=blokbay`).
5. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, place an order and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales.

## How it works
- At checkout the plugin creates a payment (`POST /api/v1/payments`, idempotent per order and amount) and redirects to the Blokbay payment page.
- The customer pays and returns to the order received page.
- The signed webhook `payment.paid` (HMAC SHA-256, checked in constant time, 5 minute tolerance, public key checked) marks the order paid with `payment_complete()`. If the webhook is late, the thank-you page asks the API.
- `payment.expired` cancels a pending order. A payment that arrives after expiry is still applied (the funds are already in your wallet).
- The amount must match the order total, otherwise the order gets a note and is not marked paid.

## Requirements
WordPress 6.6+, WooCommerce 9.0+ (tested up to WordPress 7.1 and WooCommerce 11.3), PHP 7.4+, store currency USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD, AED (converted to crypto at the current exchange rate). Classic checkout and checkout block, HPOS compatible.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.
