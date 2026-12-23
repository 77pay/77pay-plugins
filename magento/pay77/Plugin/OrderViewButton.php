<?php

declare(strict_types=1);

namespace Pay77\Payment\Plugin;

use Magento\Framework\AuthorizationInterface;
use Magento\Sales\Block\Adminhtml\Order\View;
use Pay77\Payment\Model\Config;

class OrderViewButton
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function beforeSetLayout(View $subject): void
    {
        $order = $subject->getOrder();
        if (!$order || !$order->getPayment() || $order->getPayment()->getMethod() !== Config::CODE) {
            return;
        }
        if (!$this->authorization->isAllowed('Pay77_Payment::sync')) {
            return;
        }

        $url = $subject->getUrl('pay77/order/sync', ['order_id' => $order->getId()]);
        $subject->addButton('pay77_sync', [
            'label' => __('Re-check 77 Pay invoice'),
            'class' => 'pay77-sync',
            'onclick' => 'setLocation(\'' . $url . '\')',
        ]);
    }
}
