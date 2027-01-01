<?php
namespace Opencart\Catalog\Controller\Extension\Seventyseven\Payment;

require_once DIR_EXTENSION . 'seventyseven/system/library/seventyseven/client.php';

class Seventyseven extends \Opencart\System\Engine\Controller {
	public function index(): string {
		$this->load->language('extension/seventyseven/payment/seventyseven');

		$data['language'] = $this->config->get('config_language');
		$data['logo'] = 'extension/seventyseven/catalog/view/image/seventyseven/logo.svg';

		return $this->load->view('extension/seventyseven/payment/seventyseven', $data);
	}

	public function confirm(): void {
		$this->load->language('extension/seventyseven/payment/seventyseven');

		$json = [];

		if (!isset($this->session->data['order_id'])) {
			$json['error'] = $this->language->get('error_order');
		}

		$payment_code = $this->session->data['payment_method']['code'] ?? '';
		if (!$json && strpos($payment_code, 'seventyseven') !== 0) {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			$this->load->model('checkout/order');
			$order_info = $this->model_checkout_order->getOrder((int)$this->session->data['order_id']);

			if (!$order_info) {
				$json['error'] = $this->language->get('error_order');
			}
		}

		if (!$json) {
			$this->load->model('extension/seventyseven/payment/seventyseven');
			$result = $this->model_extension_seventyseven_payment_seventyseven->startPayment($order_info);

			if (isset($result['error'])) {
				$json['error'] = $this->language->get('error_payment_start');
			} else {
				if (!(int)$order_info['order_status_id']) {
					$this->model_checkout_order->addHistory((int)$order_info['order_id'], (int)$this->config->get('payment_seventyseven_pending_status_id') ?: (int)$this->config->get('config_order_status_id'), sprintf($this->language->get('text_invoice_created'), $result['invoice_id'] ?? '', $result['amount'] ?? '', $result['currency'] ?? ''), false);
				}

				$json['redirect'] = $result['payment_url'];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function callback(): void {
		$this->load->model('extension/seventyseven/payment/seventyseven');
		$model = $this->model_extension_seventyseven_payment_seventyseven;

		$raw = (string)file_get_contents('php://input');
		$payload = json_decode($raw, true);

		if ($this->config->get('payment_seventyseven_debug')) {
			$model->log('Webhook received');
		}

		if (!is_array($payload)) {
			$this->respond(400, 'Invalid JSON');
			return;
		}

		$uid = '';
		if (!empty($payload['uid'])) {
			$uid = (string)$payload['uid'];
		} elseif (!empty($payload['id'])) {
			$uid = \Seventyseven\Client::uidFromInvoiceId((string)$payload['id']);
		}

		if ($uid === '') {
			$this->respond(400, 'Missing invoice uid');
			return;
		}

		$public_key = trim((string)$this->config->get('payment_seventyseven_public_key'));
		$signature = \Seventyseven\Client::signatureFromServer($this->request->server);
		if (!\Seventyseven\Client::verifySignature($raw, $signature, $public_key)) {
		    $this->respond(403, 'Invalid signature');
		    return;
		}

		$row = $model->getRowByUid($uid);
		if (!$row) {
			$model->log('Webhook for unknown invoice uid ' . $uid);
			$this->respond(404, 'Order not found');
			return;
		}

        require_once DIR_EXTENSION.'seventyseven/system/library/seventyseven/connection.php';
        try {
            (new \Seventyseven\Connection($this->db,$this->config))->signed((string)($payload['status']??''));
        } catch (\Throwable $e) {
            $model->log('Webhook receipt unavailable');
        }
		if ($model->syncOrder($row) === null) {
			$this->respond(500, 'Sync failed');
			return;
		}

		$this->respond(200, 'OK');
	}

	public function success(): void {
		$this->load->model('extension/seventyseven/payment/seventyseven');
		$model = $this->model_extension_seventyseven_payment_seventyseven;

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$token = (string)($this->request->get['token'] ?? '');

		$row = $order_id && $token !== '' ? $model->getRowByToken($order_id, $token) : null;
		if (!$row) {
			$this->response->redirect($this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true));
			return;
		}

		$invoice = $model->syncOrder($row);
		$status = is_array($invoice) ? (string)($invoice['status'] ?? '') : (string)$row['last_status'];

		if (in_array($status, \Seventyseven\Client::FAILED_STATUSES, true) || in_array($status, \Seventyseven\Client::EXPIRED_STATUSES, true)) {
			$this->response->redirect($this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true));
			return;
		}

		$this->response->redirect($this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true));
	}

	public function fail(): void {
		$this->load->model('extension/seventyseven/payment/seventyseven');
		$model = $this->model_extension_seventyseven_payment_seventyseven;

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$token = (string)($this->request->get['token'] ?? '');

		$row = $order_id && $token !== '' ? $model->getRowByToken($order_id, $token) : null;
		if ($row) {
			$model->syncOrder($row);
		}

		$this->response->redirect($this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true));
	}

	private function respond(int $code, string $message): void {
		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' ' . $code . ' ' . $message);
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->setOutput($message);
	}
}
