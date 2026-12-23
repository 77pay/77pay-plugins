<?php

declare(strict_types=1);

namespace Pay77\Payment\Controller\Redirect;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Pay77\Payment\Model\Config;
use Pay77\Payment\Model\InvoiceManager;
use Pay77\Payment\Model\Logger;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RedirectFactory $redirectFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly InvoiceManager $invoiceManager,
        private readonly ManagerInterface $messageManager,
        private readonly Logger $logger
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();

        if (!$order || !$order->getId() || !$order->getPayment() || $order->getPayment()->getMethod() !== Config::CODE) {
            return $redirect->setPath('checkout/cart');
        }

        try {
            return $redirect->setUrl($this->invoiceManager->start($order));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->error('Redirect failed for order #' . $order->getIncrementId() . ': ' . $e->getMessage());
            $this->messageManager->addErrorMessage((string) __('The payment could not be started. Please try again.'));
        }

        $this->checkoutSession->restoreQuote();

        return $redirect->setPath('checkout/cart');
    }
}
