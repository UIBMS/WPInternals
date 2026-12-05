<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/Engine.php';

final class Storage
{
    const OPTION = 'uibms_wpi_schema_version';
    const VERSION = 1;
    // Same physical schema. Version 2 marks the first privileged component
    // finding: older binaries do not know its access policy and must fail closed.
    const COMPONENT_ACCESS_VERSION = 2;
    public static function supportedVersion($version): bool
    {return in_array($version,array(self::VERSION,(string)self::VERSION,self::COMPONENT_ACCESS_VERSION,(string)self::COMPONENT_ACCESS_VERSION),true);}
    const MAX_ROWS = 500;
    const RETENTION_DAYS = 30;
    const MAX_PRUNE = 50;
    // Maximum distinct current checks (not the number of global recent rows).
    const READ_LIMIT = 128;
    const HISTORY_LIMIT = 20;
    private $db;
    private $diagnostics;
    private $events;
    private $lock;

    public function __construct($db)
    {
        $prefix = $db->prefix;
        if (!is_string($prefix) || preg_match('/\A[A-Za-z0-9_]+\z/D', $prefix) !== 1
            || strlen($prefix . 'uibms_diagnostics') > 64) {
            throw new \RuntimeException('Unsupported database prefix');
        }
        $this->db = $db;
        $this->diagnostics = $prefix . 'uibms_diagnostics';
        $this->events = $prefix . 'uibms_events';
        $this->lock = 'wpi:' . substr(hash('sha256', DB_NAME . ':' . $prefix), 0, 60);
    }

    private function query(string $sql)
    {
        $result = $this->db->query($sql);
        if ($result === false || $this->db->last_error !== '') {
            throw new \RuntimeException('Storage operation unavailable');
        }
        return $result;
    }

    private function scalar(string $sql)
    {
        $value = $this->db->get_var($sql);
        if ($this->db->last_error !== '') {
            throw new \RuntimeException('Storage read unavailable');
        }
        return $value;
    }

    private function rows(string $sql): array
    {
        $rows = $this->db->get_results($sql, ARRAY_A);
        if (!is_array($rows) || $this->db->last_error !== '') {
            throw new \RuntimeException('Storage read unavailable');
        }
        return $rows;
    }

    private function verifyTable(string $name, array $columns, array $indexes): void
    {
        $status = $this->rows($this->db->prepare('SHOW TABLE STATUS LIKE %s', $this->db->esc_like($name)));
        if (count($status) !== 1 || $status[0]['Name'] !== $name || strcasecmp((string) $status[0]['Engine'], 'InnoDB') !== 0) {
            throw new \RuntimeException('Unsupported storage engine or missing table');
        }
        $actual = $this->rows("SHOW COLUMNS FROM \x60$name\x60");
        if (array_column($actual, 'Field') !== array_keys($columns)) {
            throw new \RuntimeException('Unexpected storage schema');
        }
        foreach ($actual as $column) {
            if (!preg_match($columns[$column['Field']], strtolower($column['Type']))
                || $column['Null'] !== 'NO' || ($column['Field'] === 'id' && $column['Extra'] !== 'auto_increment')) {
                throw new \RuntimeException('Incompatible storage column');
            }
        }
        $actualIndexes = array();
        foreach ($this->rows("SHOW INDEX FROM \x60$name\x60") as $index) {
            $actualIndexes[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
            if ($index['Key_name'] === 'PRIMARY' && (int) $index['Non_unique'] !== 0) {
                throw new \RuntimeException('Invalid primary key');
            }
        }
        foreach ($indexes as $key => $fields) {
            if (!isset($actualIndexes[$key])) {
                throw new \RuntimeException('Missing storage index');
            }
            ksort($actualIndexes[$key]);
            if (array_values($actualIndexes[$key]) !== $fields) {
                throw new \RuntimeException('Incompatible storage index');
            }
        }
    }

    // Version-zero migration is explicit, idempotent and non-destructive.
    // Unknown versions are refused; future migrations need their own tested steps.
    private function ensureSchema(): void
    {
        $version = get_option(self::OPTION, false);
        if ($version !== false && !self::supportedVersion($version)) {
            throw new \RuntimeException('Unsupported storage schema version');
        }
        if ($version === false) {
            $charset = $this->db->get_charset_collate();
            $this->query("CREATE TABLE IF NOT EXISTS \x60$this->diagnostics\x60 (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                run_id char(32) NOT NULL,
                check_id varchar(64) NOT NULL,
                status varchar(20) NOT NULL,
                code varchar(64) NOT NULL,
                source varchar(64) NOT NULL,
                scope varchar(24) NOT NULL,
                confidence varchar(12) NOT NULL,
                evidence varchar(1024) NOT NULL,
                measured_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY measured_at (measured_at,id),
                KEY check_id (check_id,id),
                KEY run_id (run_id,id)
            ) ENGINE=InnoDB $charset");
            // Reserved for DIA-09 audit/recovery design. No events written or pruned.
            $this->query("CREATE TABLE IF NOT EXISTS \x60$this->events\x60 (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                operation_id varchar(64) NOT NULL,
                event_type varchar(64) NOT NULL,
                outcome varchar(20) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY operation_id (operation_id,id)
            ) ENGINE=InnoDB $charset");
        }
        $big = '/\Abigint(?:\(20\))? unsigned\z/D';
        $this->verifyTable($this->diagnostics, array(
            'id' => $big, 'run_id' => '/\Achar\(32\)\z/D', 'check_id' => '/\Avarchar\(64\)\z/D',
            'status' => '/\Avarchar\(20\)\z/D', 'code' => '/\Avarchar\(64\)\z/D', 'source' => '/\Avarchar\(64\)\z/D',
            'scope' => '/\Avarchar\(24\)\z/D', 'confidence' => '/\Avarchar\(12\)\z/D',
            'evidence' => '/\Avarchar\(1024\)\z/D', 'measured_at' => '/\Adatetime\z/D',
        ), array('PRIMARY' => array('id'), 'measured_at' => array('measured_at', 'id'),
            'check_id' => array('check_id', 'id'), 'run_id' => array('run_id', 'id')));
        $this->verifyTable($this->events, array(
            'id' => $big, 'operation_id' => '/\Avarchar\(64\)\z/D', 'event_type' => '/\Avarchar\(64\)\z/D',
            'outcome' => '/\Avarchar\(20\)\z/D', 'created_at' => '/\Adatetime\z/D',
        ), array('PRIMARY' => array('id'), 'operation_id' => array('operation_id', 'id')));
        if ($version === false) {
            // No diagnostic history in wp_options and no autoloaded schema option.
            add_option(self::OPTION, self::VERSION, '', 'no');
            if (!in_array(get_option(self::OPTION, false), array(self::VERSION, (string) self::VERSION), true)) {
                throw new \RuntimeException('Could not record storage schema version');
            }
        }
    }

    private function cutoff(): string
    {
        return gmdate('Y-m-d H:i:s', time() - self::RETENTION_DAYS * 86400);
    }

    public function recent(): array
    {
        $previous = $this->db->suppress_errors(true);
        try {
            $version = get_option(self::OPTION, false);
            if ($version === false) {
                return array('storage' => 'uninitialized', 'findings' => array());
            }
            if (!self::supportedVersion($version)) {
                return array('storage' => 'restricted', 'findings' => array());
            }
            // Timestamp first, then insertion order for same-second measurements.
            // No age filter on current results: old evidence remains visible and dated.
            $table = "\x60$this->diagnostics\x60";
            $rows = $this->rows($this->db->prepare(
                "SELECT d.check_id,d.status,d.code,d.source,d.scope,d.confidence,d.evidence,d.measured_at
                 FROM $table d WHERE NOT EXISTS (SELECT 1 FROM $table newer
                 WHERE newer.check_id=d.check_id AND (newer.measured_at>d.measured_at
                 OR (newer.measured_at=d.measured_at AND newer.id>d.id)))
                 ORDER BY d.measured_at DESC,d.id DESC LIMIT %d", self::READ_LIMIT + 1));
            if (count($rows) > self::READ_LIMIT) {
                return array('storage' => 'restricted', 'findings' => array());
            }
            $findings = array();
            $invalid = false;
            foreach ($rows as $row) {
                try {
                    $findings[] = Finding::fromRow($row)->data();
                } catch (\Throwable $error) {
                    $invalid = true;
                }
            }
            return array('storage' => $invalid ? 'restricted' : 'ready', 'findings' => $findings);
        } catch (\Throwable $error) {
            return array('storage' => 'restricted', 'findings' => array());
        } finally {
            $this->db->suppress_errors($previous);
        }
    }

    /** Exact canonical identity for a selected authorized component report. */
    public function componentLatest(string $id): ?array
    {
        require_once __DIR__.'/ComponentAccess.php';
        if(!ComponentAccess::allowed($id))return null;
        $previous=$this->db->suppress_errors(true);
        try{
            if(!self::supportedVersion(get_option(self::OPTION,false)))return null;
            $rows=$this->rows($this->db->prepare("SELECT run_id,check_id,status,code,source,scope,confidence,evidence,measured_at FROM \x60$this->diagnostics\x60 WHERE check_id=%s ORDER BY measured_at DESC,id DESC LIMIT 1",$id));
            if(!$rows||!preg_match('/\\A[a-f0-9]{32}\\z/D',$rows[0]['run_id'])||!ComponentAccess::allowed($id))return null;
            return array('run'=>$rows[0]['run_id'],'finding'=>Finding::fromRow($rows[0])->data());
        }catch(\Throwable $error){return null;}finally{$this->db->suppress_errors($previous);}
    }

    /** Read a bounded history for one validated identifier; never prunes or initializes on GET. */
    public function history(string $id): array
    {
        if (!Finding::validIdentifier($id)) { return array(); }
        $previous=$this->db->suppress_errors(true);
        try {
            if (!self::supportedVersion(get_option(self::OPTION,false))) { return array(); }
            $rows=$this->rows($this->db->prepare(
                "SELECT check_id,status,code,source,scope,confidence,evidence,measured_at
                 FROM \x60$this->diagnostics\x60 WHERE check_id=%s ORDER BY measured_at DESC,id DESC LIMIT %d",$id,self::HISTORY_LIMIT));
            $out=array();
            foreach ($rows as $row) { $out[]=Finding::fromRow($row)->data(); }
            // Preserve visibility of the last usable observation even after many unsuccessful attempts.
            $usable=$this->rows($this->db->prepare("SELECT check_id,status,code,source,scope,confidence,evidence,measured_at
                FROM \x60$this->diagnostics\x60 WHERE check_id=%s AND status NOT IN ('restricted','not_verified') ORDER BY measured_at DESC,id DESC LIMIT 1",$id));
            if ($usable) {
                $saved=Finding::fromRow($usable[0])->data();
                if (!in_array($saved,$out,true)) { if (count($out)>=self::HISTORY_LIMIT) array_pop($out); $out[]=$saved; }
            }
            return $out;
        } catch (\Throwable $error) { return array(); }
        finally { $this->db->suppress_errors($previous); }
    }

    /** Never prune the last attempt or the last usable observation for a check.
     * Select a bounded set under the existing advisory lock, then delete only
     * those IDs in the same transaction. An unavailable retry cannot erase
     * the previous usable evidence. */
    private function pruneHistory(int $limit,bool $expired): void
    {
        $table="\x60$this->diagnostics\x60";
        $later="(n.measured_at>d.measured_at OR (n.measured_at=d.measured_at AND n.id>d.id))";
        $where="EXISTS (SELECT 1 FROM $table n WHERE n.check_id=d.check_id AND $later)
          AND (d.status IN ('restricted','not_verified') OR EXISTS
          (SELECT 1 FROM $table n WHERE n.check_id=d.check_id AND $later
          AND n.status NOT IN ('restricted','not_verified')))";
        $args=array();
        if ($expired) { $where.=" AND d.measured_at < %s"; $args[]=$this->cutoff(); }
        $args[]=$limit;
        $rows=$this->rows($this->db->prepare("SELECT d.id FROM $table d WHERE $where ORDER BY d.id ASC LIMIT %d",$args));
        if (!$rows) { return; }
        $ids=array();
        foreach ($rows as $row) {
            $id=(string) $row['id'];
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)) { throw new \RuntimeException('Invalid history identifier'); }
            $ids[]=$id;
        }
        $args=array_merge($ids,array($this->lock));
        $sql="DELETE FROM $table WHERE id IN (".implode(',',array_fill(0,count($ids),'%s')).") AND IS_USED_LOCK(%s)=CONNECTION_ID()";
        if ($this->query($this->db->prepare($sql,$args)) !== count($ids)) { throw new \RuntimeException('History cleanup unavailable'); }
    }

    /**
     * Nonblocking per-site advisory lock. If unsupported or unavailable, do not
     * initialize, execute or write. All writers must use this boundary.
     */
    public function record(callable $collect,string $historyProducer='',?callable $afterCommit=null,?callable $authorized=null): string
    {
        $previous = $this->db->suppress_errors(true);
        $locked = false;
        $transaction = false;
        $historySite=$historyProducer!==''&&function_exists('get_current_blog_id')?(int)get_current_blog_id():0;
        $historyPrefix=$this->db->prefix;
        try {
            $lock = $this->scalar($this->db->prepare('SELECT GET_LOCK(%s,0)', $this->lock));
            if ((string) $lock !== '1') {
                return (string) $lock === '0' ? 'busy' : 'restricted';
            }
            $locked = true;
            if ($authorized!==null&&!$authorized()) return 'restricted';
            $this->ensureSchema();
            $results = $collect();
            if (!is_array($results) || !$results || count($results) > Runner::MAX_CHECKS) {
                throw new \RuntimeException('Invalid result batch');
            }
            if ($authorized!==null&&!$authorized()) return 'restricted';
            // Protect all new privileged component IDs even during a downgrade.
            // No table definition changes and no existing rows are rewritten.
            // This marker is committed before the first component finding.
            $component=false;
            foreach($results as $finding){
                if(!$finding instanceof Finding)throw new \RuntimeException('Invalid finding');
                if(strpos($finding->data()['check_id'],'components.')===0)$component=true;
            }
            if($component){
                if($historyProducer!=='components'||$authorized===null||!$authorized())return 'restricted';
                if(!in_array(get_option(self::OPTION,false),array(2,'2'),true)){
                    update_option(self::OPTION,self::COMPONENT_ACCESS_VERSION,false);
                    if(!in_array(get_option(self::OPTION,false),array(2,'2'),true))return 'restricted';
                }
                if(!$authorized()||(string)$this->scalar($this->db->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',$this->lock))!=='1')return 'restricted';
            }
            $runId = bin2hex(random_bytes(16));
            $this->query('START TRANSACTION');
            $transaction = true;
            // Small, indexed, bounded cleanup. Never touches audit/recovery events.
            $this->pruneHistory(self::MAX_PRUNE,true);
            $offset = self::MAX_ROWS - count($results);
            $sentinel = $this->db->prepare("SELECT id FROM \x60$this->diagnostics\x60 ORDER BY id DESC LIMIT 1 OFFSET %d", $offset);
            if ($this->scalar($sentinel) !== null) {
                $this->pruneHistory(count($results),false);
                if ($this->scalar($sentinel) !== null) {
                    // Unexpected oversized/corrupt storage: refuse growth, not an unbounded repair.
                    throw new \RuntimeException('Storage capacity unavailable');
                }
            }
            foreach ($results as $finding) {
                if (!$finding instanceof Finding) {
                    throw new \RuntimeException('Invalid finding');
                }
                if ($authorized!==null&&!$authorized()) throw new \RuntimeException('Authorization changed');
                $data = array_merge(array($runId), array_values($finding->data()), array($this->lock));
                // Guard the write in SQL too: wpdb may reconnect and retry a query.
                $sql = $this->db->prepare(
                    "INSERT INTO \x60$this->diagnostics\x60 (run_id,check_id,status,code,source,scope,confidence,evidence,measured_at)
                     SELECT %s,%s,%s,%s,%s,%s,%s,%s,%s WHERE IS_USED_LOCK(%s) = CONNECTION_ID()", $data);
                if ($this->query($sql) !== 1) {
                    throw new \RuntimeException('Finding write unavailable');
                }
            }
            // Detect a lost advisory lock (e.g. database connection replacement).
            if ((string) $this->scalar($this->db->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $this->lock)) !== '1') {
                throw new \RuntimeException('Storage lock lost');
            }
            if ($authorized!==null&&!$authorized()) throw new \RuntimeException('Authorization changed');
            $this->query('COMMIT');
            $transaction = false;
            $stored = $this->scalar($this->db->prepare(
                "SELECT COUNT(*) FROM \x60$this->diagnostics\x60 WHERE run_id = %s", $runId));
            if ((int)$stored !== count($results)) return 'restricted';
            // Primary commit confirmed. Optional companion capture must never
            // turn a successful original write into a failed scan.
            if ($afterCommit!==null) {
                try { if ($authorized===null||$authorized()) $afterCommit($runId,$results); }
                catch (\Throwable $detailError) { /* Primary commit remains authoritative. */ }
            }
            if ($historySite>0 && ($authorized===null||$authorized())) {
                try {
                    require_once dirname(__DIR__).'/History/Service.php';
                    \UIBMS\WPInternals\History\Service::manual($this->db,$historyPrefix,$historySite,$runId,$historyProducer,$results);
                } catch (\Throwable $historyError) { /* Primary data is retained. */ }
            }
            return 'saved';
        } catch (\Throwable $error) {
            return 'restricted';
        } finally {
            try {
                if ($transaction) {
                    $this->db->query('ROLLBACK');
                }
            } finally {
                try {
                    if ($locked) {
                        $this->db->get_var($this->db->prepare('SELECT RELEASE_LOCK(%s)', $this->lock));
                    }
                } finally {
                    $this->db->suppress_errors($previous);
                }
            }
        }
    }
}
