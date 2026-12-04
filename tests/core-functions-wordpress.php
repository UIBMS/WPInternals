<?php
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes')exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreFunctionTests.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreWorkflow.php';
use UIBMS\WPInternals\Diagnostics\CoreFunctionCheck;
use UIBMS\WPInternals\Diagnostics\CoreFunctionTests;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
use UIBMS\WPInternals\Diagnostics\CoreWorkflow;
function fwp($ok,$message){if(!$ok){fwrite(STDERR,"FAIL: ".$message.PHP_EOL);exit(1);}}
global $wpdb;$table=$wpdb->prefix.'uibms_core_function';$main=new CoreReportStore($wpdb);
wp_set_current_user(get_user_by('login','ci_admin')->ID);
if(($args[0]??'')==='before'){
    fwp($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($table)))===null,'GET/Quick and denied requests are inert');
    $before=array('session'=>$main->get('session'),'quick'=>$main->get('quick_latest'),'attachments'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'"),'fixture'=>hash_file('sha256',WP_PLUGIN_DIR.'/wp-internals/assets/fixtures/function-probe.png'));
    // Disposable integration snapshot only, not a product option.
    update_option('wpi_ci_function_before',$before,false);
}else{
    $before=get_option('wpi_ci_function_before');$rows=CoreFunctionTests::read();
    fwp(is_array($before)&&$before['session']===$main->get('session')&&$before['quick']===$main->get('quick_latest'),'Scanner state unchanged');
    fwp($rows['function_latest']['complete']&&$rows['function_usable']===$rows['function_latest'],'Seven completed native local checks and last usable');
    foreach($rows['function_latest']['results'] as $r)fwp(in_array($r['status'],array('healthy','information'),true),'Local fixture '.$r['check_id'].' '.$r['code']);
    $cache=$rows['function_cache']['results'][0];$e=json_decode($cache['evidence'],true);
    fwp($cache['status']==='healthy'&&$e['cleanup_verified']===true&&$e['matched']===true,'Native cache round-trip and cleanup');
    $media=$rows['function_media']['results'][0];
    if(wp_image_editor_supports(array('mime_type'=>'image/png')))fwp($media['status']==='healthy','Native in-memory PNG transform: '.$media['code']);
    else fwp($media['status']==='restricted','Optional native editor unavailable');
    echo 'PASS: native media result: '.($media['status']==='healthy'?'positive resize observed':'optional editor unavailable, correctly restricted').PHP_EOL;
    fwp($before['attachments']===(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'")&&$before['fixture']===hash_file('sha256',WP_PLUGIN_DIR.'/wp-internals/assets/fixtures/function-probe.png'),'No attachment or fixture modification');
    fwp((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===4,'Four fixed slots only');
    $state=CoreWorkflow::read('functions');fwp(isset($state['function_reports']['function_latest']),'Authorized report route');
    wp_set_current_user(get_user_by('login','wpi_ci_reader')->ID);
    fwp(CoreFunctionTests::read()===array()&&CoreFunctionTests::run('core_audit_function_tests')==='restricted','Subscriber denied');
    wp_set_current_user(get_user_by('login','ci_admin')->ID);
    // Explicit disposable filter verifies mismatch handling.
    $filter=static function($text,$raw){return 'unexpected';};
    add_filter('esc_html',$filter,10,2);
    fwp(CoreFunctionTests::run('core_audit_function_tests')==='saved','Native mismatch recorded');
    remove_filter('esc_html',$filter,10);
    $m=CoreFunctionTests::read();fwp($m['function_latest']['results'][2]['status']==='warning','Controlled mismatch not called healthy');
    $filter=static function(){return 'unexpected';};
    add_filter('pre_option_blog_public',$filter);
    fwp(CoreFunctionTests::run('core_audit_function_tests')==='saved','Partial suite recorded');
    remove_filter('pre_option_blog_public',$filter);
    $p=CoreFunctionTests::read();fwp(!$p['function_latest']['complete']&&$p['function_usable']===$m['function_usable'],'Partial attempt preserves last usable');
    $store=new CoreReportStore($wpdb,false,true);
    fwp($store->exclusive(static function($s){$s->put('function_cache',array('oversized'=>str_repeat('x',17000)));return 'saved';})==='restricted','16 KiB slot cap');
    fwp(CoreFunctionTests::read()['function_cache']===$rows['function_cache'],'Rejected oversize preserves probe evidence');
    delete_option('wpi_ci_function_before');
}
echo "PASS: functionality suite state, privacy, independent probes, native execution, bounded report and previous usable evidence.".PHP_EOL;
