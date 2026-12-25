<?php

include_once dirname(__FILE__) . '/bootstrap.php';

$raw = (string) file_get_contents('php://input');
$payload = json_decode($raw, true);

if (Pay77Service::setting('debug', '0') === '1') {
    Pay77Service::log('webhook', 'received', '', $raw);
}

if (!is_array($payload)) {
    pay77_respond(400, 'Invalid JSON');
}

$uid = '';
if (!empty($payload['uid'])) {
    $uid = (string) $payload['uid'];
} elseif (!empty($payload['id'])) {
    $uid = Pay77Client::uidFromInvoiceId((string) $payload['id']);
}

if ($uid === '') {
    pay77_respond(400, 'Missing invoice uid');
}

$row = Pay77Service::rowByUid($uid);
if (!$row) {
    Pay77Service::log('webhook', 'unknown', '', 'Unknown invoice uid ' . $uid);
    pay77_respond(404, 'Order not found');
}

$publicKey = trim((string) Pay77Service::setting('public_key'));
if ($publicKey !== '') {
    $signature = Pay77Client::signatureFromServer($_SERVER);
    if (Pay77Client::verifySignature($raw, $signature, $publicKey)) { $GLOBALS['Pay77Wait110_phpshop_verified']=true;
        if (Pay77Service::setting('debug', '0') === '1') {
            Pay77Service::log('webhook', 'signature ok', $row['order_uid'], $uid);
        }
    } else {
        Pay77Service::log('webhook', 'signature failed', $row['order_uid'], 'Falling back to the API lookup');
    }
}

if (Pay77Service::syncRow($row) === null) {
    pay77_respond(500, 'Sync failed');
}

pay77_respond(200, 'OK');
