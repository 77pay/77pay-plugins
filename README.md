# 77 Pay plugins

Accept cryptocurrency payments through [77 Pay](https://77.me). Customers choose a currency and network on a hosted invoice. The plugin checks the invoice through the API before marking an order as paid.

The plugins are free. Payment processing costs 1% per transaction. The minimum payment is the equivalent of USD 1.

## Choose a platform

| Platform | Source and installation instructions |
| --- | --- |
| CS-Cart | [Store Builder and Multi-Vendor](cscart/pay77/) |
| Magento | [Magento Open Source 2.4](magento/pay77/) |
| OpenCart | [OpenCart 4.0.2.x](opencart/seventyseven/) |
| PHPShop | [PHPShop 6.x • UTF-8 and Windows-1251](phpshop/pay77/) |
| PrestaShop | [PrestaShop 1.7.6+ and 8.x](prestashop/pay77/) |
| VirtueMart | [VirtueMart 4](virtuemart/pay77/) |
| WooCommerce | [WordPress and WooCommerce](woocommerce/77pay-for-woocommerce/) |
| WHMCS | [Testing status](whmcs/) |

These are source packages. Check compatibility on a staging store before enabling payments. To build an installable archive, open the linked plugin directory and run `bash bin/build-zip.sh`. The output is in `dist/`. Use Bash and zip, plus tar for Magento and iconv for PHPShop. The repository-wide ZIP cannot be installed as a plugin.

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
