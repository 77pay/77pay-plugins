<?php

declare(strict_types=1);

namespace Pay77\Payment\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;

class Initialize implements CommandInterface
{
    public function execute(array $commandSubject)
    {
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();
        $stateObject = SubjectReader::readStateObject($commandSubject);
        $order = $payment->getOrder();

        $order->setCanSendNewEmailFlag(false);
        $stateObject->setData('state', Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('status', $order->getConfig()->getStateDefaultStatus(Order::STATE_PENDING_PAYMENT));
        $stateObject->setData('is_notified', false);

        return null;
    }
}
