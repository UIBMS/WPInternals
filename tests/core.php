<?php
// Deterministic isolated checks; no live WordPress.org request.
$root = sys_get_temp_dir() . '/wpi-core-' . bin2hex(random_bytes(8));
mkdir($root);
mkdir($root . '/wp-includes');
mkdir($root . '/wp-admin');
mkdir($root . '/wp-content');
mkdir($root . '/wp-content/plugins');
define('ABSPATH', $root . '/');
define('WP_CONTENT_DIR', $root . '/wp-content');
define('WP_PLUGIN_DIR', $root . '/wp-content/plugins');
define('WPINC', 'wp-includes');
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', true);
define('WP_DEBUG_LOG', '/private/example.log');
define('DISABLE_WP_CRON', true);
define('WP_MEMORY_LIMIT', '64M');
define('WP_MAX_MEMORY_LIMIT', '256M');
require dirname(__DIR__) . '/wp-internals/src/Diagnostics/Engine.php';
require dirname(__DIR__) . '/wp-internals/src/Diagnostics/Core.php';
use UIBMS\WPInternals\Diagnostics\CoreCheck;
use UIBMS\WPInternals\Diagnostics\CoreIntegrityCheck;
use UIBMS\WPInternals\Diagnostics\Registry;
use UIBMS\WPInternals\Diagnostics\Runner;
function expect_core($ok, $message) {
    if (!$ok) { fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL); exit(1); }
}
function get_bloginfo($key) { return '6.4.3'; }
function is_multisite() { return false; }
function get_locale() { return 'en_US'; }
function get_site_transient($key) { expect_core($key === 'update_core', 'Only core update cache'); return $GLOBALS['cached']; }
function wp_is_using_https() { return $GLOBALS['https']; }
function is_ssl() { return false; }
function wp_get_environment_type() { return $GLOBALS['environment']; }
function wp_convert_hr_to_bytes($v) {
    $mult = array('k' => 1024, 'm' => 1048576, 'g' => 1073741824);
    return (int) $v * ($mult[strtolower(substr($v, -1))] ?? 1);
}
function wp_is_file_mod_allowed($context) { return false; }
function wp_using_ext_object_cache() { return false; }
function rest_url() { throw new RuntimeException('Connectivity check must not resolve or call REST URLs'); }
function current_user_can($cap) { return $cap === 'view_site_health_checks'; }
function wp_safe_remote_get($url, $args) {
    ++$GLOBALS['http_calls'];
    expect_core($url === 'https://api.wordpress.org/core/checksums/1.0/?version=6.4.3&locale=en_US', 'Fixed version/locale endpoint');
    expect_core($args['timeout'] === 3 && $args['redirection'] === 0 && $args['sslverify'] === true
        && $args['limit_response_size'] === CoreIntegrityCheck::MAX_RESPONSE && $args['cookies'] === array()
        && $args['user-agent'] === 'WP Internals/0.0.5', 'Bounded HTTPS request arguments');
    return $GLOBALS['response'];
}
function is_wp_error($v) { return $v === false; }
function wp_remote_retrieve_response_code($v) { return $v['code']; }
function wp_remote_retrieve_body($v) { return $v['body']; }
function observation($id) { return (new CoreCheck($id))->run()->data(); }
$http_calls = 0;
$https = false;
$environment = 'production';
$cached = false;
expect_core(observation('core.version')['status'] === 'not_verified', 'No cached update record is not verified');
$cached = (object) array('last_checked' => time() - 86401, 'version_checked' => '6.4.3',
    'updates' => array((object) array('response' => 'upgrade')));
expect_core(observation('core.version')['status'] === 'not_verified', 'Stale update record is not verified');
$cached->last_checked = time();
$cached->version_checked = '6.4.2';
expect_core(observation('core.version')['status'] === 'not_verified', 'Wrong-version cache is not verified');
$cached->version_checked = '6.4.3';
expect_core(observation('core.version')['code'] === 'core_update_reported', 'Cached upgrade correctly reported');
$cached->updates[0]->response = 'latest';
expect_core(observation('core.version')['code'] === 'core_no_update_reported', 'Cached latest reported with limitation');
expect_core(observation('core.https')['status'] === 'warning', 'HTTP configuration warning');
$https = true;
expect_core(observation('core.https')['code'] === 'core_https_configured', 'HTTPS configuration fact');
$debug = observation('core.debug');
expect_core($debug['status'] === 'warning' && strpos($debug['evidence'], '/private') === false, 'Production debug exposure; no path retained');
$environment = 'development';
expect_core(observation('core.debug')['status'] === 'information', 'Development debug context');
expect_core(json_decode(observation('core.memory')['evidence'], true)['wp_limit_bytes'] === 67108864, 'Native limit conversion');
expect_core(observation('core.cron')['code'] === 'core_cron_external_required', 'External scheduling caveat');
expect_core(json_decode(observation('core.filesystem')['evidence'], true)['file_modifications_allowed'] === false, 'File modification policy');
file_put_contents(WP_CONTENT_DIR . '/object-cache.php', '<?php // fixture only');
$dropins = json_decode(observation('core.dropins')['evidence'], true);
expect_core($dropins['object_cache_present'] && !$dropins['external_object_cache_active'], 'Presence is distinct from active cache');
expect_core(observation('core.connectivity')['status'] === 'not_verified', 'REST and loopback are not guessed');
$registry = new Registry();
foreach (CoreCheck::IDS as $id) { $registry->add(new CoreCheck($id)); }
$local = Runner::execute($registry, CoreCheck::IDS, static function () { return 0; });
expect_core(count($local) === 8 && $http_calls === 0, 'Eight local findings without HTTP');
try {
    Runner::execute($registry, CoreCheck::IDS, static function () { return 0; }, true);
    expect_core(false, 'Extended budget rejected for local group');
} catch (InvalidArgumentException $expected) {}
$manifest = array();
foreach (CoreIntegrityCheck::FILES as $file) {
    file_put_contents(ABSPATH . $file, 'fixture:' . $file);
    $manifest[$file] = md5_file(ABSPATH . $file);
}
$check = new CoreIntegrityCheck();
$response = false;
expect_core($check->run()->data()['status'] === 'not_verified', 'Network failure is not verified');
$response = array('code' => 200, 'body' => '{"checksums":null}');
expect_core($check->run()->data()['status'] === 'not_verified', 'Malformed manifest rejected');
$response['body'] = str_repeat('x', CoreIntegrityCheck::MAX_RESPONSE);
expect_core($check->run()->data()['status'] === 'not_verified', 'Response bound enforced');
$response['body'] = json_encode(array('checksums' => $manifest));
$matched = $check->run()->data();
expect_core($matched['code'] === 'core_integrity_sample_matched' && json_decode($matched['evidence'], true)['matched'] === 6, 'Six matching files');
$file = ABSPATH . CoreIntegrityCheck::FILES[0];
file_put_contents($file, 'changed');
$mismatch = $check->run()->data();
expect_core($mismatch['status'] === 'warning' && json_decode($mismatch['evidence'], true)['mismatched'] === 1, 'Checksum mismatch warning');
file_put_contents($file, str_repeat('a', CoreIntegrityCheck::MAX_FILE + 1));
expect_core($check->run()->data()['code'] === 'core_integrity_sample_incomplete', 'Oversized file unverified');
unlink($file);
expect_core($check->run()->data()['code'] === 'core_integrity_sample_incomplete', 'Missing file unverified');
if (function_exists('symlink')) {
    symlink(ABSPATH . CoreIntegrityCheck::FILES[1], $file);
    expect_core($check->run()->data()['code'] === 'core_integrity_sample_incomplete', 'Symlinked file unverified');
    unlink($file);
}
foreach (CoreIntegrityCheck::FILES as $path) { if (is_file(ABSPATH . $path)) { unlink(ABSPATH . $path); } }
unlink(WP_CONTENT_DIR . '/object-cache.php');
rmdir(WP_PLUGIN_DIR);
rmdir(WP_CONTENT_DIR);
rmdir(ABSPATH . 'wp-admin');
rmdir(ABSPATH . 'wp-includes');
rmdir($root);
echo "PASS: eight local WordPress checks, update freshness, environment semantics, evidence privacy, fixed HTTPS checksum request, malformed/oversized/unavailable/matched/mismatched samples and symlink rejection.\n";
