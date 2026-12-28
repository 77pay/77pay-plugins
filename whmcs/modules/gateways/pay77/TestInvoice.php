<?php
defined('WHMCS') or exit;

use WHMCS\Database\Capsule;
use WHMCS\User\Admin;

final class Pay77TestInvoice {
    private const SLOT='Pay77ProductionTestV1';

    private static function save($state) {
        Capsule::table('tblconfiguration')->updateOrInsert(['setting'=>self::SLOT],
            ['value'=>json_encode($state,JSON_THROW_ON_ERROR)]);
        if (self::load()!=$state) throw new RuntimeException('Cannot persist test state');
    }

    private static function load() {
        $raw=Capsule::table('tblconfiguration')->useWritePdo()->where('setting',self::SLOT)->value('value');
        if ($raw===null) return [];
        $state=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (empty($state['merchant']) || empty($state['step'])) throw new RuntimeException('Invalid test state');
        return $state;
    }

    public static function permitted() {
        $admin=Admin::find((int)($_SESSION['adminid']??0));
        if (!$admin || $admin->disabled) return false;
        foreach (['Configure Payment Gateways','Create Invoice','Manage Invoice','Add New Client'] as $permission) {
            if (!$admin->hasPermission($permission)) return false;
        }
        return true;
    }

    private static function invoice($state) {
        $invoice=Capsule::table('tblinvoices')->useWritePdo()->where('id',$state['invoice'])->first();
        $usd=Capsule::table('tblclients')->useWritePdo()->where('id',$state['client'])->value('currency');
        if (!$invoice || (int)$invoice->userid!==$state['client'] || (int)$usd!==$state['usd']
            || $invoice->paymentmethod!=='pay77' || Pay77Ledger::money($invoice->total)!=='1.00') {
            throw new RuntimeException('Test invoice changed');
        }
        return $invoice;
    }

    private static function view($state,$p) {
        $check=['message'=>'Check the existing test invoice in WHMCS and 77 Pay before retrying. No new invoice was requested.'];
        if (empty($state['invoice'])) return $check;
        $invoice=self::invoice($state);
        $label='Invoice #'.$state['invoice'].' · 1 USD';
        $row=pay77_ledger($p)->testRow($state['invoice']);
        if (!$row || $row['amount']!=='1.00' || $row['code']!=='USD') return $check;
        if ($invoice->status==='Paid' && $row['state']==='posted') return ['message'=>$label.' · Paid. The integration test is complete.','paid'=>true,'completed'=>(int)$state['invoice']];
        if ($row['state']==='posting') return ['message'=>$label.' · Payment received. Updating WHMCS. Do not pay again.'];
        if ($invoice->status!=='Unpaid' || $row['state']!=='pending' || (float)$invoice->credit!=0
            || Capsule::table('tblaccounts')->useWritePdo()->where('invoiceid',$state['invoice'])->exists()) return $check;
        if ((int)$row['created']+60*($state['minutes']??30)<=time()) return ['message'=>$label.' · Payment link expired. Check the invoice in WHMCS.'];
        if (!preg_match('~^https://pay[.]77[.]me/invoice/INV[a-zA-Z0-9_-]+$~D',$row['url'])) return $check;
        return ['message'=>$label,'url'=>$row['url']];
    }

    public static function run($p,$identity,$create,$previous=0) {
        $db=Capsule::connection()->getPdo();
        $lock='pay77:test:'.substr(hash('sha256',Capsule::connection()->getDatabaseName()),0,40);
        $q=$db->prepare('SELECT GET_LOCK(?,2)');
        if (!$q->execute([$lock]) || (int)$q->fetchColumn()!==1) {
            return ['message'=>'Another test is in progress. Refresh the page shortly.'];
        }
        $q->closeCursor();
        try {
            $s=self::load();
            if ($s) {
                if ($s['merchant']!==$identity) return ['message'=>'Settings changed. Review the previous production test before starting another.'];
                $view=self::view($s,$p);
                // Only a click from a page showing this exact completed invoice can start the next test.
                if (!$create || empty($view['paid']) || $previous!==$view['completed']) return $view;
            } elseif (!$create || $previous!==0) return [];
            if ($db->inTransaction()) throw new RuntimeException('Test requires autocommit');
            $usd=(int)Capsule::table('tblcurrencies')->where('code','USD')->value('id');
            if (!$usd) return ['message'=>'Enable USD in WHMCS to create a 1 USD test invoice.'];
            $ledger=pay77_ledger($p);
            $ready=localAPI('GetPaymentMethods',[]);
            if (($ready['result']??'')!=='success') return ['message'=>'WHMCS API unavailable. No invoice was created.'];
            // Persist each intent first. Do not repeat an ambiguous billing request.
            if (!$s) {
                $s=['merchant'=>$identity,'usd'=>$usd,'step'=>'client'];
                self::save($s);
                $client=localAPI('AddClient',[
                    'firstname'=>'77 Pay','lastname'=>'Integration Test',
                    'email'=>'pay77-'.bin2hex(random_bytes(12)).'@example.invalid',
                    'password2'=>bin2hex(random_bytes(24)).'!Z9','currency'=>$usd,
                    'skipvalidation'=>true,'noemail'=>true
                ]);
                if (($client['result']??'')!=='success' || empty($client['clientid'])) {
                    return ['message'=>'WHMCS could not confirm the test client. Check the client list before retrying.'];
                }
                $s['client']=(int)$client['clientid'];
            } else {
                if ($s['usd']!==$usd) throw new RuntimeException('Currency changed');
                $s['previous']=$s['invoice'];
                unset($s['invoice']);
            }
            $s['step']='invoice';
            self::save($s);
            $created=localAPI('CreateInvoice',['userid'=>$s['client'],'paymentmethod'=>'pay77',
                'sendinvoice'=>false,'autoapplycredit'=>false,'status'=>'Unpaid','date'=>date('Y-m-d'),
                'duedate'=>date('Y-m-d',strtotime('+1 day')),'itemdescription1'=>'77 Pay production integration test',
                'itemamount1'=>'1.00','itemtaxed1'=>false]);
            if (($created['result']??'')!=='success' || empty($created['invoiceid'])) throw new RuntimeException('Invoice not confirmed');
            $s['invoice']=(int)$created['invoiceid'];
            $s['step']='checkout';
            $s['minutes']=(int)($p['expirationTime']??30) ?: 30;
            self::save($s);
            $invoice=self::invoice($s);
            if ($invoice->status!=='Unpaid' || (float)$invoice->credit!=0) throw new RuntimeException('Unexpected balance');
            $ledger->checkout($s['invoice'],'1.00','USD');
            return self::view($s,$p);
        } finally {
            $q=$db->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$lock]);
            $q->closeCursor();
        }
    }
}
