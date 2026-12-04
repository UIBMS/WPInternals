<?php
/** Disposable native version upgrade and retained data gate. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes') exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/Service.php';
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\Storage;
function up5($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: main upgrade ".$msg.PHP_EOL);exit(1);}}
global $wpdb;
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$d=$wpdb->prefix.'uibms_diagnostics';$e=$wpdb->prefix.'uibms_events';
$read=static function($table)use($wpdb){return $wpdb->get_results("SELECT * FROM \x60$table\x60 ORDER BY id",ARRAY_A);};
if(($args[0]??'')==='before'){
    foreach(array('runtime','core','database') as $group)up5(Service::run($group)==='saved','Baseline '.$group.' result');
    up5($wpdb->insert($e,array('operation_id'=>'ci-upgrade-reserved','event_type'=>'fixture','outcome'=>'test','created_at'=>gmdate('Y-m-d H:i:s')))===1,'Reserved historical event');
    update_option('wpi_ci_upgrade_snapshot',array('diagnostics'=>$read($d),'events'=>$read($e),'schema'=>(string)get_option(Storage::OPTION)),false);
    echo 'PASS: actual v0.0.7 baseline native records and reserved event created.'.PHP_EOL;
}else{
    $old=get_option('wpi_ci_upgrade_snapshot');
    up5(is_array($old)&&count($old['diagnostics'])>=15,'Prior real data present');
    up5($read($d)===$old['diagnostics']&&$read($e)===$old['events']&&(string)get_option(Storage::OPTION)===$old['schema'],'Replacement preserved records and schema');
    $view=Service::read();up5($view['storage']==='ready','Existing storage readable after upgrade');
    $current=array_column($view['findings'],null,'check_id');
    foreach($old['diagnostics'] as $row)up5(isset($current[$row['check_id']])&&$current[$row['check_id']]['evidence']===$row['evidence'],'Existing finding readable');
    foreach(array('uibms_core_reports','uibms_core_advisory','uibms_core_files','uibms_core_runs','uibms_core_security','uibms_core_cron','uibms_core_function') as $suffix)
        up5($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix.$suffix)))===null,'No eager new report schema');
    up5(Service::run('php')==='saved','New PHP group writes compatible existing schema');
    $after=$read($d);
    up5(count($after)===count($old['diagnostics'])+7&&array_slice($after,0,count($old['diagnostics']))===$old['diagnostics']&&$read($e)===$old['events'],'New group preserves earlier evidence and events');
    delete_option('wpi_ci_upgrade_snapshot');
    echo 'PASS: v0.0.7 to candidate upgrade, existing schema/readable findings preserved, no eager report tables, new PHP group and reserved event preserved.'.PHP_EOL;
}
