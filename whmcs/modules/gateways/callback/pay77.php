<?php
require_once dirname(__DIR__,3).'/init.php';
require_once ROOTDIR.'/includes/gatewayfunctions.php';
require_once ROOTDIR.'/includes/invoicefunctions.php';
if (!class_exists('Pay77Ledger',false)) require_once dirname(__DIR__).'/Pay77Ledger.php';
$p=getGatewayVariables('pay77');
if(empty($p['type'])) exit;
try {
    $l=new Pay77Ledger('whmcs',$p['apiKey']);
    $apply=function($r,$tx){
        $id=$r['bill'];
        $a=localAPI('GetInvoice',['invoiceid'=>$id]);
        $c=localAPI('GetClientsDetails',['clientid'=>$a['userid']??0,'stats'=>false]);
        if(($a['status']??'')!=='Unpaid'||($a['paymentmethod']??'')!=='pay77'||
            ($c['currency_code']??$c['client']['currency_code']??'')!==$r['code']||
            Pay77Ledger::money($a['balance'])!==$r['amount']) return false;
        $result=localAPI('AddInvoicePayment',['invoiceid'=>$id,'transid'=>$tx,'gateway'=>'pay77','amount'=>$r['amount'],'fees'=>'0']);
        logTransaction('77 Pay',['invoiceid'=>$id,'transaction'=>$tx],$result['result']??'error');
        return ($result['result']??'')==='success';
    };
    if(PHP_SAPI==='cli'){
        foreach($l->pending() as $uid) {
            try{$l->sync($uid,$apply);}catch(Throwable $e){fwrite(STDERR,"Check INV$uid\n");}
        }
    } else $l->dispatch110($_POST,$apply);
    echo 'OK';
} catch(Throwable $e){http_response_code($e->getMessage()==='Invalid signature'?403:503);echo 'Reconciliation required';if(PHP_SAPI==='cli')exit(1);}
