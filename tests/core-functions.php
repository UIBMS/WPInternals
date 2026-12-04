<?php
define('ABSPATH',dirname(__DIR__).'/');
require ABSPATH.'wp-internals/src/Diagnostics/CoreFunctionTests.php';
use UIBMS\WPInternals\Diagnostics\CoreFunctionCheck;
use UIBMS\WPInternals\Diagnostics\CoreFunctionTests;
use UIBMS\WPInternals\Diagnostics\Finding;
function expect_f($ok,$message){if(!$ok){fwrite(STDERR,"FAIL: ".$message.PHP_EOL);exit(1);}}
function wp_json_encode($v){return json_encode($v);}
function maybe_serialize($v){return serialize($v);}
function maybe_unserialize($v){return unserialize($v,array('allowed_classes'=>false));}
function wp_using_ext_object_cache(){return false;}
$GLOBALS['cache_mode']='ok';$GLOBALS['cache_items']=array('foreign'=>'keep');$GLOBALS['deleted']=0;
function wp_cache_add($key,$v,$group,$ttl){
    expect_f($group==='uibms_wpi_function_probe'&&preg_match('/^probe_[a-f0-9]{32}$/D',$key)&&$ttl===60,'Isolated key/group/expiry');
    if($GLOBALS['cache_mode']==='collision')return false;
    $GLOBALS['cache_items'][$key]=$v;return true;
}
function wp_cache_get($key,$group,$force,&$found){
    $found=array_key_exists($key,$GLOBALS['cache_items']);
    if($found&&$GLOBALS['cache_mode']==='throw')throw new RuntimeException('PRIVATE_EXCEPTION_VALUE');
    return $found?$GLOBALS['cache_items'][$key]:false;
}
function wp_cache_delete($key,$group){
    ++$GLOBALS['deleted'];
    if($GLOBALS['cache_mode']==='cleanup')return false;
    unset($GLOBALS['cache_items'][$key]);return true;
}
foreach(array('function.json','function.serialization') as $id)expect_f((new CoreFunctionCheck($id))->run()->data()['status']==='healthy','Native fixed round trip');
try{new CoreFunctionCheck('arbitrary');expect_f(false,'Unknown test accepted');}catch(InvalidArgumentException $e){}
expect_f((new CoreFunctionCheck('function.blocks'))->available()===false,'Unavailable native API');
foreach(array('ok'=>'function_test_observed','collision'=>'function_test_cache_unverified','throw'=>'function_test_cache_unverified','cleanup'=>'function_test_cleanup_unverified') as $mode=>$code){
    $GLOBALS['cache_mode']=$mode;$GLOBALS['deleted']=0;
    $row=(new CoreFunctionCheck('function.cache'))->run()->data();
    expect_f($row['code']===$code,'Cache state '.$mode);
    expect_f($GLOBALS['deleted']===($mode==='collision'?0:1)&&$GLOBALS['cache_items']['foreign']==='keep','Exact owned cleanup only');
    expect_f(strpos(json_encode($row),'PRIVATE_EXCEPTION_VALUE')===false&&strpos(json_encode($row),'probe_')===false,'No raw key or exception evidence');
    $r=array('format'=>1,'complete'=>in_array($row['status'],array('healthy','information','warning'),true),'results'=>array($row));
    expect_f(CoreFunctionTests::validate('function_cache',$r)!==null,'Valid report '.$mode);
    $r['results'][0]['evidence']='{"private":1}';expect_f(CoreFunctionTests::validate('function_cache',$r)===null,'Unknown field rejected');
}
$fixture=ABSPATH.'wp-internals/assets/fixtures/function-probe.png';
$size=getimagesize($fixture);expect_f(filesize($fixture)<=4096&&$size[0]===16&&$size[1]===16&&$size['mime']==='image/png','Bounded native PNG fixture');
$registry=new \UIBMS\WPInternals\Diagnostics\Registry();foreach(array('function.json','function.serialization') as $id)$registry->add(new CoreFunctionCheck($id));
$count=0;$result=\UIBMS\WPInternals\Diagnostics\Runner::execute($registry,array('function.json','function.serialization'),static function()use(&$count){$count+=21;return $count;});
expect_f(count($result)===2&&$result[0]->data()['code']==='budget_exhausted'&&$result[1]->data()['code']==='budget_exhausted','Cooperative budget prevents further checks');
echo "PASS: fixed native fixtures, unavailable API, cache isolation, cleanup and exception privacy, strict report contract and budget.".PHP_EOL;
