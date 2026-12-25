# 77 Pay for CS-Cart

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Setup and compatibility

Payment add-on `pay77` for CS-Cart 4.10+ (Store Builder and Multi-Vendor) built on the 77 Pay public invoices API. The customer picks 77 Pay at checkout, the add-on creates a public invoice, moves the order to the waiting status and redirects to the 77 Pay payment page. The order status is driven by the API, never by the redirect alone.

## How it works

1. The payment processor script `app/addons/pay77/payments/pay77.php` runs on `payments.process`: it writes a row into `cscart_pay77_invoices` (order, random token, expected amount and currency), creates the invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and `merchant_invoice_id` = order id, finishes the payment with the waiting status (Incomplete, `N`, by default, so the order is not counted as paid; the invoice id is stored in the order payment information) and sends the browser to `payment_url`. If the invoice cannot be created the order gets the failed status with the reason and CS-Cart offers to pay again.
2. 77 Pay calls the webhook `index.php?dispatch=payment_notification.notify&payment=pay77`. The script finds the row by `uid`, optionally verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order. The handler answers with a plain-text status (200/400/404/500).
3. The return URLs point at `payment_notification.return` with the order id and token; the script runs the same API read, shows a notification and hands over to `fn_order_placement_routines('route')`, which shows the order confirmation or, for failed statuses, the standard "pay again" flow.
4. CS-Cart has no scheduler for add-ons, so the same notification URL with `&pay77=cron&token=<cron token>` re-reads pending invoices of the last two days; add it to the hosting cron every 5 to 15 minutes. `&pay77=sync&order_id=<id>` re-checks one order.

Status mapping (all statuses configurable in the payment method):

| Invoice status | Order status |
| --- | --- |
| `paid` | Processed (`P`) by default, invoice id as transaction id |
| `past_due` | Cancelled (`I`) by default, only while the order is still waiting |
| `offer_not_found`, `trade_cancelled`, `init_trade_error`, `aml_fired` | Failed (`F`) by default, only while the order is still waiting |
| other pending statuses | unchanged, invoice status stored in the payment information |

A paid invoice whose amount or currency does not match the order gets the "mismatch" status (Awaiting call, `Y`, by default) and the difference is written to the order payment information.

The invoice is issued in the primary currency of the store; another active currency can be selected in the payment method, in which case the order total is converted with the CS-Cart exchange rate.

## Installation

1. Build the archive with `bin/build-zip.sh` or zip the `app`, `design` and `var` folders.
2. Add-ons > Manage add-ons > + > Upload & install. The installer creates the `cscart_pay77_invoices` table and registers the "77 Pay" payment processor.
3. Administration > Payment methods > +: name the method, pick "77 Pay" as the processor, fill in the API key of an approved merchant account, optionally the public key, the accepted cryptocurrencies, the order statuses and any long random cron token. Save and copy the webhook and cron URLs shown at the bottom of the form into the 77 Pay dashboard and the hosting cron.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`; nginx drops it unless `underscores_in_headers on;` is set. The add-on checks several spellings and always falls back to the API read.

## Layout

```
app/addons/pay77/addon.xml              add-on manifest (install/uninstall functions)
app/addons/pay77/func.php               install (table, payment processor), settings, invoice rows, API sync, status mapping, log
app/addons/pay77/payments/pay77.php     payment processor: invoice creation and redirect, webhook, customer return, cron and re-check
app/addons/pay77/lib/Pay77CsClient.php  API client, signature verification, status constants
design/backend/templates/addons/pay77/views/payments/components/cc_processors/pay77.tpl   payment method settings
var/langs/en/addons/pay77.po, var/langs/ru/addons/pay77.po                                translations
```
