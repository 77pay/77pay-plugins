<?php

PHPShopObj::loadClass('array');

class PHPShopPay77Array extends PHPShopArray {

    function __construct() {
        $this->objType = 3;
        $this->objBase = $GLOBALS['SysValue']['base']['pay77']['pay77_system'];
        parent::__construct('title', 'api_base_url', 'api_key', 'public_key', 'accepted_crypto', 'expiration_time', 'currency', 'status_paid', 'status_expired', 'status_failed', 'status_mismatch', 'auto_redirect', 'debug', 'cron_token', 'version');
    }
}
