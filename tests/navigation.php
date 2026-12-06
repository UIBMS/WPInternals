<?php
/** Isolated native route/response contract; no actual diagnostic invocation. */
define('ABSPATH',dirname(__DIR__).'/');
function nocache_headers(){}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['allowed'];}
function wp_verify_nonce($nonce,$action){return $nonce==='fixture'&&$action==='wpi_navigation';}
function wp_send_json_error($data,$status){throw new RuntimeException($data['code'],$status);}
function wp_send_json_success($data){$GLOBALS['result']=$data;}
require ABSPATH.'wp-internals/src/Admin/Navigation.php';
use UIBMS\WPInternals\Admin\Navigation as Nav;
function expectNav($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
foreach(Nav::VIEWS as $v)expectNav(Nav::view(array('page'=>'wp-internals','wpi_view'=>$v))===$v,'Native view '.$v);
expectNav(Nav::view(array('page'=>'wp-internals','wpi_select'=>array('fixture')))==='overview','Repeated GET fields');
foreach(array(array('page'=>'plugins'),array('page'=>'wp-internals','action'=>'delete'),array('page'=>'wp-internals','wpi_view'=>array('core')),array('page'=>'wp-internals','wpi_view'=>'unknown')) as $q)expectNav(Nav::view($q)===null,'Reject non-native route');
expectNav(Nav::directPost('settings',array('wpi_settings_action'=>'save'))&&!Nav::directPost('overview',array('wpi_settings_action'=>'save')),'Exact native direct POST route');
$allowed=true;$count=0;
$_SERVER['HTTP_X_WPI_NAVIGATION']='1';$_SERVER['HTTP_X_WPI_NAV_NONCE']='fixture';$_SERVER['REQUEST_METHOD']='GET';$_GET=array('page'=>'wp-internals','wpi_view'=>'core');
$render=static function()use(&$count){++$count;echo '<div id="wpi-dashboard">Fixture</div>';};
Nav::serve($render);expectNav($count===1&&strpos($result['html'],'Fixture')!==false,'Render exactly once');
$allowed=false;try{Nav::serve($render);throw new LogicException('Expected restriction');}catch(RuntimeException $e){expectNav($e->getCode()===403,'Denied capability');}
$allowed=true;$_SERVER['HTTP_X_WPI_NAV_NONCE']='bad';try{Nav::serve($render);throw new LogicException('Expected nonce error');}catch(RuntimeException $e){expectNav($e->getCode()===403,'Denied nonce');}
$_SERVER['HTTP_X_WPI_NAV_NONCE']='fixture';$_SERVER['REQUEST_METHOD']='POST';$_POST=array('wpi_info_action'=>'refresh');
try{Nav::serve($render);throw new LogicException('Expected route error');}catch(RuntimeException $e){expectNav($e->getCode()===400,'Denied cross-view POST');}
expectNav($count===1,'Denied requests never render');
Nav::complete('https://example.invalid/wp-admin/admin.php?page=wp-internals&wpi_run=saved');
expectNav(strpos($result['location'],'wpi_run=saved')!==false&&$result['version']==='0.0.47','Native completion envelope');
echo "PASS: UI-023 route/method/nonce/capability and completion contracts.\n";
