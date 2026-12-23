=== 77 Pay for WooCommerce ===
Contributors: 77
Tags: woocommerce, payments, crypto, cryptocurrency, usdt, bitcoin
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept cryptocurrency payments in WooCommerce through 77 Pay invoices.

== Description ==

77 Pay for WooCommerce adds a redirect payment method to your store. At checkout the plugin creates a 77 Pay invoice for the order total in your store currency, sends the customer to the 77 Pay payment page and marks the order as paid as soon as 77 Pay confirms the payment.

* Invoices in the store fiat currency, converted to crypto at payment time, or fixed crypto amounts when the store currency is a crypto ticker.
* Restrict the cryptocurrencies a customer may pay with, or accept everything 77 Pay offers.
* Webhook notifications with RSA signature verification plus a five minute fallback check of pending orders, so payments are never lost when the webhook cannot reach the store.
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

Web servers such as nginx drop headers with underscores by default. Enable `underscores_in_headers on;` in the nginx server block, or leave the public key empty. The plugin always confirms the invoice status through the 77 Pay API, so the store stays protected either way.

= Can I test on localhost? =

77 Pay rejects return URLs that point to localhost, private networks or `.local` hosts. Use a public hostname, for example through a tunnel, when testing.

== Changelog ==

= 1.0.0 =
* Initial release.
