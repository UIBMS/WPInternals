<?php
// Pure contract and failure-path tests, without a WordPress or database server.
define('ABSPATH', dirname(__DIR__) . '/');
define('DB_NAME', 'wpi_ci');
define('ARRAY_A', 'ARRAY_A');
require dirname(__DIR__) . '/wp-internals/src/Diagnostics/Service.php';
use UIBMS\WPInternals\Diagnostics\Check;
use UIBMS\WPInternals\Diagnostics\Finding;
use UIBMS\WPInternals\Diagnostics\Registry;
use UIBMS\WPInternals\Diagnostics\Runner;
use UIBMS\WPInternals\Diagnostics\RuntimeCheck;
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\Diagnostics\Service;

function check($ok, $message) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}
function rejects(callable $fn, $message) {
    try { $fn(); } catch (InvalidArgumentException $error) { return; }
    check(false, $message);
}
function get_option($key, $default) {
    check($key === Storage::OPTION, 'Only schema option requested');
    return $GLOBALS['schema'];
}
function current_user_can($cap) { return $GLOBALS['authorized'] && $cap === 'manage_options'; }

final class FixtureCheck implements Check
{
    private $id;
    private $available;
    private $fn;
    public function __construct($id, $available, callable $fn) {
        $this->id = $id; $this->available = $available; $this->fn = $fn;
    }
    public function id(): string { return $this->id; }
    public function available(): bool { return $this->available; }
    public function run(): Finding { return ($this->fn)(); }
}

$real = (new RuntimeCheck())->run();
$data = $real->data();
check($data['status'] === 'information' && $data['check_id'] === RuntimeCheck::ID, 'Real informational runtime measurement');
check(json_decode($data['evidence'], true) === array('php_version_id' => PHP_VERSION_ID), 'Exact numeric evidence');
check(Finding::fromRow($data)->data() === $data, 'Evidence roundtrip');
foreach (Finding::STATUSES as $status) {
    check((new Finding('test.status', $status, 'test', 'engine', 'site', 'unknown', array()))->data()['status'] === $status, 'Supported status ' . $status);
}
foreach (array(array('secret' => 'raw token'), array('nested' => array(1)), array('float' => INF), array('bad key' => 1), array(0 => 1), array('nan' => NAN)) as $bad) {
    rejects(static function () use ($bad) { new Finding('test.evidence', 'information', 'test', 'engine', 'site', 'high', $bad); }, 'Invalid evidence rejected');
}
$tooMany = array();
for ($i = 0; $i < 17; $i++) { $tooMany['metric' . $i] = $i; }
rejects(static function () use ($tooMany) { new Finding('test.evidence', 'information', 'test', 'engine', 'site', 'high', $tooMany); }, 'Evidence field cap');
$large = array();
for ($i = 0; $i < 16; $i++) { $large[str_repeat('a', 60) . $i] = PHP_INT_MAX; }
rejects(static function () use ($large) { new Finding('test.evidence', 'information', 'test', 'engine', 'site', 'high', $large); }, 'Evidence byte cap');
rejects(static function () { new Finding('test.id', 'invented', 'test', 'engine', 'site', 'high', array()); }, 'Invalid status');
rejects(static function () { new Finding('test.id', 'healthy', 'test', 'engine', 'site', 'high', array(), '2026-02-31 00:00:00'); }, 'Invalid timestamp');
rejects(static function () use ($data) { Finding::fromRow(array_merge($data, array('evidence' => '{"secret":"never store this"}'))); }, 'Corrupt stored evidence');
$registry = new Registry();
$registry->add(new RuntimeCheck());
rejects(static function () use ($registry) { $registry->add(new RuntimeCheck()); }, 'Duplicate registration rejected');
rejects(static function () use ($registry) { $registry->select(array('unknown.check')); }, 'Unknown selection rejected');
rejects(static function () use ($registry) { $registry->select(array(RuntimeCheck::ID, RuntimeCheck::ID)); }, 'Duplicate selection rejected');
rejects(static function () use ($registry) { $registry->select(array_fill(0, 9, RuntimeCheck::ID)); }, 'Selection cap');
$registry->add(new FixtureCheck('test.restricted', false, static function () { throw new RuntimeException('must not execute'); }));
$registry->add(new FixtureCheck('test.error', true, static function () { throw new RuntimeException('secret error detail'); }));
$registry->add(new FixtureCheck('test.mismatch', true, static function () use ($real) { return $real; }));
$queries = 0;
$executed = 0;
$registry->add(new FixtureCheck('test.budget', true, static function () use (&$queries) {
    $queries += Runner::MAX_QUERIES;
    return new Finding('test.budget', 'information', 'test', 'engine', 'site', 'high', array());
}));
$registry->add(new FixtureCheck('test.after', true, static function () use (&$executed) {
    ++$executed;
    return new Finding('test.after', 'information', 'test', 'engine', 'site', 'high', array());
}));
$r = array_map(static function (Finding $finding) { return $finding->data(); }, Runner::execute(
    $registry, array(RuntimeCheck::ID, 'test.restricted', 'test.error', 'test.mismatch', 'test.budget', 'test.after'),
    static function () use (&$queries) { return $queries; }));
check(array_column($r, 'status') === array('information', 'restricted', 'not_verified', 'not_verified', 'not_verified', 'not_verified'), 'Restricted, failure and budget statuses');
check($r[2]['code'] === 'check_failed' && $r[4]['code'] === 'budget_exhausted' && $r[5]['code'] === 'budget_exhausted' && $executed === 0, 'Failure isolation and budget stop');
check(strpos(json_encode($r), 'secret error detail') === false, 'Exception text not retained');

final class RestrictedDB
{
    public $prefix = 'site_42_';
    public $last_error = '';
    public $num_queries = 0;
    public $suppressed = false;
    public $lock = '0';
    public $fail = false;
    public $calls = array();
    public function suppress_errors($value) { $old = $this->suppressed; $this->suppressed = $value; return $old; }
    public function prepare($sql, ...$args) { return $sql; }
    public function get_var($sql) {
        $this->calls[] = $sql;
        ++$this->num_queries;
        if ($this->fail) { $this->last_error = 'private database error'; return null; }
        $this->last_error = '';
        return strpos($sql, 'GET_LOCK') !== false ? $this->lock : '1';
    }
}
$wpdb = new RestrictedDB();
$schema = false;
$authorized = true;
check(Service::read()['storage'] === 'uninitialized' && $wpdb->calls === array(), 'Uninitialized dashboard does not query diagnostic tables');
check(Service::run() === 'busy' && count($wpdb->calls) === 1 && !$wpdb->suppressed, 'Busy lock: no collection or schema writes');
$wpdb->lock = null;
check(Service::run() === 'restricted' && count($wpdb->calls) === 2, 'Unsupported advisory lock degrades');
$wpdb->fail = true;
check(Service::run() === 'restricted' && !$wpdb->suppressed, 'SQL error suppressed and previous error mode restored');
$wpdb->fail = false;
$wpdb->lock = '1';
$schema = '999';
$before = count($wpdb->calls);
check(Service::read()['storage'] === 'restricted' && count($wpdb->calls) === $before, 'Future schema is not read');
check(Service::run() === 'restricted' && count($wpdb->calls) === $before + 2 && strpos(end($wpdb->calls), 'RELEASE_LOCK') !== false, 'Future schema refused and lock released');
$authorized = false;
$before = count($wpdb->calls);
check(Service::run() === 'restricted' && Service::read()['storage'] === 'restricted' && count($wpdb->calls) === $before, 'Capability denial before SQL');
$authorized = true;
$wpdb->prefix = 'bad prefix;drop';
check(Service::run() === 'restricted' && Service::read()['storage'] === 'restricted' && count($wpdb->calls) === $before, 'Unsafe prefix rejected before SQL');
echo "PASS: diagnostic result/evidence, registry, runtime measurement, isolated failures, budget stop, permission and restricted-storage contracts.\n";
