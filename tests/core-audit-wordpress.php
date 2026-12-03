<?php
// Real WordPress/MySQL/MariaDB persistence and workflow test, disposable CI only.
if (!defined('ABSPATH')||!defined('WP_CLI')||!WP_CLI||getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes') exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/Service.php';
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreWorkflow.php';
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\Diagnostics\Finding;
use UIBMS\WPInternals\Diagnostics\CoreAudit;
use UIBMS\WPInternals\Diagnostics\CoreWorkflow;
use UIBMS\WPInternals\Diagnostics\CoreReportStore;
function wpdi_expect($ok,$message){if(!$ok)WP_CLI::error('WPDI: '.$message);}
global $wpdb;
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$reports=new CoreReportStore($wpdb);
$version=get_bloginfo('version');$locale=get_locale();
$requests=0;
$manifest=array();
// Real complete scoped fixture, not a sample presented as a complete manifest.
foreach(new FilesystemIterator(ABSPATH,FilesystemIterator::SKIP_DOTS) as $file){
    if(!$file->isLink()&&$file->isFile()&&!in_array($file->getFilename(),UIBMS\WPInternals\Diagnostics\CoreIntegrityScan::ROOT_EXCLUDED,true)&&UIBMS\WPInternals\Diagnostics\CoreIntegrityScan::safePath($file->getFilename()))$manifest[$file->getFilename()]=md5_file($file->getPathname());
}
foreach(array('wp-admin','wp-includes') as $dir){
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ABSPATH.$dir,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $file){
        if(!$file->isLink()&&$file->isFile()&&$file->getSize()<8388608){
            $relative=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getPathname(),strlen(ABSPATH)));
            if(UIBMS\WPInternals\Diagnostics\CoreIntegrityScan::safePath($relative))$manifest[$relative]=md5_file($file->getPathname());
        }
    }
}
wpdi_expect(count($manifest)>125,'Complete fixture manifest contains the real core tree');
$mock=static function($pre,$args,$url)use($version,$locale,$manifest,&$requests){
    if(($args['user-agent']??'')!=='WP Internals/0.0.24')return $pre;
    ++$requests;
    wpdi_expect($args['timeout']===3&&$args['sslverify']===true&&$args['redirection']===0&&$args['limit_response_size']===1048576,'Bounded HTTP');
    if($url==='https://api.wordpress.org/core/checksums/1.0/?'.http_build_query(array('version'=>$version,'locale'=>$locale),'','&',PHP_QUERY_RFC3986))$body=array('checksums'=>$manifest);
    elseif($url==='https://www.wpvulnerability.net/core/'.$version.'/')$body=array('error'=>0,'updated'=>time(),'data'=>array('version'=>$version,'vulnerability'=>array(array('name'=>'Synthetic core advisory CVE-2026-12345','link'=>'https://example.invalid/advisory','impact'=>array('cvss'=>array('score'=>7.5))))));
    elseif(strpos($url,'https://api.wordpress.org/core/version-check/1.7/?version='.rawurlencode($version).'&locale='.rawurlencode($locale).'&php=')===0)$body=array('offers'=>array(array('response'=>'latest','version'=>$version)));
    else return new WP_Error('wpdi_unexpected','Unexpected test request');
    return array('headers'=>array(),'body'=>json_encode($body),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$mock,10,3);
wpdi_expect(Service::run('core_audit_quick')==='saved','Quick groups save');
wpdi_expect($requests===0,'Quick groups no explicit external requests');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(array_merge(CoreAudit::QUICK_A,CoreAudit::QUICK_B) as $id)wpdi_expect(isset($rows[$id]),'Quick finding stored '.$id);
wpdi_expect(Service::run('core_audit_custom','core.audit_security')==='saved','Custom local selection');
wpdi_expect(Service::run('core_audit_custom','database.version')==='restricted','Cross-module group rejected');
wpdi_expect(Service::run('core_audit_deep')==='saved','Deep scan session created');
$session=$reports->get('session');
wpdi_expect(CoreWorkflow::active($session)&&$session['phase']==='quick_b','First deep stage persisted');
$id=$session['scan_id'];
wpdi_expect(Service::run('core_audit_continue','',str_repeat('0',32))==='restricted','Stale scan ID rejected');
wpdi_expect(Service::run('core_audit_deep')==='busy','No replacement of active scan');
wpdi_expect($reports->get('session')===$session,'Read-only pause retains exact session');
wpdi_expect(Service::run('core_audit_cancel','',$id)==='saved'&&$reports->get('session')['phase']==='cancelled','Cancel persists state');
wpdi_expect(Service::run('core_audit_deep')==='saved','Restart after cancellation');
$session=$reports->get('session');$id=$session['scan_id'];$steps=0;
while(CoreWorkflow::active($session)&&$steps++<350){
    wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','Advance '.$session['phase']);
    $session=$reports->get('session');
}
wpdi_expect($session['phase']==='complete'&&$steps>5,'Deep session completed in bounded stages');
$ir=$reports->get('integrity');$vr=$reports->get('vulnerabilities');
wpdi_expect(is_array($ir)&&$ir['expected_count']===count($manifest)&&$ir['counts']['matching']===count($manifest)&&$ir['inventory_complete'],'Persisted exact fixture manifest and real core inventory: '.json_encode(array('expected'=>count($manifest),'observed'=>$ir['expected_count']??null,'counts'=>$ir['counts']??null,'inventory_complete'=>$ir['inventory_complete']??null,'inventory_unverified'=>$ir['inventory_unverified']??null,'unexpected_total'=>$ir['unexpected_total']??null)));
wpdi_expect(is_array($vr)&&$vr['counts']['high']===1&&count($vr['advisories'])===1,'Persisted advisory detail');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(CoreAudit::CATEGORIES as $check)wpdi_expect(isset($rows[$check]),'All thirteen latest stored '.$check);
wpdi_expect($requests===3,'One request per explicit deep external stage');
for($i=0;$i<12;++$i)wpdi_expect(Service::run('database')==='saved','Other diagnostic run');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(CoreAudit::CATEGORIES as $check)wpdi_expect(isset($rows[$check]),'Other modules do not hide '.$check);
wpdi_expect($reports->get('integrity')===$ir&&$reports->get('vulnerabilities')===$vr,'Reports not evicted by other modules');
remove_filter('pre_http_request',$mock,10);
$offline=static function($pre,$args,$url){return ($args['user-agent']??'')==='WP Internals/0.0.24'?new WP_Error('wpdi_offline','Fixture offline'):$pre;};
add_filter('pre_http_request',$offline,10,3);
wpdi_expect(Service::run('core_audit_custom','core.audit_vulnerabilities')==='saved','Unavailable retry records result');
$latest=array_column(Service::read()['findings'],null,'check_id');
wpdi_expect($latest['core.audit_vulnerabilities']['status']==='not_verified'&&$reports->get('vulnerabilities')===$vr,'Unavailable retry preserves previous detailed report');
$history=(new Storage($wpdb))->history('core.audit_vulnerabilities');
wpdi_expect(count($history)>=2&&in_array('warning',array_column($history,'status'),true),'Prior usable result accessible in history');
remove_filter('pre_http_request',$offline,10);
$reader=get_user_by('login','wpi_ci_reader');wp_set_current_user($reader->ID);
wpdi_expect(Service::run('core_audit_quick')==='restricted'&&CoreWorkflow::read('vulnerabilities')===array(),'Subscriber cannot read or run');
wp_set_current_user(get_user_by('login','ci_admin')->ID);
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_diagnostics")===Storage::MAX_ROWS,'Original retention cap preserved');
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_core_reports")<=count(CoreReportStore::KEYS),'Bounded report slots');
WP_CLI::success('WPDI: real native categories, persistent scan sessions, reports, cancellation, privacy, advisory outage and cross-module retention.');
