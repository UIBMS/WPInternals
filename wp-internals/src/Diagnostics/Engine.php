<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Trusted, locally implemented check contract. No remote rules or arbitrary SQL.
 * A check must itself be bounded; the runner checks cooperative budgets between
 * checks, not a hard interruption of PHP or database calls.
 */
interface Check
{
    public function id(): string;
    public function available(): bool;
    public function run(): Finding;
}

final class Finding
{
    const STATUSES = array('healthy', 'information', 'optimization', 'warning', 'critical', 'restricted', 'not_verified');
    const SCOPES = array('site', 'runtime', 'database', 'component', 'page');
    const CONFIDENCE = array('high', 'limited', 'unknown');
    const MAX_EVIDENCE_BYTES = 1024;
    private $data;

    public function __construct(string $id, string $status, string $code, string $source, string $scope, string $confidence, array $evidence, ?string $at = null)
    {
        foreach (array($id, $code, $source) as $identifier) {
            if (!self::validIdentifier($identifier)) {
                throw new \InvalidArgumentException('Invalid diagnostic identifier');
            }
        }
        if (!in_array($status, self::STATUSES, true) || !in_array($scope, self::SCOPES, true)
            || !in_array($confidence, self::CONFIDENCE, true) || count($evidence) > 16) {
            throw new \InvalidArgumentException('Invalid finding metadata');
        }
        // Reviewed checks explicitly select numeric and boolean measurements.
        // Never accept raw strings, URLs, query text, content or nested payloads.
        foreach ($evidence as $key => $value) {
            if (!is_string($key) || !self::validIdentifier($key)
                || !(is_int($value) || is_bool($value) || (is_float($value) && is_finite($value)))) {
                throw new \InvalidArgumentException('Invalid evidence field');
            }
        }
        $encoded = json_encode((object) $evidence, JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($encoded) || strlen($encoded) > self::MAX_EVIDENCE_BYTES) {
            throw new \InvalidArgumentException('Evidence limit exceeded');
        }
        $at = $at ?? gmdate('Y-m-d H:i:s');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $at, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $at) {
            throw new \InvalidArgumentException('Invalid UTC measurement time');
        }
        $this->data = array(
            'check_id' => $id, 'status' => $status, 'code' => $code, 'source' => $source,
            'scope' => $scope, 'confidence' => $confidence, 'evidence' => $encoded,
            'measured_at' => $at,
        );
    }

    public static function validIdentifier(string $value): bool
    {
        return preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/D', $value) === 1;
    }

    public function data(): array
    {
        return $this->data;
    }

    public static function fromRow(array $row): self
    {
        foreach (array('check_id', 'status', 'code', 'source', 'scope', 'confidence', 'evidence', 'measured_at') as $key) {
            if (!isset($row[$key]) || !is_string($row[$key])) {
                throw new \InvalidArgumentException('Invalid stored finding');
            }
        }
        if (strlen($row['evidence']) > self::MAX_EVIDENCE_BYTES) {
            throw new \InvalidArgumentException('Stored evidence limit exceeded');
        }
        $evidence = json_decode($row['evidence'], true, 3);
        if (!is_array($evidence) || json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid stored evidence');
        }
        return new self($row['check_id'], $row['status'], $row['code'], $row['source'],
            $row['scope'], $row['confidence'], $evidence, $row['measured_at']);
    }
}

final class Registry
{
    const MAX_REGISTERED = 64;
    private $checks = array();

    public function add(Check $check): void
    {
        $id = $check->id();
        if (!Finding::validIdentifier($id) || isset($this->checks[$id]) || count($this->checks) >= self::MAX_REGISTERED) {
            throw new \InvalidArgumentException('Invalid, duplicate or excessive check registration');
        }
        $this->checks[$id] = $check;
    }

    public function select(array $ids): array
    {
        if (!$ids || count($ids) > Runner::MAX_CHECKS) {
            throw new \InvalidArgumentException('Invalid check selection size');
        }
        $result = array();
        foreach ($ids as $id) {
            if (!is_string($id) || !isset($this->checks[$id]) || isset($result[$id])) {
                throw new \InvalidArgumentException('Unknown or duplicate check selection');
            }
            $result[$id] = $this->checks[$id];
        }
        return $result;
    }
}

final class Runner
{
    const MAX_CHECKS = 8;
    const MAX_MS = 500;
    const MAX_QUERIES = 20;
    const MAX_MEMORY_BYTES = 1048576;

    // Only the explicit integrity group may use the extended, single-check budget.
    const INTEGRITY_MAX_MS = 4000;
    const INTEGRITY_MAX_MEMORY_BYTES = 8388608;

    public static function execute(Registry $registry, array $ids, callable $queryCount, bool $integrity = false, bool $healthNetwork = false): array
    {
        if ($integrity && $ids !== array('core.integrity')) {
            throw new \InvalidArgumentException('Extended budget is only for the explicit integrity check');
        }
        if ($healthNetwork && ($integrity || count($ids) !== 1 || !in_array($ids[0], array('health.rest_availability', 'health.loopback_requests', 'health.dotorg_communication'), true))) {
            throw new \InvalidArgumentException('Extended budget is only for a single explicit native network check');
        }
        $checks = $registry->select($ids);
        $extended = $integrity || $healthNetwork;
        $maxMs = $extended ? self::INTEGRITY_MAX_MS : self::MAX_MS;
        $maxMemory = $extended ? self::INTEGRITY_MAX_MEMORY_BYTES : self::MAX_MEMORY_BYTES;
        $started = hrtime(true);
        $queries = (int) $queryCount();
        $memory = memory_get_usage();
        $results = array();
        $overBudget = static function () use ($started, $queries, $memory, $queryCount, $maxMs, $maxMemory): bool {
            return (hrtime(true) - $started) / 1000000 >= $maxMs
                || (int) $queryCount() - $queries >= self::MAX_QUERIES
                || memory_get_usage() - $memory >= $maxMemory;
        };
        foreach ($checks as $id => $check) {
            if ($overBudget()) {
                $results[] = self::unavailable($id, 'not_verified', 'budget_exhausted');
                continue;
            }
            try {
                if (!$check->available()) {
                    $finding = self::unavailable($id, 'restricted', 'prerequisite_unavailable');
                } else {
                    $finding = $check->run();
                    if ($finding->data()['check_id'] !== $id) {
                        throw new \UnexpectedValueException('Check identity mismatch');
                    }
                }
            } catch (\Throwable $error) {
                // Do not store exception messages, traces, SQL or host details.
                $finding = self::unavailable($id, 'not_verified', 'check_failed');
            }
            $results[] = $overBudget() ? self::unavailable($id, 'not_verified', 'budget_exhausted') : $finding;
        }
        return $results;
    }

    private static function unavailable(string $id, string $status, string $code): Finding
    {
        return new Finding($id, $status, $code, 'engine', 'site', 'unknown', array());
    }
}

/** First real measurement: no database, filesystem or network work. */
final class RuntimeCheck implements Check
{
    const ID = 'runtime.php_version';

    public function id(): string { return self::ID; }
    public function available(): bool { return defined('PHP_VERSION_ID'); }
    public function run(): Finding
    {
        return new Finding(self::ID, 'information', 'runtime_version_observed', 'php_runtime',
            'runtime', 'high', array('php_version_id' => PHP_VERSION_ID));
    }
}
