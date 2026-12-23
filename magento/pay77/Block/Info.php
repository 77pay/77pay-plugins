<?php

declare(strict_types=1);

namespace Pay77\Payment\Block;

use Magento\Framework\DataObject;

class Info extends \Magento\Payment\Block\Info
{
    protected function _prepareSpecificInformation($transport = null): DataObject
    {
        $transport = parent::_prepareSpecificInformation($transport);
        $info = $this->getInfo();
        $data = [];

        $invoiceId = (string) $info->getAdditionalInformation('pay77_invoice_id');
        if ($invoiceId !== '') {
            $data[(string) __('77 Pay invoice')] = $invoiceId;
        }

        $status = (string) $info->getAdditionalInformation('pay77_status');
        if ($status !== '') {
            $data[(string) __('Invoice status')] = $status;
        }

        $paymentUrl = (string) $info->getAdditionalInformation('pay77_payment_url');
        if ($paymentUrl !== '' && !$this->getIsSecureMode()) {
            $data[(string) __('Payment page')] = $paymentUrl;
        }

        return $transport->setData(array_merge($data, $transport->getData()));
    }
}
