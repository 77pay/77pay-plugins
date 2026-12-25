<?php
require_once __DIR__.'/Ledger.php';
class Pay77_Gateway_Model_Method extends Mage_Payment_Model_Method_Abstract
{
    protected $_code='pay77';
    protected $_isGateway=true;
    protected $_isInitializeNeeded=true;
    protected $_canUseInternal=false;
    protected $_canUseForMultishipping=false;
    public function initialize($paymentAction,$stateObject){
        $stateObject->setState('pending_payment')->setStatus('pending_payment')->setIsNotified(false);
        return $this;
    }
    public function getOrderPlaceRedirectUrl(){
        return Mage::getUrl('pay77/index/start',['_secure'=>true]);
    }
    private function eligible($order){
        return $order && $order->getId() && $order->getState()==='pending_payment'
            && $order->getPayment()->getMethod()==='pay77'
            && $order->getBaseCurrencyCode()===$order->getOrderCurrencyCode()
            && Mage77Ledger::money($order->getBaseTotalDue())===Mage77Ledger::money($order->getGrandTotal())
            && $order->canInvoice();
    }
    public function start77($order){
        if(!$this->eligible($order))throw new RuntimeException('Invalid payment state');
        return (new Mage77Ledger('mage1'))->checkout($order->getId(),$order->getGrandTotal(),$order->getOrderCurrencyCode(),
            Mage::getUrl('checkout/onepage/success',['_secure'=>true,'_nosid'=>true]),['increment'=>$order->getIncrementId()]);
    }
    public function notify77($raw){
        return (new Mage77Ledger('mage1'))->dispatch110([],function($row,$tx){
            $order=Mage::getModel('sales/order')->load((int)$row['bill']);
            if(!$this->eligible($order) || $order->getIncrementId()!==json_decode($row['meta'],true)['increment']
                || !Mage77Ledger::matches($row,$order->getGrandTotal(),$order->getOrderCurrencyCode()))return false;
            $p=$order->getPayment();
            $p->setTransactionId($tx)->setCurrencyCode($row['code'])->setIsTransactionClosed(true);
            $p->registerCaptureNotification($row['amount']);
            if(!$p->getCreatedInvoice())return false;
            $order->save();
            return (bool)$p->getCreatedInvoice()->getId();
        },$raw);
    }
}
