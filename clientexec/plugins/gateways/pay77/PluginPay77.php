<?php
require_once 'modules/billing/models/class.gateway.plugin.php';
require_once __DIR__.'/Ledger.php';
class PluginPay77 extends GatewayPlugin {
    private function unpaid77($id,$invoice){
        if(!defined('INVOICE_STATUS_UNPAID'))throw new RuntimeException('missing status constant');
        $record=$this->db->query('SELECT status,customerid FROM invoice WHERE id = ?', $id)->fetch();
        if(!$record || !isset($record[0],$record[1]))throw new RuntimeException('invoice lookup');
        if((string)$record[0] !== (string)INVOICE_STATUS_UNPAID)throw new RuntimeException('invoice not unpaid');
        if((int)$record[1]<1 || (string)$record[1] !== (string)$invoice->getUserID())throw new RuntimeException('owner mismatch');
        return true;
    }
    public function getVariables(){
        $a=[];
        foreach(['Plugin Name'=>'77 Pay','Signup Name'=>'77 Pay','Dummy Plugin'=>'0','Auto Payment'=>'0','Form'=>'0','Invoice After Signup'=>'1'] as $name=>$value){
            $a[lang($name)]=['type'=>$name==='Signup Name'?'text':'hidden','description'=>'77 Pay','value'=>$value];
        }
        return $a;
    }
    public function checkout77($params){
        $id=(int)$params['invoiceNumber'];
        $i=new Invoice($id);
        $due=$i->getBalanceDue();
        $expected=$params['invoiceRawAmount']??$params['invoiceTotal']??null;
        if(!$this->unpaid77($id,$i) || Ce77Ledger::money($due)!==Ce77Ledger::money($expected))throw new RuntimeException('Check invoice balance');
        return (new Ce77Ledger('clientexec'))->checkout($id,$due,strtoupper($i->getCurrency()),'',['owner'=>(string)$i->getUserID()]);
    }
    public function singlepayment($params,$test=false){
        if($test)return '';
        $url=$this->checkout77($params);
        echo '<a rel="noreferrer" href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">Continue to 77 Pay</a>';
        exit;
    }
    public function credit($params){return 'Refunds are not supported';}
}
