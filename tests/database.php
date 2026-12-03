<?php
define('ABSPATH', dirname(__DIR__) . '/');
define('ARRAY_A', 'ARRAY_A');
require dirname(__DIR__) . '/wp-internals/src/Diagnostics/Engine.php';
require dirname(__DIR__) . '/wp-internals/src/Diagnostics/Database.php';
use UIBMS\WPInternals\Diagnostics\DatabaseCheck;
use UIBMS\WPInternals\Diagnostics\Registry;
use UIBMS\WPInternals\Diagnostics\Runner;
function expect_db($ok, $message) {
    if (!$ok) { fwrite(STDERR, 'FAIL DIA-04: ' . $message . PHP_EOL); exit(1); }
}
function wp_autoload_values_to_autoload() { return $GLOBALS['autoload_values']; }
function wp_using_ext_object_cache() { return true; }
final class DBFixture
{
    public $prefix = 'site_42_';
    public $posts = 'site_42_posts';
    public $comments = 'site_42_comments';
    public $links = 'site_42_links';
    public $options = 'site_42_options';
    public $postmeta = 'site_42_postmeta';
    public $terms = 'site_42_terms';
    public $term_taxonomy = 'site_42_term_taxonomy';
    public $term_relationships = 'site_42_term_relationships';
    public $termmeta = 'site_42_termmeta';
    public $commentmeta = 'site_42_commentmeta';
    public $last_error = '';
    public $num_queries = 0;
    public $suppressed = false;
    public $deny = false;
    public $calls = array();
    public $scalar = '5.5.5-10.11.14-MariaDB-private-host';
    public $result = array();
    public function suppress_errors($value) { $old = $this->suppressed; $this->suppressed = $value; return $old; }
    public function prepare($sql, ...$args) {
        $this->calls[] = array('prepare', $sql, $args);
        return $sql;
    }
    private function observe($sql) {
        expect_db($this->suppressed, 'SQL errors suppressed');
        expect_db(strpos($sql, 'SELECT ') === 0, 'Read-only SQL');
        $this->calls[] = array('read', $sql);
        ++$this->num_queries;
        $this->last_error = $this->deny ? 'PRIVATE SECRET raw query' : '';
    }
    public function get_var($sql) { $this->observe($sql); return $this->scalar; }
    public function get_results($sql, $mode) { $this->observe($sql); return $this->result; }
}
function measure(DBFixture $db, string $id): array {
    $out = (new DatabaseCheck($db, $id))->run()->data();
    expect_db(!$db->suppressed, 'Previous error mode restored');
    expect_db(strpos(json_encode($out), 'PRIVATE') === false && strpos(json_encode($out), 'private-host') === false
        && strpos(json_encode($out), 'site_42_') === false, 'No raw database details');
    $out['metrics'] = json_decode($out['evidence'], true);
    return $out;
}
$db = new DBFixture();
$autoload_values = array('yes', 'on', 'auto-on', 'auto');
$r = measure($db, 'database.version');
expect_db($r['metrics'] === array('major'=>10,'minor'=>11,'patch'=>14,'mariadb_reported'=>true), 'MariaDB compatibility prefix handled');
$db->scalar = '8.4.4-commercial';
expect_db(measure($db,'database.version')['metrics']['mariadb_reported'] === false, 'MySQL-compatible version observed');
$db->scalar = 'not-a-version';
expect_db(measure($db,'database.version')['status'] === 'not_verified', 'Unknown version not fabricated');
$db->scalar = '1';
$r = measure($db,'database.connection');
expect_db($r['metrics']['successful'] && $r['metrics']['round_trip_ms'] >= 0, 'Connection round trip observed');
$db->result = array(array('TABLE_NAME'=>$db->posts,'ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci','DATA_LENGTH'=>'1024','INDEX_LENGTH'=>'512'));
$r = measure($db,'database.tables');
expect_db($r['status'] === 'not_verified' && $r['metrics']['visible_tables'] === 1 && $r['metrics']['not_visible_tables'] === 9
    && $r['metrics']['estimated_data_index_bytes'] == 1536, 'Invisible tables and partial size distinguished');
$prepared = $db->calls[count($db->calls)-2];
expect_db(count($prepared[2][0]) === 10 && in_array($db->options,$prepared[2][0],true)
    && strpos($prepared[1], 'TABLE_SCHEMA = DATABASE()') !== false && strpos($prepared[1], 'TABLE_NAME IN') !== false, 'Exact site-scoped metadata');
$db->result[0]['TABLE_NAME'] = 'another_tenant_posts';
expect_db(measure($db,'database.tables')['status'] === 'not_verified', 'Unexpected metadata refused');
$db->result = array(array('sampled_rows'=>'256','payload_bytes'=>'5000','largest_option_bytes'=>'2000',
    'autoload_rows'=>'12','autoload_bytes'=>'4000','largest_autoload_bytes'=>'2000'));
$r = measure($db,'database.options');
expect_db($r['metrics']['limit_reached'] && $r['metrics']['autoload_rows'] === 12 && $r['metrics']['autoload_bytes'] == 4000, 'Bounded payload aggregate');
$sql = end($db->calls)[1];
expect_db(strpos($sql,'FORCE INDEX (PRIMARY) ORDER BY option_id DESC LIMIT 256') !== false
    && strpos($sql,'OCTET_LENGTH(option_value)') !== false, 'Indexed bounded length sample');
$autoload_values = array('unexpected');
$before = $db->num_queries;
expect_db(measure($db,'database.options')['status'] === 'not_verified' && $db->num_queries === $before, 'Unknown autoload policy rejected before SQL');
$autoload_values = array('yes');
$db->result = array(array('sampled_rows'=>'256','markers'=>'3','expired'=>'2'));
$r = measure($db,'database.transients');
expect_db($r['status'] === 'optimization' && $r['metrics']['expired_markers'] === 2 && $r['metrics']['external_object_cache'], 'Expired database markers only');
$db->result = array(array('sampled_rows'=>'12','revisions'=>'2'));
$r = measure($db,'database.revisions');
expect_db(!$r['metrics']['limit_reached'] && $r['metrics']['revisions'] === 2, 'Recent revision sample');
$db->result = array(array('sampled_rows'=>'257','revisions'=>'2'));
expect_db(measure($db,'database.revisions')['status'] === 'not_verified', 'Over-limit sample rejected');
$db->deny = true;
expect_db(measure($db,'database.tables')['status'] === 'restricted', 'Restricted metadata without raw errors');
$db->deny = false;
$db->prefix = 'bad prefix;drop';
$before = $db->num_queries;
expect_db(measure($db,'database.options')['status'] === 'restricted' && $db->num_queries === $before, 'Unsafe prefix rejected without SQL');
$db->prefix = 'site_42_';
$db->options = 'other_options';
expect_db(measure($db,'database.options')['status'] === 'restricted' && $db->num_queries === $before, 'Cross-site mapped table rejected');
$db->options = 'site_42_options';
$db->result = array();
$registry = new Registry();
foreach (DatabaseCheck::IDS as $id) { $registry->add(new DatabaseCheck($db,$id)); }
$before = $db->num_queries;
$r = Runner::execute($registry, DatabaseCheck::IDS, static function () use ($db) { return $db->num_queries; });
expect_db(count($r) === 6 && $db->num_queries - $before === 6, 'Six fixed checks, at most six SQL reads');
echo "PASS: DIA-04 database scope, version/latency, bounded measurements, restrictions, privacy and budgets.\n";
