<?php
declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\Order\AddressFactory;
use Magento\Sales\Model\Order\ItemFactory;
use Magento\Sales\Model\Order\PaymentFactory;
use Magento\SalesSequence\Model\Manager;

class TestOrder
{
    public function __construct(
        private readonly OrderFactory $orders,
        private readonly ItemFactory $items,
        private readonly AddressFactory $addresses,
        private readonly PaymentFactory $payments,
        private readonly Manager $sequences,
        private readonly OrderRepositoryInterface $repository
    ) {
    }

    public function create(int $id): Order
    {
        $order = $this->orders->create();
        $order->setStoreId($id);
        $order->setIncrementId($this->sequences->getSequence('order', $id)->getNextValue());
        $order->setState(Order::STATE_PENDING_PAYMENT)->setStatus('pending_payment');
        $order->setIsVirtual(true)->setCustomerIsGuest(true)->setCustomerEmail('test@example.invalid')
            ->setCustomerFirstname('77 Pay')->setCustomerLastname('Test')->setCanSendNewEmailFlag(false);
        $order->setBillingAddress($this->addresses->create()->addData([
            'address_type' => 'billing', 'firstname' => '77 Pay', 'lastname' => 'Test',
            'email' => 'test@example.invalid', 'country_id' => 'US', 'street' => 'Integration test',
            'city' => 'Test', 'postcode' => '00000', 'telephone' => '0000000000'
        ]));
        $item = $this->items->create()->addData([
            'store_id' => $id, 'sku' => 'pay77-connection-test', 'product_type' => 'virtual',
            'name' => '77 Pay integration test', 'is_virtual' => 1, 'qty_ordered' => 1
        ]);
        foreach (['', 'base_'] as $prefix) {
            foreach (['price', 'original_price', 'price_incl_tax', 'row_total', 'row_total_incl_tax'] as $field) {
                $item->setData($prefix . $field, 1);
            }
            foreach (['subtotal', 'subtotal_incl_tax', 'grand_total', 'total_due'] as $field) {
                $order->setData($prefix . $field, 1);
            }
        }
        $order->addItem($item)->setTotalQtyOrdered(1)->setTotalItemCount(1);
        $order->setOrderCurrencyCode('USD')->setBaseCurrencyCode('USD')->setStoreCurrencyCode('USD')
            ->setGlobalCurrencyCode('USD')->setBaseToOrderRate(1)->setBaseToGlobalRate(1);
        $payment = $this->payments->create()->setMethod(Config::CODE);
        $payment->setAdditionalInformation('pay77_test', true);
        $order->setPayment($payment);
        $this->repository->save($order);
        return $order;
    }
}
