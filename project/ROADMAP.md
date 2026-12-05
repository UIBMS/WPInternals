# Development roadmap — WP Internals

First public alpha target: 0.1.0; development begins at 0.0.1. Original DIA-00–11 sequence follows the ten approved decisions. Dependencies are implementation sequencing, not release dates. This file records scope/milestone state, never deployment history. For the current release and evidence, see [STATUS.md](STATUS.md).

| Batch | Deliverable | Acceptance focus | Milestone state |
|---|---|---|---|
| DIA-00 | Project foundation | Specification, roadmap, inert installable bootstrap, test/CI infrastructure, repository, review | [Completed](handovers/DIA-00-2026-12-02-04.md) |
| DIA-01 | Plugin foundation and administration | Conditional admin bootstrap, guided dashboard, scoped UIBMS CSS/GEO-002, localization and permissions | [Completed](handovers/DIA-01-2026-12-02-03.md) |
| DIA-02 | Universal diagnostic and storage engine | Contracts, status/evidence, dedicated prefixed tables, migrations, retention, access controls | [Completed](handovers/DIA-02-2026-12-02.md) |
| DIA-03 | WordPress Core Diagnostics | Reuse Site Health, bounded integrity/config/REST/cron checks, clear limitations | [Completed](handovers/DIA-03-2026-12-02.md) |
| DIA-04 | MySQL/MariaDB Diagnostics | Metadata, autoload size, options, transients, revisions; bounded SQL, prefix and privilege safety | [Completed](handovers/DIA-04-2026-12-03.md) |
| DIA-05 | PHP Diagnostics and Upgrade Advisor | PHP/DB/WP version lifecycle, compatibility and staged upgrade guidance | [Completed](handovers/DIA-05-consolidation-2026-12-04.md) |
| DIA-06 | Theme and plugin diagnostics | Bounded inventory, native update preferences and confirmed updates, grouped navigation, manual component advisories, safe attribution, responsive presentation and asynchronous administration | [Completed](handovers/DIA-06-completion-2026-12-05.md) |
| DIA-07 | Frontend diagnostics | Selected-page HTML/CSS/JS and dependencies, size and source scope; no global buffering | Next original milestone — deferred during polish; scope approval required |
| DIA-08 | WordPress Optimizer | Opt-in native hooks, conflict detection, individual reversible controls and comparison tests | Not started |
| DIA-09 | Safe remediation engine | Preview, permissions, authorization, safeguards, bounded execution, verify, audit | Not started |
| DIA-10 | Diagnostic reports | Plain-language explanations, technical evidence, export and recent results | Not started |
| DIA-11 | Public alpha validation | Full applicable CI, staging tests on shared hosting and VPS, security review, performance evidence, ZIP, documentation | Not started |

## Owner-approved additions and refinements

These are not additional original DIA milestones. Completion evidence is in the linked records, not another deployment register.

| Work | Scope | Reference |
|---|---|---|
| INF-001–005 | Read-only native hosting/cache observability, available-first scoped evidence, configurable visible live monitoring, explicit bounded read-only cache connections | [Principles](PRINCIPLES.md), [INF-005](../docs/INF-005.md) |
| WPDI-01–05 | Lightweight core advisories, bounded filesystem changes/permissions, security/privileges, Cron observation and explicit local function tests | [DIA-05 consolidation](handovers/DIA-05-consolidation-2026-12-04.md), [Core final acceptance](handovers/CORE-final-acceptance-2026-12-04.md) |
| WPDI-11 | Focused Core/multisite integration and acceptance | [Handover](handovers/WPDI-11-2026-12-04.md) |
| WPDI-07 | Universal local opt-in schedules/notifications; independently authorized digest | [Scope](../docs/WPDI-07-scope.md), [handover](handovers/WPDI-07-2026-12-04.md) |
| WPDI-08 | Bounded comparable history/change detection; no new collection | [Scope](../docs/WPDI-08-scope.md), [handover](handovers/WPDI-08-2026-12-04.md) |
| Settings | Automation relocated to Settings, legacy routes and preferences preserved | [Handover](handovers/SETTINGS-automation-2026-12-04.md) |
| DIA-06 refinement | Native maintenance and explicit plugin/theme vulnerability intelligence | [Scope](../docs/DIA-06-refinement.md), [handover](handovers/DIA-06-refinement-2026-12-05.md) |
| UI-015–025 | Readable summary/evidence, scoped geometry, available-first presentation, responsive native semantics, asynchronous navigation and compact grouped administration | [Handover index](handovers/README.md), [UI-025](../docs/UI-025-component-disclosures.md) |

Approved deployment behavior: preserve existing authorized Automation during in-place replacement; new installations opt in. See [CI policy](CI-POLICY.md). UI-025 replaces the Design C multi-column inventory layout for Plugins and Themes only, preserving other report layouts. See [scope](../docs/UI-025-component-disclosures.md). No new diagnostics or repair approval implied.

## Product polish before DIA-07

The owner directed review and polishing of existing functionality before adding new feature categories. Start with PHP. [POL-01](handovers/POL-01-2026-12-05.md) records the approved Option A unified dashboard and exact visual reference. The performance sampling implementation is functional work, not a presentation-only exemption; existing product requirements and all applicable validation gates remain in force. No new active live tests are authorized by design selection. Original milestone count remains 7/12; do not begin DIA-07 until the owner is satisfied with consolidation and approves its detailed scope.

## Scope discipline

Return to original DIA sequence. Prioritize explanation, optimization and safe remediation over expanding scanner breadth. [WPDI-06 proposal #56](https://github.com/UIBMS/WPInternals/pull/56) is deferred without implementation approval. Keep existing basic URL/HTTPS diagnostics; reconsider only relevant, bounded public routing or mixed-content observations as part of the future DIA-07 scope. SEO/canonical auditing, unrestricted crawling, heavier malware scanning, expanded infrastructure adapters (INF-006 onward), and scheduled/history extensions are not current alpha blockers. No previously approved functionality is removed by this decision. [Owner-approved refocus](handovers/DIA-05-refocus-2026-12-04.md). Specific later scope requires separate approval; do not silently revive a deferred proposal.

## Batch acceptance

1. Scope and approved principles documented; branch and PR opened.
2. Functional implementation and automated tests reviewed.
3. Applicable exact-head CI passes according to [CI-POLICY.md](CI-POLICY.md); full PHP/WordPress/database/security validation for functional or release changes, narrowly scoped focused presentation validation when applicable. Never bypass gates.
4. Validate frontend asset, database, network and performance budgets and relevant regressions; real shared hosting and restricted capabilities before public support claims.
5. Repairs require authorization, preview, bounded operation, recovery and verification.
6. Verify installable ZIP and required review before merge; approved batches continue through pinned demo promotion and verified installation/activation/preservation. No additional confirmation for normal authorized promotion; new active live tests require separate authorization.
7. Update canonical main STATUS and the consolidated batch record; update this roadmap only if milestone/scope changes. No routine duplicate documentation on demo. Record actual test/deployment outcomes and limitations.

## Later milestones (proposed sequencing)

- 0.2 expanded infrastructure and existing cache diagnostics (provider/account limits and inodes, Nginx, LiteSpeed, advanced Redis/Valkey/Memcached configurations and wider real-host compatibility).
- 0.3 historical monitoring and baselines; 0.4 sampled plugin/theme profiling.
- 0.5 incident correlation and advanced remediation; 0.6 optional external intelligence.
- 0.7 licensing/trial/billing; 1.0 validated Community/Professional. Ultimate ecosystem benchmarking and vulnerability intelligence later.

Specific scope, version dates and edition allocation require further approval. Do not delay the alpha for the future cloud or Ultimate infrastructure. No public release authorized. Historical decisions, precise completion evidence and prior scope changes are preserved in [handovers](handovers/README.md) and the [frozen archive](archive/README.md).
