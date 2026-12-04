<?php
/** Disposable native history regression phases only. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI||
    !defined('WPI_AUTOMATION_FIXTURE')||!WPI_AUTOMATION_FIXTURE||is_multisite())throw new RuntimeException('Disposable history site required');
global $wpdb;
if($wpdb->prefix!=='wpi_hist_')throw new RuntimeException('Unexpected fixture prefix');
$root=WP_PLUGIN_DIR.'/wp-internals/src/';
require_once $root.'Diagnostics/Service.php';
require_once $root.'Diagnostics/CoreReportStore.php';
require_once $root.'Automation/Scheduler.php';
use UIBMS\WPInternals\Diagnostics\Service as Diagnostics;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\Store as AutomationStore;
use UIBMS\WPInternals\Automation\State;
use UIBMS\WPInternals\History\Service as History;
use UIBMS\WPInternals\History\Store;
function hw($ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$admin=get_user_by('login','ciadmin');$reader=get_user_by('login','cireader');
hw($admin instanceof WP_User&&$reader instanceof WP_User,'Fixture accounts');
wp_set_current_user($admin->ID);
$source=new AutomationStore($wpdb);$reports=new CoreReportStore($wpdb);
$table=$wpdb->prefix.'uibms_wpi_history';
$phase=$args[0]??'';
function update_fixture(string $mode): void {
    if($mode==='unknown'){delete_site_transient('update_core');return;}
    set_site_transient('update_core',(object)array('last_checked'=>time(),'version_checked'=>get_bloginfo('version'),'updates'=>array((object)array('response'=>$mode))));
}
function due_fixture(AutomationStore $source): void {
    hw($source->exclusive(static function(AutomationStore $st){
        $s=$st->load();$e=$s['event'];hw($e!==null,'Fixture owned event');
        hw(wp_unschedule_event($e['at'],Scheduler::HOOK,array($e['token']),true)===true,'Move fixture owned event');
        $s['event']['at']=time()-2;$s['profiles']['wordpress']['due']=time()-2;$s['last_dispatch']=0;
        $st->save($s);hw(wp_schedule_single_event($s['event']['at'],Scheduler::HOOK,array($e['token']),true)===true,'Native due fixture event');
        return 'saved';
    })==='saved','Fixture due state');
}
if($phase==='seed'){
    hw(Diagnostics::run('runtime')==='saved','Prior manual source');
    hw($reports->exclusive(static function($r){$r->put('session',array('scan_id'=>str_repeat('b',32),'phase'=>'quick_a'));return 'saved';})==='saved','Prior scanner');
    hw(Scheduler::configure('wordpress',true,1)==='saved','Prior authorized disposable schedule');
    update_fixture('upgrade');due_fixture($source);return;
}
if($phase==='prior'){
    hw($source->load()['profiles']['wordpress']['snapshot']!==null&&count($source->inbox())===1,'Prior v0.0.36 scheduled evidence and alert');
    hw(Scheduler::configure('wordpress',false,1)==='saved','Prior disabled scheduler');
    update_option('wpi_ci_hist_prior',array('findings'=>Diagnostics::read()['findings'],'session'=>$reports->get('session'),
        'automation'=>$source->load(),'alerts'=>$source->inbox(),'cron'=>_get_cron_array()),false);
    echo "PASS: seeded exact v0.0.36 manual, scanner, scheduled snapshot, alert and disabled automation.\n";return;
}
require_once $root.'History/Service.php';
$prior=get_option('wpi_ci_hist_prior');
switch($phase){
case 'inert':
    hw(!Store::initialized()&&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===null,'No eager history schema');
    hw(Diagnostics::read()['findings']===$prior['findings']&&$reports->get('session')===$prior['session']&&
        $source->load()===$prior['automation']&&$source->inbox()===$prior['alerts'],'Upgrade retained prior sources');
    $r=History::read('runtime.php_version','legacy','retained');
    hw(count($r['points'])===1&&$r['points'][0]['revision']===0&&$r['uncaptured'],'Legacy manual provenance not inferred');
    $r=History::read('core.audit_version','scheduled_cli','retained');
    hw(count($r['points'])===1&&$r['points'][0]['run']===$prior['automation']['profiles']['wordpress']['snapshot']['run']&&$r['uncaptured'],'Prior scheduled slot visible without capture');
    hw(!Store::initialized()&&_get_cron_array()===$prior['cron'],'GET is inert');
    wp_set_current_user($reader->ID);
    hw(History::read('runtime.php_version','legacy','retained')['state']==='restricted','Subscriber denied history');
    echo "PASS: history upgrade and GET inert, legacy provenance and prior source state preserved.\n";break;
case 'manual':
    for($i=0;$i<2;$i++){
        $queries=$wpdb->num_queries;$start=hrtime(true);
        hw(Diagnostics::run('runtime')==='saved','Native manual source committed');
        printf("History fixture manual source+capture: %.3f ms, %d queries.\n",(hrtime(true)-$start)/1000000,$wpdb->num_queries-$queries);
    }
    hw(Store::initialized(),'Lazy history schema');
    $queries=$wpdb->num_queries;$start=hrtime(true);
    $r=History::read('runtime.php_version','manual_cli','retained');
    hw(count($r['points'])===2&&$r['comparison']['state']==='unchanged'&&$r['points'][0]['sapi']==='cli','Two exact manual CLI points');
    hw($wpdb->num_queries-$queries<=10,'Bounded history read');
    printf("History fixture selected read: %.3f ms, %d queries.\n",(hrtime(true)-$start)/1000000,$wpdb->num_queries-$queries);
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE kind='manual' AND (evidence!='' OR code!='' OR source!='')")===0,'Manual payload not duplicated');
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table h JOIN {$wpdb->prefix}uibms_diagnostics d ON d.run_id=h.run_id AND d.check_id=h.check_id WHERE h.kind='manual'")===2,'Exact committed source identities');
    hw(History::read('runtime.php_version','manual_web','retained')['points']===array(),'No CLI evidence in manual web lane');
    hw(History::read('runtime.php_version','manual_cli','retained',str_repeat('f',32),$r['points'][0]['run'])['selection']==='unavailable','Forged pair denied');
    hw(Diagnostics::run('database')==='saved','Native database source+capture');
    $r=History::read('database.options','manual_cli','retained');
    hw(count($r['points'])===1&&$r['points'][0]['complete'],'Actual sample method provenance');
    hw(isset(json_decode($r['points'][0]['finding']['evidence'],true)['autoload_selection_mask']),'Native autoload selection captured');
    hw($reports->get('session')===$prior['session']&&$source->load()===$prior['automation']&&$source->inbox()===$prior['alerts'],'Manual history preserves independent sources');
    hw(Scheduler::configure('wordpress',true,1)==='saved','Explicit disposable schedule');
    update_fixture('upgrade');due_fixture($source);
    echo "PASS: exact manual source provenance, context, pair authorization and native database capture.\n";break;
case 'cron':
    $r=History::read('core.audit_version','scheduled_cron','retained');$s=$source->load();
    hw(count($r['points'])===1&&$r['points'][0]['run']===$s['profiles']['wordpress']['snapshot']['run']&&$r['points'][0]['revision']===1,'Committed native HTTP Cron capture');
    hw($r['points'][0]['sapi']==='cli-server','Actual HTTP Cron SAPI');
    update_fixture('upgrade');due_fixture($source);break;
case 'cli':
    $r=History::read('core.audit_version','scheduled_cli','retained');
    hw(count($r['points'])===1&&$r['points'][0]['revision']===1&&$r['points'][0]['finding']['code']==='core_update_reported','Committed native CLI capture');
    update_fixture('latest');due_fixture($source);break;
case 'recovery':
    $r=History::read('core.audit_version','scheduled_cli','retained');
    hw(count($r['points'])===2&&$r['comparison']['state']==='recovery','Comparable observed recovery');
    update_fixture('unknown');due_fixture($source);break;
case 'partial':
    $r=History::read('core.audit_version','scheduled_cli','retained');
    hw(count($r['points'])===3&&$r['comparison']['state']==='unverified'&&$r['usable']!==null&&
        $r['points'][0]['finding']['code']==='core_updates_unknown'&&!$r['points'][0]['complete'],'Incomplete source attempt retained without recovery');
    hw($source->load()['profiles']['wordpress']['snapshot']['findings'][0]['code']==='core_no_update_reported','Prior usable scheduler snapshot preserved');
    hw(count(History::read('core.audit_version','scheduled_cron','retained')['points'])===1,'Separate native context history');
    hw(Scheduler::configure('wordpress',false,1)==='saved','Disable fixture schedule');
    hw((int)get_option('wpi_ci_auto_mail_count',0)===0,'No mail enabled or submitted');
    echo "PASS: native WP-Cron and WP-CLI committed history, distinct lanes, recovery and partial observation preservation.\n";break;
case 'failures':
    $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
    $lock='wph:'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,60);
    $other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    hw((string)$other->get_var($other->prepare('SELECT GET_LOCK(%s,0)',$lock))==='1','Independent busy history lock');
    try{hw(Diagnostics::run('runtime')==='saved','Busy optional history cannot fail source');}
    finally{$other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$count,'Busy history no new point');
    $r=History::read('runtime.php_version','legacy','retained');
    hw(count($r['points'])===2&&$r['uncaptured'],'Missing capture visible as unknown provenance');
    $fail=static function($sql)use($table){
        return strpos($sql,'INSERT INTO')===0&&strpos($sql,$table)!==false?'INVALID HISTORY FIXTURE SQL':$sql;
    };
    add_filter('query',$fail,PHP_INT_MAX);
    try{hw(Diagnostics::run('runtime')==='saved','History-only SQL failure does not alter source result');}
    finally{remove_filter('query',$fail,PHP_INT_MAX);}
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$count,'Failed history transaction rolled back');
    update_option(Store::OPTION,'999',false);
    try{
        hw(Diagnostics::run('runtime')==='saved','Unknown history schema leaves source available');
        hw(History::read('runtime.php_version','manual_cli','retained')['state']==='restricted','Unsupported schema read refused');
    }finally{update_option(Store::OPTION,1,false);}
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$count,'Unsupported history schema no write');
    $release=static function($sql)use($table,$wpdb,$lock){
        static $inside=false;
        if(!$inside&&strpos($sql,'INSERT INTO')===0&&strpos($sql,$table)!==false){
            $inside=true;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));$inside=false;
        }
        return $sql;
    };
    add_filter('query',$release,PHP_INT_MAX);
    try{hw(Diagnostics::run('runtime')==='saved','Lost history lock leaves primary commit');}
    finally{remove_filter('query',$release,PHP_INT_MAX);}
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$count,'SQL ownership guard prevented write after lock loss');
    hw($reports->get('session')===$prior['session'],'Scanner preserved under history failures');
    echo "PASS: history busy, denied SQL, unknown schema and lost-lock failure isolation.\n";break;
case 'capacity':
    // Seed valid bounded old companion metadata (no source rows) and fill a
    // scheduled lane to its exact cap. Only this disposable fixture writes fake rows.
    $row=$wpdb->get_row("SELECT * FROM $table WHERE kind='manual' LIMIT 1",ARRAY_A);
    hw(is_array($row),'Manual ledger seed');unset($row['id']);
    $row['measured_at']=gmdate('Y-m-d H:i:s',time()-Store::RETENTION-100);
    for($i=0;$i<25;$i++){$row['run_id']=bin2hex(random_bytes(16));hw($wpdb->insert($table,$row)===1,'Orphan fixture metadata');}
    $before=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE kind='manual'");
    hw(Diagnostics::run('runtime')==='saved','Native capture bounded prune');
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE kind='manual'")===$before-Store::PRUNE+1,'At most 20 expired/orphan rows pruned');
    $seed=$wpdb->get_row("SELECT * FROM $table WHERE kind='scheduled' AND lane='scheduled_cli' AND check_id='core.audit_version' AND complete=1 ORDER BY id DESC LIMIT 1",ARRAY_A);
    hw(is_array($seed),'Scheduled lane seed');unset($seed['id']);
    $n=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE kind='scheduled' AND lane='scheduled_cli' AND check_id='core.audit_version'");
    for($i=$n;$i<Store::LANE_CAP;$i++){$seed['run_id']=bin2hex(random_bytes(16));hw($wpdb->insert($table,$seed)===1,'Lane cap fixture row');}
    hw(count(History::read('core.audit_version','scheduled_cli','retained')['points'])===Store::LANE_CAP,'Bounded selected lane at cap');
    hw(Scheduler::configure('wordpress',true,1)==='saved','Re-enable disposable fixture only');
    update_fixture('latest');due_fixture($source);break;
case 'capped':
    hw((int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE kind='scheduled' AND lane='scheduled_cli' AND check_id='core.audit_version'")===Store::LANE_CAP,'Native capture bounded capacity eviction');
    $s=$source->load();$run=$s['profiles']['wordpress']['snapshot']['run'];
    hw((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE kind='scheduled' AND run_id=%s",$run))===2,'Exact current run captured at cap');
    hw(Scheduler::configure('wordpress',false,1)==='saved','Disable before rollback');
    $s=$source->load();
    update_option('wpi_ci_hist_completed',array('source'=>$s,'alerts'=>$source->inbox(),'findings'=>Diagnostics::read()['findings'],
        'session'=>$reports->get('session'),'history'=>$wpdb->get_results("SELECT * FROM $table ORDER BY id",ARRAY_A),'cron'=>_get_cron_array()),false);
    echo "PASS: bounded prune, scheduled lane cap and source preservation.\n";break;
case 'rollback':
    $old=get_option('wpi_ci_hist_completed');
    hw($old['source']===$source->load()&&$old['alerts']===$source->inbox()&&$old['findings']===Diagnostics::read()['findings']&&
        $old['session']===$reports->get('session')&&$old['history']===$wpdb->get_results("SELECT * FROM $table ORDER BY id",ARRAY_A)&&
        $old['cron']===_get_cron_array(),'Rollback/re-upgrade retains exact source, history, alerts and disabled events');
    echo "PASS: exact v0.0.36 disabled rollback/re-upgrade preserved existing data.\n";break;
default:throw new RuntimeException('Unknown history fixture phase');
}
