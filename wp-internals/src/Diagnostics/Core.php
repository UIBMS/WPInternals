<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) {
    exit;
}

/** Fixed, reviewed WordPress checks. Never accept user-supplied paths or URLs. */
require_once __DIR__.'/CoreAccess.php';

final class CoreCheck implements Check
{
    const IDS = array('core.version', 'core.https', 'core.debug', 'core.memory', 'core.cron',
        'core.filesystem', 'core.dropins', 'core.connectivity');
    private $id;

    public function __construct(string $id)
    {
        if (!in_array($id, self::IDS, true)) {
            throw new \InvalidArgumentException('Unknown core check');
        }
        $this->id = $id;
    }
    public function id(): string { return $this->id; }
    public function available(): bool { return true; }

    private function result(string $status, string $code, array $evidence, string $confidence = 'high'): Finding
    {
        return new Finding($this->id, $status, $code, 'wordpress', 'site', $confidence, $evidence);
    }

    private static function flag(string $name): bool
    {
        return defined($name) && (bool) constant($name);
    }

    public function run(): Finding
    {
        if (!CoreAccess::network() && in_array($this->id,CoreAccess::NETWORK_CHECKS,true)) return $this->result('restricted','core_audit_network_restricted',array(),'unknown');
        switch ($this->id) {
            case 'core.version':
                // Read existing core update metadata; never force an update request.
                $version = get_bloginfo('version');
                $evidence = array();
                if (is_string($version) && preg_match('/\A(\d{1,3})\.(\d{1,3})(?:\.(\d{1,3}))?(?:[-+].*)?\z/D', $version, $m)) {
                    $evidence = array('major' => (int) $m[1], 'minor' => (int) $m[2], 'patch' => (int) ($m[3] ?? 0));
                }
                $cached = get_site_transient('update_core');
                $checked = is_object($cached) && isset($cached->last_checked, $cached->version_checked)
                    && is_numeric($cached->last_checked) && $cached->version_checked === $version
                    && (int) $cached->last_checked > 0 && (int) $cached->last_checked <= time()
                    && time() - (int) $cached->last_checked <= 86400;
                $evidence['fresh_update_metadata'] = $checked;
                if (!$checked || !isset($cached->updates) || !is_array($cached->updates)
                    || count($cached->updates) > 32 || !$cached->updates) {
                    return $this->result('not_verified', 'core_updates_unknown', $evidence, 'limited');
                }
                $evidence['metadata_age_seconds'] = time() - (int) $cached->last_checked;
                $known = false;
                foreach ($cached->updates as $update) {
                    if (!is_object($update) || !isset($update->response)) {
                        continue;
                    }
                    if ($update->response === 'upgrade') {
                        return $this->result('warning', 'core_update_reported', $evidence);
                    }
                    if ($update->response === 'latest') {
                        $known = true;
                    }
                }
                return $known
                    ? $this->result('information', 'core_no_update_reported', $evidence, 'limited')
                    : $this->result('not_verified', 'core_updates_unknown', $evidence, 'limited');

            case 'core.https':
                if (!function_exists('wp_is_using_https')) {
                    return $this->result('restricted', 'core_https_unavailable', array(), 'unknown');
                }
                $configured = wp_is_using_https();
                return $this->result($configured ? 'healthy' : 'warning',
                    $configured ? 'core_https_configured' : 'core_https_not_configured',
                    array('both_urls_https' => $configured, 'admin_request_ssl' => is_ssl()));

            case 'core.debug':
                $debug = self::flag('WP_DEBUG');
                $display = self::flag('WP_DEBUG_DISPLAY');
                $logging = self::flag('WP_DEBUG_LOG');
                $environment = wp_get_environment_type();
                $production = $environment === 'production';
                $evidence = array('wp_debug' => $debug, 'debug_display' => $display, 'debug_log' => $logging, 'production' => $production);
                if ($debug && $display) {
                    return $this->result($production ? 'warning' : 'information', 'core_debug_display_enabled', $evidence);
                }
                if ($debug && $logging) {
                    return $this->result('information', 'core_debug_logging_enabled', $evidence);
                }
                return $this->result('information', 'core_debug_configuration', $evidence);

            case 'core.memory':
                $evidence = array();
                foreach (array('php_limit' => ini_get('memory_limit'), 'wp_limit' => defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : null,
                    'wp_admin_limit' => defined('WP_MAX_MEMORY_LIMIT') ? WP_MAX_MEMORY_LIMIT : null) as $key => $value) {
                    if (is_string($value) && preg_match('/\A(?:-1|\d{1,9}[KMG]?)\z/iD', trim($value))) {
                        $evidence[$key . '_bytes'] = wp_convert_hr_to_bytes($value);
                    }
                }
                return $this->result($evidence ? 'information' : 'not_verified',
                    $evidence ? 'core_memory_observed' : 'core_memory_unknown', $evidence, $evidence ? 'high' : 'unknown');

            case 'core.cron':
                $disabled = self::flag('DISABLE_WP_CRON');
                return $this->result('information', $disabled ? 'core_cron_external_required' : 'core_cron_configured',
                    array('page_triggered_cron_disabled' => $disabled, 'alternate_cron' => self::flag('ALTERNATE_WP_CRON')), 'limited');

            case 'core.filesystem':
                // Fixed paths, no recursion, no writes, no permission changes.
                $evidence = array('core_root_writable' => is_writable(ABSPATH),
                    'content_writable' => is_writable(WP_CONTENT_DIR),
                    'plugins_writable' => is_writable(WP_PLUGIN_DIR),
                    'admin_writable' => is_writable(ABSPATH . 'wp-admin'),
                    'includes_writable' => is_writable(ABSPATH . WPINC),
                    'file_modifications_allowed' => wp_is_file_mod_allowed('wp_internals_diagnostic'));
                return $this->result('information', 'core_filesystem_observed', $evidence, 'limited');

            case 'core.dropins':
                $evidence = array();
                foreach (array('advanced-cache.php' => 'advanced_cache_present', 'object-cache.php' => 'object_cache_present',
                    'db.php' => 'database_dropin_present', 'maintenance.php' => 'maintenance_dropin_present',
                    'fatal-error-handler.php' => 'fatal_error_handler_present', 'sunrise.php' => 'sunrise_present') as $file => $key) {
                    $evidence[$key] = is_file(WP_CONTENT_DIR . '/' . $file);
                }
                $evidence['wp_cache_enabled'] = self::flag('WP_CACHE');
                $evidence['external_object_cache_active'] = wp_using_ext_object_cache();
                return $this->result('information', 'core_dropins_observed', $evidence);

            case 'core.connectivity':
                // Native Site Health performs active REST/loopback requests.
                // Do not invoke those synchronous tests under the storage lock.
                return $this->result('not_verified', 'core_connectivity_site_health',
                    array('rest_url_available' => function_exists('rest_url'),
                        'site_health_available' => current_user_can('view_site_health_checks')), 'unknown');
        }
        throw new \LogicException('Unreachable check');
    }
}

/** Explicit opt-in sample against the official, version/locale-specific manifest. */
final class CoreIntegrityCheck implements Check
{
    const ID = 'core.integrity';
    const MAX_RESPONSE = 1048576;
    const MAX_FILE = 262144;
    const FILES = array('wp-settings.php', 'wp-includes/version.php', 'wp-includes/load.php',
        'wp-admin/admin.php', 'wp-includes/default-constants.php', 'wp-blog-header.php');

    public function id(): string { return self::ID; }
    public function available(): bool { return function_exists('wp_safe_remote_get') && function_exists('hash_init'); }

    private function result(string $status, string $code, array $evidence, string $confidence = 'limited'): Finding
    {
        return new Finding(self::ID, $status, $code, 'wordpress_checksums', 'site', $confidence, $evidence);
    }

    public function run(): Finding
    {
        if (!CoreAccess::network()) return $this->result('restricted','core_audit_network_restricted',array(),'unknown');
        $version = get_bloginfo('version');
        $locale = get_locale();
        if (!is_string($version) || !preg_match('/\A\d{1,3}\.\d{1,3}(?:\.\d{1,3})?\z/D', $version)
            || !is_string($locale) || !preg_match('/\A[A-Za-z0-9_]{2,20}\z/D', $locale)) {
            return $this->result('not_verified', 'core_integrity_manifest_unavailable', array(), 'unknown');
        }
        $url = 'https://api.wordpress.org/core/checksums/1.0/?' . http_build_query(
            array('version' => $version, 'locale' => $locale), '', '&', PHP_QUERY_RFC3986);
        $response = wp_safe_remote_get($url, array('timeout' => 3, 'redirection' => 0,
            'sslverify' => true, 'limit_response_size' => self::MAX_RESPONSE,
            'user-agent' => 'WP Internals/0.0.5', 'cookies' => array()));
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return $this->result('not_verified', 'core_integrity_manifest_unavailable', array(), 'unknown');
        }
        $body = wp_remote_retrieve_body($response);
        if (!is_string($body) || strlen($body) >= self::MAX_RESPONSE) {
            return $this->result('not_verified', 'core_integrity_manifest_unavailable', array(), 'unknown');
        }
        $manifest = json_decode($body, true, 4);
        unset($body, $response);
        if (!is_array($manifest) || !isset($manifest['checksums']) || !is_array($manifest['checksums'])) {
            return $this->result('not_verified', 'core_integrity_manifest_unavailable', array(), 'unknown');
        }
        $root = realpath(ABSPATH);
        if ($root === false) {
            return $this->result('restricted', 'core_integrity_files_unavailable', array(), 'unknown');
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $matched = 0;
        $mismatch = 0;
        $unavailable = 0;
        foreach (self::FILES as $file) {
            $expected = $manifest['checksums'][$file] ?? null;
            if (!is_string($expected) || !preg_match('/\A[a-f0-9]{32}\z/iD', $expected)) {
                ++$unavailable;
                continue;
            }
            $path = $root . str_replace('/', DIRECTORY_SEPARATOR, $file);
            $resolved = realpath($path);
            // Reject external and symlinked paths, special files, and oversized files.
            if ($resolved !== $path || !is_file($resolved) || !is_readable($resolved)) {
                ++$unavailable;
                continue;
            }
            $handle = @fopen($resolved, 'rb');
            if (!$handle) {
                ++$unavailable;
                continue;
            }
            try {
                $stat = fstat($handle);
                if (!$stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] > self::MAX_FILE) {
                    ++$unavailable;
                    continue;
                }
                $hash = hash_init('md5');
                $bytes = hash_update_stream($hash, $handle, self::MAX_FILE + 1);
                $actual = hash_final($hash);
                $after = fstat($handle);
                if ($bytes > self::MAX_FILE || $bytes !== $stat['size'] || !$after
                    || $after['size'] !== $stat['size'] || $after['mtime'] !== $stat['mtime']) {
                    ++$unavailable;
                    continue;
                }
                if (hash_equals(strtolower($expected), $actual)) {
                    ++$matched;
                } else {
                    ++$mismatch;
                }
            } finally {
                fclose($handle);
            }
        }
        $evidence = array('sample_files' => count(self::FILES), 'matched' => $matched,
            'mismatched' => $mismatch, 'unverified' => $unavailable);
        if ($mismatch > 0) {
            return $this->result('warning', 'core_integrity_sample_mismatch', $evidence);
        }
        if ($unavailable > 0) {
            return $this->result('not_verified', 'core_integrity_sample_incomplete', $evidence);
        }
        return $this->result('information', 'core_integrity_sample_matched', $evidence);
    }
}
