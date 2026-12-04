<?php
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/Service.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/Runtime.php';
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\Lifecycle;
use UIBMS\WPInternals\Diagnostics\RuntimeDiagnostics;
function dia5($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: DIA-05 ".$msg.PHP_EOL);exit(1);}}
global $wpdb;
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$table=$wpdb->prefix.'uibms_diagnostics';
$rows=static function()use($wpdb,$table){
    return $wpdb->get_results("SELECT id,run_id,check_id,status,code,source,scope,confidence,evidence,measured_at FROM \x60$table\x60 ORDER BY id",ARRAY_A);
};
$view=Service::read();dia5($view['storage']==='ready','storage available');
$snapshot=static function()use($rows){
    // Only the two relevant fixed hooks: unrelated native cron changes
    // are not evidence of diagnostic scheduling.
    $events=array();
    foreach(_get_cron_array() as $time=>$hooks)foreach(array('wp_site_health_scheduled_check','uibms_wpi_cron_probe') as $hook)
        if(isset($hooks[$hook]))$events[$time][$hook]=$hooks[$hook];
    return array('rows'=>hash('sha256',serialize($rows())),'cron'=>hash('sha256',serialize($events)));
};
$mode=$args[0]??'';
if($mode==='before'){
    foreach($view['findings'] as $r)dia5(!in_array($r['check_id'],RuntimeDiagnostics::IDS,true)&&strpos($r['check_id'],'health.')!==0,'No implicit runtime/native group on ordinary GET');
    update_option('wpi_ci_dia05_before',$snapshot(),false);
}elseif($mode==='inert'){
    dia5(get_option('wpi_ci_dia05_before')===$snapshot(),'GET and denied requests leave diagnostics and cron unchanged');
}else{
    $by=array_column($view['findings'],null,'check_id');
    $php=array_merge(array('runtime.php_version'),RuntimeDiagnostics::IDS);
    foreach($php as $id){
        dia5(isset($by[$id]),'Missing '.$id);
        $r=$by[$id];dia5($r['source']==='php_runtime'&&$r['scope']==='runtime'&&!in_array($r['code'],array('check_failed','budget_exhausted','prerequisite_unavailable'),true),'Unexpected runtime evidence '.$id);
    }
    $e=static function($id)use($by){return json_decode($by[$id]['evidence'],true);};
    dia5($e('runtime.php_version')['php_version_id']===PHP_VERSION_ID,'Actual installed PHP version');
    $today=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    dia5($by['runtime.lifecycle']['code']===Lifecycle::php(PHP_VERSION_ID,$today)[1],'Lifecycle decision against measured PHP and clock');
    foreach(RuntimeDiagnostics::EXTENSIONS as $name)dia5($e('runtime.extensions')[$name]===extension_loaded($name),'Native extension observation '.$name);
    $limits=get_option('wpi_ci_dia05_http_limits',null);
    dia5(is_array($limits),'Independent native HTTP effective settings captured');
    dia5($e('runtime.memory')['php_memory_bytes']===$limits['memory_limit'],'Effective native HTTP memory measurement');
    $req=$e('runtime.request_limits');
    dia5($req['upload_bytes']===$limits['upload_max_filesize']&&$req['post_bytes']===$limits['post_max_size']&&$req['execution_seconds']===$limits['max_execution_time']&&$req['input_variables']===$limits['max_input_vars'],'Effective native HTTP request limits');
    delete_option('wpi_ci_dia05_http_limits');
    $ver=explode('.',get_bloginfo('version'));
    dia5($e('runtime.wordpress')['wp_major']===(int)$ver[0]&&$e('runtime.wordpress')['wp_minor']===(int)$ver[1],'Real WordPress version');
    dia5(isset($e('runtime.database_advisor')['major'],$e('runtime.database_advisor')['minor']),'Actual database version evidence');
    foreach(array('health.scheduled_events','health.ssl_support') as $id){
        dia5(isset($by[$id])&&$by[$id]['source']==='wordpress_site_health','Actual native method '.$id);
        $ev=$e($id);dia5($ev['native_check']===true&&$ev['active_network_test']===false&&$ev['http_requests']===0,'Local method only '.$id);
    }
    foreach(array('health.rest_availability','health.loopback_requests') as $id){
        dia5($by[$id]['status']==='restricted'&&$by[$id]['code']==='health_same_origin_required','HTTP fixture cannot establish authenticated HTTPS '.$id);
    }
    $r=$by['health.dotorg_communication'];$ev=$e('health.dotorg_communication');
    dia5($r['status']==='not_verified'&&$r['code']==='health_native_unknown'&&$ev['http_requests']===1&&$ev['request_intercepted']===true,'Real native method intercepted, not falsely successful');
    dia5(strpos(json_encode($view),'WPI_PRIVATE_NATIVE_HEALTH_FIXTURE')===false,'No raw native private text in stored evidence');
    dia5(get_option('wpi_ci_dia05_before')['cron']===$snapshot()['cron'],'No plugin-created scheduled event');
    delete_option('wpi_ci_dia05_before');
    echo 'PASS: real seven-check PHP group and five native Site Health outcomes; HTTP-only authenticated checks restricted and intercepted WordPress.org transport unverified.'.PHP_EOL;
}
