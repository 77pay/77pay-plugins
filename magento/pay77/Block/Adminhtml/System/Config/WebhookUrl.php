<?php

declare(strict_types=1);

namespace Pay77\Payment\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class WebhookUrl extends Field
{
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $storeId = (int) $this->getRequest()->getParam('store');
        $store = $storeId ? $this->storeManager->getStore($storeId) : $this->storeManager->getDefaultStoreView();
        $url = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK) . 'pay77/webhook';

        return '<code>' . $this->_escaper->escapeHtml($url) . '</code>'
            . '<p class="note"><span>' . $this->_escaper->escapeHtml((string) __('Set this URL as the webhook URL of the merchant account in your 77 Pay dashboard. Invoices are also re-checked by cron every 5 minutes.')) . '</span></p>';
    }
}
