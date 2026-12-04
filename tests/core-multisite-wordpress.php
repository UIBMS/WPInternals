<?php
// Execute only through WP-CLI against a designated disposable multisite fixture.
if (getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes' || !defined('WP_CLI') || !WP_CLI || !is_multisite()) {
    throw new RuntimeException('Disposable multisite required');
}
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/Service.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreWorkflow.php';
use UIBMS\WPInternals\Diagnostics\CoreAccess;
use UIBMS\WPInternals\Diagnostics\CoreAudit;
use UIBMS\WPInternals\Diagnostics\CoreWorkflow;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\Diagnostics\Finding;
function ms_expect($ok,$msg) { if (!$ok) throw new RuntimeException($msg); }
global $wpdb;
$main=get_current_blog_id();
$other=(int)getenv('WPI_MS_OTHER_SITE');
$super=(int)getenv('WPI_MS_SUPER');
$admin=(int)getenv('WPI_MS_ADMIN');
$reader=(int)getenv('WPI_MS_READER');
ms_expect($other>0&&$other!==$main&&$super>0&&$admin>0&&$reader>0,'Fixture IDs required');
$networkCalls=0;
add_filter('pre_http_request',static function()use(&$networkCalls){++$networkCalls;return new WP_Error('wpi_fixture_offline');},PHP_INT_MAX);
wp_set_current_user($super);
require_once ABSPATH.'wp-admin/includes/plugin.php';
ms_expect(is_super_admin()&&current_user_can('manage_options'),'Super admin authority');
$sessionId=str_repeat('a',32);
$reports=new CoreReportStore($wpdb);
if (($args[0]??'')==='seed') {
    ms_expect((new Storage($wpdb))->record(static function(){return array(
        new Finding('core.audit_integrity','warning','core_audit_integrity_attention','wordpress','site','limited',array('mismatched'=>1)),
        new Finding('core.audit_security','warning','core_audit_security_attention','wordpress','site','limited',array('auth_duplicate_constants'=>1)),
        new Finding('core.audit_roles','information','core_audit_roles_observed','wordpress','site','limited',array('super_administrator_count'=>1)),
        new Finding('core.audit_urls','information','core_audit_url_observed','wordpress','site','limited',array('home_url_valid'=>true))
    );})==='saved','Seed protected and site-local v0.0.34 evidence');
    ms_expect($reports->exclusive(static function($r)use($sessionId){
        $r->put('session',array('scan_id'=>$sessionId,'phase'=>'quick_a'));
        $r->put('integrity',array('scan_id'=>$sessionId,'fixture'=>1));
        return 'saved';
    })==='saved','Seed prior site report and session');
    update_option('wpi_ci_ms_snapshot',array('findings'=>Service::read()['findings'],'session'=>$reports->get('session'),'integrity'=>$reports->get('integrity')),false);
    echo "PASS: v0.0.34 multisite evidence and session seeded.\n";
    return;
}
$row=(new CoreAudit('core.audit_multisite'))->run()->data();
ms_expect($row['status']==='information'&&CoreAccess::visible($row),'Native network evidence');
$e=json_decode($row['evidence'],true);
ms_expect(isset($e['network_site_count'],$e['network_user_count'],$e['network_main_site'],$e['network_plugin_active']),'Native aggregate fields');
ms_expect($e['network_plugin_active']===is_plugin_active_for_network('wp-internals/wp-internals.php'),'Native activation observation');
ms_expect($e['subdomain_install']===is_subdomain_install(),'Native network mode');
$old=get_option('wpi_ci_ms_snapshot');
ms_expect(is_array($old)&&$old['findings']===Service::read()['findings']&&$old['session']===$reports->get('session')&&$old['integrity']===$reports->get('integrity'),'Upgrade preserved findings and reports');
ms_expect(count(CoreWorkflow::read('','core.audit_integrity')['history']??array())>0,'Super admin history visible');
wp_set_current_user($admin);
ms_expect(!is_super_admin()&&current_user_can('manage_options'),'Ordinary site admin authority');
$ids=array_column(Service::read()['findings'],'check_id');
foreach(array('core.audit_integrity','core.audit_security','core.audit_roles') as $id){
    ms_expect(!in_array($id,$ids,true),'No protected summary: '.$id);
    ms_expect(empty(CoreWorkflow::read('',$id)['history']),'No protected history: '.$id);
}
ms_expect(in_array('core.audit_urls',$ids,true),'Site-local summary remains visible');
ms_expect(empty(CoreWorkflow::read('integrity')['detail'])&&empty(CoreWorkflow::read()['session']),'No protected report or session');
foreach(array('core_audit_deep','core_audit_continue','core_audit_cancel','core_audit_refresh','core_audit_provider_probe') as $action){
    ms_expect(CoreWorkflow::run($action,'nvd',$sessionId)==='restricted','Denied '.$action);
}
ms_expect(Service::run('integrity')==='restricted','Legacy integrity denied');
ms_expect(CoreWorkflow::run('core_audit_custom','core.audit_integrity')==='restricted','Custom integrity denied');
ms_expect($reports->get('session')['scan_id']===$sessionId,'Denied actions preserve session');
ms_expect(CoreWorkflow::run('core_audit_custom','core.audit_urls')==='saved','Site-local custom check remains available');
ms_expect($reports->get('session')['scan_id']===$sessionId,'Site-local check does not change protected scan');
wp_set_current_user($reader);
ms_expect(!current_user_can('manage_options')&&Service::read()['findings']===array()&&CoreWorkflow::read()===array(),'Subscriber cannot read');
ms_expect(CoreWorkflow::run('core_audit_quick')==='restricted','Subscriber cannot scan');
wp_set_current_user($super);
// Site switching belongs to the test harness only; plugin never traverses sites.
switch_to_blog($other);
try {
    ms_expect(get_current_blog_id()===$other,'Other site fixture selected');
    ms_expect((new CoreReportStore($wpdb))->get('session')===null,'No cross-site session');
    ms_expect((new CoreReportStore($wpdb))->get('integrity')===null,'No cross-site report');
    ms_expect(empty(CoreWorkflow::read('','core.audit_integrity')['history']),'No cross-site history');
    ms_expect(CoreWorkflow::run('core_audit_cancel','',$sessionId)==='restricted','Cross-site scan ID refused');
    ms_expect((new Storage($wpdb))->record(static function(){return array(new Finding('core.audit_urls','information','core_audit_url_observed','wordpress','site','limited',array('home_url_valid'=>false)));})==='saved','Other site independent write');
} finally { restore_current_blog(); }
ms_expect(get_current_blog_id()===$main&&$reports->get('session')['scan_id']===$sessionId,'Main session intact');
$mainRows=array_column(Service::read()['findings'],null,'check_id');
ms_expect(json_decode($mainRows['core.audit_urls']['evidence'],true)['home_url_valid']===true,'Other site write did not affect main site');
delete_option('wpi_ci_ms_snapshot');
ms_expect($networkCalls===0,'No external requests in permissions fixture');
echo "PASS: real multisite aggregate evidence, role boundaries, legacy action restrictions and cross-site report/storage isolation.\n";
