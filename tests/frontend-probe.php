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
add_action('send_headers', function () {
    if (isset($GLOBALS['wpi_test_boot_queries'])) {
        header('X-WPI-Boot-Queries: ' . (int) $GLOBALS['wpi_test_boot_queries']);
    }
});
