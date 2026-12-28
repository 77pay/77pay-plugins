<?php
defined('WHMCS') or exit;
use WHMCS\Database\Capsule;
final class Pay77Legacy {
    public static function random($length) {
        if (function_exists('random_bytes')) return random_bytes($length);
        $bytes = openssl_random_pseudo_bytes($length, $strong);
        if (!$strong || !is_string($bytes) || strlen($bytes)!==$length) throw new RuntimeException('Random source unavailable');
        return $bytes;
    }

    public static function encode($state) {
        $json = json_encode($state);
        if ($json===false) throw new RuntimeException('Cannot encode test state');
        return $json;
    }

    public static function setting($name) {
        return Capsule::table('tblconfiguration')->where('setting',$name)->pluck('value');
    }

    public static function store($where, $data) {
        $db=Capsule::connection()->getPdo();
        $lock='pay77:config:'.sha1($where['setting']);
        $q=$db->prepare('SELECT GET_LOCK(?,5)');
        if (!$q->execute([$lock]) || (int)$q->fetchColumn()!==1) throw new RuntimeException('Cannot lock gateway state');
        $q->closeCursor();
        try {
            $q=$db->prepare('SELECT 1 FROM tblconfiguration WHERE setting=? LIMIT 1');
            if (!$q->execute([$where['setting']])) throw new RuntimeException('Cannot check gateway state');
            $exists=$q->fetchColumn();
            $q->closeCursor();
            $q=$db->prepare($exists ? 'UPDATE tblconfiguration SET value=? WHERE setting=?' :
                'INSERT INTO tblconfiguration (value,setting) VALUES (?,?)');
            if (!$q->execute([$data['value'],$where['setting']])) throw new RuntimeException('Cannot save gateway state');
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }

    public static function api($command,$data) {
        // WHMCS 6 requires an administrator for local API calls.
        $admins=Capsule::table('tbladmins')->where('disabled',0);
        if (in_array($command,['AddClient','CreateInvoice','GetPaymentMethods'],true)) {
            if (empty($_SESSION['adminid']) || !Pay77TestInvoice::permitted()) throw new RuntimeException('Test permission denied');
            $admins->where('id',(int)$_SESSION['adminid']);
        } else {
            if (!in_array($command,['GetInvoice','GetClientsDetails','AddInvoicePayment'],true)) throw new RuntimeException('Unsupported operation');
            $admins->where('roleid',1);
        }
        $name=$admins->orderBy('id')->pluck('username');
        if (!$name) throw new RuntimeException('No active administrator for WHMCS local API');
        return localAPI($command,$data,$name);
    }
}
