# WordPress Core completion and polishing review

Date: 2026-12-04. Owner confirmed that existing WordPress checks must be finished and polished before DIA-06. Binding ten principles and original DIA sequence unchanged. Prior main v0.0.33 acceptance remains valid; this gate is not an approval to implement deferred WPDI-06 or add categories.

## Verified baseline and review method

- Main 01e8609688b68ab822d918dfdb7d3f4c5bfe0f22; demo 73d14af6155747e8301c33b75293754de673d7eb; identical product tree e2729ee16fe6c24214ff0f34baaac04c015123cf. [Main consolidation](DIA-05-consolidation-2026-12-04.md), [9/9 CI](https://github.com/UIBMS/WPInternals/actions/runs/47347967423). Verified prior demo v0.0.33 [deployment](https://github.com/UIBMS/WPInternals/actions/runs/47335533370). No new live test executed in this review.
- Read current CoreAudit, Core, CoreWorkflow, CoreReportStore, CoreIntegrityScan, CoreFilesystemSurvey, CoreIntelligence, CoreSecurityAudit, CoreCronObservation, admin presentation/controls and relevant isolated/WordPress/browser test source and prior evidence. This is a source review and acceptance plan, not an exhaustive security proof or new execution of every test. Existing coverage is not a claim that the current live site is healthy.
- Thirteen categories, Quick eleven, Deep eight stages (legacy seven preserved). Keep native local checks and explicit active test boundaries, one plugin, PHP 7.4 compatibility, fixed storage, no frontend overhead or new external destination.

## Review by category

| Category | Existing approved coverage | Polishing / acceptance focus |
|---|---|---|
| Version and updates | Recent native metadata; explicit bounded official version check | Distinguish cached local observation from an explicit provider response, timestamps; no automatic upgrade. |
| Core integrity | Official version/locale checksums, bounded file inventory | Confirmed slice boundary defect: when a slice ends exactly at the directory cap and entries remain, current logic can advance the directory without marking coverage partial. Correct and test exactly at cap versus over cap; count incomplete coverage independently of warnings. Show explicit processed/unprocessed coverage. |
| Installation structure | Fixed core/config/optional paths | Explain fixed sample, custom paths/symlinks and missing optional directories; do not read configuration contents. |
| Configuration | Effective settings, debug/environment, native limits | Retain environment-aware interpretation, no setting edits; verify explanations and duplicate evidence navigation rather than new probes. |
| Permissions | Fixed mode/access sample and recursive scoped survey | Distinguish unavailable mode/readability evidence from a successful observation; keep legitimate hosting differences and symlinks qualified. |
| Security | Local configuration and bounded stored-grant survey | Preserve permission boundaries, private data exclusion and last usable survey; distinguish stored grants from runtime authority. |
| Vulnerabilities | Explicit WPVulnerability/NVD, bounded paging and manual references | Preserve unavailable/null/stale/provider-partial outcomes and no clean-security claim; no full feeds or malware. |
| Scheduled tasks | Native bounded inventory and isolated Cron probe | Confirmed partial inventory with observed overdue warning can be counted as available by the Quick/Deep local-stage aggregate. Count both conditions; retain warning, explain partial coverage. No new scheduler or automatic execution. |
| Updates and maintenance | Native policy, locks, marker metadata | Distinguish marker/lock observations from failed updates; no repair. |
| URLs and permalinks | Local configured URLs, rewrite and assigned-page metadata | Existing equal HTTP schemes can be informational even on production; draft/private/password-protected assigned pages can be presented as valid/observed. Add environment-aware configuration review and separate publication metadata without reinterpreting historical fields. Do not flag unused static assignments on a posts-front configuration; no active routing/TLS/canonical/mixed-content tests. |
| Internal functionality | Local metadata; seven local tests; separate cache and media probes | Keep separately triggered and scoped, independent storage and cleanup evidence. Show related saved native Site Health, no duplicate test. |
| Users and roles | Bounded role observations and authorized detailed stored capability survey | Review wording, sample bounds and authority; no identity retention or full runtime permissions claim. |
| Multisite | Native network context and aggregate counts with super-admin restriction | Single-site not applicable; do not add network scan, do not claim multisite compatibility certification. |

Cross-category confirmed UX defect: Custom check POST redirects to the default diagnostic pane rather than the selected category. Preserve the allowlisted category in the redirect, including native continuation/cancellation for the selected category where appropriate, without allowing arbitrary redirects. Use explicit evidence source labels for core findings. Hide installation-wide saved-report links from accounts without required network authority; direct local URL checks to existing native Site Health only when authorized. Preserve native keyboard controls and compact responsive layout. No arbitrary score or automatic change.

## Immediate correction and acceptance gate

Implement only confirmed correctness/UX issues above on a dedicated main-bound candidate (proposed patch v0.0.34). Keep historical report schemas/fields and retention, no new table, no new HTTP request, no new stage. Add deterministic edge-case tests, real disposable WordPress native custom POST route checks, regression for simultaneous warning and incomplete coverage, and targeted rendered browser coverage. Run existing standard eight-job compatibility/packaging matrix plus extended main review (305 existing Chromium, 19 local cache protocol/UI cases, positive GD and prior-main upgrade). Review exact current head and package. Preserve existing scanner session semantics, isolated Cron/cache/media tests, native Site Health and zero incremental public bootstrap queries. Revisit all 13 categories against recorded evidence and current interface; record unresolved flaws or unverified environments rather than claiming broad completion. Main merge only after mandatory gates; demo promotion/recovery and actual live acceptance are separate gates, no unnecessary live probe or deployment in this source review. Prior live coverage includes two unavailable Deep stages; completion is not full provider coverage.

## Deferred

WPDI-06 PR #56 remains closed unmerged; advanced URL/redirect/TLS/SEO, comprehensive malware, broad network inventory, scheduled diagnostic monitoring/history extensions and automatic repairs remain deferred. DIA-06 starts only after this polishing gate and scope approval. Public release and real hosting/multisite/assistive/performance validation remain separate.
