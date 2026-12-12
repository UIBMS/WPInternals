<?php
// Disposable integration fixture: seed or assert a real DB diagnosis after authorized HTTP POST.
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') { exit(1); }
require_once WP_PLUGIN_DIR . '/wp-internals/src/Diagnostics/Service.php';
require_once WP_PLUGIN_DIR . '/wp-internals/src/Diagnostics/Database.php';
use UIBMS\WPInternals\Diagnostics\DatabaseCheck;
use UIBMS\WPInternals\Diagnostics\Service;
function db_expect($ok, $message) { if (!$ok) { WP_CLI::error('DIA-04: ' . $message); } }
global $wpdb;
db_expect($wpdb->prefix === 'wpi_ci_', 'Non-default actual prefix');
wp_set_current_user(get_user_by('login', 'ci_admin')->ID);
if (($args[0] ?? '') === 'seed') {
    // All values synthetic; the latest indexed sample must include these rows.
    for ($i = 0; $i < 260; $i++) {
        db_expect(add_option('wpi_ci_sample_' . $i, 'tiny', '', 'no'), 'Seed bounded-sample fixture');
    }
    db_expect(add_option('wpi_ci_private_option_name', str_repeat('S', 4096), '', 'yes'), 'Seed autoload value');
    db_expect(add_option('_transient_timeout_wpi_ci_expired', (string) (time() - 3600), '', 'no'), 'Seed expired marker');
    db_expect(add_option('_transient_wpi_ci_expired', 'wpi_ci_private_transient_value', '', 'no'), 'Seed expired value');
    db_expect(add_option('_transient_timeout_wpi_ci_future', (string) (time() + 3600), '', 'no'), 'Seed future marker');
    db_expect(add_option('_transient_timeout_wpi_ci_malformed', 'not-an-epoch', '', 'no'), 'Seed invalid marker');
    $parent = wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'WPI fixture'), true);
    db_expect(!is_wp_error($parent) && $parent > 0, 'Seed parent');
    $revision = wp_insert_post(array('post_type'=>'revision','post_status'=>'inherit','post_parent'=>$parent,'post_title'=>'WPI revision'), true);
    db_expect(!is_wp_error($revision) && $revision > 0 && wp_is_post_revision($revision) === $parent, 'Seed revision');
    WP_CLI::success('DIA-04: seeded private synthetic options, expired/future/malformed markers and revision.');
    return;
}
$view = Service::read();
db_expect($view['storage'] === 'ready', 'Storage readable');
$latest = array();
foreach ($view['findings'] as $finding) {
    if (!isset($latest[$finding['check_id']])) { $latest[$finding['check_id']] = $finding; }
}
foreach (DatabaseCheck::IDS as $id) {
    db_expect(isset($latest[$id]), 'Recorded ' . $id);
    db_expect(in_array($latest[$id]['status'], array('information','optimization'), true), 'Actual measured result ' . $id . ': ' . $latest[$id]['code']);
    $raw = $latest[$id]['evidence'];
    db_expect(strpos($raw, 'wpi_ci_') === false && strpos($raw, str_repeat('S', 20)) === false, 'No option names or values persisted');
    $latest[$id]['metrics'] = json_decode($raw, true);
}
db_expect($latest['database.version']['metrics']['major'] >= 8, 'Real server version');
db_expect($latest['database.connection']['metrics']['successful'], 'Actual query success');
db_expect($latest['database.tables']['metrics']['visible_tables'] === 10 && $latest['database.tables']['metrics']['not_visible_tables'] === 0, 'All ten actual site core tables visible');
$m = $latest['database.options']['metrics'];
db_expect($m['sampled_rows'] === 256 && $m['limit_reached'] && $m['autoload_bytes'] >= 4096 && $m['largest_option_bytes'] >= 4096, 'Bounded sample with real autoload payload');
$m = $latest['database.transients']['metrics'];
db_expect($m['sampled_rows'] === 256 && $m['expired_markers'] >= 1 && $m['timeout_markers'] >= 3, 'Real database timeout sample');
db_expect($latest['database.revisions']['metrics']['revisions'] >= 1, 'Real revision observed');
// Verify exact markers, values and counts remain unchanged by the diagnostic run.
db_expect($wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",'wpi_ci_private_option_name')) === str_repeat('S', 4096), 'Autoload value preserved');
db_expect($wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",'_transient_wpi_ci_expired')) === 'wpi_ci_private_transient_value', 'Expired value preserved');
db_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'wpi_ci_sample_%'") === 260, 'Seed sample preserved');
db_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_diagnostics") === 500, 'Retention cap preserved');
db_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_events") === 1, 'Reserved event preserved');
// Individual check must perform at most one explicit DB read. Existing runner
// budget covers the group; this also checks the real SQL path under both DB engines.
foreach (DatabaseCheck::IDS as $id) {
    $before = $wpdb->num_queries;
    $result = (new DatabaseCheck($wpdb, $id))->run()->data();
    db_expect($wpdb->num_queries - $before <= 1, 'Query cap: ' . $id);
    db_expect(in_array($result['status'], array('information','optimization'), true), 'Repeat measurement: ' . $id);
}
WP_CLI::success('DIA-04: real authorized measurements, non-default site prefix, bounded query/row samples, privacy, retention and no cleanup.');

require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/DatabasePerformance.php';
$before=$wpdb->num_queries;
$sample=\UIBMS\WPInternals\Diagnostics\DatabasePerformance::collect($wpdb);
db_expect($wpdb->num_queries-$before===3,'POL-05 native observation has exactly three explicit read queries');
db_expect($sample['state']==='observed'&&isset($sample['latency_ms'],$sample['status']['questions'],$sample['status']['threads_connected'],$sample['status']['uptime'],$sample['limits']['max_connections']),'POL-05 native MySQL/MariaDB status and connection observed');
db_expect($sample['status']['questions']>=0&&$sample['limits']['max_connections']>0,'POL-05 numeric aggregate values');
db_expect(!isset($sample['hostname'],$sample['server_id'],$sample['server_uuid'],$sample['version'])&&!isset($sample['limits']['hostname']),'POL-05 no backend identifier returned');
WP_CLI::success('POL-05: native database status on real disposable engine, three read-only queries.');
