<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77ValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cart = $this->context->cart;

        if (!$cart->id_customer || !$cart->id_address_delivery || !$cart->id_address_invoice || !$this->module->active) {
            Tools::redirect('index.php?controller=order&step=1');
        }

        $authorized = false;
        foreach (Module::getPaymentModules() as $module) {
            if ($module['name'] === $this->module->name) {
                $authorized = true;
                break;
            }
        }
        if (!$authorized) {
            exit($this->module->l('This payment method is not available.', 'validation'));
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order&step=1');
        }

        $result = $this->module->startPayment($cart, $customer);

        if (isset($result['error'])) {
            if (isset($result['order'])) {
                Tools::redirect($this->context->link->getModuleLink($this->module->name, 'return', ['id_order' => (int) $result['order']->id, 'token' => $result['token'], 'result' => 'fail'], true));
            }
            Tools::redirect('index.php?controller=order&step=1');
        }

        Tools::redirect($result['payment_url']);
    }
}
