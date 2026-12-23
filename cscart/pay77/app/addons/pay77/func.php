<?php

use Tygh\Registry;

defined('BOOTSTRAP') or die('Access denied');

if (!class_exists('Pay77CsClient')) {
    require_once __DIR__ . '/lib/Pay77CsClient.php';
}

function fn_pay77_install()
{
    db_query('CREATE TABLE IF NOT EXISTS ?:pay77_invoices (
        `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
        `order_id` int(11) unsigned NOT NULL,
        `token` varchar(64) NOT NULL,
        `uid` varchar(32) NOT NULL DEFAULT "",
        `invoice_id` varchar(40) NOT NULL DEFAULT "",
        `payment_url` text,
        `expected_amount` decimal(20,8) NOT NULL DEFAULT 0,
        `expected_currency` varchar(8) NOT NULL DEFAULT "",
        `last_status` varchar(40) NOT NULL DEFAULT "",
        `created_at` int(11) unsigned NOT NULL DEFAULT 0,
        `updated_at` int(11) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `order_id` (`order_id`),
        KEY `uid` (`uid`),
        KEY `token` (`token`),
        KEY `last_status` (`last_status`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $exists = db_get_field('SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s', 'pay77.php');
    if (!$exists) {
        db_query('INSERT INTO ?:payment_processors ?e', array(
            'processor' => '77 Pay',
            'processor_script' => 'pay77.php',
            'processor_template' => 'views/orders/components/payments/cc_outside.tpl',
            'admin_template' => 'pay77.tpl',
            'callback' => 'Y',
            'type' => 'P',
            'addon' => 'pay77',
        ));
    }
}

function fn_pay77_uninstall()
{
    $processorId = db_get_field('SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s', 'pay77.php');
    if ($processorId) {
        $paymentIds = db_get_fields('SELECT payment_id FROM ?:payments WHERE processor_id = ?i', $processorId);
        foreach ($paymentIds as $paymentId) {
            fn_delete_payment($paymentId);
        }
        db_query('DELETE FROM ?:payment_processors WHERE processor_id = ?i', $processorId);
    }
    db_query('DROP TABLE IF EXISTS ?:pay77_invoices');
}

function fn_pay77_params(array $processorData)
{
    $params = isset($processorData['processor_params']) && is_array($processorData['processor_params']) ? $processorData['processor_params'] : array();
    $defaults = array(
        'api_key' => '',
        'api_base_url' => Pay77CsClient::DEFAULT_BASE_URL,
        'public_key' => '',
        'accepted_crypto' => '',
        'expiration_time' => 30,
        'currency' => '',
        'status_pending' => 'N',
        'status_paid' => 'P',
        'status_expired' => 'I',
        'status_failed' => 'F',
        'status_mismatch' => 'Y',
        'cron_token' => '',
        'debug' => 'N',
    );
    foreach ($defaults as $key => $value) {
        if (!isset($params[$key]) || (is_string($params[$key]) && trim($params[$key]) === '' && $key !== 'accepted_crypto' && $key !== 'public_key' && $key !== 'api_key' && $key !== 'cron_token' && $key !== 'currency')) {
            $params[$key] = $value;
        }
    }
    $params['expiration_time'] = max(5, min(1440, (int) $params['expiration_time'] ?: 30));

    return $params;
}

function fn_pay77_client(array $params)
{
    return new Pay77CsClient($params['api_base_url'], $params['api_key'], function ($message) use ($params) {
        fn_pay77_log($params, $message);
    });
}

function fn_pay77_log(array $params, $text, $level = 'debug')
{
    if ($level === 'debug' && (!isset($params['debug']) || $params['debug'] !== 'Y')) {
        return;
    }
    $dir = Registry::get('config.dir.var') . 'log/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . 'pay77.log', '[' . date('c') . '] ' . strtoupper($level) . ' ' . $text . PHP_EOL, FILE_APPEND);
}

function fn_pay77_accepted_crypto(array $params)
{
    $codes = array();
    foreach (explode(',', (string) $params['accepted_crypto']) as $code) {
        $code = strtoupper(trim($code));
        if ($code !== '') {
            $codes[$code] = $code;
        }
    }

    return array_values($codes);
}

function fn_pay77_currency(array $params)
{
    $currency = strtoupper(trim((string) $params['currency']));

    return $currency !== '' ? $currency : CART_PRIMARY_CURRENCY;
}

function fn_pay77_amount(array $orderInfo, array $params)
{
    $currency = fn_pay77_currency($params);
    $amount = (float) $orderInfo['total'];
    if ($currency !== CART_PRIMARY_CURRENCY) {
        $amount = fn_format_price_by_currency($amount, CART_PRIMARY_CURRENCY, $currency);
    }

    return array('amount' => number_format((float) $amount, 2, '.', ''), 'currency' => $currency);
}

function fn_pay77_create_row($orderId, $amount, $currency)
{
    $token = bin2hex(random_bytes(16));
    $id = db_query('INSERT INTO ?:pay77_invoices ?e', array(
        'order_id' => (int) $orderId,
        'token' => $token,
        'expected_amount' => $amount,
        'expected_currency' => $currency,
        'created_at' => TIME,
        'updated_at' => TIME,
    ));

    return fn_pay77_row_by_id($id);
}

function fn_pay77_update_row($id, array $data)
{
    $data['updated_at'] = TIME;
    db_query('UPDATE ?:pay77_invoices SET ?u WHERE id = ?i', $data, (int) $id);
}

function fn_pay77_row_by_id($id)
{
    return db_get_row('SELECT * FROM ?:pay77_invoices WHERE id = ?i', (int) $id) ?: null;
}

function fn_pay77_row_by_order($orderId)
{
    return db_get_row('SELECT * FROM ?:pay77_invoices WHERE order_id = ?i ORDER BY id DESC LIMIT 1', (int) $orderId) ?: null;
}

function fn_pay77_row_by_uid($uid)
{
    return $uid === '' ? null : (db_get_row('SELECT * FROM ?:pay77_invoices WHERE uid = ?s ORDER BY id DESC LIMIT 1', $uid) ?: null);
}

function fn_pay77_row_by_token($orderId, $token)
{
    if (!$orderId || $token === '') {
        return null;
    }
    $row = fn_pay77_row_by_order($orderId);

    return $row && hash_equals((string) $row['token'], (string) $token) ? $row : null;
}

function fn_pay77_pending_rows($limit = 50)
{
    return db_get_array('SELECT * FROM ?:pay77_invoices WHERE uid <> ?s AND last_status IN (?a) AND created_at > ?i ORDER BY id DESC LIMIT ?i', '', Pay77CsClient::PENDING_STATUSES, TIME - 2 * 86400, (int) $limit);
}

function fn_pay77_payment_ids()
{
    return db_get_fields('SELECT p.payment_id FROM ?:payments AS p INNER JOIN ?:payment_processors AS pp ON pp.processor_id = p.processor_id WHERE pp.processor_script = ?s AND p.status = ?s', 'pay77.php', 'A');
}

function fn_pay77_processor_by_cron_token($token)
{
    $token = trim((string) $token);
    if ($token === '') {
        return null;
    }
    foreach (fn_pay77_payment_ids() as $paymentId) {
        $processorData = fn_get_processor_data($paymentId);
        $params = fn_pay77_params($processorData);
        if (trim((string) $params['cron_token']) !== '' && hash_equals(trim((string) $params['cron_token']), $token)) {
            return $processorData;
        }
    }

    return null;
}

function fn_pay77_sync(array $row, array $params)
{
    if ((string) $row['uid'] === '') {
        return null;
    }
    $result = fn_pay77_client($params)->getInvoice(Pay77CsClient::invoiceIdFromUid((string) $row['uid']));
    if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
        fn_pay77_log($params, 'Sync failed for order #' . $row['order_id'] . ': ' . ($result['error'] ?: 'unexpected response'), 'error');

        return null;
    }
    $invoice = $result['data']['invoice'];
    fn_pay77_apply($row, $invoice, $params);

    return $invoice;
}

function fn_pay77_apply(array $row, array $invoice, array $params)
{
    $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
    $invoiceId = isset($invoice['id']) ? (string) $invoice['id'] : Pay77CsClient::invoiceIdFromUid((string) $row['uid']);
    if ($status === '') {
        return;
    }
    if (!empty($invoice['merchant_invoice_id']) && (string) $invoice['merchant_invoice_id'] !== (string) $row['order_id']) {
        fn_pay77_log($params, sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order #%d; skipped.', $invoiceId, $invoice['merchant_invoice_id'], $row['order_id']), 'error');

        return;
    }

    $orderInfo = fn_get_order_info((int) $row['order_id']);
    if (empty($orderInfo)) {
        return;
    }
    $current = (string) $orderInfo['status'];
    $isPaid = $current === $params['status_paid'] || in_array($current, fn_get_order_paid_statuses(), true);

    if ((string) $row['last_status'] === $status && ($status !== 'paid' || $isPaid)) {
        return;
    }

    $response = null;
    if ($status === 'paid') {
        if (!$isPaid) {
            $mismatch = fn_pay77_amount_mismatch($row, $invoice);
            if ($mismatch !== '') {
                fn_pay77_log($params, 'Order #' . $row['order_id'] . ': ' . $mismatch, 'warning');
                $response = array('order_status' => $params['status_mismatch'], 'reason_text' => $mismatch);
            } else {
                $received = trim((isset($invoice['amount']) ? $invoice['amount'] : '') . ' ' . (isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
                $response = array('order_status' => $params['status_paid'], 'reason_text' => __('pay77.comment_paid', array('[invoice]' => $invoiceId, '[received]' => $received)), 'transaction_id' => $invoiceId);
            }
        }
    } elseif (in_array($status, Pay77CsClient::EXPIRED_STATUSES, true)) {
        if ($current === $params['status_pending']) {
            $response = array('order_status' => $params['status_expired'], 'reason_text' => __('pay77.comment_expired', array('[invoice]' => $invoiceId)));
        }
    } elseif (in_array($status, Pay77CsClient::FAILED_STATUSES, true)) {
        if ($current === $params['status_pending']) {
            $response = array('order_status' => $params['status_failed'], 'reason_text' => __('pay77.comment_failed', array('[invoice]' => $invoiceId, '[status]' => $status)));
        }
    }

    $paymentInfo = array_merge(is_array($orderInfo['payment_info']) ? $orderInfo['payment_info'] : array(), array('pay77_invoice_id' => $invoiceId, 'pay77_status' => $status));
    if ($response !== null) {
        $paymentInfo['reason_text'] = $response['reason_text'];
        if (isset($response['transaction_id'])) {
            $paymentInfo['transaction_id'] = $response['transaction_id'];
        }
    }
    fn_update_order_payment_info((int) $row['order_id'], $paymentInfo);
    if ($response !== null && $response['order_status'] !== $current) {
        fn_change_order_status((int) $row['order_id'], $response['order_status'], '', array());
    }

    fn_pay77_update_row((int) $row['id'], array('last_status' => $status));
}

function fn_pay77_amount_mismatch(array $row, array $invoice)
{
    $expectedAmount = (float) $row['expected_amount'];
    $expectedCurrency = strtoupper((string) $row['expected_currency']);
    if ($expectedCurrency === '') {
        return '';
    }
    $fiatCurrency = strtoupper((string) (isset($invoice['fiat_currency_code']) ? $invoice['fiat_currency_code'] : ''));
    if ($fiatCurrency === $expectedCurrency && isset($invoice['fiat_amount'])) {
        $actualAmount = (float) $invoice['fiat_amount'];
        $actualRaw = (string) $invoice['fiat_amount'];
        $actualCurrency = $fiatCurrency;
        $tolerance = 0.01;
    } else {
        if (!isset($invoice['amount'])) {
            return '';
        }
        $actualAmount = (float) $invoice['amount'];
        $actualRaw = (string) $invoice['amount'];
        $actualCurrency = strtoupper((string) (isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
        $tolerance = 0.00000001;
    }
    if ($actualCurrency === $expectedCurrency && abs($actualAmount - $expectedAmount) <= $tolerance) {
        return '';
    }

    return sprintf('77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.', number_format($expectedAmount, 2, '.', ''), $expectedCurrency, $actualRaw, $actualCurrency);
}

function fn_pay77_notification_url($query = '')
{
    return fn_url('payment_notification.notify?payment=pay77' . $query, 'C', 'current');
}

function fn_pay77_respond($code, $text)
{
    http_response_code((int) $code);
    header('Content-Type: text/plain; charset=utf-8');
    exit($text);
}
