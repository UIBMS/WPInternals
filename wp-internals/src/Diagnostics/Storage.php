<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

final class Storage
{
    const OPTION = 'uibms_wpi_schema_version';
    const VERSION = 1;
    const MAX_ROWS = 500;
    const RETENTION_DAYS = 30;
    const MAX_PRUNE = 50;
    const READ_LIMIT = 10;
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
        if ($version !== false && !in_array($version, array(self::VERSION, (string) self::VERSION), true)) {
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
            if (!in_array($version, array(self::VERSION, (string) self::VERSION), true)) {
                return array('storage' => 'restricted', 'findings' => array());
            }
            $rows = $this->rows($this->db->prepare(
                "SELECT check_id,status,code,source,scope,confidence,evidence,measured_at FROM \x60$this->diagnostics\x60
                 ORDER BY id DESC LIMIT %d", self::READ_LIMIT));
            $findings = array();
            $invalid = false;
            $cutoff = $this->cutoff();
            foreach ($rows as $row) {
                try {
                    $finding = Finding::fromRow($row)->data();
                    if ($finding['measured_at'] >= $cutoff) {
                        $findings[] = $finding;
                    }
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

    /**
     * Nonblocking per-site advisory lock. If unsupported or unavailable, do not
     * initialize, execute or write. All writers must use this boundary.
     */
    public function record(callable $collect): string
    {
        $previous = $this->db->suppress_errors(true);
        $locked = false;
        $transaction = false;
        try {
            $lock = $this->scalar($this->db->prepare('SELECT GET_LOCK(%s,0)', $this->lock));
            if ((string) $lock !== '1') {
                return (string) $lock === '0' ? 'busy' : 'restricted';
            }
            $locked = true;
            $this->ensureSchema();
            $results = $collect();
            if (!is_array($results) || !$results || count($results) > Runner::MAX_CHECKS) {
                throw new \RuntimeException('Invalid result batch');
            }
            $runId = bin2hex(random_bytes(16));
            $this->query('START TRANSACTION');
            $transaction = true;
            // Small, indexed, bounded cleanup. Never touches audit/recovery events.
            $this->query($this->db->prepare(
                "DELETE FROM \x60$this->diagnostics\x60 WHERE measured_at < %s AND IS_USED_LOCK(%s) = CONNECTION_ID() ORDER BY measured_at,id LIMIT %d",
                $this->cutoff(), $this->lock, self::MAX_PRUNE));
            $offset = self::MAX_ROWS - count($results);
            $sentinel = $this->db->prepare("SELECT id FROM \x60$this->diagnostics\x60 ORDER BY id DESC LIMIT 1 OFFSET %d", $offset);
            if ($this->scalar($sentinel) !== null) {
                $this->query($this->db->prepare("DELETE FROM \x60$this->diagnostics\x60 WHERE IS_USED_LOCK(%s) = CONNECTION_ID() ORDER BY id ASC LIMIT %d", $this->lock, count($results)));
                if ($this->scalar($sentinel) !== null) {
                    // Unexpected oversized/corrupt storage: refuse growth, not an unbounded repair.
                    throw new \RuntimeException('Storage capacity unavailable');
                }
            }
            foreach ($results as $finding) {
                if (!$finding instanceof Finding) {
                    throw new \RuntimeException('Invalid finding');
                }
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
            $this->query('COMMIT');
            $transaction = false;
            $stored = $this->scalar($this->db->prepare(
                "SELECT COUNT(*) FROM \x60$this->diagnostics\x60 WHERE run_id = %s", $runId));
            return (int) $stored === count($results) ? 'saved' : 'restricted';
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
