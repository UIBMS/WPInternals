<?php
namespace UIBMS\WPInternals\Admin;
if (!defined('ABSPATH')) { exit; }

/** UX-013: numeric/boolean evidence is unchanged in storage; display is contextual. */
final class EvidenceText
{
    private const LABELS = array(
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
            elseif ($key==='native_status') { $names=array(1=>__('Good','wp-internals'),2=>__('Recommended improvement','wp-internals'),3=>__('Critical issue','wp-internals')); $display=$names[$value]??__('Unknown','wp-internals'); }
            else { $display=number_format_i18n($value,is_float($value)?3:0); }
            $available = !($key === 'native_status' && !in_array($value, array(1,2,3), true)) && !(in_array($key,array('rest_url_available','site_health_available'),true) && $value === false);
            $rows[]=array($label,$display,$help,$available,$key);
        }
        if ($id==='core.connectivity') { $rows[]=array(__('Actual connectivity','wp-internals'),__('Not tested by this check','wp-internals'),__('Run the dedicated native REST and loopback checks in the Site Health screen.','wp-internals'),false,'actual_connectivity'); }
        return $metadata ? $rows : array_map(static function ($row) { return array_slice($row,0,3); }, $rows);
    }
}
