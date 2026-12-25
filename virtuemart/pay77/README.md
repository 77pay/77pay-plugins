# 77 Pay for VirtueMart

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Setup and compatibility

Payment plugin `plg_vmpayment_pay77` for VirtueMart 4.x on Joomla 4 and 5 (VirtueMart 4.6 also runs on Joomla 3.10) built on the 77 Pay public invoices API. The customer picks 77 Pay at checkout, the order is stored in the waiting status, the plugin creates a public invoice and redirects to the 77 Pay payment page. The order status is driven by the API, never by the redirect alone.

## How it works

1. `plgVmConfirmedOrder` writes a row into `#__virtuemart_payment_plg_pay77` (order, random token, expected amount and currency in the payment currency), creates the invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and `merchant_invoice_id` = order number, moves the order to the waiting status (customer notified) and redirects to `payment_url`. If the invoice cannot be created the order gets the failed status with a comment and the customer is back in the cart with the error.
2. 77 Pay calls the webhook `index.php?option=com_virtuemart&view=pluginresponse&task=pluginnotification&tmpl=component`. `plgVmOnPaymentNotification` finds the row by `uid`, optionally verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order. The handler answers with a plain-text status (200/400/404/500) and closes the request.
3. The return URLs point at `task=pluginresponsereceived` with the order number, method id and token; `plgVmOnPaymentResponseReceived` runs the same API read, empties the cart when the invoice is paid or still pending and shows the failure text with a link back to the cart otherwise.
4. VirtueMart has no scheduler, so the same notification URL with `&pay77=cron&token=<cron token>` re-reads pending invoices of the last two days; add it to the hosting cron every 5 to 15 minutes. The order view in the administrator shows the invoice, its last status, the payment page and a token-protected re-check link (`&pay77=sync&on=<order number>`).

Status mapping (all statuses configurable in the payment method):

| Invoice status | Order status |
| --- | --- |
| `paid` | "Confirmed" (`C`) by default, customer notified |
| `past_due` | "Cancelled" (`X`) by default, only while the order is still waiting |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | "Cancelled" (`X`) by default, only while the order is still waiting |
| other pending statuses | unchanged, order history comment |

A paid invoice whose amount or currency does not match the order gets the "mismatch" status (waiting by default) and the difference is written to the order history.

## Installation

1. Build the zip with `bin/build-zip.sh` (or zip `pay77.php`, `pay77.script.php`, `pay77.xml`, `pay77/`, `language/`).
2. System > Install > Extensions, upload the zip. The installer copies the logo to `images/virtuemart/payment/pay77.png`.
3. VirtueMart > Shop > Payment Methods > New: name the method, pick "77 Pay (cryptocurrency)" as the payment method, publish it and save once (this creates the plugin table).
4. On the Configuration tab paste the API key of an approved merchant account, optionally the public key, tick the accepted cryptocurrencies, enter any long random cron token and review the order statuses. Save and copy the webhook and cron URLs shown in the "Endpoints" row into the 77 Pay dashboard and the hosting cron.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`; nginx drops it unless `underscores_in_headers on;` is set. The plugin checks several spellings and always falls back to the API read.

## Layout

```
pay77.php                       plugin: confirmed order, webhook, customer return, cancel, cron and re-check, order views
pay77.xml                       manifest and payment method configuration
pay77.script.php                installer script (copies the logo)
pay77/helpers/client.php        API client, signature verification, status constants
pay77/fields/pay77crypto.php    accepted cryptocurrencies list (from the API, fallback list)
pay77/fields/pay77urls.php      webhook and cron URLs in the method configuration
pay77/assets/images/pay77.png   logo
language/                       en-GB, ru-RU
```
