<?php
require_once dirname(__DIR__,3).'/init.php';
require_once dirname(__DIR__).'/pay77/Sync.php';
try {
    pay77_sync(PHP_SAPI==='cli');
    echo 'OK';
} catch(Throwable $e) {
    http_response_code($e->getMessage()==='Invalid signature'?403:503);
    echo 'Reconciliation required';
    if(PHP_SAPI==='cli') exit(1);
}
