<?php
/** Disposable native multisite test; site switching belongs to fixture only. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI||!defined('WPI_AUTOMATION_FIXTURE')||!WPI_AUTOMATION_FIXTURE||!is_multisite())throw new RuntimeException('Disposable multisite required');
global $wpdb;
if(!preg_match('/\Awpi_ms_(directory|subdomain)_\z/D',$wpdb->prefix))throw new RuntimeException('Unexpected fixture prefix');
require_once WP_PLUGIN_DIR.'/wp-internals/src/Automation/Scheduler.php';
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\Store;
use UIBMS\WPInternals\Automation\State;
use UIBMS\WPInternals\Automation\Grant;
function am_expect($ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$admin=(int)getenv('WPI_MS_ADMIN');$super=(int)getenv('WPI_MS_SUPER');$reader=(int)getenv('WPI_MS_READER');$other=(int)getenv('WPI_MS_OTHER_SITE');
wp_set_current_user($admin);
am_expect(current_user_can('manage_options')&&!is_super_admin(),'Site-admin fixture');
$store=new Store($wpdb);$phase=$args[0]??'';
function am_due(Store $store): void {
    am_expect($store->exclusive(static function(Store $st){
        $s=$st->load();$e=$s['event'];am_expect($e!==null,'Fixture event present');
        am_expect(wp_unschedule_event($e['at'],Scheduler::HOOK,array($e['token']),true)===true,'Move owned fixture event');
        $s['event']['at']=time()-2;$s['profiles']['wordpress']['due']=time()-2;$s['last_dispatch']=0;
        $st->save($s);am_expect(wp_schedule_single_event($s['event']['at'],Scheduler::HOOK,array($e['token']),true)===true,'Owned fixture event due');
        return 'saved';
    })==='saved','Set due fixture state');
}
if($phase==='setup'){
    am_expect(!Store::initialized()&&Scheduler::read()['storage']==='uninitialized','Upgrade inert');
    wp_set_current_user($reader);
    am_expect(Scheduler::configure('wordpress',true,1)==='restricted'&&Scheduler::read()['storage']==='restricted','Subscriber denied');
    wp_set_current_user($admin);
    am_expect(Scheduler::configure('wordpress',true,1)==='saved','Site-local administrator schedule');
    $state=$store->load();$token=$state['event']['token'];
    switch_to_blog($other);
    try{
        $second=new Store($wpdb);
        am_expect(!Store::initialized()&&$second->load()['site']===$other,'Other site has no automation schema');
        wp_set_current_user(0);
        am_expect(Scheduler::dispatch($token)==='restricted'&&Scheduler::digest($token)==='restricted','Foreign-site callbacks denied');
        wp_set_current_user($admin);
        am_expect(!current_user_can('manage_options')&&Scheduler::read()['storage']==='restricted','No permission from main site');
    }finally{restore_current_blog();}
    wp_set_current_user($admin);
    am_expect($store->load()===$state,'Other site did not mutate main state');
    set_site_transient('update_core',(object)array('last_checked'=>time(),'version_checked'=>get_bloginfo('version'),'updates'=>array((object)array('response'=>'upgrade'))));
    am_due($store);
    echo "PASS: multisite native site-local grant and foreign-site isolation.\n";
}elseif($phase==='observed'){
    $state=$store->load();$snapshot=$state['profiles']['wordpress']['snapshot'];
    printf("Multisite callback outcome: %s; snapshot context: %s.\n",$state['profiles']['wordpress']['outcome'],$snapshot['context']??'none');
    am_expect(State::snapshot($snapshot,'wordpress')&&$snapshot['context']==='cli','Real native scheduled multisite snapshot');
    am_expect(count($store->inbox())===1,'Site-local notification');
    require_once WP_PLUGIN_DIR.'/wp-internals/src/History/Service.php';
    $local=\UIBMS\WPInternals\History\Service::read('core.audit_version','scheduled_cli','retained');
    am_expect(count($local['points'])===1&&$local['points'][0]['revision']===1&&$local['points'][0]['run']===$snapshot['run'],'Native local scheduled history');
    am_expect(\UIBMS\WPInternals\History\Service::read('core.audit_integrity','legacy','retained')['state']==='restricted','Installation-wide observations require network authority');
    $alert=$store->inbox()[0]['id'];
    switch_to_blog($other);
    try{
        wp_set_current_user($super);
        $secondHistory=\UIBMS\WPInternals\History\Service::read('core.audit_version','scheduled_cli','retained');
        am_expect($secondHistory['points']===array(),'Second fixture site has no local scheduled history');
        am_expect(!Store::initialized()&&(new Store($wpdb))->inbox()===array(),'No cross-site alerts');
        am_expect(Scheduler::mark($alert,'dismissed')==='restricted','Cross-site alert ID cannot be mutated');
    }finally{restore_current_blog();}
    wp_set_current_user($admin);
    am_expect($store->load()===$state&&$store->inbox()[0]['state']==='unread','Main site state preserved');
    update_option('wpi_ci_auto_ms_snapshot',$snapshot,false);
    echo "PASS: native multisite scheduled evidence and site-local alert isolation.\n";
}elseif($phase==='reactivated'){
    $s=$store->load();$p=$s['profiles']['wordpress'];
    if($p['enabled']){
        am_expect(!Grant::valid($p)&&Scheduler::read()['profiles']['wordpress']==='restricted','Network lifecycle generation invalidated grant');
        am_due($store);$token=$store->load()['event']['token'];
        wp_set_current_user(0);
        am_expect(Scheduler::dispatch($token)==='restricted','Stale network grant cannot execute');
        wp_set_current_user($admin);
    }
    am_expect(!$store->load()['profiles']['wordpress']['enabled']&&$store->load()['profiles']['wordpress']['snapshot']===get_option('wpi_ci_auto_ms_snapshot'),'Lifecycle preserves evidence without resume');
    am_expect(Scheduler::reconcile()==='saved'&&$store->load()['event']===null,'No remaining enabled owned event');
    echo "PASS: native multisite lifecycle revocation and no automatic resumption.\n";
}else throw new RuntimeException('Unknown multisite fixture phase');
