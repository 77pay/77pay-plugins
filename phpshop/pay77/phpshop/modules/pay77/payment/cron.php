<?php

include_once dirname(__FILE__) . '/bootstrap.php';

$expected = (string) Pay77Service::setting('cron_token');
$token = (string) (isset($_GET['token']) ? $_GET['token'] : '');

if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
    pay77_respond(403, 'Forbidden');
}

if (Pay77Service::setting('api_key') === '') {
    pay77_respond(200, 'API key is not configured');
}

$rows = Pay77Service::pendingRows();
foreach ($rows as $row) {
    Pay77Service::syncRow($row);
}

pay77_respond(200, 'Checked ' . count($rows) . ' pending invoice(s)');
