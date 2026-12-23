<?php

function success_mod_pay77_hook($obj, $value) {
    if (!isset($_REQUEST['payment']) || $_REQUEST['payment'] !== 'pay77') {
        return;
    }

    include_once dirname(__FILE__) . '/../class/Pay77Service.php';

    $invNum = preg_replace('/[^0-9a-zA-Z_-]/', '', (string) (isset($_REQUEST['order']) ? $_REQUEST['order'] : ''));
    $token = preg_replace('/[^0-9a-f]/', '', (string) (isset($_REQUEST['token']) ? $_REQUEST['token'] : ''));

    $result = Pay77Service::handleReturn($invNum, $token);
    $obj->inv_id = $invNum;

    if (!$result || $result['failed']) {
        $obj->error();
        return true;
    }

    $obj->order_metod = 'modules" and id="10770';
    $obj->message();
    return true;
}

$addHandler = array('index' => 'success_mod_pay77_hook');
