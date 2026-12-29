<?php

declare(strict_types=1);

namespace Pay77\Payment\Controller\Result;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Escaper;
use Pay77\Payment\Model\Wait110;
use Magento\Framework\Message\ManagerInterface;
use Pay77\Payment\Model\Client;
use Pay77\Payment\Model\InvoiceStore;
use Pay77\Payment\Model\Logger;
use Pay77\Payment\Model\OrderSync;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly InvoiceStore $store,
        private readonly OrderSync $orderSync,
        private readonly ManagerInterface $messageManager,
        private readonly RawFactory $rawFactory,
        private readonly Escaper $escaper,
        private readonly Logger $logger
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $incrementId = (string) $this->request->getParam('order');
        $token = (string) $this->request->getParam('token');
        $row = $this->store->byToken($incrementId, $token);

        if (!$row) {
            return $redirect->setPath('/');
        }

        $poll = $this->request->getMethod() === 'GET'
            && $this->request->getParam('result') !== 'fail'
            && Wait110::claim($row['uid'], time());
        try {
            $invoice = $this->orderSync->sync($row);
        } catch (\Throwable $e) {
            $this->logger->error('Return sync failed for order #' . $incrementId . ': ' . $e->getMessage());
            $invoice = null;
        }

        $status = is_array($invoice) && isset($invoice['status']) ? (string) $invoice['status'] : (string) $row['last_status'];
        if ($poll && Wait110::$delay > 0 && in_array($status, [
            'created', 'trade_initiated', 'searching_transaction',
            'awaiting_confirmation', 'awaiting_crypto_currency', 'pending'
        ], true)) {
            $message = $this->escaper->escapeHtml((string) __('Checking payment. Please do not pay again.'));
            return $this->rawFactory->create()
                ->setHeader('Cache-Control', 'private, no-store', true)
                ->setHeader('Referrer-Policy', 'no-referrer', true)
                ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
                ->setContents(
                    '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                    . '<meta http-equiv="refresh" content="' . (int) Wait110::$delay . '"><title>77 Pay</title>'
                    . '<main><strong>77 Pay</strong><p role="status">' . $message . '</p></main>'
                );
        }

        $ownsOrder = (string) $this->checkoutSession->getLastRealOrder()->getIncrementId() === $incrementId;

        if ($status === 'paid') {
            if ($ownsOrder && $this->checkoutSession->getLastSuccessQuoteId()) {
                return $redirect->setPath('checkout/onepage/success');
            }
            $this->messageManager->addSuccessMessage((string) __('Payment for order %1 received. Thank you!', $incrementId));

            return $redirect->setPath('/');
        }

        $failed = $this->request->getParam('result') === 'fail'
            || in_array($status, Client::FAILED_STATUSES, true)
            || in_array($status, Client::EXPIRED_STATUSES, true);

        if ($failed) {
            if ($ownsOrder) {
                $this->checkoutSession->restoreQuote();
            }
            $this->messageManager->addErrorMessage((string) __('The 77 Pay payment for order %1 was not completed. You can place the order again.', $incrementId));

            return $redirect->setPath('checkout/cart');
        }

        $this->messageManager->addNoticeMessage((string) __('Your payment is being confirmed. Order %1 will be updated as soon as 77 Pay confirms it.', $incrementId));
        if ($ownsOrder && $this->checkoutSession->getLastSuccessQuoteId()) {
            return $redirect->setPath('checkout/onepage/success');
        }

        return $redirect->setPath('/');
    }
}
