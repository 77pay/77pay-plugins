# 77 Pay for OpenCart 4

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

## Install 77 Pay 1.2.3

Tested with OpenCart 4.0.2.3 and PHP 8.2. English and Russian translations are included.

1. Back up your store. Download [seventyseven.ocmod.zip](../../releases/1.2.3/seventyseven.ocmod.zip?raw=true) or use the [OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=53199). Keep the exact filename so OpenCart installs the extension under `extension/seventyseven`.
2. In **Extensions → Installer**, upload the ZIP without extracting it and install it. In **Extensions → Extensions → Payments**, install **77 Pay** and click **Edit**.
3. Enter the API key and the full PEM webhook public key from the same approved 77 Pay merchant account. Save the settings. Saving checks API access by listing invoices.
4. Copy the webhook URL shown in OpenCart to that account in the 77 Pay dashboard. Use a separate account if another integration already uses its webhook. Preserve the raw request body and signature header through your proxy.
5. Choose the cryptocurrencies, fee payer, invoice lifetime and order statuses. Enable the gateway when ready. Configure OpenCart cron to run every minute and check that **Sync pending 77 Pay invoices** is enabled.

## Verify the connection

**Test connection creates a real USD 1 order and invoice.** Payment is optional. Save any changes before testing. An open test is reused. If a request times out or returns an error, check the last OpenCart order and the 77 Pay dashboard before retrying.

Check **API connection**, **Webhook public key** and **Webhook** separately. A successful API check does not confirm webhook delivery. A paid test should show one transition to the configured paid order status. Verify the signed notification in the connection panel.

## How payment confirmation works

Customers pay on the hosted 77 Pay page. The webhook handler checks the signature and fetches the invoice through the API. Returning to the store also triggers an API check. A browser redirect alone does not confirm payment.

The scheduled job checks up to 50 recent pending invoices from the last two days per run. Paid invoices must match the expected amount and currency. Review mismatches manually before fulfillment. Both `expired` and `past_due` use the configured expired status.

[Setup guide](https://docs.77.me/plugins/opencart/) · [SHA-256 checksums](../../releases/1.2.3/COMMERCE-SHA256SUMS.txt)

## Build from source

Run `bash bin/build-zip.sh` from this directory. The output is `dist/seventyseven.ocmod.zip`. For the tested binary, download the published archive above.
