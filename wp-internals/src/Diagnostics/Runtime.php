<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }

/** Bundled dated upstream reference; never fetch or execute remote rules. */
final class Lifecycle
{
    const REVIEWED = '2026-12-03';
    const REVIEWED_NUMBER = 20261203;
    const VALID_DAYS = 180;
    // Inclusive UTC support-end dates: active, security. Legacy branch dates are
    // authoritative PHP EOL dates, not a claim about a distribution's backports.
    const PHP_DATES = array(
        '7.4' => array(20221128, 20221128), '8.0' => array(20231126, 20231126),
        '8.1' => array(20251231, 20251231), '8.2' => array(20241231, 20261231),
        '8.3' => array(20251231, 20271231), '8.4' => array(20261231, 20281231),
        '8.5' => array(20271231, 20291231), '8.6' => array(20281231, 20301231),
    );
    const MARIADB_END = array('10.5'=>20250624, '10.6'=>20260706, '10.11'=>20280216,
        '11.4'=>20290529, '11.8'=>20280604, '12.3'=>20290612);

    public static function fresh(\DateTimeImmutable $day): bool
    {
        $utc = $day->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        $review = new \DateTimeImmutable(self::REVIEWED, new \DateTimeZone('UTC'));
        return $utc >= self::REVIEWED && $utc <= $review->modify('+' . self::VALID_DAYS . ' days')->format('Y-m-d');
    }

    public static function php(int $version, \DateTimeImmutable $day): array
    {
        $branch = intdiv($version, 10000) . '.' . intdiv($version % 10000, 100);
        $data = array('php_version_id'=>$version, 'reference_date'=>self::REVIEWED_NUMBER);
        if (!self::fresh($day)) { return array('not_verified','runtime_reference_stale',$data); }
        if (!isset(self::PHP_DATES[$branch])) { return array('not_verified','runtime_lifecycle_unknown',$data); }
        list($active, $end) = self::PHP_DATES[$branch];
        $today = (int) $day->setTimezone(new \DateTimeZone('UTC'))->format('Ymd');
        $data['security_end'] = $end;
        if ($today > $end) { return array('warning','runtime_php_eol',$data); }
        $near = (int) $day->setTimezone(new \DateTimeZone('UTC'))->modify('+90 days')->format('Ymd');
        if ($near >= $end) { return array('warning','runtime_php_near_eol',$data); }
        return array('information',$today > $active ? 'runtime_php_security_only' : 'runtime_php_active',$data);
    }

    public static function database(array $data, \DateTimeImmutable $day): array
    {
        $data['reference_date'] = self::REVIEWED_NUMBER;
        if (!self::fresh($day)) { return array('not_verified','runtime_reference_stale',$data); }
        $major = $data['major']; $minor = $data['minor'];
        $branch = $major . '.' . $minor;
        if ($data['mariadb_reported']) {
            if (isset(self::MARIADB_END[$branch])) {
                $data['community_end'] = self::MARIADB_END[$branch];
                $today = (int) $day->setTimezone(new \DateTimeZone('UTC'))->format('Ymd');
                return $today > $data['community_end'] ? array('warning','runtime_mariadb_eol',$data) : array('information','runtime_mariadb_maintained',$data);
            }
            // Other release series and distribution/vendor contracts are unknown.
            return array('not_verified','runtime_database_lifecycle_unknown',$data);
        }
        // DatabaseCheck identifies only a MySQL-compatible server, not Oracle MySQL.
        // A numeric baseline comparison is not an authoritative vendor EOL verdict.
        return array('information',($major < 8 || ($major === 8 && $minor < 4)) ? 'runtime_database_below_baseline' : 'runtime_database_vendor_unknown',$data);
    }
}

final class RuntimeDiagnostics implements Check
{
    const IDS = array('runtime.lifecycle','runtime.extensions','runtime.memory','runtime.request_limits','runtime.wordpress','runtime.database_advisor');
    const EXTENSIONS = array('curl','dom','exif','fileinfo','gd','imagick','intl','json','mbstring','mysqli','openssl','sodium','xml','zip');
    private $id;
    private $db;
    public function __construct(string $id, $db = null)
    {
        if (!in_array($id,self::IDS,true)) { throw new \InvalidArgumentException('Unknown runtime check'); }
        $this->id=$id; $this->db=$db;
    }
    public function id(): string { return $this->id; }
    public function available(): bool
    {
        if ($this->id === 'runtime.extensions') { return function_exists('extension_loaded'); }
        if (in_array($this->id,array('runtime.memory','runtime.request_limits'),true)) { return function_exists('ini_get'); }
        if ($this->id === 'runtime.wordpress') { return function_exists('get_bloginfo'); }
        return $this->id !== 'runtime.database_advisor' || is_object($this->db);
    }
    private function result(string $status,string $code,array $data,string $confidence='high'): Finding
    { return new Finding($this->id,$status,$code,'php_runtime','runtime',$confidence,$data); }

    /** Strict parser for effective byte-limit values. -1 is unlimited only when allowed. */
    public static function bytes($value,bool $unlimited=false): ?int
    {
        if (!is_string($value) && !is_int($value)) { return null; }
        $value=trim((string)$value);
        if ($unlimited && $value==='-1') { return -1; }
        if (!preg_match('/\A([0-9]{1,15})([KMG]?)\z/iD',$value,$p)) { return null; }
        $factor=array(''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824)[strtoupper($p[2])];
        $n=(float)$p[1];
        if ($n > intdiv(PHP_INT_MAX,$factor)) { return null; }
        return (int)$p[1]*$factor;
    }
    private static function seconds($value): ?int
    {
        if (!is_string($value) && !is_int($value)) { return null; }
        $value=trim((string)$value);
        return preg_match('/\A[0-9]{1,9}\z/D',$value) ? (int)$value : null;
    }
    private static function add(array &$data,string $key,?int $value): void
    { if ($value!==null) { $data[$key]=$value; } }

    public function run(): Finding
    {
        $day=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        switch ($this->id) {
            case 'runtime.lifecycle':
                list($status,$code,$data)=Lifecycle::php(PHP_VERSION_ID,$day);
                return $this->result($status,$code,$data,'limited');
            case 'runtime.extensions':
                $data=array();
                foreach (self::EXTENSIONS as $extension) { $data[$extension]=extension_loaded($extension); }
                return $this->result('information','runtime_extensions_observed',$data);
            case 'runtime.memory':
                $data=array();
                self::add($data,'php_memory_bytes',self::bytes(ini_get('memory_limit'),true));
                if (defined('WP_MEMORY_LIMIT')) { self::add($data,'wp_memory_bytes',self::bytes(WP_MEMORY_LIMIT,true)); }
                if (defined('WP_MAX_MEMORY_LIMIT')) { self::add($data,'wp_max_memory_bytes',self::bytes(WP_MAX_MEMORY_LIMIT,true)); }
                return $this->result(isset($data['php_memory_bytes'])?'information':'not_verified',isset($data['php_memory_bytes'])?'runtime_memory_observed':'runtime_limit_unknown',$data);
            case 'runtime.request_limits':
                $data=array();
                self::add($data,'upload_bytes',self::bytes(ini_get('upload_max_filesize')));
                self::add($data,'post_bytes',self::bytes(ini_get('post_max_size')));
                self::add($data,'execution_seconds',self::seconds(ini_get('max_execution_time')));
                self::add($data,'input_variables',self::seconds(ini_get('max_input_vars')));
                return $this->result(count($data)===4?'information':'not_verified',count($data)===4?'runtime_request_limits_observed':'runtime_limit_unknown',$data);
            case 'runtime.wordpress':
                $v=get_bloginfo('version');
                if (!is_string($v) || !preg_match('/\A(\d{1,3})\.(\d{1,3})(?:\.(\d{1,3}))?\z/D',$v,$p)) {
                    return $this->result('not_verified','runtime_wordpress_unknown',array(),'unknown');
                }
                $data=array('wp_major'=>(int)$p[1],'wp_minor'=>(int)$p[2],'wp_patch'=>(int)($p[3]??0),'php_version_id'=>PHP_VERSION_ID,'reference_date'=>Lifecycle::REVIEWED_NUMBER);
                if (!Lifecycle::fresh($day)) { return $this->result('not_verified','runtime_reference_stale',$data,'limited'); }
                return $this->result(PHP_VERSION_ID<80300?'optimization':'information',PHP_VERSION_ID<80300?'runtime_wordpress_php_baseline':'runtime_wordpress_versions',$data,'limited');
            case 'runtime.database_advisor':
                require_once __DIR__.'/Database.php';
                $finding=(new DatabaseCheck($this->db,'database.version'))->run()->data();
                if ($finding['code']!=='database_version_observed') { return $this->result($finding['status'],'runtime_database_unknown',array(),'unknown'); }
                $data=json_decode($finding['evidence'],true);
                list($status,$code,$data)=Lifecycle::database($data,$day);
                return $this->result($status,$code,$data,'limited');
        }
        throw new \LogicException('Unreachable runtime check');
    }
}
