# 1.2.3

Added a connection panel, verified webhook timestamp and reusable USD 1 test order. Fixed the API endpoint and added a check against changed order totals.

# 1.2.2

* Use Magento autoloading and response objects on the payment return page.
* Limit verified webhook handling to the current synchronization call.

# 1.2.1

* Test saved API access and RSA key format without creating an invoice.
* Verify incoming notifications with the public key for the order’s store.
* Configure invoice templates, payment options and return URLs in the gateway settings.

# 1.1.0

* Adaptive API checks on customer return and scheduled reconciliation.
* Shared request budget and Retry-After handling for HTTP 429.
* Signed notification support through proxies with underscore headers.
* Payment reconciliation uses the current invoice and local order records.
