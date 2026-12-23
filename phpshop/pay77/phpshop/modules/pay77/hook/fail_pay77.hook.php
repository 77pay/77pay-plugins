<?php

function fail_mod_pay77_hook($obj, $value) {
    if (!isset($_REQUEST['payment']) || $_REQUEST['payment'] !== 'pay77') {
        return;
    }

    include_once dirname(__FILE__) . '/../class/Pay77Service.php';

    $invNum = preg_replace('/[^0-9a-zA-Z_-]/', '', (string) (isset($_REQUEST['order']) ? $_REQUEST['order'] : ''));
    $token = preg_replace('/[^0-9a-f]/', '', (string) (isset($_REQUEST['token']) ? $_REQUEST['token'] : ''));

    Pay77Service::handleReturn($invNum, $token);
}

$addHandler = array('index' => 'fail_mod_pay77_hook');
