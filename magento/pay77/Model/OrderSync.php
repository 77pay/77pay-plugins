<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;

class OrderSync
{
    public function __construct(
        private readonly Config $config,
        private readonly Client $client,
        private readonly InvoiceStore $store,
        private readonly Logger $logger,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly InvoiceService $invoiceService,
        private readonly TransactionFactory $transactionFactory,
        private readonly InvoiceSender $invoiceSender,
        private readonly OrderSender $orderSender
    ) {
    }

    public function sync(array $row): ?array
    {
        if ((string) $row['uid'] === '') {
            return null;
        }

        $order = $this->loadOrder($row);
        if (!$order) {
            return null;
        }

        $result = $this->client->getInvoice(Client::invoiceIdFromUid((string) $row['uid']), (int) $order->getStoreId());
        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            $this->logger->error(sprintf('Sync failed for order #%s: %s', $row['increment_id'], $result['error'] ?: 'unexpected response'));

            return null;
        }

        $invoice = $result['data']['invoice'];
        $this->apply($row, $invoice, $order);

        return $invoice;
    }

    public function apply(array $row, array $invoice, ?Order $order = null): void
    {
        $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
        $invoiceId = isset($invoice['id']) ? (string) $invoice['id'] : Client::invoiceIdFromUid((string) $row['uid']);

        if ($status === '') {
            return;
        }

        if (!empty($invoice['merchant_invoice_id']) && (string) $invoice['merchant_invoice_id'] !== (string) $row['increment_id']) {
            $this->logger->error(sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order #%s; skipped.', $invoiceId, $invoice['merchant_invoice_id'], $row['increment_id']));

            return;
        }

        $order = $order ?: $this->loadOrder($row);
        if (!$order) {
            return;
        }

        $isPaid = $this->isPaid($order);
        if ((string) $row['last_status'] === $status && ($status !== 'paid' || $isPaid)) {
            return;
        }

        $storeId = (int) $order->getStoreId();
        $waiting = $order->getState() === Order::STATE_PENDING_PAYMENT;

        if ($status === 'paid') {
            if (!$isPaid) {
                $mismatch = $this->amountMismatch($row, $invoice);
                if ($mismatch !== '') {
                    $this->logger->notice(sprintf('Order #%s: %s', $row['increment_id'], $mismatch));
                    $order->addCommentToStatusHistory($mismatch, false, false);
                    if ($this->config->mismatchAction($storeId) === Config::ACTION_HOLD && $order->canHold()) {
                        $order->hold();
                    }
                } else {
                    $this->registerPayment($order, $invoice, $invoiceId);
                }
            }
        } elseif (in_array($status, Client::EXPIRED_STATUSES, true)) {
            if ($waiting) {
                $order->addCommentToStatusHistory((string) __('77 Pay invoice %1 expired before it was paid.', $invoiceId), false, false);
                if ($this->config->expiredAction($storeId) === Config::ACTION_CANCEL && $order->canCancel()) {
                    $order->cancel();
                }
            }
        } elseif (in_array($status, Client::FAILED_STATUSES, true)) {
            if ($waiting) {
                $order->addCommentToStatusHistory((string) __('77 Pay invoice %1 failed with status "%2".', $invoiceId, $status), false, false);
                if ($this->config->failedAction($storeId) === Config::ACTION_CANCEL && $order->canCancel()) {
                    $order->cancel();
                }
            }
        } elseif (in_array($status, Client::PENDING_STATUSES, true) && $status !== 'created') {
            $order->addCommentToStatusHistory((string) __('77 Pay invoice %1 status changed to "%2".', $invoiceId, $status), false, false);
        }

        $order->getPayment()->setAdditionalInformation('pay77_status', $status);
        $this->orderRepository->save($order);
        $this->store->update((int) $row['entity_id'], ['last_status' => $status]);
    }

    private function registerPayment(Order $order, array $invoice, string $invoiceId): void
    {
        $received = trim(($invoice['amount'] ?? '') . ' ' . ($invoice['currency_code'] ?? ''));

        if ($order->canUnhold()) {
            $order->unhold();
        }

        if ($order->canInvoice()) {
            $magentoInvoice = $this->invoiceService->prepareInvoice($order);
            $magentoInvoice->setRequestedCaptureCase(Invoice::CAPTURE_OFFLINE);
            $magentoInvoice->setTransactionId($invoiceId);
            $magentoInvoice->register();
            $magentoInvoice->getOrder()->setIsInProcess(true);

            $this->transactionFactory->create()
                ->addObject($magentoInvoice)
                ->addObject($magentoInvoice->getOrder())
                ->save();
        }

        $order->getPayment()->setLastTransId($invoiceId);
        $order->setState(Order::STATE_PROCESSING)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING));
        $order->addCommentToStatusHistory((string) __('77 Pay invoice %1 paid: %2 received.', $invoiceId, $received), false, true);

        if (!$order->getEmailSent()) {
            $order->setCanSendNewEmailFlag(true);
            try {
                $this->orderSender->send($order);
            } catch (\Throwable $e) {
                $this->logger->error('Order email failed for #' . $order->getIncrementId() . ': ' . $e->getMessage());
            }
        }

        if (isset($magentoInvoice) && $magentoInvoice->getId()) {
            try {
                $this->invoiceSender->send($magentoInvoice);
            } catch (\Throwable $e) {
                $this->logger->error('Invoice email failed for #' . $order->getIncrementId() . ': ' . $e->getMessage());
            }
        }
    }

    private function isPaid(Order $order): bool
    {
        return (float) $order->getTotalPaid() > 0
            || in_array($order->getState(), [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED], true);
    }

    private function loadOrder(array $row): ?Order
    {
        try {
            $order = $this->orderRepository->get((int) $row['order_id']);
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('Order #%s could not be loaded: %s', $row['increment_id'], $e->getMessage()));

            return null;
        }

        return $order instanceof Order && $order->getId() ? $order : null;
    }

    private function amountMismatch(array $row, array $invoice): string
    {
        $expectedAmount = (float) $row['expected_amount'];
        $expectedCurrency = strtoupper((string) $row['expected_currency']);

        if ($expectedCurrency === '') {
            return '';
        }

        $fiatCurrency = strtoupper((string) ($invoice['fiat_currency_code'] ?? ''));

        if ($fiatCurrency === $expectedCurrency && isset($invoice['fiat_amount'])) {
            $actualAmount = (float) $invoice['fiat_amount'];
            $actualRaw = (string) $invoice['fiat_amount'];
            $actualCurrency = $fiatCurrency;
            $tolerance = 0.01;
        } else {
            if (!isset($invoice['amount'])) {
                return '';
            }
            $actualAmount = (float) $invoice['amount'];
            $actualRaw = (string) $invoice['amount'];
            $actualCurrency = strtoupper((string) ($invoice['currency_code'] ?? ''));
            $tolerance = 0.00000001;
        }

        if ($actualCurrency === $expectedCurrency && abs($actualAmount - $expectedAmount) <= $tolerance) {
            return '';
        }

        return sprintf(
            '77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.',
            number_format($expectedAmount, 2, '.', ''),
            $expectedCurrency,
            $actualRaw,
            $actualCurrency
        );
    }
}
