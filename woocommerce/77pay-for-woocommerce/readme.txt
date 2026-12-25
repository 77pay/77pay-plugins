=== 77 Pay for WooCommerce ===
Contributors: 77
Tags: woocommerce, payments, crypto, cryptocurrency, usdt
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept BTC, ETH and USDT across networks such as Ethereum and TRON. Automatic conversion to stablecoins available. Fees range from 0.3% to 1%.

== Description ==

Customers choose a cryptocurrency and network on the 77 Pay payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

* **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
* **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
* **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

The extension is free to install. You need an approved 77 Pay merchant account and an API key.

* Compatible with High-Performance Order Storage and the block based checkout.
* Works with WooCommerce Subscriptions through manual renewals.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip through Plugins > Add New.
2. Activate the plugin.
3. In the 77 Pay dashboard open your approved merchant account, generate an API key and set the webhook URL shown in the plugin settings.
4. Go to WooCommerce > Settings > Payments > 77 Pay, paste the API key and enable the method.

== Frequently Asked Questions ==

= Which order status does a paid invoice get? =

Processing by default, or Completed if you choose so in the settings. Expired invoices cancel the order, failed ones mark it as failed. When the paid amount or currency differs from the order the order is put on hold with a note.

= The webhook signature is never verified =

Use the exact HTTPS webhook URL from the gateway settings. Allow POST there without a browser challenge, login or redirect. Keep the original request body intact and paste the merchant's PEM public key into the gateway. Never upload a private key.

77 Pay sends HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE in $_SERVER. The plugin also accepts Payload-Signature and X-Payload-Signature. Forward only one spelling. Check every proxy between the sender and PHP.

* Caddy builds supporting expected_underscore_headers: add the line expected_underscore_headers HTTP_PAYLOAD_SIGNATURE inside the global servers block. Validate the Caddyfile before reloading. Limit forwarding to the webhook route.
* nginx: if the header is dropped, set underscores_in_headers on; in the relevant server context (check the default virtual host for the listener). Validate with nginx -t before reloading.
* Check the names of received headers without logging their values. A test POST with a dummy signature checks transport only. For a known invoice the plugin always fetches the invoice from https://app.77.me/api, even if the signature is absent or invalid. HTTP 200 alone does not prove signature verification. Check the signature verification log, payment amount, currency and order status on a dedicated test merchant. A repeat notification must not create another payment.

= Can I test on localhost? =

77 Pay rejects return URLs that point to localhost, private networks or `.local` hosts. Use a public hostname, for example through a tunnel, when testing.

== Changelog ==

= 1.1.0 =
* Adaptive API checks on return, shared rate limits, and background reconciliation.

= 1.0.1 =
* Require matching amounts and currencies before automatic confirmation.
* Prefer HTTP_PAYLOAD_SIGNATURE and document proxy settings.

= 1.0.0 =
* Initial release.
