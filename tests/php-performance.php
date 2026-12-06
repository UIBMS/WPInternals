<?php
/** Disposable PHP contract test: only synthetic FPM aggregate data. */
define('ABSPATH',dirname(__DIR__).'/');
function current_user_can($cap){return $GLOBALS['allowed'];}
function is_multisite(){return $GLOBALS['multi'];}
function is_super_admin(){return $GLOBALS['super'];}
function nocache_headers(){}
function wp_verify_nonce($nonce,$action){return $nonce==='fixture'&&$action==='wpi_php_sample';}
function wp_send_json_error($data,$status){throw new RuntimeException($data['code'],$status);}
function wp_send_json_success($data){$GLOBALS['response']=$data;}
require ABSPATH.'wp-internals/src/Admin/Menu.php';
require ABSPATH.'wp-internals/src/Admin/PhpPerformance.php';
require ABSPATH.'wp-internals/src/Diagnostics/PhpPerformance.php';
use UIBMS\WPInternals\Admin\PhpPerformance as UI;
use UIBMS\WPInternals\Diagnostics\PhpPerformance as Collector;
function pol($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$raw=array('active-processes'=>4,'idle-processes'=>8,'total-processes'=>12,'listen-queue'=>0,'accepted-conn'=>100,
    'start-time'=>100,'pool'=>'private-pool','processes'=>array(array('request-uri'=>'PRIVATE_REQUEST','script'=>'PRIVATE_PATH')));
$s=Collector::fpm($raw,'secret','host');
pol($s['active']===4&&$s['total']===12&&$s['queue']===0&&$s['accepted']===100,'Real zero and native aggregate field contract');
pol(strlen($s['pool_token'])===64&&!preg_match('/private|PRIVATE|secret|host/i',json_encode($s)),'No private process/pool/host data');
$changed=$raw;$changed['start-time']=101;
pol(Collector::fpm($changed,'secret','host')['pool_token']!==$s['pool_token'],'Pool restart identity');
pol(Collector::fpm($raw,'secret','other-host')['pool_token']!==$s['pool_token'],'Host identity change');
pol(!isset(Collector::fpm($raw,'','host')['pool_token']),'No unkeyed pool identity');
$bad=$raw;$bad['total-processes']=2;$bad['listen-queue']=-1;$bad['accepted-conn']='0';
$partial=Collector::fpm($bad,'secret','host');
pol(!isset($partial['active'])&&!isset($partial['idle'])&&!isset($partial['total'])&&!isset($partial['queue'])&&!isset($partial['accepted']),'Inconsistent/invalid aggregate readings withheld');
$allowed=false;$multi=false;$super=false;
$_GET=array('page'=>'wp-internals','wpi_view'=>'runtime');$_POST=array();$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_WPI_PHP_NONCE']='fixture';
$deny=static function($status){try{UI::handleSample();throw new LogicException('Expected denial');}catch(RuntimeException $e){pol($e->getCode()===$status,'Expected '.$status.', got '.$e->getCode());}};
$deny(403);$allowed=true;$multi=true;$deny(403);$super=true;
$_SERVER['REQUEST_METHOD']='GET';$deny(405);$_SERVER['REQUEST_METHOD']='POST';
$_SERVER['HTTP_X_WPI_PHP_NONCE']='bad';$deny(403);$_SERVER['HTTP_X_WPI_PHP_NONCE']='fixture';
$_POST=array('unexpected'=>'1');$deny(400);$_POST=array();$_GET['wpi_view']='core';$deny(400);$_GET['wpi_view']='runtime';
UI::handleSample();
pol($response['version']===\UIBMS\WPInternals\Admin\Menu::VERSION&&isset($response['sample']['time'],$response['sample']['memory'],$response['sample']['peak']),'Native read-only sample envelope');
pol($response['sample']['peak']>=$response['sample']['memory'],'Memory scope and peak');
pol(PHP_SAPI!=='cli'||!isset($response['sample']['active'],$response['sample']['accepted']),'CLI does not fabricate FPM activity');
$_SERVER['REQUEST_METHOD']='GET';$response=array();UI::handleReport();
pol(($response['report']['state']??null)==='unsupported'&&isset($response['runtime']['time'])&&!isset($response['runtime']['elapsed'])&&!isset($response['runtime']['memory']),'Read-only native report with no artificial request duration');
$_SERVER['REQUEST_METHOD']='POST';
try{UI::handleReport();throw new LogicException('Expected method denial');}catch(RuntimeException $e){pol($e->getCode()===405,'Report POST denied');}
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['HTTP_X_WPI_PHP_NONCE']='bad';
try{UI::handleReport();throw new LogicException('Expected nonce denial');}catch(RuntimeException $e){pol($e->getCode()===403,'Report nonce required');}
echo "PASS: POL-01 native aggregate allowlist, genuine zero, restart identity, restricted/malformed readings, host capabilities, method, nonce and read-only sample.\n";
