=== 77 Pay for WooCommerce ===
Contributors: 77pay
Tags: woocommerce, payments, crypto, cryptocurrency, usdt
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.4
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
3. In the 77 Pay dashboard open your approved merchant account, generate an API key and download the webhook public key.
4. Go to WooCommerce > Settings > Payments > 77 Pay, paste the API key and the full PEM public key from the same merchant, and save. Enable 77 Pay at checkout is checked by default on new installations.
5. Copy the HTTPS webhook URL to the merchant dashboard. With the gateway enabled and a public HTTPS webhook, Test connection creates a real USD 1 order and invoice. If the customer covers the fee, the payment amount is higher. Payment is optional. Refresh the settings one minute after paying.
6. Optional: set Success URL and Fail URL under Redirect settings. Use {order_id} in a path or query. Restore default URLs and save to use WooCommerce links again. A redirect is never proof of payment.

== External services ==

This plugin requires 77 Pay to create cryptocurrency invoices and verify payments. It connects to the [77 Pay API](https://app.77.me/api). Customers complete payment on a page hosted by 77 Pay.

* When a store administrator opens the 77 Pay settings and the currency list is not cached, the plugin requests the supported cryptocurrencies without sending an API key or order details.
* When you save credentials or click Test connection, the plugin uses your merchant API key to request a limited invoice list and check access. A connection test can also create a real 1 USD order and invoice using the invoice data described below. Payment is optional.
* When a customer pays with 77 Pay or you create a test invoice, the plugin sends the order ID, amount, currency, invoice type, title, description, expiry time, fee payer, applicable cryptocurrency choices and return URLs. The default title includes the order number and store name. The default description includes product names and quantities for customer orders. You can customize the text and URLs in the settings. Default WooCommerce return URLs can include the order key.
* When checking an existing invoice at checkout, after a webhook, on the customer's return or during scheduled payment checks, the plugin sends the invoice identifier to verify the payment before updating the order.

The merchant API key authenticates invoice requests. The webhook public key stays on your site and is used to verify signatures.

[77 Pay User Agreement (Terms of Service)](https://77.me/user-agreement)
[77 Pay Privacy Policy](https://77.me/privacy-policy)

== Frequently Asked Questions ==

= Which order status does a paid invoice get? =

Processing by default, or Completed if you choose so in the settings. Expired invoices cancel the order, failed ones mark it as failed. When the paid amount or currency differs from the order the order is put on hold with a note.

= The webhook signature is never verified =

Use the exact HTTPS webhook URL from the gateway settings. Allow POST there without a browser challenge, login or redirect. Keep the original request body intact and paste the merchant's PEM public key into the gateway. Never upload a private key.

77 Pay sends HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE in $_SERVER. The plugin also accepts Payload-Signature and X-Payload-Signature. Forward only one spelling. Check every proxy between the sender and PHP.

* Caddy builds supporting expected_underscore_headers: add the line expected_underscore_headers HTTP_PAYLOAD_SIGNATURE inside the global servers block. Validate the Caddyfile before reloading. Limit forwarding to the webhook route.
* nginx: if the header is dropped, set underscores_in_headers on; in the relevant server context (check the default virtual host for the listener). Validate with nginx -t before reloading.
* Check the names of received headers without logging their values. A test POST with a dummy signature checks transport only. A missing or invalid signature is rejected before the invoice lookup. HTTP 200 alone does not prove signature verification. Check the signature verification log, payment amount, currency and order status on a dedicated test merchant. A repeat notification must not create another payment.

= Can I test on localhost? =

77 Pay rejects return URLs that point to localhost, private networks or `.local` hosts. Use a public hostname, for example through a tunnel, when testing.

== Changelog ==

= 1.2.4 =
* Avoid loading the cron schedule translation before WordPress initializes.
* Document the 77 Pay API, data sent during checkout and payment checks, and links to the User Agreement and Privacy Policy.

= 1.2.3 =
* Verify browser status requests with an order-specific nonce and the guest order key or account ownership.
* Resolve signed notifications by order ID from the 77 Pay API and verify the stored invoice ID.

= 1.2.2 =
* Restrict API requests to the 77 Pay HTTPS endpoint and disable redirects.
* Verify webhook signatures before parsing and validate invoice identifiers.
* Hold payments for review if the order total or currency changed.
* Load status checks through WordPress and use directory language packs.
* Declare the WooCommerce dependency.

= 1.2.1 =
* Align the package version with the 77 Pay plugin suite.

= 1.2.0 =
* Configure the API key and webhook public key in WooCommerce and check the connection from the settings page.
* Copy the webhook URL and see when the last signed notification arrived.
* Create a real USD 1 test order and reuse its open invoice while it awaits payment.
* Choose who covers the processing fee and customize invoice titles, descriptions and return URLs.
* Customize accepted currencies, payment deadlines and paid order status.

= 1.1.0 =
* Adaptive API checks on return, shared rate limits, and background reconciliation.

= 1.0.1 =
* Require matching amounts and currencies before automatic confirmation.
* Prefer HTTP_PAYLOAD_SIGNATURE and document proxy settings.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.2.2 =
The API destination is now fixed. If you previously used a custom endpoint, enter credentials for the production 77 Pay service before resuming checkout.
