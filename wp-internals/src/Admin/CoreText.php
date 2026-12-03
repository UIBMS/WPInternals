<?php
namespace UIBMS\WPInternals\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/** Localized explanations are selected from stable, non-executable result codes. */
final class CoreText
{
    public static function title(string $id): string
    {
        $titles = array(
            'core.version' => __('WordPress version and updates', 'wp-internals'),
            'core.https' => __('HTTPS configuration', 'wp-internals'),
            'core.debug' => __('Debug settings', 'wp-internals'),
            'core.memory' => __('Memory limits', 'wp-internals'),
            'core.cron' => __('Scheduled tasks', 'wp-internals'),
            'core.filesystem' => __('Filesystem access', 'wp-internals'),
            'core.dropins' => __('WordPress drop-ins', 'wp-internals'),
            'core.connectivity' => __('REST API and loopback requests', 'wp-internals'),
            'core.integrity' => __('Sampled core-file integrity', 'wp-internals'),
        );
        return $titles[$id] ?? __('Recorded diagnostic check', 'wp-internals');
    }

    public static function description(string $code): string
    {
        $messages = array(
            'core_updates_unknown' => __('A recent, applicable WordPress update record was not available. This does not mean WordPress is up to date. Review Dashboard > Updates.', 'wp-internals'),
            'core_update_reported' => __('WordPress has recently reported a core update. Review the release, compatibility and backups before updating.', 'wp-internals'),
            'core_no_update_reported' => __('Recent cached WordPress metadata did not report a newer core version. This is not a fresh update request or a security support assessment.', 'wp-internals'),
            'core_https_unavailable' => __('The native HTTPS configuration check was unavailable. Review the site and WordPress addresses in Settings.', 'wp-internals'),
            'core_https_configured' => __('Both configured WordPress addresses use HTTPS. This does not verify certificates, mixed content or external reachability.', 'wp-internals'),
            'core_https_not_configured' => __('One or both configured WordPress addresses do not use HTTPS. Review the web server and certificates before changing site URLs.', 'wp-internals'),
            'core_debug_display_enabled' => __('WordPress debugging and error display are enabled. Errors may disclose technical details. Review whether this is appropriate for the environment; no public error output was tested.', 'wp-internals'),
            'core_debug_logging_enabled' => __('WordPress debug logging is configured. Review log access and retention; the plugin did not inspect log contents or paths.', 'wp-internals'),
            'core_debug_configuration' => __('WordPress debug constants were inspected. These are configuration facts, not proof that all PHP errors or logs are protected.', 'wp-internals'),
            'core_memory_observed' => __('Reported PHP and WordPress memory limits were recorded. Minus one means unlimited for a PHP limit. No workload or memory exhaustion test was performed.', 'wp-internals'),
            'core_memory_unknown' => __('Memory limits could not be interpreted reliably. Review the PHP configuration and WordPress memory constants.', 'wp-internals'),
            'core_cron_external_required' => __('Page-triggered WP-Cron is disabled. This may be intentional. Verify that an external scheduler runs WordPress tasks successfully.', 'wp-internals'),
            'core_cron_configured' => __('Page-triggered WP-Cron is not disabled. Scheduled task execution and lateness were not measured. Review Site Health for active checks.', 'wp-internals'),
            'core_filesystem_observed' => __('The process reported writability of selected directories and WordPress file-modification policy. No files were written; restricted permissions may be intentional.', 'wp-internals'),
            'core_dropins_observed' => __('Selected drop-in files and runtime object-cache state were observed. File presence does not establish that a cache works or improves performance.', 'wp-internals'),
            'core_connectivity_site_health' => __('REST API and loopback connectivity have not been tested by WP Internals. Run the dedicated native REST and loopback checks in the WP Internals Site Health screen.', 'wp-internals'),
            'core_integrity_manifest_unavailable' => __('A usable official checksum manifest was not available. No integrity conclusion can be drawn. Check outbound HTTPS, version and locale, then retry.', 'wp-internals'),
            'core_integrity_files_unavailable' => __('Core files could not be accessed safely. Review filesystem permissions and layout; no files were changed.', 'wp-internals'),
            'core_integrity_sample_mismatch' => __('At least one sampled core file differs from its official checksum. Verify the entire installation and investigate legitimate modifications before making any changes.', 'wp-internals'),
            'core_integrity_sample_incomplete' => __('The bounded sample could not be fully verified. Missing, unreadable, unsupported or oversized sample files do not establish corruption.', 'wp-internals'),
            'core_integrity_sample_matched' => __('All six sampled files matched the official checksums. This is a limited sample, not a complete integrity or malware scan.', 'wp-internals'),
        );
        return $messages[$code] ?? '';
    }
}
