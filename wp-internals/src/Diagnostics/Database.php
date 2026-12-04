<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

final class DatabaseUnavailable extends \RuntimeException {}

/** Explicit, site-scoped measurements. No full-table count, repair or arbitrary SQL. */
final class DatabaseCheck implements Check
{
    const IDS = array('database.version', 'database.connection', 'database.tables',
        'database.options', 'database.transients', 'database.revisions');
    const SAMPLE_ROWS = 256;
    private const TABLES = array('posts', 'comments', 'links', 'options', 'postmeta',
        'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'commentmeta');
    private $db;
    private $id;
    private $tables = array();

    public function __construct($db, string $id)
    {
        if (!in_array($id, self::IDS, true)) {
            throw new \InvalidArgumentException('Unknown database check');
        }
        $this->db = $db;
        $this->id = $id;
        $prefix = $db->prefix ?? null;
        if (!is_string($prefix) || preg_match('/\A[A-Za-z0-9_]+\z/D', $prefix) !== 1) {
            return;
        }
        // Verify actual WordPress site-table mappings. Never inspect network/user or
        // other tenants' tables, wildcard prefixes, custom tables or arbitrary identifiers.
        foreach (self::TABLES as $suffix) {
            $name = $db->$suffix ?? null;
            if ($name !== $prefix . $suffix || strlen($name) > 64) {
                $this->tables = array();
                return;
            }
            $this->tables[$suffix] = $name;
        }
    }

    public function id(): string { return $this->id; }
    public function available(): bool { return count($this->tables) === count(self::TABLES); }

    private function finding(string $status, string $code, array $evidence = array(), string $confidence = 'limited'): Finding
    {
        return new Finding($this->id, $status, $code, 'wordpress_database', 'database', $confidence, $evidence);
    }

    private function rows(string $sql): array
    {
        $rows = $this->db->get_results($sql, ARRAY_A);
        if (!is_array($rows) || $this->db->last_error !== '') {
            throw new DatabaseUnavailable('Database read unavailable');
        }
        return $rows;
    }

    private function scalar(string $sql)
    {
        $value = $this->db->get_var($sql);
        if ($this->db->last_error !== '') {
            throw new DatabaseUnavailable('Database read unavailable');
        }
        return $value;
    }

    private function identifier(string $suffix): string
    {
        return chr(96) . $this->tables[$suffix] . chr(96);
    }

    private static function number($value): float
    {
        // SQL returns integer aggregates as strings. Avoid overflow on 32-bit PHP;
        // very large byte estimates may be rounded, never represented as exact disk usage.
        if (!(is_int($value) || is_string($value))
            || preg_match('/\A[0-9]{1,30}\z/D', (string) $value) !== 1) {
            throw new \UnexpectedValueException('Unexpected numeric measurement');
        }
        return (float) $value;
    }

    private static function countValue($value, int $max): int
    {
        $n = self::number($value);
        if ($n > $max) {
            throw new \UnexpectedValueException('Unexpected sample size');
        }
        return (int) $n;
    }

    private function aggregate(string $sql): array
    {
        $rows = $this->rows($sql);
        if (count($rows) !== 1) {
            throw new \UnexpectedValueException('Unexpected aggregate result');
        }
        return $rows[0];
    }

    public function run(): Finding
    {
        if (!$this->available()) {
            return $this->finding('restricted', 'database_read_restricted', array(), 'unknown');
        }
        $previous = $this->db->suppress_errors(true);
        try {
            switch ($this->id) {
                case 'database.version': return $this->version();
                case 'database.connection': return $this->connection();
                case 'database.tables': return $this->metadata();
                case 'database.options': return $this->options();
                case 'database.transients': return $this->transients();
                case 'database.revisions': return $this->revisions();
            }
            throw new \LogicException('Unreachable database check');
        } catch (DatabaseUnavailable $error) {
            return $this->finding('restricted', 'database_read_restricted', array(), 'unknown');
        } catch (\UnexpectedValueException $error) {
            return $this->finding('not_verified', 'database_measurement_unknown', array(), 'unknown');
        } finally {
            $this->db->suppress_errors($previous);
        }
    }

    private function version(): Finding
    {
        $value = $this->scalar('SELECT VERSION()');
        if (!is_string($value) || strlen($value) > 200) {
            return $this->finding('not_verified', 'database_measurement_unknown', array(), 'unknown');
        }
        $maria = stripos($value, 'MariaDB') !== false;
        if ($maria && strpos($value, '5.5.5-') === 0) {
            $value = substr($value, 6);
        }
        if (!preg_match('/\A(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?:[-+.]|$)/D', $value, $parts)) {
            return $this->finding('not_verified', 'database_measurement_unknown', array(), 'unknown');
        }
        return $this->finding('information', 'database_version_observed', array(
            'major' => (int) $parts[1], 'minor' => (int) $parts[2],
            'patch' => (int) $parts[3], 'mariadb_reported' => $maria,
        ), 'high');
    }

    private function connection(): Finding
    {
        $start = hrtime(true);
        $reply = $this->scalar('SELECT 1');
        $elapsed = round((hrtime(true) - $start) / 1000000, 3);
        if ((string) $reply !== '1') {
            return $this->finding('not_verified', 'database_measurement_unknown', array(), 'unknown');
        }
        return $this->finding('information', 'database_connection_observed',
            array('round_trip_ms' => $elapsed, 'successful' => true), 'high');
    }

    private function metadata(): Finding
    {
        $names = array_values($this->tables);
        $sql = 'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, DATA_LENGTH, INDEX_LENGTH
            FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_TYPE = \'BASE TABLE\' AND TABLE_NAME IN ('
            . implode(',', array_fill(0, count($names), '%s')) . ') LIMIT 10';
        $rows = $this->rows($this->db->prepare($sql, $names));
        $seen = array();
        $collations = array();
        $bytes = 0.0;
        $knownSizes = 0;
        $nonInnoDB = 0;
        $unknownEngines = 0;
        $nonUtf8mb4 = 0;
        $unknownCollations = 0;
        foreach ($rows as $row) {
            $name = $row['TABLE_NAME'] ?? null;
            if (!is_string($name) || !in_array($name, $names, true) || isset($seen[$name])) {
                throw new \UnexpectedValueException('Unexpected table metadata');
            }
            $seen[$name] = true;
            if (isset($row['DATA_LENGTH'], $row['INDEX_LENGTH'])) {
                $bytes += self::number($row['DATA_LENGTH']) + self::number($row['INDEX_LENGTH']);
                ++$knownSizes;
            }
            $engine = $row['ENGINE'] ?? null;
            if (!is_string($engine) || $engine === '') {
                ++$unknownEngines;
            } elseif (strcasecmp($engine, 'InnoDB') !== 0) {
                ++$nonInnoDB;
            }
            $collation = $row['TABLE_COLLATION'] ?? null;
            if (!is_string($collation) || $collation === '') {
                ++$unknownCollations;
            } else {
                $collations[strtolower($collation)] = true;
                if (stripos($collation, 'utf8mb4_') !== 0) {
                    ++$nonUtf8mb4;
                }
            }
        }
        $visible = count($seen);
        $complete = $visible === count($names) && $knownSizes === $visible
            && $unknownEngines === 0 && $unknownCollations === 0;
        return $this->finding($complete ? 'information' : 'not_verified',
            $complete ? 'database_tables_observed' : 'database_tables_partial', array(
                'expected_tables' => count($names), 'visible_tables' => $visible,
                'not_visible_tables' => count($names) - $visible, 'tables_with_size' => $knownSizes,
                'estimated_data_index_bytes' => $bytes, 'non_innodb_tables' => $nonInnoDB,
                'unknown_engines' => $unknownEngines, 'collation_variants' => count($collations),
                'non_utf8mb4_tables' => $nonUtf8mb4, 'unknown_collations' => $unknownCollations,
            ));
    }

    private function options(): Finding
    {
        // WP 6.4/6.5 use yes; newer WP exposes its actual autoload selection API.
        $values = function_exists('wp_autoload_values_to_autoload')
            ? wp_autoload_values_to_autoload() : array('yes');
        $allowed = array('yes', 'on', 'auto-on', 'auto');
        if (!is_array($values) || count($values) > count($allowed)) {
            throw new \UnexpectedValueException('Unexpected autoload selection');
        }
        foreach ($values as $value) {
            if (!is_string($value) || !in_array($value, $allowed, true)) {
                throw new \UnexpectedValueException('Unexpected autoload selection');
            }
        }
        $values = array_values(array_unique($values));
        $selectionMask=0;
        foreach ($allowed as $i=>$value) if (in_array($value,$values,true)) $selectionMask |= 1 << $i;
        $table = $this->identifier('options');
        $condition = $values ? 'autoload IN (' . implode(',', array_fill(0, count($values), '%s')) . ')' : '1 = 0';
        $sql = "SELECT COUNT(*) AS sampled_rows, COALESCE(SUM(bytes),0) AS payload_bytes,
            COALESCE(MAX(bytes),0) AS largest_option_bytes,
            COALESCE(SUM(is_autoloaded),0) AS autoload_rows,
            COALESCE(SUM(CASE WHEN is_autoloaded = 1 THEN bytes ELSE 0 END),0) AS autoload_bytes,
            COALESCE(MAX(CASE WHEN is_autoloaded = 1 THEN bytes ELSE 0 END),0) AS largest_autoload_bytes
            FROM (SELECT OCTET_LENGTH(option_value) AS bytes,
                CASE WHEN $condition THEN 1 ELSE 0 END AS is_autoloaded
                FROM $table FORCE INDEX (PRIMARY) ORDER BY option_id DESC LIMIT " . self::SAMPLE_ROWS . ') AS sample';
        $row = $this->aggregate($values ? $this->db->prepare($sql, $values) : $sql);
        $sampled = self::countValue($row['sampled_rows'], self::SAMPLE_ROWS);
        return $this->finding('information', 'database_options_observed', array(
            'sampled_rows' => $sampled, 'sample_limit' => self::SAMPLE_ROWS,
            'limit_reached' => $sampled === self::SAMPLE_ROWS,
            'payload_bytes' => self::number($row['payload_bytes']),
            'largest_option_bytes' => self::number($row['largest_option_bytes']),
            'autoload_rows' => self::countValue($row['autoload_rows'], $sampled),
            'autoload_selection_mask' => $selectionMask,
            'autoload_bytes' => self::number($row['autoload_bytes']),
            'largest_autoload_bytes' => self::number($row['largest_autoload_bytes']),
        ));
    }

    private function transients(): Finding
    {
        // Read only ordinary site-local timeout markers; no site/network transients,
        // values, cache contents or claim that a corresponding value exists.
        $table = $this->identifier('options');
        $prefix = "CAST(LEFT(option_name,19) AS BINARY) = '_transient_timeout_'";
        $sql = "SELECT COUNT(*) AS sampled_rows, COALESCE(SUM(is_marker),0) AS markers,
            COALESCE(SUM(is_expired),0) AS expired
            FROM (SELECT CASE WHEN $prefix THEN 1 ELSE 0 END AS is_marker,
                CASE WHEN $prefix THEN
                    CASE WHEN OCTET_LENGTH(option_value) BETWEEN 1 AND 10 THEN
                        CASE WHEN option_value REGEXP '^[0-9]{1,10}$' THEN
                            CASE WHEN CAST(option_value AS UNSIGNED) > 0
                                AND CAST(option_value AS UNSIGNED) < %d THEN 1 ELSE 0 END
                        ELSE 0 END
                    ELSE 0 END
                ELSE 0 END AS is_expired
                FROM $table FORCE INDEX (PRIMARY) ORDER BY option_id DESC LIMIT " . self::SAMPLE_ROWS . ') AS sample';
        $row = $this->aggregate($this->db->prepare($sql, time()));
        $sampled = self::countValue($row['sampled_rows'], self::SAMPLE_ROWS);
        $markers = self::countValue($row['markers'], $sampled);
        $expired = self::countValue($row['expired'], $markers);
        return $this->finding($expired > 0 ? 'optimization' : 'information', 'database_transients_observed', array(
            'sampled_rows' => $sampled, 'sample_limit' => self::SAMPLE_ROWS,
            'limit_reached' => $sampled === self::SAMPLE_ROWS,
            'timeout_markers' => $markers, 'expired_markers' => $expired,
            'external_object_cache' => function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache(),
        ));
    }

    private function revisions(): Finding
    {
        $table = $this->identifier('posts');
        $sql = "SELECT COUNT(*) AS sampled_rows, COALESCE(SUM(CASE WHEN post_type = 'revision'
            THEN 1 ELSE 0 END),0) AS revisions FROM
            (SELECT post_type FROM $table FORCE INDEX (PRIMARY) ORDER BY ID DESC LIMIT "
            . self::SAMPLE_ROWS . ') AS sample';
        $row = $this->aggregate($sql);
        $sampled = self::countValue($row['sampled_rows'], self::SAMPLE_ROWS);
        return $this->finding('information', 'database_revisions_observed', array(
            'sampled_rows' => $sampled, 'sample_limit' => self::SAMPLE_ROWS,
            'limit_reached' => $sampled === self::SAMPLE_ROWS,
            'revisions' => self::countValue($row['revisions'], $sampled),
        ));
    }
}
