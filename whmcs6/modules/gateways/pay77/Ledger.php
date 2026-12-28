<?php
require_once __DIR__.'/Legacy.php';
require_once __DIR__.'/InvoiceTerms.php';
final class Pay77Ledger {

    private $db, $key, $base, $primary;
    private $fast110 = false;
    private $terms = ['merchant','','','','',''];

    public function invoiceTerms($payer, $title, $description, $store, $successUrl = '', $failUrl = '') {
        $this->terms = [$payer, $title, $description, $store, $successUrl, $failUrl];
        return $this;
    }
    private static function sameMeta($stored, $expected) {
        if ($stored === $expected) return true;
        $data = json_decode($stored, true);
        if (!isset($data['_pay77_quote'])) return false;
        unset($data['_pay77_quote']);
        return self::encode77($data) === $expected;
    }
    private static function invoiceMatches($row, $invoice) {
        $decoded=json_decode($row['meta'], true);
        $quote = (isset($decoded['_pay77_quote']) ? $decoded['_pay77_quote'] : '');
        if ($quote !== '' || ((isset($invoice['who_covers_fee']) ? $invoice['who_covers_fee'] : '')) === 'user') {
            return Pay77WhmcsTerms::matches($quote, $invoice, $row['amount'], $row['code']);
        }
        return ((isset($invoice['fiat_currency_code']) ? $invoice['fiat_currency_code'] : '')) === $row['code']
            && self::money((isset($invoice['fiat_amount']) ? $invoice['fiat_amount'] : '')) === $row['amount'];
    }
    private $coins = '', $minutes = 30, $debug = false;

    public function paymentOptions($coins, $minutes, $debug) {
        $this->coins = is_array($coins) ? implode(',', $coins) : (string)$coins;
        $this->minutes = trim((string)$minutes);
        $this->debug = in_array(strtolower(trim((string)$debug)), ['1','on','yes','true'], true);
        return $this;
    }
    private function invoiceOptions() {
        $minutes = $this->minutes === '' ? 30 : filter_var($this->minutes, FILTER_VALIDATE_INT);
        if ($minutes < 5 || $minutes > 1440) throw new InvalidArgumentException('Invoice lifetime must be 5 to 1440 minutes');
        $options = ['expiration_time'=>$minutes];
        $codes = preg_split('/[\s,;]+/', strtoupper(trim($this->coins)), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($codes as $code) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,29}$/D', $code)) throw new InvalidArgumentException('Invalid currency code');
        }
        if ($codes) $options['accepted_crypto'] = array_values(array_unique($codes));
        return $options;
    }
    private function diagnostic($event) {
        if ($this->debug) {
            try { logActivity('77 Pay: '.$event); } catch (Exception $e) { /* Diagnostics must never block payment. */ }
        }
    }
    // A return request may trigger an authenticated GET only. Never read a payment status from it.
    function dispatch110($post,callable $apply,$raw=null) {
        $raw=(isset($raw) ? $raw : file_get_contents('php://input'));
        if ($this->fast110 && isset($_GET['r']) && ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : ''))==='GET') {
            $token=$_GET['r'];
            if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) throw new RuntimeException('Invalid return');
            $uid=$this->sql('SELECT uid FROM return110 WHERE digest=? AND expires>?',hash('sha256',$token),time())->fetchColumn();
            if (!$uid) throw new RuntimeException('Inactive return');
            try { $this->sync($uid,$apply); }
            catch (Exception $e) { error_log('77 Pay return check deferred'); }
            $state=$this->sql('SELECT state FROM bills WHERE uid=?',$uid)->fetchColumn();
            header('Cache-Control: no-store');
            header('Referrer-Policy: no-referrer');
            header('Content-Type: text/html; charset=utf-8');
            $waiting=in_array($state,['pending','posting'],true);
            $messages=['posting'=>'Payment received. Updating your invoice. Do not pay again.','posted'=>'Payment confirmed.','pending'=>'Checking payment. Please do not pay again.',
                'closed'=>'Invoice closed. Contact the merchant if you sent funds.'];
            $message=(isset($messages[$state]) ? $messages[$state] : 'Contact the merchant for confirmation.');
            $refresh=$waiting ? '<meta http-equiv="refresh" content="'.max(5,Pay77Wait110_whmcs::$delay).'">' : '';
            echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'.$refresh.'<title>77 Pay</title><main style="max-width:38rem;margin:12vh auto;padding:1rem;font:1.2rem system-ui"><h1>77 Pay</h1><p>'.$message.'</p></main>';
            exit;
        }
        $params=$_GET;
        if (PHP_SAPI==='cli' && getenv('GATEWAY_INTERFACE')) parse_str((string)getenv('QUERY_STRING'),$params);
        if (!$this->fast110 || ((isset($params['pay77_poll']) ? $params['pay77_poll'] : ''))!=='1') return $this->receive($post,$apply,$raw);
        $v=json_decode($raw,true);
        $u=(isset($v['uid']) ? $v['uid'] : null);$t=(isset($v['return110']) ? $v['return110'] : null);
        if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : getenv('REQUEST_METHOD')))!=='POST' || !is_string($u) || !is_string($t) ||
            !preg_match('/^[a-f0-9]{64}$/D',$t) || count($v)!==2) throw new RuntimeException('Invalid return');
        $digest=hash('sha256',$t);
        if(!$this->sql("DELETE FROM jobs110 WHERE uid=? AND digest=? AND expires>?", $u,$digest,time())->rowCount()) throw new RuntimeException('Inactive return');
        return $this->sync($u,$apply);
    }
    private $prefix;
    private $pem;

    // Existing stores retain their original SQLite database. New stores use the CMS database.
    function __construct($app, $key, $publicKey, $url, $connection, $prefix) {
        $this->primary = $connection;
        $this->key = trim((string)$key);
        $pem = trim((string)$publicKey);
        $legacy = (string)getenv('PAY77_DIR');
        if ($legacy !== '') {
            if ($this->key === '') $this->key = trim((string)getenv('PAY77_KEY'));
            $oldPem = getenv('PAY77_PEM');
            if ($pem === '' && $oldPem && is_readable($oldPem)) $pem = file_get_contents($oldPem);
        }
        if ($this->key === '' || preg_match('/[\r\n]/', $this->key)) {
            throw new RuntimeException('Missing or invalid 77 Pay API key');
        }
        $this->pem = self::publicKey($pem);
        $this->base = 'https://app.77.me/api';
        if ($legacy !== '') {
            $file = $legacy.'/'.$app.'.sqlite';
            if (!is_file($file) || !is_writable($file)) {
                throw new RuntimeException('Existing 77 Pay storage is unavailable');
            }
            $this->db = new PDO('sqlite:'.$file, null, null, [
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
            ]);
            $this->db->exec('PRAGMA busy_timeout=20000');
            $this->db->exec('CREATE TABLE IF NOT EXISTS return110(uid TEXT PRIMARY KEY,digest TEXT UNIQUE,destination TEXT,expires INTEGER,started INTEGER DEFAULT 0,last INTEGER DEFAULT 0,calls INTEGER DEFAULT 0)');
            $this->db->exec('CREATE TABLE IF NOT EXISTS jobs110(uid TEXT PRIMARY KEY,digest TEXT,expires INTEGER)');
        } else {
            if (!preg_match('/^[a-zA-Z0-9_]{1,48}$/D', $prefix)) throw new RuntimeException('Invalid CMS table prefix');
            $this->prefix = $prefix;
            $this->db = $connection;
            $this->ensureTables();
        }
        $url = trim((string)$url);
        if ($legacy && getenv('PAY77_FAST_URL')) $url = getenv('PAY77_FAST_URL');
        if (strlen($url)<=180 && preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?/[a-zA-Z0-9_./-]+$~iD',$url)) {
            $this->fast110 = $url;
        }
    }

    public static function publicKey($value) {
        $pem = trim(str_replace(["\r\n","\r"],"\n",(string)$value));
        if (!preg_match('~^-----BEGIN PUBLIC KEY-----\s+([A-Za-z0-9+/=\s]+)\s+-----END PUBLIC KEY-----$~D',$pem,$m)) {
            throw new InvalidArgumentException('Paste the complete 77 Pay public key in PEM format');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(preg_replace('/\s+/','',$m[1]),64,"\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if (!$key || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new InvalidArgumentException('Invalid 77 Pay RSA public key');
        }
        return $pem;
    }

    private function ensureTables() {
        $tables = [
            'bills'=>'uid VARBINARY(80) PRIMARY KEY, ref VARBINARY(100) UNIQUE, bill VARCHAR(40), amount VARCHAR(32), code CHAR(3), url TEXT, state VARCHAR(16), created BIGINT, meta TEXT, INDEX (bill), INDEX (state,created)',
            'return110'=>'uid VARBINARY(80) PRIMARY KEY, digest CHAR(64) UNIQUE, destination TEXT, expires BIGINT, started BIGINT DEFAULT 0, last BIGINT DEFAULT 0, calls BIGINT DEFAULT 0',
            'jobs110'=>'uid VARBINARY(80) PRIMARY KEY, digest CHAR(64), expires BIGINT'
        ];
        foreach ($tables as $table=>$definition) {
            $name = $this->prefix.$table;
            if ($this->sql('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',$name)->fetchColumn()) continue;
            if ($this->db instanceof PDO && $this->db->inTransaction()) {
                throw new RuntimeException('Initialize 77 Pay storage outside a transaction');
            }
            $this->sql("CREATE TABLE IF NOT EXISTS `$name` ($definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    }

    private function sql($q,...$args) {
        if ($this->prefix) {
            $q = preg_replace('/\b(bills|jobs110|return110)\b/', $this->prefix.'$1', $q);
        }
        $s=$this->db->prepare($q);
        if (!$s || !$s->execute($args)) throw new RuntimeException('77 Pay database error');
        if (preg_match('/^SELECT /i',$q) && $s instanceof PDOStatement) $s->setFetchMode(PDO::FETCH_ASSOC);
        return $s;
    }
    private function acquire($bill) {
        if (!$this->prefix) {
            $this->db->exec('BEGIN IMMEDIATE');
            return null;
        }
        $lock='77:'.substr(hash('sha256',$this->prefix.':'.$bill),0,56);
        if ((int)$this->sql('SELECT GET_LOCK(?,20)', $lock)->fetchColumn()!==1) {
            throw new RuntimeException('Another checkout is running');
        }
        return $lock;
    }
    private function release($lock) {
        if (!$this->prefix) $this->db->exec('COMMIT');
        else $this->sql('SELECT RELEASE_LOCK(?)',$lock)->fetchColumn();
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
        curl_setopt($c,CURLOPT_HEADERFUNCTION,[Pay77Wait110_whmcs::class,'headerLine']);
        $r=json_decode(curl_exec($c) ?: '',true);
        $this->diagnostic(($payload === null ? 'GET' : 'POST').' invoice HTTP '.(int)curl_getinfo($c,CURLINFO_HTTP_CODE));
        Pay77Wait110_whmcs::http(curl_getinfo($c,CURLINFO_HTTP_CODE));
        if (!in_array(curl_getinfo($c,CURLINFO_HTTP_CODE),[200,201],true) || empty($r['invoice'])) throw new RuntimeException('77 Pay API unavailable');
        return $r['invoice'];
    }
    static function money($v) {
        if (!preg_match('/^([0-9]{1,14})(?:\.([0-9]{1,8}))?$/D',(string)$v,$m)) throw new RuntimeException('Invalid amount');
        $n=(ltrim($m[1],'0')?:'0').'.'.str_pad(rtrim((isset($m[2]) ? $m[2] : ''),'0'),2,'0');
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
        $lock=$this->acquire($bill);
        try {
            $r=$this->sql("SELECT * FROM bills WHERE bill=? AND state!='closed' LIMIT 1",$bill)->fetch();
            if($r) {
                if($r['state']!=='pending'||$r['amount']!==$amount||$r['code']!==$code||!self::sameMeta($r['meta'],$meta))
                    throw new RuntimeException('Check existing payment');
                return $r['url'];
            }
            $ref=$bill.'-'.bin2hex(Pay77Legacy::random(6));
            $t=['en'=>"Invoice #$bill",'ru'=>"Счёт №$bill"];
            $p=['merchant_invoice_id'=>$ref,'invoice_type'=>'fiat','fiat_amount'=>$amount,'fiat_currency_code'=>$code,
                'title'=>$t,'description'=>$t] + $this->invoiceOptions();
            if(preg_match('~^https://~',$return)&&strlen($return)<=500) $p['return_success_url']=$p['return_fail_url']=$return;
            if ($this->fast110) {
                $ticket=bin2hex(Pay77Legacy::random(32));
                $p['return_success_url']=$this->fast110.'?r='.$ticket;
                if(strlen($p['return_success_url'])<=255){
                    $p['paid_button_name']='callback';
                    $p['paid_button_url']=$p['return_success_url'];
                }
            }
            list($payer,$title,$description,$store,$successUrl,$failUrl)=$this->terms;
            $p=Pay77WhmcsTerms::apply($p,$payer,$title,$description,$bill,$store,$successUrl,$failUrl);
            $i=$this->request('',$p);
            $quote=Pay77WhmcsTerms::quote($p,$i);
            if ($quote!=='') {
                $data=json_decode($meta,true);
                $data['_pay77_quote']=$quote;
                $meta=self::encode77($data);
            }
            $u=(isset($i['uid']) ? $i['uid'] : '');
            $url=(isset($i['payment_url']) ? $i['payment_url'] : '');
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
        } finally { $this->release($lock); }
    }
    public function testRow($bill) {
        return $this->sql("SELECT state,amount,code,url,created FROM bills WHERE bill=? ORDER BY created DESC LIMIT 1",(string)$bill)->fetch();
    }
    function button(...$args) {
        if ($this->sql("SELECT 1 FROM bills WHERE bill=? AND state='posting'",(string)$args[0])->fetchColumn()) {
            return 'Payment received. Updating your invoice. Do not pay again.';
        }
        return '<a class="btn btn-primary" rel="noreferrer" href="'.htmlspecialchars($this->checkout(...$args),ENT_QUOTES,'UTF-8').'">77 Pay</a>';
    }
    public $onVerified;
    function receive($post, callable $apply, $raw=null) {
        $this->diagnostic('Webhook received');
        $raw=(isset($raw) ? $raw : file_get_contents('php://input'));
        $event=json_decode($raw,true);
        $u=(isset($event['uid']) ? $event['uid'] : '');
        {
            $sig=(isset($_SERVER['HTTP_HTTP_PAYLOAD_SIGNATURE']) ? $_SERVER['HTTP_HTTP_PAYLOAD_SIGNATURE'] : (isset($_SERVER['HTTP_PAYLOAD_SIGNATURE']) ? $_SERVER['HTTP_PAYLOAD_SIGNATURE'] : ((isset($_SERVER['HTTP_X_PAYLOAD_SIGNATURE']) ? $_SERVER['HTTP_X_PAYLOAD_SIGNATURE'] : ''))));
            if(openssl_verify($raw,base64_decode(strtr($sig,'-_','+/'),true)?:'',$this->pem,OPENSSL_ALGO_SHA256)!==1)
                throw new RuntimeException('Invalid signature');
        }
        if ($this->onVerified && is_string($u) && preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$u)) {
            try { call_user_func($this->onVerified); }
            catch (Exception $e) { error_log('77 Pay: could not record webhook verification time'); }
        }
        return $this->sync($u,$apply,true);
    }
    function pending() {
        return $this->sql("SELECT uid FROM bills WHERE state IN ('pending','posting') ORDER BY created")->fetchAll(PDO::FETCH_COLUMN);
    }
    function sync($u,callable $apply,$force=false) {
        if(!is_string($u)||!preg_match('/^[\w-]{1,80}$/D',$u)) return null;
        $guard=Pay77Wait110_whmcs::guard($u);
        $r=$this->sql("SELECT * FROM bills WHERE uid=?",$u)->fetch();
        if (!$r || in_array($r['state'],['posted','closed'],true)) return null;
        if ($r['state']==='review') throw new RuntimeException('Manual review required');
        if ($r['state']==='posting') {
            Pay77Wait110_whmcs::$delay=60;
            return $this->settle($r,$apply);
        }
        if ($r['state']!=='pending') return null;
        if(!Pay77Wait110_whmcs::begin($u,'',hash('sha256',$this->key),$force)){
            if($force)throw new RuntimeException('Retry later');
            return null;
        }
        try{
        $i=$this->request('/INV'.$u);
        if(((isset($i['uid']) ? $i['uid'] : ''))!==$u || ((isset($i['id']) ? $i['id'] : ''))!=='INV'.$u || ((isset($i['merchant_invoice_id']) ? $i['merchant_invoice_id'] : ''))!==$r['ref']) throw new RuntimeException('Invoice identity mismatch');
        $status=(isset($i['status']) ? $i['status'] : '');
        Pay77Wait110_whmcs::finish($status);
        }finally{
            Pay77Wait110_whmcs::finish();
            if($this->fast110)$this->sql("UPDATE return110 SET last=?,calls=calls+1 WHERE uid=?",time()+Pay77Wait110_whmcs::$delay,$u);
        }
        if($status==='aml_fired'){
            $this->sql("UPDATE bills SET state='review' WHERE uid=? AND state='pending'",$u);return null;
        }
        if(in_array($status,['past_due','expired','failed','cancelled','canceled','trade_cancelled','offer_not_found','init_trade_error'],true)){
            $this->sql("UPDATE bills SET state='closed' WHERE uid=? AND state='pending'",$u);
            return null;
        }
        if ($status!=='paid') return null;
        try {
            $matches=self::invoiceMatches($r,$i);
        } catch (RuntimeException $e) { $matches=false; }
        if (!$matches) {
            $this->sql("UPDATE bills SET state='review' WHERE uid=? AND state='pending'",$u);
            throw new RuntimeException('Manual review required');
        }
        // Only a verified API response may enter the durable local posting queue.
        Pay77Wait110_whmcs::$delay=60;
        $this->sql("UPDATE bills SET state='posting' WHERE uid=? AND state='pending'",$u);
        return $this->settle($r,$apply);
    }

    private function settle($row, callable $apply) {
        // Serialize all workers, including separate web/cron hosts and legacy SQLite stores.
        $db=$this->primary;
        if ($db->inTransaction()) throw new RuntimeException('Retry outside transaction');
        $lock='pay77:invoice:'.substr(hash('sha256',$row['bill']),0,48);
        $q=$db->prepare('SELECT GET_LOCK(?,5)');
        if (!$q->execute([$lock]) || (int)$q->fetchColumn()!==1) throw new RuntimeException('Posting busy');
        $q->closeCursor();
        try {
            $r=$this->sql('SELECT * FROM bills WHERE uid=?',$row['uid'])->fetch();
            if ($r && $r['state']==='posted') return true;
            if (!$r || $r['state']!=='posting') throw new RuntimeException('Manual review required');
            // Exceptions leave posting intact. Only confirmed conflicts require review.
            $ok=$apply($r,'INV'.$r['uid'],$db);
            if ($ok!==true && $ok!==false) throw new RuntimeException('Posting not confirmed');
            $this->sql("UPDATE bills SET state=? WHERE uid=? AND state='posting'",
                $ok ? 'posted' : 'review',$r['uid']);
            if (!$ok) throw new RuntimeException('Manual review required');
            return true;
        } finally {
            $q=$db->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$lock]);
            $q->closeCursor();
        }
    }
}


// Scoped to one install. Keep this directory private and shared by all workers.
final class Pay77Wait110_whmcs {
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
        $t=$p.'.'.bin2hex(Pay77Legacy::random(6));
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
        if(!$force && ((isset($r['due']) ? $r['due'] : 0))>$n){self::$delay=$r['due']-$n;return false;}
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
            if(!isset($r['since'])||self::interval((isset($r['s']) ? $r['s'] : ''),0)!==self::interval($status,0))$r['since']=$now;
            $r['s']=$status;$r['errors']=0;
            $d=self::interval($status,$now-$r['since']);
            if($d&&!empty($r['slow']))$d=max(10,$d);
        }else{
            $r['errors']=min(6,1+((isset($r['errors']) ? $r['errors'] : 0)));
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
