<?php
namespace Opencart\Catalog\Controller\Extension\Seventyseven\Cron;

class Seventyseven extends \Opencart\System\Engine\Controller {
	public function index(): void {
		if (!$this->config->get('payment_seventyseven_status') || !$this->config->get('payment_seventyseven_api_key')) {
			return;
		}

		$this->load->model('extension/seventyseven/payment/seventyseven');
		$this->model_extension_seventyseven_payment_seventyseven->syncPending();
	}
}
