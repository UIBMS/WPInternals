<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }

/** Presentation-only mapping of recorded evidence. Every available row is retained. */
final class DiagnosticPresentation
{
    private const NAV = array(
        'core.audit_version'=>array('Installation','refresh'),
        'core.audit_integrity'=>array('Installation','shield'),
        'core.audit_installation'=>array('Installation','folder'),
        'core.audit_configuration'=>array('Installation','settings'),
        'core.audit_permissions'=>array('Installation','lock'),
        'core.audit_security'=>array('Security','shield'),
        'core.audit_vulnerabilities'=>array('Security','shield-alert'),
        'core.audit_cron'=>array('Operations','clock'),
        'core.audit_maintenance'=>array('Operations','wrench'),
        'core.audit_urls'=>array('Operations','link'),
        'core.audit_functionality'=>array('Operations','layers'),
        'core.audit_roles'=>array('Access','users'),
        'core.audit_multisite'=>array('Access','network'),
        'database.version'=>array('','database'),'database.connection'=>array('','link'),
        'database.tables'=>array('','table'),'database.options'=>array('','settings'),
        'database.transients'=>array('','clock'),'database.revisions'=>array('','layers'),
        'runtime.php_version'=>array('','runtime'),'runtime.lifecycle'=>array('','shield'),
        'runtime.extensions'=>array('','layers'),'runtime.memory'=>array('','runtime'),
        'runtime.request_limits'=>array('','settings'),'runtime.wordpress'=>array('','core'),
        'runtime.database_advisor'=>array('','database'),
        'health.rest_availability'=>array('','link'),'health.loopback_requests'=>array('','refresh'),
        'health.dotorg_communication'=>array('','core'),'health.scheduled_events'=>array('','clock'),
        'health.ssl_support'=>array('','lock')
    );
    private const GROUPS = array(
        'core.audit_version'=>array('Release'=>array('version','stable_release','fresh_update_metadata','metadata_age_seconds','available_core_updates'),'Verification'=>array('fresh_version_response')),
        'core.audit_integrity'=>array('Expected files'=>array('expected_files','verified_files','matched','mismatched','missing_files','unverified','excluded_files','scanned_bytes'),'Inventory'=>array('unexpected_files','world_writable_paths','inventory_entries','inventory_unverified','inventory_complete')),
        'core.audit_installation'=>array('Directories'=>array('directory_root','directory_admin','directory_includes','directory_content','directory_plugins','directory_themes','directory_mu_plugins','uploads_directory'),'Core and configuration files'=>array('config_file_present','core_entry_present','core_version_file_present','config_above_root'),'Optional files'=>array('htaccess_present','maintenance_present')),
        'core.audit_configuration'=>array('Environment and debugging'=>array('environment_code','production','wp_debug','debug_display','debug_log','script_debug','development_mode'),'Content and resource policies'=>array('wp_limit_bytes','wp_admin_limit_bytes','php_limit_bytes','revisions_enabled','revision_limit','autosave_seconds','trash_days','wp_cache_enabled','http_block_external')),
        'core.audit_permissions'=>array('Sampled paths'=>array('paths_examined','paths_missing','symlink_paths','permission_unknown'),'Recursive core survey'=>array('survey_paths','survey_files','survey_dirs','survey_links','survey_special','survey_unverified','survey_hashed','survey_hash_unverified','survey_bytes','survey_complete','survey_changes'),'Permission and ownership'=>array('paths_unreadable','paths_writable','world_writable_paths','group_writable_paths','owner_differences','config_world_readable','file_modifications_allowed')),
        'core.audit_security'=>array('Configuration metadata'=>array('security_config_observed','security_config_other_read','security_config_other_write','security_policy_complete','security_short_constants'),'Access policies'=>array('security_request_https','both_urls_https','security_debug_display','registration_enabled','default_role_known','default_role_privileged','force_ssl_admin','file_editor_disabled','file_modifications_disabled','application_password_support','wp_debug','debug_display'),'Authentication and interfaces'=>array('auth_constants_present','auth_placeholder_constants','auth_duplicate_constants','xmlrpc_filter_present','rest_auth_filter_present')),
        'core.audit_vulnerabilities'=>array('Known advisories'=>array('vulnerability_count','critical_vulnerabilities','high_vulnerabilities','medium_vulnerabilities','low_vulnerabilities','unscored_vulnerabilities'),'Source and completeness'=>array('providers_responded','providers_complete','advisory_data_fresh','advisory_updated_at','advisory_malformed','advisory_not_applicable','advisory_omitted','known_exploited')),
        'core.audit_cron'=>array('Event inventory'=>array('scheduled_events','recurring_events','overdue_events','very_frequent_events','same_hook_time_events','core_events','custom_events'),'Scheduler context'=>array('missing_admin_callbacks','cron_sample_complete','page_triggered_cron_disabled','alternate_cron')),
        'core.audit_maintenance'=>array('Update policy'=>array('automatic_updater_disabled','core_update_policy','file_modifications_allowed','major_update_filter','minor_update_filter','development_update_filter','automatic_update_filter'),'Maintenance state'=>array('maintenance_present','maintenance_age_seconds','upgrade_directory_present','core_update_lock_present','core_update_lock_age_seconds','auto_update_lock_present','auto_update_lock_age_seconds')),
        'core.audit_urls'=>array('Address configuration'=>array('home_url_valid','site_url_valid','both_urls_https','admin_request_ssl','same_url_host','same_url_scheme'),'Routing and pages'=>array('permalinks_enabled','rewrite_rule_count','search_indexing_enabled','front_page_static','front_page_assigned','front_page_valid','front_page_public','posts_page_assigned','posts_page_valid','posts_page_public')),
        'core.audit_functionality'=>array('Native systems'=>array('upload_configuration_available','registered_image_sizes','revisions_enabled','comment_moderation','comment_registration','recovery_mode_active','fatal_handler_disabled'),'Integration flags'=>array('external_object_cache_active','object_cache_present','advanced_cache_present','rest_url_available')),
        'core.audit_roles'=>array('Stored membership grants'=>array('security_members_examined','security_members_evaluated','security_members_unverified','security_members_complete','security_admin_members','security_elevated_members','security_nonadmin_elevated','security_direct_grants','security_direct_denials'),'Advanced role definitions'=>array('security_roles_examined','security_privileged_roles','security_nonadmin_roles','security_roles_complete','security_default_role_known','security_default_role_elevated'),'Roles and privileges'=>array('registered_roles','roles_sampled','privileged_roles_sampled','roles_sample_complete','default_role_known','default_role_privileged'),'Account counts'=>array('administrator_count','super_administrator_count')),
        'core.audit_multisite'=>array('Installation type'=>array('multisite_enabled','subdomain_install','sunrise_configured'),'Network policies'=>array('network_admin_access','network_site_count','network_user_count','network_main_site','network_plugin_active','super_administrator_count','network_registration_enabled','network_upload_quota_mib','network_upload_quota_disabled')),
        'database.version'=>array('Server identification'=>array('version','mariadb_reported')),
        'database.connection'=>array('Connection observation'=>array('successful','round_trip_ms')),
        'database.tables'=>array('Table inventory'=>array('expected_tables','visible_tables','not_visible_tables','tables_with_size','estimated_data_index_bytes'),'Storage engines and collations'=>array('non_innodb_tables','unknown_engines','collation_variants','non_utf8mb4_tables','unknown_collations')),
        'database.options'=>array('Sampled options'=>array('sampled_rows','sample_limit','limit_reached','payload_bytes','largest_option_bytes'),'Autoloaded options'=>array('autoload_rows','autoload_bytes','largest_autoload_bytes')),
        'database.transients'=>array('Sampled timeout markers'=>array('sampled_rows','sample_limit','limit_reached','timeout_markers','expired_markers','external_object_cache')),
        'database.revisions'=>array('Sampled revisions'=>array('sampled_rows','sample_limit','limit_reached','revisions')),
        'runtime.php_version'=>array('Installed runtime'=>array('php_version_id')),
        'runtime.lifecycle'=>array('Runtime and support'=>array('php_version_id','reference_date','security_end')),
        'runtime.extensions'=>array('Loaded PHP extensions'=>array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip')),
        'runtime.memory'=>array('Memory limits'=>array('php_memory_bytes','wp_memory_bytes','wp_max_memory_bytes')),
        'runtime.request_limits'=>array('Request size'=>array('upload_bytes','post_bytes'),'Execution limits'=>array('execution_seconds','input_variables')),
        'runtime.wordpress'=>array('Installed versions'=>array('wp_version','php_version_id'),'Reference'=>array('reference_date')),
        'runtime.database_advisor'=>array('Database and support'=>array('version','mariadb_reported','reference_date','community_end'))
    );
    private const LABELS = array(
        'directory_root'=>'WordPress root','directory_admin'=>'wp-admin','directory_includes'=>'wp-includes','directory_content'=>'Content directory',
        'directory_plugins'=>'Plugins directory','directory_themes'=>'Themes directory','directory_mu_plugins'=>'Must-use plugins','uploads_directory'=>'Uploads directory',
        'config_file_present'=>'wp-config.php','core_entry_present'=>'wp-settings.php','core_version_file_present'=>'wp-includes/version.php','config_above_root'=>'Configuration above root',
        'htaccess_present'=>'.htaccess','maintenance_present'=>'.maintenance','upgrade_directory_present'=>'Upgrade directory',
        'wp_debug'=>'Debugging','debug_display'=>'Debug display','debug_log'=>'Debug logging','script_debug'=>'Development assets','development_mode'=>'Development mode',
        'wp_cache_enabled'=>'Page cache flag','http_block_external'=>'External HTTP restriction','revisions_enabled'=>'Revisions',
        'stable_release'=>'Release type','fresh_update_metadata'=>'Recent cached update information','fresh_version_response'=>'Fresh version response',
        'paths_examined'=>'Existing paths examined','paths_missing'=>'Missing paths','paths_unreadable'=>'Unreadable paths','paths_writable'=>'Writable paths',
        'symlink_paths'=>'Symbolic links','permission_unknown'=>'Unknown mode metadata','owner_differences'=>'Different ownership',
        'file_modifications_allowed'=>'File modifications','file_modifications_disabled'=>'File modification restriction','file_editor_disabled'=>'File editor policy',
        'force_ssl_admin'=>'Forced admin HTTPS','registration_enabled'=>'Public registration','default_role_known'=>'Default role','default_role_privileged'=>'Default role elevated',
        'application_password_support'=>'Application password prerequisites','xmlrpc_filter_present'=>'XML-RPC filter','rest_auth_filter_present'=>'REST authentication filter',
        'auth_constants_present'=>'Authentication constants present','auth_placeholder_constants'=>'Placeholder constants','auth_duplicate_constants'=>'Duplicate constants',
        'scheduled_events'=>'Scheduled events','recurring_events'=>'Recurring events','overdue_events'=>'Overdue events (>5 min)','very_frequent_events'=>'Very frequent events (<60 s)',
        'same_hook_time_events'=>'Additional same-hook/time events','core_events'=>'Recognized core events','custom_events'=>'Other events','cron_sample_complete'=>'Inventory complete',
        'page_triggered_cron_disabled'=>'Page-triggered cron','alternate_cron'=>'Alternate cron',
        'automatic_updater_disabled'=>'Automatic updater','major_update_filter'=>'Major update filter','minor_update_filter'=>'Minor update filter',
        'development_update_filter'=>'Development update filter','automatic_update_filter'=>'Updater policy filter',
        'core_update_lock_present'=>'Core updater lock','auto_update_lock_present'=>'Automatic updater lock',
        'home_url_valid'=>'Public URL structure','site_url_valid'=>'Installation URL structure','same_url_host'=>'Host names match','same_url_scheme'=>'Protocols match',
        'permalinks_enabled'=>'Permalinks','search_indexing_enabled'=>'Search visibility','front_page_static'=>'Static front page',
        'front_page_assigned'=>'Front page','front_page_valid'=>'Assigned front page','posts_page_assigned'=>'Posts page','posts_page_valid'=>'Assigned posts page',
        'upload_configuration_available'=>'Upload configuration','registered_image_sizes'=>'Registered image sizes','comment_moderation'=>'Comment moderation','comment_registration'=>'Comment registration',
        'recovery_mode_active'=>'Recovery mode','fatal_handler_disabled'=>'Fatal-error handler','external_object_cache_active'=>'External object cache','object_cache_present'=>'Object-cache drop-in',
        'advanced_cache_present'=>'Advanced-cache drop-in','rest_url_available'=>'REST URL function','roles_sample_complete'=>'Role sample complete','multisite_enabled'=>'Multisite',
        'inventory_complete'=>'Inventory complete','matched'=>'Matching files','mismatched'=>'Modified files','missing_files'=>'Missing files','unverified'=>'Unverified files',
        'vulnerability_count'=>'Applicable advisories','advisory_data_fresh'=>'Response recency and coverage','advisory_malformed'=>'Malformed advisory records'
    );
    public static function nav(string $id,string $fallback): array
    {
        $item=self::NAV[$id]??array('',$fallback);
        return array($item[0]===''?'':__($item[0],'wp-internals'),$item[1]);
    }

    /** Contextual text is selected by evidence key and actual value, never by label guessing. */
    public static function rows(array $finding): array
    {
        $rows=EvidenceText::rows($finding,true);
        $raw=json_decode($finding['evidence']??'',true,3);
        $raw=is_array($raw)?$raw:array();
        $id=$finding['check_id']??'';
        $presence=array('directory_root','directory_admin','directory_includes','directory_content','directory_plugins','directory_themes','directory_mu_plugins','uploads_directory','config_file_present','core_entry_present','core_version_file_present','htaccess_present','maintenance_present','upgrade_directory_present','core_update_lock_present','auto_update_lock_present','object_cache_present','advanced_cache_present','database_dropin_present','maintenance_dropin_present','fatal_error_handler_present','sunrise_present');
        $required=array('directory_root','directory_admin','directory_includes','directory_content','config_file_present','core_entry_present','core_version_file_present');
        $filters=array('security_auth_filter','security_password_reset_filter','security_registration_filter','security_cookie_filter','security_cap_filter','security_meta_cap_filter','security_app_filter','security_app_user_filter','xmlrpc_filter_present','rest_auth_filter_present','major_update_filter','minor_update_filter','development_update_filter','automatic_update_filter');
        $enabled=array('wp_debug','debug_display','debug_log','script_debug','http_block_external','revisions_enabled','wp_cache_enabled','force_ssl_admin','registration_enabled','alternate_cron','search_indexing_enabled','comment_moderation','multisite_enabled','sunrise_configured','network_registration_enabled');
        $warnings=array('security_nonadmin_elevated','security_direct_grants','security_members_unverified','security_nonadmin_roles','security_short_constants','survey_changes','survey_hash_unverified','survey_unverified','mismatched','missing_files','world_writable_paths','auth_placeholder_constants','auth_duplicate_constants','overdue_events','critical_vulnerabilities','high_vulnerabilities','medium_vulnerabilities','low_vulnerabilities','unscored_vulnerabilities','vulnerability_count');
        $attention=in_array($finding['status']??'',array('warning','critical','optimization'),true);
        foreach ($rows as &$row) {
            $key=$row[4];$value=$raw[$key]??null;
            $row[5]='neutral';
            if (isset(self::LABELS[$key])&&($id!=='core.connectivity'||$key!=='rest_url_available')) $row[0]=__(self::LABELS[$key],'wp-internals');
            if (!$row[3]) { $row[5]='unavailable';continue; }
            if (is_bool($value)) {
                $pair=null;
                if (in_array($key,$presence,true)) $pair=array('Present','Not present');
                elseif (in_array($key,$filters,true)) $pair=array('Registered','Not registered');
                elseif (in_array($key,$enabled,true)) $pair=array('Enabled','Disabled');
                elseif (in_array($key,array('file_modifications_allowed'),true)) $pair=array('Permitted','Not permitted');
                elseif ($key==='file_editor_disabled') $pair=array('Disabled by constants','Not disabled by constants');
                elseif ($key==='file_modifications_disabled') $pair=array('Disabled by constant','Not disabled by constant');
                elseif ($key==='automatic_updater_disabled'||$key==='fatal_handler_disabled') $pair=array('Disabled by constant','Not disabled by constant');
                elseif ($key==='page_triggered_cron_disabled') $pair=array('Disabled','Not disabled');
                elseif ($key==='development_mode') $pair=array('Configured','Not configured');
                elseif ($key==='stable_release') $pair=array('Stable numeric release','Nonstandard release');
                elseif ($key==='fresh_update_metadata') $pair=array('Recent cache','Not recent / unavailable');
                elseif ($key==='fresh_version_response') $pair=array('Available','Unavailable');
                elseif ($key==='security_config_observed') $pair=array('Observed','Not verified');
                elseif ($key==='security_default_role_known') $pair=array('Known','Not found');
                elseif ($key==='security_default_role_elevated') $pair=array('Elevated','Not elevated');
                elseif ($key==='default_role_known') $pair=array('Known','Not found');
                elseif ($key==='default_role_privileged') $pair=array('Elevated','Not elevated');
                elseif (in_array($key,array('application_password_support','upload_configuration_available','network_admin_access'),true)) $pair=array('Available','Unavailable');
                elseif (in_array($key,array('home_url_valid','site_url_valid'),true)) $pair=array('Valid','Invalid');
                elseif (in_array($key,array('same_url_host','same_url_scheme'),true)) $pair=array('Match','Differ');
                elseif ($key==='permalinks_enabled') $pair=array('Configured','Default');
                elseif (in_array($key,array('front_page_assigned','posts_page_assigned'),true)) $pair=array('Assigned','Not assigned');
                elseif (in_array($key,array('front_page_valid','posts_page_valid'),true)) $pair=array('Observed','Not verified');
                elseif (in_array($key,array('front_page_public','posts_page_public'),true)) $pair=array('Published and unprotected','Not published or protected');
                elseif ($key==='comment_registration') $pair=array('Required','Not required');
                elseif (in_array($key,array('recovery_mode_active','external_object_cache_active','external_object_cache'),true)) $pair=array('Active','Inactive');
                elseif ($key==='advisory_data_fresh') $pair=array('Recent / usable','Incomplete or stale');
                elseif ($key==='inventory_complete'||$key==='survey_complete'||$key==='cron_sample_complete'||$key==='roles_sample_complete'||$key==='security_members_complete'||$key==='security_roles_complete'||$key==='security_policy_complete') $pair=array('Completed','Partial');
                elseif ($key==='successful') $pair=array('Completed','Failed');
                if ($pair!==null) $row[1]=__($pair[$value?0:1],'wp-internals');
                if ($value&&$attention&&in_array($key,array('security_config_other_read','security_config_other_write','security_debug_display','security_default_role_elevated','config_world_readable'),true)) $row[5]='attention';
                elseif ($value&&in_array($key,array_merge($required,array('home_url_valid','site_url_valid','successful','front_page_public','posts_page_public')),true)) $row[5]='positive';
                elseif (!$value&&$attention&&in_array($key,array_merge($required,array('home_url_valid','site_url_valid','successful','front_page_public','posts_page_public','both_urls_https')),true)) $row[5]='attention';
            } elseif ((is_int($value)||is_float($value))&&$value>0&&$attention&&in_array($key,$warnings,true)) $row[5]='attention';
            if ($key==='config_file_present') $row[2]=__('Only file presence was checked; contents are not read.','wp-internals');
            if ($key==='maintenance_present') $row[2]=__('This marker is normally absent outside maintenance operations.','wp-internals');
        }
        unset($row);
        return $rows;
    }

    public static function groups(string $id,array $rows): array
    {
        if (!$rows) return array();
        $groups=self::GROUPS[$id]??(strpos($id,'health.')===0?array('Native result'=>array('native_check','native_status','active_network_test'),'Request observations'=>array('http_timeout_seconds','http_requests','request_intercepted','request_blocked')):array());
        $remaining=array();foreach ($rows as $row) $remaining[$row[4]]=$row;
        $out=array();
        foreach ($groups as $title=>$keys) {
            $items=array();
            foreach ($keys as $key) if (isset($remaining[$key])) { $items[]=$remaining[$key];unset($remaining[$key]); }
            if ($items) $out[]=array('title'=>__($title,'wp-internals'),'rows'=>$items);
        }
        if ($remaining) $out[]=array('title'=>__($out?'Other observations':'Measurements','wp-internals'),'rows'=>array_values($remaining));
        return $out;
    }
}
