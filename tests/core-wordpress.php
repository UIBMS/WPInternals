<?php
// Verify actual records created by authenticated HTTP requests in a disposable site.
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') { exit(1); }
require_once WP_PLUGIN_DIR . '/wp-internals/src/Diagnostics/Service.php';
require_once WP_PLUGIN_DIR . '/wp-internals/src/Diagnostics/Core.php';
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\CoreCheck;
use UIBMS\WPInternals\Diagnostics\CoreIntegrityCheck;
function core_expect($ok, $message) { if (!$ok) { WP_CLI::error('DIA-03: ' . $message); } }
wp_set_current_user(get_user_by('login', 'ci_admin')->ID);
$view = Service::read();
core_expect($view['storage'] === 'ready', 'Storage readable');
$latest = array();
foreach ($view['findings'] as $finding) {
    if (!isset($latest[$finding['check_id']])) { $latest[$finding['check_id']] = $finding; }
}
foreach (CoreCheck::IDS as $id) { core_expect(isset($latest[$id]), 'Recorded ' . $id); }
core_expect(isset($latest[CoreIntegrityCheck::ID]), 'Recorded integrity sample');
core_expect($latest['core.https']['code'] === 'core_https_not_configured', 'HTTP fixture configuration recognized');
core_expect($latest['core.cron']['code'] === 'core_cron_external_required', 'Disabled page-triggered cron recognized');
core_expect($latest['core.connectivity']['status'] === 'not_verified', 'No fabricated connectivity result');
core_expect($latest['core.integrity']['code'] === 'core_integrity_sample_matched'
    && json_decode($latest['core.integrity']['evidence'], true)['matched'] === 6, 'Mock manifest compared against real fixture files');
core_expect(Service::run('unknown') === 'restricted', 'Service refuses unknown group');
global $wpdb;
core_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_diagnostics") === 500, 'Retention cap preserved across group runs');
core_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_events") === 1, 'Reserved event preserved');
WP_CLI::success('DIA-03: eight actual core findings, bounded integrity sample using mocked official response, allowlist and retention preserved.');
