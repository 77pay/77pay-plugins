<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77WebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $raw = (string) file_get_contents('php://input');
        $payload = json_decode($raw, true);

        $this->module->log('Webhook received: ' . $raw, 1);

        if (!is_array($payload)) {
            $this->respond(400, 'Invalid JSON');
        }

        $uid = '';
        if (!empty($payload['uid'])) {
            $uid = (string) $payload['uid'];
        } elseif (!empty($payload['id'])) {
            $uid = Pay77Client::uidFromInvoiceId((string) $payload['id']);
        }

        if ($uid === '') {
            $this->respond(400, 'Missing invoice uid');
        }

        $row = Pay77Invoices::byUid($uid);
        if (!$row) {
            $this->module->log('Webhook for unknown invoice uid ' . $uid, 2);
            $this->respond(404, 'Order not found');
        }

        $publicKey = trim((string) Configuration::get('PAY77_PUBLIC_KEY'));
        if ($publicKey !== '') {
            $signature = Pay77Client::signatureFromServer($_SERVER);
            if (Pay77Client::verifySignature($raw, $signature, $publicKey)) {
                $this->module->log('Webhook signature verified for order #' . $row['id_order'], 1);
            } else {
                $this->module->log('Webhook signature could not be verified for order #' . $row['id_order'] . '; falling back to the API lookup.', 2);
            }
        }

        if (Pay77OrderSync::sync($this->module, $row) === null) {
            $this->respond(500, 'Sync failed');
        }

        $this->respond(200, 'OK');
    }

    private function respond($code, $message)
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
        exit($message);
    }
}
