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
function wpdi_nvd_fixture(string $version): array {
    $match=array('vulnerable'=>true,'criteria'=>'cpe:2.3:a:wordpress:wordpress:'.$version.':*:*:*:*:*:*:*');
    $cve=array('id'=>'CVE-2026-12345','vulnStatus'=>'Analyzed','configurations'=>array(array('nodes'=>array(array('cpeMatch'=>array($match))))),'metrics'=>array('cvssMetricV31'=>array(array('cvssData'=>array('baseScore'=>7.5)))),'cisaExploitAdd'=>'2026-01-01');
    return array('format'=>'NVD_CVE','version'=>'2.0','timestamp'=>gmdate('Y-m-d\TH:i:s').'.000','startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>array(array('cve'=>$cve)));
}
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
    elseif($url===UIBMS\WPInternals\Diagnostics\CoreIntelligence::nvdUrl($version))$body=wpdi_nvd_fixture($version);
    elseif(strpos($url,'https://api.wordpress.org/core/version-check/1.7/?version='.rawurlencode($version).'&locale='.rawurlencode($locale).'&php=')===0)$body=array('offers'=>array(array('response'=>'latest','version'=>$version)));
    else return new WP_Error('wpdi_unexpected','Unexpected test request');
    return array('headers'=>array(),'body'=>json_encode($body),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$mock,10,3);
wpdi_expect(Service::run('core_audit_quick')==='saved','Quick groups save');
wpdi_expect($requests===0,'Quick groups no explicit external requests');
// Disposable native cron fixture: retain an observed overdue event while
// the bounded inventory has more entries than it can examine.
$cronBefore=_get_cron_array();
$hook='wpi_ci_partial_cron';
$time=time()-600;$events=array();
for($i=0;$i<1001;$i++)$events[md5((string)$i)]=array('schedule'=>false,'args'=>array($i));
$fixture=array($time=>array($hook=>$events));
try {
    wpdi_expect(_set_cron_array($fixture)!==false,'Disposable partial cron fixture saved');
    wpdi_expect(Service::run('core_audit_quick')==='saved','Partial warning Quick saved');
    $partialQuick=$reports->get('quick_latest');
    $partialRows=array_column(Service::read()['findings'],null,'check_id');
    $cron=$partialRows['core.audit_cron'];
    $expectedUnavailable=0;
    foreach(array_merge(CoreAudit::QUICK_A,CoreAudit::QUICK_B) as $checkId){
        $r=$partialRows[$checkId];$ev=json_decode($r['evidence'],true);
        if(in_array($r['status'],array('restricted','not_verified'),true)||($checkId==='core.audit_cron'&&!$ev['cron_sample_complete'])||($checkId==='core.audit_permissions'&&(($ev['permission_unknown']??0)>0||($ev['paths_unreadable']??0)>0)))++$expectedUnavailable;
    }
    wpdi_expect($partialQuick['recorded']===11&&$partialQuick['unavailable']===$expectedUnavailable&&$partialQuick['state']==='partial'&&$cron['status']==='warning'&&!json_decode($cron['evidence'],true)['cron_sample_complete'],'Observed warning and incomplete coverage both retained');
} finally { _set_cron_array($cronBefore); }
wpdi_expect(Service::run('core_audit_quick')==='saved'&&$requests===0,'Restored native cron fixture and local-only Quick');
$quick=$reports->get('quick_latest');wpdi_expect($quick['recorded']===11&&$quick['intended']===11&&in_array($quick['state'],array('complete','partial'),true),'Independent Quick check summary records all intended categories');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(array_merge(CoreAudit::QUICK_A,CoreAudit::QUICK_B) as $id)wpdi_expect(isset($rows[$id]),'Quick finding stored '.$id);
wpdi_expect(Service::run('core_audit_custom','core.audit_security')==='saved','Custom advanced local selection');
$securityBefore=$reports->get('security_latest');
wpdi_expect(is_array($securityBefore)&&$securityBefore['format']===1&&$requests===0,'Local security report saved without HTTP');
$securityFixture=wp_insert_user(array('user_login'=>'wpi_private_security_fixture','user_pass'=>wp_generate_password(24),'user_email'=>'wpi-security-fixture@example.invalid','role'=>'subscriber'));
wpdi_expect(!is_wp_error($securityFixture),'Disposable security account created');
$fixtureUser=new WP_User($securityFixture);$fixtureUser->add_cap('manage_options',true);$fixtureUser->add_cap('edit_users',false);
add_user_meta($securityFixture,'session_tokens',array('PRIVATE_SESSION_FIXTURE'=>array('expiration'=>1)));
add_user_meta($securityFixture,'_application_passwords',array(array('password'=>'PRIVATE_PASSWORD_HASH_FIXTURE')));
try{
    wpdi_expect(Service::run('core_audit_custom','core.audit_roles')==='saved','Advanced roles custom selection');
    $sr=$reports->get('security_latest');$serialized=json_encode($sr);
    wpdi_expect($sr['members']['security_members_evaluated']>0&&$sr['members']['security_nonadmin_elevated']>=1&&$sr['members']['security_direct_grants']>=1&&$sr['capabilities']['manage_options']>=2,'Stored direct capability evaluated');
    wpdi_expect($sr['members']['security_session_meta']>=1&&$sr['members']['security_app_meta']>=1,'Presence only observations');
    foreach(array('PRIVATE_SESSION_FIXTURE','PRIVATE_PASSWORD_HASH_FIXTURE','wpi_private_security_fixture','wpi-security-fixture@example.invalid') as $private)wpdi_expect(strpos($serialized,$private)===false,'Private data excluded');
    $usable=$reports->get('security_usable');
    add_user_meta($securityFixture,$wpdb->get_blog_prefix(get_current_blog_id()).'capabilities',array('subscriber'=>true));
    wpdi_expect(Service::run('core_audit_custom','core.audit_roles')==='saved','Duplicate capability metadata records are handled');
    $partial=$reports->get('security_latest');
    wpdi_expect(!$partial['complete']&&$partial['members']['security_members_unverified']>=1&&$reports->get('security_usable')===$usable,'Partial survey preserves last complete report');
    delete_user_meta($securityFixture,$wpdb->get_blog_prefix(get_current_blog_id()).'capabilities',array('subscriber'=>true));
    wpdi_expect(Service::run('core_audit_custom','core.audit_roles')==='saved','Restore valid disposable account fixture');
    $sr=$reports->get('security_latest');
    wpdi_expect(Service::run('core_audit_quick')==='saved'&&$reports->get('security_latest')===$sr,'Quick leaves detailed security report intact');
    wp_set_current_user($securityFixture);
    wpdi_expect(!isset(CoreWorkflow::read('security_latest')['detail']),'Insufficient authority cannot fetch detailed report');
    foreach(Service::read()['findings'] as $entry)wpdi_expect($entry['source']!=='core_security_audit','Advanced summary is not exposed to restricted user');
    foreach(CoreWorkflow::read('','core.audit_roles')['history'] as $entry)wpdi_expect($entry['source']!=='core_security_audit','Advanced history is not exposed to restricted user');
    wpdi_expect(Service::run('core_audit_custom','core.audit_roles')==='saved'&&!isset(CoreWorkflow::read('security_latest')['detail']),'Manage options without list users cannot read advanced report');
    wp_set_current_user(get_user_by('login','ci_admin')->ID);
}finally{
    wp_set_current_user(get_user_by('login','ci_admin')->ID);
    require_once ABSPATH.'wp-admin/includes/user.php';
    wp_delete_user($securityFixture);
}
wpdi_expect($requests===0,'Advanced security checks no external requests');
wpdi_expect(Service::run('core_audit_custom','database.version')==='restricted','Cross-module group rejected');
wpdi_expect(Service::run('core_audit_deep')==='saved','Deep scan session created');
$session=$reports->get('session');
wpdi_expect(CoreWorkflow::active($session)&&$session['phase']==='quick_b','First deep stage persisted');
$id=$session['scan_id'];
wpdi_expect(Service::run('core_audit_continue','',str_repeat('0',32))==='restricted','Stale scan ID rejected');
wpdi_expect(Service::run('core_audit_deep')==='busy','No replacement of active scan');
wpdi_expect($reports->get('session')===$session,'Read-only pause retains exact session');
wpdi_expect(Service::run('core_audit_quick')==='saved'&&$reports->get('session')===$session&&$reports->get('quick_latest')['recorded']===11,'Quick check does not replace paused deep scan');
wpdi_expect($requests===0,'Separate quick check uses no explicit external requests');
wpdi_expect(Service::run('core_audit_provider_probe','nvd')==='saved'&&$reports->get('probe_nvd')['state']==='parsed'&&$reports->get('session')===$session,'Provider verification leaves active session intact');
wpdi_expect(Service::run('core_audit_provider_probe','unknown')==='restricted','Unapproved provider rejected');
$requests=0;
wpdi_expect(Service::run('core_audit_cancel','',$id)==='saved'&&$reports->get('session')['phase']==='cancelled','Cancel persists state');
wpdi_expect(Service::run('core_audit_deep')==='saved','Restart after cancellation');
$session=$reports->get('session');$id=$session['scan_id'];$steps=0;
while(CoreWorkflow::active($session)&&$steps++<350){
    $savedSteps=$session['saved_steps'];
    wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','Advance '.$session['phase']);
    $session=$reports->get('session');
    wpdi_expect($session['saved_steps']===$savedSteps+1,'Every successful manual continuation advances its saved step counter');
}
wpdi_expect($session['phase']==='complete'&&$steps>5&&$session['completed_stages']===8,'Deep session completed eight bounded stages');
wpdi_expect(is_array($reports->get('security_latest')),'Deep advanced security stage saved');
$ir=$reports->get('integrity');$vr=$reports->get('vulnerabilities');
wpdi_expect(is_array($ir)&&$ir['expected_count']===count($manifest)&&$ir['counts']['matching']===count($manifest)&&$ir['inventory_complete'],'Persisted exact fixture manifest and real core inventory: '.json_encode(array('expected'=>count($manifest),'observed'=>$ir['expected_count']??null,'counts'=>$ir['counts']??null,'inventory_complete'=>$ir['inventory_complete']??null,'inventory_unverified'=>$ir['inventory_unverified']??null,'unexpected_total'=>$ir['unexpected_total']??null)));
wpdi_expect(is_array($vr)&&$vr['counts']['high']===1&&count($vr['advisories'])===1,'Persisted advisory detail');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(CoreAudit::CATEGORIES as $check)wpdi_expect(isset($rows[$check]),'All thirteen latest stored '.$check);
wpdi_expect($requests===4,'One request per explicit deep external stage');
$firstFileReport=$reports->get('file_latest');$firstFileBaseline=$reports->get('file_baseline');
wpdi_expect(is_array($firstFileReport)&&$firstFileReport['complete']&&$firstFileReport['counts']['survey_hashed']>125&&$firstFileReport['comparison']==='no_baseline'&&$firstFileBaseline['scan_id']===$id,'Deep survey establishes a complete baseline: '.json_encode(array('complete'=>$firstFileReport['complete']??null,'reason'=>$firstFileReport['reason']??null,'counts'=>$firstFileReport['counts']??null,'unverified_paths'=>array_slice(array_keys(array_filter($firstFileReport['issues']??array(),static function($row){return in_array('hash_unverified',$row[2],true);})),0,5))));
wpdi_expect($rows['core.audit_permissions']['source']==='core_filesystem_survey','Recursive permissions finding persisted');
$finishFileSurvey=static function()use($reports){
    $session=$reports->get('session');$id=$session['scan_id'];$steps=0;
    while(CoreWorkflow::active($session)&&$steps++<350){
        wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','Advance local survey '.$session['phase']);
        $session=$reports->get('session');
    }
    wpdi_expect($session['phase']==='complete','Local survey finished');
    return $reports->get('file_latest');
};
$fixturePath=ABSPATH.'wp-includes/wpi-ci-file-observation.txt';$fixtureLink=ABSPATH.'wp-includes/wpi-ci-file-link';
wpdi_expect(!file_exists($fixturePath)&&!is_link($fixtureLink),'Disposable fixture paths unused');
try{
    file_put_contents($fixturePath,'disposable content fixture');chmod($fixturePath,0666);
    wpdi_expect(Service::run('core_audit_custom','core.audit_permissions')==='saved','Standalone local survey starts');
    $pausedFileSession=$reports->get('session');
    wpdi_expect($pausedFileSession['mode']==='permissions'&&$pausedFileSession['phase']==='file_survey'&&$reports->get('file_baseline')===$firstFileBaseline,'Paused survey leaves prior baseline unchanged');
    wpdi_expect(CoreWorkflow::read('file_latest')['detail']===$firstFileReport&&$reports->get('session')===$pausedFileSession,'Reading survey report cannot advance session');
    wpdi_expect(Service::run('core_audit_cancel','',$pausedFileSession['scan_id'])==='saved'&&$reports->get('file_baseline')===$firstFileBaseline,'Cancelled survey retains baseline');
    wpdi_expect(Service::run('core_audit_custom','core.audit_permissions')==='saved','Restart local survey');
    $secondFileReport=$finishFileSurvey();
    wpdi_expect($secondFileReport['complete']&&$secondFileReport['comparison']==='complete'&&in_array('added',$secondFileReport['changes']['wp-includes/wpi-ci-file-observation.txt']??array(),true)&&in_array('world_write',$secondFileReport['issues']['wp-includes/wpi-ci-file-observation.txt'][2]??array(),true),'Actual added file and other-write observation');
    $secondBaseline=$reports->get('file_baseline');
    unlink($fixturePath);wpdi_expect(symlink(WP_CONTENT_DIR,$fixtureLink),'Disposable link created');
    wpdi_expect(Service::run('core_audit_custom','core.audit_permissions')==='saved','Partial local survey starts');
    $partialFileReport=$finishFileSurvey();
    wpdi_expect(!$partialFileReport['complete']&&$partialFileReport['comparison']==='partial'&&$partialFileReport['change_counts']['removed']===0&&isset($partialFileReport['issues']['wp-includes/wpi-ci-file-link'])&&$reports->get('file_baseline')===$secondBaseline&&$reports->get('file_usable')===$secondFileReport,'Incomplete inventory retains complete baseline, does not claim deletion');
    wpdi_expect($requests===4&&$reports->get('integrity')===$ir&&$reports->get('vulnerabilities')===$vr,'Local survey has no external request or replacement of checksum/advisory reports');
}finally{
    if(is_link($fixtureLink))unlink($fixtureLink);
    if(is_file($fixturePath))unlink($fixturePath);
}
for($i=0;$i<12;++$i)wpdi_expect(Service::run('database')==='saved','Other diagnostic run');
$rows=array_column(Service::read()['findings'],null,'check_id');
foreach(CoreAudit::CATEGORIES as $check)wpdi_expect(isset($rows[$check]),'Other modules do not hide '.$check);
wpdi_expect($reports->get('integrity')===$ir&&$reports->get('vulnerabilities')===$vr,'Reports not evicted by other modules');
remove_filter('pre_http_request',$mock,10);
$offline=static function($pre,$args,$url){return ($args['user-agent']??'')==='WP Internals/0.0.24'?new WP_Error('wpdi_offline','Fixture offline'):$pre;};
add_filter('pre_http_request',$offline,10,3);
wpdi_expect(Service::run('core_audit_custom','core.audit_vulnerabilities')==='saved','Unavailable retry begins');
$retry=$reports->get('session');
wpdi_expect(Service::run('core_audit_continue','',$retry['scan_id'])==='saved','Unavailable retry records result');
$latest=array_column(Service::read()['findings'],null,'check_id');
wpdi_expect($latest['core.audit_vulnerabilities']['status']==='not_verified'&&$reports->get('vulnerabilities')===$vr,'Unavailable retry preserves previous detailed report');
$history=(new Storage($wpdb))->history('core.audit_vulnerabilities');
wpdi_expect(count($history)>=2&&in_array('warning',array_column($history,'status'),true),'Prior usable result accessible in history');
remove_filter('pre_http_request',$offline,10);
// WPDI-01 integration: persist each NVD page, wait without network, retain usable reports.
$paginationRequests=0;$laterPageFails=false;
$paginated=static function($pre,$args,$url)use($version,&$paginationRequests,&$laterPageFails){
    if(($args['user-agent']??'')!=='WP Internals/0.0.24')return $pre;
    ++$paginationRequests;
    if($url==='https://www.wpvulnerability.net/core/'.$version.'/'){
        $body=array('error'=>0,'updated'=>time(),'data'=>array('version'=>$version,'vulnerability'=>array()));
    }elseif($url===UIBMS\WPInternals\Diagnostics\CoreIntelligence::nvdUrl($version,0)||$url===UIBMS\WPInternals\Diagnostics\CoreIntelligence::nvdUrl($version,50)){
        $offset=$url===UIBMS\WPInternals\Diagnostics\CoreIntelligence::nvdUrl($version,0)?0:50;
        if($offset===50&&$laterPageFails)return new WP_Error('wpdi_offline','Fixture later page unavailable');
        $count=$offset===0?50:1;
        $body=wpdi_nvd_fixture($version);$entry=$body['vulnerabilities'][0];
        $body['startIndex']=$offset;$body['totalResults']=51;$body['resultsPerPage']=$count;$body['vulnerabilities']=array();
        for($i=0;$i<$count;++$i){$entry['cve']['id']='CVE-2026-'.(20000+$offset+$i);$body['vulnerabilities'][]=$entry;}
    }else return new WP_Error('wpdi_unexpected','Unexpected paginated request');
    return array('headers'=>array(),'body'=>json_encode($body),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$paginated,10,3);
$previousNvd=$reports->get('vulnerabilities_nvd');
$expireFixtureWait=static function()use($reports){
    return $reports->exclusive(static function(CoreReportStore $store){
        $work=$store->get('advisory_work');$s=$store->get('session');
        // Fixture clock adjustment only, after validating real waiting behavior.
        $work['nvd_next_at']=time()-1;$s['nvd_next_at']=time()-1;
        $store->put('advisory_work',$work);$store->put('session',$s);return 'saved';
    });
};
wpdi_expect(Service::run('core_audit_custom','core.audit_vulnerabilities')==='saved','Paginated scan begins');
$session=$reports->get('session');$id=$session['scan_id'];
wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','First NVD page saved');
$session=$reports->get('session');$work=$reports->get('advisory_work');
wpdi_expect($session['phase']==='vulnerability_nvd'&&$session['nvd_pages']===1&&$work['nvd']['received']===50&&$work['nvd']['partial']&&$paginationRequests===2,'Persisted first page, one request per step');
wpdi_expect($reports->get('vulnerabilities')===$vr&&$reports->get('vulnerabilities_nvd')===$previousNvd,'Incomplete in-flight scan leaves usable reports unchanged');
wpdi_expect(CoreWorkflow::continuationDelay($session)>0&&Service::run('core_audit_continue','',$id)==='saved'&&$paginationRequests===2,'Cooldown prevents an early second request');
wpdi_expect($expireFixtureWait()==='saved','Fixture clock advances');
wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','Second NVD page saved');
$completedNvd=$reports->get('vulnerabilities_nvd');$completedCombined=$reports->get('vulnerabilities');
wpdi_expect($reports->get('session')['phase']==='complete'&&$completedNvd['received']===51&&$completedNvd['pages']===2&&!$completedNvd['partial']&&count($completedCombined['advisories'])===51&&$paginationRequests===3,'Full 51-result report retained');
$laterPageFails=true;
wpdi_expect(Service::run('core_audit_custom','core.audit_vulnerabilities')==='saved','Second paginated scan begins');
$id=$reports->get('session')['scan_id'];
wpdi_expect(Service::run('core_audit_continue','',$id)==='saved'&&$expireFixtureWait()==='saved','First page persisted again');
wpdi_expect(Service::run('core_audit_continue','',$id)==='saved','Later outage ends with partial coverage');
$partialCombined=$reports->get('vulnerabilities');
wpdi_expect($reports->get('session')['phase']==='complete'&&$partialCombined['partial']&&count($partialCombined['advisories'])===50&&$reports->get('vulnerabilities_previous')===$completedCombined&&$reports->get('vulnerabilities_nvd')===$completedNvd,'Partial report and previous usable reports both retained');
remove_filter('pre_http_request',$paginated,10);
$reader=get_user_by('login','wpi_ci_reader');wp_set_current_user($reader->ID);
wpdi_expect(!isset(CoreWorkflow::read('security_latest')['detail']),'Subscriber cannot read advanced security report');
wpdi_expect(Service::run('core_audit_quick')==='restricted'&&Service::run('core_audit_custom','core.audit_permissions')==='restricted'&&CoreWorkflow::read('file_latest')===array()&&CoreWorkflow::read('vulnerabilities')===array(),'Subscriber cannot read or run');
wp_set_current_user(get_user_by('login','ci_admin')->ID);
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_diagnostics")===Storage::MAX_ROWS,'Original retention cap preserved');
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_core_reports")<=count(CoreReportStore::KEYS),'Bounded backward-compatible report slots');
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_core_advisory")<=count(CoreReportStore::ADVISORY_KEYS),'Bounded independent provider slots');
wpdi_expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_core_files")<=count(CoreReportStore::FILE_KEYS),'Bounded independent filesystem slots');
wpdi_expect($reports->get('vulnerabilities_nvd')['counts']['high']===51,'Last usable multi-page NVD report survives outage');
WP_CLI::success('WPDI: real native categories, persistent scan sessions, reports, cancellation, privacy, advisory outage and cross-module retention.');
