<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\HTTP\Client\CurlFactory;

class Client
{
    public static function validPublicKey($value) {
        $pem = trim((string)$value);
        if (!function_exists('openssl_pkey_get_public') ||
            !preg_match('~^-----BEGIN PUBLIC KEY-----\s+[A-Za-z0-9+/=\s]+\s+-----END PUBLIC KEY-----$~D', $pem)) {
            return false;
        }
        $key = openssl_pkey_get_public($pem);
        return $key && openssl_pkey_get_details($key)['type'] === OPENSSL_KEYTYPE_RSA;
    }


    public const VERSION = '1.2.1';

    public const PENDING_STATUSES = ['created', 'trade_initiated', 'searching_transaction', 'awaiting_confirmation', 'awaiting_crypto_currency'];
    public const FAILED_STATUSES = ['offer_not_found', 'trade_cancelled', 'init_trade_error', 'aml_fired'];
    public const EXPIRED_STATUSES = ['past_due','expired'];
    public const FALLBACK_CRYPTO = ['USDT', 'BTC', 'ETH', 'TON', 'XMR', 'LTC', 'TRX', 'SOL', 'BNB', 'ZEC', 'USDC'];

    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger,
        private readonly CurlFactory $curlFactory,
        private readonly int $timeout = 30
    ) {
    }

    public function createInvoice(array $invoice, $storeId = null): array
    {
        return $this->request('POST', '/v1/invoices/public', ['invoice' => $invoice], true, $storeId);
    }

    public function getInvoice(string $invoiceId, $storeId = null): array
    {
        return $this->request('GET', '/v1/invoices/public/' . rawurlencode($invoiceId), null, true, $storeId);
    }

    public function listInvoices(int $limit = 1, $storeId = null): array
    {
        return $this->request('GET', '/v1/invoices/public?limit=' . max(1, $limit), null, true, $storeId);
    }

    public function getCryptoCurrencies($storeId = null): array
    {
        return $this->request('GET', '/v1/currencies/crypto', null, false, $storeId);
    }

    public static function invoiceIdFromUid(string $uid): string
    {
        return 'INV' . $uid;
    }

    public static function uidFromInvoiceId(string $invoiceId): string
    {
        return strpos($invoiceId, 'INV') === 0 ? substr($invoiceId, 3) : $invoiceId;
    }

    public static function isAbsoluteHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    public static function signatureFromServer(array $server): string
    {
        foreach (['HTTP_HTTP_PAYLOAD_SIGNATURE', 'HTTP_PAYLOAD_SIGNATURE', 'HTTP_X_PAYLOAD_SIGNATURE'] as $key) {
            if (!empty($server[$key])) {
                return trim((string) $server[$key]);
            }
        }

        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                $normalized = strtolower(str_replace('-', '_', (string) $name));
                if (in_array($normalized, ['payload_signature', 'http_payload_signature', 'x_payload_signature'], true)) {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    public static function verifySignature(string $payload, string $encodedSignature, string $publicKeyPem): bool
    {
        if ($encodedSignature === '' || trim($publicKeyPem) === '' || !function_exists('openssl_verify')) {
            return false;
        }

        $signature = self::base64UrlDecode($encodedSignature);
        if ($signature === false || $signature === '') {
            return false;
        }

        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            return false;
        }

        return openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    public static function cryptoOptions(array $response): array
    {
        $options = [];
        foreach ($response['data']['currencies'] ?? [] as $currency) {
            if (empty($currency['code'])) {
                continue;
            }
            $code = strtoupper((string) $currency['code']);
            $name = !empty($currency['name_en']) ? $currency['name_en'] : ($currency['name'] ?? $code);
            $options[$code] = strtoupper((string) $name) === $code ? $code : $code . ' (' . $name . ')';
        }

        return $options;
    }

    public static function errorMessage(int $status, array $data): string
    {
        if ($status === 401) {
            return '77 Pay rejected the API key.';
        }
        if ($status === 404) {
            return '77 Pay invoice was not found.';
        }

        $messages = [];
        if (isset($data['errors'])) {
            $errors = $data['errors'];
            if (is_string($errors)) {
                $decoded = json_decode($errors, true);
                $errors = is_array($decoded) ? $decoded : [$errors];
            }
            foreach ((array) $errors as $key => $value) {
                $value = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
                $messages[] = is_string($key) ? $key . ': ' . $value : $value;
            }
        } elseif (isset($data['message'])) {
            $messages[] = (string) $data['message'];
        } elseif (isset($data['error'])) {
            $messages[] = (string) $data['error'];
        }

        return $messages ? implode('; ', $messages) : sprintf('77 Pay API responded with HTTP %d.', $status);
    }

    private static function base64UrlDecode(string $value)
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad) {
            $value .= str_repeat('=', 4 - $pad);
        }

        return base64_decode($value, true);
    }

    private function request(string $method, string $path, ?array $body, bool $authenticated, $storeId): array
    {
        $url = $this->config->apiBaseUrl($storeId) . $path;
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'Pay77-Magento/' . self::VERSION,
        ];
        if ($authenticated) {
            $headers['X-API-KEY'] = $this->config->apiKey($storeId);
        }

        $encoded = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
        $this->logger->debug(sprintf('77 Pay API %s', $method));

        $curl = $this->curlFactory->create();
        $curl->setTimeout($this->timeout);
        $curl->setOption(CURLOPT_CONNECTTIMEOUT, min(10, $this->timeout));
        $curl->setHeaders($headers);

        try {
            if ($method === 'POST') {
                $curl->post($url, $encoded);
            } else {
                $curl->get($url);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Transport error: ' . $e->getMessage());

            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Connection to 77 Pay failed: ' . $e->getMessage()];
        }

        $status = (int) $curl->getStatus();
        if(class_exists('\Pay77Wait110_Magento',false))\Pay77Wait110_Magento::http($status,array_change_key_case($curl->getHeaders())['retry-after']??'');
        $raw = (string) $curl->getBody();
        $data = json_decode($raw, true);
        $data = is_array($data) ? $data : [];
        $this->logger->debug(sprintf('Response %d', $status));

        if ($status < 200 || $status >= 300) {
            return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => self::errorMessage($status, $data)];
        }

        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
    }
}
