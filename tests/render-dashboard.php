<?php
define('ABSPATH', dirname(__DIR__) . '/');
define('WP_CONTENT_DIR','/var/www/example/wp-content');
define('WP_PLUGIN_DIR','/var/www/example/wp-content/plugins');
define('WPMU_PLUGIN_DIR','/var/www/example/wp-content/mu-plugins');
define('DISABLE_WP_CRON',false);
define('WP_DEBUG_LOG',false);
function is_multisite(){return false;}
function home_url($p=''){return 'https://example.invalid/';}
function site_url($p=''){return 'https://example.invalid/wordpress/';}
function rest_url($p=''){return 'https://example.invalid/wp-json/';}
function wp_login_url($p=''){return 'https://example.invalid/wp-login.php';}
function content_url($p=''){return 'https://example.invalid/wp-content';}
function wp_get_upload_dir(){return array('baseurl'=>'https://example.invalid/wp-content/uploads','basedir'=>'/var/www/example/wp-content/uploads','error'=>false);}
function get_theme_root(){return '/var/www/example/wp-content/themes';}
function get_stylesheet_directory(){return '/var/www/example/wp-content/themes/example';}
function wp_using_ext_object_cache(){return true;}
if(($argv[1]??'')==='overview'&&($argv[3]??'')==='overview-sampled'){
    define('ARRAY_A','ARRAY_A');
    function wp_load_alloptions(){return array('uibms_wpi_php_passive_rate'=>'5');}
    function get_option($key,$default=false){return $key==='uibms_wpi_php_passive_schema'?'1':$default;}
}
if(($argv[1]??'')==='database'){
    function get_option($key,$default=false){
        $case=$GLOBALS['argv'][3]??'';
        if($key==='uibms_wpi_db_maintenance_plan'&&in_array($case,array('maintenance-preview','maintenance-table','maintenance-empty'),true)){
            $table=$case==='maintenance-table';$empty=$case==='maintenance-empty';
            return json_encode(array('token'=>str_repeat('a',48),'user'=>1,'at'=>time(),'selection'=>array('operation'=>$table?'optimize':'revisions','table'=>'links','keep'=>5,'cursor'=>'0:0'),
                'items'=>$empty?array():($table?array(array('table'=>'links','engine'=>'innodb','bytes'=>16384,'free'=>0,'collation'=>'utf8mb4_unicode_ci')):array(array('id'=>14,'second'=>0,'hash'=>str_repeat('b',64),'bytes'=>4096),array('id'=>17,'second'=>0,'hash'=>str_repeat('c',64),'bytes'=>2048))),
                'scanned'=>$table?0:24,'next'=>$table?'':'24:0'));
        }
        if($key==='uibms_wpi_db_maintenance_history'&&in_array($case,array('maintenance-result','maintenance-partial','maintenance-started'),true)){
            $state=$case==='maintenance-result'?'completed':($case==='maintenance-partial'?'partial':'started');
            $done=$state==='completed'?2:($state==='partial'?1:0);
            return json_encode(array(array('token'=>str_repeat('a',48),'operation'=>'revisions','state'=>$state,'at'=>time(),'requested'=>2,'done'=>$done,'table'=>'','corruption'=>false,'before'=>null,'after'=>null,'user'=>1,'keep'=>5,'next'=>'24:0')));
        }
        return $default;
    }
}
class PreviewDatabase {
 public $prefix='wp_',$last_error='';
 public $charset='utf8mb4',$collate='utf8mb4_unicode_ci',$dbuser='PRIVATE_USERNAME';
 public function suppress_errors($v){return false;}
 public function get_results($sql,$mode){
 if(($GLOBALS['argv'][3]??'')==='overview-sampled'){
    if(strpos($sql,'SELECT ')!==0||substr($sql,-8)!=='LIMIT 92')throw new RuntimeException('Unexpected overview query');
    $b=intdiv(time(),300);$rows=array();
    foreach(array(array(0,$b-2,3,100000),array(1,$b-2,1,300000),array(0,$b,2,0)) as $v){
        list($lane,$bucket,$n,$duration)=$v;
        $r=array('lane'=>$lane,'slot'=>$bucket%12,'bucket'=>$bucket,'n'=>$n,'last_at'=>$bucket*300,'limit_last'=>268435456);
        foreach(array('duration'=>$duration,'memory'=>25165824,'peak'=>33554432) as $m=>$value)
            foreach(array('sum'=>$value*$n,'min'=>$value,'max'=>$value,'last'=>$value) as $k=>$val)$r[$m.'_'.$k]=$val;
        $rows[]=$r;
    }
    return $rows;
 }
 return array(array('Variable_name'=>'max_connections','Value'=>'150'),array('Variable_name'=>'innodb_buffer_pool_size','Value'=>'268435456'),array('Variable_name'=>'slow_query_log','Value'=>'OFF'),array('Variable_name'=>'max_allowed_packet','Value'=>'67108864'));}
}
$wpdb=new PreviewDatabase();
function get_plugins(){return array('example/plugin.php'=>array('Name'=>'Example plugin','Description'=>'Adds example content management tools.','PluginURI'=>'https://example.com/product/'));}
function is_plugin_active($p){return true;}
function get_site_transient($key){return false;}
class PreviewTheme{public function get($key){return array('Name'=>'Example theme','Description'=>'A clean theme for publishing content.','ThemeURI'=>'https://example.com/theme/')[$key]??'';}}
function wp_get_themes(){return array('example'=>new PreviewTheme());}
function current_user_can($cap) { return in_array($cap, array('manage_options','view_site_health_checks','list_users'), true)&&!(($GLOBALS['argv'][3]??'')==='maintenance-restricted'&&$cap==='view_site_health_checks'); }
function __($s, $domain) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_html_e($s, $domain) { echo esc_html($s); }
function esc_attr($s){return esc_html($s);}
function get_current_user_id(){return 1;}
function get_bloginfo($key) { return '7.1.5'; }
function admin_url($path='') { return 'http://example.invalid/wp-admin/' . $path; }
function esc_url($s) { return esc_html($s); }
function wp_create_nonce($action) { return 'fixture'; }
function get_user_option($key) {
    if($key!=='wpi_infrastructure_preferences')return false;
    if(($GLOBALS['argv'][3]??'')==='php-opt-in')return array('live'=>false,'interval'=>11,'missing_open'=>true,'php'=>array('live'=>true,'interval'=>1));
    if(($GLOBALS['argv'][3]??'')==='php-custom')return array('live'=>true,'interval'=>15,'php'=>array('live'=>false,'interval'=>137));
    return false;
}
function wp_nonce_field($action, $name, $referer) { echo '<input type="hidden" name="'.esc_html($name).'" value="fixture">'; }
function check_admin_referer($action,$name) {}
function wp_strip_all_tags($s,$breaks=false) {return strip_tags($s);}
function get_transient($key){return ($GLOBALS['mode']??'')==='sample'?'{"good":18,"recommended":2,"critical":1}':false;}
function add_filter(...$args) {}
function remove_filter(...$args) {}
class WP_Site_Health {}
class WP_Debug_Data { public static function debug_data() { return array('wp-core'=>array('fields'=>array('version'=>array('label'=>'Version','value'=>'7.1.5'),'site_language'=>array('label'=>'Site language','value'=>'en_US'),'timezone'=>array('label'=>'Timezone','value'=>'Europe/Nicosia'),'https_status'=>array('label'=>'HTTPS','value'=>'Yes'))),'wp-server'=>array('fields'=>array('php_version'=>array('label'=>'PHP version','value'=>'8.4.28'),'httpd_software'=>array('label'=>'Web server','value'=>'nginx'),'memory_limit'=>array('label'=>'Memory limit','value'=>'256M'),'upload_max_filesize'=>array('label'=>'Upload limit','value'=>'64M'))),'wp-database'=>array('fields'=>array('server_version'=>array('label'=>'Server version','value'=>'10.11.20-MariaDB'),'database_charset'=>array('label'=>'Character set','value'=>'utf8mb4'),'database_user'=>array('label'=>'Database username','value'=>'PRIVATE_USERNAME'))),'wp-active-theme'=>array('fields'=>array('name'=>array('label'=>'Name','value'=>'Example theme'),'version'=>array('label'=>'Version','value'=>'1.2.0'))),'wp-plugins-active'=>array('fields'=>array('example'=>array('label'=>'Example plugin','value'=>'Version 2.0'))),'wp-media'=>array('fields'=>array('image_editor'=>array('label'=>'Image editor','value'=>'Imagick'),'max_effective_size'=>array('label'=>'Maximum upload size','value'=>'64 MB'))),'wp-constants'=>array('fields'=>array('WP_DEBUG'=>array('label'=>'WP_DEBUG','value'=>false),'WP_MEMORY_LIMIT'=>array('label'=>'WordPress memory limit','value'=>'64M'))),'wp-filesystem'=>array('fields'=>array('wordpress'=>array('label'=>'WordPress directory','value'=>'Writable'),'uploads'=>array('label'=>'Uploads directory','value'=>'Writable')))); } }
function number_format_i18n($v,$n) { return number_format($v,$n); }
function size_format($v,$n) { return number_format($v/1024,$n).' KB'; }
require dirname(__DIR__) . '/wp-internals/src/Admin/Menu.php';
require dirname(__DIR__) . '/wp-internals/src/Admin/Dashboard.php';
$_GET['wpi_view'] = $argv[1] ?? 'overview';
$mode=$argv[2] ?? 'empty';
if(in_array($argv[3]??'',array('maintenance-result','maintenance-partial','maintenance-started'),true)){$_GET['wpi_db_result']=($argv[3]==='maintenance-result'?'completed':($argv[3]==='maintenance-partial'?'partial':''));$_GET['wpi_db_record']=str_repeat('a',48);}
$records=array();
function add_record($id,$status,$code,$data) {
 global $records;
 $records[]=array('check_id'=>$id,'status'=>$status,'code'=>$code,'source'=>'fixture','scope'=>'site','confidence'=>'high','evidence'=>json_encode($data),'measured_at'=>'2026-12-03 08:15:00');
}
if($mode==='sample') {
 if($_GET['wpi_view']==='site_info'){$_SERVER['REQUEST_METHOD']='POST';$_POST['wpi_info_action']='refresh';}
 if($_GET['wpi_view']==='infrastructure'){$_SERVER['REQUEST_METHOD']='POST';$_POST['wpi_infra_action']='refresh';}
 add_record('core.connectivity','not_verified','core_connectivity_site_health',array('rest_url_available'=>true,'site_health_available'=>true));
 add_record('health.rest_availability','healthy','health_native_good',array('native_check'=>true,'active_network_test'=>true,'http_timeout_seconds'=>3,'http_requests'=>1,'native_status'=>1,'request_intercepted'=>false,'request_blocked'=>false));
 add_record('health.ssl_support','healthy','health_native_good',array('native_check'=>true,'active_network_test'=>false,'native_status'=>1));
 add_record('core.https','healthy','core_https_configured',array('configured_https'=>true));
 if($_GET['wpi_view']==='core') {
    add_record('core.audit_version','information','core_no_update_reported',array('major'=>7,'minor'=>1,'patch'=>5,'fresh_update_metadata'=>true));
    add_record('core.audit_installation','information','core_audit_structure_observed',array('directory_root'=>true,'directory_admin'=>true,'directory_includes'=>true,'directory_content'=>true,'directory_plugins'=>true,'directory_themes'=>true,'directory_mu_plugins'=>true,'uploads_directory'=>true,'config_file_present'=>true,'config_above_root'=>false,'htaccess_present'=>true,'maintenance_present'=>false,'core_entry_present'=>true,'core_version_file_present'=>true));
    add_record('core.audit_integrity','warning','core_audit_integrity_attention',array('expected_files'=>3200,'verified_files'=>3200,'matched'=>3198,'mismatched'=>1,'missing_files'=>1,'unverified'=>0,'unexpected_files'=>1,'inventory_complete'=>true));
    add_record('core.audit_vulnerabilities','not_verified','core_audit_vulnerability_unavailable',array());
    add_record('core.audit_cron','warning','core_audit_cron_attention',array('scheduled_events'=>18,'overdue_events'=>2,'cron_sample_complete'=>true));
 }
 add_record('database.options','information','database_options_observed',array('sampled_rows'=>256,'autoload_bytes'=>187438,'largest_option_bytes'=>58037));
 add_record('database.transients','optimization','database_transients_observed',array('sampled_rows'=>256,'expired_markers'=>12));
 add_record('runtime.php_version','information','runtime_version_observed',array('php_version_id'=>80428));
 add_record('runtime.lifecycle','information','runtime_php_active',array('php_version_id'=>80428,'reference_date'=>20261203,'security_end'=>20281231));
 add_record('runtime.extensions','information','runtime_extensions_observed',array('curl'=>true,'dom'=>true,'imagick'=>false,'gd'=>true,'zip'=>true));
 add_record('runtime.memory','information','runtime_memory_observed',array('php_memory_bytes'=>268435456,'wp_memory_bytes'=>67108864,'wp_max_memory_bytes'=>268435456));
 add_record('runtime.request_limits','information','runtime_request_limits_observed',array('upload_bytes'=>67108864,'post_bytes'=>134217728,'execution_seconds'=>60,'input_variables'=>1000));
 add_record('runtime.wordpress','information','runtime_wordpress_versions',array('wp_major'=>7,'wp_minor'=>1,'wp_patch'=>5,'php_version_id'=>80428,'reference_date'=>20261203));
 add_record('runtime.database_advisor','information','runtime_mariadb_maintained',array('major'=>10,'minor'=>11,'patch'=>20,'mariadb_reported'=>true,'reference_date'=>20261203,'community_end'=>20280216));
}
// Overview-only retained synthetic observations; no change to diagnostic workspace fixtures.
if($_GET['wpi_view']==='overview'&&$mode==='sample'){
    add_record('core.audit_version','information','core_audit_update_none_reported',array('fresh_version_response'=>true,'available_core_updates'=>0));
    add_record('core.audit_integrity','warning','core_audit_integrity_attention',array('matched'=>3199,'mismatched'=>1));
    add_record('core.audit_vulnerabilities','not_verified','core_audit_vulnerability_unavailable',array());
    add_record('database.tables','not_verified','database_tables_partial',array('expected_tables'=>10,'tables_with_size'=>8,'estimated_data_index_bytes'=>8388608));
    add_record('components.plugins','information','components_observed',array('observed_components'=>8,'active_components'=>5,'inactive_components'=>3,'network_active_components'=>0,'inventory_complete'=>true));
    add_record('components.themes','information','components_observed',array('observed_components'=>2,'active_components'=>1,'inactive_components'=>1,'inventory_complete'=>true));
    add_record('components.updates','not_verified','components_partial',array('observed_components'=>10,'updates_reported'=>0,'updates_unknown'=>2));
}
if(in_array(($argv[3]??''),array('notice-saved','notice-busy','notice-restricted'),true))$_GET['wpi_run']=substr($argv[3],7);
$auditState=array();
if(($argv[3]??'')==='core_polish'){
    $_GET['wpi_category']='core.audit_urls';$_GET['wpi_detail']='integrity';
    add_record('core.audit_urls','warning','core_audit_url_attention',array('home_url_valid'=>true,'site_url_valid'=>true,'both_urls_https'=>false,'front_page_static'=>true,'front_page_assigned'=>true,'front_page_valid'=>true,'front_page_public'=>false,'posts_page_assigned'=>true,'posts_page_valid'=>true,'posts_page_public'=>true));
    $records[count($records)-1]['source']='wordpress';
    $auditState['detail_key']='integrity';$auditState['detail']=array('version'=>'7.1.5','expected_count'=>3,'counts'=>array('matching'=>1,'modified'=>1,'missing'=>0,'unverified'=>1),'inventory_complete'=>false,'results'=>array('wp-settings.php'=>'matching','wp-includes/sample.php'=>'modified','wp-admin/sample.php'=>'unverified'),'world_writable'=>array(),'unexpected_total'=>0,'completed_at'=>'2026-12-04 12:00:00');
}
if(($argv[3]??'')==='functions'){
    $_GET['wpi_category']='core.audit_functionality';$_GET['wpi_detail']='functions';
    $auditState['detail_key']='functions';
    $rows=array();foreach(array('function.json','function.serialization','function.text_html','function.blocks','function.shortcode','function.url_date','function.metadata') as $id)$rows[]=array('check_id'=>$id,'status'=>$id==='function.metadata'?'not_verified':'healthy','code'=>$id==='function.metadata'?'function_test_metadata_unverified':'function_test_observed','evidence'=>'{"duration_ms":0.4}');
    $auditState['function_reports']=array('function_latest'=>array('complete'=>false,'checked_at'=>'2026-12-04 12:00:00','results'=>$rows));
}
if(($argv[3]??'')==='cron'){
    $_GET['wpi_category']='core.audit_cron';$_GET['wpi_detail']='cron';
    $auditState['detail_key']='cron';$auditState['detail']=array('checked_at'=>'2026-12-04 11:00:00','events'=>array(array('hook'=>'wp_version_check','scheduled_at'=>1760000000,'interval'=>43200,'overdue'=>true)),'execution_context'=>array('scheduler'=>'external_required','lock_state'=>'possibly_stale','lock_age_seconds'=>150,'lock_timeout_seconds'=>60,'due_events'=>3,'overdue_recurring'=>2,'oldest_overdue_seconds'=>900,'invalid_intervals'=>0,'unregistered_schedules'=>1,'interval_mismatches'=>0,'schedule_reference_available'=>true));
    $auditState['cron_probe']=array('id'=>str_repeat('a',32),'status'=>'pending','requested_at'=>1760000000,'scheduled_at'=>1760000015,'deadline'=>1760000615,'executed_at'=>null);
}
if(($argv[3]??'')==='security'){
    $_GET['wpi_category']='core.audit_security';$_GET['wpi_detail']='security_latest';
    add_record('core.audit_security','warning','core_security_policy_attention',array('force_ssl_admin'=>true,'security_config_observed'=>true,'security_config_other_read'=>true,'security_policy_complete'=>true));
    $auditState['detail_key']='security_latest';$auditState['detail']=array('checked_at'=>'2026-12-04 10:00:00','complete'=>true,'policies'=>array('force_ssl_admin'=>true,'security_config_other_read'=>true,'security_cookie_filter'=>false),'roles'=>array('security_roles_examined'=>5,'security_nonadmin_roles'=>1),'members'=>array('security_members_evaluated'=>12,'security_nonadmin_elevated'=>1,'security_session_meta'=>4,'security_app_meta'=>1,'security_members_complete'=>true),'capabilities'=>array('manage_options'=>2,'install_plugins'=>1));
}
if(in_array(($argv[3]??''),array('file_permissions','file_changes'),true)){
    $_GET['wpi_category']='core.audit_permissions';
    $_GET['wpi_detail']='file_latest';$_GET['wpi_filter']=$argv[3]==='file_changes'?'changes':'permissions';
    add_record('core.audit_permissions','warning','core_audit_survey_attention',array('survey_paths'=>3401,'survey_files'=>3200,'survey_dirs'=>201,'survey_links'=>0,'survey_special'=>0,'survey_unverified'=>0,'world_writable_paths'=>1,'group_writable_paths'=>1,'owner_differences'=>0,'paths_unreadable'=>0,'paths_writable'=>3200,'survey_hashed'=>3200,'survey_hash_unverified'=>0,'survey_bytes'=>67000000,'survey_complete'=>true,'survey_changes'=>3));
    $auditState['detail_key']='file_latest';$auditState['detail']=array('version'=>'7.1.5','completed_at'=>'2026-12-04 09:00:00','complete'=>true,'counts'=>array('survey_paths'=>3401,'survey_hashed'=>3200,'survey_hash_unverified'=>0),'issue_total'=>1,'issues'=>array('wp-includes/very-long-directory-name/file-with-long-name-for-review.php'=>array('file',0666,array('world_write','group_write'))),'comparison'=>'complete','baseline_at'=>'2026-12-04 08:00:00','change_total'=>3,'change_counts'=>array('added'=>1,'removed'=>1,'content'=>1),'changes'=>array('wp-includes/new.php'=>array('added'),'wp-includes/old.php'=>array('removed'),'wp-admin/changed.php'=>array('content')),'details_limited'=>false);
}
if($mode==='sample')$auditState['providers']=array('wpvulnerability'=>array('provider'=>'wpvulnerability','version'=>'7.1.5','state'=>'no_advisory_list','reason'=>'null_advisory_list','http_status'=>200,'attempt_id'=>str_repeat('b',32),'checked_at'=>'2026-12-04 08:00:00'),'nvd'=>array('provider'=>'nvd','version'=>'7.1.5','state'=>'parsed','received'=>1,'total'=>1,'pages'=>1,'http_status'=>200,'checked_at'=>'2026-12-04 08:00:00'));
if(($argv[3]??'')==='paused')$auditState['session']=array('scan_id'=>str_repeat('a',32),'mode'=>'deep','phase'=>'quick_b','started_at'=>'2026-12-03 20:04:40','updated_at'=>'2026-12-03 20:04:40','completed_stages'=>1,'unavailable_stages'=>0,'inventory_entries'=>0,'version'=>'7.1.5','locale'=>'en_US');
if(($argv[3]??'')==='fourth'){
    $auditState['session']=array('scan_id'=>str_repeat('a',32),'mode'=>'deep','phase'=>'finalize','started_at'=>'2026-12-03 20:04:40','updated_at'=>'2026-12-03 20:04:40','completed_stages'=>3,'saved_steps'=>40,'unavailable_stages'=>0,'expected'=>3200,'processed'=>3200,'inventory_entries'=>3400,'version'=>'7.1.5','locale'=>'en_US');
    $auditState['quick']=array('state'=>'complete','recorded'=>11,'intended'=>11,'unavailable'=>0,'updated_at'=>'2026-12-03 20:04:40');
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WP Internals - local review</title><link rel="stylesheet" href="wp-internals/assets/css/uibms.scoped.min.css"><link rel="stylesheet" href="wp-internals/assets/css/uibms-custom.css"><link rel="stylesheet" href="wp-internals/assets/css/admin.css"><style>body{margin:0;background:#f0f0f1;color:#3c434a;font:13px system-ui,sans-serif}.fixture-chrome{background:#1d2327;color:#fff;padding:12px 16px}.wrap{margin:10px 20px 20px}.wrap h1{font-size:23px;font-weight:400}.wrap h2{color:#1d2327;font-size:1.3em}p{font-size:13px;line-height:1.5}details{margin:1em 0}@media(max-width:480px){.wrap{margin:10px}}</style></head><body><div class="fixture-chrome" id="outside">Local interface review &middot; simulated WordPress administration chrome<?php echo $mode === 'sample' ? ' &middot; Synthetic example data' : ''; ?></div><?php UIBMS\WPInternals\Admin\Dashboard::render(array('storage'=>$mode==='restricted'?'restricted':($records?'ready':'uninitialized'),'findings'=>$records,'core_audit'=>$auditState)); ?></body></html>
