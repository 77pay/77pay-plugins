<?php

function send_to_order_mod_pay77_hook($obj, $value, $rout) {
    if ($rout !== 'END' || (int) $value['order_metod'] !== 10770 || empty($obj->orderId)) {
        return;
    }

    include_once dirname(__FILE__) . '/../class/Pay77Service.php';

    $currency = Pay77Service::currencyCode(isset($obj->currency) ? $obj->currency : '', isset($obj->PHPShopOrder->default_valuta_iso) ? $obj->PHPShopOrder->default_valuta_iso : '');
    $result = Pay77Service::startPayment((int) $obj->orderId, (string) $value['ouid'], (float) $obj->total, $currency, isset($value['mail']) ? $value['mail'] : '');

    if (isset($result['error'])) {
        $obj->set('orderMesage', PHPShopText::alert('Не удалось создать счёт 77 Pay. Заказ сохранён, свяжитесь с магазином для оплаты.', 'danger'));
        return;
    }

    $title = Pay77Service::setting('title', 'Оплатить через 77 Pay');
    $obj->set('pay77_payment_url', $result['payment_url']);
    $obj->set('pay77_title', $title);
    $obj->set('pay77_order', (string) $value['ouid']);
    $obj->set('pay77_auto_redirect', Pay77Service::setting('auto_redirect', '1') === '1' ? '<script>setTimeout(function(){window.location.href=' . json_encode($result['payment_url']) . ';},1500);</script>' : '');

    $obj->set('orderMesage', ParseTemplateReturn($GLOBALS['SysValue']['templates']['pay77']['pay77_payment_forma'], true));
}

$addHandler = array('send_to_order' => 'send_to_order_mod_pay77_hook');
