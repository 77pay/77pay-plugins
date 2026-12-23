# 77 Pay for Magento 2

Payment module `Pay77_Payment` for Magento Open Source / Adobe Commerce 2.4.4+ (PHP 8.1–8.5, depending on the Magento release) built on the 77 Pay public invoices API. The customer picks 77 Pay at checkout, the order is placed in the "Pending Payment" state, the module creates a public invoice and redirects to the 77 Pay payment page. The order status is driven by the API, never by the redirect alone.

## How it works

1. The checkout renderer places the order through the standard `placeOrder` flow; the gateway `initialize` command puts the order into `pending_payment` and suppresses the order confirmation e-mail. The browser is then sent to `pay77/redirect`, which inserts a row into `pay77_invoice` (order, random token, expected amount and currency), creates the invoice through `POST /v1/invoices/public` with the `X-API-KEY` header and redirects to `payment_url`. If the invoice cannot be created the order is cancelled with a comment, the quote is restored and the customer is back in the cart with the error.
2. 77 Pay calls the webhook `pay77/webhook`. The handler finds the row by `uid`, optionally verifies the RSA-SHA256 signature and re-reads the invoice through `GET /v1/invoices/public/INV<uid>`. Only the API response changes the order.
3. The return URLs point at `pay77/result` with the order increment id and token, run the same API read and forward to the standard success page, or restore the quote and show a "payment not completed" message.
4. The cron job `pay77_sync_pending` (every 5 minutes, group `default`) re-reads pending invoices of the last two days, so a webhook that never arrives only delays the confirmation. Magento cron must be running.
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

Manual: build the archive with `bin/build-zip.sh` and unpack it into the Magento root (it contains `app/code/Pay77/Payment`), then run the same `bin/magento` commands.

Then in Stores > Configuration > Sales > Payment Methods > 77 Pay: enable the method, paste the API key of an approved merchant account, optionally the webhook public key, tick the accepted cryptocurrencies and review the actions. Copy the webhook URL shown at the bottom of the section into the merchant account settings in the 77 Pay dashboard.

## Constraints imposed by the API

* Return URLs must be absolute `http(s)` URLs shorter than 500 characters and must not point at localhost, private ranges or `.local`/`.internal` hosts.
* The signature header is sent as `HTTP_PAYLOAD_SIGNATURE`; nginx drops it unless `underscores_in_headers on;` is set. The module checks several spellings and always falls back to the API read.

## Layout

```
registration.php, composer.json, etc/module.xml   module registration
etc/config.xml, etc/payment.xml, etc/di.xml       method defaults, payment group, gateway adapter, command pool, logger
etc/adminhtml/system.xml                          settings
etc/db_schema.xml                                 pay77_invoice table
etc/crontab.xml                                   pending invoices re-check
etc/frontend/routes.xml, etc/adminhtml/routes.xml pay77 front name for storefront and admin
Gateway/Command/Initialize.php                    pending_payment state on order placement
Model/Config.php                                  settings accessor
Model/Client.php                                  API client, signature verification, status constants
Model/InvoiceStore.php                            pay77_invoice table access
Model/InvoiceManager.php                          invoice creation for an order
Model/OrderSync.php                               invoice status -> order state, Magento invoice, e-mails
Model/Ui/ConfigProvider.php                       checkout config (title, description, redirect and logo URLs)
Controller/Redirect/Index.php                     creates the invoice, redirects
Controller/Webhook/Index.php                      webhook endpoint (CSRF exempt)
Controller/Result/Index.php                       customer return
Controller/Adminhtml/Order/Sync.php               manual re-check from the order view
Plugin/OrderViewButton.php                        the button on the order view
Cron/SyncPending.php                              cron job
Block/Info.php                                    payment info block (order view, e-mails)
Block/Adminhtml/System/Config/WebhookUrl.php      webhook URL field
view/frontend/...                                 checkout renderer, template, logo
i18n/                                             en_US, ru_RU
```
