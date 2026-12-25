<?php
class Pay77_Gateway_IndexController extends Mage_Core_Controller_Front_Action
{
    public function startAction(){
        try{
            $number=Mage::getSingleton('checkout/session')->getLastRealOrderId();
            if(!$number)throw new RuntimeException('No checkout session');
            $order=Mage::getModel('sales/order')->loadByIncrementId($number);
            $this->getResponse()->setRedirect(Mage::getModel('pay77/method')->start77($order),303);
        }catch(Throwable $e){$this->getResponse()->setHttpResponseCode(409)->setBody('Payment unavailable');}
    }
    public function notifyAction(){
        if(isset($_GET['r']) && ($_SERVER['REQUEST_METHOD']??'')==='GET'){
            try{Mage::getModel('pay77/method')->notify77('');}catch(Throwable $e){}
            $this->getResponse()->setHttpResponseCode(404);return;
        }
        if(!$this->getRequest()->isPost()){$this->getResponse()->setHttpResponseCode(405);return;}
        try{
            Mage::getModel('pay77/method')->notify77(file_get_contents('php://input'));
            $this->getResponse()->setHttpResponseCode(200)->setBody('OK');
        }catch(Throwable $e){$this->getResponse()->setHttpResponseCode($e->getMessage()==='Invalid signature'?403:503)->setBody('Not processed');}
    }
}
