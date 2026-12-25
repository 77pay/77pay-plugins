# 77 Pay for PrestaShop

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Setup and compatibility

Payment module for PrestaShop 1.7.6+ and 8.x built on the 77 Pay public invoices API. The customer picks 77 Pay at checkout, the module creates the order in the "Awaiting 77 Pay payment" status, creates a public invoice and redirects to the 77 Pay payment page. The order status is driven by the API, never by the redirect alone.

## How it works

1. `controllers/front/validation.php` calls `validateOrder` with the module's own waiting status, inserts a row into `ps_pay77_invoice` (order, cart, random token, expected amount and currency), creates the invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and redirects to `payment_url`. If the invoice cannot be created the order is moved to the "payment failed" status with a private note.
2. 77 Pay calls the webhook `index.php?fc=module&module=pay77&controller=webhook`. The handler finds the row by `uid`, optionally verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order.
3. The return URLs point at `controller=return` with the order id and token, run the same API read and forward to the standard order confirmation page, or show a "payment not completed" page.
4. `controller=cron&token=<secret>` re-reads pending invoices of the last two days. PrestaShop has no scheduler, so add the URL shown in the module settings to a system cron every 5 to 15 minutes.

Status mapping (all statuses configurable in the module settings):

| Invoice status | Order status |
| --- | --- |
| `paid` | Payment accepted (`PS_OS_PAYMENT`), an order payment with the invoice id is recorded, customer notified |
| `past_due` | Canceled (`PS_OS_CANCELED`) |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | Payment error (`PS_OS_ERROR`) |
| other pending statuses | unchanged, private order message |

A paid invoice whose amount or currency does not match the order gets the "amount mismatch" status (default `PS_OS_ERROR`) with a private message explaining the difference.

## Installation

1. Build the zip with `bin/build-zip.sh` or zip the `pay77` folder.
2. Back office > Modules > Upload a module, then Configure.
3. Paste the API key of an approved merchant account, optionally the public key, tick accepted cryptocurrencies and review the order statuses. Saving runs a connection check.
4. Set the merchant account webhook URL and the cron URL shown on the settings page.

The module restricts itself to the currencies ticked in Modules > Payment > Preferences, as any PrestaShop payment module.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`; nginx drops it unless `underscores_in_headers on;` is set. The module checks several spellings and always falls back to the API read.

## Layout

```
pay77.php                          module: install (hooks, table, order status, config), settings form, payment option, order page hooks, startPayment
classes/Pay77Client.php            API client, signature verification, status constants
classes/Pay77Invoices.php          ps_pay77_invoice table access
classes/Pay77OrderSync.php         invoice status -> order status
controllers/front/validation.php   creates the order and the invoice, redirects
controllers/front/webhook.php      webhook endpoint
controllers/front/return.php       customer return, success or failure page
controllers/front/cron.php         pending invoices re-check, token protected
views/templates/...                payment option info, confirmation message, admin order card, failure page
```
