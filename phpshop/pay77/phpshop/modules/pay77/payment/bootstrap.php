<?php

session_start();

$_classPath = '../../../';
include($_classPath . 'class/obj.class.php');
include_once($_classPath . 'class/mail.class.php');
PHPShopObj::loadClass('base');
PHPShopObj::loadClass('lang');
PHPShopObj::loadClass('order');
PHPShopObj::loadClass('file');
PHPShopObj::loadClass('xml');
PHPShopObj::loadClass('orm');
PHPShopObj::loadClass('payment');
PHPShopObj::loadClass('modules');
PHPShopObj::loadClass('system');
PHPShopObj::loadClass('security');
PHPShopObj::loadClass('parser');
PHPShopObj::loadClass('string');
PHPShopObj::loadClass('text');

$PHPShopBase = new PHPShopBase($_classPath . 'inc/config.ini', true, true);
$PHPShopSystem = new PHPShopSystem();
$PHPShopModules = new PHPShopModules($_classPath . 'modules/');
$PHPShopModules->checkInstall('pay77');

include_once dirname(__FILE__) . '/../class/Pay77Service.php';

function pay77_respond($code, $message) {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}
