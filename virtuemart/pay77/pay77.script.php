<?php

defined('_JEXEC') or die('Restricted access');

class plgVmPaymentPay77InstallerScript
{
    public function postflight($type, $parent)
    {
        if ($type !== 'install' && $type !== 'update') {
            return true;
        }

        $source = JPATH_ROOT . '/plugins/vmpayment/pay77/pay77/assets/images/pay77.png';
        $targetDir = JPATH_ROOT . '/images/virtuemart/payment';
        if (!is_file($source)) {
            return true;
        }
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        if (is_dir($targetDir) && !is_file($targetDir . '/pay77.png')) {
            @copy($source, $targetDir . '/pay77.png');
        }

        return true;
    }
}
