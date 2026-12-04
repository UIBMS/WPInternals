<?php
/** Disposable fixture only, after the authenticated HTTP scheduling action. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes')exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreCronProbe.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreWorkflow.php';
use UIBMS\WPInternals\Diagnostics\CoreCronProbe;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
use UIBMS\WPInternals\Diagnostics\CoreWorkflow;
function cwp_expect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
global $wpdb;$store=new CoreReportStore($wpdb,true);
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$r=$store->get('cron_test');
cwp_expect(CoreCronProbe::valid($r),'Stored one-shot state');
if(($args[0]??'')==='scheduled'){
    cwp_expect($r['state']==='pending'&&wp_next_scheduled(CoreCronProbe::HOOK,array($r['id']))===$r['scheduled_at'],'Exact isolated native event scheduled');
    cwp_expect(CoreCronProbe::start()==='busy','Pending test not replaced');
    cwp_expect(CoreCronProbe::cancel(str_repeat('b',32))==='restricted','Stale cancellation rejected');
    CoreCronProbe::observe(str_repeat('b',32));cwp_expect($store->get('cron_test')===$r,'Unmatched callback cannot mark observed');
    wp_set_current_user(get_user_by('login','wpi_ci_reader')->ID);
    cwp_expect(CoreCronProbe::read()===null&&CoreCronProbe::start()==='restricted'&&CoreCronProbe::cancel($r['id'])==='restricted','Subscriber cannot view or mutate probe');
    wp_set_current_user(get_user_by('login','ci_admin')->ID);
    cwp_expect(CoreCronProbe::cancel($r['id'])==='saved'&&wp_next_scheduled(CoreCronProbe::HOOK,array($r['id']))===false,'Exact cancellation');
    cwp_expect(CoreCronProbe::start()==='saved','Explicit replacement after cancellation');
    $r=$store->get('cron_test');cwp_expect($r['state']==='pending','New pending test');
    $cron=_get_cron_array();$n=0;
    foreach($cron as $hooks)if(isset($hooks[CoreCronProbe::HOOK]))$n+=count($hooks[CoreCronProbe::HOOK]);
    cwp_expect($n===1,'At most one plugin-owned event in normal flow');
} else {
    cwp_expect($r['state']==='observed'&&$r['executed_at']>=$r['scheduled_at'],'Real native WP-CLI single event callback persisted');
    cwp_expect(wp_next_scheduled(CoreCronProbe::HOOK,array($r['id']))===false,'Single event consumed');
    cwp_expect(CoreCronProbe::read()['status']==='observed','Authorized observation');
    cwp_expect(CoreWorkflow::read('cron')['cron_probe']['status']==='observed','Cron detail route reads probe');
    cwp_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_core_cron")===1,'Single bounded probe slot');
    CoreCronProbe::observe($r['id']);cwp_expect($store->get('cron_test')===$r,'Duplicate callback cannot overwrite observation');
    $bad=$r;$bad['oversized']=str_repeat('x',1100);
    $out=$store->exclusive(static function(CoreReportStore $s)use($bad){$s->put('cron_test',$bad);return 'saved';});
    cwp_expect($out==='restricted'&&$store->get('cron_test')===$r,'Probe write rejects oversized payload');
    $table=$wpdb->prefix.'uibms_core_cron';
    cwp_expect($wpdb->update($table,array('payload'=>'invalid-json'),array('report_key'=>'cron_test'))===1,'Corrupt disposable probe fixture');
    cwp_expect(CoreCronProbe::start()==='restricted'&&$store->get('cron_test')===null,'Unreadable existing record cannot create another event');
    cwp_expect($store->exclusive(static function(CoreReportStore $s)use($r){$s->put('cron_test',$r);return 'saved';})==='saved','Restore disposable observed record');
}
echo "PASS: explicit native Cron scheduling/cancellation, authority and fixed-slot execution evidence.".PHP_EOL;
