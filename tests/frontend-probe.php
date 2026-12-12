<?php
/**
 * CI-only MU plugin. Never included in the distributable plugin.
 */
if (!defined('ABSPATH')) {
    exit;
}
add_action('muplugins_loaded', function () {
    $GLOBALS['wpi_test_query_start'] = $GLOBALS['wpdb']->num_queries;
}, PHP_INT_MAX);
add_action('plugins_loaded', function () {
    $GLOBALS['wpi_test_boot_queries'] = $GLOBALS['wpdb']->num_queries - $GLOBALS['wpi_test_query_start'];
}, PHP_INT_MIN);
// Attribute WordPress HTTP API calls to this plugin during early request execution.
add_filter('pre_http_request', function ($pre) {
    $prefix = str_replace('\\', '/', WP_PLUGIN_DIR) . '/wp-internals/';
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
        if (isset($frame['file']) && strpos(str_replace('\\', '/', $frame['file']), $prefix) === 0) {
            $GLOBALS['wpi_test_http_calls'] = isset($GLOBALS['wpi_test_http_calls']) ? $GLOBALS['wpi_test_http_calls'] + 1 : 1;
            break;
        }
    }
    return $pre;
}, PHP_INT_MIN);
add_filter('query', function ($sql) {
    if (preg_match('/uibms_diagnostics|uibms_events|uibms_core_reports|uibms_core_advisory|uibms_core_files|uibms_core_runs|uibms_core_security|uibms_core_cron|uibms_core_function|uibms_wpi_schema_version|uibms_wpi_schedule|uibms_wpi_alerts|uibms_wpi_automation|uibms_wpi_history|uibms_wpi_components|uibms_wpi_php_stats|uibms_wpi_php_passive|uibms_wpi_db_maintenance/i', $sql)) {
        $GLOBALS['wpi_test_storage_queries'] = ($GLOBALS['wpi_test_storage_queries'] ?? 0) + 1;
    }
    return $sql;
});
add_action('send_headers', function () {
    if (isset($GLOBALS['wpi_test_boot_queries'])) {
        header('X-WPI-Boot-Queries: ' . (int) $GLOBALS['wpi_test_boot_queries']);
        header('X-WPI-Admin-Loaded: ' . (int) (class_exists('UIBMS\\WPInternals\\Admin\\Menu', false) || class_exists('UIBMS\\WPInternals\\Admin\\Dashboard', false)));
        header('X-WPI-Plugin-HTTP: ' . (int) ($GLOBALS['wpi_test_http_calls'] ?? 0));
        header('X-WPI-Storage-Queries: ' . (int) ($GLOBALS['wpi_test_storage_queries'] ?? 0));
        header('X-WPI-Engine-Loaded: ' . (int) (class_exists('UIBMS\\WPInternals\\Diagnostics\\Service', false) || class_exists('UIBMS\\WPInternals\\Automation\\Scheduler', false) || class_exists('UIBMS\\WPInternals\\History\\Service', false) || class_exists('UIBMS\\WPInternals\\Diagnostics\\Components', false) || class_exists('UIBMS\\WPInternals\\Diagnostics\\DatabaseMaintenance', false) || class_exists('UIBMS\\WPInternals\\Admin\\DatabaseMaintenanceView', false)));
    }
});

/* End-to-end disposable HTTP measurements, after WordPress shutdown hooks. */
if(getenv('WPI_DISPOSABLE_TEST_SITE')==='yes'&&($_SERVER['HTTP_X_WPI_BENCH']??'')==='1'){
    register_shutdown_function(static function(){
        $sample=array('ms'=>(microtime(true)-$_SERVER['REQUEST_TIME_FLOAT'])*1000,
            'peak'=>memory_get_peak_usage(false),'sql'=>(int)($GLOBALS['wpi_test_storage_queries']??0),
            'collector'=>class_exists('UIBMS\\WPInternals\\Monitoring\\PhpStats',false));
        $path=sys_get_temp_dir().'/wpi-pol03-'.hash('sha256',ABSPATH).'.jsonl';
        file_put_contents($path,json_encode($sample)."\n",FILE_APPEND|LOCK_EX);
    });
}
