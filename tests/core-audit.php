<?php
// Deterministic isolated WPDI contract: no network or installed WordPress required.
$root=sys_get_temp_dir().'/wpi-audit-'.bin2hex(random_bytes(6));
mkdir($root);mkdir($root.'/wp-admin');mkdir($root.'/wp-includes');mkdir($root.'/wp-content');mkdir($root.'/wp-content/plugins');mkdir($root.'/wp-content/themes');mkdir($root.'/wp-content/uploads');
define('ABSPATH',$root.'/');define('WPINC','wp-includes');define('WP_CONTENT_DIR',$root.'/wp-content');define('WP_PLUGIN_DIR',$root.'/wp-content/plugins');define('WP_DEBUG',true);define('WP_DEBUG_DISPLAY',true);define('WP_DEBUG_LOG','private-not-retained');define('WP_CACHE',true);define('WP_AUTO_UPDATE_CORE','minor');define('WP_MEMORY_LIMIT','64M');define('WP_MAX_MEMORY_LIMIT','256M');define('WP_POST_REVISIONS',5);define('AUTOSAVE_INTERVAL',60);define('EMPTY_TRASH_DAYS',30);define('AUTH_KEY','fixture-secret-not-retained');define('SECURE_AUTH_KEY','fixture-secret-not-retained');
$opts=array('users_can_register'=>true,'default_role'=>'administrator','show_on_front'=>'page','page_on_front'=>1,'page_for_posts'=>2,'permalink_structure'=>'/%postname%/','blog_public'=>true,'rewrite_rules'=>array('fixture'=>'fixture'),'comment_moderation'=>true,'comment_registration'=>false,'core_updater.lock'=>time()-120);
$allowed=true;$network=false;$super=false;$calls=array();$manifest=array();
function aexpect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
function current_user_can($cap){return $GLOBALS['allowed'];}
function is_multisite(){return $GLOBALS['network'];}
function is_super_admin(){return $GLOBALS['super'];}
function is_subdomain_install(){return true;}
function get_blog_count(){return 2;}
function get_user_count(){return 4;}
function plugin_basename($file){return 'wp-internals/wp-internals.php';}
function is_plugin_active_for_network($plugin){return $plugin==='wp-internals/wp-internals.php';}
function is_main_site(){return true;}
function get_super_admins(){return array('private-network-admin');}
function get_site_option($key,$default=false){return array('registration'=>'none','blog_upload_space'=>100,'upload_space_check_disabled'=>false)[$key]??$default;}
function get_bloginfo($key){return '6.4.3';}
function get_locale(){return 'en_US';}
function get_site_transient($key){return (object)array('last_checked'=>time(),'version_checked'=>'6.4.3','updates'=>array((object)array('response'=>'latest')));}
function wp_get_environment_type(){return $GLOBALS['fixture_env']??'production';}
function wp_convert_hr_to_bytes($v){return (int)$v*1048576;}
function wp_is_file_mod_allowed($context){return true;}
function wp_get_upload_dir(){return array('basedir'=>WP_CONTENT_DIR.'/uploads','baseurl'=>'https://fixture.invalid/uploads','error'=>false);}
function get_theme_root(){return WP_CONTENT_DIR.'/themes';}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function get_role($name){return $name==='administrator'?new class {public function has_cap($cap){return $cap==='manage_options';}}:null;}
function wp_roles(){return (object)array('roles'=>array('administrator'=>array('capabilities'=>array('manage_options'=>true)),'subscriber'=>array('capabilities'=>array('read'=>true))));}
class WP_User_Query { public function __construct($args){aexpect($args['number']===1&&$args['fields']==='ID','Bounded account aggregate');} public function get_total(){return 3;} }
function get_current_blog_id(){return 1;}
function force_ssl_admin(){return true;}
function has_filter($hook){return false;}
function has_action($hook){return $hook==='wp_version_check';}
function wp_is_application_passwords_supported(){return true;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function home_url($path=''){return $GLOBALS['fixture_home']??'https://fixture.invalid/';}
function site_url($path=''){return $GLOBALS['fixture_site']??'https://fixture.invalid/wp/';}
function is_ssl(){return true;}
function get_post($id){return $GLOBALS['fixture_pages'][$id]??(object)array('post_type'=>'page','post_status'=>'publish','post_password'=>'');}
function get_intermediate_image_sizes(){return array('thumbnail','medium');}
function wp_is_recovery_mode(){return false;}
function wp_using_ext_object_cache(){return false;}
function rest_url(){throw new RuntimeException('No REST request');}
function wp_get_schedules(){return array('twicedaily'=>array('interval'=>43200),'minute'=>array('interval'=>60));}
function _get_cron_array(){return array(time()-600=>array('wp_version_check'=>array('key'=>array('schedule'=>'twicedaily','interval'=>43200,'args'=>array('PRIVATE_CRON_ARG'))),'private_custom_hook'=>array('a'=>array('schedule'=>'minute','interval'=>30,'args'=>array('PRIVATE_CRON_ARG')),'b'=>array('schedule'=>false,'args'=>array()))));}
function wp_strip_all_tags($s,$remove=false){return strip_tags($s);}
function wp_check_invalid_utf8($s,$strip=false){return preg_match('//u',$s)?$s:'';}
function is_wp_error($v){return $v===false;}
function wp_remote_retrieve_response_code($v){return $v['code'];}
function wp_remote_retrieve_body($v){return $v['body'];}
function wp_safe_remote_get($url,$args){
    aexpect($args['timeout']===3&&$args['redirection']===0&&$args['sslverify']===true&&$args['limit_response_size']===1048576&&$args['cookies']===array(),'Bounded fixed HTTPS GET');
    $GLOBALS['calls'][]=$url;
    if ($url==='https://api.wordpress.org/core/checksums/1.0/?version=6.4.3&locale=en_US') return array('code'=>200,'body'=>json_encode(array('checksums'=>$GLOBALS['manifest'])));
    if ($url==='https://www.wpvulnerability.net/core/6.4.3/') return array('code'=>200,'body'=>json_encode($GLOBALS['advisories']));
    throw new RuntimeException('Unexpected URL');
}
function wp_safe_remote_post($url,$args){
    aexpect(strpos($url,'https://api.wordpress.org/core/version-check/1.7/?version=6.4.3&locale=en_US&php=')===0&&$args['sslverify']&&$args['redirection']===0&&$args['cookies']===array(),'Fixed explicit update endpoint');
    $GLOBALS['calls'][]=$url;
    return array('code'=>200,'body'=>json_encode(array('offers'=>array(array('response'=>'upgrade','version'=>'6.4.4','download'=>'https://untrusted.invalid/never-fetch')))));
}
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreAudit.php';
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreIntelligence.php';
use UIBMS\WPInternals\Diagnostics\CoreAudit;
use UIBMS\WPInternals\Diagnostics\CoreIntegrityScan;
use UIBMS\WPInternals\Diagnostics\CoreIntelligence;
$files=array('wp-settings.php'=>'settings','wp-admin/admin.php'=>'admin','wp-includes/version.php'=>'version','wp-includes/modified.php'=>'changed','wp-includes/writable.php'=>'write','wp-includes/linked.php'=>'target');
foreach ($files as $p=>$body){if($p==='wp-includes/linked.php')continue;file_put_contents(ABSPATH.$p,$body);}
file_put_contents(ABSPATH.'wp-config.php','PRIVATE_CONFIG_CONTENT');
file_put_contents(ABSPATH.'wp-includes/extra.php','extra');
file_put_contents(ABSPATH.'wp-content/uploads/private.txt','PRIVATE_UPLOAD');
chmod(ABSPATH.'wp-includes/writable.php',0666);
symlink(ABSPATH.'wp-settings.php',ABSPATH.'wp-includes/linked.php');
for($i=0;$i<125;++$i) { $p='wp-includes/file-'.$i.'.php';file_put_contents(ABSPATH.$p,'fixture');$manifest[$p]=md5('fixture'); }
foreach($files as $p=>$body)$manifest[$p]=md5($p==='wp-includes/modified.php'?'original':$body);
$manifest['wp-includes/missing.php']=md5('missing');
$manifest['wp-content/uploads/private.txt']=md5('PRIVATE_UPLOAD');
foreach(array_merge(CoreAudit::QUICK_A,CoreAudit::QUICK_B) as $id){
    $check=new CoreAudit($id);$result=$check->run()->data();
    aexpect($result['check_id']===$id&&strpos($result['code'],'core_')===0,'Local audit '.$id);
    aexpect(strpos($result['evidence'],'PRIVATE')===false&&strpos($result['evidence'],'fixture-secret')===false&&strpos($result['evidence'],$root)===false,'No private data in '.$id);
}
aexpect(count($calls)===0,'Quick categories make no explicit network requests');
$urlCheck=new CoreAudit('core.audit_urls');
aexpect($urlCheck->run()->data()['status']==='information','HTTPS subdirectory with published pages is valid configuration');
$fixture_home='http://fixture.invalid/';$fixture_site='http://fixture.invalid/wp/';
aexpect($urlCheck->run()->data()['status']==='warning','Production HTTP-only URL settings need review');
$fixture_env='local';aexpect($urlCheck->run()->data()['status']==='information','Local HTTP-only setup is not automatically a fault');
unset($fixture_home,$fixture_site,$fixture_env);
$fixture_pages=array(1=>(object)array('post_type'=>'page','post_status'=>'draft','post_password'=>''),2=>(object)array('post_type'=>'page','post_status'=>'publish','post_password'=>'PRIVATE_PASSWORD'));
$url=$urlCheck->run()->data();$ue=json_decode($url['evidence'],true);
aexpect($url['status']==='warning'&&$ue['front_page_valid']&&!$ue['front_page_public']&&!$ue['posts_page_public'],'Separate page existence and publication/protection');
aexpect(strpos($url['evidence'],'PRIVATE_PASSWORD')===false&&count($ue)<=16,'No page secrets or evidence cap violation');
$opts['show_on_front']='posts';$fixture_pages[2]=(object)array('post_type'=>'page','post_status'=>'trash','post_password'=>'');
aexpect($urlCheck->run()->data()['status']==='information','Unused static assignments do not warn');
$opts['show_on_front']='page';unset($fixture_pages);
chmod(ABSPATH.'wp-config.php',0644);clearstatcache(true,ABSPATH.'wp-config.php');$permission=(new CoreAudit('core.audit_permissions'))->run()->data();
aexpect($permission['status']==='warning'&&json_decode($permission['evidence'],true)['config_world_readable'],'Config other-read observation warrants review, not external exposure claim');
chmod(ABSPATH.'wp-config.php',0600);clearstatcache(true,ABSPATH.'wp-config.php');
aexpect(count($calls)===0,'Additional local checks never perform explicit HTTP');
$sec=(new CoreAudit('core.audit_security'))->run()->data();
aexpect($sec['status']==='warning'&&json_decode($sec['evidence'],true)['auth_duplicate_constants']===1,'Risk metadata without secret');
$cron=new CoreAudit('core.audit_cron');$cr=$cron->run()->data();$ce=json_decode($cr['evidence'],true);
aexpect($ce['scheduled_events']===3&&$ce['overdue_events']===3&&$ce['same_hook_time_events']===1&&$ce['very_frequent_events']===1,'Cron metrics');
aexpect(count($cron->cronDetails())===1&&strpos(json_encode($cron->cronDetails()),'PRIVATE_CRON')===false,'Only core hook metadata retained');
$ctx=$cron->cronObservation();aexpect($ctx['due_events']===3&&$ctx['overdue_recurring']===2&&$ctx['oldest_overdue_seconds']>=600&&$ctx['interval_mismatches']===1&&$ctx['schedule_reference_available'],'Cron execution context counts');
aexpect(strpos(json_encode($ctx),'private_custom_hook')===false&&strpos(json_encode($ctx),'PRIVATE_CRON')===false,'No custom names or arguments in execution context');
$network=true;
aexpect((new CoreAudit('core.audit_permissions'))->run()->data()['status']==='restricted','Network filesystem privilege boundary');
aexpect((new CoreAudit('core.audit_multisite'))->run()->data()['status']==='restricted','Network scope restricted');
$super=true;$networkRow=(new CoreAudit('core.audit_multisite'))->run()->data();aexpect($networkRow['status']==='information','Super admin network observations');
aexpect(json_decode($networkRow['evidence'],true)['network_user_count']===4,'Native network user count');
$super=false;aexpect(!\UIBMS\WPInternals\Diagnostics\CoreAccess::visible($networkRow),'Saved network observation denied to site admin');
$network=false;$super=false;
$bad=$manifest;$bad['../private']=md5('x');$GLOBALS['manifest']=$bad;
aexpect(CoreIntegrityScan::manifest('6.4.3','en_US')===null,'Traversal manifest rejected');
$manifest=$bad;unset($manifest['../private']);
$m=CoreIntegrityScan::manifest('6.4.3','en_US');
aexpect(is_array($m)&&$m['excluded']===1&&!isset($m['expected']['wp-content/uploads/private.txt']),'Core scope excludes content');
$work=CoreIntegrityScan::start(str_repeat('a',32),'6.4.3','en_US',$m);
$work=CoreIntegrityScan::slice($work);
aexpect($work['phase']==='hash'&&$work['cursor']<=100&&$work['cursor']>0,'Slice bounded and resumable');
$work=json_decode(json_encode($work),true);
for($i=0;$i<30&&in_array($work['phase'],array('hash','inventory'),true);++$i)$work=CoreIntegrityScan::slice($work);
aexpect($work['phase']==='complete','Complete scoped scan');
$report=CoreIntegrityScan::report($work);
aexpect($report['counts']['modified']===1&&$report['counts']['missing']===1&&$report['counts']['unverified']===1,'Distinct file outcomes');
aexpect(isset($report['unexpected']['wp-includes/extra.php'])&&in_array('wp-includes/writable.php',$report['world_writable'],true),'Unexpected and permission observations');
aexpect(strpos(json_encode($report),'PRIVATE_UPLOAD')===false&&strpos(json_encode($report),'PRIVATE_CONFIG_CONTENT')===false,'No content in report');
aexpect(CoreIntegrityScan::finding($report)->data()['status']==='warning','Integrity warning, not malware assertion');
aexpect(!CoreIntegrityScan::complete($report),'Warning does not erase unverified checksum coverage');
// Exercise exactly the directory cap at a slice boundary with a small
// final slice near its cap; fixture filenames and metadata only.
$limitDir=ABSPATH.'wp-includes/cap-fixture';mkdir($limitDir);
for($i=0;$i<CoreIntegrityScan::MAX_DIR_ENTRIES;++$i)touch($limitDir.'/entry-'.$i);
$cap=CoreIntegrityScan::start(str_repeat('e',32),'6.4.3','en_US',array('expected'=>array(),'expected_dirs'=>array(),'excluded'=>0));
$cap['phase']='inventory';$cap['queue']=array('wp-includes/cap-fixture');$cap['dir_offset']=CoreIntegrityScan::MAX_DIR_ENTRIES-250;
$exact=CoreIntegrityScan::slice($cap);
aexpect($exact['phase']==='complete'&&$exact['inventory_complete']&&$exact['inventory_unverified']===0,'Exactly at directory cap is complete when no entry remains');
touch($limitDir.'/entry-over-cap');$over=CoreIntegrityScan::slice($cap);
aexpect($over['phase']==='complete'&&!$over['inventory_complete']&&$over['inventory_unverified']===1,'Directory cap at slice boundary records incomplete coverage once');
aexpect(!CoreIntegrityScan::complete(CoreIntegrityScan::report($over)),'Truncated inventory cannot be complete');
foreach(new FilesystemIterator($limitDir,FilesystemIterator::SKIP_DOTS) as $entry)unlink($entry->getPathname());rmdir($limitDir);
$advisories=array('error'=>0,'updated'=>time(),'data'=>array('version'=>'6.4.3','vulnerability'=>array(
    array('name'=>'Fixture advisory CVE-2026-12345','link'=>'https://example.invalid/advisory','operator'=>array('min_operator'=>'ge','min_version'=>'6.0','max_operator'=>'lt','max_version'=>'6.4.4','unfixed'=>0),'impact'=>array('cvss'=>array('score'=>9.1))),
    array('name'=>'Duplicate CVE-2026-12345','link'=>'https://example.invalid/duplicate','impact'=>array('cvss'=>array('score'=>8.0))),
    array('name'=>'Future version only','operator'=>array('min_operator'=>'ge','min_version'=>'7.0')),
    array('name'=>'Malformed range','operator'=>array('min_operator'=>'evil','min_version'=>'6.0')),
    array('name'=>'Unknown score','link'=>'javascript:alert(1)')
)));
$v=CoreIntelligence::vulnerabilities('6.4.3',str_repeat('b',32));
aexpect($v!==null&&count($v['advisories'])===2&&$v['counts']['critical']===1&&$v['counts']['unscored']===1&&$v['malformed']===1&&$v['not_applicable']===1,'Version range matching, deduplication and unknown scores');
aexpect(strpos(json_encode($v),'javascript:')===false,'Unsafe links excluded');
aexpect(CoreIntelligence::vulnerabilityFinding($v)->data()['status']==='critical','Actual scored critical advisory');
$none=array('error'=>0,'updated'=>time(),'data'=>array('version'=>'6.4.3','vulnerability'=>array()));
aexpect(CoreIntelligence::vulnerabilityFinding(CoreIntelligence::parseVulnerabilities($none,'6.4.3','x'))->data()['status']==='information','Fresh explicit empty list is information, not healthy guarantee');
$none['updated']=time()-700000;
aexpect(CoreIntelligence::vulnerabilityFinding(CoreIntelligence::parseVulnerabilities($none,'6.4.3','x'))->data()['status']==='not_verified','Stale empty not verified');
$none['data']['vulnerability']=null;
aexpect(CoreIntelligence::parseVulnerabilities($none,'6.4.3','x')===null,'Ambiguous response not zero');
function wpdi_nvd_fixture(string $version): array {
    $match=array('vulnerable'=>true,'criteria'=>'cpe:2.3:a:wordpress:wordpress:'.$version.':*:*:*:*:*:*:*');
    $cve=array('id'=>'CVE-2026-12345','vulnStatus'=>'Analyzed','configurations'=>array(array('nodes'=>array(array('cpeMatch'=>array($match))))),'metrics'=>array('cvssMetricV31'=>array(array('cvssData'=>array('baseScore'=>7.5)))),'cisaExploitAdd'=>'2026-01-01');
    return array('format'=>'NVD_CVE','version'=>'2.0','timestamp'=>gmdate('Y-m-d\TH:i:s').'.000','startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>array(array('cve'=>$cve)));
}
$n=CoreIntelligence::parseNvd(wpdi_nvd_fixture('6.4.3'),'6.4.3','x');
aexpect($n!==null&&CoreIntelligence::usable($n)&&$n['counts']['high']===1&&$n['advisories'][0]['kev'],'NVD exact core CPE and KEV');
$merged=CoreIntelligence::combine($v,$n,array(),'6.4.3','x');
aexpect(count($merged['advisories'])===2&&count($merged['advisories'][0]['providers'])===2,'CVE cross-provider deduplication');
$empty=CoreIntelligence::parseVulnerabilities(array('error'=>0,'updated'=>time(),'data'=>array('version'=>'6.4.3','vulnerability'=>array())),'6.4.3','x');
aexpect(CoreIntelligence::vulnerabilityFinding(CoreIntelligence::combine($empty,null,array(),'6.4.3','x'))->data()['status']==='not_verified','Outage is never a clean result');
$p=wpdi_nvd_fixture('6.4.3');$p['totalResults']=51;
aexpect(!CoreIntelligence::usable(CoreIntelligence::parseNvd($p,'6.4.3','x')),'NVD truncated page remains partial');
$p=wpdi_nvd_fixture('6.4.4');
aexpect(!CoreIntelligence::usable(CoreIntelligence::parseNvd($p,'6.4.3','x')),'NVD unmatched version not complete');
// WPDI-01: safe rejection reasons and bounded multi-page NVD coverage.
aexpect(CoreIntelligence::wpvIssue(array('error'=>1,'data'=>null),'6.4.3')==='provider_error','Provider error never interpreted as zero');
aexpect(CoreIntelligence::wpvIssue(array('error'=>0,'data'=>null),'6.4.3')==='missing_product_data','Unknown product never interpreted as zero');
aexpect(CoreIntelligence::wpvIssue(array('error'=>0,'data'=>array('version'=>'6.4.3','vulnerability'=>null),'updated'=>time()),'6.4.3')==='null_advisory_list','Null list remains ambiguous');
aexpect(CoreIntelligence::wpvIssue(array('error'=>0,'data'=>array('version'=>'6.4.4','vulnerability'=>array()),'updated'=>time()),'6.4.3')==='version_mismatch','Version mismatch explained');
$knownNull=array('error'=>0,'message'=>null,'updated'=>time(),'data'=>array('core'=>'6.4.3','vulnerability'=>null));
$priorFixture=$GLOBALS['advisories'];$GLOBALS['advisories']=$knownNull;
list($observed,$noReport)=CoreIntelligence::queryProvider('wpvulnerability','6.4.3','null-fixture');
aexpect($observed['state']==='no_advisory_list'&&$observed['reason']==='null_advisory_list'&&$observed['http_status']===200&&$noReport===null&&!isset($observed['matches']),'Matching null list is a valid response with unverified coverage, not zero');
$GLOBALS['advisories']=$priorFixture;
$unconfirmed=$knownNull;unset($unconfirmed['data']['core']);
aexpect(CoreIntelligence::wpvIssue($unconfirmed,'6.4.3')==='unconfirmed_product','Unidentified null response remains invalid');
$badTimestamp=$knownNull;$badTimestamp['updated']=0;
aexpect(CoreIntelligence::wpvIssue($badTimestamp,'6.4.3')==='invalid_timestamp','Null response does not bypass timestamp validation');
aexpect(CoreIntelligence::providerIssueState('invalid_timestamp')==='invalid_response','Other invalid responses remain invalid');
aexpect(CoreIntelligence::decodeProviderBody('<html>blocked</html>')[0]==='invalid_json','HTML rejection without body persistence');
aexpect(CoreIntelligence::decodeProviderBody(str_repeat('x',CoreIntelligence::MAX_RESPONSE))[0]==='response_limit','Bounded response');
function wpdi_page(int $start,int $total,int $count): array {
    $out=wpdi_nvd_fixture('6.4.3');$out['startIndex']=$start;$out['totalResults']=$total;$out['resultsPerPage']=$count;
    $entry=$out['vulnerabilities'][0];$out['vulnerabilities']=array();
    for($i=0;$i<$count;++$i){$entry['cve']['id']='CVE-2026-'.(10000+$start+$i);$out['vulnerabilities'][]=$entry;}
    return $out;
}
$page1=CoreIntelligence::parseNvd(wpdi_page(0,51,50),'6.4.3','paged');
$page2=CoreIntelligence::parseNvd(wpdi_page(50,51,1),'6.4.3','paged',50);
$pending=CoreIntelligence::appendNvd(null,$page1);
aexpect($pending['pagination_state']==='more_pages'&&$pending['next_index']===50&&!CoreIntelligence::usable($pending),'First page is incomplete');
$complete=CoreIntelligence::appendNvd(json_decode(json_encode($pending),true),$page2);
aexpect(CoreIntelligence::usable($complete)&&$complete['pages']===2&&$complete['received']===51&&count($complete['advisories'])===51,'Persisted pages combine without lost CVEs');
$drift=CoreIntelligence::parseNvd(wpdi_page(50,52,2),'6.4.3','paged',50);
aexpect(CoreIntelligence::appendNvd($pending,$drift)['pagination_state']==='inconsistent','Changing source total not clean');
$repeat=wpdi_page(50,51,1);$repeat['vulnerabilities'][0]=$page1===null?array():wpdi_page(0,51,50)['vulnerabilities'][0];
aexpect(CoreIntelligence::appendNvd($pending,CoreIntelligence::parseNvd($repeat,'6.4.3','paged',50))['pagination_state']==='inconsistent','Duplicate across pages not clean');
aexpect(CoreIntelligence::parseNvd(wpdi_page(50,51,1),'6.4.3','paged',0)===null,'Wrong returned offset rejected');
$stalled=CoreIntelligence::parseNvd(wpdi_page(50,51,0),'6.4.3','paged',50);
aexpect(CoreIntelligence::appendNvd($pending,$stalled)['pagination_state']==='inconsistent','Empty nonfinal page not clean');
$bounded=null;for($i=0;$i<CoreIntelligence::NVD_MAX_PAGES;++$i)$bounded=CoreIntelligence::appendNvd($bounded,CoreIntelligence::parseNvd(wpdi_page($i*50,501,50),'6.4.3','limit',$i*50));
aexpect($bounded['pagination_state']==='page_limit'&&$bounded['received']===500&&!CoreIntelligence::usable($bounded),'Bounded pagination remains partial at cap');
$u=CoreIntelligence::updates('6.4.3','en_US',str_repeat('c',32));
aexpect($u!==null&&CoreIntelligence::updateFinding($u,'6.4.3')->data()['status']==='warning'&&strpos(json_encode($u),'untrusted.invalid')===false,'Fresh offers, no package URL retained');
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
foreach($iterator as $item){if($item->isLink()||$item->isFile())unlink($item->getPathname());elseif($item->isDir())rmdir($item->getPathname());}rmdir($root);
echo "PASS: WPDI eleven local categories, privacy, multisite restrictions, scoped incremental integrity, vulnerability parsing and explicit update request.\n";
