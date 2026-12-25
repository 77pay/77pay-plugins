<?php
// Scoped to one install. Keep this directory private and shared by all workers.
final class Pay77Wait110_WooCommerce {
    private static $lastCheck=false;
    private static function path($uid) {
        $base=getenv('PAY77_LOCK_DIR') ?: sys_get_temp_dir();
        $dir=$base.'/pay77-'.substr(hash('sha256',__DIR__),0,24);
        if (!is_dir($dir)) {
            $mask = umask(0077);
            try {
                require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
                require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
                $filesystem = new WP_Filesystem_Direct(null);
                $filesystem->mkdir($dir, 0700);
            } finally {
                umask($mask);
            }
        }
        if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0077) ||
            (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) {
            throw new \RuntimeException('Check private PAY77_LOCK_DIR');
        }
        return $dir.'/'.hash('sha256',(string)$uid);
    }
    public static function guard($uid) {
        // Fixed lock stripes limit the file count. Never unlink an active lock.
        $path=self::path($uid);
        $fp=new SplFileObject(dirname($path).'/'.substr(basename($path),0,3).'.lock','c');
        if (!$fp || !$fp->flock(LOCK_EX)) throw new \RuntimeException('77 Pay sync lock');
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
        $state = get_transient('pay77_state_' . hash('sha256', $name));
        return is_array($state) ? $state : [];
    }
    private static function saveState($name,$data){
        $key = 'pay77_state_' . hash('sha256', $name);
        $ttl = max(DAY_IN_SECONDS, ($data['until'] ?? 0) - time(), ($data['due'] ?? 0) - time());
        if (!set_transient($key, $data, $ttl) && get_transient($key) !== $data) {
            throw new RuntimeException('77 Pay state write failed');
        }
    }
    private static function budget($until=0){
        $k='budget:'.self::$scope;
        $f=new SplFileObject(self::path($k).'.mutex','c');
        if(!$f||!$f->flock(LOCK_EX))throw new \RuntimeException('77 Pay budget lock');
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
        if(!$force && (self::terminal($status)||self::terminal($r['s']??''))){self::$delay=0;return false;}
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
    static function claim($uid,$now){return $uid && getenv('PAY77_FAST')!=='0';}
    public static function wait($status,$inline=false) {
        if(!self::$delay)return;
        if (!in_array($status,array('created','trade_initiated','searching_transaction','awaiting_confirmation','awaiting_crypto_currency','pending'),true)) return;
        $ru = 0 === stripos( determine_locale(), 'ru' );
        $msg=$ru?'Проверяем оплату. Повторно платить не нужно.':'Checking payment. Please do not pay again.';
        if ($inline) {
            echo '<p role="status">'.esc_html($msg).'</p><script>setTimeout(function(){location.reload()},5000)</script>';
            return;
        }
        if(headers_sent())return;
        header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="'.(int)self::$delay.'"><title>77 Pay</title><main style="max-width:32rem;margin:15vh auto;padding:1rem;font:1.2rem system-ui"><strong>77 Pay</strong><p role="status">'.esc_html($msg).'</p></main>';
        exit;
    }
}
