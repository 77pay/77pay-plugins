<?php

declare(strict_types=1);

namespace Pay77\Payment\Controller\Webhook;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Pay77\Payment\Model\Client;
use Pay77\Payment\Model\Config;
use Pay77\Payment\Model\InvoiceStore;
use Pay77\Payment\Model\Logger;
use Pay77\Payment\Model\OrderSync;

class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly RawFactory $rawFactory,
        private readonly Config $config,
        private readonly InvoiceStore $store,
        private readonly OrderSync $orderSync,
        private readonly \Pay77\Payment\Model\Connection $connection,
        private readonly Logger $logger
    ) {
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function execute()
    {
        $raw = (string) $this->request->getContent();
        $payload = json_decode($raw, true);
        $this->logger->debug('Webhook received');

        if (!is_array($payload)) {
            return $this->respond(400, 'Invalid JSON');
        }

        $uid = '';
        if (!empty($payload['uid'])) {
            $uid = (string) $payload['uid'];
        } elseif (!empty($payload['id'])) {
            $uid = Client::uidFromInvoiceId((string) $payload['id']);
        }

        if ($uid === '') {
            return $this->respond(400, 'Missing invoice uid');
        }

        $row = $this->store->byUid($uid);
        if (!$row) {
            $this->logger->notice('Webhook for unknown invoice uid ' . $uid);

            return $this->respond(404, 'Order not found');
        }

        $order = $this->orderSync->loadOrder($row);
        if (!$order) {
            return $this->respond(503, 'Order unavailable');
        }
        $publicKey = $this->config->publicKey((int) $order->getStoreId());
        $signature = Client::signatureFromServer($this->request->getServer()->toArray());
        if (!Client::verifySignature($raw, $signature, $publicKey)) {
            return $this->respond(403, 'Invalid signature');
        }

        try {
            $this->connection->signed((int) $order->getStoreId());
        } catch (\Throwable $e) {
            $this->logger->notice('Could not update connection status.');
        }
        try {
            $invoice = $this->orderSync->sync($row, true);
        } catch (\Throwable $e) {
            $this->logger->error('Webhook sync failed for order #' . $row['increment_id'] . ': ' . $e->getMessage());
            $invoice = null;
        }

        return $invoice === null ? $this->respond(500, 'Sync failed') : $this->respond(200, 'OK');
    }

    private function respond(int $code, string $message)
    {
        return $this->rawFactory->create()
            ->setHttpResponseCode($code)
            ->setHeader('Content-Type', 'text/plain; charset=utf-8', true)
            ->setContents($message);
    }
}
