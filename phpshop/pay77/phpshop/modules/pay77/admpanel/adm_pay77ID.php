<?php

function actionStart() {
    global $PHPShopGUI, $PHPShopModules;

    $PHPShopOrm = new PHPShopOrm($PHPShopModules->getParam('base.pay77.pay77_log'));
    $data = $PHPShopOrm->select(array('*'), array('id' => '=' . intval($_GET['id'])));
    $PHPShopGUI->setActionPanel('Журнал 77 Pay от ' . PHPShopDate::get($data['date']), false, array('Закрыть'));

    $message = @unserialize($data['message']);
    if ($message === false) {
        $log = (string) $data['message'];
    } else {
        ob_start();
        print_r($message);
        $log = ob_get_clean();
    }

    $Tab1 = $PHPShopGUI->setTextarea(null, $log, 'none', '99%', '550');

    $PHPShopGUI->setTab(array('Информация о событии', $Tab1));
    $PHPShopGUI->setFooter('');
    return true;
}

$PHPShopGUI->getAction();
$PHPShopGUI->setAction($_GET['id'], 'actionStart', 'none');
