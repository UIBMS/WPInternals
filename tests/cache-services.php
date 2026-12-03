<?php
// Isolated contracts. Probe mode is invoked only by our local protocol-fixture runner.
define('ABSPATH',dirname(__DIR__).'/');
$allowed=true;$multi=false;$option=array();$writes=0;$nonceValid=false;
function current_user_can($cap){return $GLOBALS['allowed']&&in_array($cap,array('manage_options','view_site_health_checks'),true);}
function is_multisite(){return $GLOBALS['multi'];}
function is_super_admin(){return false;}
function get_option($key,$default=array()){return $key==='wpi_cache_monitoring'?$GLOBALS['option']:$default;}
function update_option($key,$value,$autoload){if($key!=='wpi_cache_monitoring'||$autoload!==false)throw new RuntimeException('Unexpected option');$GLOBALS['option']=$value;++$GLOBALS['writes'];return true;}
function get_user_option($key){return array();}
function __($s,$d){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_url($s){return esc_html($s);}
function number_format_i18n($v,$d=0){return number_format($v,$d);}
function admin_url($p){return 'https://example.invalid/wp-admin/'.$p;}
function wp_nonce_field($a,$n,$r){echo '<input type="hidden" name="'.esc_html($n).'" value="fixture-nonce">';}
function check_admin_referer($action,$name){if(!$GLOBALS['nonceValid'])throw new RuntimeException('Nonce required');}
function expect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg."\n");exit(1);}}
require ABSPATH.'wp-internals/src/Diagnostics/Infrastructure.php';
require ABSPATH.'wp-internals/src/Diagnostics/CacheServices.php';
require ABSPATH.'wp-internals/src/Admin/InfrastructureSettings.php';
require ABSPATH.'wp-internals/src/Admin/Infrastructure.php';
use UIBMS\WPInternals\Diagnostics\CacheServices as C;
use UIBMS\WPInternals\Admin\InfrastructureSettings as S;
use UIBMS\WPInternals\Admin\Infrastructure as UI;
if(in_array($argv[1]??'',array('probe','probe-settings','probe-dashboard'),true)){
    $config=json_decode($argv[2],true,16,JSON_THROW_ON_ERROR);
    define('WPI_CACHE_ENDPOINTS',array($argv[3]=>$config));
    if($argv[1]==='probe-settings'){
        $nonceValid=true;$_SERVER['REQUEST_METHOD']='POST';
        $_POST=array('wpi_settings_action'=>'test_'.$argv[3],
            'wpi_cache_redis_mode'=>$argv[3]==='redis'?'manual':'disabled',
            'wpi_cache_memcached_mode'=>$argv[3]==='memcached'?'manual':'disabled');
        ob_start();S::render();$html=ob_get_clean();
        echo json_encode(array('markup'=>$html,'writes'=>$writes),JSON_THROW_ON_ERROR);exit;
    }
    if($argv[1]==='probe-dashboard'){
        $option=C::defaults();$option[$argv[3]]=array('mode'=>'manual','monitor'=>true);
        $data=array('time'=>gmdate('Y-m-d H:i:s').' UTC','cache'=>array('services'=>C::collect()));
        echo json_encode(array('markup'=>UI::payload($data,'full',S::defaults())['markup'],'writes'=>$writes),JSON_THROW_ON_ERROR);exit;
    }
    $r=C::probe($argv[3],'manual');
    echo json_encode($r,JSON_THROW_ON_ERROR);exit;
}
define('WP_REDIS_HOST','127.0.0.1');
define('WP_REDIS_PORT',6379);
define('WP_REDIS_PASSWORD',array('monitor','fixture-secret'));
define('WPI_CACHE_ENDPOINTS',array('redis'=>array('host'=>'127.0.0.1','port'=>6379,'password'=>'manual-secret')));
expect(C::defaults()['redis']===array('mode'=>'auto','monitor'=>false),'Automatic discovery, explicit network-monitor opt-in');
expect(C::availability('redis')===array('auto'=>true,'manual'=>true),'Trusted explicit source discovery');
expect(C::resolve('redis','auto')['username']==='monitor'&&C::resolve('redis','auto')['password']==='fixture-secret','Redis ACL credential shape supported');
expect(C::endpoint('redis',array('host'=>'example.invalid','port'=>6379,'password'=>'secret'))===null,'Remote plaintext credentials refused');
expect(C::endpoint('redis',array('host'=>'example.invalid','port'=>6379,'scheme'=>'tls','password'=>'secret'))!==null,'Verified TLS transport allowed');
expect(C::endpoint('redis',array('host'=>'/tmp/cache.sock','scheme'=>'unix'))!==null,'Approved Unix socket');
foreach(array('http://127.0.0.1','127.0.0.1:6379','127.1','foo@localhost','foo/bar','foo?secret=1',"127.0.0.1\n",'0.0.0.1/24') as $bad)expect(C::endpoint('redis',array('host'=>$bad))===null,'Malformed host rejected');
expect(C::endpoint('memcached',array('host'=>'127.0.0.1','password'=>'secret'))===null,'SASL not silently downgraded');
expect(C::endpoint('redis',array('host'=>'/tmp/../other.sock','scheme'=>'unix'))===null,'Socket traversal rejected');
expect(C::endpoint('redis',array('host'=>'127.0.0.1','port'=>'65536'))===null,'Invalid port');
$sample="# Server\r\nredis_version:7.0.15\r\nvalkey_version:8.1.0\r\nrun_id:private-id\r\nuptime_in_seconds:3600\r\n# Memory\r\nused_memory:1048576\r\nmaxmemory:0\r\nused_memory_peak:2097152\r\n# Stats\r\nkeyspace_hits:90\r\nkeyspace_misses:10\r\nevicted_keys:0\r\nexpired_keys:3\r\n# Clients\r\nconnected_clients:2\r\n# Keyspace\r\ndb0:keys=5,expires=2,avg_ttl=1\r\ndb1:keys=7,expires=3,avg_ttl=1\r\n";
$r=C::parseRedis($sample);
expect($r['engine']==='Valkey'&&$r['version']==='8.1.0'&&$r['items']===12.0&&$r['with_expiry']===5.0&&$r['limit']===0.0&&$r['evictions']===0.0,'Redis/Valkey metric semantics');
expect(strpos(json_encode($r),'private-id')===false&&strpos(json_encode($r),'db0')===false,'Aggregate only; discard private identifiers');
expect(!isset(C::parseRedis("redis_version:7.0.0\r\n")['items']),'Missing keyspace not zero');
expect(!isset(C::parseRedis("# Keyspace\r\ndb0:keys=invalid,expires=2\r\n")['items']),'Malformed keyspace not zero');
expect(C::parseRedis(str_repeat('x',65537))===array(),'Redis cap');
$m=C::parseMemcached("STAT version 1.6.25\r\nSTAT bytes 100\r\nSTAT limit_maxbytes 1000\r\nSTAT get_hits 9\r\nSTAT get_misses 1\r\nSTAT curr_items 0\r\nSTAT reclaimed 3\r\nSTAT evictions 0\r\nSTAT pid 42\r\nEND\r\n");
expect($m['engine']==='Memcached'&&$m['items']===0.0&&$m['reclaimed']===3.0&&!isset($m['pid'],$m['expired']),'Memcached expiration and zero distinction');
expect(C::parseMemcached("STAT bytes 100\r\n")===array(),'Reject truncated stats');
expect(C::collect()['redis']['status']==='not_tested','Default monitoring does not connect even with detected configuration');
$p=array('wpi_cache_redis_mode'=>'disabled','wpi_cache_redis_monitor'=>'1','wpi_cache_memcached_mode'=>'auto','wpi_cache_memcached_monitor'=>'1','host'=>'169.254.169.254','password'=>'do-not-store');
$parsed=C::parse($p);
expect($parsed===array('redis'=>array('mode'=>'disabled','monitor'=>false),'memcached'=>array('mode'=>'auto','monitor'=>true)),'Only allowed nonsecret preferences; disabled overrides monitor');
$x=$p;$x['wpi_cache_redis_mode']=array('auto');expect(C::parse($x)===null,'Forged mode rejected');
$_GET=array('wpi_settings_category'=>'integrations');$_SERVER['REQUEST_METHOD']='GET';$_POST=array();
ob_start();S::render();$html=ob_get_clean();expect($writes===0&&strpos($html,'wpi-cache-redis')!==false&&strpos($html,'fixture-secret')===false&&strpos($html,'manual-secret')===false,'Inert settings GET, no credentials rendered');
$_SERVER['REQUEST_METHOD']='POST';$_POST=$p+array('wpi_settings_action'=>'save_cache');
try{S::render();expect(false,'Nonce required');}catch(RuntimeException $e){expect($writes===0,'No mutation before nonce');}
$nonceValid=true;
ob_start();S::render();$html=ob_get_clean();expect($writes===1&&$option===$parsed&&strpos($html,'Site-wide cache monitoring preferences saved.')!==false,'Save site option only');
expect(C::collect()['redis']['status']==='disabled','Disabled service never probed');
$_POST['wpi_settings_action']='test_redis';ob_start();S::render();$html=ob_get_clean();expect($writes===1&&strpos($html,'Monitoring disabled')!==false,'Explicit test does not write or bypass disabled');
$allowed=false;expect(C::resolve('redis','auto')===null&&C::probe('redis','manual')['status']==='restricted','Permission checked before endpoint selection');
ob_start();S::render();$html=ob_get_clean();expect($writes===1&&strpos($html,'wpi-cache-redis')===false,'Unauthorized settings no connection controls');
$allowed=true;$multi=true;expect(C::probe('redis','manual')['status']==='restricted','Multisite site administrator restricted');
$multi=false;
$data=array('time'=>'2026-12-03 12:00:00 UTC','cache'=>array('services'=>array('redis'=>array('status'=>'connected','time'=>'2026-12-03 12:00:00 UTC','latency'=>0.25,'stats'=>$r),'memcached'=>array('status'=>'connected','stats'=>$m))));
$payload=UI::payload($data,'full',S::defaults());
expect(strpos($payload['markup'],'Valkey 8.1.0')!==false&&strpos($payload['markup'],'Memcached 1.6.25')!==false&&strpos($payload['markup'],'No configured limit')!==false,'Available-first rendered service data');
expect(strpos($payload['markup'],'fixture-secret')===false,'No credentials in full sample');
expect(strpos($payload['markup'],'data-infra-detail="redis-memory" open')!==false,'Redis memory detail opens by default');
expect(strpos($payload['markup'],'id="wpi-cache-pane-memcached"')!==false&&strpos($payload['markup'],'id="wpi-cache-pane-opcache"')!==false,'Shared service panes present');
$extra=C::parseRedis("# Memory\r\nmem_fragmentation_ratio:1.25\r\n# Stats\r\ninstantaneous_ops_per_sec:0\r\ninstantaneous_input_kbps:2.75\r\ninstantaneous_output_kbps:0.0\r\n# Clients\r\nblocked_clients:0\r\n");
expect($extra===array('fragmentation'=>1.25,'ops'=>0.0,'input_kbps'=>2.75,'output_kbps'=>0.0,'blocked'=>0.0),'Optional Redis fields and real zero');
expect(C::parseRedis("mem_fragmentation_ratio:NaN\r\ninstantaneous_input_kbps:1e6\r\n")===array(),'Malformed optional decimals rejected');
$op=\UIBMS\WPInternals\Diagnostics\Infrastructure::opcacheMeasurements(array('memory_usage'=>array('used_memory'=>64,'free_memory'=>30,'wasted_memory'=>6),'opcache_statistics'=>array('num_cached_scripts'=>7,'num_cached_keys'=>8,'max_cached_keys'=>64,'hits'=>90,'misses'=>10,'oom_restarts'=>0),'restart_pending'=>false,'cache_full'=>false,'jit'=>array('enabled'=>true,'on'=>false),'scripts'=>array('/private/path.php'=>array())));
expect($op['op_memory']['percent']===70.0&&$op['op_details']['wasted']===6.0&&$op['op_hits']===90.0&&$op['op_details']['restart_pending']===false&&$op['op_details']['jit_on']===false,'Native OPcache ratios, flags and counters');
expect(strpos(json_encode($op),'/private/path.php')===false,'No script paths retained');
$missingOp=\UIBMS\WPInternals\Diagnostics\Infrastructure::opcacheMeasurements(array('opcache_statistics'=>array('hits'=>0,'misses'=>0),'memory_usage'=>array('used_memory'=>0)));
expect(!isset($missingOp['op_memory'])&&$missingOp['op_hits']===null,'Missing memory denominators and zero request total unavailable');
$opMarkup=UI::payload(array('time'=>'2026-12-03 12:00:00 UTC','cache'=>$op+array('opcache'=>true)),'full',S::defaults())['markup'];
expect(strpos($opMarkup,'data-cache-indicator="Wasted memory"')!==false&&strpos($opMarkup,'data-cache-indicator="Memory occupied"')!==false,'OPcache visual ratios rendered');
ob_start();UI::connectionTestDetails('redis',array('status'=>'stats_partial','connection'=>'verified','authentication'=>'verified',
    'stats'=>array('memory'=>1048576,'hits'=>90,'misses'=>10,'evictions'=>0),'sections'=>array('memory'=>'partial','stats'=>'partial','server'=>'denied','clients'=>'not_reported','keyspace'=>'timeout')));
$details=ob_get_clean();
expect(strpos($details,'90.0%')!==false&&strpos($details,'1.0 MiB')!==false&&strpos($details,'Command not authorized by the service')!==false&&strpos($details,'Collection deadline or read timeout reached')!==false,'Immediate test measurements and safe partial failure explanations');
expect(strpos($details,'Unavailable readings (')!==false,'Unavailable fields remain separately disclosed');
echo "PASS: cache discovery, allowlisted endpoint/config validation, permission/nonce, explicit opt-in, nonsecret persistence, disabled/no-write tests, aggregate parsers and available-first render.\n";
