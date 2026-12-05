<?php
/** Native in-place overwrite regression, exclusively on the disposable component fixture. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes'||!defined('WP_CLI')||!WP_CLI||!defined('WPI_AUTOMATION_FIXTURE')||!WPI_AUTOMATION_FIXTURE||is_multisite())throw new RuntimeException('Disposable site required');
global $wpdb;
if($wpdb->prefix!=='wpi_components_')throw new RuntimeException('Unexpected fixture prefix');
require_once ABSPATH.'wp-admin/includes/admin.php';
require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Automation/Scheduler.php';
use UIBMS\WPInternals\Automation\Scheduler;
use UIBMS\WPInternals\Automation\Store;
use UIBMS\WPInternals\Automation\Grant;
function dp($ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$admin=get_user_by('login','ciadmin');dp($admin instanceof WP_User,'Fixture account');wp_set_current_user($admin->ID);
$store=new Store($wpdb);$phase=$args[0]??'';$plugin='wp-internals/wp-internals.php';
function dp_snapshot(Store $store): array {
    $cron=array();
    foreach(_get_cron_array() as $at=>$hooks)foreach(array(Scheduler::HOOK,Scheduler::DIGEST) as $hook)
        if(isset($hooks[$hook]))$cron[$at][$hook]=$hooks[$hook];
    return array('state'=>$store->load(),'alerts'=>$store->inbox(),'cron'=>$cron,
        'life'=>get_option(Grant::LIFE,false),'mail'=>(int)get_option('wpi_ci_auto_mail_count',0));
}
dp(is_plugin_active($plugin),'Previously active plugin required');
if($phase==='seed'){
    dp(Scheduler::configure('wordpress',true,6)==='saved'&&Scheduler::configure('php',true,24)==='saved'&&Scheduler::configure('database',false,12)==='saved','Mixed saved profile grants and intervals');
    dp(Scheduler::severity('critical')==='saved'&&Scheduler::configureMail(true,Grant::fingerprint($admin->user_email))==='saved','Independent existing mail and notification consent');
    $s=dp_snapshot($store);dp($s['state']['event']!==null&&$s['state']['digest']!==null&&count($s['alerts'])>0,'Future events and prior inbox present');
    dp($s['state']['profiles']['wordpress']['due']>time()+300&&$s['state']['profiles']['php']['due']>time()+300,'Future-only fixture');
    update_option('wpi_ci_deploy_automation',$s,false);
    echo "PASS: disposable existing schedules, mail consent, severity and inbox seeded.\n";return;
}
$before=get_option('wpi_ci_deploy_automation');
dp(is_array($before)&&dp_snapshot($store)===$before,'Existing full automation state and owned events preserved');
if($phase==='overwrite'){
    $archive=$args[1]??'';dp(is_string($archive)&&is_file($archive)&&substr($archive,-4)==='.zip','Local disposable archive required');
    if(!defined('FS_METHOD'))define('FS_METHOD','direct');
    $upgrader=new Plugin_Upgrader(new Automatic_Upgrader_Skin());
    dp($upgrader->install($archive,array('overwrite_package'=>true))===true,'Native local ZIP overwrite');
    dp(is_plugin_active($plugin)&&dp_snapshot($store)===$before,'Native overwrite retains active state, grants, due events, inbox and mail state');
    echo "PASS: native in-place ZIP overwrite did not deactivate, revoke, reschedule or submit mail.\n";return;
}
dp($phase==='check','Unknown phase');
dp($before['state']['profiles']['wordpress']['enabled']&&$before['state']['profiles']['php']['enabled']&&!$before['state']['profiles']['database']['enabled']&&$before['state']['mail']['enabled'],'Mixed state retained');
echo "PASS: fresh request confirms exact existing Automation data, native events and mail count.\n";
