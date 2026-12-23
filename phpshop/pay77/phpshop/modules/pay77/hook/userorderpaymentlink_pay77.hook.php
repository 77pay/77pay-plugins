<?php

function userorderpaymentlink_mod_pay77_hook($obj, $PHPShopOrderFunction) {
    if ((int) $PHPShopOrderFunction->order_metod_id !== 10770) {
        return;
    }

    if ((int) $PHPShopOrderFunction->getParam('paid') === 1 || (int) $PHPShopOrderFunction->getParam('statusi') !== 0) {
        return;
    }

    include_once dirname(__FILE__) . '/../class/Pay77Service.php';

    $url = Pay77Service::paymentLinkForOrder($PHPShopOrderFunction);
    if ($url === '') {
        return;
    }

    return ', <a href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . Pay77Service::setting('title', 'Оплатить через 77 Pay') . '</a>';
}

$addHandler = array('userorderpaymentlink' => 'userorderpaymentlink_mod_pay77_hook');
