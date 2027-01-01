<?php
namespace Opencart\Admin\Model\Extension\Seventyseven\Payment;

class Seventyseven extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "seventyseven_invoice` (
			`seventyseven_invoice_id` INT(11) NOT NULL AUTO_INCREMENT,
			`order_id` INT(11) NOT NULL,
			`token` VARCHAR(64) NOT NULL,
			`uid` VARCHAR(32) NOT NULL DEFAULT '',
			`invoice_id` VARCHAR(40) NOT NULL DEFAULT '',
			`payment_url` TEXT,
			`pay77_quote` VARCHAR(64) NOT NULL DEFAULT '',
			`expected_amount` DECIMAL(20,8) NOT NULL DEFAULT 0,
			`expected_currency` VARCHAR(8) NOT NULL DEFAULT '',
			`last_status` VARCHAR(40) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`seventyseven_invoice_id`),
			KEY `order_id` (`order_id`),
			KEY `uid` (`uid`),
			KEY `token` (`token`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function uninstall(): void {
        $this->db->query("DROP TABLE IF EXISTS ".DB_PREFIX."seventyseven_test");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "seventyseven_invoice`");
	}
}
