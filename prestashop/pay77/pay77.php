<?php
/**
 * 77 Pay for PrestaShop
 *
 * @author    77
 * @copyright 77
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

require_once __DIR__ . '/classes/Pay77Client.php';
require_once __DIR__ . '/classes/Pay77Invoices.php';
require_once __DIR__ . '/classes/Pay77OrderSync.php';

class Pay77 extends PaymentModule
{
    const MAX_RETURN_URL = 500;
    const MAX_BUTTON_URL = 250;

    const CONFIG_DEFAULTS = [
        'PAY77_API_BASE_URL' => Pay77Client::DEFAULT_BASE_URL,
        'PAY77_API_KEY' => '',
        'PAY77_PUBLIC_KEY' => '',
        'PAY77_ACCEPTED_CRYPTO' => '',
        'PAY77_EXPIRATION_TIME' => 30,
        'PAY77_DEBUG' => 0,
    ];

    public function __construct()
    {
        $this->name = 'pay77';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = '77';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->controllers = ['validation', 'webhook', 'return', 'cron'];
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->l('77 Pay');
        $this->description = $this->l('Accept BTC, ETH, USDT and USDC with 77 Pay. Network options include Ethereum, TRON and Solana. Enable automatic conversion to stablecoins. Fees range from 0.3% to 1%.');
        $this->confirmUninstall = $this->l('Uninstall 77 Pay? The invoice mapping table will be removed.');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && $this->registerHook('displayPaymentReturn')
            && $this->registerHook('displayAdminOrderSide')
            && Pay77Invoices::createTable()
            && $this->installOrderState()
            && $this->installConfiguration();
    }

    public function uninstall()
    {
        foreach (array_keys(self::CONFIG_DEFAULTS) as $key) {
            Configuration::deleteByName($key);
        }
        foreach (['PAY77_OS_PAID', 'PAY77_OS_EXPIRED', 'PAY77_OS_FAILED', 'PAY77_OS_MISMATCH', 'PAY77_CRON_TOKEN'] as $key) {
            Configuration::deleteByName($key);
        }

        return Pay77Invoices::dropTable() && parent::uninstall();
    }

    private function installOrderState()
    {
        $existing = (int) Configuration::get('PAY77_OS_WAITING');
        if ($existing && Validate::isLoadedObject(new OrderState($existing))) {
            return true;
        }

        $state = new OrderState();
        $state->send_email = false;
        $state->color = '#4169E1';
        $state->hidden = false;
        $state->delivery = false;
        $state->logable = false;
        $state->invoice = false;
        $state->paid = false;
        $state->module_name = $this->name;
        $state->unremovable = false;
        $state->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $state->name[(int) $language['id_lang']] = Tools::strtolower(Tools::substr($language['iso_code'], 0, 2)) === 'ru' ? 'Ожидает оплаты 77 Pay' : 'Awaiting 77 Pay payment';
        }

        if (!$state->add()) {
            return false;
        }

        $icon = _PS_MODULE_DIR_ . $this->name . '/logo.png';
        if (file_exists($icon)) {
            @copy($icon, _PS_ORDER_STATE_IMG_DIR_ . (int) $state->id . '.gif');
        }

        return Configuration::updateValue('PAY77_OS_WAITING', (int) $state->id);
    }

    private function installConfiguration()
    {
        foreach (self::CONFIG_DEFAULTS as $key => $value) {
            if (Configuration::get($key) === false) {
                Configuration::updateValue($key, $value);
            }
        }

        $states = [
            'PAY77_OS_PAID' => (int) Configuration::get('PS_OS_PAYMENT'),
            'PAY77_OS_EXPIRED' => (int) Configuration::get('PS_OS_CANCELED'),
            'PAY77_OS_FAILED' => (int) Configuration::get('PS_OS_ERROR'),
            'PAY77_OS_MISMATCH' => (int) Configuration::get('PS_OS_ERROR'),
        ];
        foreach ($states as $key => $value) {
            if (!(int) Configuration::get($key)) {
                Configuration::updateValue($key, $value);
            }
        }

        if (!Configuration::get('PAY77_CRON_TOKEN')) {
            Configuration::updateValue('PAY77_CRON_TOKEN', Tools::passwdGen(32));
        }

        return true;
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitPay77')) {
            $errors = $this->saveConfiguration();
            if ($errors) {
                foreach ($errors as $error) {
                    $output .= $this->displayError($error);
                }
            } else {
                $output .= $this->displayConfirmation($this->l('Settings updated.'));
            }
        }

        return $output . $this->renderForm();
    }

    private function saveConfiguration()
    {
        $errors = [];

        $baseUrl = trim((string) Tools::getValue('PAY77_API_BASE_URL'));
        $apiKey = trim((string) Tools::getValue('PAY77_API_KEY'));
        $publicKey = trim((string) Tools::getValue('PAY77_PUBLIC_KEY'));
        $expiration = (int) Tools::getValue('PAY77_EXPIRATION_TIME');

        if ($apiKey === '') {
            $errors[] = $this->l('API key is required.');
        }
        if ($baseUrl !== '' && !Pay77Client::isAbsoluteHttpUrl($baseUrl)) {
            $errors[] = $this->l('API base URL must be an absolute http(s) URL.');
        }
        if ($expiration < 5 || $expiration > 1440) {
            $errors[] = $this->l('Invoice lifetime must be between 5 and 1440 minutes.');
        }

        if ($errors) {
            return $errors;
        }

        $client = new Pay77Client($baseUrl, $apiKey, null, 10);
        $check = $client->listInvoices(1);
        if (!$check['ok']) {
            $detail = $check['status'] === 404 ? $this->l('the API base URL does not answer on /v1/invoices/public (HTTP 404), check the URL') : $check['error'];

            return [sprintf($this->l('77 Pay connection check failed: %s'), $detail)];
        }

        $accepted = [];
        foreach (array_keys($this->cryptoOptions()) as $code) {
            if (Tools::getValue('PAY77_ACCEPTED_CRYPTO_' . $code)) {
                $accepted[] = $code;
            }
        }

        Configuration::updateValue('PAY77_API_BASE_URL', $baseUrl);
        Configuration::updateValue('PAY77_API_KEY', $apiKey);
        Configuration::updateValue('PAY77_PUBLIC_KEY', $publicKey);
        Configuration::updateValue('PAY77_ACCEPTED_CRYPTO', implode(',', $accepted));
        Configuration::updateValue('PAY77_EXPIRATION_TIME', $expiration);
        Configuration::updateValue('PAY77_DEBUG', (int) Tools::getValue('PAY77_DEBUG'));
        foreach (['PAY77_OS_PAID', 'PAY77_OS_EXPIRED', 'PAY77_OS_FAILED', 'PAY77_OS_MISMATCH'] as $key) {
            Configuration::updateValue($key, (int) Tools::getValue($key));
        }

        return [];
    }

    private function renderForm()
    {
        $states = OrderState::getOrderStates((int) $this->context->language->id);
        $cryptoQuery = [];
        foreach ($this->cryptoOptions() as $code => $label) {
            $cryptoQuery[] = ['id' => $code, 'name' => $label];
        }

        $fields = [
            'form' => [
                'legend' => ['title' => $this->l('77 Pay settings'), 'icon' => 'icon-cogs'],
                'description' => sprintf(
                    $this->l('Open your merchant account in the 77 Pay dashboard, generate an API key and paste it below. Set the merchant account webhook URL to %s. To re-check pending orders when a webhook is lost, call %s from a cron job every 5 to 15 minutes.'),
                    '<code>' . $this->webhookUrl() . '</code>',
                    '<code>' . $this->cronUrl() . '</code>'
                ),
                'input' => [
                    ['type' => 'text', 'label' => $this->l('API base URL'), 'name' => 'PAY77_API_BASE_URL', 'desc' => $this->l('Change only if 77 Pay support asked you to use another endpoint, for example a staging environment.')],
                    ['type' => 'password', 'label' => $this->l('API key'), 'name' => 'PAY77_API_KEY', 'required' => true, 'desc' => $this->l('Merchant account API key. It starts with "mck_" and is shown only once when generated.')],
                    ['type' => 'textarea', 'label' => $this->l('Webhook public key (PEM)'), 'name' => 'PAY77_PUBLIC_KEY', 'rows' => 6, 'desc' => $this->l('Optional. Download the public key of the merchant account and paste it here to verify webhook signatures. Order status is always confirmed through the API, so the store stays safe even without the key.')],
                    ['type' => 'checkbox', 'label' => $this->l('Accepted cryptocurrencies'), 'name' => 'PAY77_ACCEPTED_CRYPTO', 'values' => ['query' => $cryptoQuery, 'id' => 'id', 'name' => 'name'], 'desc' => $this->l('Leave everything unchecked to accept every cryptocurrency available in 77 Pay.')],
                    ['type' => 'text', 'label' => $this->l('Invoice lifetime (minutes)'), 'name' => 'PAY77_EXPIRATION_TIME', 'class' => 'fixed-width-sm', 'desc' => $this->l('How long the customer has to pay after opening the payment page, 5 to 1440 minutes.')],
                    ['type' => 'select', 'label' => $this->l('Order status: paid'), 'name' => 'PAY77_OS_PAID', 'options' => ['query' => $states, 'id' => 'id_order_state', 'name' => 'name']],
                    ['type' => 'select', 'label' => $this->l('Order status: invoice expired'), 'name' => 'PAY77_OS_EXPIRED', 'options' => ['query' => $states, 'id' => 'id_order_state', 'name' => 'name']],
                    ['type' => 'select', 'label' => $this->l('Order status: payment failed'), 'name' => 'PAY77_OS_FAILED', 'options' => ['query' => $states, 'id' => 'id_order_state', 'name' => 'name']],
                    ['type' => 'select', 'label' => $this->l('Order status: amount mismatch'), 'name' => 'PAY77_OS_MISMATCH', 'options' => ['query' => $states, 'id' => 'id_order_state', 'name' => 'name'], 'desc' => $this->l('Status for a paid invoice whose amount or currency differs from the order. Review such orders manually.')],
                    ['type' => 'switch', 'label' => $this->l('Debug log'), 'name' => 'PAY77_DEBUG', 'is_bool' => true, 'values' => [['id' => 'debug_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'debug_off', 'value' => 0, 'label' => $this->l('No')]], 'desc' => $this->l('Writes API requests and webhooks to Advanced Parameters > Logs.')],
                ],
                'submit' => ['title' => $this->l('Save')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = 0;
        $helper->submit_action = 'submitPay77';
        $helper->fields_value = $this->formValues();

        return $helper->generateForm([$fields]);
    }

    private function formValues()
    {
        $values = [];
        foreach (['PAY77_API_BASE_URL', 'PAY77_API_KEY', 'PAY77_PUBLIC_KEY', 'PAY77_EXPIRATION_TIME', 'PAY77_DEBUG', 'PAY77_OS_PAID', 'PAY77_OS_EXPIRED', 'PAY77_OS_FAILED', 'PAY77_OS_MISMATCH'] as $key) {
            $values[$key] = Tools::getValue($key, Configuration::get($key));
        }

        $accepted = $this->acceptedCrypto();
        foreach (array_keys($this->cryptoOptions()) as $code) {
            $values['PAY77_ACCEPTED_CRYPTO_' . $code] = in_array($code, $accepted, true);
        }

        return $values;
    }

    public function acceptedCrypto()
    {
        return array_values(array_filter(array_map('trim', explode(',', strtoupper((string) Configuration::get('PAY77_ACCEPTED_CRYPTO'))))));
    }

    private function cryptoOptions()
    {
        static $options = null;
        if ($options !== null) {
            return $options;
        }

        $client = new Pay77Client((string) Configuration::get('PAY77_API_BASE_URL'), '', null, 5);
        $options = Pay77Client::cryptoOptions($client->getCryptoCurrencies());
        if (!$options) {
            $options = array_combine(Pay77Client::FALLBACK_CRYPTO, Pay77Client::FALLBACK_CRYPTO);
        }
        foreach ($this->acceptedCrypto() as $code) {
            if (!isset($options[$code])) {
                $options[$code] = $code;
            }
        }

        return $options;
    }

    public function hookPaymentOptions($params)
    {
        if (!$this->active || !Configuration::get('PAY77_API_KEY') || !$this->checkCurrency($params['cart'])) {
            return [];
        }

        $this->context->smarty->assign([
            'pay77_logo' => $this->_path . 'views/img/logo.svg',
        ]);

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->l('Pay with cryptocurrency (77 Pay)'))
            ->setAction($this->context->link->getModuleLink($this->name, 'validation', [], true))
            ->setAdditionalInformation($this->fetch('module:pay77/views/templates/hook/payment_info.tpl'));

        return [$option];
    }

    public function hookDisplayPaymentReturn($params)
    {
        if (!$this->active || empty($params['order']) || $params['order']->module !== $this->name) {
            return '';
        }

        $order = $params['order'];
        $row = Pay77Invoices::byOrder((int) $order->id);
        $status = $row ? (string) $row['last_status'] : '';

        if ($row && !in_array($status, ['paid'], true)) {
            $invoice = Pay77OrderSync::sync($this, $row);
            if (is_array($invoice) && isset($invoice['status'])) {
                $status = (string) $invoice['status'];
            }
        }

        $this->context->smarty->assign([
            'pay77_status' => $status,
            'pay77_pending' => in_array($status, Pay77Client::PENDING_STATUSES, true),
            'pay77_payment_url' => $row ? (string) $row['payment_url'] : '',
            'pay77_invoice_id' => $row ? (string) $row['invoice_id'] : '',
        ]);

        return $this->fetch('module:pay77/views/templates/hook/payment_return.tpl');
    }

    public function hookDisplayAdminOrderSide($params)
    {
        $order = new Order((int) $params['id_order']);
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return '';
        }

        $row = Pay77Invoices::byOrder((int) $order->id);
        if (!$row || $row['invoice_id'] === '') {
            return '';
        }

        $this->context->smarty->assign([
            'pay77_invoice_id' => $row['invoice_id'],
            'pay77_payment_url' => $row['payment_url'],
            'pay77_last_status' => $row['last_status'],
            'pay77_expected' => number_format((float) $row['expected_amount'], 2, '.', '') . ' ' . $row['expected_currency'],
        ]);

        return $this->fetch('module:pay77/views/templates/hook/admin_order_side.tpl');
    }

    public function checkCurrency(Cart $cart)
    {
        $orderCurrency = new Currency((int) $cart->id_currency);
        $moduleCurrencies = $this->getCurrency((int) $cart->id_currency);

        if (is_array($moduleCurrencies)) {
            foreach ($moduleCurrencies as $currency) {
                if ((int) $orderCurrency->id === (int) $currency['id_currency']) {
                    return true;
                }
            }
        }

        return false;
    }

    public function client()
    {
        $logger = null;
        if ((int) Configuration::get('PAY77_DEBUG')) {
            $module = $this;
            $logger = function ($message) use ($module) {
                $module->log($message, 1);
            };
        }

        return new Pay77Client((string) Configuration::get('PAY77_API_BASE_URL'), (string) Configuration::get('PAY77_API_KEY'), $logger);
    }

    public function log($message, $severity = 1)
    {
        if ($severity === 1 && !(int) Configuration::get('PAY77_DEBUG')) {
            return;
        }

        PrestaShopLogger::addLog('[pay77] ' . Tools::substr($message, 0, 4000), $severity, null, 'Pay77');
    }

    public function webhookUrl()
    {
        return $this->context->link->getModuleLink($this->name, 'webhook', [], true);
    }

    public function cronUrl()
    {
        return $this->context->link->getModuleLink($this->name, 'cron', ['token' => Configuration::get('PAY77_CRON_TOKEN')], true);
    }

    public function startPayment(Cart $cart, Customer $customer)
    {
        $currency = new Currency((int) $cart->id_currency);
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);

        $this->validateOrder((int) $cart->id, (int) Configuration::get('PAY77_OS_WAITING'), $total, $this->displayName, null, [], (int) $currency->id, false, $customer->secure_key);

        $order = new Order((int) $this->currentOrder);
        if (!Validate::isLoadedObject($order)) {
            return ['error' => 'Order could not be created'];
        }

        $expected = [
            'amount' => number_format((float) $order->total_paid, 2, '.', ''),
            'currency' => strtoupper((string) $currency->iso_code),
        ];

        $row = Pay77Invoices::create((int) $order->id, (int) $cart->id, $expected['amount'], $expected['currency']);
        $result = $this->client()->createInvoice($this->invoicePayload($order, $customer, $expected, $row['token']));

        if (!$result['ok']) {
            $this->log('Invoice creation failed for order #' . $order->id . ': ' . $result['error'], 3);
            $this->failOrder($order, $result['error']);

            return ['error' => $result['error'], 'order' => $order, 'token' => $row['token']];
        }

        $invoice = isset($result['data']['invoice']) ? $result['data']['invoice'] : null;
        if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !Pay77Client::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
            $this->log('Unexpected create response for order #' . $order->id . ': ' . json_encode($result['data']), 3);
            $this->failOrder($order, 'Unexpected response from 77 Pay');

            return ['error' => 'Unexpected response from 77 Pay', 'order' => $order, 'token' => $row['token']];
        }

        $uid = isset($invoice['uid']) ? (string) $invoice['uid'] : Pay77Client::uidFromInvoiceId((string) $invoice['id']);
        Pay77Invoices::update((int) $row['id_pay77_invoice'], [
            'uid' => $uid,
            'invoice_id' => (string) $invoice['id'],
            'payment_url' => (string) $invoice['payment_url'],
            'last_status' => isset($invoice['status']) ? (string) $invoice['status'] : 'created',
        ]);

        $note = new Message();
        $note->id_order = (int) $order->id;
        $note->id_cart = (int) $cart->id;
        $note->id_customer = (int) $customer->id;
        $note->private = 1;
        $note->message = sprintf('77 Pay invoice %s created for %s %s.', $invoice['id'], $expected['amount'], $expected['currency']);
        $note->add();

        return ['payment_url' => (string) $invoice['payment_url'], 'order' => $order, 'token' => $row['token']];
    }

    private function failOrder(Order $order, $reason)
    {
        $note = new Message();
        $note->id_order = (int) $order->id;
        $note->id_cart = (int) $order->id_cart;
        $note->id_customer = (int) $order->id_customer;
        $note->private = 1;
        $note->message = '77 Pay invoice could not be created: ' . $reason;
        $note->add();

        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        $history->changeIdOrderState((int) Configuration::get('PAY77_OS_FAILED'), $order, true);
        $history->addWithemail(false);
    }

    private function invoicePayload(Order $order, Customer $customer, array $expected, $token)
    {
        $title = sprintf('Order %s at %s', $order->reference, Configuration::get('PS_SHOP_NAME'));
        $description = $this->orderDescription($order);

        $successUrl = $this->context->link->getModuleLink($this->name, 'return', ['id_order' => (int) $order->id, 'token' => $token], true);
        $failUrl = $this->context->link->getModuleLink($this->name, 'return', ['id_order' => (int) $order->id, 'token' => $token, 'result' => 'fail'], true);

        $payload = [
            'merchant_invoice_id' => (string) $order->id,
            'title' => ['en' => $title, 'ru' => $title],
            'description' => ['en' => $description, 'ru' => $description],
            'expiration_time' => max(5, min(1440, (int) Configuration::get('PAY77_EXPIRATION_TIME') ?: 30)),
            'invoice_type' => 'fiat',
            'fiat_currency_code' => $expected['currency'],
            'fiat_amount' => $expected['amount'],
        ];

        if (Tools::strlen($successUrl) <= self::MAX_RETURN_URL) {
            $payload['return_success_url'] = $successUrl;
        }
        if (Tools::strlen($failUrl) <= self::MAX_RETURN_URL) {
            $payload['return_fail_url'] = $failUrl;
        }
        if (Tools::strlen($successUrl) <= self::MAX_BUTTON_URL) {
            $payload['paid_button_name'] = 'callback';
            $payload['paid_button_url'] = $successUrl;
        }

        $accepted = $this->acceptedCrypto();
        if ($accepted) {
            $payload['accepted_crypto'] = $accepted;
        }

        return $payload;
    }

    private function orderDescription(Order $order)
    {
        $lines = [];
        foreach ($order->getProducts() as $product) {
            $lines[] = (int) $product['product_quantity'] . ' x ' . $product['product_name'];
        }

        $description = implode(', ', $lines);

        return Tools::strlen($description) > 500 ? Tools::substr($description, 0, 497) . '...' : $description;
    }
}
