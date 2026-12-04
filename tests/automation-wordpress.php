<?php
/** Native disposable test phases. Never run on a live installation. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI||!defined('WPI_AUTOMATION_FIXTURE')||!WPI_AUTOMATION_FIXTURE||is_multisite())throw new RuntimeException('Disposable single site required');
global $wpdb,$reports,$store;
if($wpdb->prefix!=='wpi_auto_')throw new RuntimeException('Unexpected fixture prefix');
$phase=$args[0]??'';
$root=WP_PLUGIN_DIR.'/wp-internals/src/';
require_once $root.'Diagnostics/Service.php';
require_once $root.'Diagnostics/CoreReportStore.php';
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
function ae($ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$admin=get_user_by('login','ciadmin');$reader=get_user_by('login','cireader');
ae($admin instanceof WP_User&&$reader instanceof WP_User,'Fixture accounts');
wp_set_current_user($admin->ID);
$reports=new CoreReportStore($wpdb);
if($phase==='seed'){
    ae(Service::run('runtime')==='saved','Seed prior manual result');
    ae($reports->exclusive(static function($r){$r->put('session',array('scan_id'=>str_repeat('a',32),'phase'=>'quick_a'));return 'saved';})==='saved','Seed prior scanner session');
    update_option('wpi_ci_auto_prior',array('findings'=>Service::read()['findings'],'session'=>$reports->get('session')),false);
    echo "PASS: seeded v0.0.35 manual findings and scanner state.\n";return;
}
require_once $root.'Automation/Scheduler.php';
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\Store;
use UIBMS\WPInternals\Automation\State;
use UIBMS\WPInternals\Automation\Grant;
use UIBMS\WPInternals\Diagnostics\Finding;
$store=new Store($wpdb);
function unchanged_manual(): void {
    global $reports;
    $before=get_option('wpi_ci_auto_prior');
    ae($before['findings']===Service::read()['findings']&&$before['session']===$reports->get('session'),'Manual findings and scanner preserved');
}
function owned_count(string $hook): int {
    $count=0;
    foreach(_get_cron_array() as $hooks)if(isset($hooks[$hook]))$count+=count($hooks[$hook]);
    return $count;
}
function make_due(Store $store,string $kind,string $profile=''): string {
    $out=$store->exclusive(static function(Store $st)use($kind,$profile){
        $s=$st->load();$e=$s[$kind];ae($e!==null,'Fixture native event required');
        $hook=$kind==='event'?Scheduler::HOOK:Scheduler::DIGEST;
        $a=array($e['token']);$at=wp_next_scheduled($hook,$a);
        ae($at!==false&&wp_unschedule_event($at,$hook,$a,true)===true,'Move fixture event');
        $now=time();$e['at']=$now-2;$s[$kind]=$e;
        if($kind==='event'){
            foreach($s['profiles'] as $id=>&$p)if($p['enabled'])$p['due']=$id===$profile?$now-2:max($p['due'],$now+600);
            unset($p);$s['last_dispatch']=$now-State::GAP;
        }
        $st->save($s);ae(wp_schedule_single_event($e['at'],$hook,$a,true)===true,'Fixture event due');
        update_option('wpi_ci_auto_old_token',$e['token'],false);
        return $e['token'];
    });
    ae(State::validToken($out),'Fixture due state saved');return $out;
}
function observed_version(string $response): void {
    set_site_transient('update_core',(object)array('last_checked'=>time(),'version_checked'=>get_bloginfo('version'),'updates'=>array((object)array('response'=>$response))));
}
function profile_result(string $id,string $context): array {
    global $store;
    $s=$store->load();$p=$s['profiles'][$id];$snap=$p['snapshot'];
    ae(is_array($snap)&&State::snapshot($snap,$id)&&$snap['context']===$context,'Expected scheduled snapshot and context '.$id);
    ae(in_array($p['outcome'],array('saved','partial'),true)&&$p['finished']>0&&$p['due']>=time()+$p['hours']*3600-30,'Coalesced next interval '.$id);
    ae(owned_count(Scheduler::HOOK)===1,'One outstanding dispatcher');
    $m=get_option('wpi_ci_auto_metrics');
    ae(is_array($m)&&$m['queries']<Scheduler::MAX_CALLBACK_QUERIES&&$m['bytes']<Scheduler::MAX_CALLBACK_MEMORY&&$m['ms']<5000,'Measured callback budget');
    printf("PASS: %s %s scheduled profile; %.2f ms, %d queries, %d retained bytes.\n",$id,$context,$m['ms'],$m['queries'],$m['bytes']);
    unchanged_manual();
    return $snap;
}
switch($phase){
case 'inert':
    ae(!Store::initialized()&&get_option(Grant::LIFE,false)===false,'Upgrade does not opt in or create schema/grant');
    foreach(array('uibms_wpi_schedule','uibms_wpi_alerts') as $table)ae($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($wpdb->prefix.$table)))===null,'No default automation table');
    ae(owned_count(Scheduler::HOOK)===0&&owned_count(Scheduler::DIGEST)===0,'No default native event');
    ae(Scheduler::read()['storage']==='uninitialized'&&!Store::initialized(),'Read is inert');
    wp_set_current_user($reader->ID);
    ae(Scheduler::read()['storage']==='restricted'&&Scheduler::configure('wordpress',true,1)==='restricted','Unauthorized grant denied');
    wp_set_current_user($admin->ID);
    unchanged_manual();
    echo "PASS: default/upgrade inert, authorized GET inert, subscriber denied.\n";break;
case 'setup':
    $s=$store->load();ae($s['profiles']['wordpress']['enabled']&&$s['profiles']['wordpress']['hours']===1,'Native POST saved explicit WordPress schedule');
    ae(Scheduler::configure('database',true,6)==='saved'&&Scheduler::configure('php',true,24)==='saved','Independent profiles');
    $s=$store->load();ae(owned_count(Scheduler::HOOK)===1&&owned_count(Scheduler::DIGEST)===0&&!$s['mail']['enabled'],'One dispatcher, mail opt-out');
    $old=$s['event']['token'];
    wp_set_current_user(0);
    ae(Scheduler::dispatch($old)==='restricted'&&$store->load()===$s,'Early callback leaves state unchanged');
    ae(Scheduler::dispatch(str_repeat('f',32))==='restricted','Foreign callback denied');
    wp_set_current_user($admin->ID);
    ae(wp_schedule_single_event(time()+172800,'wpi_ci_unrelated_future',array(),true)===true,'Unrelated sentinel');
    observed_version('upgrade');
    make_due($store,'event','wordpress');break;
case 'check_cron':
    $snap=profile_result('wordpress','cron');
    ae($snap['findings'][0]['code']==='core_update_reported','Actual cached update warning');
    $rows=$store->inbox();ae(count($rows)===1&&$rows[0]['delivery']==='suppressed','One local alert, no mail opt-in');
    ae(get_option('wpi_ci_auto_mail_count',0)==0&&get_option('wpi_ci_unrelated_ran',0)==0&&owned_count('wpi_ci_unrelated_future')===1,'No unrelated hook/mail');
    $s=$store->load();wp_set_current_user(0);
    ae(Scheduler::dispatch(get_option('wpi_ci_auto_old_token'))==='restricted'&&$store->load()===$s,'Replay rejected');
    wp_set_current_user($admin->ID);
    observed_version('upgrade');make_due($store,'event','wordpress');break;
case 'check_repeat':
    profile_result('wordpress','cli');
    ae(count($store->inbox())===1,'Repeated unchanged issue not duplicated');
    ae(Scheduler::mark($store->inbox()[0]['id'],'read')==='saved','Authorized local inbox action');
    ae(Scheduler::mark(str_repeat('f',32),'dismissed')==='restricted','Unknown alert not writable');
    ae(Scheduler::configureMail(true,'invalid')==='restricted','Wrong confirmation rejected');
    ae(Scheduler::configureMail(true,Grant::fingerprint($admin->user_email))==='saved','Explicit separate email consent');
    ae(owned_count(Scheduler::DIGEST)===1,'One digest event');
    make_due($store,'digest');break;
case 'check_empty':
    ae(get_option('wpi_ci_auto_mail_count',0)==0,'No empty digest');
    ae($store->load()['mail']['outcome']==='suppressed','Empty digest recorded');
    observed_version('latest');make_due($store,'event','wordpress');break;
case 'check_recovery':
    profile_result('wordpress','cli');
    ae(!isset($store->load()['profiles']['wordpress']['conditions']['core.audit_version']),'Verified comparable recovery');
    ae(count($store->inbox())===1,'No recovery alert fabricated');
    observed_version('upgrade');make_due($store,'event','wordpress');break;
case 'check_recur':
    profile_result('wordpress','cli');
    ae(count($store->inbox())===2&&count(array_filter($store->inbox(),static function($r){return $r['delivery']==='pending';}))===1,'Observed recurrence recorded and queued');
    make_due($store,'digest');break;
case 'check_mail':
    $s=$store->load();ae($s['mail']['outcome']==='accepted'&&$s['mail']['last_attempt']>0,'Transport acceptance, not delivery');
    ae((int)get_option('wpi_ci_auto_mail_count',0)===1&&get_option('wpi_ci_auto_mail_valid')==true,'Exactly one intercepted, privacy-safe email');
    ae(count(array_filter($store->inbox(),static function($r){return $r['delivery']==='accepted';}))===1,'Delivery claim finalized');
    wp_set_current_user(0);
    ae(Scheduler::digest(get_option('wpi_ci_auto_old_token'))==='restricted','Replay cannot send email');
    wp_set_current_user($admin->ID);make_due($store,'digest');break;
case 'check_rate':
    ae((int)get_option('wpi_ci_auto_mail_count',0)===1,'Daily rate limit');
    ae($store->exclusive(static function(Store $st){
        $s=$st->load();$s['mail']['last_attempt']=time()-State::MAIL_GAP-5;
        $f=(new Finding('runtime.lifecycle','warning','runtime_php_eol','php_runtime','runtime','limited',array()))->data();
        ae($st->insert('php',$f,State::token(),time(),true,'cli'),'Fixture pending alert');
        $st->save($s);return 'saved';
    })==='saved','Fixture failure setup');
    update_option('wpi_ci_auto_mail_mode','failed',false);make_due($store,'digest');break;
case 'check_failure':
    ae((int)get_option('wpi_ci_auto_mail_count',0)===2&&$store->load()['mail']['outcome']==='failed','Mail transport failure recorded without retry');
    ae(count(array_filter($store->inbox(),static function($r){return $r['delivery']==='failed';}))===1,'Failed alert retained locally');
    ae(wp_update_user(array('ID'=>$admin->ID,'user_email'=>'changed@example.invalid'))===$admin->ID,'Fixture account address change');
    make_due($store,'digest');break;
case 'check_changed':
    ae(!$store->load()['mail']['enabled']&&(int)get_option('wpi_ci_auto_mail_count',0)===2&&owned_count(Scheduler::DIGEST)===0,'Changed recipient revokes email before sending');
    make_due($store,'event','database');break;
case 'check_db':
    profile_result('database','cli');make_due($store,'event','php');break;
case 'check_php':
    profile_result('php','cli');
    $before=$store->load()['profiles']['php']['snapshot'];
    $token=make_due($store,'event','php');
    $other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    $lock='wpi:'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,60);
    ae((string)$other->get_var($other->prepare('SELECT GET_LOCK(%s,0)',$lock))==='1','Independent manual writer lock');
    try{wp_set_current_user(0);ae(Scheduler::dispatch($token)==='busy','Overlap defers');}finally{$other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    wp_set_current_user($admin->ID);
    $p=$store->load()['profiles']['php'];
    ae($p['outcome']==='deferred'&&$p['snapshot']===$before&&$p['due']>time(),'Busy run preserves prior evidence');
    $owner=get_user_by('login','ciautoowner');
    ae($owner instanceof WP_User,'Revocation fixture');
    wp_set_current_user($owner->ID);
    ae(Scheduler::configure('database',true,1)==='saved','Temporary authorized owner');
    $owner->set_role('subscriber');
    wp_set_current_user($admin->ID);make_due($store,'event','database');break;
case 'check_revoked':
    $s=$store->load();ae(!$s['profiles']['database']['enabled']&&$s['profiles']['database']['outcome']==='restricted','Role revocation denies background work');
    // Simulate an interrupted claim with no native event in the disposable fixture.
    ae($store->exclusive(static function(Store $st){
        $s=$st->load();$e=$s['event'];
        ae($e!==null&&wp_unschedule_event($e['at'],Scheduler::HOOK,array($e['token']),true)===true,'Fixture interrupted event');
        $s['event']=null;$s['profiles']['php']['outcome']='running';$st->save($s);return 'saved';
    })==='saved','Interrupted state seeded');
    ae(Scheduler::read()['profiles']['php']==='indeterminate'&&owned_count(Scheduler::HOOK)===0,'GET displays missing event without recovery');
    ae(Scheduler::reconcile()==='saved'&&$store->load()['profiles']['php']['outcome']==='indeterminate'&&owned_count(Scheduler::HOOK)===1,'Explicit reconciliation, no replay');
    unchanged_manual();
    echo "PASS: overlap deferral, account revocation, interrupted claim and explicit reconciliation.\n";break;
case 'capacity':
    ae($store->exclusive(static function(Store $st){
        $row=(new Finding('runtime.lifecycle','warning','runtime_php_eol','php_runtime','runtime','limited',array()))->data();
        $n=count($st->inbox());$old=time()-Store::RETENTION-100;
        for($i=$n;$i<Store::MAX_ALERTS;$i++)ae($st->insert('php',$row,State::token(),$old,false,'cli'),'Bounded capacity insertion');
        ae(count($st->inbox())===Store::MAX_ALERTS&&!$st->insert('php',$row,State::token(),time(),false,'cli'),'Capacity fail closed');
        $st->prune(time());ae(count($st->inbox())===Store::MAX_ALERTS-Store::PRUNE,'Prune bounded to 20');
        return 'saved';
    })==='saved','Alert cap and retention');
    echo "PASS: bounded notification capacity and indexed pruning.\n";break;
case 'disabled':
    $s=$store->load();
    foreach($s['profiles'] as $p)ae(!$p['enabled'],'Native lifecycle revoked profiles');
    ae(!$s['mail']['enabled']&&owned_count(Scheduler::HOOK)===0&&owned_count(Scheduler::DIGEST)===0,'No silent resume after reactivation/rollback');
    ae(count($store->inbox())>0,'Notifications retained');
    unchanged_manual();
    echo "PASS: native lifecycle, disabled rollback/re-upgrade, retained data and no resumption.\n";break;
default:throw new RuntimeException('Unknown automation fixture phase');
}
