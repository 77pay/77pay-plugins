<?php
namespace Seventyseven;

class Client {
    public static function validPublicKey($value) {
        $pem = trim((string)$value);
        if (!function_exists('openssl_pkey_get_public') ||
            !preg_match('~^-----BEGIN PUBLIC KEY-----\s+[A-Za-z0-9+/=\s]+\s+-----END PUBLIC KEY-----$~D', $pem)) {
            return false;
        }
        $key = openssl_pkey_get_public($pem);
        return $key && openssl_pkey_get_details($key)['type'] === OPENSSL_KEYTYPE_RSA;
    }

	const DEFAULT_BASE_URL = 'https://app.77.me/api';
	const VERSION = '1.2.3';

	const PENDING_STATUSES = ['created', 'trade_initiated', 'searching_transaction', 'awaiting_confirmation', 'awaiting_crypto_currency'];
	const FAILED_STATUSES  = ['offer_not_found', 'trade_cancelled', 'init_trade_error', 'aml_fired'];
	const EXPIRED_STATUSES = ['past_due','expired'];
	const FALLBACK_CRYPTO  = ['USDT', 'BTC', 'ETH', 'TON', 'XMR', 'LTC', 'TRX', 'SOL', 'BNB', 'ZEC', 'USDC'];

	private string $base_url;
	private string $api_key;
	private $logger;
	private int $timeout;

	public function __construct(string $base_url, string $api_key, ?callable $logger = null, int $timeout = 30) {
		$base_url = trim($base_url);
		$this->base_url = self::DEFAULT_BASE_URL;
        if ($this->base_url === 'https://77.me/api') $this->base_url = self::DEFAULT_BASE_URL;
		$this->api_key = trim($api_key);
		$this->logger = $logger;
		$this->timeout = max(1, $timeout);
	}

	public function createInvoice(array $invoice): array {
		return $this->request('POST', '/v1/invoices/public', ['invoice' => $invoice]);
	}

	public function getInvoice(string $invoice_id): array {
		return $this->request('GET', '/v1/invoices/public/' . rawurlencode($invoice_id));
	}

	public function listInvoices(int $limit = 1): array {
		return $this->request('GET', '/v1/invoices/public?limit=' . max(1, $limit));
	}

	public function getCryptoCurrencies(): array {
		return $this->request('GET', '/v1/currencies/crypto', null, false);
	}

	public static function invoiceIdFromUid(string $uid): string {
		return 'INV' . $uid;
	}

	public static function uidFromInvoiceId(string $invoice_id): string {
		return strpos($invoice_id, 'INV') === 0 ? substr($invoice_id, 3) : $invoice_id;
	}

	public static function paymentUrl(string $url): bool {
        return self::isAbsoluteHttpUrl($url) && preg_match('~^https://(?:[a-z0-9-]+\.)*77\.me/~i', $url);
    }

    public static function isAbsoluteHttpUrl(string $url): bool {
		return filter_var($url, FILTER_VALIDATE_URL) !== false && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
	}

	public static function signatureFromServer(array $server): string {
		foreach (['HTTP_PAYLOAD_SIGNATURE', 'HTTP_HTTP_PAYLOAD_SIGNATURE', 'HTTP_X_PAYLOAD_SIGNATURE'] as $key) {
			if (!empty($server[$key])) {
				return trim((string)$server[$key]);
			}
		}

		if (function_exists('getallheaders')) {
			foreach ((array)getallheaders() as $name => $value) {
				$normalized = strtolower(str_replace('-', '_', (string)$name));
				if (in_array($normalized, ['payload_signature', 'http_payload_signature', 'x_payload_signature'], true)) {
					return trim((string)$value);
				}
			}
		}

		return '';
	}

	public static function verifySignature(string $payload, string $encoded_signature, string $public_key_pem): bool {
		if ($encoded_signature === '' || trim($public_key_pem) === '' || !function_exists('openssl_verify')) {
			return false;
		}

		$signature = self::base64UrlDecode($encoded_signature);
		if ($signature === false || $signature === '') {
			return false;
		}

		$key = openssl_pkey_get_public($public_key_pem);
		if ($key === false) {
			return false;
		}

		return openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
	}

	public static function cryptoOptions(array $response): array {
		$options = [];
		foreach ($response['data']['currencies'] ?? [] as $currency) {
			if (empty($currency['code'])) {
				continue;
			}
			$code = strtoupper((string)$currency['code']);
			$name = !empty($currency['name_en']) ? $currency['name_en'] : (!empty($currency['name']) ? $currency['name'] : $code);
			$options[$code] = strtoupper((string)$name) === $code ? $code : $code . ' (' . $name . ')';
		}
		return $options;
	}

	private static function base64UrlDecode(string $value) {
		$value = strtr($value, '-_', '+/');
		$pad = strlen($value) % 4;
		if ($pad) {
			$value .= str_repeat('=', 4 - $pad);
		}
		return base64_decode($value, true);
	}

	private function request(string $method, string $path, ?array $body = null, bool $authenticated = true): array {
		$url = $this->base_url . $path;
		$headers = [
			'Accept: application/json',
			'Content-Type: application/json',
			'User-Agent: Pay77-OpenCart/' . self::VERSION,
		];
		if ($authenticated) {
			$headers[] = 'X-API-KEY: ' . $this->api_key;
		}

		$encoded = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
		$this->log(sprintf('77 Pay API %s', $method));

		$curl = curl_init($url);
		curl_setopt_array($curl, [
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => $this->timeout,
			CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
			CURLOPT_HTTPHEADER     => $headers,
		]);
		if ($encoded !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $encoded);
		}

		$trace = [];
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($ch, $header) use (&$trace) {
            if (preg_match('/^(cf-ray|cf-mitigated|x-request-id|retry-after):\s*([a-z0-9._-]{1,90})\s*$/iD', $header, $m)) {
                $trace[strtolower($m[1])] = $m[2];
            }
            return strlen($header);
        });
        $raw = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$curl_error = curl_error($curl);
		curl_close($curl);

		if ($raw === false) {
			$this->log('Transport error: ' . $curl_error);
			return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Connection to 77 Pay failed: ' . $curl_error];
		}

		$data = json_decode((string)$raw, true);
		$data = is_array($data) ? $data : [];
		$this->log(sprintf('Response %d', $status));

		if ($status < 200 || $status >= 300) {
			$this->log('HTTP '.$status.' '.json_encode($trace));
            return ['ok' => false, 'trace' => $trace, 'status' => $status, 'data' => $data, 'error' => self::errorMessage($status, $data)];
		}

		return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
	}

	public static function errorMessage(int $status, array $data): string {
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
			foreach ((array)$errors as $key => $value) {
				$value = is_array($value) ? implode(', ', array_map('strval', $value)) : (string)$value;
				$messages[] = is_string($key) ? $key . ': ' . $value : $value;
			}
		} elseif (isset($data['message'])) {
			$messages[] = (string)$data['message'];
		} elseif (isset($data['error'])) {
			$messages[] = (string)$data['error'];
		}

		return $messages ? implode('; ', $messages) : sprintf('77 Pay API responded with HTTP %d.', $status);
	}

	private function log(string $message): void {
		if ($this->logger) {
			call_user_func($this->logger, $message);
		}
	}
}
