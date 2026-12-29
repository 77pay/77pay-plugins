<?php

declare(strict_types=1);

namespace Pay77\Payment\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Pay77\Payment\Model\Connection;
use Pay77\Payment\Model\Config;
use Magento\Store\Model\StoreManagerInterface;

class WebhookUrl extends Field
{
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        private readonly Connection $connection,
        private readonly Config $config,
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
        if (!$store) {
            return $this->_escaper->escapeHtml((string) __('Select a website with a default store.'));
        }
        $webhook = $this->config->webhookUrl($store);
        // Keep the browser's admin origin when Magento runs behind a proxy.
        $check = parse_url($this->getUrl('pay77/config/check'));
        $path = '/' . ltrim($check['path'], '/');
        $init = json_encode(['Pay77_Payment/js/check' => [
            'url' => $path . (isset($check['query']) ? '?' . $check['query'] : ''),
            'website' => $websiteId,
            'webhook' => $webhook,
            'store' => $store->getName(),
            'readonly' => (bool) $storeId,
            'state' => $this->connection->status((int) $store->getId())
        ]]);
        return '<div class="pay77-panel" data-mage-init="' . $this->_escaper->escapeHtmlAttr($init)
            . '"><code>' . $this->_escaper->escapeHtml($webhook) . '</code></div>';
    }
}
