<?php
namespace Opencart\Catalog\Model\Extension\Seventyseven\Payment;

require_once DIR_EXTENSION . 'seventyseven/system/library/seventyseven/client.php';

require_once DIR_EXTENSION . 'seventyseven/system/library/seventyseven/InvoiceTerms.php';
class Seventyseven extends \Opencart\System\Engine\Model {
	private const MAX_RETURN_URL = 500;
	private const MAX_BUTTON_URL = 250;

	public function getMethods(array $address = []): array {
		$this->load->language('extension/seventyseven/payment/seventyseven');

		if (!$this->config->get('payment_seventyseven_api_key')) {
			return [];
		}

		if ($this->config->get('payment_seventyseven_geo_zone_id')) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . (int)$this->config->get('payment_seventyseven_geo_zone_id') . "' AND `country_id` = '" . (int)($address['country_id'] ?? 0) . "' AND (`zone_id` = '" . (int)($address['zone_id'] ?? 0) . "' OR `zone_id` = '0')");

			if (!$query->num_rows) {
				return [];
			}
		}

		$option_data['seventyseven'] = [
			'code' => 'seventyseven.seventyseven',
			'name' => $this->language->get('heading_title'),
		];

		return [
			'code'       => 'seventyseven',
			'name'       => $this->language->get('heading_title'),
			'option'     => $option_data,
			'sort_order' => $this->config->get('payment_seventyseven_sort_order'),
		];
	}

	public function client(): \Seventyseven\Client {
		$logger = null;
		if ($this->config->get('payment_seventyseven_debug')) {
			$log = $this->log;
			$logger = function (string $message) use ($log) {
				$log->write('[seventyseven] ' . $message);
			};
		}

		return new \Seventyseven\Client((string)$this->config->get('payment_seventyseven_api_base_url'), (string)$this->config->get('payment_seventyseven_api_key'), $logger);
	}

	public function log(string $message): void {
		$this->log->write('[seventyseven] ' . $message);
	}

	public function startPayment(array $order_info): array {
        $id=(int)$order_info['order_id'];
        $lock='pay77_create_'.$id;
        if (!$this->db->query("SELECT GET_LOCK('$lock',0) ok")->row['ok']) return ['error'=>'Creation in progress'];
        try {
            return $this->createOnce($order_info);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('$lock')");
        }
    }

    private function createOnce(array $order_info): array {
		$expected = $this->expectedAmount($order_info);
		$row = $this->getRowByOrderId((int)$order_info['order_id']);

		if ($row && $row['uid']==='') return ['error'=>'Verify previous attempt before retrying'];
        if ($row && $row['uid'] !== '') {
			$reusable = $this->reusableInvoice($row, $expected);
			if ($reusable) {
				return ['payment_url' => $reusable['payment_url']];
            }
            return ['error'=>'Existing invoice requires reconciliation'];
		}

		if (!$row) {
			$token = bin2hex(random_bytes(16));
			$this->db->query("INSERT INTO `" . DB_PREFIX . "seventyseven_invoice` SET `order_id` = '" . (int)$order_info['order_id'] . "', `token` = '" . $this->db->escape($token) . "', `expected_amount` = '" . (float)$expected['amount'] . "', `expected_currency` = '" . $this->db->escape($expected['currency']) . "', `date_added` = NOW(), `date_modified` = NOW()");
			$row = $this->getRowByOrderId((int)$order_info['order_id']);
		}

		$payload = $this->invoicePayload($order_info, $expected, $row['token']);
		if (!$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "seventyseven_invoice` LIKE 'pay77_quote'")->num_rows) {
			$this->db->query("ALTER TABLE `" . DB_PREFIX . "seventyseven_invoice` ADD `pay77_quote` VARCHAR(64) NOT NULL DEFAULT ''");
		}
		$result = $this->client()->createInvoice($payload);

		if (!$result['ok']) {
			$this->log('Invoice creation failed for order #' . $order_info['order_id'] . ': ' . $result['error']);
			return ['error'=>'Invoice creation failed', 'http'=>(int)$result['status'],'trace'=>$result['trace']??[]];
		}

		$invoice = $result['data']['invoice'] ?? null;
		if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !\Seventyseven\Client::paymentUrl((string)$invoice['payment_url'])) {
			$this->log('Unexpected create response for order #' . $order_info['order_id'] . ': ');
			return ['error' => 'Unexpected response from 77 Pay'];
		}

		$uid = isset($invoice['uid']) ? (string)$invoice['uid'] : \Seventyseven\Client::uidFromInvoiceId((string)$invoice['id']);

		$this->db->query("UPDATE `" . DB_PREFIX . "seventyseven_invoice` SET `pay77_quote` = '" . $this->db->escape(\Pay77OcTerms::quote($payload, $invoice)) . "', `uid` = '" . $this->db->escape($uid) . "', `invoice_id` = '" . $this->db->escape((string)$invoice['id']) . "', `payment_url` = '" . $this->db->escape((string)$invoice['payment_url']) . "', `expected_amount` = '" . (float)$expected['amount'] . "', `expected_currency` = '" . $this->db->escape($expected['currency']) . "', `last_status` = '" . $this->db->escape((string)($invoice['status'] ?? 'created')) . "', `date_modified` = NOW() WHERE `seventyseven_invoice_id` = '" . (int)$row['seventyseven_invoice_id'] . "'");

		return ['payment_url' => (string)$invoice['payment_url'], 'invoice_id' => (string)$invoice['id'], 'amount' => $expected['amount'], 'currency' => $expected['currency']];
	}

	public function syncOrder(array $row): ?array {
		if ($row['uid'] === '') {
			return null;
		}

		$result = $this->client()->getInvoice(\Seventyseven\Client::invoiceIdFromUid($row['uid']));
		if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
			$this->log('Sync failed for order #' . $row['order_id'] . ': ' . ($result['error'] ?: 'unexpected response'));
			return null;
		}

		$invoice = $result['data']['invoice'];
		if (($invoice['uid']??'')!==$row['uid'] || ($invoice['id']??'')!==$row['invoice_id']
            || (string)($invoice['merchant_invoice_id']??'')!==(string)$row['order_id']) return null;
        $id=(int)$row['order_id'];
        $lock='pay77_sync_'.$id;
        if (!$this->db->query("SELECT GET_LOCK('$lock',5) ok")->row['ok']) return null;
        try {
            $fresh=$this->getRowByOrderId($id);
            if (!$fresh || $fresh['uid']!==$row['uid']) return null;
            if (!in_array($fresh['last_status'],['paid','review'],true)) $this->applyInvoice($fresh, $invoice);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('$lock')");
        }

		return $invoice;
	}

	public function applyInvoice(array $row, array $invoice): void {
		$status = (string)($invoice['status'] ?? '');
		$invoice_id = (string)($invoice['id'] ?? \Seventyseven\Client::invoiceIdFromUid($row['uid']));

		if ($status === '') {
			return;
		}

		if (!empty($invoice['merchant_invoice_id']) && (string)$invoice['merchant_invoice_id'] !== (string)$row['order_id']) {
			$this->log(sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order #%d; skipped.', $invoice_id, $invoice['merchant_invoice_id'], $row['order_id']));
			return;
		}

		$this->load->model('checkout/order');
		$order_info = $this->model_checkout_order->getOrder((int)$row['order_id']);
		if (!$order_info) {
			return;
		}

		$paid_status = (int)$this->config->get('payment_seventyseven_order_status_id');
		$pending_status = (int)$this->config->get('payment_seventyseven_pending_status_id');
		$current_status = (int)$order_info['order_status_id'];
		$is_paid = $paid_status && $current_status === $paid_status;

		if ($row['last_status'] === $status && ($status !== 'paid' || $is_paid)) {
			return;
		}

		if ($status === 'paid') {
			if (!$is_paid) {
				$current = $this->expectedAmount($order_info);
                $mismatch = $current['currency']!==$row['expected_currency'] || abs((float)$current['amount']-(float)$row['expected_amount'])>0.000001
                    || !str_starts_with((string)($order_info['payment_method']['code']??''),'seventyseven.')
                    || !in_array($current_status,[0,$pending_status],true)
                    ? 'Order changed. Review manually.' : $this->amountMismatch($row, $invoice);
				if ($mismatch !== '') {
                    $status='review';
					$this->model_checkout_order->addHistory((int)$row['order_id'], (int)$this->config->get('payment_seventyseven_mismatch_status_id') ?: $pending_status, $mismatch, false);
				} else {
					$this->model_checkout_order->addHistory((int)$row['order_id'], $paid_status, sprintf('77 Pay invoice %s paid: %s %s received.', $invoice_id, (string)($invoice['amount'] ?? ''), (string)($invoice['currency_code'] ?? '')), ($order_info['comment']??'')!=='77 Pay integration test');
				}
			}
		} elseif (in_array($status, \Seventyseven\Client::EXPIRED_STATUSES, true)) {
			if (in_array($current_status, [0, $pending_status], true)) {
				$this->model_checkout_order->addHistory((int)$row['order_id'], (int)$this->config->get('payment_seventyseven_expired_status_id'), sprintf('77 Pay invoice %s expired before it was paid.', $invoice_id), false);
			}
		} elseif (in_array($status, \Seventyseven\Client::FAILED_STATUSES, true)) {
			if (in_array($current_status, [0, $pending_status], true)) {
				$this->model_checkout_order->addHistory((int)$row['order_id'], (int)$this->config->get('payment_seventyseven_failed_status_id'), sprintf('77 Pay invoice %s failed with status "%s".', $invoice_id, $status), false);
			}
		} elseif (in_array($status, \Seventyseven\Client::PENDING_STATUSES, true) && $status !== 'created') {
			$this->model_checkout_order->addHistory((int)$row['order_id'], $current_status ?: $pending_status, sprintf('77 Pay invoice %s status changed to "%s".', $invoice_id, $status), false);
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "seventyseven_invoice` SET `last_status` = '" . $this->db->escape($status) . "', `date_modified` = NOW() WHERE `seventyseven_invoice_id` = '" . (int)$row['seventyseven_invoice_id'] . "'");
	}

	public function syncPending(): int {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seventyseven_invoice` WHERE `uid` <> '' AND `last_status` IN ('" . implode("','", \Seventyseven\Client::PENDING_STATUSES) . "') AND `date_added` > DATE_SUB(NOW(), INTERVAL 2 DAY) ORDER BY `seventyseven_invoice_id` DESC LIMIT 50");

		foreach ($query->rows as $row) {
			$this->syncOrder($row);
		}

		return count($query->rows);
	}

	public function getRowByOrderId(int $order_id): ?array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seventyseven_invoice` WHERE `order_id` = '" . $order_id . "' ORDER BY `seventyseven_invoice_id` DESC LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	public function getRowByUid(string $uid): ?array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seventyseven_invoice` WHERE `uid` = '" . $this->db->escape($uid) . "' ORDER BY `seventyseven_invoice_id` DESC LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	public function getRowByToken(int $order_id, string $token): ?array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "seventyseven_invoice` WHERE `order_id` = '" . $order_id . "' AND `token` = '" . $this->db->escape($token) . "' LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	private function reusableInvoice(array $row, array $expected): ?array {
		if ((string)$row['expected_currency'] !== $expected['currency'] || abs((float)$row['expected_amount'] - (float)$expected['amount']) > 0.000000005) {
			return null;
		}

		$result = $this->client()->getInvoice(\Seventyseven\Client::invoiceIdFromUid($row['uid']));
		if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
			return null;
		}

		$invoice = $result['data']['invoice'];
		if (($invoice['status'] ?? '') !== 'created' || empty($invoice['payment_url']) || !\Seventyseven\Client::paymentUrl((string)$invoice['payment_url'])) {
			return null;
		}

		if (!empty($invoice['expired_at']) && strtotime((string)$invoice['expired_at']) <= time()) {
			return null;
		}

		return $invoice;
	}

	private function expectedAmount(array $order_info): array {
		$currency = strtoupper((string)$order_info['currency_code']);
		$amount = defined('DIR_CATALOG') ? $order_info['total']*$order_info['currency_value'] : $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);

		return [
			'amount'   => number_format((float)$amount, 2, '.', ''),
			'currency' => $currency,
		];
	}

	private function invoicePayload(array $order_info, array $expected, string $token): array {
		$store_name = html_entity_decode((string)$order_info['store_name'], ENT_QUOTES, 'UTF-8');
		$title = sprintf('Order %s at %s', $order_info['order_id'], $store_name);
		$description = defined('DIR_CATALOG') ? '77 Pay integration test' : $this->orderDescription((int)$order_info['order_id']);

		$language = (string)$this->config->get('config_language');
		$success_url = $this->url->link('extension/seventyseven/payment/seventyseven.success', 'language=' . $language . '&order_id=' . (int)$order_info['order_id'] . '&token=' . $token, true);
		$fail_url = $this->url->link('extension/seventyseven/payment/seventyseven.fail', 'language=' . $language . '&order_id=' . (int)$order_info['order_id'] . '&token=' . $token, true);

		if (defined('DIR_CATALOG')) {
            $base=HTTP_CATALOG.'index.php?route=extension/seventyseven/payment/seventyseven.';
            $query='&order_id='.(int)$order_info['order_id'].'&token='.rawurlencode($token);
            $success_url=$base.'success'.$query;
            $fail_url=$base.'fail'.$query;
        }
        $payload = [
			'merchant_invoice_id' => (string)$order_info['order_id'],
			'title'               => ['en' => $title, 'ru' => $title],
			'description'         => ['en' => $description, 'ru' => $description],
			'expiration_time'     => max(5, min(1440, (int)$this->config->get('payment_seventyseven_expiration_time') ?: 30)),
			'invoice_type'        => 'fiat',
			'fiat_currency_code'  => $expected['currency'],
			'fiat_amount'         => $expected['amount'],
		];

		if (strlen($success_url) <= self::MAX_RETURN_URL) {
			$payload['return_success_url'] = $success_url;
		}
		if (strlen($fail_url) <= self::MAX_RETURN_URL) {
			$payload['return_fail_url'] = $fail_url;
		}
		if (strlen($success_url) <= self::MAX_BUTTON_URL) {
			$payload['paid_button_name'] = 'callback';
			$payload['paid_button_url'] = $success_url;
		}

		$accepted = array_values(array_unique(array_filter(array_map('strtoupper', (array)$this->config->get('payment_seventyseven_accepted_crypto')))));
		if ($accepted) {
			$payload['accepted_crypto'] = $accepted;
		}

		return \Pay77OcTerms::apply($payload, $this->config->get('payment_seventyseven_fee_payer'), $this->config->get('payment_seventyseven_invoice_title'), $this->config->get('payment_seventyseven_invoice_description'),
            $order_info['order_id'], $store_name,
            $this->config->get('payment_seventyseven_success_url'), $this->config->get('payment_seventyseven_fail_url'));
	}

	private function orderDescription(int $order_id): string {
		$this->load->model('checkout/order');
		$lines = [];
		foreach ($this->model_checkout_order->getProducts($order_id) as $product) {
			$lines[] = $product['quantity'] . ' x ' . $product['name'];
		}

		$description = implode(', ', $lines);

		return mb_strlen($description) > 500 ? mb_substr($description, 0, 497) . '...' : $description;
	}

	private function amountMismatch(array $row, array $invoice): string {
        $quote = $row['pay77_quote'] ?? '';
        if ($quote !== '' || ($invoice['who_covers_fee'] ?? '') === 'user') {
            return \Pay77OcTerms::matches($quote, $invoice, $row['expected_amount'], $row['expected_currency'])
                ? '' : '77 Pay fee or total mismatch. Review the payment manually.';
        }
		$expected_amount = (float)$row['expected_amount'];
		$expected_currency = strtoupper((string)$row['expected_currency']);

		if ($expected_currency === '') {
            return 'Missing currency';
		}

		$fiat_currency = strtoupper((string)($invoice['fiat_currency_code'] ?? ''));

		if ($fiat_currency === $expected_currency && isset($invoice['fiat_amount'])) {
			$actual_amount = (float)$invoice['fiat_amount'];
			$actual_currency = $fiat_currency;
			$tolerance = 0.000001;
		} else {
			if (!isset($invoice['amount'])) {
                return 'Missing amount';
			}
			$actual_amount = (float)$invoice['amount'];
			$actual_currency = strtoupper((string)($invoice['currency_code'] ?? ''));
			$tolerance = 0.00000001;
		}

		if ($actual_currency === $expected_currency && abs($actual_amount - $expected_amount) <= $tolerance) {
			return '';
		}

		return sprintf('77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.', number_format($expected_amount, 2, '.', ''), $expected_currency, (string)($fiat_currency === $expected_currency ? ($invoice['fiat_amount'] ?? '') : ($invoice['amount'] ?? '')), $actual_currency);
	}
}
