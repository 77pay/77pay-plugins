<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\App\ResourceConnection;

class InvoiceStore
{
    public const TABLE = 'pay77_invoice';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function create(int $orderId, string $incrementId, string $expectedAmount, string $expectedCurrency): array
    {
        $connection = $this->resource->getConnection();
        $connection->insert($this->table(), [
            'order_id' => $orderId,
            'increment_id' => $incrementId,
            'token' => bin2hex(random_bytes(16)),
            'expected_amount' => $expectedAmount,
            'expected_currency' => $expectedCurrency,
        ]);

        return $this->byId((int) $connection->lastInsertId($this->table()));
    }

    public function update(int $id, array $data): void
    {
        $this->resource->getConnection()->update($this->table(), $data, ['entity_id = ?' => $id]);
    }

    public function byId(int $id): ?array
    {
        return $this->fetchOne(['entity_id = ?' => $id]);
    }

    public function byOrder(int $orderId): ?array
    {
        return $this->fetchOne(['order_id = ?' => $orderId]);
    }

    public function byUid(string $uid): ?array
    {
        return $uid === '' ? null : $this->fetchOne(['uid = ?' => $uid]);
    }

    public function byToken(string $incrementId, string $token): ?array
    {
        if ($incrementId === '' || $token === '') {
            return null;
        }

        return $this->fetchOne(['increment_id = ?' => $incrementId, 'token = ?' => $token]);
    }

    public function pending(int $limit = 50): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->table())
            ->where('uid <> ?', '')
            ->where('last_status IN (?)', Client::PENDING_STATUSES)
            ->where('created_at > ?', gmdate('Y-m-d H:i:s', time() - 2 * 86400))
            ->order('entity_id DESC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    private function fetchOne(array $conditions): ?array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()->from($this->table())->order('entity_id DESC')->limit(1);
        foreach ($conditions as $condition => $value) {
            $select->where($condition, $value);
        }
        $row = $connection->fetchRow($select);

        return $row ? $row : null;
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
