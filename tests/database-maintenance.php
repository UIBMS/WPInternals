<?php
/** POL-06 contracts; native operations are exercised only in disposable WP fixtures. */
define('ABSPATH',dirname(__DIR__).'/');
function current_user_can($cap){return $GLOBALS['allowed']&&in_array($cap,array('manage_options','view_site_health_checks'),true);}
function is_multisite(){return $GLOBALS['multi'];}
function wp_die($message,$title='',$args=array()){throw new RuntimeException('denied',$args['response']??500);}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function __($s,$domain){return $s;}
function check_admin_referer($action,$key){throw new RuntimeException('nonce',403);}
require ABSPATH.'wp-internals/src/Admin/DatabaseMaintenanceView.php';
use UIBMS\WPInternals\Diagnostics\DatabaseMaintenance as Work;
use UIBMS\WPInternals\Admin\DatabaseMaintenanceView as View;
function dm($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function rejects(callable $fn,string $code){try{$fn();}catch(RuntimeException $e){dm($e->getMessage()===$code,'Expected '.$code);return;}throw new RuntimeException('Missing rejection: '.$code);}
$allowed=false;$multi=false;
dm(!Work::permitted(),'Denied capabilities');
rejects(static function(){new Work(new stdClass());},'restricted');
$_SERVER['REQUEST_METHOD']='POST';
try{View::handle();throw new LogicException('not denied');}catch(RuntimeException $e){dm($e->getCode()===403,'Denied route');}
$allowed=true;$multi=true;dm(!Work::permitted(),'Multisite denied');
$multi=false;dm(Work::permitted()===(PHP_INT_SIZE>=8),'64-bit candidate');
$_SERVER['REQUEST_METHOD']='GET';
try{View::handle();throw new LogicException('not denied');}catch(RuntimeException $e){dm($e->getCode()===405,'GET never executes');}
$_SERVER['REQUEST_METHOD']='POST';
foreach(array(array('wpi_db_intent'=>'execute','wpi_db_token'=>'x'),array('wpi_db_intent'=>'preview','sql'=>'DROP TABLE'),array('wpi_db_intent'=>array('preview')),array('wpi_db_intent'=>'execute','wpi_db_token'=>str_repeat('a',48),'wpi_db_confirm'=>array('1'))) as $post){
    $_POST=$post;try{View::handle();throw new LogicException('not denied');}catch(RuntimeException $e){dm($e->getCode()===400,'Malformed route denied before SQL');}
}
$_POST=array('wpi_db_intent'=>'preview','operation'=>'spam','wpi_nonce'=>'bad');
try{View::handle();throw new LogicException('not denied');}catch(RuntimeException $e){dm($e->getCode()===403,'Nonce verified before work');}
foreach(array_merge(Work::CLEAN,Work::MAINT) as $op)dm(Work::selection(array('operation'=>$op))['operation']===$op,'Allowlisted operation');
foreach(array(array('operation'=>'DROP TABLE'),array('operation'=>'repair','table'=>'wp_users'),array('operation'=>'revisions','keep'=>'0'),array('operation'=>'revisions','keep'=>'51'),array('operation'=>'spam','cursor'=>'1:2'),array('operation'=>'spam','cursor'=>'1;DROP:0'),array('operation'=>array('spam'))) as $input)
    rejects(static function()use($input){Work::selection($input);},'invalid');
dm(Work::selection(array('operation'=>'orphan_relationships','cursor'=>'100:12'))['cursor']==='100:12','Composite keyset');
dm(Work::BATCH===8&&Work::WINDOW===128&&Work::DETAIL_CAP===24&&Work::TTL===300,'Bounded preview');
$ok=array('Table'=>'ci.links','Op'=>'optimize','Msg_type'=>'status','Msg_text'=>'OK');
$note=array('Table'=>'ci.links','Op'=>'optimize','Msg_type'=>'note','Msg_text'=>'Table does not support optimize, doing recreate + analyze instead');
dm(Work::classifyTable(array($note,$ok),'optimize')===array('ok'=>true,'corruption'=>false),'Native note plus OK');
$warn=$ok;$warn['Msg_type']='warning';$warn['Msg_text']='PRIVATE_DETAIL';
dm(!Work::classifyTable(array($ok,$warn),'optimize')['ok'],'Warning not success');
$bad=array('Table'=>'ci.links','Op'=>'check','Msg_type'=>'error','Msg_text'=>'Table is marked as crashed');
dm(Work::classifyTable(array($bad),'check')===array('ok'=>false,'corruption'=>true),'Corruption indication, no raw error');
$bad['Msg_text']='Access denied';
dm(!Work::classifyTable(array($bad),'check')['corruption'],'Denied is not corruption');
dm(!Work::classifyTable(array(),'check')['ok']&&!Work::classifyTable(array($ok),'repair')['ok'],'Missing/wrong operation not success');
echo "PASS: POL-06 restricted route, exact selection, bounded preview, native table result and repair evidence classification.\n";
