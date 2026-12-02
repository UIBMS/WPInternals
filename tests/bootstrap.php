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
foreach (array('Plugin Name: WP Internals by UIBMS', 'Version: 0.0.1', 'Requires at least: 6.4', 'Requires PHP: 7.4', 'Text Domain: wp-internals') as $header) {
    expect(strpos($source, $header) !== false, 'Header: ' . $header);
}
// Deliberate direct-access guard check in a separate PHP process.
$command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export($plugin, true) . '; echo "guard_failed";');
$output = array();
$code = 0;
exec($command, $output, $code);
expect($code === 0 && implode('', $output) === '', 'Direct access must stop before further execution');

define('ABSPATH', dirname(__DIR__) . '/');
ob_start();
require $plugin;
expect(ob_get_clean() === '', 'No output during normal bootstrap');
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
expect($memoryDelta < 1048576, 'Retained memory including sample array under 1 MiB');
printf("PASS: PHP %s; median isolated include %.4f ms; retained memory %d bytes (includes sample array).\n", PHP_VERSION, $median, $memoryDelta);
