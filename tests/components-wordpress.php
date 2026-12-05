<?php
/** Actual disposable WordPress components, retention, authorization and history. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required');
global $wpdb;
if(!preg_match('/\Awpi_(components|ms_directory|ms_subdomain)_\z/D',$wpdb->prefix))throw new RuntimeException('Unexpected fixture prefix');
function cw($ok,string $label): void{if(!$ok)throw new RuntimeException($label);}
$phase=$args[0]??'';$root=WP_PLUGIN_DIR.'/wp-internals/src/';
if($phase==='fixtures'){
    require_once ABSPATH.'wp-admin/includes/plugin.php';
    $admin=get_user_by('login','ciadmin');wp_set_current_user($admin->ID);
    mkdir(WP_PLUGIN_DIR.'/wpi-fixture-active');mkdir(WP_PLUGIN_DIR.'/wpi-fixture-idle');
    file_put_contents(WP_PLUGIN_DIR.'/wpi-fixture-active/main.php',"<?php\n/*\nPlugin Name: DIA Fixture Active\nVersion: 1.0.0\nRequires at least: 6.4\nRequires PHP: 7.4\n*/\n");
    file_put_contents(WP_PLUGIN_DIR.'/wpi-fixture-active/data.txt','PRIVATE_COMPONENT_CONTENT_FIXTURE');
    file_put_contents(WP_PLUGIN_DIR.'/wpi-fixture-idle/main.php',"<?php\n/*\nPlugin Name: DIA Fixture Inactive\nVersion: 1.0.0\nRequires at least: 6.4\nRequires PHP: 99.0\nRequires Plugins: wpi-fixture-missing\n*/\ndefine('WPI_INACTIVE_FIXTURE_EXECUTED',true);\n");
    file_put_contents(WP_PLUGIN_DIR.'/wpi-fixture-single.php',"<?php\n/*\nPlugin Name: DIA Fixture Single\nVersion: 1.0.0\n*/\n");
    cw(activate_plugin('wpi-fixture-active/main.php')===null,'Actual native fixture activation');
    file_put_contents(WPMU_PLUGIN_DIR.'/wpi-fixture-mu.php',"<?php\n/*\nPlugin Name: DIA Fixture MU\nVersion: 1.0.0\n*/\n");
    file_put_contents(WP_CONTENT_DIR.'/maintenance.php',"<?php /* disposable recognized drop-in */\n");
    $themes=WP_CONTENT_DIR.'/themes';
    mkdir($themes.'/wpi-fixture-parent');mkdir($themes.'/wpi-fixture-parent/templates');mkdir($themes.'/wpi-fixture-child');
    file_put_contents($themes.'/wpi-fixture-parent/style.css',"/*\nTheme Name: DIA Fixture Parent\nVersion: 1.0.0\n*/\n");
    file_put_contents($themes.'/wpi-fixture-parent/templates/index.html','<!-- wp:paragraph --><p>Fixture</p><!-- /wp:paragraph -->');
    file_put_contents($themes.'/wpi-fixture-child/style.css',"/*\nTheme Name: DIA Fixture Child\nTemplate: wpi-fixture-parent\nVersion: 1.0.0\n*/\n");
    switch_theme('wpi-fixture-child');
    cw(get_option('stylesheet')==='wpi-fixture-child'&&get_option('template')==='wpi-fixture-parent','Actual native parent/child activation');
    return;
}
require_once $root.'Diagnostics/Service.php';
require_once $root.'Diagnostics/CoreReportStore.php';
require_once $root.'Automation/Scheduler.php';
use UIBMS\WPInternals\Diagnostics\Service as D;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\Store as ASStore;
use UIBMS\WPInternals\Diagnostics\ComponentReport as Report;
use UIBMS\WPInternals\Diagnostics\ComponentInventory as Inventory;
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\History\Service as H;
$table=$wpdb->prefix.'uibms_wpi_components';
$reports=new CoreReportStore($wpdb);$automation=new ASStore($wpdb);
if(is_multisite()){
    $site=(int)get_current_blog_id();$super=(int)getenv('WPI_MS_SUPER');$admin=(int)getenv('WPI_MS_ADMIN');$other=(int)getenv('WPI_MS_OTHER_SITE');
    wp_set_current_user($admin);
    cw(D::run('components.plugins')==='restricted','Ordinary site admin denied before storage');
    cw($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===null,'No unauthorized component table');
    wp_set_current_user($super);
    cw(D::run('components.plugins')==='saved','Native superadmin inventory');
    require_once $root.'Diagnostics/ComponentReport.php';
    require_once $root.'History/Service.php';
    $r=Report::read('components.plugins');cw($r!==null&&$r['site']===$site,'Current site report');
    $source=(new Storage($wpdb))->componentLatest('components.plugins');
    cw($source&&$source['run']===$r['run'],'Exact summary/report source');
    $before=$wpdb->get_results("SELECT * FROM $table ORDER BY report_key",ARRAY_A);
    wp_set_current_user($admin);
    cw(Report::read('components.plugins')===null&&H::read('components.plugins','manual_cli','retained')['state']==='restricted','No ordinary admin details/history');
    foreach(D::read()['findings'] as $f)cw(strpos($f['check_id'],'components.')!==0,'No restricted global finding');
    switch_to_blog($other);
    try{
        wp_set_current_user($super);
        cw(Report::read('components.plugins')===null&&H::read('components.plugins','manual_cli','retained')['points']===array(),'No cross-site stored reports/history');
    }finally{restore_current_blog();}
    wp_set_current_user($super);
    cw($before===$wpdb->get_results("SELECT * FROM $table ORDER BY report_key",ARRAY_A),'Other site did not mutate reports');
    echo "PASS: DIA-06 native multisite site/network authorization and site-local report/history isolation.\n";return;
}
$admin=get_user_by('login','ciadmin');$reader=get_user_by('login','cireader');
wp_set_current_user($admin->ID);
if($phase==='seed'){
    cw(D::run('runtime')==='saved','Exact prior manual finding/history');
    cw($reports->exclusive(static function($r){$r->put('session',array('scan_id'=>str_repeat('c',32),'phase'=>'quick_a'));return 'saved';})==='saved','Prior scanner');
    cw(Scheduler::configure('wordpress',true,1)==='saved','Disposable prior schedule');
    set_site_transient('update_core',(object)array('last_checked'=>time(),'version_checked'=>get_bloginfo('version'),'updates'=>array((object)array('response'=>'upgrade'))));
    cw($automation->exclusive(static function($st){
        $s=$st->load();$e=$s['event'];cw($e!==null,'Fixture owned event');
        cw(wp_unschedule_event($e['at'],Scheduler::HOOK,array($e['token']),true)===true,'Move fixture owned event');
        $s['event']['at']=time()-2;$s['profiles']['wordpress']['due']=time()-2;$s['last_dispatch']=0;
        $st->save($s);cw(wp_schedule_single_event($s['event']['at'],Scheduler::HOOK,array($e['token']),true)===true,'Native due fixture event');return 'saved';
    })==='saved','Prior native event setup');
    return;
}
if($phase==='prior'){
    cw(count($automation->inbox())===1,'Prior captured alert');
    cw(Scheduler::configure('wordpress',false,1)==='saved','Prior disabled schedule');
    update_option('wpi_ci_components_prior',array('findings'=>D::read()['findings'],'session'=>$reports->get('session'),
        'automation'=>$automation->load(),'alerts'=>$automation->inbox(),'cron'=>_get_cron_array()),false);
    return;
}
if($phase==='rollback'){
    $old=get_option('wpi_ci_components_completed');
    cw(in_array(get_option(Storage::OPTION,false),array(2,'2'),true),'Privileged component access marker retained');
    $diagnosticTable=$wpdb->prefix.'uibms_diagnostics';
    cw($old['canonical']===$wpdb->get_results("SELECT * FROM $diagnosticTable ORDER BY id",ARRAY_A),'Exact canonical source retained');
    if(!method_exists(Storage::class,'supportedVersion')){
        $view=D::read();cw($view['storage']==='restricted'&&$view['findings']===array(),'Older binary fails closed before exposing component findings');
        cw(D::run('runtime')==='restricted','Older writer cannot misinterpret protected storage');
    }else{
        cw(D::read()['storage']==='ready','Re-upgrade restores compatible canonical reads');
    }
    cw($old['reports']===$wpdb->get_results("SELECT * FROM $table ORDER BY report_key",ARRAY_A)&&$old['automation']===$automation->load()&&
        $old['alerts']===$automation->inbox()&&$old['session']===$reports->get('session')&&$old['cron']===_get_cron_array(),'Rollback/re-upgrade retains exact component slots and original disabled state');
    echo "PASS: exact v0.0.38 rollback/re-upgrade preserves component report slots and prior sources.\n";return;
}
require_once $root.'Diagnostics/ComponentReport.php';require_once $root.'History/Service.php';
$prior=get_option('wpi_ci_components_prior');
if($phase==='inert'){
    cw($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===null,'No eager component schema');
    cw(D::read()['findings']===$prior['findings']&&$reports->get('session')===$prior['session']&&
        $automation->load()===$prior['automation']&&$automation->inbox()===$prior['alerts'],'Prior sources retained');
    cw(Report::read('components.plugins')===null&&H::read('components.plugins','manual_cli','retained')['points']===array(),'Read-only empty component view');
    cw($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===null,'GET did not initialize component schema');
    wp_set_current_user($reader->ID);cw(D::run('components.plugins')==='restricted','Subscriber denied');
    return;
}
if($phase==='native'){
    foreach(array('components.plugins','components.plugins','components.themes','components.special','components.requirements','components.dependencies') as $id){
        $start=hrtime(true);$queries=$wpdb->num_queries;cw(D::run($id)==='saved','Native diagnostic '.$id);
        printf("DIA-06 %s full source/report/history: %.3f ms, %d queries.\n",$id,(hrtime(true)-$start)/1000000,$wpdb->num_queries-$queries);
        $source=(new Storage($wpdb))->componentLatest($id);$detail=Report::read($id);
        cw($source!==null&&$detail!==null&&$source['run']===$detail['run'],'Exact detail source '.$id);
    }
    $p=Report::read('components.plugins');$by=array_column($p['rows'],null,'id');
    cw($p['complete']&&$by['wpi-fixture-active/main.php']['state']==='active'&&$by['wpi-fixture-idle/main.php']['state']==='inactive','Actual activation scope');
    cw(!defined('WPI_INACTIVE_FIXTURE_EXECUTED'),'Inactive component code not executed');
    $t=Report::read('components.themes');$byTheme=array_column($t['rows'],null,'id');
    cw($byTheme['wpi-fixture-child']['state']==='active'&&$byTheme['wpi-fixture-parent']['state']==='parent'&&$byTheme['wpi-fixture-child']['format']==='block','Actual native parent/child and block metadata');
    $s=Report::read('components.special');$special=array_column($s['rows'],null,'id');
    cw(isset($special['wpi-fixture-mu.php'],$special['maintenance.php']),'MU loader and known drop-in');
    $history=H::read('components.plugins','manual_cli','retained');
    cw(count($history['points'])===2&&$history['comparison']['state']==='unchanged','Shared manual inventory history');
    cw(H::read('components.plugins','scheduled_cli','retained')['points']===array(),'No new scheduled profile');
    $req=json_decode((new Storage($wpdb))->componentLatest('components.requirements')['finding']['evidence'],true);
    $dep=json_decode((new Storage($wpdb))->componentLatest('components.dependencies')['finding']['evidence'],true);
    cw($req['php_below_minimum']>=1&&$dep['missing_dependencies']>=1,'Actual minimum and missing dependency');
    set_site_transient('update_plugins',(object)array('last_checked'=>time(),'checked'=>array('wpi-fixture-active/main.php'=>'1.0.0','wpi-fixture-idle/main.php'=>'0.9.0'),
        'response'=>array('wpi-fixture-active/main.php'=>(object)array('plugin'=>'wpi-fixture-active/main.php','new_version'=>'1.1.0'))));
    set_site_transient('update_themes',(object)array('last_checked'=>time()-86401,'checked'=>array(),'response'=>array()));
    $cache=serialize(get_site_transient('update_plugins'));
    cw(D::run('components.updates')==='saved'&&$cache===serialize(get_site_transient('update_plugins')),'Read-only exact native cache');
    $u=Report::read('components.updates');$byUpdate=array_column($u['rows'],null,'id');
    cw($byUpdate['wpi-fixture-active/main.php']['update']==='reported'&&$byUpdate['wpi-fixture-idle/main.php']['update']==='version_unverified'&&$byUpdate['wpi-fixture-parent']['update']==='stale','Cache status distinctions');
    $token=Report::selectionToken($p,$by['wpi-fixture-active/main.php']);
    cw(D::run('components.files','../../wp-config.php')==='restricted'&&D::run('components.files',str_repeat('f',64))==='restricted','Forged path and opaque selection denied');
    cw(D::run('components.files',$token)==='saved'&&D::run('components.ownership',$token)==='saved','Selected native metadata and ownership');
    $e=json_decode((new Storage($wpdb))->componentLatest('components.files')['finding']['evidence'],true);
    cw($e['inventory_complete']&&$e['regular_files']===2,'Complete bounded selected file count');
    $usable=Report::read('components.files',true);
    if(function_exists('symlink')&&@symlink(WP_CONTENT_DIR.'/themes',WP_PLUGIN_DIR.'/wpi-fixture-active/outside')){
        cw(D::run('components.files',$token)==='saved','Symlink observation');
        $e=json_decode((new Storage($wpdb))->componentLatest('components.files')['finding']['evidence'],true);
        cw(!$e['inventory_complete']&&$e['symbolic_links']===1&&Report::read('components.files',true)===$usable,'Incomplete survey preserves usable');
        unlink(WP_PLUGIN_DIR.'/wpi-fixture-active/outside');
    }
    $json=json_encode($wpdb->get_results("SELECT * FROM $table",ARRAY_A));
    cw(strpos($json,'PRIVATE_COMPONENT_CONTENT_FIXTURE')===false&&strpos($json,WP_CONTENT_DIR)===false,'No source contents or absolute root retained');
    // Optional report failure does not invalidate already-confirmed summary.
    $lock='wpm:'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,60);$other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    $old=Report::read('components.plugins');cw((string)$other->get_var($other->prepare('SELECT GET_LOCK(%s,0)',$lock))==='1','Independent busy report lock');
    try{cw(D::run('components.plugins')==='saved','Busy optional report leaves primary');}finally{$other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    cw(Report::read('components.plugins')===$old&&(new Storage($wpdb))->componentLatest('components.plugins')['run']!==$old['run'],'Exact mismatch remains visible');
    cw(D::run('components.plugins')==='saved','Refresh report after disposable lock release');
    $priorIds=array_column($prior['findings'],'check_id');
    foreach($prior['findings'] as $row){$now=array_column(D::read()['findings'],null,'check_id');cw($now[$row['check_id']]===$row,'Prior canonical finding preserved');}
    cw($reports->get('session')===$prior['session']&&$automation->load()===$prior['automation']&&$automation->inbox()===$prior['alerts']&&_get_cron_array()===$prior['cron'],'Prior scanner, scheduler, alerts and events preserved');
    cw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")<=4,'Four fixed slots');
    cw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE (report_key LIKE 'inventory_%' AND OCTET_LENGTH(payload)>131072) OR (report_key LIKE 'files_%' AND OCTET_LENGTH(payload)>16384)")===0,'Report payload cap');
    cw(in_array(get_option(Storage::OPTION,false),array(2,'2'),true),'First privileged component commit advanced access marker');
    update_option('wpi_ci_components_completed',array('canonical'=>$wpdb->get_results("SELECT * FROM {$wpdb->prefix}uibms_diagnostics ORDER BY id",ARRAY_A),'reports'=>$wpdb->get_results("SELECT * FROM $table ORDER BY report_key",ARRAY_A),
        'automation'=>$automation->load(),'alerts'=>$automation->inbox(),'session'=>$reports->get('session'),'cron'=>_get_cron_array()),false);
    echo "PASS: DIA-06 actual native inventory, compatibility, dependencies, cached metadata, selected ownership/files, exact reports, history, lock failure and bounded slots.\n";return;
}
throw new RuntimeException('Unknown disposable component phase');
