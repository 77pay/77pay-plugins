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

    public function sync(array $row, bool $verifiedWebhook = false): ?array
    {
        $guard110=Wait110::guard($row['uid']);
        $row=$this->store->byUid($row['uid']); if (!$row) return null;

        if ((string) $row['uid'] === '') {
            return null;
        }

        $order = $this->loadOrder($row);
        if (!$order) {
            return null;
        }

        $status110=(string)($row['last_status']??'');
        if (!Wait110::begin($row['uid'], $status110, 'install', $verifiedWebhook)) {
            return $verifiedWebhook || $status110 === '' ? null : ['status' => $status110];
        }
        try {

        $result = $this->client->getInvoice(Client::invoiceIdFromUid((string) $row['uid']), (int) $order->getStoreId());

        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            $this->logger->error(sprintf('Sync failed for order #%s: %s', $row['increment_id'], $result['error'] ?: 'unexpected response'));

            return null;
        }

        $invoice = $result['data']['invoice'];
        if (($invoice['id'] ?? '') !== Client::invoiceIdFromUid($row['uid']) ||
            ($invoice['uid'] ?? '') !== $row['uid'] ||
            (string)($invoice['merchant_invoice_id'] ?? '') !== (string)$row['increment_id']) {
            throw new \RuntimeException('77 Pay invoice identity mismatch');
        }

        $this->apply($row, $invoice, $order);

        Wait110::finish($invoice['status']??null);
        return $invoice;
        } finally { Wait110::finish(); }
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
                $mismatch = strtoupper((string) $order->getOrderCurrencyCode()) !== $row['expected_currency']
                    || abs((float) $order->getGrandTotal() - (float) $row['expected_amount']) > 0.00001
                    ? 'Order total or currency changed. Review manually.'
                    : $this->amountMismatch($row, $invoice);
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
        $status = $this->config->paidStatus($order->getStoreId());
        $available = $order->getConfig()->getStateStatuses(Order::STATE_PROCESSING);
        if (!isset($available[$status])) {
            $status = $order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING);
        }
        $order->setState(Order::STATE_PROCESSING)->setStatus($status);
        $order->addCommentToStatusHistory((string) __('77 Pay invoice %1 paid: %2 received.', $invoiceId, $received), false, true);

        if ($order->getPayment()->getAdditionalInformation('pay77_test')) {
            return;
        }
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

    public function loadOrder(array $row): ?Order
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
        $quote = $row['pay77_quote'] ?? '';
        if ($quote !== '' || ($invoice['who_covers_fee'] ?? '') === 'user') {
            return InvoiceTerms::matches($quote, $invoice, $row['expected_amount'], $row['expected_currency'])
                ? '' : '77 Pay fee or total mismatch. Review the payment manually.';
        }
        $expectedAmount = $row['expected_amount'] ?? null;
        $expectedCurrency = $row['expected_currency'] ?? null;
        $fiat = $invoice['fiat_currency_code'] ?? null;
        $useFiat = is_string($fiat) && is_string($expectedCurrency)
            && strtoupper($fiat) === strtoupper($expectedCurrency);
        $actualRaw = $invoice[$useFiat ? 'fiat_amount' : 'amount'] ?? null;
        $actualCurrency = $useFiat ? $fiat : ($invoice['currency_code'] ?? null);

        // Compare decimal values without allowing a whole cent or atomic unit of drift.
        $decimal = static function ($value) {
            if (is_float($value) && is_finite($value) && $value > 0) {
                $value = strpos((string) $value, 'E') === false ? (string) $value : rtrim(rtrim(number_format($value, 18, '.', ''), '0'), '.');
            }
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+(?:[.][0-9]+)?$/D', (string) $value)) {
                return null;
            }
            $parts = explode('.', (string) $value, 2);
            $digits = ltrim($parts[0], '0') . '.' . rtrim($parts[1] ?? '', '0');
            return $digits === '.' ? null : $digits;
        };
        $expected = $decimal($expectedAmount);
        $actual = $decimal($actualRaw);
        if ($expected === null || $actual === null || !is_string($expectedCurrency)
            || trim($expectedCurrency) === '' || !is_string($actualCurrency)) {
            return 'Missing or invalid amount or currency. Review payment manually.';
        }
        if (strtoupper($expectedCurrency) === strtoupper($actualCurrency) && $actual === $expected) {
            return '';
        }

        return sprintf(
            '77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.',
            (string) $expectedAmount,
            $expectedCurrency,
            $actualRaw,
            $actualCurrency
        );
    }
}
