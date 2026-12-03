<?php
// Run only by wp-cli in the explicitly disposable installed fixture.
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || getenv('WPI_DISPOSABLE_TEST_SITE') !== 'yes') {
    exit(1);
}
require_once WP_PLUGIN_DIR . '/wp-internals/src/Diagnostics/Service.php';
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\Diagnostics\Service;
use UIBMS\WPInternals\Diagnostics\RuntimeCheck;
use UIBMS\WPInternals\Diagnostics\Finding;
function wpi_expect($ok, $message) {
    if (!$ok) { WP_CLI::error('DIA-02: ' . $message); }
}
global $wpdb;
wp_set_current_user(get_user_by('login', 'ci_admin')->ID);
$d = $wpdb->prefix . 'uibms_diagnostics';
$e = $wpdb->prefix . 'uibms_events';
wpi_expect($wpdb->prefix === 'wpi_ci_', 'Non-default prefix used');
wpi_expect((string) get_option(Storage::OPTION, false) === '1', 'Explicit run initialized version 1');
$autoload = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM $wpdb->options WHERE option_name = %s", Storage::OPTION));
wpi_expect(in_array($autoload, array('no', 'off', 'auto-off'), true), 'Schema option is not autoloaded');
$count = static function () use ($wpdb, $d) { return (int) $wpdb->get_var("SELECT COUNT(*) FROM \x60$d\x60"); };
wpi_expect($count() === 1, 'Only one authorized HTTP run recorded; invalid requests did not write');
$view = Service::read();
wpi_expect($view['storage'] === 'ready' && count($view['findings']) === 1, 'Read recorded result');
$one = $view['findings'][0];
wpi_expect($one['check_id'] === RuntimeCheck::ID && $one['status'] === 'information'
    && json_decode($one['evidence'], true) === array('php_version_id' => PHP_VERSION_ID), 'Actual PHP measurement stored');
wpi_expect($count() === 1, 'Dashboard reads do not write');
$old = array_merge(array('run_id' => str_repeat('a', 32)), (new Finding(RuntimeCheck::ID, 'information', 'runtime_version_observed',
    'php_runtime', 'runtime', 'high', array('php_version_id' => PHP_VERSION_ID), '2000-01-01 00:00:00'))->data());
wpi_expect($wpdb->insert($d, $old) === 1, 'Seed expired finding');
wpi_expect(count(Service::read()['findings']) === 1 && $count() === 2, 'Expired row hidden; read did not prune');
wpi_expect($wpdb->insert($e, array('operation_id' => 'test-reserved', 'event_type' => 'fixture', 'outcome' => 'test', 'created_at' => '2000-01-01 00:00:00')) === 1, 'Seed reserved event');
wpi_expect(Service::run() === 'saved' && $count() === 2, 'Idempotent schema and expired-row cleanup');
wpi_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM \x60$d\x60 WHERE measured_at = '2000-01-01 00:00:00'") === 0, 'Expired row physically pruned');
wpi_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM \x60$e\x60") === 1, 'Retention does not touch events');
$seed = array_merge(array('run_id' => str_repeat('b', 32)), (new RuntimeCheck())->run()->data());
$fields = implode(',', array_keys($seed));
for ($n = $count(); $n < Storage::MAX_ROWS; ) {
    $take = min($n, Storage::MAX_ROWS - $n);
    $inserted = $wpdb->query("INSERT INTO \x60$d\x60 ($fields) SELECT $fields FROM \x60$d\x60 ORDER BY id LIMIT " . (int) $take);
    wpi_expect($inserted === $take, 'Bounded fixture seed');
    $n += $take;
}
wpi_expect($count() === Storage::MAX_ROWS, 'Seeded exact cap');
$oldest = $wpdb->get_var("SELECT MIN(id) FROM \x60$d\x60");
wpi_expect(Service::run() === 'saved' && $count() === Storage::MAX_ROWS, 'Cap enforced on next run');
wpi_expect((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM \x60$d\x60 WHERE id = %s", $oldest)) === 0, 'Oldest finding removed at capacity');
wpi_expect(count(Service::read()['findings']) === 1, 'Latest per check; repeated runs do not crowd out distinct checks');
wpi_expect($wpdb->insert($d, $seed) === 1 && $count() === Storage::MAX_ROWS + 1, 'Simulate externally oversized storage');
wpi_expect(Service::run() === 'restricted' && $count() === Storage::MAX_ROWS + 1, 'Oversized storage rejects append and rolls back cleanup');
wpi_expect($wpdb->query("DELETE FROM \x60$d\x60 ORDER BY id DESC LIMIT 1") === 1, 'Restore capped fixture');
$lock = 'wpi:' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 60);
$other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$other->suppress_errors(true);
wpi_expect((string) $other->get_var($other->prepare('SELECT GET_LOCK(%s,0)', $lock)) === '1', 'Second connection acquired lock');
try {
    wpi_expect(Service::run() === 'busy' && $count() === Storage::MAX_ROWS, 'Concurrent run does not write');
} finally {
    $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    $other->close();
}
update_option(Storage::OPTION, 999, false);
wpi_expect(Service::read()['storage'] === 'restricted' && Service::run() === 'restricted' && $count() === Storage::MAX_ROWS, 'Future schema is never overwritten');
update_option(Storage::OPTION, 1, false);
$reader = get_user_by('login', 'wpi_ci_reader');
wp_set_current_user($reader->ID);
wpi_expect(Service::run() === 'restricted' && Service::read()['storage'] === 'restricted' && $count() === Storage::MAX_ROWS, 'Subscriber storage access denied');
wp_set_current_user(get_user_by('login', 'ci_admin')->ID);
wpi_expect(Service::run() === 'saved' && $count() === Storage::MAX_ROWS, 'Lock released after restricted paths and valid run');
wpi_expect((int) $wpdb->get_var("SELECT COUNT(*) FROM \x60$e\x60") === 1, 'Event untouched after all tests');
$distinct = array_merge(array('run_id'=>str_repeat('c',32)),(new Finding('core.persistence_fixture','information','fixture_observed','wordpress','site','high',array('observed'=>true),'2000-01-02 00:00:00'))->data());
wpi_expect($wpdb->query("DELETE FROM \x60$d\x60 ORDER BY id ASC LIMIT 1")===1,'Make room in disposable fixture');
wpi_expect($wpdb->insert($d,$distinct)===1,'Seed old latest of distinct check');
for ($i=0;$i<12;++$i) { wpi_expect(Service::run()==='saved','Repeated independent run'); }
$rows=array_column(Service::read()['findings'],null,'check_id');
wpi_expect(isset($rows['core.persistence_fixture']) && $rows['core.persistence_fixture']['measured_at']==='2000-01-02 00:00:00','Distinct old latest remains visible after expiry and capacity pruning');
wpi_expect(count((new Storage($wpdb))->history('core.persistence_fixture'))===1,'Protected evidence remains queryable');
wpi_expect($wpdb->query("DELETE FROM \x60$d\x60 WHERE check_id='core.persistence_fixture'")===1,'Remove disposable test-only finding');
wpi_expect(Service::run()==='saved','Restore exact capped fixture');
WP_CLI::success('DIA-02 storage: custom prefix, schema, non-autoload, real evidence, retention, cap, rollback, concurrency, permissions and event preservation.');
