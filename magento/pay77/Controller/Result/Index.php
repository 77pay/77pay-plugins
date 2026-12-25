<?php

declare(strict_types=1);

namespace Pay77\Payment\Controller\Result;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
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

        require_once __DIR__ . '/../../Model/Wait110.php';
        $tick110=isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']==='GET' && !($this->request->getParam('result') === 'fail') && \Pay77Wait110_Magento::claim($row['uid'],time());
        try {
            $invoice = $this->orderSync->sync($row);
        } catch (\Throwable $e) {
            $this->logger->error('Return sync failed for order #' . $incrementId . ': ' . $e->getMessage());
            $invoice = null;
        }

        $status = is_array($invoice) && isset($invoice['status']) ? (string) $invoice['status'] : (string) $row['last_status'];
        if ($tick110) \Pay77Wait110_Magento::wait($status);
        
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
