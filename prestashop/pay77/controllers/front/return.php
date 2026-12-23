<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77ReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        parent::initContent();

        $idOrder = (int) Tools::getValue('id_order');
        $token = (string) Tools::getValue('token');

        $row = $idOrder && $token !== '' ? Pay77Invoices::byToken($idOrder, $token) : null;
        if (!$row) {
            Tools::redirect('index.php?controller=history');
        }

        $order = new Order((int) $row['id_order']);
        if (!Validate::isLoadedObject($order)) {
            Tools::redirect('index.php?controller=history');
        }

        $status = (string) $row['last_status'];
        if ($status !== 'paid') {
            $invoice = Pay77OrderSync::sync($this->module, $row);
            if (is_array($invoice) && isset($invoice['status'])) {
                $status = (string) $invoice['status'];
            }
        }

        $failed = in_array($status, Pay77Client::FAILED_STATUSES, true) || in_array($status, Pay77Client::EXPIRED_STATUSES, true);

        if (!$failed) {
            Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
                'id_cart' => (int) $order->id_cart,
                'id_module' => (int) $this->module->id,
                'id_order' => (int) $order->id,
                'key' => $order->secure_key,
            ]));
        }

        $this->context->smarty->assign([
            'pay77_reference' => $order->reference,
            'pay77_status' => $status,
            'pay77_history_url' => $this->context->link->getPageLink('history', true),
            'pay77_home_url' => $this->context->link->getPageLink('index', true),
        ]);

        $this->setTemplate('module:pay77/views/templates/front/failed.tpl');
    }
}
