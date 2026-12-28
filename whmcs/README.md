# 77 Pay for WHMCS · 1.2.1

| Tested WHMCS versions | 77 Pay 1.2.1 |
| --- | --- |
| 9.1.3, 8.13.9, 8.9.0, 7.10.3 | [Download ZIP](../releases/1.2.1/77pay-whmcs-1.2.1.zip?raw=true) |
| 6.3.2 | [Download ZIP for WHMCS 6](../releases/1.2.1/77pay-whmcs-6-1.2.1.zip?raw=true) |

[SHA-256 checksums](../releases/1.2.1/WHMCS-SHA256SUMS.txt)

Install only the package for your version. Each listed version passed a live USD 1 payment test with a signed webhook and one transaction in WHMCS. Other versions have not been verified with this release.

Back up the files and database before upgrading. Merge modules/ and includes/ into WHMCS. When upgrading, back up and remove modules/gateways/Pay77Ledger.php. On WHMCS 6, open Setup → Payments → Payment Gateways and activate 77 Pay. On versions with Apps & Integrations, search for 77 Pay and select Activate, then open Payment Gateways. The webhook path is modules/gateways/callback/pay77.php. WHMCS cron handles reconciliation.

Enter the API key and complete RSA public key (PEM) for one approved merchant in the gateway settings. Save and reopen the form. Register the public HTTPS webhook URL in the merchant dashboard. Preserve the signature header and raw body. Never upload a private key.

New installations use the CMS database and need permission to create tables, PHP OpenSSL and cURL. No payment-specific server variables or key files are required. Keep the standard CMS scheduler running. Existing installations with PAY77_DIR continue using the original SQLite database. Preserve that directory and its configuration until pending payments have been reconciled and migrated.

A confirmed payment awaiting local recording stays in posting. WHMCS cron, a signed notification or a valid customer return can retry. Each attempt locks the invoice and checks the WHMCS transaction ID, amount, gateway, invoice and client on the primary database. If the matching transaction exists but the invoice is still unpaid, the module waits for reconciliation without submitting another payment. Conflicts require manual review. Upgrading does not reopen older review records.

Test connection checks the saved API credentials and PEM format. With a public HTTPS callback, USD enabled and administrator permissions for gateways, invoices and adding clients, a successful manual check creates a dedicated WHMCS client and a real 1 USD invoice. This can affect reports and trigger third-party automation. Payment is optional. Saving settings and loading the page never initiate a test. Repeat checks reuse an outstanding test. If the customer covers the processing fee, the checkout total increases. After payment, wait one minute and refresh the page. Clicking Test connection on the completed test starts another 1 USD invoice for the same test client. If the result is uncertain, reconcile in both systems before attempting another charge.

Payment options apply to new invoices. Select accepted cryptocurrencies, a lifetime of 5–1440 minutes and who pays the processing fee. Invoice titles and descriptions support `{order_id}`, `{store_name}`, `{amount}` and `{currency}`.

Leave Success URL and Fail URL blank for the default behavior. For custom pages, use HTTPS URLs such as `https://shop.example/thanks?order={order_id}` and `https://shop.example/retry?order={order_id}`. The gateway substitutes the WHMCS invoice number. Verify access before showing invoice details. A browser redirect alone never confirms payment.
