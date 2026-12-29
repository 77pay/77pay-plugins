# 77 Pay 1.2.3 for Magento 2

Payment module `Pay77_Payment` for Magento Open Source / Adobe Commerce 2.4.4+ (PHP 8.1–8.5, depending on the Magento release) built on the 77 Pay public invoices API. The customer picks 77 Pay at checkout, the order is placed in the "Pending Payment" state, the module creates a public invoice and redirects to the 77 Pay payment page. The order status is driven by the API, never by the redirect alone.

## How it works

1. The checkout renderer places the order through the standard `placeOrder` flow; the gateway `initialize` command puts the order into `pending_payment` and suppresses the order confirmation e-mail. The browser is then sent to `pay77/redirect`, which inserts a row into `pay77_invoice` (order, random token, expected amount and currency), creates the invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and redirects to `payment_url`. If the invoice cannot be created the order is cancelled with a comment, the quote is restored and the customer is back in the cart with the error.
2. 77 Pay calls the webhook `pay77/webhook`. The handler finds the row by `uid`, verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order.
3. The return URLs point at `pay77/result` with the order increment id and token, run the same API read and forward to the standard success page, or restore the quote and show a "payment not completed" message.
4. The cron job `pay77_sync_pending` (every minute, group `default`) re-reads pending invoices, so a webhook that never arrives only delays the confirmation. Magento cron must be running.
5. The order view in the admin gets a "Re-check 77 Pay invoice" button (ACL `Pay77_Payment::sync`); the payment block shows the invoice id, its last status and the payment page URL.

Status mapping (actions configurable in Stores > Configuration > Sales > Payment Methods > 77 Pay):

| Invoice status | Order |
| --- | --- |
| `paid` | offline Magento invoice with the 77 Pay invoice id as transaction id, state `processing`, order and invoice e-mails sent |
| `past_due` | cancelled (default) or left as is with a comment |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | cancelled (default) or left as is with a comment |
| other pending statuses | unchanged, status history comment |

A paid invoice whose amount or currency does not match the order is never invoiced automatically: the order is put on hold (default) or left as is, and the difference is written to the status history.

## Installation

For Magento Open Source 2.4.9 use PHP 8.5. Use the PHP version supported by your installed Magento release.

Composer (from a configured repository):

```bash
composer require pay77/module-payment
bin/magento module:enable Pay77_Payment
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f
bin/magento cache:flush
```

For a manual installation, extract `77pay-magento2-1.2.3.zip` at the Magento root and run the same `bin/magento` commands. The separate Adobe Commerce Marketplace ZIP contains composer.json at its root. Install only one package.

Then in Stores > Configuration > Sales > Payment Methods > 77 Pay: enable the method, paste the API key of an approved merchant account, the complete RSA webhook public key for the same merchant, tick the accepted cryptocurrencies and review the actions. Copy the webhook URL shown below the public key into the merchant account settings in the 77 Pay dashboard.

Save the configuration and select **Test connection** at default or website scope. This checks saved keys and creates a real USD 1 virtual order and invoice for the default store view with a public HTTPS webhook, USD base and default currencies and permission to create orders. Open tests are reused. Payment is optional. Refresh one minute after payment. The next click after completion starts a new test. A signed webhook confirms that the public key matches. Custom Success URL and Fail URL settings accept public HTTPS pages with an optional `{order_id}` in the path or query. Leave them blank to use the standard return flow.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
## Webhook transport and verification

Use the exact HTTPS webhook URL from the gateway settings. Allow POST there without a browser challenge, login or redirect. Keep the original request body intact and paste the merchant's PEM public key into the gateway. Never upload a private key.

77 Pay sends HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE in $_SERVER. The plugin also accepts Payload-Signature and X-Payload-Signature. Forward only one spelling. Check every proxy between the sender and PHP.

* Caddy builds supporting expected_underscore_headers: add the line expected_underscore_headers HTTP_PAYLOAD_SIGNATURE inside the global servers block. Validate the Caddyfile before reloading. Limit forwarding to the webhook route.
* nginx: if the header is dropped, set underscores_in_headers on; in the relevant server context (check the default virtual host for the listener). Validate with nginx -t before reloading.
* Check the names of received headers without logging their values. A test POST with a dummy signature checks transport only. For a known invoice, a missing or invalid signature returns HTTP 403 before the API lookup. HTTP 200 alone does not prove signature verification. Check the signature verification log, payment amount, currency and order status on a dedicated test merchant. A repeat notification must not create another payment.



## Webhook and recovery
Use a dedicated merchant and HTTPS. Configure its public PEM key. Keep API keys outside the archive. Send POST requests directly to the configured callback without login, redirects or a browser challenge. Preserve the raw request body and the header HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE. A header named Payload-Signature appears as HTTP_PAYLOAD_SIGNATURE. Check header names only. Do not log signature values, tokens, private URLs or request bodies. For Caddy versions supporting expected_underscore_headers, allow HTTP_PAYLOAD_SIGNATURE in the servers configuration. Verify delivery through the public proxy.

Browser checks use the server API. The background task must run even when the customer closes the tab. Run PHP and cron as the same account on a single node. By default both processes use a private subdirectory of the system temporary directory. If they use different temporary directories, configure a shared private PAY77_LOCK_DIR outside the web root. The default local read budget is 45 per minute. A 429 pauses reads for at least 10 seconds, longer when Retry-After requires it. Reconcile any ambiguous posting against both systems before taking action. Never ask a customer to pay a second time to fix delivery.

## Upgrade and verification
Back up code, database, configuration and private state. Replace only this module and preserve existing invoice records. First test on an isolated copy. Confirm the on-screen amount and currency, then verify one local posting, delivery of the signed paid notification, duplicate handling, and background recovery with the browser closed. Check logs for rate limits. Restore the previous code and reconcile changes if rollback is needed. Do not restore an old payment database over live postings.

A failed webhook does not stop independent scheduled checks.

Run bin/magento cron:run every minute as the filesystem owner or use the existing Magento cron installation. Check pay77_sync_pending in cron_schedule.
