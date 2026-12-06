<?php
// Isolated contracts: no external network, provider credentials or real WordPress changes.
define('ABSPATH', dirname(__DIR__).'/');
$allowed=true;$multi=false;$super=false;$calls=0;$actions=array();$scripts=array();$styles=array();$prefs=array();$writes=0;$nonceValid=false;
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
function wp_nonce_field($action,$name,$referer){expect((($action==='wpi_infra_snapshot'&&$name==='wpi_infra_nonce')||($action==='wpi_infrastructure_settings'&&$name==='wpi_settings_nonce'))&&!$referer,'Scoped nonce field');echo '<input name="'.esc_html($name).'" value="fixture" type="hidden">';}
function check_admin_referer($action,$name){if(!$GLOBALS['nonceValid'])throw new RuntimeException('Invalid fixture nonce');}
function get_current_user_id(){return 42;}
function get_user_option($key){expect($key==='wpi_infrastructure_preferences','Only dedicated user option');return $GLOBALS['prefs'];}
function update_user_option($user,$key,$value,$global){expect($user===42&&$key==='wpi_infrastructure_preferences'&&$global===false,'Only current site-specific user option');$GLOBALS['prefs']=$value;++$GLOBALS['writes'];return true;}
class JsonResponse extends RuntimeException { public $data;public $success;public function __construct($success,$data,$code){parent::__construct('JSON',$code);$this->success=$success;$this->data=$data;} }
function wp_send_json_error($data,$code=200){throw new JsonResponse(false,$data,$code);}
function wp_send_json_success($data,$code=200){throw new JsonResponse(true,$data,$code);}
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
use UIBMS\WPInternals\Admin\InfrastructureSettings as S;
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
$_GET['wpi_view']='overview';$scripts=array();$enqueue('toplevel_page_wp-internals');expect(count($scripts)===1&&$scripts[0][0]==='wp-internals-navigation','Only navigation asset on Overview');
$_GET['wpi_view']='infrastructure';$scripts=array();$enqueue('index.php');expect(!$scripts,'No WP Internals assets on unrelated admin screens');
$allowed=false;$enqueue('toplevel_page_wp-internals');expect(!$scripts,'No script without capability');
$allowed=true;$enqueue('toplevel_page_wp-internals');expect(count($scripts)===2&&$scripts[0][0]==='wp-internals-navigation'&&$scripts[1][0]==='wp-internals-infrastructure'&&$scripts[1][2]===array('wp-internals-navigation')&&$scripts[1][3]===Menu::VERSION&&$scripts[1][4]===true,'Navigation plus scoped infrastructure footer script');
expect(S::defaults()===array('live'=>true,'interval'=>30,'missing_open'=>false),'Approved defaults');
expect(S::validInterval(1)&&S::validInterval(359999)&&!S::validInterval(0)&&!S::validInterval(360000)&&!S::validInterval('1'),'Strict duration bound');
$p=array('wpi_duration_hours'=>'00','wpi_duration_minutes'=>'00','wpi_duration_seconds'=>'01','wpi_default_live'=>'1','wpi_missing_open'=>'1');
expect(S::parse($p)===array('live'=>true,'interval'=>1,'missing_open'=>true),'One-second user preference');
foreach(array('0','-1','1e1','60','1.5',array('1')) as $bad){$x=$p;$x['wpi_duration_seconds']=$bad;expect(S::parse($x)===null,'Reject invalid seconds');}
$x=$p;$x['wpi_duration_hours']='99';$x['wpi_duration_minutes']='59';$x['wpi_duration_seconds']='59';expect(S::parse($x)['interval']===359999,'Maximum valid duration');
$x=$p;$x['wpi_default_live']=array('1');expect(S::parse($x)===null,'Reject forged preference');
expect(S::normalize(array('live'=>'false','interval'=>0,'missing_open'=>3))===S::defaults(),'Invalid stored preferences fall back');
$mp='UIBMS\\WPInternals\\Admin\\MonitoringPreferences';
expect($mp::defaults()['php']===array('live'=>false,'interval'=>30),'PHP opt-in defaults');
expect($mp::normalize(array('live'=>false,'interval'=>27,'missing_open'=>true))===array('live'=>false,'interval'=>27,'missing_open'=>true,'php'=>array('live'=>false,'interval'=>30)),'Legacy settings preserved without migration');
expect($mp::normalize(array('php'=>array('live'=>'1','interval'=>0)))===$mp::defaults(),'Invalid PHP persisted profile fails closed');
$_SERVER['REQUEST_METHOD']='GET';$_POST=array();ob_start();S::render();$settings=ob_get_clean();expect($writes===0&&strpos($settings,'wpi-settings-heading')!==false,'Settings GET no write');
$_SERVER['REQUEST_METHOD']='POST';$_POST=$p+array('wpi_settings_action'=>'save');
try{S::render();expect(false,'Settings nonce required');}catch(RuntimeException $e){expect($writes===0,'No settings mutation before nonce');}
$nonceValid=true;ob_start();S::render();$settings=ob_get_clean();expect($writes===1&&S::read()['interval']===1&&strpos($settings,'Preferences saved.')!==false,'Authorized per-admin save');
$allowed=false;ob_start();S::render();ob_end_clean();expect($writes===1,'Unauthorized settings save blocked');$allowed=true;
$_POST=array('wpi_settings_action'=>'restore');ob_start();S::render();ob_end_clean();expect($writes===2&&S::read()===S::defaults(),'Explicit restore defaults');
// Combined save is atomic, remains personal, and preserves legacy values.
$_POST=$p+array('wpi_settings_action'=>'save','wpi_php_duration_hours'=>'00','wpi_php_duration_minutes'=>'02','wpi_php_duration_seconds'=>'17','wpi_php_default_live'=>'1');
ob_start();S::render();$settings=ob_get_clean();
expect($writes===3&&$mp::read()['php']===array('live'=>true,'interval'=>137)&&S::read()['interval']===1,'Independent monitoring profiles saved');
expect(strpos($settings,'name="wpi_php_default_live" value="1"')!==false,'Legacy personal preference retained for rollback');
$good=$_POST;$beforePrefs=$prefs;
foreach(array('60','0.5',array('17')) as $bad){$_POST=$good;$_POST['wpi_php_duration_seconds']=$bad;ob_start();S::render();ob_end_clean();expect($writes===3&&$prefs===$beforePrefs,'Invalid PHP duration rejects complete save');}
$_POST=$good;unset($_POST['wpi_php_duration_minutes']);ob_start();S::render();ob_end_clean();expect($writes===3&&$prefs===$beforePrefs,'Partial PHP profile rejected');
$_POST=$good;$_POST['wpi_php_default_live']=array('1');ob_start();S::render();ob_end_clean();expect($writes===3&&$prefs===$beforePrefs,'Forged PHP boolean rejected');
$_POST=$good;$multi=true;$super=false;ob_start();S::render();ob_end_clean();expect($writes===3&&$mp::read()===$mp::defaults(),'Multisite ordinary admin cannot read or save host monitoring preferences');$multi=false;
$_POST=$p+array('wpi_settings_action'=>'save');$_POST['wpi_duration_seconds']='07';ob_start();S::render();ob_end_clean();expect($writes===4&&S::read()['interval']===7&&$mp::read()['php']['interval']===137,'Legacy open form preserves PHP profile');
$_POST=$good;unset($_POST['wpi_php_default_live']);$_POST['wpi_php_duration_hours']='99';$_POST['wpi_php_duration_minutes']='59';$_POST['wpi_php_duration_seconds']='59';
ob_start();S::render();ob_end_clean();expect($writes===5&&$mp::read()['php']===array('live'=>false,'interval'=>359999),'Maximum PHP duration and explicit opt-out');
$_POST=$good;$_POST['wpi_php_duration_minutes']='00';$_POST['wpi_php_duration_seconds']='01';ob_start();S::render();ob_end_clean();expect($writes===6&&$mp::read()['php']['interval']===1,'One-second PHP duration');
$_POST=array('wpi_settings_action'=>'restore');ob_start();S::render();ob_end_clean();expect($writes===7&&$mp::read()===$mp::defaults(),'Restore resets both profiles safely');
$_SERVER['REQUEST_METHOD']='GET';$_POST=array();
$before=$calls;$fast=C::collect(true,true);expect($calls===$before&&isset($fast['time'])&&$fast['cache']===array()&&$fast['survey']===null&&$fast['disk']===null&&$fast['network']===null&&$fast['io']===null,'Fast compute collection skips cache, disk, network and survey');
$payload=UI::payload($fast,'fast',S::defaults());expect(isset($payload['gauges']['cpu'],$payload['gauges']['memory'],$payload['gauges']['swap'])&&!isset($payload['markup']),'Fast fragment excludes full dashboard');
$payload=UI::payload($data,'full',S::defaults());expect(strpos($payload['markup'],'class="wpi-infra-tech-table"')!==false&&strpos($payload['markup'],'Unavailable readings (')!==false,'Available-first technical table and disclosure');
// Deterministic scope contract: a nearly full shared filesystem is not an account quota.
$scoped=array('time'=>'2026-12-03 12:00:00 UTC','cores'=>32,
    'cpu'=>C::metric('Visible OS','fixture',null,null,88.0),
    'memory'=>C::metric('Visible OS','fixture',90,100,90.0),
    'disk'=>C::metric('WordPress filesystem','fixture',90,100,90.0),
    'survey'=>array('files'=>142,'entries'=>200,'partial'=>true,'categories'=>array()));
$html=UI::payload($scoped,'full',S::defaults())['markup'];
expect(strpos($html,'Hosting account quotas</small><strong>Not collected')!==false,'No inferred provider account allowance');
expect(strpos($html,'Filesystem capacity unavailable (WordPress filesystem)')!==false&&strpos($html,'not verified hosting-account quotas')!==false,'Filesystem warning carries explicit scope');
expect(strpos($html,'Memory (Visible OS)')!==false&&strpos($html,'CPU sample (Visible OS)')!==false,'OS warning scope preserved');
expect(strpos($html,'Account inode utilization')!==false&&strpos($html,'Filesystem inode utilization')!==false&&strpos($html,'142 files observed')!==false,'Inode scopes distinct from manual file inventory');
expect(strpos($html,'Unavailable / total bytes')!==false&&strpos($html,'Not collected')!==false,'Filesystem ratio semantics and missing account data explained');
$scoped['cg_cpu']=C::metric('Current cgroup','fixture',1.7,2,85.0);
$scoped['cg_memory']=C::metric('Current cgroup','fixture',90,100,90.0);
$html=UI::payload($scoped,'full',S::defaults())['markup'];
expect(strpos($html,'CPU sample (Current cgroup)')!==false&&strpos($html,'Memory (Current cgroup)')!==false,'Local cgroup warning scope preserved');
expect(strpos($html,'Account resource limits</small><strong>Not collected')!==false,'Cgroup local limits not relabelled as account quotas');
$fastScoped=UI::payload($scoped,'fast',S::defaults());
expect($fastScoped['sample']['cpuScope']==='Current cgroup'&&$fastScoped['sample']['memoryScope']==='Current cgroup'&&count($fastScoped['gauges'])===3&&!isset($fastScoped['markup']),'Fast samples preserve exact scope and fragment shape');
$allowed=false;try{UI::handleSample();expect(false,'Unauthorized endpoint');}catch(JsonResponse $e){expect(!$e->success&&$e->getCode()===403,'Denied sample endpoint');}$allowed=true;
try{UI::handleSample();expect(false,'GET endpoint denied');}catch(JsonResponse $e){expect($e->getCode()===405,'Sample POST only');}
$_SERVER['REQUEST_METHOD']='POST';$_POST=array('wpi_infra_sample'=>'fast');$nonceValid=false;
try{UI::handleSample();expect(false,'Invalid sample nonce');}catch(RuntimeException $e){expect(!($e instanceof JsonResponse)&&$calls===$before,'Nonce guard before sampler');}
$nonceValid=true;$_POST['wpi_infra_sample']=array('fast');
try{UI::handleSample();expect(false,'Forged mode');}catch(JsonResponse $e){expect($e->getCode()===400,'Strict sample allowlist');}
$_POST['wpi_infra_sample']='fast';
try{UI::handleSample();expect(false,'Sample must emit JSON');}catch(JsonResponse $e){expect($e->success&&$e->data['mode']==='fast'&&$calls===$before,'Authorized compute sample');}
$_GET['wpi_view']='settings';$scripts=array();$enqueue('toplevel_page_wp-internals');expect(count($scripts)===1&&$scripts[0][0]==='wp-internals-navigation','No monitoring script on Settings');
$settingsClass='UIBMS\\WPInternals\\Admin\\Settings';
expect($settingsClass::isAutomation(array('wpi_view'=>'automation'))&&$settingsClass::isAutomation(array('wpi_view'=>'settings','wpi_settings_category'=>'automation')),'Legacy and canonical automation routes');
expect(!$settingsClass::isAutomation(array('wpi_view'=>'settings','wpi_settings_category'=>array('automation')))&&!$settingsClass::isAutomation(array('wpi_view'=>'overview','wpi_settings_category'=>'automation')),'Reject non-scalar and unrelated route');
expect(strpos($settingsClass::url('automation','notifications'),'wpi_view=settings&wpi_settings_category=automation&wpi_tab=notifications')!==false,'Canonical notifications URL');
$multi=true;$super=false;
expect(!$settingsClass::infrastructureAllowed()&&current_user_can('manage_options'),'Ordinary multisite settings gate remains separate');
$super=true;expect($settingsClass::infrastructureAllowed(),'Super administrator retains Infrastructure settings');$multi=false;$super=false;
$_GET=array('wpi_view'=>'settings','wpi_settings_category'=>'automation');$scripts=array();$enqueue('toplevel_page_wp-internals');expect(count($scripts)===1&&$scripts[0][0]==='wp-internals-navigation','No monitoring script on relocated Automation');
echo "PASS: infrastructure parsers, permissions, bounded surveys, typed availability, settings/nonce/restore, fast sample isolation and scoped assets.\n";
