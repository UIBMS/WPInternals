<?php
// Isolated foundation gate, not a full WordPress performance benchmark.
$plugin = dirname(__DIR__) . '/wp-internals/wp-internals.php';
function expect($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . "\n");
        exit(1);
    }
}
expect(is_file($plugin), 'Plugin entrypoint exists');
$source = file_get_contents($plugin);
foreach (array('Plugin Name: WP Internals by UIBMS', 'Requires at least: 6.4', 'Requires PHP: 7.4', 'Text Domain: wp-internals') as $header) {
    expect(strpos($source, $header) !== false, 'Header: ' . $header);
}
expect(preg_match('/^[ \t]*\*[ \t]*Version:[ \t]*[0-9]+\.[0-9]+\.[0-9]+[ \t]*$/m', $source) === 1, 'Valid semantic version header');
// Deliberate direct-access guard check in a separate PHP process.
$command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export($plugin, true) . '; echo "guard_failed";');
$output = array();
$code = 0;
exec($command, $output, $code);
expect($code === 0 && implode('', $output) === '', 'Direct access must stop before further execution');

// No other WordPress APIs are provided: an unexpected public-request call fails.
function is_admin() { return false; }
define('ABSPATH', dirname(__DIR__) . '/');
$includedBefore = get_included_files();
ob_start();
require $plugin;
expect(ob_get_clean() === '', 'No output during normal bootstrap');
expect(array_diff(get_included_files(), array_merge($includedBefore, array(realpath($plugin)))) === array(), 'Public bootstrap loads no other plugin files');
// Compare repeated warm includes. Time budget is a narrow bootstrap microbenchmark.
$times = array();
$memoryBefore = memory_get_usage();
for ($i = 0; $i < 101; ++$i) {
    $start = hrtime(true);
    require $plugin;
    $times[] = (hrtime(true) - $start) / 1000000;
}
$memoryDelta = max(0, memory_get_usage() - $memoryBefore);
sort($times);
$median = $times[50];
expect($median < 1.0, 'Isolated median include under 1 ms');
expect($memoryDelta < 1048576, 'Retained memory including sample array under 1 MiB (observed '. $memoryDelta .' bytes)');
printf("PASS: PHP %s; median isolated include %.4f ms; retained memory %d bytes (includes sample array).\n", PHP_VERSION, $median, $memoryDelta);

$assets = dirname($plugin) . '/assets/css/';
$vendor = json_decode(file_get_contents($assets . 'uibms-source.json'), true);
expect(is_array($vendor) && $vendor['bytes'] === filesize($assets . 'uibms.scoped.min.css'), 'Pinned CSS size');
expect($vendor['sha256'] === hash_file('sha256', $assets . 'uibms.scoped.min.css'), 'Pinned CSS SHA-256');
expect(is_file($assets . 'UIBMS-LICENSE.txt'), 'Upstream MIT license included');
foreach (array('src/Admin/Menu.php', 'src/Admin/Dashboard.php', 'src/Diagnostics/Engine.php', 'src/Diagnostics/Storage.php', 'src/Diagnostics/Service.php', 'src/Diagnostics/Core.php', 'src/Admin/CoreText.php', 'src/Diagnostics/Database.php', 'src/Admin/DatabaseText.php', 'src/Diagnostics/Runtime.php', 'src/Diagnostics/SiteHealth.php', 'src/Admin/RuntimeText.php', 'src/Admin/EvidenceText.php', 'src/Admin/HealthText.php', 'src/Admin/SiteInformation.php', 'src/Admin/InformationReference.php', 'src/Diagnostics/CoreCronObservation.php', 'src/Diagnostics/CoreCronProbe.php','src/Diagnostics/CoreFunctionTests.php','src/Automation/State.php','src/Automation/Store.php','src/Automation/Grant.php','src/Automation/Collector.php','src/Automation/Notifications.php','src/Automation/Scheduler.php','src/Admin/Settings.php','src/Admin/Automation.php','src/History/Contract.php','src/History/Store.php','src/History/Service.php','src/Admin/History.php','src/Admin/Components.php','src/Admin/ComponentText.php','src/Diagnostics/ComponentAccess.php','src/Diagnostics/ComponentInventory.php','src/Diagnostics/ComponentReport.php','src/Diagnostics/Components.php','src/Diagnostics/LocalFilesystem.php','src/Diagnostics/DatabaseMaintenance.php','src/Admin/DatabaseMaintenanceView.php','src/Admin/DatabaseMaintenanceRoute.php') as $relative) {
    $file = dirname($plugin) . '/' . $relative;
    $output = array();
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export($file, true) . '; echo "guard_failed";'), $output, $code);
    expect($code === 0 && implode('', $output) === '', 'Direct-access guard: ' . $relative);
}
