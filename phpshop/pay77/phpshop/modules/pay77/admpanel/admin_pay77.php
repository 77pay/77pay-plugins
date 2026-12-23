<?php

function actionStart() {
    global $PHPShopInterface, $PHPShopModules, $TitlePage, $select_name;

    $PHPShopInterface->checkbox_action = false;
    $PHPShopInterface->setActionPanel($TitlePage, $select_name, false);
    $PHPShopInterface->setCaption(array('Событие', '20%'), array('Заказ', '15%'), array('Дата', '20%'), array('Статус', '45%'));

    $PHPShopOrm = new PHPShopOrm($PHPShopModules->getParam('base.pay77.pay77_log'));
    $PHPShopOrm->debug = false;

    $data = $PHPShopOrm->select(array('*'), false, array('order' => 'id DESC'), array('limit' => 1000));

    if (is_array($data)) {
        if (isset($data['id'])) {
            $data = array($data);
        }
        foreach ($data as $row) {
            $PHPShopInterface->setRow(
                array('name' => $row['type'], 'link' => '?path=modules.dir.pay77&id=' . $row['id']),
                array('name' => $row['order_id'], 'link' => '?path=order&search=' . urlencode($row['order_id'])),
                PHPShopDate::get($row['date'], true),
                $row['status']
            );
        }
    }

    $PHPShopInterface->Compile();
}
