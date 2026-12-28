<?php
defined('WHMCS') or exit;
use WHMCS\Database\Capsule;

final class Pay77Connection {
    private const NAME = 'Pay77LastVerified';
    private static function identity($p) {
        return hash('sha256', json_encode([trim($p['apiKey']??''),trim(str_replace("\r",'',$p['publicKey']??'')),pay77_url()]));
    }
    public static function record($p) {
        Capsule::table('tblconfiguration')->updateOrInsert(['setting'=>self::NAME],
            ['value'=>self::identity($p).'|'.time()]);
    }
    private static function publicUrl($url) {
        if (!filter_var($url,FILTER_VALIDATE_URL)) return false;
        $parts=parse_url($url);
        $host=strtolower(trim($parts['host']??'','[].'));
        if (($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) return false;
        if (filter_var($host,FILTER_VALIDATE_IP)) {
            return (bool)filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE);
        }
        return strpos($host,'.')!==false && !preg_match('/\.(localhost|local|internal|test|invalid|example|home|lan|[0-9]+)$/D',$host);
    }
    private static function checkApi($key) {
        if ($key==='') return ['off','Enter your API key'];
        if (preg_match('/[[:cntrl:]]/',$key)) return ['bad','Remove line breaks from the key'];
        $c=curl_init('https://app.77.me/api/v1/invoices/public?limit=1');
        curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,
            CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-KEY: '.$key]]);
        $data=json_decode(curl_exec($c) ?: '',true);
        $code=curl_getinfo($c,CURLINFO_HTTP_CODE);
        if ($code===200 && is_array($data['invoices']??null)) return ['ok','Connected · read access'];
        if ($code===401 || $code===403) return ['bad',"Access denied (HTTP $code). Check the API key and merchant permissions."];
        if ($code===429) return ['off','Rate limited. Try again later.'];
        return ['bad',$code ? "Unexpected response (HTTP $code)" : 'Cannot reach 77 Pay. Try again later.'];
    }
    public static function panel($p) {
        $id=self::identity($p);
        $url=pay77_url();
        $available=self::publicUrl($url);
        $api=trim($p['apiKey']??'');
        $pem=trim($p['publicKey']??'');
        $key=['off','Enter the public key'];
        if ($pem!=='') {
            try {
                $rsa=openssl_pkey_get_public(Pay77Ledger::publicKey($pem));
                $key=['ok','Valid RSA format · '.openssl_pkey_get_details($rsa)['bits'].' bits'];
            } catch (Throwable $e) { $key=['bad','Invalid PEM. Copy both boundary lines and the key between them.']; }
        }
        $last=explode('|',(string)Capsule::table('tblconfiguration')->where('setting',self::NAME)->value('value'));
        $hook=$available ? ['off','Waiting for a signed notification'] : ['bad','Public HTTPS URL required'];
        if ($available && ($last[0]??'')===$id && !empty($last[1])) {
            $hook=['ok','Signature verified · '.gmdate('Y-m-d H:i',(int)$last[1]).' UTC'];
        }
        $cache=$_SESSION['pay77Check']??[];
        $nonce=$_SESSION['pay77TestNonce']??null;
        $previous=filter_var($_POST['pay77_previous']??0,FILTER_VALIDATE_INT);
        $ticket=is_string($nonce) ? hash_hmac('sha256',$id.'|'.$_SESSION['adminid'].'|'.$previous,$nonce) : '';
        $manual=($_SERVER['REQUEST_METHOD']??'')==='POST'
            && ($_POST['pay77_test']??'')==='production-usd'
            && $ticket!=='' && hash_equals($ticket,$_SERVER['HTTP_X_PAY77_CHECK']??'');
        if ($ticket==='') {
            $nonce=$_SESSION['pay77TestNonce']=bin2hex(random_bytes(32));

        }
        if ($manual || ($cache['id']??'')!==$id || time()-$cache['at']>=60) {
            $cache=['id'=>$id,'api'=>self::checkApi($api),'at'=>time()];
            $_SESSION['pay77Check']=$cache;
        }
        $rows=['API connection'=>$cache['api'],'Public key'=>$key,'Webhook'=>$hook];
        $test=[];
        try {
            require_once __DIR__.'/TestInvoice.php';
            if (!Pay77TestInvoice::permitted()) {
                $test=['message'=>'Only administrators with gateway, client creation and invoice permissions can run the production test.'];
            } elseif ($cache['api'][0]==='ok' && $key[0]==='ok' && $available) {
                $test=Pay77TestInvoice::run($p,$id,$manual,$previous);
            } elseif ($manual) {
                $test=['message'=>'Check the API key, public key and HTTPS webhook URL before creating a test invoice.'];
            }
        } catch (Throwable $e) {
            $test=['message'=>'Test invoice unavailable. Check WHMCS and 77 Pay before retrying. Do not pay twice.'];
        }
        $previous=(int)($test['completed']??0);
        $ticket=hash_hmac('sha256',$id.'|'.$_SESSION['adminid'].'|'.$previous,$nonce);
        ob_start();
        require __DIR__.'/panel.php';
        return ob_get_clean();
    }
}
