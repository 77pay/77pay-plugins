<?php
defined('WHMCS') or exit;
require_once ROOTDIR.'/includes/gatewayfunctions.php';
require_once ROOTDIR.'/includes/invoicefunctions.php';
require_once dirname(__DIR__).'/pay77.php';

// Read the primary, including after a lost local API response. Never rely on
// transaction ID alone or on the success flag from AddInvoicePayment.
function pay77_account($db,$r,$tx) {
    $q=$db->prepare('SELECT a.transid,a.gateway,a.invoiceid,a.userid,a.amountin,a.amountout,
        i.userid AS owner,i.status FROM tblaccounts a LEFT JOIN tblinvoices i ON i.id=a.invoiceid
        WHERE a.transid=? LIMIT 2');
    if (!$q->execute([$tx])) throw new RuntimeException('Transaction lookup failed');
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return null;
    $t=$rows[0];
    if (count($rows)!==1 || $t['transid']!==$tx || $t['gateway']!=='pay77'
        || (string)$t['invoiceid']!==(string)$r['bill'] || (int)$t['owner']<1
        || (int)$t['userid']!==(int)$t['owner'] || (float)$t['amountout']!=0
        || (float)$t['amountin']<=0 || Pay77Ledger::money($t['amountin'])!==$r['amount']) return false;
    if ($t['status']!=='Paid') throw new RuntimeException('Transaction found, awaiting invoice');
    return true;
}

function pay77_apply($r,$tx,$db) {
    $existing=pay77_account($db,$r,$tx);
    if ($existing!==null) return $existing;
    $id=$r['bill'];
    $a=localAPI('GetInvoice',['invoiceid'=>$id]);
    if (($a['result']??'')!=='success' || empty($a['userid'])) throw new RuntimeException('Invoice lookup failed');
    $c=localAPI('GetClientsDetails',['clientid'=>$a['userid'],'stats'=>false]);
    if (($c['result']??'')!=='success') throw new RuntimeException('Client lookup failed');
    if (($a['status']??'')!=='Unpaid' || ($a['paymentmethod']??'')!=='pay77'
        || ($c['currency_code']??$c['client']['currency_code']??'')!==$r['code']
        || Pay77Ledger::money($a['balance'])!==$r['amount']) return false;

    // Fail closed on a reconnected session or an unexpected transaction.
    if ($db->inTransaction() || WHMCS\Database\Capsule::connection()->getPdo()!==$db)
        throw new RuntimeException('Retry with primary connection');
    $existing=pay77_account($db,$r,$tx);
    if ($existing!==null) return $existing;
    localAPI('AddInvoicePayment',['invoiceid'=>$id,'transid'=>$tx,'gateway'=>'pay77','amount'=>$r['amount'],'fees'=>'0']);
    $posted=pay77_account($db,$r,$tx);
    logTransaction('77 Pay',['invoiceid'=>$id,'transaction'=>$tx],$posted===true?'success':'unconfirmed');
    if ($posted===null) throw new RuntimeException('Payment not recorded');
    return $posted;
}

function pay77_sync($scheduled){
    $p=getGatewayVariables('pay77');
    if(empty($p['type'])) return;
    $l=pay77_ledger($p);
    $apply='pay77_apply';
    if (!$scheduled) {
        require_once __DIR__.'/Connection.php';
        $l->onVerified=static function () use ($p) { Pay77Connection::record($p); };
        $l->dispatch110($_POST,$apply);
        return;
    }
    foreach ($l->pending() as $uid) {
        try {
            $l->sync($uid,$apply);
        } catch (Throwable $e) {
            logActivity('77 Pay: check the pending invoice and gateway log.');
        }
    }
}
