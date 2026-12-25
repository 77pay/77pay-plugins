<?php
require_once 'modules/admin/models/PluginCallback.php';
require_once 'modules/billing/models/class.gateway.plugin.php';
require_once __DIR__.'/Ledger.php';
class PluginPay77Callback extends PluginCallback {
    private function unpaid77($id,$invoice){
        if(!defined('INVOICE_STATUS_UNPAID'))throw new RuntimeException('missing status constant');
        $record=$this->db->query('SELECT status,customerid FROM invoice WHERE id = ?', $id)->fetch();
        if(!$record || !isset($record[0],$record[1]))throw new RuntimeException('invoice lookup');
        if((string)$record[0] !== (string)INVOICE_STATUS_UNPAID)throw new RuntimeException('invoice not unpaid');
        if((int)$record[1]<1 || (string)$record[1] !== (string)$invoice->getUserID())throw new RuntimeException('owner mismatch');
        return true;
    }
    public function notify77($raw){
        return (new Ce77Ledger('clientexec'))->dispatch110([],function($row,$tx){
            $id=(int)$row['bill'];
            $i=new Invoice($id);
            if(!$this->unpaid77($id,$i) || (string)$i->getUserID()!==json_decode($row['meta'],true)['owner'] ||
                !Ce77Ledger::matches($row,$i->getBalanceDue(),strtoupper($i->getCurrency())))return false;
            $p=new Plugin($id,'pay77',$this->user);
            $p->m_TransactionID=$tx;
            $p->setAmount($row['amount']);
            $p->setAction('charge');
            $p->PaymentAccepted($row['amount'],'77 Pay '.$tx,$tx);
            return (float)(new Invoice($id))->getBalanceDue()===0.0;
        },$raw);
    }
    public function processCallback(){
        if(!parent::processCallback())return;
        if(isset($_GET['r']) && $_SERVER['REQUEST_METHOD']==='GET') {try{$this->notify77('');}catch(Throwable $e){} http_response_code(404);exit;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
        try{$this->notify77(file_get_contents('php://input'));http_response_code(200);echo 'OK';}
        catch(Throwable $e){$error=$e->getMessage();
            $reject=in_array($error,['Invoice identity mismatch','Amount or currency mismatch','Zero amount','Invalid amount','Malformed UID'],true);
            http_response_code($error==='Invalid signature'?403:($reject?422:503));echo 'Not processed';}
        exit;
    }
}
