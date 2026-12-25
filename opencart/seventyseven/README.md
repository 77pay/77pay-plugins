# 77 Pay for OpenCart 4

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Setup and compatibility

Payment extension for OpenCart 4.0.2.x built on the 77 Pay public invoices API. The customer confirms the order, is redirected to the 77 Pay payment page and comes back to the store. The order status is driven by the API, never by the redirect alone.

## How it works

1. On the confirm step the extension inserts a row into `oc_seventyseven_invoice` (order id, random token, expected amount and currency), creates a public invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and stores `uid`, `payment_url` and the invoice status. The order gets the "Awaiting payment" status and the customer is redirected to `payment_url`.
2. 77 Pay calls the webhook `index.php?route=extension/seventyseven/payment/seventyseven.callback`. The handler finds the row by `uid`, optionally verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order.
3. The return URLs (`seventyseven.success`, `seventyseven.fail`) carry the order id and the token, run the same API read and forward to `checkout/success` or `checkout/failure`.
4. An OpenCart cron job (`extension/seventyseven/cron/seventyseven`, hourly) re-reads invoices of pending orders from the last two days, so a lost webhook only delays the confirmation. Set up the OpenCart cron (`system/cron.php` or the URL shown in Extensions > Cron Jobs) for this to run.

Status mapping (all statuses configurable):

| Invoice status | Order status |
| --- | --- |
| `paid` | Paid (default Processing), customer notified |
| `past_due` | Invoice expired (default Canceled) |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | Payment failed (default Failed) |
| other pending statuses | unchanged, history note |

A paid invoice whose amount or currency does not match the order gets the "Amount mismatch" status with a note.

## Installation

1. Build the package with `bin/build-zip.sh` or zip `install.json`, `admin`, `catalog` and `system` into `seventyseven.ocmod.zip`.
2. Admin > Extensions > Installer: upload the zip, then Extensions > Extensions > Payments: install and edit 77 Pay.
3. Paste the API key of an approved merchant account, optionally the public key, pick accepted cryptocurrencies and order statuses. Saving runs a connection check.
4. Set the merchant account webhook URL shown on the settings page.

Installing creates the `oc_seventyseven_invoice` table and the cron job. Saving the settings re-creates the table and the cron job if they are missing, which repairs stores installed with a build where the install hook was skipped (checkout failed with `Table 'oc_seventyseven_invoice' doesn't exist`).

## Merchant setup

Same as for the WooCommerce plugin: approved merchant account, API key (`mck_...`, shown once), webhook URL, optional RSA key pair for signatures.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`; nginx drops it unless `underscores_in_headers on;` is set. The extension checks several spellings and always falls back to the API read.

## Layout

```
install.json
admin/controller/payment/seventyseven.php      settings form, save with connection check, install/uninstall (table + cron)
admin/model/payment/seventyseven.php           oc_seventyseven_invoice table
admin/view/template/payment/seventyseven.twig
catalog/controller/payment/seventyseven.php    confirm, callback, success, fail
catalog/controller/cron/seventyseven.php       hourly sync of pending invoices
catalog/model/payment/seventyseven.php         getMethods, invoice creation, status mapping
system/library/seventyseven/client.php         API client, signature verification, status constants
```

Lint: `find . -name '*.php' -print0 | xargs -0 -n1 php -l`.
