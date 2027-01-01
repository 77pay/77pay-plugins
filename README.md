# 77 Pay plugins

Customers choose a cryptocurrency and network on the [77 Pay](https://77.me) payment page. You can enable automatic conversion to stablecoins to reduce exposure to price swings.

- **Processing fees** range from **0.3% to 1%** per transaction. The minimum payment is the equivalent of USD 1.
- **Supported assets** include Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX) and DAI.
- **Networks** include Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum and TON. Available networks depend on the asset and merchant settings.

The plugins are free to install.

## WooCommerce, Magento 2 and OpenCart

| Platform | Setup | Download |
| --- | --- | --- |
| WooCommerce 1.2.4 | [Guide](woocommerce/77pay-for-woocommerce/) | [WordPress plugin ZIP](releases/1.2.4/77pay-woocommerce-1.2.4.zip?raw=true) |
| Magento 2 1.2.3 | [Guide](magento/pay77/) | [Manual installation ZIP](releases/1.2.3/77pay-magento2-1.2.3.zip?raw=true) · [Composer package](releases/1.2.3/pay77-module-payment-1.2.3.zip?raw=true) |
| OpenCart 1.2.3 | [Guide](opencart/seventyseven/) | [Installer ZIP](releases/1.2.3/seventyseven.ocmod.zip?raw=true) · [OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=53199) |

SHA-256 checksums · [WooCommerce](releases/1.2.4/COMMERCE-SHA256SUMS.txt) · [Magento 2 and OpenCart](releases/1.2.3/COMMERCE-SHA256SUMS.txt)

Install one Magento package only. The manual archive includes the app/code path. The Composer package has composer.json at the root.

## WHMCS 1.2.1

| Tested WHMCS versions | 77 Pay 1.2.1 |
| --- | --- |
| 9.1.3, 8.13.9, 8.9.0, 7.10.3 | [Download ZIP](releases/1.2.1/77pay-whmcs-1.2.1.zip?raw=true) |
| 6.3.2 | [Download ZIP for WHMCS 6](releases/1.2.1/77pay-whmcs-6-1.2.1.zip?raw=true) |

[SHA-256 checksums](releases/1.2.1/WHMCS-SHA256SUMS.txt)

Install only the package for your version. Each listed version passed a live USD 1 payment test with a signed webhook and one transaction in WHMCS. Other versions have not been verified with this release.

[Setup and upgrade guide](whmcs/) · [WHMCS 6 source](whmcs6/)

## 1.1.0 downloads (previous release for WHMCS, Magento and WooCommerce)

Choose the ZIP for your store. The [checksums](releases/1.1.0/SHA256SUMS.txt) cover the seven packages below. Back up the store and test on a staging copy before enabling live payments.

| Platform | Installation and source | Download |
| --- | --- | --- |
| WooCommerce | [Guide](https://github.com/77pay/77pay-plugins/tree/4a161bf880e30697862a9e4840fcf72f7abd7b30/woocommerce/77pay-for-woocommerce/) | [ZIP](releases/1.1.0/77pay-woocommerce-1.1.0.zip?raw=true) |
| Magento 2 | [Guide](https://github.com/77pay/77pay-plugins/tree/4a161bf880e30697862a9e4840fcf72f7abd7b30/magento/pay77/) | [ZIP](releases/1.1.0/77pay-magento2-1.1.0.zip?raw=true) |
| OpenMage 20.19.6 | [Guide](openmage/) | [ZIP](releases/1.1.0/77pay-openmage-1.1.0.zip?raw=true) |
| WHMCS 8.13.9 and 9.1 | [Guide](https://github.com/77pay/77pay-plugins/tree/4a161bf880e30697862a9e4840fcf72f7abd7b30/whmcs) | [ZIP](releases/1.1.0/77pay-whmcs-1.1.0.zip?raw=true) |
| Clientexec | [Guide](clientexec/) | [ZIP](releases/1.1.0/77pay-clientexec-1.1.0.zip?raw=true) |
| PHPShop 6.7.0 (UTF-8) | [Guide](phpshop/pay77/) | [ZIP](releases/1.1.0/77pay-phpshop-utf8-1.1.0.zip?raw=true) |
| PHPShop 6.7.0 (Windows-1251) | [Guide](phpshop/pay77/) | [ZIP](releases/1.1.0/77pay-phpshop-cp1251-1.1.0.zip?raw=true) |

The return page checks the invoice through the server. Keep scheduled checks enabled so orders can update after the customer closes the page. Configure the webhook and preserve the original signature header through your proxy.

The final packages passed installation checks on eight test configurations. Live payment tests used development builds. Verify payment posting and retry behavior on your own installation before launch.

## Other integrations

- CS-Cart [Store Builder and Multi-Vendor](cscart/pay77/)
- PrestaShop [PrestaShop 1.7.6+ and 8.x](prestashop/pay77/)
- VirtueMart [VirtueMart 4](virtuemart/pay77/)

For these integrations, run `bash bin/build-zip.sh` from the plugin directory. Use the resulting ZIP in `dist/`. The repository-wide ZIP cannot be installed as a plugin.

## Hosted checkout

[Try the demo invoice](https://pay.77.me/invoice/demo?locale=en&theme=dark). The demo shows the customer interface. Live merchant accounts process real payments.

| Choose currency and network | Pay a USDT invoice |
| --- | --- |
| <img src="images/77pay-demo-payment.jpg" alt="Currency and network selection" width="330"> | <img src="images/77pay-demo-usdt.jpg" alt="Demo invoice with TRON address and QR code" width="330"> |

## Merchant setup

1. Obtain an API key from your approved merchant account. Keep it private.
2. Follow the platform instructions to install and configure the payment method.
3. Register the webhook URL shown by the plugin. Configure scheduled checks where required.
4. Verify the order amount, currency and payment status before fulfillment.

[API documentation](https://docs.77.me) · [Support](mailto:support@77.me) · [Privacy](https://77.me/privacy-policy)

Never include credentials, customer details or private payment links in public issues.
