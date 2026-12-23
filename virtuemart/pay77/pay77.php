<?php

defined('_JEXEC') or die('Restricted access');

if (!class_exists('vmPSPlugin')) {
    require JPATH_VM_PLUGINS . DS . 'vmpsplugin.php';
}
if (!class_exists('Pay77VmClient')) {
    require __DIR__ . '/pay77/helpers/client.php';
}

class plgVmPaymentPay77 extends vmPSPlugin
{
    const MAX_RETURN_URL = 500;
    const MAX_BUTTON_URL = 250;
    const MAX_DESCRIPTION = 500;

    public function __construct(&$subject, $config)
    {
        parent::__construct($subject, $config);

        $this->_loggable = true;
        $this->tableFields = array_keys($this->getTableSQLFields());
        $this->_tablepkey = 'id';
        $this->_tableId = 'id';

        $varsToPush = $this->getVarsToPush();
        $this->addVarsToPushCore($varsToPush, 1);
        $this->setConfigParameterable($this->_configTableFieldName, $varsToPush);
        $this->setConvertable(array('min_amount', 'max_amount', 'cost_per_transaction', 'cost_min_transaction'));
    }

    public function getVmPluginCreateTableSQL()
    {
        return $this->createTableSQL('Payment 77 Pay Table');
    }

    public function getTableSQLFields()
    {
        return array(
            'id' => 'int(1) UNSIGNED NOT NULL AUTO_INCREMENT',
            'virtuemart_order_id' => 'int(1) UNSIGNED',
            'order_number' => 'char(64)',
            'virtuemart_paymentmethod_id' => 'mediumint(1) UNSIGNED',
            'payment_name' => 'varchar(5000)',
            'payment_order_total' => 'decimal(15,5) NOT NULL DEFAULT \'0.00000\'',
            'payment_currency' => 'char(3)',
            'email_currency' => 'char(3)',
            'cost_per_transaction' => 'decimal(10,2)',
            'cost_min_transaction' => 'decimal(10,2)',
            'cost_percent_total' => 'decimal(10,2)',
            'tax_id' => 'smallint(1)',
            'pay77_token' => 'char(64)',
            'pay77_uid' => 'char(32)',
            'pay77_invoice_id' => 'char(40)',
            'pay77_payment_url' => 'varchar(1000)',
            'pay77_status' => 'char(40)',
        );
    }

    public function plgVmConfirmedOrder($cart, $order)
    {
        if (!($method = $this->getVmPluginMethod($order['details']['BT']->virtuemart_paymentmethod_id))) {
            return null;
        }
        if (!$this->selectedThisElement($method->payment_element)) {
            return false;
        }
        $this->_currentMethod = $method;

        vmLanguage::loadJLang('com_virtuemart', true);
        vmLanguage::loadJLang('com_virtuemart_orders', true);

        $this->getPaymentCurrency($method, $order['details']['BT']->payment_currency_id);
        $currencyCode3 = strtoupper((string) ShopFunctions::getCurrencyByID($method->payment_currency, 'currency_code_3'));
        $emailCurrency = $this->getEmailCurrency($method);
        $totalInPaymentCurrency = vmPSPlugin::getAmountInCurrency($order['details']['BT']->order_total, $method->payment_currency);
        $amount = number_format((float) $totalInPaymentCurrency['value'], 2, '.', '');

        if ((float) $amount <= 0) {
            return $this->failConfirmedOrder($cart, $order, $method, vmText::_('VMPAYMENT_PAY77_AMOUNT_INCORRECT'));
        }
        if (trim((string) $method->api_key) === '') {
            return $this->failConfirmedOrder($cart, $order, $method, vmText::_('VMPAYMENT_PAY77_NOT_CONFIGURED'));
        }

        $token = bin2hex(random_bytes(16));
        $dbValues = array(
            'order_number' => $order['details']['BT']->order_number,
            'payment_name' => $this->renderPluginName($method),
            'virtuemart_paymentmethod_id' => (int) $order['details']['BT']->virtuemart_paymentmethod_id,
            'cost_per_transaction' => $method->cost_per_transaction,
            'cost_min_transaction' => $method->cost_min_transaction,
            'cost_percent_total' => $method->cost_percent_total,
            'payment_currency' => $currencyCode3,
            'email_currency' => $emailCurrency,
            'payment_order_total' => $totalInPaymentCurrency['value'],
            'tax_id' => $method->tax_id,
            'pay77_token' => $token,
            'pay77_status' => '',
        );
        $this->storePSPluginInternalData($dbValues);

        $result = $this->client($method)->createInvoice($this->invoicePayload($order, $method, $amount, $currencyCode3, $token));

        if (!$result['ok']) {
            $this->log($method, 'Invoice creation failed for order ' . $order['details']['BT']->order_number . ': ' . $result['error'], 'error');

            return $this->failConfirmedOrder($cart, $order, $method, vmText::sprintf('VMPAYMENT_PAY77_INVOICE_FAILED', $result['error']));
        }

        $invoice = isset($result['data']['invoice']) ? $result['data']['invoice'] : null;
        if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !Pay77VmClient::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
            $this->log($method, 'Unexpected create response for order ' . $order['details']['BT']->order_number . ': ' . json_encode($result['data']), 'error');

            return $this->failConfirmedOrder($cart, $order, $method, vmText::sprintf('VMPAYMENT_PAY77_INVOICE_FAILED', vmText::_('VMPAYMENT_PAY77_UNEXPECTED_RESPONSE')));
        }

        $uid = isset($invoice['uid']) ? (string) $invoice['uid'] : Pay77VmClient::uidFromInvoiceId((string) $invoice['id']);
        $status = isset($invoice['status']) ? (string) $invoice['status'] : 'created';
        $this->updateRow((int) $order['details']['BT']->virtuemart_order_id, array(
            'pay77_uid' => $uid,
            'pay77_invoice_id' => (string) $invoice['id'],
            'pay77_payment_url' => (string) $invoice['payment_url'],
            'pay77_status' => $status,
        ));

        $modelOrder = VmModel::getModel('orders');
        $modelOrder->updateStatusForOneOrder((int) $order['details']['BT']->virtuemart_order_id, array(
            'order_status' => $this->status($method, 'status_pending', 'P'),
            'customer_notified' => 1,
            'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_CREATED', $invoice['id'], $amount, $currencyCode3),
        ), true);

        $this->log($method, 'Invoice ' . $invoice['id'] . ' created for order ' . $order['details']['BT']->order_number);

        $cart->_confirmDone = false;
        $cart->_dataValidated = false;
        $cart->setCartIntoSession(false, true);

        JFactory::getApplication()->redirect((string) $invoice['payment_url']);

        return true;
    }

    public function plgVmOnPaymentNotification()
    {
        $action = vRequest::getCmd('pay77', '');
        if ($action === 'cron' || $action === 'sync') {
            return $this->handleMaintenance($action);
        }

        $raw = (string) file_get_contents('php://input');
        $payload = json_decode($raw, true);

        if (!is_array($payload)) {
            if ($raw === '' && vRequest::getCmd('option', '') !== '') {
                return null;
            }

            return $this->respond(400, 'Invalid JSON');
        }

        $uid = '';
        if (!empty($payload['uid'])) {
            $uid = (string) $payload['uid'];
        } elseif (!empty($payload['id'])) {
            $uid = Pay77VmClient::uidFromInvoiceId((string) $payload['id']);
        }
        if ($uid === '') {
            return $this->respond(400, 'Missing invoice uid');
        }

        $row = $this->rowByUid($uid);
        if (!$row) {
            return $this->respond(404, 'Order not found');
        }

        $method = $this->getVmPluginMethod((int) $row->virtuemart_paymentmethod_id);
        if (!$method || !$this->selectedThisElement($method->payment_element)) {
            return $this->respond(404, 'Payment method not found');
        }
        $this->_currentMethod = $method;
        $this->log($method, 'Webhook received: ' . $raw);

        $publicKey = trim((string) $method->public_key);
        if ($publicKey !== '') {
            $signature = Pay77VmClient::signatureFromServer($_SERVER);
            if (Pay77VmClient::verifySignature($raw, $signature, $publicKey)) {
                $this->log($method, 'Webhook signature verified for order ' . $row->order_number);
            } else {
                $this->log($method, 'Webhook signature could not be verified for order ' . $row->order_number . '; falling back to the API lookup.', 'warning');
            }
        }

        $invoice = $this->sync($row, $method);

        return $invoice === null ? $this->respond(500, 'Sync failed') : $this->respond(200, 'OK');
    }

    public function plgVmOnPaymentResponseReceived(&$html, &$paymentResponse = null)
    {
        if (!class_exists('VirtueMartCart')) {
            require VMPATH_SITE . DS . 'helpers' . DS . 'cart.php';
        }
        if (!class_exists('VirtueMartModelOrders')) {
            require VMPATH_ADMIN . DS . 'models' . DS . 'orders.php';
        }
        vmLanguage::loadJLang('com_virtuemart', true);
        vmLanguage::loadJLang('com_virtuemart_orders', true);

        $methodId = vRequest::getInt('pm', 0);
        $orderNumber = vRequest::getString('on', '');
        $token = vRequest::getString('tk', '');

        if (!($method = $this->getVmPluginMethod($methodId))) {
            return null;
        }
        if (!$this->selectedThisElement($method->payment_element)) {
            return null;
        }
        $this->_currentMethod = $method;

        if (!($orderId = VirtueMartModelOrders::getOrderIdByOrderNumber($orderNumber))) {
            return null;
        }
        $row = $this->getDataByOrderId($orderId);
        if (!$row || $token === '' || !hash_equals((string) $row->pay77_token, $token)) {
            return null;
        }

        $invoice = $this->sync($row, $method);
        $status = is_array($invoice) && isset($invoice['status']) ? (string) $invoice['status'] : (string) $this->rowByOrderId($orderId)->pay77_status;

        $modelOrder = VmModel::getModel('orders');
        $order = $modelOrder->getOrder($orderId);
        $paymentName = $this->renderPluginName($method);

        $failed = vRequest::getCmd('r', '') === 'fail'
            || in_array($status, Pay77VmClient::FAILED_STATUSES, true)
            || in_array($status, Pay77VmClient::EXPIRED_STATUSES, true);

        $html = '<table class="vm-pay77-response">' . "\n";
        $html .= $this->getHtmlRow('VMPAYMENT_PAY77_PAYMENT_METHOD', $paymentName);
        $html .= $this->getHtmlRow('VMPAYMENT_PAY77_ORDER_NUMBER', $orderNumber);
        $html .= $this->getHtmlRow('VMPAYMENT_PAY77_INVOICE', $row->pay77_invoice_id);
        $html .= $this->getHtmlRow('VMPAYMENT_PAY77_INVOICE_STATUS', $status !== '' ? $status : 'created');
        $html .= '</table>' . "\n";

        if ($failed) {
            if ($paymentResponse !== null) {
                $paymentResponse = vmText::_('VMPAYMENT_PAY77_PAYMENT_FAILED');
            }
            $html .= '<br /><a class="vm-button-correct" href="' . JRoute::_('index.php?option=com_virtuemart&view=cart', false) . '">' . vmText::_('VMPAYMENT_PAY77_BACK_TO_CART') . '</a>';

            return true;
        }

        if ($paymentResponse !== null) {
            $paymentResponse = $status === 'paid' ? vmText::_('COM_VIRTUEMART_CART_THANKYOU') : vmText::_('VMPAYMENT_PAY77_PAYMENT_PENDING');
        }

        $link = JRoute::_('index.php?option=com_virtuemart&view=orders&layout=details&order_number=' . $orderNumber . '&order_pass=' . $order['details']['BT']->order_pass, false);
        $html .= '<br /><a class="vm-button-correct" href="' . $link . '">' . vmText::_('COM_VIRTUEMART_ORDER_VIEW_ORDER') . '</a>';

        $cart = VirtueMartCart::getCart();
        $cart->emptyCart();

        return true;
    }

    public function plgVmOnUserPaymentCancel()
    {
        if (!class_exists('VirtueMartModelOrders')) {
            require VMPATH_ADMIN . DS . 'models' . DS . 'orders.php';
        }

        $orderNumber = vRequest::getString('on', '');
        $methodId = vRequest::getInt('pm', 0);

        if ($orderNumber === '' || !$methodId || !$this->selectedThisByMethodId($methodId)) {
            return null;
        }
        if (!($orderId = VirtueMartModelOrders::getOrderIdByOrderNumber($orderNumber))) {
            return null;
        }
        if (!$this->getDataByOrderId($orderId)) {
            return null;
        }

        vmInfo(vmText::_('VMPAYMENT_PAY77_PAYMENT_CANCELLED'));
        $this->handlePaymentUserCancel($orderId);

        return true;
    }

    public function plgVmOnShowOrderBEPayment($orderId, $methodId)
    {
        if (!$this->selectedThisByMethodId($methodId)) {
            return null;
        }
        if (!($row = $this->getDataByOrderId($orderId))) {
            return null;
        }
        vmLanguage::loadJLang('com_virtuemart');
        $method = $this->getVmPluginMethod((int) $methodId);

        $html = '<table class="adminlist table">' . "\n";
        $html .= $this->getHtmlHeaderBE();
        $html .= $this->getHtmlRowBE('COM_VIRTUEMART_PAYMENT_NAME', $row->payment_name);
        $html .= $this->getHtmlRowBE('VMPAYMENT_PAY77_INVOICE', $row->pay77_invoice_id);
        $html .= $this->getHtmlRowBE('VMPAYMENT_PAY77_INVOICE_STATUS', $row->pay77_status);
        $html .= $this->getHtmlRowBE('VMPAYMENT_PAY77_EXPECTED', $row->payment_order_total . ' ' . $row->payment_currency);
        if (!empty($row->pay77_payment_url)) {
            $html .= $this->getHtmlRowBE('VMPAYMENT_PAY77_PAYMENT_URL', '<a href="' . htmlspecialchars($row->pay77_payment_url) . '" target="_blank" rel="noopener">' . htmlspecialchars($row->pay77_payment_url) . '</a>');
        }
        if ($method && trim((string) $method->cron_token) !== '') {
            $syncUrl = $this->maintenanceUrl($method, 'sync') . '&on=' . urlencode($row->order_number);
            $html .= $this->getHtmlRowBE('VMPAYMENT_PAY77_RECHECK', '<a href="' . htmlspecialchars($syncUrl) . '" target="_blank" rel="noopener">' . vmText::_('VMPAYMENT_PAY77_RECHECK_LINK') . '</a>');
        }
        $html .= '</table>' . "\n";

        return $html;
    }

    public function plgVmOnStoreInstallPaymentPluginTable($jpluginId)
    {
        return $this->onStoreInstallPluginTable($jpluginId);
    }

    public function plgVmOnSelectCheckPayment(VirtueMartCart $cart, &$msg)
    {
        return $this->onSelectCheck($cart);
    }

    public function plgVmDisplayListFEPayment(VirtueMartCart $cart, $selected, &$htmlIn)
    {
        return $this->displayListFE($cart, $selected, $htmlIn);
    }

    public function plgVmOnSelectedCalculatePricePayment(VirtueMartCart $cart, array &$cartPrices, &$cartPricesName)
    {
        return $this->onSelectedCalculatePrice($cart, $cartPrices, $cartPricesName);
    }

    public function plgVmOnCheckAutomaticSelectedPayment(VirtueMartCart $cart, array $cartPrices, &$paymentCounter)
    {
        return $this->onCheckAutomaticSelected($cart, $cartPrices, $paymentCounter);
    }

    public function plgVmOnShowOrderFEPayment($orderId, $methodId, &$paymentName)
    {
        $this->onShowOrderFE($orderId, $methodId, $paymentName);
    }

    public function plgVmDeclarePluginParamsPaymentVM3(&$data)
    {
        return $this->declarePluginParams('payment', $data);
    }

    public function plgVmSetOnTablePluginParamsPayment($name, $id, &$table)
    {
        return $this->setOnTablePluginParams($name, $id, $table);
    }

    public function plgVmOnShowOrderPrintPayment($orderNumber, $methodId)
    {
        return $this->onShowOrderPrint($orderNumber, $methodId);
    }

    public function sync($row, $method)
    {
        if ((string) $row->pay77_uid === '') {
            return null;
        }

        $result = $this->client($method)->getInvoice(Pay77VmClient::invoiceIdFromUid((string) $row->pay77_uid));
        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            $this->log($method, 'Sync failed for order ' . $row->order_number . ': ' . ($result['error'] ?: 'unexpected response'), 'error');

            return null;
        }

        $invoice = $result['data']['invoice'];
        $this->apply($row, $invoice, $method);

        return $invoice;
    }

    private function apply($row, array $invoice, $method)
    {
        $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
        $invoiceId = isset($invoice['id']) ? (string) $invoice['id'] : Pay77VmClient::invoiceIdFromUid((string) $row->pay77_uid);
        if ($status === '') {
            return;
        }

        if (!empty($invoice['merchant_invoice_id']) && (string) $invoice['merchant_invoice_id'] !== (string) $row->order_number) {
            $this->log($method, sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order %s; skipped.', $invoiceId, $invoice['merchant_invoice_id'], $row->order_number), 'error');

            return;
        }

        $modelOrder = VmModel::getModel('orders');
        $order = $modelOrder->getOrder((int) $row->virtuemart_order_id);
        if (empty($order['details']['BT'])) {
            return;
        }
        $current = (string) $order['details']['BT']->order_status;
        $successStatus = $this->status($method, 'status_success', 'C');
        $pendingStatus = $this->status($method, 'status_pending', 'P');
        $isPaid = $current === $successStatus;

        if ((string) $row->pay77_status === $status && ($status !== 'paid' || $isPaid)) {
            return;
        }

        $update = null;
        if ($status === 'paid') {
            if (!$isPaid) {
                $mismatch = $this->amountMismatch($row, $invoice);
                if ($mismatch !== '') {
                    $this->log($method, 'Order ' . $row->order_number . ': ' . $mismatch, 'warning');
                    $update = array('order_status' => $this->status($method, 'status_mismatch', $pendingStatus), 'customer_notified' => 0, 'comments' => $mismatch);
                } else {
                    $received = trim((isset($invoice['amount']) ? $invoice['amount'] : '') . ' ' . (isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
                    $update = array('order_status' => $successStatus, 'customer_notified' => 1, 'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_PAID', $invoiceId, $received));
                }
            }
        } elseif (in_array($status, Pay77VmClient::EXPIRED_STATUSES, true)) {
            if ($current === $pendingStatus) {
                $update = array('order_status' => $this->status($method, 'status_expired', 'X'), 'customer_notified' => 0, 'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_EXPIRED', $invoiceId));
            }
        } elseif (in_array($status, Pay77VmClient::FAILED_STATUSES, true)) {
            if ($current === $pendingStatus) {
                $update = array('order_status' => $this->status($method, 'status_failed', 'X'), 'customer_notified' => 0, 'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_FAILED', $invoiceId, $status));
            }
        } elseif (in_array($status, Pay77VmClient::PENDING_STATUSES, true) && $status !== 'created') {
            $update = array('order_status' => $current, 'customer_notified' => 0, 'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_STATUS', $invoiceId, $status));
        }

        if ($update !== null) {
            $modelOrder->updateStatusForOneOrder((int) $row->virtuemart_order_id, $update, true);
        }

        $this->updateRow((int) $row->virtuemart_order_id, array('pay77_status' => $status));
        $row->pay77_status = $status;
    }

    private function handleMaintenance($action)
    {
        $token = vRequest::getString('token', '');
        $method = $this->methodByCronToken($token);
        if (!$method) {
            return $this->respond(403, 'Forbidden');
        }
        $this->_currentMethod = $method;

        if ($action === 'sync') {
            if (!class_exists('VirtueMartModelOrders')) {
                require VMPATH_ADMIN . DS . 'models' . DS . 'orders.php';
            }
            $orderNumber = vRequest::getString('on', '');
            $orderId = $orderNumber !== '' ? VirtueMartModelOrders::getOrderIdByOrderNumber($orderNumber) : 0;
            $row = $orderId ? $this->rowByOrderId((int) $orderId) : null;
            if (!$row) {
                return $this->respond(404, 'Order not found');
            }
            $rowMethod = $this->getVmPluginMethod((int) $row->virtuemart_paymentmethod_id) ?: $method;
            $invoice = $this->sync($row, $rowMethod);

            return $invoice === null
                ? $this->respond(500, 'Sync failed')
                : $this->respond(200, 'OK ' . $row->order_number . ' ' . (isset($invoice['id']) ? $invoice['id'] : '') . ' ' . (isset($invoice['status']) ? $invoice['status'] : ''));
        }

        $lines = array();
        foreach ($this->pendingRows(50) as $row) {
            $rowMethod = $this->getVmPluginMethod((int) $row->virtuemart_paymentmethod_id) ?: $method;
            $invoice = $this->sync($row, $rowMethod);
            $lines[] = $row->order_number . ' ' . ($invoice === null ? 'error' : (isset($invoice['status']) ? $invoice['status'] : ''));
        }

        return $this->respond(200, 'OK ' . count($lines) . ($lines ? "\n" . implode("\n", $lines) : ''));
    }

    private function failConfirmedOrder($cart, $order, $method, $message)
    {
        $modelOrder = VmModel::getModel('orders');
        $modelOrder->updateStatusForOneOrder((int) $order['details']['BT']->virtuemart_order_id, array(
            'order_status' => $this->status($method, 'status_failed', 'X'),
            'customer_notified' => 0,
            'comments' => vmText::sprintf('VMPAYMENT_PAY77_COMMENT_CREATE_FAILED', $message),
        ), true);

        $this->processConfirmedOrderPaymentResponse(0, $cart, $order, $message, $this->renderPluginName($method));

        return false;
    }

    private function invoicePayload($order, $method, $amount, $currencyCode3, $token)
    {
        $bt = $order['details']['BT'];
        $vendorName = '';
        if (class_exists('VmModel')) {
            $vendor = VmModel::getModel('vendor')->getVendor((int) $bt->virtuemart_vendor_id);
            $vendorName = $vendor && !empty($vendor->vendor_store_name) ? (string) $vendor->vendor_store_name : '';
        }
        $title = 'Order ' . $bt->order_number . ($vendorName !== '' ? ' at ' . $vendorName : '');
        $description = $this->orderDescription($order);

        $root = JUri::root();
        $itemId = vRequest::getInt('Itemid', 0);
        $lang = vRequest::getCmd('lang', '');
        $base = $root . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginresponsereceived&on=' . urlencode($bt->order_number) . '&pm=' . (int) $bt->virtuemart_paymentmethod_id . '&tk=' . $token . ($itemId ? '&Itemid=' . $itemId : '') . ($lang !== '' ? '&lang=' . $lang : '');
        $successUrl = $base;
        $failUrl = $base . '&r=fail';

        $payload = array(
            'merchant_invoice_id' => (string) $bt->order_number,
            'title' => array('en' => $title, 'ru' => $title),
            'description' => array('en' => $description, 'ru' => $description),
            'expiration_time' => max(5, min(1440, (int) $method->expiration_time ?: 30)),
            'invoice_type' => 'fiat',
            'fiat_currency_code' => $currencyCode3,
            'fiat_amount' => $amount,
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

        $accepted = $this->acceptedCrypto($method);
        if ($accepted) {
            $payload['accepted_crypto'] = $accepted;
        }

        return $payload;
    }

    private function orderDescription($order)
    {
        $lines = array();
        foreach (isset($order['items']) ? (array) $order['items'] : array() as $item) {
            $lines[] = (int) $item->product_quantity . ' x ' . $item->order_item_name;
        }
        $description = implode(', ', $lines);

        return mb_strlen($description) > self::MAX_DESCRIPTION ? mb_substr($description, 0, self::MAX_DESCRIPTION - 3) . '...' : $description;
    }

    private function amountMismatch($row, array $invoice)
    {
        $expectedAmount = (float) $row->payment_order_total;
        $expectedCurrency = strtoupper((string) $row->payment_currency);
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

    private function acceptedCrypto($method)
    {
        $raw = isset($method->accepted_crypto) ? $method->accepted_crypto : array();
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }
        $codes = array();
        foreach ((array) $raw as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '') {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }

    private function status($method, $field, $default)
    {
        return isset($method->{$field}) && (string) $method->{$field} !== '' ? (string) $method->{$field} : $default;
    }

    private function client($method)
    {
        $plugin = $this;

        return new Pay77VmClient($method->api_base_url, $method->api_key, function ($message) use ($plugin, $method) {
            $plugin->log($method, $message);
        });
    }

    public function log($method, $text, $type = 'message')
    {
        if ($type === 'error' || $type === 'warning' || !empty($method->debug)) {
            $this->logInfo($text, $type === 'warning' ? 'message' : $type, true);
        }
    }

    private function methodByCronToken($token)
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }

        $db = JFactory::getDbo();
        $db->setQuery('SELECT `virtuemart_paymentmethod_id` FROM `#__virtuemart_paymentmethods` WHERE `payment_element` = ' . $db->quote($this->_name) . ' AND `published` = 1');
        foreach ((array) $db->loadColumn() as $id) {
            $method = $this->getVmPluginMethod((int) $id);
            if ($method && trim((string) $method->cron_token) !== '' && hash_equals(trim((string) $method->cron_token), $token)) {
                return $method;
            }
        }

        return null;
    }

    private function maintenanceUrl($method, $action)
    {
        return JUri::root() . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginnotification&tmpl=component&pay77=' . $action . '&token=' . urlencode(trim((string) $method->cron_token));
    }

    private function rowByUid($uid)
    {
        $db = JFactory::getDbo();
        $db->setQuery('SELECT * FROM `' . $this->_tablename . '` WHERE `pay77_uid` = ' . $db->quote($uid) . ' ORDER BY `id` DESC', 0, 1);

        return $db->loadObject();
    }

    private function rowByOrderId($orderId)
    {
        $db = JFactory::getDbo();
        $db->setQuery('SELECT * FROM `' . $this->_tablename . '` WHERE `virtuemart_order_id` = ' . (int) $orderId . ' ORDER BY `id` DESC', 0, 1);

        return $db->loadObject();
    }

    private function pendingRows($limit)
    {
        $db = JFactory::getDbo();
        $statuses = array_map(array($db, 'quote'), Pay77VmClient::PENDING_STATUSES);
        $db->setQuery('SELECT * FROM `' . $this->_tablename . '` WHERE `pay77_uid` <> "" AND `pay77_status` IN (' . implode(',', $statuses) . ') AND `created_on` > ' . $db->quote(gmdate('Y-m-d H:i:s', time() - 2 * 86400)) . ' ORDER BY `id` DESC', 0, (int) $limit);

        return (array) $db->loadObjectList();
    }

    private function updateRow($orderId, array $values)
    {
        $db = JFactory::getDbo();
        $set = array();
        foreach ($values as $column => $value) {
            $set[] = '`' . $column . '` = ' . $db->quote((string) $value);
        }
        $db->setQuery('UPDATE `' . $this->_tablename . '` SET ' . implode(', ', $set) . ' WHERE `virtuemart_order_id` = ' . (int) $orderId . ' ORDER BY `id` DESC LIMIT 1');
        $db->execute();
    }

    private function respond($code, $text)
    {
        $app = JFactory::getApplication();
        $app->setHeader('status', (int) $code, true);
        $app->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
        $app->sendHeaders();
        echo $text;
        $app->close();

        return true;
    }
}
