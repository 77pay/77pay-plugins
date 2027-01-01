<?php
$_['heading_title']          = '77 Pay';

$_['text_extension']         = 'Extensions';
$_['text_edit']              = 'Edit 77 Pay';
$_['text_success']           = 'Success: You have modified 77 Pay details!';
$_['text_all_zones']         = 'All Zones';
$_['text_credentials']       = 'API credentials';
$_['text_credentials_help']  = 'Open your merchant account in the 77 Pay dashboard, generate an API key and paste it below. The merchant account has to be approved before invoices can be created.';
$_['text_webhook']           = 'Webhook';
$_['text_webhook_help']      = 'Set the webhook URL of the merchant account in the 77 Pay dashboard to %s. Pending orders are also re-checked by the OpenCart cron in case the webhook cannot reach your store.';
$_['text_payment']           = 'Payment options';
$_['text_statuses']          = 'Order statuses';
$_['text_default_currency']  = 'Store default';

$_['entry_status']           = 'Status';
$_['entry_api_base_url']     = 'API base URL';
$_['entry_api_key']          = 'API key';
$_['entry_public_key']       = 'Webhook public key (PEM)';
$_['entry_accepted_crypto']  = 'Accepted cryptocurrencies';
$_['entry_expiration_time']  = 'Invoice lifetime (minutes)';
$_['entry_pending_status']   = 'Awaiting payment';
$_['entry_order_status']     = 'Paid';
$_['entry_expired_status']   = 'Invoice expired';
$_['entry_failed_status']    = 'Payment failed';
$_['entry_mismatch_status']  = 'Amount mismatch';
$_['entry_geo_zone']         = 'Geo Zone';
$_['entry_sort_order']       = 'Sort Order';
$_['entry_debug']            = 'Debug log';

$_['help_api_base_url']      = 'Change only if 77 Pay support asked you to use another endpoint, for example a staging environment.';
$_['help_api_key']           = 'Merchant account API key. It starts with "mck_" and is shown only once when generated.';
$_['help_public_key']        = 'Download the public key of the merchant account and paste it here to verify webhook signatures. Order status is always confirmed through the API, so the store stays safe even without the key.';
$_['help_accepted_crypto']   = 'Cryptocurrencies the customer may pay with. Leave empty to accept every cryptocurrency available in 77 Pay.';
$_['help_expiration_time']   = 'How long the customer has to pay after opening the payment page, 5 to 1440 minutes. Expired invoices move the order to the "Invoice expired" status.';
$_['help_mismatch_status']   = 'Status for a paid invoice whose amount or currency differs from the order. Review such orders manually.';
$_['help_debug']             = 'Writes API requests and webhooks to the OpenCart error log.';

$_['error_permission']       = 'Warning: You do not have permission to modify 77 Pay!';
$_['error_api_key']          = 'API key is required!';
$_['error_api_base_url']     = 'API base URL must be an absolute http(s) URL!';
$_['error_expiration_time']  = 'Invoice lifetime must be between 5 and 1440 minutes!';
$_['error_connection']       = 'Warning: 77 Pay connection check failed: %s';
$_['error_base_url_not_found'] = 'the API base URL does not answer on /v1/invoices/public (HTTP 404), check the URL';

$_['error_pay77_pem'] = 'Paste the complete RSA public key in PEM format.';

$_['entry_fee_payer'] = 'Who covers the fee?';

$_['text_merchant'] = 'Merchant';

$_['text_customer'] = 'Customer';

$_['entry_invoice_title'] = 'Invoice title template';

$_['entry_invoice_description'] = 'Invoice description template';
$_['entry_success_url'] = 'Success URL';
$_['help_success_url'] = 'Use your thank-you page or leave blank for the default. Example: https://shop.example/thank-you?order={order_id}  {order_id} is replaced with the order or invoice number.';
$_['entry_fail_url'] = 'Fail URL';
$_['help_fail_url'] = 'Use your payment retry page or leave blank for the default. Example: https://shop.example/retry?order={order_id}  {order_id} is replaced with the order or invoice number.';

$_['help_templates'] = 'Use {order_id}, {store_name}, {amount}, {currency}. Leave blank for the original text.';
