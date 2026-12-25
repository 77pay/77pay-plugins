<?php

PHPShopObj::loadClass('order');
include_once dirname(__FILE__) . '/../class/Pay77Service.php';

$PHPShopOrm = new PHPShopOrm($PHPShopModules->getParam('base.pay77.pay77_system'));

function actionBaseUpdate() {
    global $PHPShopModules, $PHPShopOrm;
    $PHPShopOrm->clean();
    $option = $PHPShopOrm->select();
    $new_version = $PHPShopModules->getUpdate($option['version']);
    $PHPShopOrm->clean();
    $action = $PHPShopOrm->update(array('version_new' => $new_version));
    header('Location: ?path=modules&id=' . $_GET['id']);
    return $action;
}

function actionUpdate() {
    global $PHPShopOrm, $PHPShopModules;

    $PHPShopModules->updateOption($_GET['id'], $_POST['servers']);

    foreach (array('debug_new', 'auto_redirect_new') as $flag) {
        if (empty($_POST[$flag])) {
            $_POST[$flag] = '0';
        }
    }

    $_POST['api_key_new'] = trim((string) $_POST['api_key_new']);
    $_POST['api_base_url_new'] = trim((string) $_POST['api_base_url_new']);
    $_POST['accepted_crypto_new'] = strtoupper(preg_replace('/[^A-Za-z0-9,]/', '', str_replace(' ', '', (string) $_POST['accepted_crypto_new'])));
    $_POST['expiration_time_new'] = max(5, min(1440, (int) $_POST['expiration_time_new']));
    $_POST['currency_new'] = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $_POST['currency_new']));

    if (empty($_POST['cron_token_new'])) {
        $_POST['cron_token_new'] = bin2hex(random_bytes(16));
    }

    $PHPShopOrm->debug = false;
    $action = $PHPShopOrm->update($_POST);

    if ($_POST['api_key_new'] !== '') {
        include_once dirname(__FILE__) . '/../class/Pay77Client.php';
        $client = new Pay77Client($_POST['api_base_url_new'], $_POST['api_key_new'], null, 10);
        $check = $client->listInvoices(1);
        if (!$check['ok']) {
            $detail = $check['status'] === 404 ? 'базовый URL API не отвечает на /v1/invoices/public (HTTP 404), проверьте адрес' : Pay77Service::fromUtf8($check['error']);
            $_SESSION['pay77_message'] = array('danger', 'Настройки сохранены, но проверка соединения с 77 Pay не пройдена: ' . $detail);
        } else {
            $_SESSION['pay77_message'] = array('success', 'Настройки сохранены, соединение с 77 Pay проверено.');
        }
    }

    header('Location: ?path=modules&id=' . $_GET['id']);
    return $action;
}

function actionStart() {
    global $PHPShopGUI, $PHPShopOrm;

    $data = $PHPShopOrm->select();

    $message = '';
    if (!empty($_SESSION['pay77_message'])) {
        $message = PHPShopText::alert($_SESSION['pay77_message'][1], $_SESSION['pay77_message'][0]);
        unset($_SESSION['pay77_message']);
    }

    $Tab1 = $message;
    $Tab1 .= $PHPShopGUI->setField('Базовый URL API', $PHPShopGUI->setInputText(false, 'api_base_url_new', $data['api_base_url'], 400, 'Меняйте только по просьбе поддержки 77 Pay, например для тестового окружения. По умолчанию https://app.77.me/api.'));
    $Tab1 .= $PHPShopGUI->setField('API-ключ', $PHPShopGUI->setInputText(false, 'api_key_new', $data['api_key'], 400));
    $Tab1 .= $PHPShopGUI->setField('Публичный ключ вебхука (PEM)', $PHPShopGUI->setTextarea('public_key_new', $data['public_key']));
    $Tab1 .= $PHPShopGUI->setField('Принимаемые криптовалюты', $PHPShopGUI->setInputText(false, 'accepted_crypto_new', $data['accepted_crypto'], 400, 'Тикеры через запятую, например USDT,TON,BTC. Пусто — все доступные в 77 Pay.'));
    $Tab1 .= $PHPShopGUI->setField('Время жизни счёта, минут', $PHPShopGUI->setInputText(false, 'expiration_time_new', $data['expiration_time'], 100));
    $Tab1 .= $PHPShopGUI->setField('Валюта счёта по умолчанию', $PHPShopGUI->setInputText(false, 'currency_new', $data['currency'], 100, 'Используется, если валюту магазина не удалось определить (ISO-код, например RUB).'));
    $Tab1 .= $PHPShopGUI->setField('Текст кнопки оплаты', $PHPShopGUI->setInputText(false, 'title_new', $data['title'], 400));
    $Tab1 .= $PHPShopGUI->setField('Автопереход на оплату', $PHPShopGUI->setCheckbox('auto_redirect_new', 1, 'Сразу перенаправлять покупателя на страницу оплаты после оформления заказа', $data['auto_redirect']));
    $Tab1 .= $PHPShopGUI->setField('Отладочный журнал', $PHPShopGUI->setCheckbox('debug_new', 1, 'Записывать запросы к API и вебхуки в журнал операций', $data['debug']));

    $PHPShopOrderStatusArray = new PHPShopOrderStatusArray();
    $OrderStatusArray = $PHPShopOrderStatusArray->getArray();

    $statusFields = array(
        'status_paid_new' => array('Статус после оплаты', $data['status_paid'], false),
        'status_expired_new' => array('Статус при истечении счёта', $data['status_expired'], true),
        'status_failed_new' => array('Статус при отказе оплаты', $data['status_failed'], true),
        'status_mismatch_new' => array('Статус при несовпадении суммы', $data['status_mismatch'], true),
    );

    $Tab2 = '';
    foreach ($statusFields as $name => $field) {
        $values = array();
        if ($field[2]) {
            $values[] = array('Не менять', 0, $field[1]);
        }
        $paidStatusPresent = false;
        if (is_array($OrderStatusArray)) {
            foreach ($OrderStatusArray as $order_status) {
                $values[] = array($order_status['name'], $order_status['id'], $field[1]);
                if ((int) $order_status['id'] === 101) {
                    $paidStatusPresent = true;
                }
            }
        }
        if (!$paidStatusPresent && !$field[2]) {
            $values[] = array('Оплачено платежными системами (создаётся автоматически)', 101, $field[1]);
        }
        $Tab2 .= $PHPShopGUI->setField($field[0], $PHPShopGUI->setSelect($name, $values, 400));
    }

    $Tab1 .= $PHPShopGUI->setInput('hidden', 'cron_token_new', $data['cron_token']);

    $info = '<h4>Настройка 77 Pay</h4>
       <ol>
        <li>В кабинете 77 Pay откройте мерчант-аккаунт (он должен быть одобрен), сгенерируйте API-ключ и вставьте его в поле «API-ключ».
        <li>Укажите в настройках мерчант-аккаунта URL вебхука: <code>' . Pay77Service::webhookUrl() . '</code>
        <li>При желании скачайте публичный ключ мерчант-аккаунта и вставьте его в поле «Публичный ключ вебхука», чтобы проверять подписи. Статус заказа в любом случае подтверждается запросом к API.
        <li>Включите способ оплаты «77 Pay» в разделе Заказы -> Способы оплаты и заполните сообщение после оплаты.
        <li>Для повторной проверки заказов, если вебхук не дошёл, добавьте в cron вызов раз в 5–15 минут: <code>' . Pay77Service::cronUrl() . '</code>
       </ol>
       <h4>Статусы</h4>
       <p>После оплаты заказ получает выбранный статус (по умолчанию «Оплачено платежными системами», как у других платёжных модулей) и отметку «оплачен». Истечение или отказ переводят новый заказ в выбранный статус, несовпадение суммы записывается в комментарий менеджера.</p>';

    $Tab3 = $PHPShopGUI->setInfo($info);

    $Tab4 = $PHPShopGUI->setPay();

    $PHPShopGUI->setTab(array('Основное', $Tab1, true), array('Статусы заказа', $Tab2), array('Инструкция', $Tab3), array('О модуле', $Tab4));

    $ContentFooter = $PHPShopGUI->setInput('hidden', 'rowID', $data['id']) . $PHPShopGUI->setInput('submit', 'saveID', 'Сохранить', 'right', 80, '', 'but', 'actionUpdate.modules.edit');

    $PHPShopGUI->setFooter($ContentFooter);
    return true;
}

$PHPShopGUI->getAction();
$PHPShopGUI->setLoader($_POST['editID'], 'actionStart');
