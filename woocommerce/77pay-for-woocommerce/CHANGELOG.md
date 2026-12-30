# 1.2.4
* Document the 77 Pay API, data sent during payment processing and links to the User Agreement and Privacy Policy.
* Defer cron schedule translation until WordPress initializes.

# 1.2.3
* Verify browser status requests with an order-specific nonce and the guest order key or account ownership.
* Resolve signed notifications by order ID from the 77 Pay API and verify the stored invoice ID.

# 1.2.2

* Restrict API requests to the 77 Pay HTTPS endpoint and disable redirects.
* Verify webhook signatures before parsing and validate invoice identifiers.
* Hold payments for review if the order total or currency changed.
* Load status checks through WordPress and use directory language packs.
* Declare the WooCommerce dependency.

# 1.2.1

* Align the package version with the 77 Pay plugin suite.

# 1.2.0

* Configure the API key and webhook public key in WooCommerce and check the connection from the settings page.
* Copy the webhook URL and see when the last signed notification arrived.
* Create a real USD 1 test order and reuse its open invoice while it awaits payment.
* Choose who covers the processing fee and customize invoice titles, descriptions and return URLs.
* Customize accepted currencies, payment deadlines and paid order status.

# 1.1.0

* Adaptive API checks on customer return and scheduled reconciliation.
* Shared request budget and Retry-After handling for HTTP 429.
* Signed notification support through proxies with underscore headers.
* Payment reconciliation uses the current invoice and local order records.
