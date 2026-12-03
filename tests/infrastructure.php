<?php
// Isolated contracts: no external network, provider credentials or real WordPress changes.
define('ABSPATH', dirname(__DIR__).'/');
$allowed=true;$multi=false;$super=false;$calls=0;$actions=array();$scripts=array();$styles=array();
function current_user_can($cap){return $GLOBALS['allowed']&&in_array($cap,array('manage_options','view_site_health_checks'),true);}
function is_multisite(){return $GLOBALS['multi'];}
function is_super_admin(){return $GLOBALS['super'];}
function wp_using_ext_object_cache(){++$GLOBALS['calls'];return true;}
function is_plugin_active($file){return $file==='redis-cache/redis-cache.php';}
function __($s,$domain){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function number_format_i18n($v,$n=0){return number_format($v,$n);}
function admin_url($p){return 'https://example.invalid/wp-admin/'.$p;}
function esc_url($s){return esc_html($s);}
function wp_nonce_field($action,$name,$referer){expect($action==='wpi_infra_snapshot'&&$name==='wpi_infra_nonce'&&!$referer,'Scoped nonce field');echo '<input name="wpi_infra_nonce" value="fixture" type="hidden">';}
function check_admin_referer($action,$name){throw new RuntimeException('Invalid fixture nonce');}
function add_menu_page(...$args){return 'toplevel_page_wp-internals';}
function add_action($name,$callback){$GLOBALS['actions'][$name][]=$callback;}
function plugins_url($path,$file){return 'https://example.invalid/wp-content/plugins/wp-internals/'.$path;}
function wp_enqueue_style($id,...$args){$GLOBALS['styles'][]=$id;}
function wp_enqueue_script($id,$path,$deps,$version,$footer){$GLOBALS['scripts'][]=array($id,$path,$deps,$version,$footer);}
function expect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg."\n");exit(1);}}
require ABSPATH.'wp-internals/src/Diagnostics/Infrastructure.php';
require ABSPATH.'wp-internals/src/Admin/Infrastructure.php';
require ABSPATH.'wp-internals/src/Admin/Menu.php';
use UIBMS\WPInternals\Diagnostics\Infrastructure as C;
use UIBMS\WPInternals\Admin\Infrastructure as UI;
use UIBMS\WPInternals\Admin\Menu;
expect(C::number('0')===0.0&&C::number("32\n")===32.0&&C::number('max')===null&&C::number('-1')===null&&C::number('1e10')===null,'Strict numeric values and unlimited sentinel');
expect(C::percent(0,100)===0.0&&C::percent(1,0)===null&&C::percent(12,10)===120.0,'Zero, unavailable denominator and over-limit values');
expect(C::pairs("MemTotal: 1024 kB\nMemAvailable: 512 kB\nSwapTotal: 0 kB\nusage_usec 125\n")===array('MemTotal'=>1048576.0,'MemAvailable'=>524288.0,'SwapTotal'=>0.0,'usage_usec'=>125.0),'OS and cgroup counters; correct binary units');
$a=C::cpuCounters("cpu  100 0 30 500 20 2 3 1 10 0\ncpu0 50 0 15 250 10 1 1 0\n");
$b=C::cpuCounters("cpu  110 0 35 525 25 2 3 1 11 0\n");
expect(abs(C::cpuPercent($a,$b)-100*15/45)<0.001,'Two-sample CPU calculation; guest time not counted twice');
expect(C::cpuCounters("cpu garbage\n")===null&&C::cpuPercent($a,$a)===null&&C::cpuPercent($b,$a)===null,'Malformed and reset CPU counters are unavailable');
expect(C::quota("200000 100000\n")===2.0&&C::quota("50000 100000\n")===0.5&&C::quota("max 100000\n")===null,'Local cgroup CPU quota');
$net=C::networkCounters("Inter-| Receive | Transmit\n eth0: 100 1 0 0 0 0 0 0 200 1 0 0 0 0 0 0\n lo: 999 1 0 0 0 0 0 0 999 1 0 0 0 0 0 0\n");
expect($net===array(100.0,200.0,1),'Aggregate network counts; loopback excluded');
$io=C::ioCounters("8:0 rbytes=1024 wbytes=512 rios=2 wios=3 dbytes=0 dios=0\n");
expect($io===array(1536.0,5.0,1),'Cgroup I/O bytes and operations');
expect(C::rates(array(100,200,1),array(150,300,1),0.5)===array(100.0,200.0)&&C::rates(array(100,200,1),array(99,300,1),0.5)===null&&C::rates(array(100,200,1),array(150,300,2),0.5)===null,'Bounded interval rates; reset or changed device count unavailable');
$allowed=false;expect(C::collect()===array()&&$calls===0,'Capability checked before collection');
$allowed=true;$multi=true;expect(C::collect()===array()&&$calls===0,'Multisite ordinary site administrator cannot observe shared host resources');$multi=false;
$_SERVER['REQUEST_METHOD']='GET';ob_start();UI::render();$html=ob_get_clean();expect($calls===0&&strpos($html,'No snapshot loaded')!==false,'No implicit collection on GET');
expect(substr_count($html,'class="wpi-infra-choice"')===7,'Seven category routes');
$_SERVER['REQUEST_METHOD']='POST';$_POST=array('wpi_infra_action'=>'refresh');
try{UI::render();expect(false,'Invalid nonce must fail');}catch(RuntimeException $e){expect($calls===0,'Nonce checked before collector');}
$_POST=array();$_SERVER['REQUEST_METHOD']='GET';
$data=C::collect();expect($calls===1&&isset($data['time'])&&$data['cache']['external']===true&&in_array('Redis Object Cache',$data['cache']['integration'],true),'Real runtime collection and integration clue');
expect(!isset($data['survey'])&&strpos(json_encode($data),'redis-cache/redis-cache.php')===false,'No default file survey or raw plugin path retained');
foreach(array('cpu','memory','swap','disk','cg_cpu','cg_memory','cg_processes') as $key){if(isset($data[$key])){expect(isset($data[$key]['scope'],$data[$key]['source'],$data[$key]['state']),'Source and scope retained');expect($data[$key]['percent']===null||(is_finite($data[$key]['percent'])&&$data[$key]['percent']>=0),'No invalid percentage');}}
$base=sys_get_temp_dir().'/wpi-infra-'.bin2hex(random_bytes(6));mkdir($base);mkdir($base.'/uploads');mkdir($base.'/plugins');mkdir($base.'/plugins/sub');
file_put_contents($base.'/uploads/a.txt','12345');file_put_contents($base.'/plugins/sub/b.txt','1234567');
$link=@symlink($base.'/plugins',$base.'/uploads/symlink');
try{
    $survey=C::surveyRoots(array('uploads'=>$base.'/uploads','plugins'=>$base.'/plugins','nested'=>$base.'/plugins/sub','outside'=>dirname($base)),$base,100,1.0);
    expect($survey['files']===2&&$survey['categories']['uploads']['bytes']===5&&$survey['categories']['plugins']['bytes']===7,'No duplicate counting or symlink traversal');
    expect($survey['categories']['nested']['state']==='not_measured'&&$survey['categories']['outside']['state']==='not_measured','Overlapping and external roots excluded');
    $limited=C::surveyRoots(array('uploads'=>$base.'/uploads'),$base,1,1.0);
    expect($limited['entries']<=1&&$limited['partial'],'Entry budget and partial state');
    expect(strpos(json_encode($survey),$base)===false,'No paths in survey results');
} finally {if($link)unlink($base.'/uploads/symlink');unlink($base.'/uploads/a.txt');unlink($base.'/plugins/sub/b.txt');rmdir($base.'/uploads');rmdir($base.'/plugins/sub');rmdir($base.'/plugins');rmdir($base);}
Menu::register(ABSPATH.'wp-internals/wp-internals.php');
$enqueue=$actions['admin_enqueue_scripts'][0];
$_GET['wpi_view']='overview';$enqueue('toplevel_page_wp-internals');expect(!$scripts,'No live-view assets on other WP Internals screens');
$_GET['wpi_view']='infrastructure';$enqueue('index.php');expect(!$scripts,'No live-view assets on unrelated admin screens');
$allowed=false;$enqueue('toplevel_page_wp-internals');expect(!$scripts,'No script without capability');
$allowed=true;$enqueue('toplevel_page_wp-internals');expect(count($scripts)===1&&$scripts[0][0]==='wp-internals-infrastructure'&&$scripts[0][3]===Menu::VERSION&&$scripts[0][4]===true,'Only scoped footer script on infrastructure route');
echo "PASS: infrastructure authorization, GET/nonce guards, real snapshot, scopes, CPU/memory/network/cgroup parsers, bounded survey and admin-only assets.\n";
