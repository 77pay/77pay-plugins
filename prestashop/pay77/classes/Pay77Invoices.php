<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77Invoices
{
    public static function table()
    {
        return _DB_PREFIX_ . 'pay77_invoice';
    }

    public static function createTable()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . self::table() . '` (
            `id_pay77_invoice` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_order` INT(11) UNSIGNED NOT NULL,
            `id_cart` INT(11) UNSIGNED NOT NULL,
            `token` VARCHAR(64) NOT NULL,
            `uid` VARCHAR(32) NOT NULL DEFAULT "",
            `invoice_id` VARCHAR(40) NOT NULL DEFAULT "",
            `payment_url` TEXT,
            `expected_amount` DECIMAL(20,8) NOT NULL DEFAULT 0,
            `expected_currency` VARCHAR(8) NOT NULL DEFAULT "",
            `last_status` VARCHAR(40) NOT NULL DEFAULT "",
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_pay77_invoice`),
            KEY `id_order` (`id_order`),
            KEY `uid` (`uid`),
            KEY `token` (`token`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
    }

    public static function dropTable()
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . self::table() . '`');
    }

    public static function create($idOrder, $idCart, $expectedAmount, $expectedCurrency)
    {
        $db = Db::getInstance();
        $db->insert('pay77_invoice', [
            'id_order' => (int) $idOrder,
            'id_cart' => (int) $idCart,
            'token' => bin2hex(random_bytes(16)),
            'expected_amount' => (float) $expectedAmount,
            'expected_currency' => pSQL($expectedCurrency),
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ]);

        return self::byOrder($idOrder);
    }

    public static function update($id, array $fields)
    {
        $data = [];
        foreach ($fields as $key => $value) {
            $data[$key] = is_float($value) ? $value : pSQL((string) $value);
        }
        $data['date_upd'] = date('Y-m-d H:i:s');

        return Db::getInstance()->update('pay77_invoice', $data, 'id_pay77_invoice = ' . (int) $id);
    }

    public static function byOrder($idOrder)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . self::table() . '` WHERE id_order = ' . (int) $idOrder . ' ORDER BY id_pay77_invoice DESC');

        return $row ? $row : null;
    }

    public static function byUid($uid)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . self::table() . '` WHERE uid = "' . pSQL($uid) . '" ORDER BY id_pay77_invoice DESC');

        return $row ? $row : null;
    }

    public static function byToken($idOrder, $token)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . self::table() . '` WHERE id_order = ' . (int) $idOrder . ' AND token = "' . pSQL($token) . '"');

        return $row ? $row : null;
    }

    public static function pending($limit = 50)
    {
        $statuses = array_map('pSQL', Pay77Client::PENDING_STATUSES);
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . self::table() . '` WHERE uid <> "" AND last_status IN ("' . implode('","', $statuses) . '") AND date_add > DATE_SUB(NOW(), INTERVAL 2 DAY) ORDER BY id_pay77_invoice DESC LIMIT ' . (int) $limit);

        return is_array($rows) ? $rows : [];
    }
}
