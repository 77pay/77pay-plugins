# 77 Pay for WooCommerce

WooCommerce payment gateway built on the 77 Pay public invoices API. The customer is redirected to the 77 Pay payment page, pays in crypto and comes back to the store. The order is confirmed from the API, never from the redirect alone.

## How it works

1. `process_payment` creates a public invoice through `POST /v1/invoices/public` with the `X-API-KEY` header. The order total goes out as a fiat invoice in the store currency, or as a crypto invoice when the store currency is a crypto ticker known to 77 Pay.
2. The invoice `uid`, `payment_url` and the expected amount are stored in order meta and the customer is redirected to `payment_url`.
3. 77 Pay calls the webhook URL of the merchant account (`/?wc-api=pay77`) when the invoice changes state. The handler looks the order up by `uid`, optionally verifies the RSA-SHA256 signature and then re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response drives the order status.
4. The order-received page and a WP-Cron job (every five minutes, pending orders of the last two days) do the same API read, so a lost webhook only delays the confirmation.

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
4. Optionally generate the RSA key pair for the account and download the public key. Paste it into the plugin to verify webhook signatures.

## Store setup

WooCommerce > Settings > Payments > 77 Pay:

| Setting | Meaning |
| --- | --- |
| API base URL | `https://77.me/api` by default; change for staging |
| API key | Merchant account API key |
| Webhook public key | Optional PEM public key for signature checks |
| Accepted cryptocurrencies | Sent as `accepted_crypto` on fiat invoices; empty means everything 77 Pay offers |
| Invoice lifetime | `expiration_time` in minutes, 5 to 1440 |
| Order status after payment | Processing or Completed |
| Debug log | Logs requests and webhooks to WooCommerce > Status > Logs, source `pay77` |

Saving the settings performs a connection check with the API key.

## Subscriptions

The gateway does not store payment methods, so WooCommerce Subscriptions has to be allowed to bill renewals manually: WooCommerce > Settings > Subscriptions > Accept Manual Renewals. Each renewal order is then paid through a fresh 77 Pay invoice.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The paid button URL must be shorter than 250 characters.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`. nginx drops such headers unless `underscores_in_headers on;` is set. The plugin checks several header spellings and falls back to the API read when the signature is missing.

## Hooks

* `pay77_invoice_payload` filters the invoice payload before it is sent, receives `($payload, $order)`.
* `pay77_gateway_icon` filters the icon URL shown at checkout.
