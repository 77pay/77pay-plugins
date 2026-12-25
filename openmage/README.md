# 77 Pay 1.1.0 · openmage

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Setup and compatibility

Merge app/ into the OpenMage root, clear cache and enable 77 Pay in System > Configuration > Payment Methods. Set PAY77_KEY in the process environment. Use the standard checkout and matching order and base currencies. Target OpenMage 20.19.6.
Callback path /pay77/index/notify/ including the trailing slash. Check routing if rewrites are disabled.
Run every minute as the PHP user with an overlap lock
    * * * * * flock -n /private/om77.lock php /path/to/store/app/code/local/Pay77/Gateway/Model/cron77.php
The server must be able to POST to its public callback with ?pay77_poll=1. Each job uses a one-time token and reads the invoice from the API.

Use PHP 8.1+ compatible with your CMS, cURL, PDO SQLite, JSON and OpenSSL. Set these environment variables for both PHP and CLI.
* PAY77_DIR points to a persistent private directory outside the web root, mode 0700. Use a separate directory per store. Back up the SQLite database.
* PAY77_PEM points to a readable public PEM file for this merchant.
* PAY77_FAST_URL is the full HTTPS callback URL below, including any store prefix and without query parameters. Allow GET for payment return and POST for notifications. Exclude the endpoint from caches and redact query strings in logs. Return links expire in seven days. The scheduled job continues to check pending invoices.
Use the live 77 Pay service only with merchant approval. One-time payments only. Review bills in state review manually. Do not delete ledger entries.


## Webhook and recovery
Use a dedicated merchant and HTTPS. Configure its public PEM key. Keep API keys outside the archive. Send POST requests directly to the configured callback without login, redirects or a browser challenge. Preserve the raw request body and the header HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE. A header named Payload-Signature appears as HTTP_PAYLOAD_SIGNATURE. Check header names only. Do not log signature values, tokens, private URLs or request bodies. For Caddy versions supporting expected_underscore_headers, allow HTTP_PAYLOAD_SIGNATURE in the servers configuration. Verify delivery through the public proxy.

Browser checks use the server API. The background task must run even when the customer closes the tab. Run PHP and cron as the same account on a single node. Set PAY77_LOCK_DIR to a private writable directory outside the web root, shared by those processes. The default local read budget is 45 per minute. A 429 pauses reads for at least 10 seconds, longer when Retry-After requires it. Reconcile any ambiguous posting against both systems before taking action. Never ask a customer to pay a second time to fix delivery.

## Upgrade and verification
Back up code, database, configuration and private state. Replace only this module and preserve existing invoice records. First test on an isolated copy. Confirm the on-screen amount and currency, then verify one local posting, delivery of the signed paid notification, duplicate handling, and background recovery with the browser closed. Check logs for rate limits. Restore the previous code and reconcile changes if rollback is needed. Do not restore an old payment database over live postings.

Invalid or missing webhook signatures are rejected. Only the API can confirm a payment. Replace /private and /path/to with paths owned by the service account. Ensure the cron environment has the same variables as web PHP.
