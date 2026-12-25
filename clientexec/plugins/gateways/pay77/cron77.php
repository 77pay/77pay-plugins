<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once __DIR__.'/Ledger.php';
$ledger=new Ce77Ledger('clientexec');
$url=getenv('PAY77_FAST_URL');
if (!$url) throw new RuntimeException('Missing PAY77_FAST_URL');
$db=new PDO('sqlite:'.getenv('PAY77_DIR').'/clientexec.sqlite');
$db->exec('PRAGMA busy_timeout=10000');
$db->exec('DELETE FROM jobs110 WHERE expires<='.time());
$failed=0;
foreach($ledger->pending() as $uid){
    $token=bin2hex(random_bytes(32));
    $q=$db->prepare('INSERT OR IGNORE INTO jobs110 VALUES(?,?,?)');
    $q->execute([$uid,hash('sha256',$token),time()+60]);
    if(!$q->rowCount())continue;
    $ch=curl_init($url.'?pay77_poll=1');
    curl_setopt_array($ch,[CURLOPT_TIMEOUT=>30,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(['uid'=>$uid,'return110'=>$token])]);
    $reply=curl_exec($ch);
    if(curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200 || trim((string)$reply)!=='OK')$failed++;
}
if($failed){fwrite(STDERR,"77 Pay checks failed: ".$failed.PHP_EOL);exit(1);}
