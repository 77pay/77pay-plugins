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
        $websiteId = (int) $this->getRequest()->getParam('website');
        $websiteStore = $websiteId ? $this->storeManager->getWebsite($websiteId)->getDefaultStore() : null;
        $store = $storeId ? $this->storeManager->getStore($storeId) : ($websiteStore ?: $this->storeManager->getDefaultStoreView());
        $url = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK) . 'pay77/webhook';

        $check = '';
        if (!$storeId) {
            $init = json_encode(['Pay77_Payment/js/check' => [
                'url' => $this->getUrl('pay77/config/check'),
                'website' => $websiteId,
            ]]);
            $check = '<button type="button" class="action-default" data-mage-init="'
                . $this->_escaper->escapeHtmlAttr($init) . '" title="'
                . $this->_escaper->escapeHtmlAttr((string) __('Save your keys before testing.')) . '">'
                . $this->_escaper->escapeHtml((string) __('Test connection')) . '</button>'
                . '<p role="status" aria-live="polite">'
                . $this->_escaper->escapeHtml((string) __('Checks saved keys without creating an invoice.')) . '</p>';
        }

        return '<code>' . $this->_escaper->escapeHtml($url) . '</code>'
            . '<p class="note"><span>' . $this->_escaper->escapeHtml((string) __('Set this URL as the webhook URL of the merchant account in your 77 Pay dashboard. Invoices are also re-checked by cron every minute.')) . '</span></p>' . $check;
    }
}
