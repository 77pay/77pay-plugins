<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const CODE = 'pay77';
    public const DEFAULT_BASE_URL = 'https://app.77.me/api';
    public const ACTION_NONE = 'none';
    public const ACTION_CANCEL = 'cancel';
    public const ACTION_HOLD = 'hold';

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    public function isActive($storeId = null): bool
    {
        return (bool) $this->value('active', $storeId);
    }

    public function title($storeId = null): string
    {
        return trim((string) $this->value('title', $storeId)) ?: '77 Pay';
    }

    public function description($storeId = null): string
    {
        return trim((string) $this->value('description', $storeId));
    }

    public function apiKey($storeId = null): string
    {
        return trim((string) $this->value('api_key', $storeId));
    }

    public function apiBaseUrl($storeId = null): string
    {
        return self::DEFAULT_BASE_URL;
    }

    public function webhookUrl($store): string
    {
        return trim((string) $this->value('webhook_url_override', $store->getId()))
            ?: $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK) . 'pay77/webhook/';
    }

    public function publicKey($storeId = null): string
    {
        return trim((string) $this->value('public_key', $storeId));
    }

    public function acceptedCrypto($storeId = null): array
    {
        $raw = (string) $this->value('accepted_crypto', $storeId);
        $codes = array_filter(array_map('trim', explode(',', $raw)));

        return array_values(array_unique(array_map('strtoupper', $codes)));
    }

    public function expirationTime($storeId = null): int
    {
        $minutes = (int) $this->value('expiration_time', $storeId);

        return max(5, min(1440, $minutes ?: 30));
    }

    public function expiredAction($storeId = null): string
    {
        return (string) $this->value('expired_action', $storeId) ?: self::ACTION_CANCEL;
    }

    public function failedAction($storeId = null): string
    {
        return (string) $this->value('failed_action', $storeId) ?: self::ACTION_CANCEL;
    }

    public function mismatchAction($storeId = null): string
    {
        return (string) $this->value('mismatch_action', $storeId) ?: self::ACTION_HOLD;
    }

    public function paidStatus($storeId = null): string
    {
        return (string) $this->value('paid_status', $storeId);
    }

    public function isDebug($storeId = null): bool
    {
        return (bool) $this->value('debug', $storeId);
    }

    public function invoiceSetting(string $field, $storeId = null): string
    {
        return (string) $this->value($field, $storeId);
    }

    private function value(string $field, $storeId = null)
    {
        return $this->scopeConfig->getValue('payment/' . self::CODE . '/' . $field, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
