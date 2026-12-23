<?php

declare(strict_types=1);

namespace Pay77\Payment\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Pay77\Payment\Model\InvoiceStore;
use Pay77\Payment\Model\OrderSync;

class Sync extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Pay77_Payment::sync';

    public function __construct(
        Context $context,
        private readonly InvoiceStore $store,
        private readonly OrderSync $orderSync
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $redirect = $this->resultRedirectFactory->create()->setPath('sales/order/view', ['order_id' => $orderId]);
        $row = $this->store->byOrder($orderId);

        if (!$row) {
            $this->messageManager->addErrorMessage((string) __('This order has no 77 Pay invoice.'));

            return $redirect;
        }

        try {
            $invoice = $this->orderSync->sync($row);
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage((string) __('77 Pay re-check failed: %1', $e->getMessage()));

            return $redirect;
        }

        if ($invoice === null) {
            $this->messageManager->addErrorMessage((string) __('77 Pay did not return the invoice. See var/log/pay77.log.'));
        } else {
            $this->messageManager->addSuccessMessage((string) __('77 Pay invoice %1 status: %2.', $invoice['id'] ?? '', $invoice['status'] ?? ''));
        }

        return $redirect;
    }
}
