# 77 Pay for WooCommerce 1.2.1

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## How it works

1. `process_payment` creates a public invoice through `POST /v1/invoices/public` with the `X-API-KEY` header. The order total goes out as a fiat invoice in the store currency, or as a crypto invoice when the store currency is a crypto ticker known to 77 Pay.
2. The invoice `uid`, `payment_url` and the expected amount are stored in order meta and the customer is redirected to `payment_url`.
3. 77 Pay calls the webhook URL of the merchant account (`/?wc-api=pay77`) when the invoice changes state. The handler verifies the RSA-SHA256 signature, looks the order up by `uid` and then re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response drives the order status.
4. The order-received page and a WP-Cron job (every minute, pending orders) do the same API read, so a lost webhook only delays the confirmation.

Status mapping:

| Invoice status | Order |
| --- | --- |
| `paid` | `payment_complete()`, then Processing or Completed |
| `past_due` | Cancelled |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | Failed |
| `created`, `trade_initiated`, `searching_transaction`, `awaiting_*` | stays Pending, note on change |

A paid invoice whose amount or currency does not match the order puts the order On hold with an explanatory note.

## Merchant setup

1. Create a merchant account in the 77 Pay dashboard and wait for approval. Invoices cannot be created for accounts that are not approved.
2. Generate an API key for the account. The key starts with `mck_` and is displayed once.
3. Set the webhook URL of the account to the URL shown in the plugin settings, e.g. `https://shop.example/?wc-api=pay77`.
4. Generate the RSA key pair for the account and download the public key. Paste it into the plugin to verify webhook signatures.

## Store setup

WooCommerce > Settings > Payments > 77 Pay:

| Setting | Meaning |
| --- | --- |
| Enable 77 Pay at checkout | Checked by default on first setup. Both keys are required for checkout. |
| API key | Merchant account API key |
| Webhook public key | Required PEM public key for signature checks |
| Accepted cryptocurrencies | Sent as `accepted_crypto` on fiat invoices; empty means everything 77 Pay offers |
| Invoice lifetime | `expiration_time` in minutes, 5 to 1440 |
| Order status after payment | Processing or Completed |
| Success URL | Optional HTTPS destination after payment. Also sets the payment page return button. |
| Fail URL | Optional HTTPS destination after failure. |
| API base URL | `https://app.77.me/api` by default; change for staging |
| Debug log | Logs requests and webhooks to WooCommerce > Status > Logs, source `pay77` |

Saving the settings performs a connection check with the API key.

## Subscriptions

The gateway does not store payment methods, so WooCommerce Subscriptions has to be allowed to bill renewals manually: WooCommerce > Settings > Subscriptions > Accept Manual Renewals. Each renewal order is then paid through a fresh 77 Pay invoice.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The paid button URL must be shorter than 250 characters.
## Webhook transport and verification

Use the exact HTTPS webhook URL from the gateway settings. Allow POST there without a browser challenge, login or redirect. Keep the original request body intact and paste the merchant's PEM public key into the gateway. Never upload a private key.

77 Pay sends HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE in $_SERVER. The plugin also accepts Payload-Signature and X-Payload-Signature. Forward only one spelling. Check every proxy between the sender and PHP.

* Caddy builds supporting expected_underscore_headers: add the line expected_underscore_headers HTTP_PAYLOAD_SIGNATURE inside the global servers block. Validate the Caddyfile before reloading. Limit forwarding to the webhook route.
* nginx: if the header is dropped, set underscores_in_headers on; in the relevant server context (check the default virtual host for the listener). Validate with nginx -t before reloading.
* Check the names of received headers without logging their values. A test POST with a dummy signature checks transport only. A missing or invalid signature is rejected before the invoice lookup. HTTP 200 alone does not prove signature verification. Check the signature verification log, payment amount, currency and order status on a dedicated test merchant. A repeat notification must not create another payment.

## Hooks

* `pay77_invoice_payload` filters the invoice payload before it is sent, receives `($payload, $order)`.
* `pay77_gateway_icon` filters the icon URL shown at checkout.


## Webhook and recovery
Use a dedicated merchant and HTTPS. Configure its public PEM key. Keep API keys outside the archive. Send POST requests directly to the configured callback without login, redirects or a browser challenge. Preserve the raw request body and the header HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE. A header named Payload-Signature appears as HTTP_PAYLOAD_SIGNATURE. Check header names only. Do not log signature values, tokens, private URLs or request bodies. For Caddy versions supporting expected_underscore_headers, allow HTTP_PAYLOAD_SIGNATURE in the servers configuration. Verify delivery through the public proxy.

Browser checks use the server API. The background task must run even when the customer closes the tab. Run PHP and cron as the same account on a single node. The default lock directory is under the system temporary directory. Optionally set PAY77_LOCK_DIR to a private writable directory shared by those processes. The default local read budget is 45 per minute. A 429 pauses reads for at least 10 seconds, longer when Retry-After requires it. Reconcile any ambiguous posting against both systems before taking action. Never ask a customer to pay a second time to fix delivery.

## Upgrade and verification
Back up code, database, configuration and private state. Replace only this module and preserve existing invoice records. First test on an isolated copy. Confirm the on-screen amount and currency, then verify one local posting, delivery of the signed paid notification, duplicate handling, and background recovery with the browser closed. Check logs for rate limits. Restore the previous code and reconcile changes if rollback is needed. Do not restore an old payment database over live postings.

A missing or invalid webhook signature is rejected. Orders can still be reconciled by WP-Cron.

Enable WP-Cron or have the system scheduler run wp cron event run --due-now every minute. Check the pay77_sync_pending_orders event after updating.
