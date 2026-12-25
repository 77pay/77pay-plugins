<?php
defined('WHMCS') or exit;
if (!class_exists('Pay77Ledger',false)) require_once __DIR__.'/Pay77Ledger.php';
function pay77_MetaData(){return ['DisplayName'=>'77 Pay','APIVersion'=>'1.1'];}
function pay77_config(){
    return ['FriendlyName'=>['Type'=>'System','Value'=>'77 Pay'],
        'apiKey'=>['FriendlyName'=>'API key','Type'=>'password','Size'=>'50']];
}
function pay77_link($p){
    try {
        return (new Pay77Ledger('whmcs',$p['apiKey']))->button($p['invoiceid'],$p['amount'],$p['currency'],$p['returnurl']);
    } catch(Throwable $e){return '77 Pay unavailable. Please contact support.';}
}
