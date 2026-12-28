<?php
defined('WHMCS') or exit;

add_hook('AfterCronJob', 1, static function () {
    $file=ROOTDIR.'/modules/gateways/pay77/Sync.php';
    if (!is_file($file)) return;
    try {
        require_once $file;
        pay77_sync(true);
    } catch (Exception $e) {
        logActivity('77 Pay: verify the gateway credentials and storage before the next cron run.');
    }
});

add_hook('AdminAreaFooterOutput', 1, static function ($vars) {
    if (((isset($vars['filename']) ? $vars['filename'] : '')) !== 'configgateways' || empty($_SESSION['adminid'])) return '';
    $base = ROOTDIR.'/modules/gateways/pay77';
    if (!is_file($base.'/Connection.php') || !is_file($base.'.php')) return '';
    try {
        require_once ROOTDIR.'/includes/gatewayfunctions.php';
        require_once $base.'.php';
        require_once $base.'/Connection.php';
        $p=getGatewayVariables('pay77');
        if (empty($p['type'])) return '';
        return Pay77Connection::panel($p);
    } catch (Exception $e) {
        logActivity('77 Pay: unable to display the connection check.');
        return '';
    }
});
