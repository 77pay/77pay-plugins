<?php
declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;

class Connection
{
    public function __construct(
        private readonly ResourceConnection $db,
        private readonly Config $config,
        private readonly InvoiceStore $invoices,
        private readonly LockManagerInterface $locks,
        private readonly TestOrder $orders,
        private readonly InvoiceManager $manager,
        private readonly Client $client
    ) {
    }

    private function fingerprint(int $id): string
    {
        return hash('sha256', $this->config->apiKey($id) . "\n" . $this->config->publicKey($id));
    }

    private function save(int $id, array $fields): void
    {
        $this->db->getConnection()->insertOnDuplicate(
            $this->db->getTableName('pay77_connection'),
            ['store_id' => $id] + $fields,
            array_keys($fields)
        );
    }

    public function signed(int $id): void
    {
        $this->save($id, ['signed_key' => $this->fingerprint($id), 'signed_at' => gmdate('Y-m-d H:i:s')]);
    }

    public function status(int $id): array
    {
        $db = $this->db->getConnection();
        $row = $db->fetchRow($db->select()->from($this->db->getTableName('pay77_connection'))
            ->where('store_id = ?', $id)) ?: [];
        $hash = $this->fingerprint($id);
        $pem = $this->config->publicKey($id);
        $key = Client::validPublicKey($pem) ? openssl_pkey_get_public($pem) : false;
        $result = [
            'bits' => $key ? openssl_pkey_get_details($key)['bits'] : 0,
            'saved' => $this->config->apiKey($id) !== '' && (bool) $key,
            'checked' => ($row['api_key_hash'] ?? '') === $hash ? $row['checked_at'] : null,
            'signed' => ($row['signed_key'] ?? '') === $hash ? $row['signed_at'] : null,
            'order' => (int) ($row['order_id'] ?? 0)
        ];
        if (!$result['order']) {
            return $result;
        }
        $order = $db->fetchRow($db->select()->from($this->db->getTableName('sales_order'), [
            'increment_id', 'status', 'state', 'total_paid', 'grand_total', 'order_currency_code'
        ])->where('entity_id = ?', $result['order'])->where('store_id = ?', $id));
        $invoice = $this->invoices->byOrder($result['order']);
        $status = $invoice['last_status'] ?? '';
        $result['label'] = $order ? '#' . $order['increment_id'] . ' · ' . $order['status'] : '';
        if ($order && $status === 'paid' && (float) $order['total_paid'] >= 1) {
            $result['complete'] = true;
        } elseif (in_array($status, array_merge(Client::FAILED_STATUSES, Client::EXPIRED_STATUSES), true)) {
            $result['ended'] = true;
        } elseif ($order && $row['order_key'] === $hash && $order['state'] === 'pending_payment'
            && (float) $order['grand_total'] === 1.0 && $order['order_currency_code'] === 'USD'
            && in_array($status, Client::PENDING_STATUSES, true)
            && preg_match('~^https://(?:[a-z0-9-]+\.)*77\.me/~i', (string) $invoice['payment_url'])
        ) {
            $result['pay'] = $invoice['payment_url'];
        } else {
            $result['blocked'] = true;
        }
        return $result;
    }

    public function check($store, int $seen): array
    {
        $id = (int) $store->getId();
        $lock = 'pay77_test_' . $id;
        if (!$this->locks->lock($lock, 0)) {
            return ['message' => (string) __('A check is already running. Refresh in a minute.')];
        }
        try {
            $state = $this->status($id);
            if (!$state['saved'] || !$this->config->isActive($id)) {
                return ['message' => (string) __('Enable 77 Pay and save both keys first.')];
            }
            $response = $this->client->listInvoices(1, $id);
            $hash = $this->fingerprint($id);
            if (!$response['ok'] || !is_array($response['data']['invoices'] ?? null)) {
                $this->save($id, ['api_key_hash' => null, 'checked_at' => null]);
                return ['message' => (string) __('API check failed. Check the saved key.')];
            }
            $this->save($id, ['api_key_hash' => $hash, 'checked_at' => gmdate('Y-m-d H:i:s')]);
            if ($state['order'] !== $seen || isset($state['pay']) || isset($state['blocked'])) {
                return [];
            }
            if ($store->getBaseCurrencyCode() !== 'USD' || $store->getDefaultCurrencyCode() !== 'USD'
                || $store->getWebsite()->getBaseCurrencyCode() !== 'USD') {
                return ['message' => (string) __('This test requires USD as the base and default currency.')];
            }
            $host = parse_url($this->config->webhookUrl($store), PHP_URL_HOST);
            if (!str_starts_with($this->config->webhookUrl($store), 'https://') || !$host
                || !str_contains($host, '.') || (filter_var($host, FILTER_VALIDATE_IP)
                && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
                return ['message' => (string) __('Set up a public HTTPS webhook before creating a test invoice.')];
            }
            $order = $this->orders->create($id);
            $this->save($id, ['order_id' => (int) $order->getId(), 'order_key' => $hash]);
            $this->manager->start($order);
            return [];
        } finally {
            $this->locks->unlock($lock);
        }
    }
}
