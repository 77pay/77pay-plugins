<?php
$_GET['plugin']='pay77';
$_GET['action']='gatewaycallback';
$_GET['fuse']='billing';
chdir(dirname(__DIR__,3));
require 'library/front.php';
