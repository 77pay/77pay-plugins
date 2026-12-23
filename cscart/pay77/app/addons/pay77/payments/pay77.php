<?php

use Tygh\Registry;

defined('BOOTSTRAP') or die('Access denied');

if (!function_exists('fn_pay77_params')) {
    require_once dirname(__DIR__) . '/func.php';
}

if (defined('PAYMENT_NOTIFICATION')) {
    $action = isset($_REQUEST['pay77']) ? (string) $_REQUEST['pay77'] : '';

    if ($mode === 'notify' && ($action === 'cron' || $action === 'sync')) {
        $processorData = fn_pay77_processor_by_cron_token(isset($_REQUEST['token']) ? $_REQUEST['token'] : '');
        if (!$processorData) {
            fn_pay77_respond(403, 'Forbidden');
        }
        $params = fn_pay77_params($processorData);

        if ($action === 'sync') {
            $row = fn_pay77_row_by_order(isset($_REQUEST['order_id']) ? (int) $_REQUEST['order_id'] : 0);
            if (!$row) {
                fn_pay77_respond(404, 'Order not found');
            }
            $invoice = fn_pay77_sync($row, $params);
            fn_pay77_respond($invoice === null ? 500 : 200, $invoice === null ? 'Sync failed' : 'OK ' . $row['order_id'] . ' ' . (isset($invoice['id']) ? $invoice['id'] : '') . ' ' . (isset($invoice['status']) ? $invoice['status'] : ''));
        }

        $lines = array();
        foreach (fn_pay77_pending_rows(50) as $row) {
            $orderInfo = fn_get_order_info((int) $row['order_id']);
            $rowParams = !empty($orderInfo['payment_id']) ? fn_pay77_params(fn_get_processor_data($orderInfo['payment_id'])) : $params;
            $invoice = fn_pay77_sync($row, $rowParams);
            $lines[] = $row['order_id'] . ' ' . ($invoice === null ? 'error' : (isset($invoice['status']) ? $invoice['status'] : ''));
        }
        fn_pay77_respond(200, 'OK ' . count($lines) . ($lines ? "\n" . implode("\n", $lines) : ''));
    }

    if ($mode === 'notify') {
        $raw = (string) file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            fn_pay77_respond(400, 'Invalid JSON');
        }

        $uid = '';
        if (!empty($payload['uid'])) {
            $uid = (string) $payload['uid'];
        } elseif (!empty($payload['id'])) {
            $uid = Pay77CsClient::uidFromInvoiceId((string) $payload['id']);
        }
        if ($uid === '') {
            fn_pay77_respond(400, 'Missing invoice uid');
        }

        $row = fn_pay77_row_by_uid($uid);
        if (!$row) {
            fn_pay77_respond(404, 'Order not found');
        }
        $orderInfo = fn_get_order_info((int) $row['order_id']);
        if (empty($orderInfo) || !fn_check_payment_script('pay77.php', (int) $row['order_id'])) {
            fn_pay77_respond(404, 'Order not found');
        }
        $params = fn_pay77_params(fn_get_processor_data($orderInfo['payment_id']));
        fn_pay77_log($params, 'Webhook received: ' . $raw);

        if (trim((string) $params['public_key']) !== '') {
            $signature = Pay77CsClient::signatureFromServer($_SERVER);
            if (Pay77CsClient::verifySignature($raw, $signature, $params['public_key'])) {
                fn_pay77_log($params, 'Webhook signature verified for order #' . $row['order_id']);
            } else {
                fn_pay77_log($params, 'Webhook signature could not be verified for order #' . $row['order_id'] . '; falling back to the API lookup.', 'warning');
            }
        }

        $invoice = fn_pay77_sync($row, $params);
        fn_pay77_respond($invoice === null ? 500 : 200, $invoice === null ? 'Sync failed' : 'OK');
    }

    if ($mode === 'return') {
        $orderId = isset($_REQUEST['order_id']) ? (int) $_REQUEST['order_id'] : 0;
        $row = fn_pay77_row_by_token($orderId, isset($_REQUEST['token']) ? (string) $_REQUEST['token'] : '');
        if (!$row || !fn_check_payment_script('pay77.php', $orderId)) {
            fn_redirect(fn_url('', 'C'));
        }
        $orderInfo = fn_get_order_info($orderId);
        $params = fn_pay77_params(fn_get_processor_data($orderInfo['payment_id']));
        $invoice = fn_pay77_sync($row, $params);
        $status = is_array($invoice) && isset($invoice['status']) ? (string) $invoice['status'] : (string) $row['last_status'];

        if ($status === 'paid') {
            fn_set_notification('N', __('notice'), __('pay77.payment_received'));
        } elseif ((isset($_REQUEST['r']) && $_REQUEST['r'] === 'fail') || in_array($status, Pay77CsClient::FAILED_STATUSES, true) || in_array($status, Pay77CsClient::EXPIRED_STATUSES, true)) {
            fn_set_notification('W', __('warning'), __('pay77.payment_failed'));
        } else {
            fn_set_notification('N', __('notice'), __('pay77.payment_pending'));
        }

        fn_order_placement_routines('route', $orderId, false);
        exit;
    }

    fn_pay77_respond(400, 'Unknown mode');
}

$params = fn_pay77_params($processor_data);
$expected = fn_pay77_amount($order_info, $params);

if ((float) $expected['amount'] <= 0 || trim((string) $params['api_key']) === '') {
    $pp_response = array(
        'order_status' => $params['status_failed'],
        'reason_text' => trim((string) $params['api_key']) === '' ? __('pay77.not_configured') : __('pay77.amount_incorrect'),
    );
    fn_finish_payment($order_id, $pp_response);
    fn_order_placement_routines('route', $order_id);
    exit;
}

$row = fn_pay77_create_row($order_id, $expected['amount'], $expected['currency']);
$query = '&order_id=' . (int) $order_id . '&token=' . $row['token'];
$successUrl = fn_url('payment_notification.return?payment=pay77' . $query, 'C', 'current');
$failUrl = fn_url('payment_notification.return?payment=pay77' . $query . '&r=fail', 'C', 'current');

$lines = array();
if (!empty($order_info['products'])) {
    foreach ($order_info['products'] as $product) {
        $lines[] = (int) $product['amount'] . ' x ' . $product['product'];
    }
}
$description = implode(', ', $lines);
if (mb_strlen($description) > 500) {
    $description = mb_substr($description, 0, 497) . '...';
}
$title = 'Order #' . $order_id . ' at ' . Registry::get('settings.Company.company_name');

$payload = array(
    'merchant_invoice_id' => (string) $order_id,
    'title' => array('en' => $title, 'ru' => $title),
    'description' => array('en' => $description, 'ru' => $description),
    'expiration_time' => (int) $params['expiration_time'],
    'invoice_type' => 'fiat',
    'fiat_currency_code' => $expected['currency'],
    'fiat_amount' => $expected['amount'],
);
if (strlen($successUrl) <= 500) {
    $payload['return_success_url'] = $successUrl;
}
if (strlen($failUrl) <= 500) {
    $payload['return_fail_url'] = $failUrl;
}
if (strlen($successUrl) <= 250) {
    $payload['paid_button_name'] = 'callback';
    $payload['paid_button_url'] = $successUrl;
}
$accepted = fn_pay77_accepted_crypto($params);
if ($accepted) {
    $payload['accepted_crypto'] = $accepted;
}

$result = fn_pay77_client($params)->createInvoice($payload);
$invoice = $result['ok'] && isset($result['data']['invoice']) ? $result['data']['invoice'] : null;

if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !Pay77CsClient::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
    $reason = $result['ok'] ? __('pay77.unexpected_response') : $result['error'];
    fn_pay77_log($params, 'Invoice creation failed for order #' . $order_id . ': ' . $reason . ' ' . json_encode($result['data']), 'error');
    $pp_response = array(
        'order_status' => $params['status_failed'],
        'reason_text' => __('pay77.invoice_failed', array('[reason]' => $reason)),
    );
    fn_finish_payment($order_id, $pp_response);
    fn_order_placement_routines('route', $order_id);
    exit;
}

$uid = isset($invoice['uid']) ? (string) $invoice['uid'] : Pay77CsClient::uidFromInvoiceId((string) $invoice['id']);
$status = isset($invoice['status']) ? (string) $invoice['status'] : 'created';
fn_pay77_update_row((int) $row['id'], array(
    'uid' => $uid,
    'invoice_id' => (string) $invoice['id'],
    'payment_url' => (string) $invoice['payment_url'],
    'last_status' => $status,
));
fn_pay77_log($params, 'Invoice ' . $invoice['id'] . ' created for order #' . $order_id);

$pp_response = array(
    'order_status' => $params['status_pending'],
    'reason_text' => __('pay77.comment_created', array('[invoice]' => $invoice['id'], '[amount]' => $expected['amount'], '[currency]' => $expected['currency'])),
    'transaction_id' => (string) $invoice['id'],
    'pay77_invoice_id' => (string) $invoice['id'],
    'pay77_status' => $status,
    'pay77_payment_url' => (string) $invoice['payment_url'],
);
fn_finish_payment($order_id, $pp_response);
fn_create_payment_form((string) $invoice['payment_url'], array(), '77 Pay', true, 'get');
exit;
