<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }

/** UX-013: numeric/boolean evidence is unchanged in storage; display is contextual. */
final class EvidenceText
{
    private const LABELS = array(
        'stable_release'=>'Stable numeric release',
        'directory_root'=>'Installation root present',
        'directory_admin'=>'Administration directory present',
        'directory_includes'=>'Core includes directory present',
        'directory_content'=>'Configured content directory present',
        'directory_plugins'=>'Configured plugins directory present',
        'directory_themes'=>'Configured themes directory present',
        'directory_mu_plugins'=>'Must-use plugins directory present',
        'uploads_directory'=>'Configured uploads directory exists',
        'config_file_present'=>'Configuration file present',
        'config_above_root'=>'Configuration file above installation root',
        'htaccess_present'=>'.htaccess present',
        'maintenance_present'=>'Maintenance marker present',
        'core_entry_present'=>'Core entry file present',
        'core_version_file_present'=>'Core version file present',
        'environment_code'=>'Environment',
        'script_debug'=>'Development assets enabled',
        'development_mode'=>'WordPress development mode configured',
        'http_block_external'=>'External HTTP restricted by constant',
        'revisions_enabled'=>'Revisions enabled',
        'revision_limit'=>'Configured revision limit',
        'autosave_seconds'=>'Autosave interval',
        'trash_days'=>'Trash retention (days)',
        'paths_examined'=>'Existing fixed paths examined',
        'paths_missing'=>'Fixed paths not observed',
        'survey_paths'=>'Core paths observed',
        'survey_files'=>'Regular core files observed',
        'survey_dirs'=>'Core directories observed',
        'survey_links'=>'Unfollowed symbolic links',
        'survey_special'=>'Unopened special entries',
        'survey_unverified'=>'Unverified observations',
        'survey_hashed'=>'Files with SHA-256 based fingerprints',
        'survey_hash_unverified'=>'Unavailable file fingerprints',
        'survey_bytes'=>'Bytes read for local fingerprints',
        'survey_complete'=>'Core filesystem survey complete',
        'survey_changes'=>'Changed paths from comparable baseline',
        'paths_unreadable'=>'Unreadable observed paths',
        'paths_writable'=>'Writable sampled paths',
        'world_writable_paths'=>'World-writable paths',
        'group_writable_paths'=>'Group-writable observed paths',
        'symlink_paths'=>'Symbolic links observed',
        'owner_differences'=>'Ownership differs from installation root',
        'permission_unknown'=>'Permission metadata unavailable',
        'config_world_readable'=>'Configuration file has other-read mode',
        'force_ssl_admin'=>'Forced HTTPS for administration',
        'file_editor_disabled'=>'File editor disabled by constants',
        'file_modifications_disabled'=>'File modifications disabled by constant',
        'registration_enabled'=>'Public site registration enabled',
        'xmlrpc_filter_present'=>'XML-RPC enabled filter registered',
        'rest_auth_filter_present'=>'REST authentication filter registered',
        'default_role_known'=>'Default role exists',
        'default_role_privileged'=>'Default role has selected elevated capabilities',
        'auth_constants_present'=>'Authentication key and salt constants present',
        'auth_placeholder_constants'=>'Placeholder authentication constants',
        'auth_duplicate_constants'=>'Repeated authentication constants',
        'application_password_support'=>'Native application password prerequisites',
        'scheduled_events'=>'Scheduled events observed',
        'recurring_events'=>'Recurring events observed',
        'overdue_events'=>'Events overdue by over five minutes',
        'very_frequent_events'=>'Recurring events below sixty seconds',
        'same_hook_time_events'=>'Additional same-hook/time events',
        'core_events'=>'Recognized core events',
        'custom_events'=>'Other events',
        'missing_admin_callbacks'=>'Callbacks not visible in admin context',
        'cron_sample_complete'=>'Scheduled-event inventory complete within limits',
        'automatic_updater_disabled'=>'Automatic updater disabled by constant',
        'major_update_filter'=>'Major core update filter present',
        'minor_update_filter'=>'Minor core update filter present',
        'development_update_filter'=>'Development core update filter present',
        'automatic_update_filter'=>'Automatic updater policy filter present',
        'upgrade_directory_present'=>'Upgrade directory present',
        'core_update_policy'=>'Configured core automatic update policy',
        'maintenance_age_seconds'=>'Maintenance file modification age',
        'core_update_lock_present'=>'Core updater lock timestamp present',
        'core_update_lock_age_seconds'=>'Core updater lock age',
        'auto_update_lock_present'=>'Automatic updater lock timestamp present',
        'auto_update_lock_age_seconds'=>'Automatic updater lock age',
        'home_url_valid'=>'Public URL has valid HTTP(S) structure',
        'site_url_valid'=>'Installation URL has valid HTTP(S) structure',
        'permalinks_enabled'=>'Non-default permalink structure configured',
        'search_indexing_enabled'=>'Search visibility enabled by setting',
        'front_page_static'=>'Static front page configured',
        'same_url_host'=>'Public and installation URL host match',
        'same_url_scheme'=>'Public and installation URL protocol match',
        'rewrite_rule_count'=>'Stored rewrite rules',
        'front_page_assigned'=>'Front page assigned',
        'front_page_valid'=>'Assigned front page observed',
        'posts_page_assigned'=>'Posts page assigned',
        'posts_page_valid'=>'Assigned posts page observed',
        'upload_configuration_available'=>'Native upload configuration available',
        'registered_image_sizes'=>'Registered intermediate image sizes',
        'comment_moderation'=>'Default comment moderation enabled',
        'comment_registration'=>'Comment registration required',
        'recovery_mode_active'=>'Recovery mode active in this request',
        'fatal_handler_disabled'=>'Native fatal-error handler disabled',
        'registered_roles'=>'Registered roles',
        'privileged_roles_sampled'=>'Sampled roles with selected elevated capabilities',
        'roles_sampled'=>'Roles examined',
        'roles_sample_complete'=>'Role sample complete within limits',
        'administrator_count'=>'Users with administrator role (aggregate)',
        'super_administrator_count'=>'Network super administrators (aggregate)',
        'multisite_enabled'=>'Multisite enabled',
        'network_admin_access'=>'Network management capability',
        'subdomain_install'=>'Subdomain network configuration',
        'sunrise_configured'=>'Sunrise constant enabled',
        'network_site_count'=>'Reported active network site count',
        'network_registration_enabled'=>'Network registration enabled',
        'network_upload_quota_mib'=>'Configured network upload quota (MiB)',
        'network_upload_quota_disabled'=>'Network upload quota check disabled',
        'expected_files'=>'Expected core files',
        'verified_files'=>'Expected files processed',
        'missing_files'=>'Missing expected core files',
        'unexpected_files'=>'Unexpected inventory entries',
        'excluded_files'=>'Manifest entries outside core scope',
        'inventory_entries'=>'Inventory entries visited',
        'inventory_unverified'=>'Unverifiable inventory observations',
        'inventory_complete'=>'Core inventory completed within limits',
        'scanned_bytes'=>'Bytes read from expected files',
        'providers_responded'=>'Providers returning parsed data',
        'providers_complete'=>'Providers with complete fresh responses',
        'advisory_omitted'=>'Advisory records omitted by retention limits',
        'known_exploited'=>'Records linked to CISA KEV',
        'vulnerability_count'=>'Applicable advisory records',
        'critical_vulnerabilities'=>'Critical CVSS advisories',
        'high_vulnerabilities'=>'High CVSS advisories',
        'medium_vulnerabilities'=>'Medium CVSS advisories',
        'low_vulnerabilities'=>'Low CVSS advisories',
        'unscored_vulnerabilities'=>'Advisories without explicit CVSS score',
        'advisory_malformed'=>'Malformed advisory records',
        'advisory_not_applicable'=>'Non-applicable range records',
        'advisory_data_fresh'=>'Recent provider response / source timestamp',
        'advisory_updated_at'=>'Provider data timestamp (UTC)',
        'fresh_version_response'=>'Fresh official version response available',
        'available_core_updates'=>'Newer core upgrade offers',
        'rest_url_available'=>'REST API URL functionality','site_health_available'=>'Site Health access',
        'fresh_update_metadata'=>'Recent update information','metadata_age_seconds'=>'Age of update information',
        'both_urls_https'=>'Both WordPress URLs use HTTPS','admin_request_ssl'=>'Administration request uses HTTPS',
        'wp_debug'=>'WordPress debugging','debug_display'=>'Debug display setting','debug_log'=>'Debug logging setting','production'=>'Production environment',
        'php_limit_bytes'=>'Effective PHP memory limit','wp_limit_bytes'=>'WordPress memory limit','wp_admin_limit_bytes'=>'WordPress administration memory limit',
        'page_triggered_cron_disabled'=>'Page-triggered scheduling disabled','alternate_cron'=>'Alternative scheduling enabled',
        'core_root_writable'=>'WordPress root writable','content_writable'=>'Content directory writable','plugins_writable'=>'Plugin directory writable','admin_writable'=>'Administration directory writable','includes_writable'=>'Core includes writable','file_modifications_allowed'=>'WordPress file modifications permitted',
        'advanced_cache_present'=>'Advanced cache drop-in present','object_cache_present'=>'Object cache drop-in present','database_dropin_present'=>'Database drop-in present','maintenance_dropin_present'=>'Maintenance drop-in present','fatal_error_handler_present'=>'Fatal error handler present','sunrise_present'=>'Multisite sunrise drop-in present','wp_cache_enabled'=>'WordPress cache setting enabled','external_object_cache_active'=>'External object cache active',
        'sample_files'=>'Core files sampled','matched'=>'Files matching checksums','mismatched'=>'Files with different checksums','unverified'=>'Files not verified',
        'mariadb_reported'=>'MariaDB identification','round_trip_ms'=>'Simple database query round-trip','successful'=>'Query completed successfully',
        'expected_tables'=>'Expected site core tables','visible_tables'=>'Visible site core tables','not_visible_tables'=>'Core tables not visible in metadata','tables_with_size'=>'Tables with size estimates','estimated_data_index_bytes'=>'Estimated data and index size','non_innodb_tables'=>'Tables using other storage engines','unknown_engines'=>'Tables with unknown storage engines','collation_variants'=>'Different collations','non_utf8mb4_tables'=>'Tables not using utf8mb4','unknown_collations'=>'Tables with unknown collations',
        'sampled_rows'=>'Rows sampled','sample_limit'=>'Maximum sample rows','limit_reached'=>'Sample limit reached','payload_bytes'=>'Sampled option payload','largest_option_bytes'=>'Largest sampled option','autoload_rows'=>'Autoloaded options in sample','autoload_bytes'=>'Sampled autoload payload','largest_autoload_bytes'=>'Largest sampled autoloaded option','timeout_markers'=>'Transient timeout markers','expired_markers'=>'Expired timeout markers','external_object_cache'=>'External object cache active','revisions'=>'Revision rows in sample',
        'php_version_id'=>'PHP version','reference_date'=>'Reference reviewed','security_end'=>'Upstream PHP security support ends','community_end'=>'Community maintenance ends',
        'php_memory_bytes'=>'Effective PHP memory limit','wp_memory_bytes'=>'WordPress memory limit','wp_max_memory_bytes'=>'WordPress administration memory limit','upload_bytes'=>'Maximum upload size','post_bytes'=>'PHP POST limit','execution_seconds'=>'PHP execution time limit','input_variables'=>'Maximum input variables',
        'native_check'=>'Native WordPress check','active_network_test'=>'Network test requested','native_status'=>'Native Site Health result','http_timeout_seconds'=>'Requested HTTP timeout','http_requests'=>'HTTP requests observed','request_intercepted'=>'HTTP response intercepted','request_blocked'=>'Out-of-scope request blocked',
    );
    private const EXTENSIONS = array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip');
    private const HELP = array(
        'stable_release'=>'Pre-release or customized version strings cannot be matched reliably to a stable checksum or advisory endpoint.',
        'config_above_root'=>'WordPress may legitimately load its configuration file from the parent directory.',
        'htaccess_present'=>'Apache may use this file; Nginx or another routing setup may not.',
        'survey_complete'=>'Bounded standard root files and core directory traversal only; no atomic filesystem snapshot or malware guarantee.',
        'survey_changes'=>'Changes from the last complete comparable survey; partial coverage may omit changes. No first-scan change count is fabricated.',
        'survey_hash_unverified'=>'Unreadable, oversized, changed or budget-limited regular files remain unverified.',
        'world_writable_paths'=>'Other-write mode on observed paths. Effective security depends on host permissions and access controls.',
        'config_world_readable'=>'Mode-bit metadata only. It is not proof that other hosting accounts or HTTP clients can access the file.',
        'auth_constants_present'=>'Count only. WordPress may use runtime-generated values when constants are absent; values and hashes are never retained.',
        'auth_duplicate_constants'=>'Count of repeated nonempty values, calculated locally without retaining any secret or hash.',
        'xmlrpc_filter_present'=>'Presence of a filter callback does not establish whether XML-RPC functionality is enabled.',
        'rest_auth_filter_present'=>'Filter presence is not evidence that unauthenticated access is blocked or allowed.',
        'scheduled_events'=>'Bounded native cron inventory; no event was executed.',
        'same_hook_time_events'=>'Multiple events for the same hook and timestamp may have different arguments and can be legitimate.',
        'missing_admin_callbacks'=>'A callback can be registered only in a cron context. This is not evidence of an orphaned event.',
        'cron_sample_complete'=>'False means counts are partial and must not be interpreted as totals.',
        'core_update_policy'=>'Observed constant only; native defaults, filters and hosting policy may override it.',
        'maintenance_age_seconds'=>'Age of the file modification timestamp, not proof of an active or failed update.',
        'same_url_host'=>'Different hosts can be valid with domain mapping or custom routing.',
        'search_indexing_enabled'=>'WordPress visibility preference, not proof that search engines index this site.',
        'rewrite_rule_count'=>'Stored rules only; rules are not flushed or tested against public URLs.',
        'administrator_count'=>'Aggregate role query; direct capabilities and custom administrator-equivalent roles are not fully enumerated.',
        'network_site_count'=>'Native reported count; it may be cached.',
        'verified_files'=>'Processed files include matching, modified, missing and unverified outcomes.',
        'unexpected_files'=>'Inventory observations, not proof of malicious code. Root custom files may be legitimate.',
        'inventory_complete'=>'Scope is root plus core directories; no plugin/theme or upload traversal. A sliced scan is not an atomic filesystem snapshot.',
        'providers_responded'=>'Parsed responses may be stale or partial. Review the saved provider status.',
        'providers_complete'=>'Complete within the requested source and bounds; this does not guarantee complete security coverage.',
        'advisory_omitted'=>'Any omitted records make the combined result incomplete.',
        'known_exploited'=>'Positive CISA catalog indicators reported by the sources. Absence of an indicator is not proof of no exploitation.',
        'vulnerability_count'=>'Version-level advisory records grouped by shared CVE where possible; not a count of successful exploits.',
        'advisory_data_fresh'=>'For combined results, both sources must return usable responses. NVD timestamps describe response generation, not the freshness of the underlying database.',
        'fresh_version_response'=>'Minimal official version-check request; normal updater compatibility metadata is not fully included.',
        'rest_url_available'=>'WordPress can construct REST API URLs. This is not a connectivity test.',
        'site_health_available'=>'The current account has the WordPress Site Health capability.',
        'both_urls_https'=>'Checks URL configuration, not certificate validity or network reachability.',
        'fresh_update_metadata'=>'Uses recently cached update metadata, not a new update request.',
        'metadata_age_seconds'=>'Age when the diagnostic ran, not the current age.',
        'debug_display'=>'The display setting alone does not establish that errors are visible.',
        'debug_log'=>'The logging setting does not establish where logs are stored.',
        'round_trip_ms'=>'Includes local query overhead, not connection establishment or a workload benchmark.',
        'estimated_data_index_bytes'=>'Metadata estimates only; not total disk usage.',
        'autoload_bytes'=>'Stored bytes in the selected sample, not PHP memory usage.',
        'payload_bytes'=>'Stored bytes in the selected sample, not the entire options table.',
        'expired_markers'=>'A timeout marker does not establish that a corresponding value exists or deletion is safe.',
        'limit_reached'=>'When the cap is reached, the selected rows are not necessarily the complete dataset.',
        'revisions'=>'Includes autosaves; sampled rows, not a global count.',
        'php_memory_bytes'=>'Configured effective limit, not actual memory usage or available server RAM.',
        'wp_memory_bytes'=>'Requested WordPress limit; the host can impose a different effective limit.',
        'wp_max_memory_bytes'=>'Requested administration limit; the host may impose a different limit.',
        'execution_seconds'=>'Zero means PHP does not impose an execution-time limit here.',
        'post_bytes'=>'Zero can disable this limit for some content types; host limits still apply.',
        'security_end'=>'Upstream branch support date; distribution backports and installed patches are not assessed.',
        'community_end'=>'Community maintenance date, not a vendor support contract.',
        'http_timeout_seconds'=>'Requested transport timeout; DNS and third-party hooks can take longer.',
        'request_intercepted'=>'An intercepted HTTP response is not a verified live network result.',
        'native_status'=>'WordPress classification translated into WP Internals terminology.',
    );
    public static function rows(array $finding, bool $metadata = false): array
    {
        $e=json_decode($finding['evidence']??'',true,3);
        if (!is_array($e) || count($e)>16) { return array(); }
        $rows=array();
        $id=$finding['check_id']??'';
        if (isset($e['major'],$e['minor'],$e['patch']) && is_int($e['major']) && is_int($e['minor']) && is_int($e['patch'])) {
            $rows[]=array(__(strpos($id,'core.')===0?'WordPress version':'Database version','wp-internals'),sprintf('%d.%d.%d',$e['major'],$e['minor'],$e['patch']),'',true,'version');
            unset($e['major'],$e['minor'],$e['patch']);
        }
        if (isset($e['wp_major'],$e['wp_minor'],$e['wp_patch']) && is_int($e['wp_major']) && is_int($e['wp_minor']) && is_int($e['wp_patch'])) {
            $rows[]=array(__('WordPress version','wp-internals'),sprintf('%d.%d.%d',$e['wp_major'],$e['wp_minor'],$e['wp_patch']),'',true,'wp_version');
            unset($e['wp_major'],$e['wp_minor'],$e['wp_patch']);
        }
        foreach ($e as $key=>$value) {
            if (!(is_bool($value)||is_int($value)||(is_float($value)&&is_finite($value)))) { continue; }
            $extension=$id==='runtime.extensions' && in_array($key,self::EXTENSIONS,true);
            if (!isset(self::LABELS[$key]) && !$extension) { continue; }
            $label=$extension?$key:__(self::LABELS[$key],'wp-internals');
            $help=$extension?__('Loaded in this PHP request. Some extensions are optional or have alternatives.','wp-internals'):__(self::HELP[$key]??'','wp-internals');
            if (is_bool($value)) {
                if ($extension) { $display=$value?__('Loaded','wp-internals'):__('Not loaded','wp-internals'); }
                elseif (in_array($key,array('rest_url_available','site_health_available'),true)) { $display=$value?__('Available','wp-internals'):__('Unavailable','wp-internals'); }
                elseif ($key==='mariadb_reported') { $display=$value?__('MariaDB reported','wp-internals'):__('MySQL-compatible; vendor unconfirmed','wp-internals'); }
                else { $display=$value?__('Yes','wp-internals'):__('No','wp-internals'); }
            } elseif ($key==='php_version_id' && is_int($value) && $value>=10000) { $display=sprintf('%d.%d.%d',intdiv($value,10000),intdiv($value%10000,100),$value%100); }
            elseif (in_array($key,array('reference_date','security_end','community_end'),true) && is_int($value)) { $display=sprintf('%04d-%02d-%02d',intdiv($value,10000),intdiv($value%10000,100),$value%100); }
            elseif (substr($key,-6)==='_bytes') { $display=$value===-1?__('Unlimited by this setting','wp-internals'):($value===0||$value===0.0?'0 B':size_format($value,1)); }
            elseif (substr($key,-3)==='_ms') { $display=number_format_i18n($value,3).' ms'; }
            elseif (substr($key,-8)==='_seconds') { $display=$key==='execution_seconds' && $value===0?__('No PHP time limit','wp-internals'):number_format_i18n($value,0).' s'; }
            elseif ($key==='environment_code') { $names=array(1=>__('Local','wp-internals'),2=>__('Development','wp-internals'),3=>__('Staging','wp-internals'),4=>__('Production','wp-internals')); $display=$names[$value]??__('Unknown','wp-internals'); }
            elseif ($key==='core_update_policy') { $names=array(0=>__('Native default / other','wp-internals'),1=>__('Disabled','wp-internals'),2=>__('Enabled','wp-internals'),3=>__('Minor only','wp-internals'),4=>__('Development channel','wp-internals')); $display=$names[$value]??__('Unknown','wp-internals'); }
            elseif ($key==='advisory_updated_at') { $display=gmdate('Y-m-d H:i:s',(int)$value).' UTC'; }
            elseif ($key==='revision_limit'&&$value===-1) { $display=__('Unlimited by this setting','wp-internals'); }
            elseif ($key==='native_status') { $names=array(1=>__('Good','wp-internals'),2=>__('Recommended improvement','wp-internals'),3=>__('Critical issue','wp-internals')); $display=$names[$value]??__('Unknown','wp-internals'); }
            else { $display=number_format_i18n($value,is_float($value)?3:0); }
            $available = !($key === 'native_status' && !in_array($value, array(1,2,3), true)) && !(in_array($key,array('rest_url_available','site_health_available'),true) && $value === false);
            $rows[]=array($label,$display,$help,$available,$key);
        }
        if ($id==='core.connectivity') { $rows[]=array(__('Actual connectivity','wp-internals'),__('Not tested by this check','wp-internals'),__('Run the dedicated native REST and loopback checks in the Site Health screen.','wp-internals'),false,'actual_connectivity'); }
        return $metadata ? $rows : array_map(static function ($row) { return array_slice($row,0,3); }, $rows);
    }
}
