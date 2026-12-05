<?php
/** Native maintenance and provider isolation against disposable WordPress only. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required');
global $wpdb;
if($wpdb->prefix!=='wpi_components_'||is_multisite())throw new RuntimeException('Unexpected fixture scope');
$root=WP_PLUGIN_DIR.'/wp-internals/src/';
require_once $root.'Diagnostics/Service.php';
require_once $root.'Diagnostics/ComponentAdvisory.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/class-pclzip.php';
use UIBMS\WPInternals\Diagnostics\ComponentWork as Work;
use UIBMS\WPInternals\Diagnostics\ComponentAdvisory as Advisory;
use UIBMS\WPInternals\Diagnostics\Service as D;
function mw($ok,$label){if(!$ok)throw new RuntimeException($label);}
$admin=get_user_by('login','ciadmin');$reader=get_user_by('login','cireader');wp_set_current_user($admin->ID);
$plugin='wpi-fixture-active/main.php';$theme='wpi-fixture-parent';
$pu='https://example.invalid/plugin-fixture.zip';$tu='https://example.invalid/theme-fixture.zip';
$pc=(object)array('last_checked'=>time(),'checked'=>array($plugin=>'1.0.0'),'response'=>array($plugin=>(object)array('plugin'=>$plugin,'slug'=>'wpi-fixture-active','id'=>'w.org/plugins/wpi-fixture-active','new_version'=>'1.1.0','package'=>$pu)));
$tc=(object)array('last_checked'=>time(),'checked'=>array($theme=>'1.0.0'),'response'=>array($theme=>array('theme'=>$theme,'url'=>'https://wordpress.org/themes/wpi-fixture-parent/','new_version'=>'1.1.0','package'=>$tu)));
set_site_transient('update_plugins',$pc);set_site_transient('update_themes',$tc);
foreach(array('components.plugins','components.themes','components.updates') as $id)mw(D::run($id)==='saved','Refresh fixture inventory '.$id);
$worktable=$wpdb->prefix.'uibms_wpi_compwork';
mw(Work::perform('components.plugins','auto',array(str_repeat('f',64)))==='restricted','Forged selection');
mw($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($worktable)))===null,'No eager or forged work schema');
$pid=hash('sha256','plugin:'.$plugin);$tid=hash('sha256','theme:'.$theme);
function controls($id){return Work::controls($id,Work::current($id));}
wp_set_current_user($reader->ID);mw(!Work::allowed('components.plugins')&&!Advisory::allowed(),'Subscriber denied');wp_set_current_user($admin->ID);
add_filter('plugins_auto_update_enabled','__return_true');add_filter('themes_auto_update_enabled','__return_true');
update_site_option('auto_update_plugins',array('wpi-fixture-idle/main.php'));
update_site_option('auto_update_themes',array());
$p=controls('components.plugins')[$pid];mw(is_string($p['auto_token']),'Plugin auto token');
mw(Work::perform('components.plugins','auto',array($p['auto_token']))==='saved','Enable native plugin preference');
mw(in_array($plugin,get_site_option('auto_update_plugins'),true),'Native stored plugin preference');
mw(Work::perform('components.plugins','auto',array($p['auto_token']))==='restricted','Stale toggle token');
$p=controls('components.plugins')[$pid];mw(Work::perform('components.plugins','auto',array($p['auto_token']))==='saved','Disable native plugin preference');
mw(array_values(get_site_option('auto_update_plugins'))===array('wpi-fixture-idle/main.php'),'Unrelated preference unchanged');
$t=controls('components.themes')[$tid];mw(Work::perform('components.themes','auto',array($t['auto_token']))==='saved','Enable native theme preference');
mw(in_array($theme,get_site_option('auto_update_themes'),true),'Native theme preference');
$t=controls('components.themes')[$tid];mw(Work::perform('components.themes','auto',array($t['auto_token']))==='saved','Disable native theme preference');
$requests=0;$unavailable=false;
add_filter('pre_http_request',static function($pre,$args,$url)use(&$requests,&$unavailable){
    if(strpos($url,'https://www.wpvulnerability.net/')!==0)return $pre;
    $slugs=array('https://www.wpvulnerability.net/plugin/wpi-fixture-active/'=>'wpi-fixture-active','https://www.wpvulnerability.net/theme/wpi-fixture-parent/'=>'wpi-fixture-parent');
    if(!isset($slugs[$url]))throw new RuntimeException('Unexpected component provider identity');
    ++$requests;if($unavailable)return new WP_Error('fixture_unavailable');
    $entry=array('name'=>'Fixture advisory','operator'=>array('max_operator'=>'lt','max_version'=>'1.1.0'),'source'=>array('CVE-2025-12345'=>'https://www.cve.org/CVERecord?id=CVE-2025-12345'));
    return array('headers'=>array(),'body'=>json_encode(array('error'=>0,'updated'=>time(),'data'=>array('slug'=>$slugs[$url],'vulnerability'=>$slugs[$url]==='wpi-fixture-active'?array($entry):array()))),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
},99,3);
$c=Advisory::candidates();$tokens=array();foreach($c as $token=>$item)if(in_array($item['row']['id'],array($plugin,$theme),true))$tokens[$item['row']['id']]=$token;
mw(count($tokens)===2,'Exact fixture advisory identities');
foreach($tokens as $token)mw(Advisory::scan($token)==='saved','Native advisory request');
mw($requests===2&&Advisory::scan($tokens[$plugin])==='cached'&&$requests===2,'Cooldown and one request per component');
$key=Advisory::key($c[$tokens[$plugin]]['row']);$read=Advisory::read();
mw($read['latest'][$key]['total']===1&&$read['usable'][$key]['total']===1,'Retained matching advisory');
mw(Work::store()->exclusive(static function($s)use($key){$r=$s->get('advisory_latest');$r['rows'][$key]['at']=time()-61;$s->put('advisory_latest',$r);return 'saved';})==='saved','Age disposable attempt');
$unavailable=true;mw(Advisory::scan($tokens[$plugin])==='unreachable','Provider outage');
$read=Advisory::read();mw($read['latest'][$key]['state']==='unreachable'&&$read['usable'][$key]['total']===1,'Earlier usable evidence preserved');
$dir=$args[0]??'';mw(is_dir($dir),'Disposable archive directory');
foreach(array('wpi-fixture-active','wpi-fixture-parent') as $slug){
    mkdir($dir.'/'.$slug);
    if($slug==='wpi-fixture-active')file_put_contents($dir.'/'.$slug.'/main.php',"<?php\n/*\nPlugin Name: DIA Fixture Active\nVersion: 1.1.0\nRequires at least: 6.4\nRequires PHP: 7.4\n*/\n");
    else{mkdir($dir.'/'.$slug.'/templates');file_put_contents($dir.'/'.$slug.'/style.css',"/*\nTheme Name: DIA Fixture Parent\nVersion: 1.1.0\n*/\n");file_put_contents($dir.'/'.$slug.'/templates/index.html','<!-- wp:paragraph --><p>Fixture</p><!-- /wp:paragraph -->');}
    $zip=new PclZip($dir.'/'.$slug.'.zip');mw($zip->create($dir.'/'.$slug,PCLZIP_OPT_REMOVE_PATH,$dir)!==0,'Native fixture ZIP');
}
if(!defined('FS_METHOD'))define('FS_METHOD','direct');
$fail=true;$downloads=array();
add_filter('upgrader_pre_download',static function($reply,$package)use($dir,$pu,$tu,&$fail,&$downloads){
    if(!in_array($package,array($pu,$tu),true))return new WP_Error('unexpected_fixture_download');
    $downloads[]=$package;if($fail)return new WP_Error('fixture_download_failure');
    $path=tempnam($dir,'download-');copy($dir.'/'.($package===$pu?'wpi-fixture-active':'wpi-fixture-parent').'.zip',$path);return $path;
},99,2);
$all=controls('components.updates');$p=$all[$pid];$t=$all[$tid];
mw(is_string($p['update_token'])&&is_string($t['update_token']),'Exact native package offers');
mw(Work::perform('components.updates','update',array($p['update_token'],$t['update_token']))==='failed'&&$downloads===array($pu),'Failed first update stops batch');
$fail=false;set_site_transient('update_plugins',$pc);set_site_transient('update_themes',$tc);
$all=controls('components.updates');mw(Work::perform('components.updates','update',array($all[$pid]['update_token']))==='saved','Native plugin ZIP update');
mw(get_plugins()[$plugin]['Version']==='1.1.0'&&is_plugin_active($plugin),'Plugin version and activation verified');
set_site_transient('update_themes',$tc);
$all=controls('components.updates');mw(Work::perform('components.updates','update',array($all[$tid]['update_token']))==='saved','Native theme ZIP update');
mw(wp_get_theme($theme)->get('Version')==='1.1.0'&&get_option('stylesheet')==='wpi-fixture-child'&&get_option('template')===$theme,'Theme version and activation verified');
mw(count(Work::audit())>=7,'Operation ledger retained');
echo "PASS: DIA-06 native component preferences, exact plugin/theme ZIP updates, stop on failure, provider isolation and evidence retention.\n";
