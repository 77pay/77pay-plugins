<?php

declare(strict_types=1);

namespace Pay77\Payment\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Store\Model\StoreManagerInterface;
use Pay77\Payment\Model\Config;

class ConfigProvider implements ConfigProviderInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly UrlInterface $urlBuilder,
        private readonly Repository $assetRepo,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getConfig(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isActive($storeId)) {
            return [];
        }

        return [
            'payment' => [
                Config::CODE => [
                    'title' => $this->config->title($storeId),
                    'description' => $this->config->description($storeId),
                    'redirectUrl' => $this->urlBuilder->getUrl('pay77/redirect'),
                    'logoUrl' => $this->assetRepo->getUrl('Pay77_Payment::images/logo.svg'),
                ],
            ],
        ];
    }
}
