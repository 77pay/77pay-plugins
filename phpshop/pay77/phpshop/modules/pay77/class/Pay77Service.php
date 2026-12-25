<?php

include_once dirname(__FILE__) . '/Pay77Client.php';

class Pay77Service {

    const PAYMENT_SYSTEM_ID = 10770;
    const PAYMENT_NAME = '77 Pay';
    const MAX_RETURN_URL = 500;
    const MAX_BUTTON_URL = 250;

    private static $settings = null;

    public static function settings($reload = false) {
        if (self::$settings === null || $reload) {
            $orm = new PHPShopOrm($GLOBALS['SysValue']['base']['pay77']['pay77_system']);
            $row = $orm->select(array('*'), array('id' => '=1'), false, array('limit' => 1));
            self::$settings = is_array($row) ? $row : array();
        }
        return self::$settings;
    }

    public static function setting($key, $default = '') {
        $settings = self::settings();
        return isset($settings[$key]) && $settings[$key] !== '' && $settings[$key] !== null ? $settings[$key] : $default;
    }

    public static function isUtf8Shop() {
        return isset($GLOBALS['PHPShopBase']) && $GLOBALS['PHPShopBase']->codBase === 'utf-8';
    }

    public static function toUtf8($text) {
        if (self::isUtf8Shop() || $text === '' || $text === null) {
            return (string) $text;
        }
        return function_exists('iconv') ? (string) @iconv('windows-1251', 'utf-8//IGNORE', (string) $text) : (string) $text;
    }

    public static function fromUtf8($text) {
        if (self::isUtf8Shop() || $text === '' || $text === null) {
            return (string) $text;
        }
        return function_exists('iconv') ? (string) @iconv('utf-8', 'windows-1251//IGNORE', (string) $text) : (string) $text;
    }

    public static function client() {
        $logger = null;
        if (self::setting('debug', '0') === '1') {
            $logger = function ($message) {
                Pay77Service::log('api', 'debug', '', $message);
            };
        }
        return new Pay77Client(self::setting('api_base_url', Pay77Client::DEFAULT_BASE_URL), self::setting('api_key'), $logger);
    }

    public static function log($type, $status, $orderId, $message) {
        $orm = new PHPShopOrm($GLOBALS['SysValue']['base']['pay77']['pay77_log']);
        $orm->insert(array(
            'date_new' => time(),
            'message_new' => is_string($message) ? substr($message, 0, 60000) : serialize($message),
            'order_id_new' => (string) $orderId,
            'status_new' => (string) $status,
            'type_new' => (string) $type,
        ));
    }

    public static function siteUrl() {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME'];
        return ($https ? 'https://' : 'http://') . $host;
    }

    public static function webhookUrl() {
        return self::siteUrl() . '/phpshop/modules/pay77/payment/result.php';
    }

    public static function cronUrl() {
        return self::siteUrl() . '/phpshop/modules/pay77/payment/cron.php?token=' . self::setting('cron_token');
    }

    public static function invNum($orderUid) {
        return str_replace('-', '', (string) $orderUid);
    }

    public static function currencyCode($code, $iso = '') {
        foreach (array($iso, $code) as $candidate) {
            $candidate = strtoupper(trim((string) $candidate));
            if ($candidate === 'RUR') {
                return 'RUB';
            }
            if (preg_match('/^[A-Z]{3}$/', $candidate)) {
                return $candidate;
            }
        }
        return strtoupper(self::setting('currency', 'RUB'));
    }

    public static function invoiceOrm() {
        return new PHPShopOrm($GLOBALS['SysValue']['base']['pay77']['pay77_invoice']);
    }

    public static function rowByOrderId($orderId) {
        $row = self::invoiceOrm()->select(array('*'), array('order_id' => '=' . (int) $orderId), array('order' => 'id DESC'), array('limit' => 1));
        return is_array($row) && !empty($row['id']) ? $row : null;
    }

    public static function rowByUid($uid) {
        $row = self::invoiceOrm()->select(array('*'), array('uid' => '="' . addslashes((string) $uid) . '"'), array('order' => 'id DESC'), array('limit' => 1));
        return is_array($row) && !empty($row['id']) ? $row : null;
    }

    public static function rowByToken($invNum, $token) {
        $row = self::invoiceOrm()->select(array('*'), array('inv_num' => '="' . addslashes((string) $invNum) . '"', 'token' => '="' . addslashes((string) $token) . '"'), false, array('limit' => 1));
        return is_array($row) && !empty($row['id']) ? $row : null;
    }

    public static function pendingRows($limit = 50) {
        $statuses = array();
        foreach (Pay77Client::$pendingStatuses as $status) {
            $statuses[] = '"' . $status . '"';
        }
        $rows = self::invoiceOrm()->select(array('*'), array('uid' => '<>""', 'last_status' => ' IN (' . implode(',', $statuses) . ')'), array('order' => 'id DESC'), array('limit' => (int) $limit));
        if (!is_array($rows)) {
            return array();
        }
        return isset($rows['id']) ? array($rows) : $rows;
    }

    public static function updateRow($id, array $fields) {
        $data = array();
        foreach ($fields as $key => $value) {
            $data[$key . '_new'] = $value;
        }
        $data['date_upd_new'] = time();
        self::invoiceOrm()->update($data, array('id' => '=' . (int) $id));
    }

    public static function startPayment($orderId, $orderUid, $total, $currency, $email) {
        $expectedAmount = number_format((float) $total, 2, '.', '');
        $expectedCurrency = strtoupper($currency);
        $invNum = self::invNum($orderUid);

        $row = self::rowByOrderId($orderId);
        if ($row && $row['uid'] !== '') {
            $reusable = self::reusableInvoice($row, $expectedAmount, $expectedCurrency);
            if ($reusable) {
                return array('payment_url' => $reusable['payment_url'], 'invoice_id' => $reusable['id']);
            }
        }

        if (!$row) {
            $token = bin2hex(random_bytes(16));
            self::invoiceOrm()->insert(array(
                'order_id_new' => (int) $orderId,
                'order_uid_new' => (string) $orderUid,
                'inv_num_new' => $invNum,
                'token_new' => $token,
                'expected_amount_new' => $expectedAmount,
                'expected_currency_new' => $expectedCurrency,
                'date_add_new' => time(),
                'date_upd_new' => time(),
            ));
            $row = self::rowByOrderId($orderId);
        }

        $payload = self::invoicePayload($orderId, $orderUid, $invNum, $row['token'], $expectedAmount, $expectedCurrency);
        $result = self::client()->createInvoice($payload);

        if (!$result['ok']) {
            self::log('create', 'error', $orderUid, $result['error']);
            return array('error' => $result['error']);
        }

        $invoice = isset($result['data']['invoice']) ? $result['data']['invoice'] : null;
        if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !Pay77Client::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
            self::log('create', 'error', $orderUid, 'Unexpected response: ' . json_encode($result['data']));
            return array('error' => 'Unexpected response from 77 Pay');
        }

        $uid = isset($invoice['uid']) ? (string) $invoice['uid'] : Pay77Client::uidFromInvoiceId((string) $invoice['id']);
        self::updateRow($row['id'], array(
            'uid' => $uid,
            'invoice_id' => (string) $invoice['id'],
            'payment_url' => (string) $invoice['payment_url'],
            'expected_amount' => $expectedAmount,
            'expected_currency' => $expectedCurrency,
            'last_status' => isset($invoice['status']) ? (string) $invoice['status'] : 'created',
        ));

        self::log('create', 'created', $orderUid, array('invoice' => $invoice['id'], 'amount' => $expectedAmount, 'currency' => $expectedCurrency));

        return array('payment_url' => (string) $invoice['payment_url'], 'invoice_id' => (string) $invoice['id']);
    }

    private static function reusableInvoice(array $row, $expectedAmount, $expectedCurrency) {
        if (strtoupper((string) $row['expected_currency']) !== $expectedCurrency || abs((float) $row['expected_amount'] - (float) $expectedAmount) > 0.005) {
            return null;
        }

        $result = self::client()->getInvoice(Pay77Client::invoiceIdFromUid($row['uid']));
        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            return null;
        }

        $invoice = $result['data']['invoice'];
        if (empty($invoice['status']) || $invoice['status'] !== 'created' || empty($invoice['payment_url']) || !Pay77Client::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
            return null;
        }

        if (!empty($invoice['expired_at']) && strtotime((string) $invoice['expired_at']) <= time()) {
            return null;
        }

        return $invoice;
    }

    private static function invoicePayload($orderId, $orderUid, $invNum, $token, $expectedAmount, $expectedCurrency) {
        $shopName = isset($GLOBALS['PHPShopSystem']) && is_object($GLOBALS['PHPShopSystem']) ? $GLOBALS['PHPShopSystem']->getValue('name') : $_SERVER['SERVER_NAME'];
        $title = self::toUtf8('Заказ №' . $orderUid . ', ' . $shopName);

        $successUrl = self::siteUrl() . '/success/?payment=pay77&order=' . rawurlencode($invNum) . '&token=' . $token;
        $failUrl = self::siteUrl() . '/fail/?payment=pay77&order=' . rawurlencode($invNum) . '&token=' . $token;

        $payload = array(
            'merchant_invoice_id' => (string) $orderId,
            'title' => array('en' => $title, 'ru' => $title),
            'description' => array('en' => self::toUtf8(self::orderDescription($orderId)), 'ru' => self::toUtf8(self::orderDescription($orderId))),
            'expiration_time' => max(5, min(1440, (int) self::setting('expiration_time', 30) ?: 30)),
            'invoice_type' => 'fiat',
            'fiat_currency_code' => $expectedCurrency,
            'fiat_amount' => $expectedAmount,
        );

        if (strlen($successUrl) <= self::MAX_RETURN_URL) {
            $payload['return_success_url'] = $successUrl;
        }
        if (strlen($failUrl) <= self::MAX_RETURN_URL) {
            $payload['return_fail_url'] = $failUrl;
        }
        if (strlen($successUrl) <= self::MAX_BUTTON_URL) {
            $payload['paid_button_name'] = 'callback';
            $payload['paid_button_url'] = $successUrl;
        }

        $accepted = array_values(array_unique(array_filter(array_map('trim', explode(',', strtoupper((string) self::setting('accepted_crypto')))))));
        if ($accepted) {
            $payload['accepted_crypto'] = $accepted;
        }

        return $payload;
    }

    private static function orderDescription($orderId) {
        $order = new PHPShopOrderFunction((int) $orderId);
        $data = $order->unserializeParam('orders');
        $lines = array();
        if (is_array($data) && !empty($data['Cart']['cart']) && is_array($data['Cart']['cart'])) {
            foreach ($data['Cart']['cart'] as $product) {
                $lines[] = (isset($product['num']) ? (float) $product['num'] : 1) . ' x ' . (isset($product['name']) ? $product['name'] : '');
            }
        }
        $description = implode(', ', $lines);
        return strlen($description) > 500 ? substr($description, 0, 497) . '...' : $description;
    }

    public static function syncRow(array $row) {
        require_once __DIR__ . '/Wait110.php';
        $guard110=\Pay77Wait110_phpshop::guard($row['uid']);
        $row=self::rowByUid($row['uid']); if (!$row) return null;

        if ($row['uid'] === '') {
            return null;
        }

        $status110=(string)($row['last_status']??'');
        if(!\Pay77Wait110_phpshop::begin($row['uid'],$status110,'install',\Pay77Wait110_phpshop::$hook || !empty($GLOBALS['Pay77Wait110_phpshop_verified']))){return $status110!==''?['status'=>$status110]:null;}
        try {
        $result = self::client()->getInvoice(Pay77Client::invoiceIdFromUid($row['uid']));
        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            self::log('sync', 'error', $row['order_uid'], $result['error'] ?: 'unexpected response');
            return null;
        }

        $invoice = $result['data']['invoice'];
        if (($invoice['id'] ?? '') !== Pay77Client::invoiceIdFromUid($row['uid']) ||
            ($invoice['uid'] ?? '') !== $row['uid'] ||
            (string)($invoice['merchant_invoice_id'] ?? '') !== (string)$row['order_id']) {
            throw new \RuntimeException('77 Pay invoice identity mismatch');
        }

        self::applyInvoice($row, $invoice);
        \Pay77Wait110_phpshop::finish($invoice['status']??null);
        return $invoice;
        } finally { \Pay77Wait110_phpshop::finish(); }
    }

    public static function applyInvoice(array $row, array $invoice) {
        $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
        $invoiceId = isset($invoice['id']) ? (string) $invoice['id'] : Pay77Client::invoiceIdFromUid($row['uid']);

        if ($status === '') {
            return;
        }

        if (!empty($invoice['merchant_invoice_id']) && (string) $invoice['merchant_invoice_id'] !== (string) $row['order_id']) {
            self::log('sync', 'skipped', $row['order_uid'], sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order #%d', $invoiceId, $invoice['merchant_invoice_id'], $row['order_id']));
            return;
        }

        $orders = new PHPShopOrm($GLOBALS['SysValue']['base']['orders']);
        $order = $orders->select(array('id', 'uid', 'statusi', 'paid', 'status'), array('id' => '=' . (int) $row['order_id']), false, array('limit' => 1));
        if (!is_array($order) || empty($order['uid'])) {
            return;
        }

        $paidStatus = self::paidStatusId();
        $isPaid = (int) $order['paid'] === 1 || (int) $order['statusi'] === $paidStatus;

        if ($row['last_status'] === $status && ($status !== 'paid' || $isPaid)) {
            return;
        }

        if ($status === 'paid') {
            if (!$isPaid) {
                $mismatch = self::amountMismatch($row, $invoice);
                if ($mismatch !== '') {
                    self::log('payment', 'mismatch', $row['order_uid'], $mismatch);
                    self::appendManagerNote($order, self::fromUtf8($mismatch));
                    self::changeOrderStatus($order, (int) self::setting('status_mismatch', 0));
                } else {
                    self::markPaid($row, $order, $invoice, $invoiceId, $paidStatus);
                }
            }
        } elseif (in_array($status, Pay77Client::$expiredStatuses, true)) {
            if ((int) $order['statusi'] === 0 && !$isPaid) {
                self::appendManagerNote($order, '77 Pay: счёт ' . $invoiceId . ' истёк без оплаты.');
                self::changeOrderStatus($order, (int) self::setting('status_expired', 0));
                self::log('payment', 'expired', $row['order_uid'], $invoiceId);
            }
        } elseif (in_array($status, Pay77Client::$failedStatuses, true)) {
            if ((int) $order['statusi'] === 0 && !$isPaid) {
                self::appendManagerNote($order, '77 Pay: оплата счёта ' . $invoiceId . ' не прошла (' . $status . ').');
                self::changeOrderStatus($order, (int) self::setting('status_failed', 0));
                self::log('payment', 'failed', $row['order_uid'], $invoiceId . ' ' . $status);
            }
        } elseif (in_array($status, Pay77Client::$pendingStatuses, true) && $status !== 'created') {
            self::log('payment', $status, $row['order_uid'], $invoiceId);
        }

        self::updateRow($row['id'], array('last_status' => $status));
    }

    private static function markPaid(array $row, array $order, array $invoice, $invoiceId, $paidStatus) {
        $payments = new PHPShopOrm($GLOBALS['SysValue']['base']['payment']);
        $payments->insert(array(
            'uid_new' => $row['inv_num'],
            'name_new' => self::PAYMENT_NAME,
            'sum_new' => (float) $row['expected_amount'],
            'datas_new' => time(),
        ));

        self::appendManagerNote($order, '77 Pay: счёт ' . $invoiceId . ' оплачен, получено ' . (isset($invoice['amount']) ? $invoice['amount'] : '') . ' ' . (isset($invoice['currency_code']) ? $invoice['currency_code'] : '') . '.');

        $orderFunction = new PHPShopOrderFunction((int) $order['id']);
        $orderFunction->changeStatus($paidStatus, (int) $order['statusi']);

        $orders = new PHPShopOrm($GLOBALS['SysValue']['base']['orders']);
        $orders->update(array('statusi_new' => $paidStatus, 'paid_new' => 1), array('id' => '=' . (int) $order['id']));

        self::log('payment', 'paid', $row['order_uid'], array('invoice' => $invoiceId, 'amount' => isset($invoice['amount']) ? $invoice['amount'] : null, 'currency' => isset($invoice['currency_code']) ? $invoice['currency_code'] : null));
    }

    private static function changeOrderStatus(array $order, $statusId) {
        if ($statusId <= 0 || (int) $order['statusi'] === $statusId) {
            return;
        }

        $orderFunction = new PHPShopOrderFunction((int) $order['id']);
        $orderFunction->changeStatus($statusId, (int) $order['statusi']);

        $orders = new PHPShopOrm($GLOBALS['SysValue']['base']['orders']);
        $orders->update(array('statusi_new' => $statusId), array('id' => '=' . (int) $order['id']));
    }

    private static function appendManagerNote(array $order, $note) {
        $status = @unserialize((string) $order['status']);
        if (!is_array($status)) {
            $status = array('maneger' => '', 'time' => '');
        }
        $status['maneger'] = trim((isset($status['maneger']) ? $status['maneger'] : '') . "\n" . date('d.m.Y H:i') . ' ' . $note);

        $orders = new PHPShopOrm($GLOBALS['SysValue']['base']['orders']);
        $orders->update(array('status_new' => serialize($status)), array('id' => '=' . (int) $order['id']));
    }

    public static function paidStatusId() {
        $statusId = (int) self::setting('status_paid', 101);
        if ($statusId <= 0) {
            $statusId = 101;
        }

        if ($statusId === 101) {
            $orm = new PHPShopOrm($GLOBALS['SysValue']['base']['order_status']);
            $data = $orm->select(array('id'), array('id' => '=101'), false, array('limit' => 1));
            if (!is_array($data) || empty($data['id'])) {
                $orm->clean();
                $orm->insert(array('id_new' => 101, 'name_new' => 'Оплачено платежными системами', 'color_new' => '#ccff00'));
            }
        }

        return $statusId;
    }

    private static function amountMismatch(array $row, array $invoice) {
        $orderAmount = isset($row['expected_amount']) ? $row['expected_amount'] : null;
        $orderCurrency = isset($row['expected_currency']) ? $row['expected_currency'] : null;
        if (!is_numeric($orderAmount) || !is_finite((float)$orderAmount) || (float)$orderAmount <= 0 || !is_string($orderCurrency) || trim($orderCurrency) === '') {
            return 'Missing order amount or currency. Review payment manually.';
        }
        $useFiat = isset($invoice['fiat_currency_code']) && is_string($invoice['fiat_currency_code']) && strtoupper($invoice['fiat_currency_code']) === strtoupper($orderCurrency) && isset($invoice['fiat_amount']);
        $field = $useFiat ? 'fiat_amount' : 'amount';
        if (!isset($invoice[$field]) || !is_numeric($invoice[$field]) || !is_finite((float)$invoice[$field]) || (float)$invoice[$field] <= 0) {
            return 'Missing or invalid invoice amount. Review payment manually.';
        }


        $expectedAmount = (float) $row['expected_amount'];
        $expectedCurrency = strtoupper((string) $row['expected_currency']);
        if ($expectedCurrency === '') {
            return '';
        }

        $fiatCurrency = strtoupper((string) (isset($invoice['fiat_currency_code']) ? $invoice['fiat_currency_code'] : ''));
        if ($fiatCurrency === $expectedCurrency && isset($invoice['fiat_amount'])) {
            $actualAmount = (float) $invoice['fiat_amount'];
            $actualRaw = (string) $invoice['fiat_amount'];
            $actualCurrency = $fiatCurrency;
            $tolerance = 0.01;
        } else {
            if (!isset($invoice['amount'])) {
                return '';
            }
            $actualAmount = (float) $invoice['amount'];
            $actualRaw = (string) $invoice['amount'];
            $actualCurrency = strtoupper((string) (isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
            $tolerance = 0.00000001;
        }

        if ($actualCurrency === $expectedCurrency && abs($actualAmount - $expectedAmount) <= $tolerance) {
            return '';
        }

        return sprintf('77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.', number_format($expectedAmount, 2, '.', ''), $expectedCurrency, $actualRaw, $actualCurrency);
    }

    public static function handleReturn($invNum, $token) {
        $row = self::rowByToken($invNum, $token);
        if (!$row) {
            return null;
        }

        require_once __DIR__ . '/Wait110.php';
        $tick110=isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']==='GET' && \Pay77Wait110_phpshop::claim($row['uid'],time());
        $status = (string) $row['last_status'];
        if ($status !== 'paid') {
            $invoice = self::syncRow($row);
            if (is_array($invoice) && isset($invoice['status'])) {
                $status = (string) $invoice['status'];
            }
        }

        
        if ($tick110) \Pay77Wait110_phpshop::wait($status);
        return array('row' => $row, 'status' => $status, 'failed' => in_array($status, Pay77Client::$failedStatuses, true) || in_array($status, Pay77Client::$expiredStatuses, true));
    }

    public static function paymentLinkForOrder($orderFunction) {
        $orderId = (int) $orderFunction->objID;
        $row = self::rowByOrderId($orderId);
        $total = (float) str_replace(' ', '', $orderFunction->getTotal());
        $currency = self::currencyCode($orderFunction->default_valuta_code, $orderFunction->default_valuta_iso);

        if ($row && $row['uid'] !== '' && in_array($row['last_status'], Pay77Client::$pendingStatuses, true) && $row['payment_url'] !== '') {
            return $row['payment_url'];
        }

        $result = self::startPayment($orderId, $orderFunction->objRow['uid'], $total, $currency, '');
        return isset($result['payment_url']) ? $result['payment_url'] : '';
    }
}
