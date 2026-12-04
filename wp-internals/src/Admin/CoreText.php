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
            'core.audit_version' => __('Version and updates', 'wp-internals'),
            'core.audit_integrity' => __('Core integrity', 'wp-internals'),
            'core.audit_installation' => __('Installation structure', 'wp-internals'),
            'core.audit_configuration' => __('Configuration', 'wp-internals'),
            'core.audit_permissions' => __('Filesystem permissions', 'wp-internals'),
            'core.audit_security' => __('Security configuration', 'wp-internals'),
            'core.audit_vulnerabilities' => __('Known vulnerabilities', 'wp-internals'),
            'core.audit_cron' => __('Scheduled tasks', 'wp-internals'),
            'core.audit_maintenance' => __('Updates and maintenance', 'wp-internals'),
            'core.audit_urls' => __('URLs and permalinks', 'wp-internals'),
            'core.audit_functionality' => __('Internal functionality', 'wp-internals'),
            'core.audit_roles' => __('Users and roles', 'wp-internals'),
            'core.audit_multisite' => __('Multisite', 'wp-internals'),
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
            'core_audit_not_run' => __('This category has not been checked yet. Run a quick, deep or custom check to collect evidence.', 'wp-internals'),
            'core_audit_network_restricted' => __('This installation-wide observation requires a multisite super administrator. No conclusion was inferred from unavailable access.', 'wp-internals'),
            'core_audit_structure_attention' => __('One or more expected core locations or files were not observed. Review the installation structure and access; custom layouts and restricted permissions may be legitimate.', 'wp-internals'),
            'core_audit_structure_observed' => __('The configured core directories and selected entry files were observed. This is not a recursive integrity scan; missing optional directories or .htaccess may be normal.', 'wp-internals'),
            'core_audit_configuration_observed' => __('Effective local WordPress settings and selected constants were observed. An individual setting is not inherently unsafe; review it in the site\'s environment.', 'wp-internals'),
            'core_audit_debug_attention' => __('Debugging and display are enabled in the production environment. This may expose technical information. Public error output was not tested.', 'wp-internals'),
            'core_audit_survey_attention' => __('Recursive core permissions or changes warrant review. Differences and group ownership can be legitimate; no repairs were made.', 'wp-internals'),
            'core_audit_survey_observed' => __('The bounded local core filesystem survey completed. Review the saved comparison, scope and access observations; this is not malware detection.', 'wp-internals'),
            'core_audit_survey_partial' => __('The local core survey could not fully inventory or fingerprint its scope. Earlier complete evidence is retained; missing observations are not clean results.', 'wp-internals'),
            'core_audit_permission_attention' => __('At least one sampled path grants world-write permission or the configuration file has other-read mode. Review the actual hosting access policy; mode bits alone do not prove external exposure. No permissions were changed. Unavailable observations are not clean results.', 'wp-internals'),
            'core_audit_permission_partial' => __('Some sampled paths were unreadable or their permission metadata could not be verified. Review host access policy; this does not establish a permissions fault.', 'wp-internals'),
            'core_audit_permission_observed' => __('Fixed-path permissions, ownership consistency and access were sampled. Group access, ownership differences and custom symlinks may be intentional. This is a fixed-path sample, not the recursive core survey. Earlier recursive reports remain available under File changes and recursive permissions.', 'wp-internals'),
            'core_security_policy_attention' => __('Security policy or configuration mode indicators warrant review. No credentials were collected and no settings were changed.', 'wp-internals'),
            'core_security_policy_observed' => __('Observed bounded security policies and configuration metadata. Actual authentication enforcement, password strength, cookie lifetime and external exposure remain unverified.', 'wp-internals'),
            'core_security_policy_partial' => __('Some policy or configuration metadata could not be verified. Missing evidence is not a clean result.', 'wp-internals'),
            'core_security_access_attention' => __('Stored elevated role or individual grants warrant review. Custom administrative roles can be legitimate. Runtime and object-specific authorization are not established.', 'wp-internals'),
            'core_security_access_observed' => __('Stored role grants and individual overrides examined within the bounded membership sample. Actual runtime authorization remains context-dependent.', 'wp-internals'),
            'core_security_access_partial' => __('Membership or role coverage is incomplete. Missing accounts and grants are not assumed absent.', 'wp-internals'),
            'core_audit_security_attention' => __('A potentially unsafe registration/default-role combination or repeated or placeholder authentication constants were observed. Review configuration securely; no key, salt, token or account secret was retained.', 'wp-internals'),
            'core_audit_security_observed' => __('Observed security settings, registration policy, selected authentication-constant metadata and filter presence. A registered filter does not establish its effective behavior. No exploit, external exposure or authentication test was performed.', 'wp-internals'),
            'core_audit_cron_attention' => __('Some sampled scheduled events were overdue by more than five minutes. Check the inventory completeness separately. Lateness is not proof of failed execution. Review scheduler configuration and native Site Health.', 'wp-internals'),
            'core_audit_cron_partial' => __('The bounded scheduled-event inventory was incomplete. Counts describe only visited entries; custom hook names and arguments are not retained.', 'wp-internals'),
            'core_audit_cron_observed' => __('Scheduled events and recurrence were sampled without executing them. Same-hook/time events can be intentional; callback visibility in this administration request does not establish execution in cron.', 'wp-internals'),
            'core_audit_maintenance_attention' => __('A maintenance marker has an older modification time. This is not proof of an interrupted update; verify the updater state before taking action.', 'wp-internals'),
            'core_audit_maintenance_observed' => __('Observed update policy, filters, lock timestamps and maintenance markers. Filters and host policy can override constants; no updates, schedules or files were changed.', 'wp-internals'),
            'core_audit_url_attention' => __('Review WordPress Settings > General and Reading: URL structure and scheme, HTTPS in production, and active assigned-page publication/protection. Custom domains, private sites and subdirectories can be intentional. No public routing or certificate test was performed.', 'wp-internals'),
            'core_audit_url_observed' => __('Configured addresses, rewrite rule availability, assigned pages and indexing policy were inspected. No public page, redirect, canonical or HTTP response was tested.', 'wp-internals'),
            'core_audit_functionality_observed' => __('Native media configuration, image-size registration, revisions, comments, recovery mode and cache integration flags were observed. This does not prove that media generation, cache performance or connectivity works.', 'wp-internals'),
            'core_audit_roles_unknown' => __('Role inventory was unavailable or exceeded its bounded sample. No account identities are retained; missing counts are not zero.', 'wp-internals'),
            'core_audit_roles_observed' => __('Role capabilities and the aggregate administrator-role count were observed. This does not enumerate every possible direct user capability or authentication method.', 'wp-internals'),
            'core_audit_multisite_na' => __('This is a single-site installation. Network-specific diagnostics are not applicable.', 'wp-internals'),
            'core_audit_multisite_observed' => __('Native network mode, administrative access, available native aggregate counts, activation context and upload-policy settings were observed. Individual network sites were not scanned.', 'wp-internals'),
            'core_audit_integrity_unavailable' => __('The official version-and-locale checksum manifest could not be obtained or safely interpreted. The prior detailed report is retained.', 'wp-internals'),
            'core_audit_integrity_attention' => __('Modified, missing or world-writable expected core files were observed. Investigate the listed files and legitimate modifications. This is not proof of compromise.', 'wp-internals'),
            'core_audit_integrity_complete' => __('All applicable expected core files were processed and the bounded core inventory completed. Review unexpected entries and permission observations; no malware or independent forensic guarantee is implied.', 'wp-internals'),
            'core_audit_integrity_partial' => __('Some expected files or inventory entries could not be verified within the safe scan scope or resource limits. Review the stored report; this is not a clean result.', 'wp-internals'),
            'core_audit_vulnerability_unavailable' => __('Neither advisory source supplied a usable response. The previous report remains available and dated. Do not interpret this as zero vulnerabilities.', 'wp-internals'),
            'core_audit_vulnerability_matches' => __('One or more advisory sources report potential version-level vulnerabilities. Review references, affected ranges and vendor patches; exploitation was not tested.', 'wp-internals'),
            'core_audit_vulnerability_none_reported' => __('The available, complete provider responses reported no applicable advisories. This is not proof that the installation is secure.', 'wp-internals'),
            'core_audit_vulnerability_incomplete' => __('Advisory coverage was stale, incomplete, unavailable or malformed. Do not interpret an empty list as a clean security assessment.', 'wp-internals'),
            'core_audit_update_unavailable' => __('An authoritative fresh version offer could not be obtained with the bounded request. The earlier saved update report remains available.', 'wp-internals'),
            'core_audit_update_available' => __('The official version service reported newer core version offers. Review compatibility and backups before applying any update.', 'wp-internals'),
            'core_audit_update_none_reported' => __('The official version service did not report a newer applicable offer in this bounded response. This does not establish vulnerability status or complete compatibility.', 'wp-internals'),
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
