# WPDI — consolidated WordPress diagnostics expansion

Status: original expansion implemented, consolidated and validated on main v0.0.33. See the [DIA-05 consolidation record](DIA-05-consolidation.md), the individual WPDI-01–05 handovers and the [final core acceptance review](../project/handovers/CORE-final-acceptance-2026-12-04.md). The original description below is historical where later batches refined it. Final polishing and release acceptance remain separate; no new deployment approval inferred.

The thirteen core categories use the existing WordPress screen. Quick checks run local observations in two bounded groups; custom checks select a category; deep scans persist a session and advance through local checks, update information, official checksums, core file inventory and core vulnerability advisories. Explicit continuation is required; the optional browser runner pauses when hidden. No visitor request, scheduled task or background process starts a scan.

Persistence: retain the latest attempt and the latest usable finding per check, independent of other module activity. Superseded summary history remains bounded to 500 records and 30-day routine pruning; a capacity failure is reported rather than silently deleting protected findings. Existing records remain in place. Detailed core reports occupy fixed, site-scoped slots (maximum 2 MiB per slot); current and previous usable integrity and advisory reports are retained. The session and working report allow continuation across page reloads. Reports are not an unlimited historical archive.

Core integrity: official version/locale checksums, root and wp-admin/wp-includes scope; do not traverse wp-content, symlinks or arbitrary paths. Missing, modified, unreadable, unexpected and excluded entries are distinguished. Bounded cooperative slices, manifest size/file-count/byte limits; a partial result is not a clean result. File names and status are stored locally, not file contents.

Advisories: explicitly requested version-specific WPVulnerability public API, no API key; only core version is sent. Match ranges when supplied, deduplicate advisories, retain source information and CVSS where supplied; stale, malformed or unavailable responses are not clean results. Provider behavior and coverage must be verified before release. Update metadata uses the official WordPress endpoint and does not download packages or mutate native update caches.

Privacy: no authentication secrets, raw cron arguments, user identities, arbitrary file contents, exploit attempts, or automated remediation. Installation-wide operations require appropriate multisite authority. Site Health remains responsible for native active connectivity tests. No expansion of database, PHP, plugin or theme diagnostics.

Validation: isolated contracts, real disposable WordPress integration, PHP compatibility matrix, Chromium workspace and infrastructure regressions, exact installable archive. Deployment only after gates pass.
