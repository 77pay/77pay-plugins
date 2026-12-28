<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

class InvoiceManager
{
    private const MAX_RETURN_URL = 500;
    private const MAX_BUTTON_URL = 250;
    private const MAX_DESCRIPTION = 500;

    public function __construct(
        private readonly Config $config,
        private readonly Client $client,
        private readonly InvoiceStore $store,
        private readonly Logger $logger,
        private readonly OrderRepositoryInterface $orderRepository
    ) {
    }

    public function start(Order $order): string
    {
        $storeId = (int) $order->getStoreId();
        $expected = [
            'amount' => number_format((float) $order->getGrandTotal(), 2, '.', ''),
            'currency' => strtoupper((string) $order->getOrderCurrencyCode()),
        ];

        $row = $this->store->create((int) $order->getId(), (string) $order->getIncrementId(), $expected['amount'], $expected['currency']);
        $payload = $this->payload($order, $expected, $row['token']);
        $result = $this->client->createInvoice($payload, $storeId);

        if (!$result['ok']) {
            $this->logger->error(sprintf('Invoice creation failed for order #%s: %s', $order->getIncrementId(), $result['error']));
            $this->fail($order, (string) $result['error']);

            throw new LocalizedException(__('77 Pay could not create the invoice: %1', $result['error']));
        }

        $invoice = $result['data']['invoice'] ?? null;
        if (!is_array($invoice) || empty($invoice['id']) || empty($invoice['payment_url']) || !Client::isAbsoluteHttpUrl((string) $invoice['payment_url'])) {
            $this->logger->error(sprintf('Unexpected create response for order #%s', $order->getIncrementId()));
            $this->fail($order, 'Unexpected response from 77 Pay');

            throw new LocalizedException(__('Unexpected response from 77 Pay.'));
        }

        $uid = isset($invoice['uid']) ? (string) $invoice['uid'] : Client::uidFromInvoiceId((string) $invoice['id']);
        $status = isset($invoice['status']) ? (string) $invoice['status'] : 'created';
        $this->store->update((int) $row['entity_id'], [
            'uid' => $uid,
            'invoice_id' => (string) $invoice['id'],
            'pay77_quote' => InvoiceTerms::quote($payload, $invoice),
            'payment_url' => (string) $invoice['payment_url'],
            'last_status' => $status,
        ]);

        $payment = $order->getPayment();
        $payment->setAdditionalInformation('pay77_invoice_id', (string) $invoice['id']);
        $payment->setAdditionalInformation('pay77_status', $status);
        $payment->setAdditionalInformation('pay77_payment_url', (string) $invoice['payment_url']);
        $order->addCommentToStatusHistory(
            (string) __('77 Pay invoice %1 created for %2 %3.', $invoice['id'], $expected['amount'], $expected['currency']),
            false,
            false
        );
        $this->orderRepository->save($order);

        return (string) $invoice['payment_url'];
    }

    private function fail(Order $order, string $reason): void
    {
        $order->addCommentToStatusHistory((string) __('77 Pay invoice could not be created: %1', $reason), false, false);
        if ($order->canCancel()) {
            $order->cancel();
        }
        $this->orderRepository->save($order);
    }

    private function payload(Order $order, array $expected, string $token): array
    {
        $store = $order->getStore();
        $title = sprintf('Order %s at %s', $order->getIncrementId(), $store->getFrontendName());
        $description = $this->description($order);

        $query = ['order' => $order->getIncrementId(), 'token' => $token];
        $successUrl = $store->getUrl('pay77/result', ['_query' => $query, '_nosid' => true]);
        $failUrl = $store->getUrl('pay77/result', ['_query' => $query + ['result' => 'fail'], '_nosid' => true]);

        $payload = [
            'merchant_invoice_id' => (string) $order->getIncrementId(),
            'title' => ['en' => $title, 'ru' => $title],
            'description' => ['en' => $description, 'ru' => $description],
            'expiration_time' => $this->config->expirationTime($order->getStoreId()),
            'invoice_type' => 'fiat',
            'fiat_currency_code' => $expected['currency'],
            'fiat_amount' => $expected['amount'],
        ];

        if (strlen($successUrl) <= self::MAX_RETURN_URL) {
            $payload['return_success_url'] = $successUrl;
        }
        if (strlen($failUrl) <= self::MAX_RETURN_URL) {
            $payload['return_fail_url'] = $failUrl;
        }
        if (strlen($successUrl) <= self::MAX_BUTTON_URL) {
            $payload['paid_button_name'] = 'callback';
            $payload['paid_button_url'] = $successUrl;
        }

        $accepted = $this->config->acceptedCrypto($order->getStoreId());
        if ($accepted) {
            $payload['accepted_crypto'] = $accepted;
        }

        return InvoiceTerms::apply($payload, $this->config->invoiceSetting('fee_payer', $order->getStoreId()), $this->config->invoiceSetting('invoice_title', $order->getStoreId()), $this->config->invoiceSetting('invoice_description', $order->getStoreId()),
            $order->getIncrementId(), $store->getFrontendName(),
            $this->config->invoiceSetting('success_url', $order->getStoreId()), $this->config->invoiceSetting('fail_url', $order->getStoreId()));
    }

    private function description(Order $order): string
    {
        $lines = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $lines[] = (int) $item->getQtyOrdered() . ' x ' . $item->getName();
        }

        $description = implode(', ', $lines);

        return mb_strlen($description) > self::MAX_DESCRIPTION ? mb_substr($description, 0, self::MAX_DESCRIPTION - 3) . '...' : $description;
    }
}
