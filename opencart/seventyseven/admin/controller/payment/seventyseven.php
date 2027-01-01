<?php
namespace Opencart\Admin\Controller\Extension\Seventyseven\Payment;

require_once DIR_EXTENSION . 'seventyseven/system/library/seventyseven/client.php';

require_once DIR_EXTENSION.'seventyseven/system/library/seventyseven/connection.php';
class Seventyseven extends \Opencart\System\Engine\Controller {
	private const FIELDS = [
		'payment_seventyseven_status',
		'payment_seventyseven_api_base_url',
		'payment_seventyseven_api_key',
		'payment_seventyseven_public_key',
		'payment_seventyseven_fee_payer',
		'payment_seventyseven_invoice_title',
		'payment_seventyseven_invoice_description',
		'payment_seventyseven_success_url',
		'payment_seventyseven_fail_url',
		'payment_seventyseven_accepted_crypto',
		'payment_seventyseven_expiration_time',
		'payment_seventyseven_pending_status_id',
		'payment_seventyseven_order_status_id',
		'payment_seventyseven_expired_status_id',
		'payment_seventyseven_failed_status_id',
		'payment_seventyseven_mismatch_status_id',
		'payment_seventyseven_geo_zone_id',
		'payment_seventyseven_sort_order',
		'payment_seventyseven_debug',
	];

	private const DEFAULTS = [
        'payment_seventyseven_status'=>1,
		'payment_seventyseven_api_base_url'       => \Seventyseven\Client::DEFAULT_BASE_URL,
		'payment_seventyseven_expiration_time'    => 30,
		'payment_seventyseven_pending_status_id'  => 1,
		'payment_seventyseven_order_status_id'    => 2,
		'payment_seventyseven_expired_status_id'  => 7,
		'payment_seventyseven_failed_status_id'   => 10,
		'payment_seventyseven_mismatch_status_id' => 1,
		'payment_seventyseven_accepted_crypto'    => [],
	];

	public function index(): void {
		$this->load->language('extension/seventyseven/payment/seventyseven');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']),
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment'),
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/seventyseven/payment/seventyseven', 'user_token=' . $this->session->data['user_token']),
		];

		$data['save'] = $this->url->link('extension/seventyseven/payment/seventyseven.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

		$conn=new \Seventyseven\Connection($this->db,$this->config);
        if (!$this->db->query("SHOW TABLES LIKE '".DB_PREFIX."seventyseven_test'")->num_rows) {
            if (!$this->user->hasPermission('modify','extension/seventyseven/payment/seventyseven')) {
                $this->response->setOutput($this->language->get('error_permission'));
                return;
            }
            $this->ensureInstalled();
        }
        $data['p77state']=json_encode($conn->status(),JSON_HEX_TAG|JSON_HEX_AMP);
        $data['webhook_url'] = defined('PAY77_WEBHOOK_URL') ? PAY77_WEBHOOK_URL : HTTP_CATALOG . 'index.php?route=extension/seventyseven/payment/seventyseven.callback';

		foreach (self::FIELDS as $field) {
			$value = $this->config->get($field);
			if ($value === null && isset(self::DEFAULTS[$field])) {
				$value = self::DEFAULTS[$field];
			}
			$data[$field] = $value;
		}
		$data['payment_seventyseven_accepted_crypto'] = (array)$data['payment_seventyseven_accepted_crypto'];

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['crypto_options'] = $this->cryptoOptions((string)$data['payment_seventyseven_api_base_url'], $data['payment_seventyseven_accepted_crypto']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/seventyseven/payment/seventyseven', $data));
	}

	    public function check(): void {
        $json = ['error'=>'Permission denied.'];
        if (($this->request->server['REQUEST_METHOD']??'')==='POST'
            && $this->user->hasPermission('modify','extension/seventyseven/payment/seventyseven')
            && $this->user->hasPermission('modify','sale/order')) {
            $json=['error'=>'Another test is in progress. Refresh the page.'];
            if ($this->db->query("SELECT GET_LOCK('pay77_test',0) ok")->row['ok']) {
                try {
                    $json=$this->runTest();
                } catch (\Throwable $e) {
                    $this->log->write('77 Pay test '.get_class($e).' '.basename($e->getFile()).' line '.$e->getLine());
                    $json=['error'=>'Check the last order and 77 Pay before retrying.'];
                } finally {
                    $this->db->query("SELECT RELEASE_LOCK('pay77_test')");
                }
            }
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    private function runTest(): array {
        $conn=new \Seventyseven\Connection($this->db,$this->config);
        $s=$conn->status();
        if (!$s['saved']) return ['error'=>'Enable 77 Pay and save both keys first.'];
        require_once DIR_EXTENSION.'seventyseven/catalog/model/payment/seventyseven.php';
        $model=new \Opencart\Catalog\Model\Extension\Seventyseven\Payment\Seventyseven($this->registry);
        $r=$model->client()->listInvoices(1);
        $ok=$r['ok'] && is_array($r['data']['invoices']??null);
        $conn->checked($ok);
        if (!$ok) return ['error'=>'API check failed. HTTP '.(int)$r['status']];
        if (($this->request->post['create_test']??'')!=='1') return ['state'=>$conn->status()];
        if (!str_starts_with(defined('PAY77_WEBHOOK_URL')?PAY77_WEBHOOK_URL:HTTP_CATALOG,'https://'))
            return ['error'=>'A public HTTPS webhook is required.'];
        if ($this->config->get('config_currency')!=='USD') return ['error'=>'This test requires USD as the store currency.'];
        if (($this->request->post['seen']??'')===(string)$s['order'] && (!$s['order'] || isset($s['complete']) || isset($s['ended']))) {
            $result=$model->startPayment($conn->newOrder());
            if (isset($result['error'])) return ['state'=>$conn->status(),'error'=>$result['error'].' HTTP '.($result['http']??0).' '.json_encode($result['trace']??[]).' Check the last order before retrying.'];
        }
        return ['state'=>$conn->status()];
    }

    public function save(): void {
		$this->load->language('extension/seventyseven/payment/seventyseven');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/seventyseven/payment/seventyseven')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (($this->request->server['REQUEST_METHOD']??'')!=='POST') $json['error']['warning']='POST required';
        $post = array_intersect_key($this->request->post,array_flip(self::FIELDS));
        $post['payment_seventyseven_api_base_url'] = \Seventyseven\Client::DEFAULT_BASE_URL;

		if (!$json) {
            if (empty($post['payment_seventyseven_api_key'])) {
                $post['payment_seventyseven_api_key'] = $this->config->get('payment_seventyseven_api_key');
            }
            if (!\Seventyseven\Client::validPublicKey($post['payment_seventyseven_public_key'] ?? '')) {
                $json['error']['warning'] = $this->language->get('error_pay77_pem');
            }
            if (empty($post['payment_seventyseven_api_key'])) {
				$json['error']['api_key'] = $this->language->get('error_api_key');
			}

			$expiration = (int)($post['payment_seventyseven_expiration_time'] ?? 0);
			if ($expiration < 5 || $expiration > 1440) {
				$json['error']['expiration_time'] = $this->language->get('error_expiration_time');
			}

			$base_url = trim((string)($post['payment_seventyseven_api_base_url'] ?? ''));
			if ($base_url !== '' && !\Seventyseven\Client::isAbsoluteHttpUrl($base_url)) {
				$json['error']['api_base_url'] = $this->language->get('error_api_base_url');
			}
		}

		if (!$json) {
			$client = new \Seventyseven\Client((string)($post['payment_seventyseven_api_base_url'] ?? ''), (string)$post['payment_seventyseven_api_key'], null, 10);
			$check = $client->listInvoices(1);
			if (!$check['ok']) {
				$json['error']['warning'] = sprintf($this->language->get('error_connection'), $check['status'] === 404 ? $this->language->get('error_base_url_not_found') : $check['error']);
			}
		}

		if (!$json) {
			if (!isset($post['payment_seventyseven_accepted_crypto'])) {
				$post['payment_seventyseven_accepted_crypto'] = [];
			}

			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('payment_seventyseven', $post);

			// Repairs stores installed before the permission fix in install(): they have neither the table nor the cron job.
			$this->ensureInstalled();

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// The core grants "modify" on this route to the user group right before calling install(), but
	// $this->user loaded its permissions at the start of the request, so checking our own route here
	// is always false on a fresh install and the table would never be created. The core already
	// required "modify" on extension/payment to get here, so that is what we check.
	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/payment')) {
			$this->ensureInstalled();
		}
	}

	// Idempotent: the table is created with IF NOT EXISTS and the cron job is added only when missing.
	private function ensureInstalled(): void {
        (new \Seventyseven\Connection($this->db,$this->config))->install();
		$this->load->model('extension/seventyseven/payment/seventyseven');
		$this->model_extension_seventyseven_payment_seventyseven->install();

		$this->load->model('setting/cron');
        $this->db->query("UPDATE `" . DB_PREFIX . "cron` SET cycle='minute' WHERE code='seventyseven' AND cycle='hour'");
        if (!$this->model_setting_cron->getCronByCode('seventyseven')) {
			$this->model_setting_cron->addCron('seventyseven', 'Sync pending 77 Pay invoices', 'minute', 'extension/seventyseven/cron/seventyseven', true);
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/payment')) {
			$this->load->model('setting/cron');
			$this->model_setting_cron->deleteCronByCode('seventyseven');

			$this->load->model('extension/seventyseven/payment/seventyseven');
			$this->model_extension_seventyseven_payment_seventyseven->uninstall();
		}
	}

	private function cryptoOptions(string $base_url, array $selected): array {
		$client = new \Seventyseven\Client($base_url, '', null, 5);
		$options = \Seventyseven\Client::cryptoOptions($client->getCryptoCurrencies());

		if (!$options) {
			$options = array_combine(\Seventyseven\Client::FALLBACK_CRYPTO, \Seventyseven\Client::FALLBACK_CRYPTO);
		}

		foreach ($selected as $code) {
			$code = strtoupper((string)$code);
			if ($code !== '' && !isset($options[$code])) {
				$options[$code] = $code;
			}
		}

		return $options;
	}
}
