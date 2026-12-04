<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/Core.php';
require_once __DIR__.'/CoreCronObservation.php';

/** Fixed native observations. No repair, arbitrary filesystem path, SQL or endpoint. */
require_once __DIR__.'/CoreAccess.php';

final class CoreAudit implements Check
{
    const CATEGORIES=array(
        'core.audit_version','core.audit_integrity','core.audit_installation',
        'core.audit_configuration','core.audit_permissions','core.audit_security',
        'core.audit_vulnerabilities','core.audit_cron','core.audit_maintenance',
        'core.audit_urls','core.audit_functionality','core.audit_roles','core.audit_multisite'
    );
    const QUICK_A=array('core.audit_version','core.audit_installation','core.audit_configuration','core.audit_permissions','core.audit_security','core.audit_maintenance');
    const QUICK_B=array('core.audit_cron','core.audit_urls','core.audit_functionality','core.audit_roles','core.audit_multisite');
    private $id;
    private $cronDetails=null;
    private $cronObservation=null;
    public function cronObservation(): ?array { return $this->cronObservation; }
    public function cronDetails(): ?array { return $this->cronDetails; }
    public function __construct(string $id)
    {
        if (!in_array($id,self::CATEGORIES,true) || in_array($id,array('core.audit_integrity','core.audit_vulnerabilities'),true)) { throw new \InvalidArgumentException('Unknown local audit'); }
        $this->id=$id;
    }
    public function id(): string { return $this->id; }
    public function available(): bool { return current_user_can('manage_options'); }
    public static function networkAccess(): bool { return CoreAccess::network(); }
    private static function flag(string $name): bool { return defined($name) && (bool) constant($name); }
    private static function boundedInt($v,int $min,int $max): ?int
    {
        if (is_int($v)) { return $v>=$min && $v<=$max ? $v : null; }
        if (!is_string($v) || !preg_match('/\A-?\d{1,10}\z/D',$v)) { return null; }
        $n=(int)$v; return $n>=$min && $n<=$max ? $n : null;
    }
    private function result(array $e,string $code='core_audit_observed',string $status='information',string $confidence='limited'): Finding
    { return new Finding($this->id,$status,$code,'wordpress','site',$confidence,$e); }
    private function blocked(): Finding { return $this->result(array(),'core_audit_network_restricted','restricted','unknown'); }

    /** Compare effective URL settings without retaining addresses, credentials or paths. */
    private static function address($url): ?array
    {
        if (!is_string($url) || strlen($url)>2048) { return null; }
        $p=wp_parse_url($url);
        if (!is_array($p) || !isset($p['scheme'],$p['host']) || !in_array(strtolower($p['scheme']),array('http','https'),true) || $p['host']==='' || isset($p['user']) || isset($p['pass'])) { return null; }
        return $p;
    }
    /** Only metadata from fixed paths. Paths and ownership IDs never leave memory. */
    private static function installationPaths(): array
    {
        $root=rtrim(ABSPATH,'/\\').DIRECTORY_SEPARATOR;
        return array('root'=>$root,'admin'=>$root.'wp-admin','includes'=>$root.WPINC,'content'=>WP_CONTENT_DIR,
            'plugins'=>WP_PLUGIN_DIR,'themes'=>function_exists('get_theme_root')?get_theme_root():WP_CONTENT_DIR.'/themes',
            'mu_plugins'=>defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR:WP_CONTENT_DIR.'/mu-plugins');
    }
    private static function configFile(): ?string
    {
        foreach (array(ABSPATH.'wp-config.php',dirname(rtrim(ABSPATH,'/\\')).'/wp-config.php') as $path) {
            if (is_file($path)) { return $path; }
        }
        return null;
    }

    /** Bounded current cron inventory. No event argument values or custom hook identifiers retained. */
    public static function cronInventory(): array
    {
        $cron=function_exists('_get_cron_array')?_get_cron_array():false;
        $core=array('wp_version_check','wp_update_plugins','wp_update_themes','wp_scheduled_delete','wp_scheduled_auto_draft_delete','wp_site_health_scheduled_check','delete_expired_transients','wp_privacy_delete_old_export_files','wp_delete_temp_updater_backups','wp_maybe_auto_update','wp_update_user_counts');
        $metrics=array('scheduled_events'=>0,'recurring_events'=>0,'overdue_events'=>0,'very_frequent_events'=>0,'same_hook_time_events'=>0,'core_events'=>0,'custom_events'=>0,'missing_admin_callbacks'=>0,'cron_sample_complete'=>true);
        $details=array();$schedules=CoreCronObservation::schedules();
        $observations=array_merge(CoreCronObservation::context(),array('due_events'=>0,'overdue_recurring'=>0,'oldest_overdue_seconds'=>null,'invalid_intervals'=>0,'unregistered_schedules'=>0,'interval_mismatches'=>0,'schedule_reference_available'=>$schedules!==null));
        if (!is_array($cron)) { $metrics['cron_sample_complete']=false; return array($metrics,$details,$observations); }
        $now=time(); $slots=0; $groups=0; $started=hrtime(true);
        foreach ($cron as $time=>$hooks) {
            if (++$slots>250 || !is_array($hooks) || self::boundedInt($time,1,PHP_INT_MAX)===null || (hrtime(true)-$started)/1000000>180) { $metrics['cron_sample_complete']=false; break; }
            foreach ($hooks as $hook=>$events) {
                if (++$groups>1000 || !is_string($hook) || !is_array($events)) { $metrics['cron_sample_complete']=false; break 2; }
                $same=0;
                foreach ($events as $event) {
                    if ($metrics['scheduled_events']>=1000 || (hrtime(true)-$started)/1000000>180 || !is_array($event)) { $metrics['cron_sample_complete']=false; break 3; }
                    ++$metrics['scheduled_events']; ++$same;
                    $overdue=(int)$time<$now-300;
                    if ((int)$time<=$now)++$observations['due_events'];
                    if ($overdue) { ++$metrics['overdue_events'];$observations['oldest_overdue_seconds']=max($observations['oldest_overdue_seconds']??0,min(315360000,$now-(int)$time)); }
                    $recurring=isset($event['schedule']) && is_string($event['schedule']) && $event['schedule']!=='';
                    if ($recurring) { ++$metrics['recurring_events']; }
                    $interval=self::boundedInt($event['interval']??null,1,315360000);
                    if ($recurring && $interval!==null && $interval<60) { ++$metrics['very_frequent_events']; }
                    if($recurring){
                        if($overdue)++$observations['overdue_recurring'];
                        if($interval===null)++$observations['invalid_intervals'];
                        if($schedules!==null){
                            $registered=$schedules[$event['schedule']]??null;
                            if(!is_array($registered))++$observations['unregistered_schedules'];
                            elseif($interval!==null&&self::boundedInt($registered['interval']??null,1,315360000)!==$interval)++$observations['interval_mismatches'];
                        }
                    }
                    $isCore=in_array($hook,$core,true);
                    ++$metrics[$isCore?'core_events':'custom_events'];
                    if ($hook!=='uibms_wpi_cron_probe'&&!has_action($hook)) { ++$metrics['missing_admin_callbacks']; }
                    if ($isCore && count($details)<100) { $details[]=array('hook'=>$hook,'scheduled_at'=>(int)$time,'interval'=>$recurring?$interval:null,'overdue'=>$overdue); }
                }
                if ($same>1) { $metrics['same_hook_time_events']+=$same-1; }
            }
        }
        return array($metrics,$details,$observations);
    }

    public function run(): Finding
    {
        switch ($this->id) {
            case 'core.audit_version':
                $base=(new CoreCheck('core.version'))->run()->data();
                $e=json_decode($base['evidence'],true);
                $v=get_bloginfo('version');
                $e['stable_release']=is_string($v) && preg_match('/\A\d{1,3}\.\d{1,3}(?:\.\d{1,3})?\z/D',$v)===1;
                return $this->result($e,$base['code'],$base['status'],$base['confidence']);
            case 'core.audit_installation':
                if (!self::networkAccess()) { return $this->blocked(); }
                $p=self::installationPaths(); $e=array();
                foreach ($p as $key=>$path) { $e['directory_'.$key]=is_string($path)&&is_dir($path); }
                $up=wp_get_upload_dir();
                $e['uploads_directory']=empty($up['error'])&&isset($up['basedir'])&&is_string($up['basedir'])&&is_dir($up['basedir']);
                $config=self::configFile();
                $e['config_file_present']=$config!==null;
                $e['config_above_root']=$config!==null && $config!==ABSPATH.'wp-config.php';
                $e['htaccess_present']=is_file(ABSPATH.'.htaccess');
                $e['maintenance_present']=is_file(ABSPATH.'.maintenance');
                $e['core_entry_present']=is_file(ABSPATH.'wp-settings.php');
                $e['core_version_file_present']=is_file(ABSPATH.WPINC.'/version.php');
                $missing=!$e['directory_admin']||!$e['directory_includes']||!$e['directory_content']||!$e['config_file_present']||!$e['core_entry_present']||!$e['core_version_file_present'];
                return $this->result($e,$missing?'core_audit_structure_attention':'core_audit_structure_observed',$missing?'warning':'information');
            case 'core.audit_configuration':
                $env=wp_get_environment_type();
                $envs=array('local'=>1,'development'=>2,'staging'=>3,'production'=>4);
                $e=array('environment_code'=>$envs[$env]??0,'wp_debug'=>self::flag('WP_DEBUG'),'debug_display'=>self::flag('WP_DEBUG_DISPLAY'),'debug_log'=>self::flag('WP_DEBUG_LOG'),'script_debug'=>self::flag('SCRIPT_DEBUG'),'development_mode'=>defined('WP_DEVELOPMENT_MODE')&&WP_DEVELOPMENT_MODE!=='','wp_cache_enabled'=>self::flag('WP_CACHE'),'http_block_external'=>self::flag('WP_HTTP_BLOCK_EXTERNAL'),'revisions_enabled'=>!defined('WP_POST_REVISIONS')||(bool)WP_POST_REVISIONS);
                if (defined('WP_POST_REVISIONS')) { $n=self::boundedInt(WP_POST_REVISIONS,-1,1000000); if ($n!==null) $e['revision_limit']=$n; }
                foreach (array('AUTOSAVE_INTERVAL'=>'autosave_seconds','EMPTY_TRASH_DAYS'=>'trash_days') as $name=>$key) {
                    if (defined($name)) { $n=self::boundedInt(constant($name),0,100000000); if ($n!==null) $e[$key]=$n; }
                }
                foreach (array('WP_MEMORY_LIMIT'=>'wp_limit_bytes','WP_MAX_MEMORY_LIMIT'=>'wp_admin_limit_bytes') as $name=>$key) {
                    if (defined($name) && is_string(constant($name)) && preg_match('/\A(?:-1|\d{1,9}[KMG]?)\z/iD',trim(constant($name)))) { $e[$key]=wp_convert_hr_to_bytes(constant($name)); }
                }
                $attention=$env==='production' && $e['wp_debug'] && $e['debug_display'];
                return $this->result($e,$attention?'core_audit_debug_attention':'core_audit_configuration_observed',$attention?'warning':'information');
            case 'core.audit_permissions':
                if (!self::networkAccess()) { return $this->blocked(); }
                $paths=self::installationPaths();
                $paths['settings']=ABSPATH.'wp-settings.php'; $paths['version']=ABSPATH.WPINC.'/version.php';
                $config=self::configFile(); if ($config!==null) { $paths['config']=$config; }
                $e=array('paths_examined'=>0,'paths_missing'=>0,'paths_unreadable'=>0,'paths_writable'=>0,'world_writable_paths'=>0,'group_writable_paths'=>0,'symlink_paths'=>0,'owner_differences'=>0,'permission_unknown'=>0,'file_modifications_allowed'=>wp_is_file_mod_allowed('wp_internals_diagnostic'));
                $rootOwner=@fileowner(ABSPATH);
                foreach ($paths as $path) {
                    if (!is_string($path)||(!file_exists($path)&&!is_link($path))) { ++$e['paths_missing']; continue; }
                    ++$e['paths_examined'];
                    if (is_link($path)) { ++$e['symlink_paths']; continue; }
                    if (!is_readable($path)) ++$e['paths_unreadable'];
                    if (is_writable($path)) ++$e['paths_writable'];
                    $mode=@fileperms($path); $owner=@fileowner($path);
                    if ($mode===false) ++$e['permission_unknown'];
                    else { if ($mode&0002) ++$e['world_writable_paths']; if ($mode&0020) ++$e['group_writable_paths']; }
                    if ($rootOwner!==false&&$owner!==false&&$rootOwner!==$owner) ++$e['owner_differences'];
                }
                if ($config!==null&&!is_link($config)) { $mode=@fileperms($config); if ($mode!==false) { $e['config_world_readable']=(bool)($mode&0004); } }
                $attention=$e['world_writable_paths']>0||!empty($e['config_world_readable']);
                $partial=$e['permission_unknown']>0||$e['paths_unreadable']>0;
                return $this->result($e,$attention?'core_audit_permission_attention':($partial?'core_audit_permission_partial':'core_audit_permission_observed'),$attention?'warning':($partial?'not_verified':'information'));
            case 'core.audit_security':
                $e=array('force_ssl_admin'=>force_ssl_admin(),'file_editor_disabled'=>self::flag('DISALLOW_FILE_EDIT')||self::flag('DISALLOW_FILE_MODS'),'file_modifications_disabled'=>self::flag('DISALLOW_FILE_MODS'),'registration_enabled'=>(bool)get_option('users_can_register'),'wp_debug'=>self::flag('WP_DEBUG'),'debug_display'=>self::flag('WP_DEBUG_DISPLAY'),'xmlrpc_filter_present'=>has_filter('xmlrpc_enabled')!==false,'rest_auth_filter_present'=>has_filter('rest_authentication_errors')!==false);
                $role=get_role((string)get_option('default_role'));
                $e['default_role_known']=$role!==null;
                $e['default_role_privileged']=$role!==null&&($role->has_cap('manage_options')||$role->has_cap('promote_users')||$role->has_cap('edit_users')||$role->has_cap('install_plugins'));
                if (self::networkAccess()) {
                    $present=0;$placeholder=0;$unique=array();
                    foreach (array('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT') as $name) {
                        if (!defined($name)||!is_string(constant($name))||constant($name)==='') continue;
                        ++$present; $value=constant($name);
                        if ($value==='put your unique phrase here') ++$placeholder;
                        $unique[hash('sha256',$value)]=true; unset($value);
                    }
                    $e['auth_constants_present']=$present;$e['auth_placeholder_constants']=$placeholder;$e['auth_duplicate_constants']=$present-count($unique);
                }
                if (function_exists('wp_is_application_passwords_supported')) $e['application_password_support']=wp_is_application_passwords_supported();
                $attention=($e['registration_enabled']&&$e['default_role_privileged'])||!empty($e['auth_placeholder_constants'])||!empty($e['auth_duplicate_constants']);
                return $this->result($e,$attention?'core_audit_security_attention':'core_audit_security_observed',$attention?'warning':'information');
            case 'core.audit_cron':
                list($e,$this->cronDetails,$this->cronObservation)=self::cronInventory();
                $e['page_triggered_cron_disabled']=self::flag('DISABLE_WP_CRON');$e['alternate_cron']=self::flag('ALTERNATE_WP_CRON');
                return $this->result($e,$e['overdue_events']>0?'core_audit_cron_attention':(!$e['cron_sample_complete']?'core_audit_cron_partial':'core_audit_cron_observed'),$e['overdue_events']>0?'warning':(!$e['cron_sample_complete']?'not_verified':'information'));
            case 'core.audit_maintenance':
                if (!self::networkAccess()) { return $this->blocked(); }
                $e=array('automatic_updater_disabled'=>self::flag('AUTOMATIC_UPDATER_DISABLED'),'file_modifications_allowed'=>wp_is_file_mod_allowed('wp_internals_diagnostic'),'major_update_filter'=>has_filter('allow_major_auto_core_updates')!==false,'minor_update_filter'=>has_filter('allow_minor_auto_core_updates')!==false,'development_update_filter'=>has_filter('allow_dev_auto_core_updates')!==false,'automatic_update_filter'=>has_filter('automatic_updater_disabled')!==false,'maintenance_present'=>is_file(ABSPATH.'.maintenance'),'upgrade_directory_present'=>is_dir(WP_CONTENT_DIR.'/upgrade'));
                $policy=defined('WP_AUTO_UPDATE_CORE')?WP_AUTO_UPDATE_CORE:null;
                $e['core_update_policy']=$policy===false?1:($policy===true?2:($policy==='minor'?3:(is_string($policy)&&in_array($policy,array('beta','rc','development','branch-development'),true)?4:0)));
                if ($e['maintenance_present']&&!is_link(ABSPATH.'.maintenance')) { $mtime=@filemtime(ABSPATH.'.maintenance'); if ($mtime!==false&&$mtime<=time()) $e['maintenance_age_seconds']=time()-$mtime; }
                foreach (array('core_updater.lock'=>'core_update_lock','auto_updater.lock'=>'auto_update_lock') as $name=>$key) {
                    $v=self::boundedInt(get_option($name,false),1,PHP_INT_MAX);
                    $e[$key.'_present']=$v!==null;
                    if ($v!==null&&$v<=time()) $e[$key.'_age_seconds']=time()-$v;
                }
                $attention=isset($e['maintenance_age_seconds'])&&$e['maintenance_age_seconds']>600;
                return $this->result($e,$attention?'core_audit_maintenance_attention':'core_audit_maintenance_observed',$attention?'warning':'information');
            case 'core.audit_urls':
                $home=self::address(home_url('/')); $site=self::address(site_url('/'));
                $e=array('home_url_valid'=>$home!==null,'site_url_valid'=>$site!==null,'admin_request_ssl'=>is_ssl(),'permalinks_enabled'=>(string)get_option('permalink_structure','')!=='','search_indexing_enabled'=>(bool)get_option('blog_public'),'front_page_static'=>get_option('show_on_front')==='page');
                if ($home!==null&&$site!==null) { $e['both_urls_https']=strtolower($home['scheme'])==='https'&&strtolower($site['scheme'])==='https';$e['same_url_host']=strcasecmp($home['host'],$site['host'])===0;$e['same_url_scheme']=strcasecmp($home['scheme'],$site['scheme'])===0; }
                $rules=get_option('rewrite_rules',null);
                if (is_array($rules)) $e['rewrite_rule_count']=count($rules);
                foreach (array('page_on_front'=>'front_page','page_for_posts'=>'posts_page') as $name=>$key) {
                    $id=(int)get_option($name); $e[$key.'_assigned']=$id>0;
                    if ($id>0) {
                        $p=get_post($id);$e[$key.'_valid']=$p&&$p->post_type==='page'&&!in_array($p->post_status,array('trash','auto-draft'),true);
                        if($e['front_page_static'])$e[$key.'_public']=is_object($p)&&$p->post_type==='page'&&$p->post_status==='publish'&&isset($p->post_password)&&$p->post_password==='';
                    }
                }
                // Active assignments only. A published, unprotected page is a
                // configuration observation, not proof of public reachability.
                $pageAttention=$e['front_page_static']&&(empty($e['front_page_public'])||(!empty($e['posts_page_assigned'])&&empty($e['posts_page_public'])));
                $httpsAttention=wp_get_environment_type()==='production'&&isset($e['both_urls_https'])&&!$e['both_urls_https'];
                $attention=!$e['home_url_valid']||!$e['site_url_valid']||isset($e['same_url_scheme'])&&!$e['same_url_scheme']||$pageAttention||$httpsAttention;
                return $this->result($e,$attention?'core_audit_url_attention':'core_audit_url_observed',$attention?'warning':'information');
            case 'core.audit_functionality':
                $upload=wp_get_upload_dir();
                $e=array('upload_configuration_available'=>empty($upload['error'])&&isset($upload['basedir'],$upload['baseurl']),'registered_image_sizes'=>count(get_intermediate_image_sizes()),'revisions_enabled'=>!defined('WP_POST_REVISIONS')||(bool)WP_POST_REVISIONS,'comment_moderation'=>(bool)get_option('comment_moderation'),'comment_registration'=>(bool)get_option('comment_registration'),'recovery_mode_active'=>function_exists('wp_is_recovery_mode')&&wp_is_recovery_mode(),'fatal_handler_disabled'=>self::flag('WP_DISABLE_FATAL_ERROR_HANDLER'),'external_object_cache_active'=>wp_using_ext_object_cache(),'object_cache_present'=>is_file(WP_CONTENT_DIR.'/object-cache.php'),'advanced_cache_present'=>is_file(WP_CONTENT_DIR.'/advanced-cache.php'),'rest_url_available'=>function_exists('rest_url'));
                return $this->result($e,'core_audit_functionality_observed');
            case 'core.audit_roles':
                $roles=wp_roles()->roles;
                $e=array('registered_roles'=>is_array($roles)?count($roles):0,'privileged_roles_sampled'=>0,'roles_sampled'=>0,'roles_sample_complete'=>true);
                if (!is_array($roles)) { return $this->result($e,'core_audit_roles_unknown','not_verified'); }
                foreach ($roles as $role) {
                    if ($e['roles_sampled']>=128) { $e['roles_sample_complete']=false;break; }
                    ++$e['roles_sampled']; $c=$role['capabilities']??array();
                    if (is_array($c)&&(!empty($c['manage_options'])||!empty($c['promote_users'])||!empty($c['edit_users'])||!empty($c['install_plugins']))) ++$e['privileged_roles_sampled'];
                }
                $default=get_role((string)get_option('default_role'));
                $e['default_role_known']=$default!==null;
                $e['default_role_privileged']=$default!==null&&($default->has_cap('manage_options')||$default->has_cap('promote_users')||$default->has_cap('edit_users')||$default->has_cap('install_plugins'));
                // Bounded result set, but the aggregate can be expensive on very large sites.
                $query=new \WP_User_Query(array('role'=>'administrator','number'=>1,'fields'=>'ID','count_total'=>true,'blog_id'=>get_current_blog_id()));
                $total=$query->get_total(); if (is_numeric($total)&&$total>=0) $e['administrator_count']=(int)$total;
                if (is_multisite()&&is_super_admin()) $e['super_administrator_count']=count(get_super_admins());
                return $this->result($e,$e['roles_sample_complete']?'core_audit_roles_observed':'core_audit_roles_unknown',$e['roles_sample_complete']?'information':'not_verified');
            case 'core.audit_multisite':
                if (!is_multisite()) return $this->result(array('multisite_enabled'=>false),'core_audit_multisite_na');
                $e=array('multisite_enabled'=>true,'network_admin_access'=>current_user_can('manage_network'),'subdomain_install'=>is_subdomain_install(),'sunrise_configured'=>self::flag('SUNRISE'));
                if (!is_super_admin()) return $this->result($e,'core_audit_network_restricted','restricted');
                $e['super_administrator_count']=count(get_super_admins());
                $sites=self::boundedInt(get_blog_count(),0,PHP_INT_MAX);
                if ($sites!==null) $e['network_site_count']=$sites;
                if (function_exists('get_user_count')) {
                    $users=self::boundedInt(get_user_count(),0,PHP_INT_MAX);
                    if ($users!==null) $e['network_user_count']=$users;
                }
                if (function_exists('plugin_basename') && function_exists('is_plugin_active_for_network')) {
                    $e['network_plugin_active']=is_plugin_active_for_network('wp-internals/wp-internals.php');
                }
                if (function_exists('is_main_site')) $e['network_main_site']=is_main_site();
                $reg=get_site_option('registration','none');
                $e['network_registration_enabled']=in_array($reg,array('user','blog','all'),true);
                $quota=self::boundedInt(get_site_option('blog_upload_space',false),0,100000000);
                if ($quota!==null) $e['network_upload_quota_mib']=$quota;
                $e['network_upload_quota_disabled']=(bool)get_site_option('upload_space_check_disabled',false);
                return $this->result($e,'core_audit_multisite_observed');
        }
        throw new \LogicException('Unreachable audit');
    }
}
