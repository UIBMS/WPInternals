<?php
// CI-only parser probe; no WordPress credentials or external requests in PHP.
define('ABSPATH',__DIR__.'/');
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_strip_all_tags($text,$breaks=false){return strip_tags($text);}
function wp_check_invalid_utf8($text,$strip=false){return preg_match('//u',$text)?$text:'';}
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreIntelligence.php';
use UIBMS\WPInternals\Diagnostics\CoreIntelligence;
$body=stream_get_contents(STDIN,CoreIntelligence::MAX_RESPONSE+1);
$data=strlen($body)<CoreIntelligence::MAX_RESPONSE?json_decode($body,true,16):null;
$version='6.4.3';$provider=$argv[1]??'';
$r=is_array($data)?($provider==='nvd'?CoreIntelligence::parseNvd($data,$version,'public-ci'):CoreIntelligence::parseVulnerabilities($data,$version,'public-ci')):null;
echo json_encode(array('state'=>$r===null?'invalid_response':(CoreIntelligence::usable($r)?'parsed':(!empty($r['fresh'])?'partial':'stale')),'records'=>$r===null?null:count($r['advisories']),'malformed'=>$r['malformed']??null,'top_level_keys'=>is_array($data)?array_slice(array_keys($data),0,12):array())).PHP_EOL;
