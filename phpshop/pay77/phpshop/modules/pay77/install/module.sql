CREATE TABLE IF NOT EXISTS `phpshop_modules_pay77_system` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL DEFAULT 'Оплатить через 77 Pay',
  `api_base_url` varchar(255) NOT NULL DEFAULT 'https://app.77.me/api',
  `api_key` varchar(128) NOT NULL DEFAULT '',
  `public_key` text,
  `accepted_crypto` varchar(255) NOT NULL DEFAULT '',
  `expiration_time` int(11) NOT NULL DEFAULT 30,
  `currency` varchar(8) NOT NULL DEFAULT 'RUB',
  `status_paid` int(11) NOT NULL DEFAULT 101,
  `status_expired` int(11) NOT NULL DEFAULT 1,
  `status_failed` int(11) NOT NULL DEFAULT 1,
  `status_mismatch` int(11) NOT NULL DEFAULT 0,
  `auto_redirect` enum('0','1') NOT NULL DEFAULT '1',
  `debug` enum('0','1') NOT NULL DEFAULT '0',
  `cron_token` varchar(64) NOT NULL DEFAULT '',
  `version` varchar(64) DEFAULT '1.1.0',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM;

INSERT INTO `phpshop_modules_pay77_system` (`id`, `cron_token`) SELECT 1, SUBSTRING(MD5(RAND()), 1, 32) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `phpshop_modules_pay77_system` WHERE `id` = 1);

CREATE TABLE IF NOT EXISTS `phpshop_modules_pay77_invoice` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL DEFAULT 0,
  `order_uid` varchar(64) NOT NULL DEFAULT '',
  `inv_num` varchar(64) NOT NULL DEFAULT '',
  `token` varchar(64) NOT NULL DEFAULT '',
  `uid` varchar(32) NOT NULL DEFAULT '',
  `invoice_id` varchar(40) NOT NULL DEFAULT '',
  `payment_url` text,
  `expected_amount` decimal(20,8) NOT NULL DEFAULT 0,
  `expected_currency` varchar(8) NOT NULL DEFAULT '',
  `last_status` varchar(40) NOT NULL DEFAULT '',
  `date_add` int(11) NOT NULL DEFAULT 0,
  `date_upd` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `uid` (`uid`),
  KEY `inv_num` (`inv_num`)
) ENGINE=MyISAM;

CREATE TABLE IF NOT EXISTS `phpshop_modules_pay77_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` int(11) NOT NULL DEFAULT 0,
  `message` text NOT NULL,
  `order_id` varchar(64) NOT NULL DEFAULT '',
  `status` varchar(255) NOT NULL DEFAULT '',
  `type` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM;

INSERT INTO `phpshop_payment_systems` (`id`, `name`, `path`, `enabled`, `num`, `message`, `message_header`, `yur_data_flag`, `icon`)
SELECT 10770, '77 Pay (криптовалюта)', 'modules', '0', 0, '<p>Оплата получена. Спасибо за заказ!</p>', 'Заказ оплачен', '0', '/UserFiles/Image/Payments/pay77.png' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `phpshop_payment_systems` WHERE `id` = 10770);
