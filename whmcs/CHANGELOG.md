# 1.2.1

* Choose accepted cryptocurrencies, invoice lifetime and who pays the processing fee.
* Customize invoice titles, descriptions and success and failure URLs.
* Group gateway settings, mark required fields and improve the currency selector on narrow screens.
* Use the configured invoice lifetime for test links and optionally log diagnostics to the WHMCS Activity Log.

# 1.2.0

* Configure both merchant keys in WHMCS and copy the webhook URL from the gateway settings.
* Check API access, public key format and signed webhook delivery. A manual connection test can create a real 1 USD invoice.
* Retry interrupted payment posting through WHMCS cron, signed notifications or customer returns with duplicate transaction checks.
* Update the Apps & Integrations listing, logo and support links.

# 1.1.0

* Adaptive API checks on customer return and scheduled reconciliation.
* Shared request budget and Retry-After handling for HTTP 429.
* Signed notification support through proxies with underscore headers.
* Payment reconciliation uses the current invoice and local order records.
