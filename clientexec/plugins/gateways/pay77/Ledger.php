<?php
final class Ce77Ledger {

    private $db, $key, $base;
    private $fast110 = false;
    private function initFast110($app) {
        $url=getenv('PAY77_FAST_URL');
        if (!$url) return;
        if (strlen($url)>180 || !preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?/[a-zA-Z0-9_./-]+$~D',$url))
            throw new RuntimeException('Invalid PAY77_FAST_URL');
        $this->db->exec("CREATE TABLE IF NOT EXISTS return110(uid TEXT PRIMARY KEY, digest TEXT UNIQUE, destination TEXT, expires INTEGER, started INTEGER DEFAULT 0, last INTEGER DEFAULT 0, calls INTEGER DEFAULT 0)");
        $this->db->exec("CREATE TABLE IF NOT EXISTS jobs110(uid TEXT PRIMARY KEY,digest TEXT,expires INTEGER)");
        $this->fast110=$url;
    }
    // A return request may trigger an authenticated GET only. Never read a payment status from it.
    function dispatch110($post,callable $apply,$raw=null) {
        $raw=$raw??file_get_contents('php://input');
        if ($this->fast110 && isset($_GET['r']) && ($_SERVER['REQUEST_METHOD']??'')==='GET') {
            $token=$_GET['r'];
            if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) throw new RuntimeException('Invalid return');
            $uid=$this->sql('SELECT uid FROM return110 WHERE digest=? AND expires>?',hash('sha256',$token),time())->fetchColumn();
            if (!$uid) throw new RuntimeException('Inactive return');
            try { $this->sync($uid,$apply); }
            catch (Throwable $e) { error_log('77 Pay return check deferred'); }
            $state=$this->sql('SELECT state FROM bills WHERE uid=?',$uid)->fetchColumn();
            header('Cache-Control: no-store');
            header('Referrer-Policy: no-referrer');
            header('Content-Type: text/html; charset=utf-8');
            $message=['posted'=>'Payment confirmed.','pending'=>'Checking payment. Please do not pay again.',
                'closed'=>'Invoice closed. Contact the merchant if you sent funds.'][$state]??'Contact the merchant for confirmation.';
            $refresh=$state==='pending' ? '<meta http-equiv="refresh" content="'.max(5,Pay77Wait110_clientexec::$delay).'">' : '';
            echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'.$refresh.'<title>77 Pay</title><main style="max-width:38rem;margin:12vh auto;padding:1rem;font:1.2rem system-ui"><h1>77 Pay</h1><p>'.$message.'</p></main>';
            exit;
        }
        $params=$_GET;
        if (PHP_SAPI==='cli' && getenv('GATEWAY_INTERFACE')) parse_str((string)getenv('QUERY_STRING'),$params);
        if (!$this->fast110 || ($params['pay77_poll']??'')!=='1') return $this->receive($post,$apply,$raw);
        $v=json_decode($raw,true);
        $u=$v['uid']??null;$t=$v['return110']??null;
        if (($_SERVER['REQUEST_METHOD']??getenv('REQUEST_METHOD'))!=='POST' || !is_string($u) || !is_string($t) ||
            !preg_match('/^[a-f0-9]{64}$/D',$t) || count($v)!==2) throw new RuntimeException('Invalid return');
        $digest=hash('sha256',$t);
        if(!$this->sql("DELETE FROM jobs110 WHERE uid=? AND digest=? AND expires>?", $u,$digest,time())->rowCount()) throw new RuntimeException('Inactive return');
        return $this->sync($u,$apply);
    }
    function __construct($app, $key = '') {
        $path = getenv('PAY77_DIR');
        $this->key = trim($key ?: getenv('PAY77_KEY'));
        $this->base = 'https://app.77.me/api';
        if (!$this->key || preg_match('/[\r\n]/',$this->key) || !$path || $path[0]!=='/' ||
            !is_dir($path) || !is_writable($path) || !is_readable(getenv('PAY77_PEM')?:'/dev/null/missing'))
            throw new RuntimeException('Check 77 Pay configuration');
        $this->db = new PDO("sqlite:$path/$app.sqlite",null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec("PRAGMA busy_timeout=20000");
        $this->db->exec("CREATE TABLE IF NOT EXISTS bills(uid TEXT PRIMARY KEY, ref TEXT UNIQUE, bill TEXT, amount TEXT, code TEXT, url TEXT, state TEXT, created INTEGER, meta TEXT)");
        $this->initFast110($app);
    }
    private function sql($q,...$args) {
        $s=$this->db->prepare($q);
        $s->execute($args);
        return $s;
    }
    private static function encode77($v){
        $json=json_encode($v);
        if($json===false)throw new RuntimeException('JSON encoding failed');
        return $json;
    }
    private function request($id='', $payload=null) {
        $c=curl_init($this->base.'/v1/invoices/public'.$id);
        curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>14,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-KEY: '.$this->key]]);
        if ($payload) curl_setopt($c,CURLOPT_POSTFIELDS,self::encode77(['invoice'=>$payload]));
        curl_setopt($c,CURLOPT_HEADERFUNCTION,[Pay77Wait110_clientexec::class,'headerLine']);
        $r=json_decode(curl_exec($c) ?: '',true);
        Pay77Wait110_clientexec::http(curl_getinfo($c,CURLINFO_HTTP_CODE));
        if (!in_array(curl_getinfo($c,CURLINFO_HTTP_CODE),[200,201],true) || empty($r['invoice'])) throw new RuntimeException('77 Pay API unavailable');
        return $r['invoice'];
    }
    static function money($v) {
        if (!preg_match('/^([0-9]{1,14})(?:\.([0-9]{1,8}))?$/D',(string)$v,$m)) throw new RuntimeException('Invalid amount');
        $n=(ltrim($m[1],'0')?:'0').'.'.str_pad(rtrim($m[2]??'','0'),2,'0');
        if ($n==='0.00') throw new RuntimeException('Zero amount');
        return $n;
    }
    static function matches($row,$amount,$currency) {
        return $row['amount']===self::money($amount) && $row['code']===$currency;
    }
    function checkout($bill,$amount,$code,$return='', $meta=[]) {
        $amount=self::money($amount);
        $bill=(string)$bill;
        if(!preg_match('/^[1-9]\d*$/D',$bill)||!preg_match('/^[A-Z]{3}$/D',$code)) throw new RuntimeException('Invalid invoice');
        $meta=self::encode77($meta);
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $r=$this->sql("SELECT * FROM bills WHERE bill=? AND state!='closed' LIMIT 1",$bill)->fetch();
            if($r) {
                if($r['state']!=='pending'||$r['amount']!==$amount||$r['code']!==$code||$r['meta']!==$meta)
                    throw new RuntimeException('Check existing payment');
                return $r['url'];
            }
            $ref=$bill.'-'.bin2hex(random_bytes(6));
            $t=['en'=>"Invoice #$bill",'ru'=>"Счёт №$bill"];
            $p=['merchant_invoice_id'=>$ref,'invoice_type'=>'fiat','fiat_amount'=>$amount,'fiat_currency_code'=>$code,
                'expiration_time'=>30,'title'=>$t,'description'=>$t];
            if(preg_match('~^https://~',$return)&&strlen($return)<=500) $p['return_success_url']=$p['return_fail_url']=$return;
            if ($this->fast110) {
                $ticket=bin2hex(random_bytes(32));
                $p['return_success_url']=$this->fast110.'?r='.$ticket;
                if(strlen($p['return_success_url'])<=255){
                    $p['paid_button_name']='callback';
                    $p['paid_button_url']=$p['return_success_url'];
                }
            }
            $i=$this->request('',$p);
            $u=$i['uid']??'';
            $url=$i['payment_url']??'';
            if(!preg_match('/^[\w-]{1,80}$/D',$u)||!filter_var($url,FILTER_VALIDATE_URL)||
                !preg_match('~^https://pay[.]77[.]me/~D',$url))
                throw new RuntimeException('Invalid checkout');
            $this->sql("INSERT INTO bills VALUES(?,?,?,?,?,?,'pending',?,?)",$u,$ref,$bill,$amount,$code,$url,time(),$meta);
            if ($this->fast110) {
                $this->sql('DELETE FROM return110 WHERE expires<? OR uid IN (SELECT uid FROM bills WHERE state!=? AND created<?)',time(),'pending',time()-86400);
                $this->sql('INSERT INTO return110(uid,digest,destination,expires) VALUES(?,?,?,?)',
                  $u,hash('sha256',$ticket),$return,time()+7*86400);
            }
            return $url;
        } finally { $this->db->exec('COMMIT'); }
    }
    function button(...$args) {
        return '<a class="btn btn-primary" rel="noreferrer" href="'.htmlspecialchars($this->checkout(...$args),ENT_QUOTES,'UTF-8').'">77 Pay</a>';
    }
    function receive($post, callable $apply, $raw=null) {
        $raw=$raw??file_get_contents('php://input');
        $u=json_decode($raw,true)['uid']??'';
        $pem=getenv('PAY77_PEM'); if(!$pem || !is_readable($pem))throw new RuntimeException('Missing verification key'); {
            $sig=$_SERVER['HTTP_HTTP_PAYLOAD_SIGNATURE']??$_SERVER['HTTP_PAYLOAD_SIGNATURE']??$_SERVER['HTTP_X_PAYLOAD_SIGNATURE']??'';
            if(openssl_verify($raw,base64_decode(strtr($sig,'-_','+/'),true)?:'',file_get_contents($pem),OPENSSL_ALGO_SHA256)!==1)
                throw new RuntimeException('Invalid signature');
        }
        return $this->sync($u,$apply,true);
    }
    function pending() {
        return $this->sql("SELECT uid FROM bills WHERE state='pending' ORDER BY created")->fetchAll(PDO::FETCH_COLUMN);
    }
    function sync($u,callable $apply,$force=false) {
        if(!is_string($u)||!preg_match('/^[\w-]{1,80}$/D',$u)) return null;
        $guard=Pay77Wait110_clientexec::guard($u);
        $r=$this->sql("SELECT * FROM bills WHERE uid=? AND state='pending'",$u)->fetch();
        if(!$r) return null;
        if(!Pay77Wait110_clientexec::begin($u,'',hash('sha256',$this->key),$force)){
            if($force)throw new RuntimeException('Retry later');
            return null;
        }
        try{
        $i=$this->request('/INV'.$u);
        if(($i['uid']??'')!==$u || ($i['id']??'')!=='INV'.$u || ($i['merchant_invoice_id']??'')!==$r['ref']) throw new RuntimeException('Invoice identity mismatch');
        $status=$i['status']??'';
        Pay77Wait110_clientexec::finish($status);
        }finally{
            Pay77Wait110_clientexec::finish();
            if($this->fast110)$this->sql("UPDATE return110 SET last=?,calls=calls+1 WHERE uid=?",time()+Pay77Wait110_clientexec::$delay,$u);
        }
        if($status==='aml_fired'){
            $this->sql("UPDATE bills SET state='review' WHERE uid=? AND state='pending'",$u);return null;
        }
        if(in_array($status,['past_due','expired','failed','cancelled','canceled','trade_cancelled','offer_not_found','init_trade_error'],true)){
            $this->sql("UPDATE bills SET state='closed' WHERE uid=? AND state='pending'",$u);
            return null;
        }
        if($status!=='paid' && $status!=='aml_fired') return null;
        if(!$this->sql("UPDATE bills SET state='review' WHERE uid=? AND state='pending'",$u)->rowCount()) return null;
        $valid=$status==='paid' && ($i['fiat_currency_code']??'')===$r['code'] && self::money($i['fiat_amount']??'')===$r['amount'];

        if(!$valid) throw new RuntimeException('Manual review required');
        $result=$apply($r,'INV'.$u);
        if(!$result) throw new RuntimeException('Unconfirmed posting');
        $this->sql("UPDATE bills SET state=? WHERE uid=?",is_array($result)?'submitted':'posted',$u);
        return $result;
    }
}


// Scoped to one install. Keep this directory private and shared by all workers.
final class Pay77Wait110_clientexec {
    private static $lastCheck=false;
    private static function path($uid) {
        $base=getenv('PAY77_LOCK_DIR') ?: sys_get_temp_dir();
        $dir=$base.'/pay77-'.substr(hash('sha256',__DIR__),0,24);
        if (!is_dir($dir)) @mkdir($dir,0700);
        if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0077) ||
            (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) {
            throw new \RuntimeException('Check private PAY77_LOCK_DIR');
        }
        return $dir.'/'.hash('sha256',(string)$uid);
    }
    public static function guard($uid) {
        // Fixed lock stripes limit the file count. Never unlink an active lock.
        $path=self::path($uid);
        $fp=fopen(dirname($path).'/'.substr(basename($path),0,3).'.lock','c');
        if (!$fp || !flock($fp,LOCK_EX)) throw new \RuntimeException('77 Pay sync lock');
        return $fp; // PHP closes the local resource on method exit.
    }
    private static $id='', $http=0, $retry='', $scope='', $active=false;
    public static $delay=5,$hook=false;
    static function terminal($s){
        return in_array($s,['paid','past_due','expired','aml_fired','trade_cancelled','offer_not_found','init_trade_error','cancelled','canceled','failed'],true);
    }
    static function interval($s,$age){
        if(self::terminal($s))return 0;
        if(in_array($s,['created','pending','awaiting_crypto_currency','trade_initiated'],true))return 15;
        if(!in_array($s,['searching_transaction','awaiting_confirmation'],true))return 60;
        return $age<180?5:($age<900?15:($age<3600?30:60));
    }
    private static function loadState($name){
        return json_decode((string)@file_get_contents(self::path($name).'.json'),true)?:[];
    }
    private static function saveState($name,$data){
        $p=self::path($name).'.json';
        $t=$p.'.'.bin2hex(random_bytes(6));
        if(!file_put_contents($t,json_encode($data))||!rename($t,$p))throw new \RuntimeException('77 Pay state write failed');
    }
    private static function budget($until=0){
        $k='budget:'.self::$scope;
        $f=fopen(self::path($k).'.mutex','c');
        if(!$f||!flock($f,LOCK_EX))throw new \RuntimeException('77 Pay budget lock');
        $b=self::loadState($k)+['until'=>0,'hits'=>[]];$n=time();
        if($until){$b['until']=max($b['until'],$until);self::saveState($k,$b);return 0;}
        if($b['until']>$n)return $b['until']-$n;
        $b['hits']=array_values(array_filter($b['hits'],function($x)use($n){return $x>$n-60;}));
        $limit=max(1,(int)(getenv('PAY77_READS_MINUTE')?:45));
        if(count($b['hits'])>=$limit)return max(1,$b['hits'][0]+60-$n);
        $b['hits'][]=$n;self::saveState($k,$b);return 0;
    }
    static function begin($uid,$status,$scope='install',$force=false){
        self::$active=false;self::$http=0;self::$retry='';self::$scope=$scope;
        self::$id='invoice:'.$scope.':'.$uid;
        $r=self::loadState(self::$id);$n=time();
        if(!$force && self::terminal($status)){self::$delay=0;return false;}
        if(!$force && ($r['due']??0)>$n){self::$delay=$r['due']-$n;return false;}
        self::$delay=self::budget();
        if(self::$delay)return false;
        self::$active=true;self::$delay=10;
        return true;
    }
    static function headerLine($ch,$line){
        if(stripos($line,'Retry-After:')===0)self::$retry=trim(substr($line,12));
        return strlen($line);
    }
    static function http($code,$retry=null){
        if(!self::$active)return;
        self::$http=(int)$code;
        if(is_string($retry))self::$retry=trim($retry);
    }
    static function finish($status=null){
        if(!self::$active)return;
        self::$active=false;
        $r=self::loadState(self::$id);$now=time();
        if(is_string($status)&&$status!==''){
            if(!isset($r['since'])||self::interval($r['s']??'',0)!==self::interval($status,0))$r['since']=$now;
            $r['s']=$status;$r['errors']=0;
            $d=self::interval($status,$now-$r['since']);
            if($d&&!empty($r['slow']))$d=max(10,$d);
        }else{
            $r['errors']=min(6,1+($r['errors']??0));
            $d=min(300,10*(1<<($r['errors']-1)));
            if(self::$http===429){$d=10;$r['slow']=true;}
            if(in_array(self::$http,[429,503],true)){
                $v=self::$retry;
                $after=ctype_digit($v)?min(2147483647,(int)$v):(preg_match('/^[A-Za-z]{3}, .* GMT$/D',$v)?strtotime($v)-$now:0);
                $d=max($d,$after);self::budget($now+$d);
            }
        }
        self::$delay=$d;$r['due']=$now+$d;self::saveState(self::$id,$r);
    }
}
