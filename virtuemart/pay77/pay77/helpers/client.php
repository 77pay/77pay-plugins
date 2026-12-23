<?php

defined('_JEXEC') or die('Restricted access');

class Pay77VmClient
{
    const DEFAULT_BASE_URL = 'https://77.me/api';
    const VERSION = '1.0.0';

    const PENDING_STATUSES = array('created', 'trade_initiated', 'searching_transaction', 'awaiting_confirmation', 'awaiting_crypto_currency');
    const FAILED_STATUSES = array('offer_not_found', 'trade_cancelled', 'init_trade_error', 'aml_fired');
    const EXPIRED_STATUSES = array('past_due');
    const FALLBACK_CRYPTO = array('USDT', 'BTC', 'ETH', 'TON', 'XMR', 'LTC', 'TRX', 'SOL', 'BNB', 'ZEC', 'USDC');

    private $baseUrl;
    private $apiKey;
    private $logger;
    private $timeout;

    public function __construct($baseUrl, $apiKey, $logger = null, $timeout = 30)
    {
        $baseUrl = trim((string) $baseUrl);
        $this->baseUrl = rtrim($baseUrl !== '' ? $baseUrl : self::DEFAULT_BASE_URL, '/');
        $this->apiKey = trim((string) $apiKey);
        $this->logger = is_callable($logger) ? $logger : null;
        $this->timeout = max(1, (int) $timeout);
    }

    public function createInvoice(array $invoice)
    {
        return $this->request('POST', '/v1/invoices/public', array('invoice' => $invoice));
    }

    public function getInvoice($invoiceId)
    {
        return $this->request('GET', '/v1/invoices/public/' . rawurlencode($invoiceId));
    }

    public function listInvoices($limit = 1)
    {
        return $this->request('GET', '/v1/invoices/public?limit=' . max(1, (int) $limit));
    }

    public function getCryptoCurrencies()
    {
        return $this->request('GET', '/v1/currencies/crypto', null, false);
    }

    public static function invoiceIdFromUid($uid)
    {
        return 'INV' . $uid;
    }

    public static function uidFromInvoiceId($invoiceId)
    {
        $invoiceId = (string) $invoiceId;

        return strpos($invoiceId, 'INV') === 0 ? substr($invoiceId, 3) : $invoiceId;
    }

    public static function isAbsoluteHttpUrl($url)
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false && in_array(parse_url($url, PHP_URL_SCHEME), array('http', 'https'), true);
    }

    public static function signatureFromServer(array $server)
    {
        foreach (array('HTTP_PAYLOAD_SIGNATURE', 'HTTP_HTTP_PAYLOAD_SIGNATURE', 'HTTP_X_PAYLOAD_SIGNATURE') as $key) {
            if (!empty($server[$key])) {
                return trim((string) $server[$key]);
            }
        }

        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                $normalized = strtolower(str_replace('-', '_', (string) $name));
                if (in_array($normalized, array('payload_signature', 'http_payload_signature', 'x_payload_signature'), true)) {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    public static function verifySignature($payload, $encodedSignature, $publicKeyPem)
    {
        if ($encodedSignature === '' || trim((string) $publicKeyPem) === '' || !function_exists('openssl_verify')) {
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

    public static function cryptoOptions(array $response)
    {
        $options = array();
        foreach (isset($response['data']['currencies']) ? $response['data']['currencies'] : array() as $currency) {
            if (empty($currency['code'])) {
                continue;
            }
            $code = strtoupper((string) $currency['code']);
            $name = !empty($currency['name_en']) ? $currency['name_en'] : (!empty($currency['name']) ? $currency['name'] : $code);
            $options[$code] = strtoupper((string) $name) === $code ? $code : $code . ' (' . $name . ')';
        }

        return $options;
    }

    public static function errorMessage($status, array $data)
    {
        if ($status === 401) {
            return '77 Pay rejected the API key.';
        }
        if ($status === 404) {
            return '77 Pay invoice was not found.';
        }

        $messages = array();
        if (isset($data['errors'])) {
            $errors = $data['errors'];
            if (is_string($errors)) {
                $decoded = json_decode($errors, true);
                $errors = is_array($decoded) ? $decoded : array($errors);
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

    private static function base64UrlDecode($value)
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad) {
            $value .= str_repeat('=', 4 - $pad);
        }

        return base64_decode($value, true);
    }

    private function request($method, $path, ?array $body = null, $authenticated = true)
    {
        $url = $this->baseUrl . $path;
        $headers = array(
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: Pay77-VirtueMart/' . self::VERSION,
        );
        if ($authenticated) {
            $headers[] = 'X-API-KEY: ' . $this->apiKey;
        }

        $encoded = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        $this->log(sprintf('%s %s %s', $method, $url, (string) $encoded));

        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_HTTPHEADER => $headers,
        ));
        if ($encoded !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $encoded);
        }

        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        if (PHP_VERSION_ID < 80000) {
            curl_close($curl);
        }

        if ($raw === false) {
            $this->log('Transport error: ' . $curlError);

            return array('ok' => false, 'status' => 0, 'data' => array(), 'error' => 'Connection to 77 Pay failed: ' . $curlError);
        }

        $data = json_decode((string) $raw, true);
        $data = is_array($data) ? $data : array();
        $this->log(sprintf('Response %d: %s', $status, (string) $raw));

        if ($status < 200 || $status >= 300) {
            return array('ok' => false, 'status' => $status, 'data' => $data, 'error' => self::errorMessage($status, $data));
        }

        return array('ok' => true, 'status' => $status, 'data' => $data, 'error' => '');
    }

    private function log($message)
    {
        if ($this->logger) {
            call_user_func($this->logger, $message);
        }
    }
}
