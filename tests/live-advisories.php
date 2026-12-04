<?php
// Fixed public probe. Output only enumerated reasons and field types/counts.
define('ABSPATH',__DIR__.'/');
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_strip_all_tags($text,$breaks=false){return strip_tags($text);}
function wp_check_invalid_utf8($text,$strip=false){return preg_match('//u',$text)?$text:'';}
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreIntelligence.php';
use UIBMS\WPInternals\Diagnostics\CoreIntelligence;
$body=stream_get_contents(STDIN,CoreIntelligence::MAX_RESPONSE+1);
list($reason,$data)=CoreIntelligence::decodeProviderBody($body);
$version=$argv[2]??'6.4.3';$provider=$argv[1]??'';$start=(int)($argv[3]??0);
if($reason===null&&$provider==='wpvulnerability')$reason=CoreIntelligence::wpvIssue($data,$version);
$r=$reason!==null?null:($provider==='nvd'?CoreIntelligence::parseNvd($data,$version,'public-ci',$start):CoreIntelligence::parseVulnerabilities($data,$version,'public-ci'));
$shape=array();
foreach(array('error','updated','data','totalResults','startIndex','vulnerabilities') as $key)$shape[$key]=is_array($data)&&array_key_exists($key,$data)?gettype($data[$key]):'absent';
foreach(array('core','version','vulnerability') as $key)$shape['data_'.$key]=isset($data['data'])&&is_array($data['data'])&&array_key_exists($key,$data['data'])?gettype($data['data'][$key]):'absent';
echo json_encode(array('state'=>$r===null?CoreIntelligence::providerIssueState($reason):(CoreIntelligence::usable($r)?'parsed':(!empty($r['fresh'])?'partial':'stale')),'reason'=>$reason??($r===null?'invalid_nvd_page':null),'records'=>$r===null?null:count($r['advisories']),'malformed'=>$r['malformed']??null,'total'=>$r['provider_total']??null,'received'=>$r['received']??null,'shape'=>$shape)).PHP_EOL;
