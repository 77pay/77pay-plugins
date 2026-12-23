<?php

declare(strict_types=1);

namespace Pay77\Payment\Cron;

use Pay77\Payment\Model\InvoiceStore;
use Pay77\Payment\Model\Logger;
use Pay77\Payment\Model\OrderSync;

class SyncPending
{
    public function __construct(
        private readonly InvoiceStore $store,
        private readonly OrderSync $orderSync,
        private readonly Logger $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->store->pending(50) as $row) {
            try {
                $this->orderSync->sync($row);
            } catch (\Throwable $e) {
                $this->logger->error('Cron sync failed for order #' . $row['increment_id'] . ': ' . $e->getMessage());
            }
        }
    }
}
