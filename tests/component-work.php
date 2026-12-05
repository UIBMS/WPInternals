<?php
define('ABSPATH',dirname(__DIR__).'/');
function wp_parse_url($u,$component=-1){return parse_url($u,$component);}
function wp_strip_all_tags($s,$remove_breaks=false){return strip_tags($s);}
function wp_check_invalid_utf8($s,$strip=false){return preg_match('//u',$s)?$s:'';}
function get_bloginfo($key){return '6.9';}
function is_wp_error($v){return false;}
function wp_remote_retrieve_response_code($v){return $v['code'];}
function wp_remote_retrieve_body($v){return $v['body'];}
function wp_safe_remote_get($url,$options){
    if($url!=='https://www.wpvulnerability.net/plugin/example/'||$options['limit_response_size']!==1048576||$options['redirection']!==0)throw new RuntimeException('Unexpected transport');
    $GLOBALS['requests']++;
    return array('code'=>200,'body'=>json_encode($GLOBALS['response']));
}
require ABSPATH.'wp-internals/src/Diagnostics/ComponentAdvisory.php';
use UIBMS\WPInternals\Diagnostics\ComponentWork as Work;
use UIBMS\WPInternals\Diagnostics\ComponentAdvisory as Advisory;
use UIBMS\WPInternals\Diagnostics\CoreIntelligence as Intel;
function check($x,$m){if(!$x)throw new RuntimeException($m);}
$row=array('kind'=>'plugin','id'=>'example/main.php','name'=>'Example component','version'=>'1.2.3.4','wp_min'=>'6.4','php_min'=>'7.4','tested'=>'6.9','state'=>'active','parent'=>'','format'=>'unknown','deps'=>array(),'deps_known'=>true,'issue'=>'none','update'=>'reported','preference'=>'disabled','new_version'=>'1.3');
$offer=array('plugin'=>$row['id'],'slug'=>'example','id'=>'w.org/plugins/example','new_version'=>'1.3','package'=>'https://downloads.wordpress.org/plugin/example.1.3.zip','requires'=>'6.4');
$cache=array('checked'=>array($row['id']=>$row['version']),'response'=>array($row['id']=>$offer));
check(Work::validRow($row),'row');
check(Work::offer($row,$cache)['version']==='1.3','offer');
check(Advisory::slug($row,$cache)==='example','official slug');
$other=$cache;$other['response'][$row['id']]['id']='https://private.invalid/example';$other['response'][$row['id']]['url']='https://wordpress.org/plugins/example/';
check(Advisory::slug($row,$other)===null,'private product');
$other=$cache;$other['response'][$row['id']]['package']='http://example.invalid/x.zip';
check(Work::offer($row,$other)===null,'insecure offer');
$other=$cache;$other['response'][$row['id']]['requires']='99.0';
check(Work::offer($row,$other)===null,'incompatible');
$other=$cache;$other['checked'][$row['id']]='1.2';
check(Work::offer($row,$other)===null&&Advisory::slug($row,$other)===null,'stale inventory');
$token=str_repeat('a',64);$controls=array('x'=>array('update_token'=>$token));
check(count(Work::selected($controls,array($token),'update_token'))===1,'selection');
check(Work::selected($controls,array($token,$token),'update_token')===null&&Work::selected($controls,array(str_repeat('b',64)),'update_token')===null,'invalid selection');
$entry=array('name'=>'Fixture advisory','operator'=>array('max_operator'=>'lt','max_version'=>'1.3'),'impact'=>array('cvss3'=>array('score'=>8.1)),'source'=>array('CVE-2025-12345'=>'https://www.cve.org/CVERecord?id=CVE-2025-12345'));
$response=array('error'=>0,'updated'=>time(),'data'=>array('slug'=>'example','vulnerability'=>array($entry)));
$report=Intel::parseComponentVulnerabilities($response,'plugin','example',$row['version'],str_repeat('c',32));
check($report['fresh']&&count($report['advisories'])===1&&$report['advisories'][0]['score']===8.1&&$report['advisories'][0]['cves']===array('CVE-2025-12345'),'component advisory range');
$report=Intel::parseComponentVulnerabilities($response,'plugin','example','1.3',str_repeat('c',32));
check($report['advisories']===array()&&!$report['malformed'],'fixed version');
$other=$response;unset($other['data']['vulnerability'][0]['operator']);
check(Intel::parseComponentVulnerabilities($other,'plugin','example','1.2',str_repeat('c',32))['malformed']===1,'missing range');
$other=$response;$other['data']['vulnerability']=null;
check(Intel::componentWpvIssue($other,'plugin','example','1.2')==='null_advisory_list','null not clean');
check(Intel::componentWpvIssue($response,'plugin','another','1.2')==='product_mismatch','mismatched identity');
$requests=0;
check(Intel::queryComponent('plugin','example','1.2.3.4')[0]==='recorded'&&$requests===1,'bounded provider');
check(Intel::queryComponent('plugin','../example','1.2')[0]==='unverified'&&$requests===1,'reject forged slug');
echo "Component maintenance and advisory contracts passed\n";
