# CI policy — approved 2026-12-02

The owner approved documentation-only merges without CI and avoiding unnecessary use of GitHub Actions minutes. This refines QA-001 and QA-014 without relaxing software validation.

## Change classification

- Documentation-only: Markdown project records, handovers, principles, roadmap, README, contributor instructions and documentation. No executable files, configuration, build/test scripts, workflow files, dependencies or plugin-distributed assets. Review content and links; no automated CI required. Merge in a separate PR. Do not mix documentation with unvalidated executable changes.
- Software or CI changes: mandatory applicable validation before merging. Changes to tests, workflows, scripts, packaging, security, database, runtime or assets are software changes. A mixed PR is a software PR. Never label executable changes as documentation to avoid CI.

## Efficient workflow

1. Develop in a draft PR; collect related changes, run targeted local checks, and update the handover without repeatedly starting the full matrix.
2. When a batch is ready for validation, mark it ready for review. Run the required compatibility/integration/packaging checks once for that candidate head. New changes to a ready software PR require validation of the new head. Cancel superseded runs when a newer commit is submitted.
3. Reuse coverage within the matrix: an integration job can also perform PHP lint and bootstrap checks for its PHP version. Keep standalone PHP jobs for versions not covered by the integration jobs. Never remove compatibility or safety coverage merely to save minutes.
4. Do not automatically repeat the full matrix on a push to main after a validated PR merge. Manual workflow dispatch is available once the workflow is on the default branch. Use full validation for release candidates, changes affecting compatibility/security and unresolved regressions.
5. Documentation-only PRs do not trigger the full workflow. If branch protection/rulesets are later configured, account for skipped workflows: a required check from a path-filtered workflow can remain pending. Do not weaken the software merge gate; establish a compatible conditional required check or explicit documentation review policy before enabling such a rule.

All required software checks must pass for the exact current candidate before merge. Failures are corrected rather than bypassed. Record CI run IDs, exact SHA, job results and ZIP artifact in the handover. PHP 7.4 and supported modern PHP, representative WordPress/MySQL/MariaDB combinations, performance and repair safety requirements remain in force. No automatic claim of full production compatibility.

The workflow implementation is tracked in DIA-00 PR #1. The repository's Actions availability, billing, and branch protection settings must be verified separately; these rules do not change GitHub account-level quotas.

## Additional owner approvals — 2026-12-02

CI-ARCH-01: Option B, batch-based validation. Local targeted tests during development; mandatory standard CI on a ready software PR; extended release validation. Documentation-only PRs remain exempt. Do not equate approval of architecture with passing tests.

CI-ARCH-02: Option B, GitHub-hosted runners with reusable preconfigured Docker testing images (UIBMS CI). Cache or preinstall testing tools, not persistent application data. No self-hosted runner or production-server installation initially. See [CI environment design](CI-ENVIRONMENT.md).

## Permanent CI principles

| ID | Requirement |
|---|---|
| CI-001 | Documentation-only changes: review, no CI. |
| CI-002 | Start software development in draft pull requests. |
| CI-003 | Targeted local tests during intermediate development. |
| CI-004 | Run mandatory CI when a batch is ready for validation. |
| CI-005 | Cancel superseded PR runs. |
| CI-006 | Avoid duplicate tests; integration jobs include PHP lint and bootstrap. |
| CI-007 | Build one installable package per validation run and test that exact artifact. |
| CI-008 | Rerun failed jobs only where the same code, dependencies and artifact are still being tested. |
| CI-009 | No redundant full matrix after a validated merge. |
| CI-010 | Linux runners by default; other OS/browser coverage only where required. |
| CI-011 | Seven-day intermediate ZIP artifact retention as initial default; release artifacts follow release policy. |
| CI-012 | Extended validation for public releases. |
| CI-013 | Never remove necessary validation merely to reduce CI minutes. |
| CI-014 | Never merge unvalidated software. |
| CI-015 | Record actual validation evidence in GitHub handovers. |

Standard target: 8 jobs (one package build, three standalone PHP checks, four WordPress/database integration checks). Actual billing savings depend on execution time, setup and image-pull cost. The image build/publishing pipeline is separate from application validation and runs only when a trusted image definition changes or a maintenance refresh is deliberately requested. At the original policy approval its initial implementation was not yet validated; current evidence belongs in STATUS and applicable batch records.

## Owner-directed batch completion — 2026-12-04

For each approved software batch, continue through implementation, applicable exact-head validation, correction of failures, merge, separately validated pinned demo promotion, verified installation/activation and synchronized status/roadmap/handovers on main and the demo branch (historical documentation-location requirement; superseded by DOC-001 below). Do not stop at a successful PR test or merge when authorized normal deployment is still outstanding; no additional owner confirmation is necessary for normal demo promotion within the approved batch. Keep the prior verified recovery archive and verify exact product tree/digest. New active live diagnostic tests, out-of-scope changes and public releases still require separate explicit authorization. Documentation-only changes remain separately reviewed and do not require a plugin deployment. Report genuine blockers or pending external checks accurately; never waive mandatory CI or claim unverified deployment.

## Owner-approved in-place deployment preservation — 2026-12-05

For normal updates of an already active plugin, preserve existing user-authorized Automation scheduling and notification preferences, including both enabled and disabled profiles, saved intervals, existing email digest consent and notification severity. Do not require factory defaults or disable Automation solely for deployment. New installations retain opt-in defaults. This supersedes the earlier DIA-06 demo-only requirement that all existing schedules and mail be off at deployment; it does not authorize new live schedule enablement, mail submission, diagnostic execution or reconciliation.

Use exact pinned package/recovery digests, in-place native replacement without a deactivate/reactivate cycle, read-only pre/post comparison of visible saved preferences and retained inbox controls, and disposable native tests of full stored grants, owned Cron events, alerts and mail submission counters across replacement and recovery. Existing separately authorized schedules may continue their normal work; never trigger, advance or replay an occurrence as a deployment test. Detect lost activation, changed preferences, malformed controls or unconfirmed preservation and fail closed rather than recreating grants or resaving settings. If reactivation would revoke existing grants, do not attempt it. A legitimate concurrent change may require separate review. Preserve the existing native activation/deactivation safety semantics and require the same mandatory exact-head validation before merge.

The owner approved this correction after the failed v0.0.39 preflight; implementation is tracked in [PR #96](https://github.com/UIBMS/WPInternals/pull/96). Approval alone is not deployment or validation evidence.

## Owner-directed risk-based presentation gate — 2026-12-05

The owner requested that design-only changes use browser/CSS validation rather than unnecessarily repeating the PHP/WP/database compatibility matrix. UI-024 establishes a focused, mandatory exact-head presentation gate: installable ZIP and digest, one-runtime syntax checks, actual PHP-rendered responsive header/layout and browser navigation regressions, Chromium/Firefox/WebKit. Normal authenticated demo package/recovery/activation/preservation checks are unchanged. This is not a no-CI exemption. Classify conservatively from the exact changed paths; only scoped admin CSS with version-only metadata changes qualifies automatically, with all existing workspace browser regressions. The initial explicitly approved UI-024 header/template/controller-presentation and CI-routing bootstrap is bound to the exact prior base and named branches. All other PHP, diagnostic, permission, storage, lifecycle, dependency, packaging, workflow, test, and unknown changes default to the full gate; manual release runs always use the full matrix. CI-014 still applies: never merge until the applicable gate succeeds. Physical-device and full release certification remain separate.

## Owner-directed UI-025 inventory presentation scope — 2026-12-05

The owner selected the Infrastructure-style presentation for Themes & Plugins and requested implementation; the prior direction to avoid the full matrix for HTML/CSS presentation remains in force. The narrowly scoped inventory renderer (native disclosure markup only), scoped admin CSS, version metadata and replacement geometry/interaction assertions may use the complete shared-workspace browser presentation gate on the exact named UI-025 candidate and base. Preserve all diagnostic evidence, category routes, permissions, native maintenance controls, data and AJAX contracts. This is not a blanket exemption for PHP or test changes. Any functional, unrecognized or release changes require the full gate; CI-014 remains binding. Demo promotion must be separately pinned and reviewed before installation.

## Owner-approved DOC-001 — canonical documentation (2026-12-05)

The owner approved consolidating project knowledge to remove redundant handover work. This supersedes **only the branch synchronization and historical repetition requirement** in the 2026-12-04 batch-completion paragraph. Main is the canonical documentation branch: maintain current STATUS and one consolidated batch record, update the roadmap only for milestone/scope changes, and use a descriptive archive index. No routine duplicate documentation-only promotion or handover PR on `demo/btcy-eu`. Existing demo docs are historical or pointers to main; actual demo source, workflow, target/recovery manifest and deployment evidence remain independently authoritative. Document intermediate blockers honestly; retain historical records and explicit decisions. See [project guide](README.md) and [DOC-001](handovers/DOC-001-2026-12-05.md).

No software test scope, exact-head gate, packaging, security, performance, pinned promotion, recovery, authorization, activation, saved-settings preservation or public-release requirement is changed. All approved software batches still require applicable validation, merge, authorized deployment and verified live acceptance before completion; documentation-only changes remain separately reviewed without software CI or deployment.
