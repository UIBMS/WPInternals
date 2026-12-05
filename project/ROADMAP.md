# Development roadmap — WP Internals

First public alpha target: 0.1.0; development begins at 0.0.1. Batch order follows the ten approved decisions. Dependencies below are implementation sequencing, not release dates.

| Batch | Deliverable | Acceptance focus | Status |
|---|---|---|---|
| DIA-00 | Project foundation | Specification, roadmap, inert installable bootstrap, test/CI infrastructure, repository, review | Completed; [PR #1](https://github.com/UIBMS/WPInternals/pull/1), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/46962755652) |
| DIA-01 | Plugin foundation and administration | Conditional admin bootstrap, guided dashboard, scoped UIBMS CSS/GEO-002, localization and permissions | Completed; [PR #6](https://github.com/UIBMS/WPInternals/pull/6), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/46966129177) |
| DIA-02 | Universal diagnostic and storage engine | Contracts, status/evidence, dedicated prefixed tables, migrations, retention, access controls | Completed; [PR #11](https://github.com/UIBMS/WPInternals/pull/11), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/46970461855) |
| DIA-03 | WordPress Core Diagnostics | Reuse Site Health, bounded integrity/config/REST/cron checks, clear limitations | Completed; [PR #13](https://github.com/UIBMS/WPInternals/pull/13), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/46972255274) |
| DIA-04 | MySQL/MariaDB Diagnostics | Metadata, autoload size, options, transients, revisions; bounded SQL, prefix and privilege safety | Completed; [PR #15](https://github.com/UIBMS/WPInternals/pull/15), corrected in [PR #16](https://github.com/UIBMS/WPInternals/pull/16), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/47057278379) |
| DIA-05 | PHP Diagnostics and Upgrade Advisor | PHP/DB/WP version lifecycle, compatibility and staged upgrade guidance | Completed on main, v0.0.33; [PR #58](https://github.com/UIBMS/WPInternals/pull/58), [9/9 CI](https://github.com/UIBMS/WPInternals/actions/runs/47347967423), actual PHP/native health and v0.0.7 data-preserving upgrade verified; [handover](handovers/DIA-05-consolidation-2026-12-04.md) |
| DIA-06 | Theme and plugin diagnostics | Bounded inventory, native update preferences and confirmed updates, grouped navigation, manual component advisories, safe attribution, responsive Design C cards and asynchronous administration | Completed v0.0.43; [9/9 main](https://github.com/UIBMS/WPInternals/actions/runs/47515986676), [8/8 demo](https://github.com/UIBMS/WPInternals/actions/runs/47515629861), [live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47516732355); [UI-023 handover](handovers/UI-023-asynchronous-administration-2026-12-05.md) |
| DIA-07 | Frontend diagnostics | Selected-page HTML/CSS/JS and dependencies, size and source scope; no global buffering | Not started |
| DIA-08 | WordPress Optimizer | Opt-in native hooks, conflict detection, individual reversible controls and comparison tests | Not started |
| DIA-09 | Safe remediation engine | Preview, permissions, authorization, safeguards, bounded execution, verify, audit | Not started |
| DIA-10 | Diagnostic reports | Plain-language explanations, technical evidence, export and recent results | Not started |
| DIA-11 | Public alpha validation | Full applicable CI, staging tests on shared hosting and VPS, security review, performance evidence, ZIP, documentation | Not started |

## Owner-approved Infrastructure foundation (INF-001)

Native-only read-only observability moved forward into the current demo for evaluation. All seven mockup sections and bounded native measurements are implemented; v0.0.18 adds owner-approved available-first tables, compact duration control and personal settings. Default visible Infrastructure live view is enabled at 30 seconds, configurable from 1 second. Fast compute sampling and detailed snapshots are separately paced; no scheduled or frontend collection. Full acceptance remains mandatory. This does not mark DIA-05 complete or alter the ten foundational decisions. INF-002 moves single-instance Redis/Valkey and Memcached configured-service verification and explicitly enabled detailed-snapshot monitoring into the demo. INF-003 improves Redis partial statistics collection and immediate test result visibility; owner subsequently reported the fix works on the affected host; independent production validation remains outstanding. INF-004 applies the owner-approved shared Option B visual ratio panel, key facts and available-first groups to Redis/Valkey, Memcached and OPcache, retaining the existing bounded detailed snapshot cadence. INF-005 corrects equal-height context panels and native-versus-account scope wording. Account quotas and inode counts are not collected. Advanced provider/account quota and inode adapters, complex cache configurations and persisted history remain subsequent work. The proposed INF-006–013 universal hosting architecture and adapter sequence is recorded in [INF-005](../docs/INF-005.md); only INF-005 was approved in this session.

UI-019 implements owner-approved Option B for WordPress, Database, PHP and Site Health: shared diagnostic workspace with native selection, recorded-only counts and available-first evidence; no new collectors, requests or diagnostic actions. See [UI-019](../docs/UI-019.md). Demo-only acceptance; main gates unchanged.

## Advanced WordPress diagnostics (demo checkpoint)

| Batch | Scope | State |
|---|---|---|
| WPDI-01 | Lightweight core vulnerability intelligence | v0.0.27 deployed; [PR #43](https://github.com/UIBMS/WPInternals/pull/43) |
| WPDI-02 | Bounded core filesystem inventory, changes and permissions; scan controller correction | v0.0.28 and v0.0.29 deployed; [PR #44](https://github.com/UIBMS/WPInternals/pull/44), [PR #45](https://github.com/UIBMS/WPInternals/pull/45) |
| WPDI-03 | Advanced security configuration and stored account privileges | v0.0.30 security audit and v0.0.31 scanner correction deployed; [PR #46](https://github.com/UIBMS/WPInternals/pull/46), [PR #48](https://github.com/UIBMS/WPInternals/pull/48), [PR #49](https://github.com/UIBMS/WPInternals/pull/49), [corrective handover](handovers/WPDI-03-scanner-correction-2026-12-04.md); [strict live acceptance passed](https://github.com/UIBMS/WPInternals/actions/runs/47322329758) |
| WPDI-04 | Cron execution monitoring | v0.0.32 deployed; [PR #51](https://github.com/UIBMS/WPInternals/pull/51), [live isolated callback observed](https://github.com/UIBMS/WPInternals/actions/runs/47324740520), [handover](handovers/WPDI-04-2026-12-04.md) |
| WPDI-05 | Internal WordPress function tests | v0.0.33 deployed; [scope approval #53](https://github.com/UIBMS/WPInternals/pull/53), [PR #54](https://github.com/UIBMS/WPInternals/pull/54), [live local/cache/media acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47335533370), [handover](handovers/WPDI-05-2026-12-04.md) |

Demo milestones alone did not establish main acceptance; DIA-05 is now formally consolidated through PR #58. The separate Security workspace and heavier malware scanning remain future scope.

## Owner-approved scope refocus — 2026-12-04

Return to the original DIA-05 through DIA-11 sequence and prioritize explanation, optimization and safe remediation over expanding scanner breadth. [WPDI-06 proposal #56](https://github.com/UIBMS/WPInternals/pull/56) is deferred, without implementation approval. Keep the existing basic URL/HTTPS diagnostics; reconsider only relevant, bounded public routing or mixed-content observations as part of the future DIA-07 scope, not an automatic commitment to the advanced proposal. SEO/canonical auditing, unrestricted crawling, heavier malware scanning, expanded infrastructure adapters (INF-006 onward), and scheduled/history extensions are not current alpha blockers. No previously approved functionality is removed by this decision. DIA-05 main consolidation completed after all mandatory exact-head gates passed; next DIA-06 scope approval. No automatic upgrades or public release. See [refocus handover](handovers/DIA-05-refocus-2026-12-04.md).

## Batch acceptance

1. Scope and approved principles documented; branch and PR opened.
2. Functional implementation and automated tests reviewed.
3. Applicable PHP, WordPress, MySQL/MariaDB and security tests pass at exact PR head.
4. Frontend assets, database activity, network activity and performance budgets validated; run targeted regressions. Real shared hosting and restricted capabilities tested before public support claims.
5. Any repair has authorization, preview, bounded operation, recovery and verification tests.
6. Documentation and handover updated, installable ZIP verified, applicable review complete.
7. Merge only with successful mandatory checks. For approved software batches, continue through pinned demo promotion, live deployment verification and handover synchronization; no repeated approval for normal demo promotion within the approved scope. No new active live tests without separate authorization. Do not claim completion for pending CI or missing evidence.

## Later milestones (proposed sequencing)

- 0.2 expanded infrastructure and existing cache diagnostics (provider/account limits and inodes, Nginx, LiteSpeed, advanced Redis/Valkey/Memcached configurations and wider real-host compatibility, etc.).
- 0.3 historical monitoring and baselines; 0.4 sampled plugin/theme profiling.
- 0.5 incident correlation and advanced remediation; 0.6 optional external intelligence.
- 0.7 licensing/trial/billing; 1.0 validated Community/Professional. Ultimate ecosystem benchmarking and vulnerability intelligence later.

Specific scope, version dates and edition allocation require further approval. Do not delay the alpha for the future cloud or Ultimate infrastructure.

## WordPress Core final acceptance — owner direction 2026-12-04

Before DIA-06, finish and polish the existing WordPress-related checks. This is a quality gate over the already approved Core scope, not a new DIA/WPDI feature milestone or reversal of the verified main consolidation. [Review and correction checklist](handovers/CORE-final-acceptance-2026-12-04.md). No revival of deferred WPDI-06 or other proposed advanced functionality. Correct concrete defects, improve clear actionable evidence and verify all categories, independent functional tests, saved reports, scanner and frontend isolation. No public release authorized.

Core polishing checkpoint: v0.0.34 [PR #62](https://github.com/UIBMS/WPInternals/pull/62) merged on main after [9/9 exact-head jobs](https://github.com/UIBMS/WPInternals/actions/runs/47351671770), 308 Chromium cases, 19 local protocol/UI cases, real WordPress integration, native GD and prior-main upgrade. [Validation handover](handovers/CORE-polish-validation-2026-12-04.md). Demo promotion and authorized acceptance subsequently passed at v0.0.34; superseded by verified v0.0.35 WPDI-11. Completed original DIA batches remain 6/12.

## WPDI-11 — approved focused multisite and Core acceptance

The owner approved [scope PR #67](https://github.com/UIBMS/WPInternals/pull/67). v0.0.34 demo promotion succeeded; obsolete main deployment trigger retired with exact-head 9/9 in [PR #68](https://github.com/UIBMS/WPInternals/pull/68). WPDI-11 v0.0.35 completed: [PR #69](https://github.com/UIBMS/WPInternals/pull/69) merged after [9/9 CI](https://github.com/UIBMS/WPInternals/actions/runs/47376613222), [PR #71](https://github.com/UIBMS/WPInternals/pull/71) merged after [8/8 CI](https://github.com/UIBMS/WPInternals/actions/runs/47376789898) and pinned review, [live deployment verified](https://github.com/UIBMS/WPInternals/actions/runs/47377426596). [Completion handover](handovers/WPDI-11-2026-12-04.md). Proposed next WPDI-07 shared scheduling/notifications, WPDI-08 shared historical comparisons, then DIA-06; separate scope approval for each. Existing DIA milestones remain 6/12 complete; no public release authorized.

## WPDI-07 — approved universal scheduling and notifications

Owner approved complete [scope PR #75](https://github.com/UIBMS/WPInternals/pull/75). v0.0.36 [implementation PR #76](https://github.com/UIBMS/WPInternals/pull/76) merged after [9/9 exact-head CI](https://github.com/UIBMS/WPInternals/actions/runs/47383790159); [demo PR #77](https://github.com/UIBMS/WPInternals/pull/77) merged after [8/8 CI](https://github.com/UIBMS/WPInternals/actions/runs/47384579226) and [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47384225613). [Successful verified live deployment](https://github.com/UIBMS/WPInternals/actions/runs/47385119029). Three bounded opt-in local profiles and independent optional daily digest, native WP-Cron, site-local SQL and alert deduplication. Live v0.0.36 installed/active; all schedules and mail remain off, empty inbox verified by GET. No full scans, repair or live activation/mail authorization. [Handover](handovers/WPDI-07-2026-12-04.md). WPDI-07 completed. Next proposed WPDI-08 shared historical comparisons; separate detailed owner approval, then DIA-06. Original DIA milestone count remains 6/12; WPDI-06 deferred. No public release authorized.

## WPDI-08 — approved historical diagnostics and change detection

[Scope #80](https://github.com/UIBMS/WPInternals/pull/80), [implementation #81](https://github.com/UIBMS/WPInternals/pull/81), [9/9 main CI](https://github.com/UIBMS/WPInternals/actions/runs/47389852951), [demo #82](https://github.com/UIBMS/WPInternals/pull/82), [8/8 demo CI](https://github.com/UIBMS/WPInternals/actions/runs/47390990033), [verified live v0.0.37](https://github.com/UIBMS/WPInternals/actions/runs/47392629446). Shared bounded history, no new collection; 15 comparable checks, legacy observation-only, read-only Findings > History & changes. [Completion handover](handovers/WPDI-08-2026-12-04.md). Original milestone count 6/12.

## Owner-directed Settings refinement

Automation moves from main navigation to Settings > Automation (Schedules and Notifications); preserve legacy routes, site-local authority, independent forms, schedules, notification consent and history. v0.0.38 [PR #83](https://github.com/UIBMS/WPInternals/pull/83) merged after [9/9 CI](https://github.com/UIBMS/WPInternals/actions/runs/47402873073). [Demo PR #84](https://github.com/UIBMS/WPInternals/pull/84) pinned review and [8/8 demo CI](https://github.com/UIBMS/WPInternals/actions/runs/47408774833) passed, merged at dcf8b2e779f0a1b661356cb8302d2a5ba67758c6. [Live v0.0.38 deployment verified](https://github.com/UIBMS/WPInternals/actions/runs/47417511651), canonical and legacy routes available, independent controls, all schedules and mail off, History GET-only. [Handover](handovers/SETTINGS-automation-2026-12-04.md). No live enablement/mail authorized. Next DIA-06 scope; no additional major feature batch approved.


## DIA-06 — initial validation and historical deployment stops

Owner approved [scope #88](https://github.com/UIBMS/WPInternals/pull/88). [Main #89](https://github.com/UIBMS/WPInternals/pull/89) merged after [9/9 exact-head CI](https://github.com/UIBMS/WPInternals/actions/runs/47489671842); 377 browser + 19 protocol/UI cases, actual native single/multisite, rollback and frontend parity. [Demo #90](https://github.com/UIBMS/WPInternals/pull/90) passed [8/8](https://github.com/UIBMS/WPInternals/actions/runs/47489892567) and pinned review, merged. Initial deployment stopped before upload; verifier-only [#91](https://github.com/UIBMS/WPInternals/pull/91) passed [8/8](https://github.com/UIBMS/WPInternals/actions/runs/47490412843) and credential-free review, merged. [Retry](https://github.com/UIBMS/WPInternals/actions/runs/47490724796) observed installed v0.0.38 and confirmed an existing enabled schedule; stopped before replacement. Preserve user preferences; owner resolution of approved disabled-state gate required. No live enablement, email or diagnostic execution requested. [Handover](handovers/DIA-06-2026-12-05.md). At this historical checkpoint, original milestone count remained 6/12 pending live acceptance. Resolved by the following owner-approved correction.

## DIA-06 — completed live acceptance and permanent Automation preservation

Owner approved preserving existing authorized schedules, intervals, email consent and notification settings during normal in-place updates; [policy #97](https://github.com/UIBMS/WPInternals/pull/97). [PR #96](https://github.com/UIBMS/WPInternals/pull/96) passed [8/8 exact-head CI](https://github.com/UIBMS/WPInternals/actions/runs/47491743346), [credential-free pinned review and 16 deployment tests](https://github.com/UIBMS/WPInternals/actions/runs/47491696123), and disposable native overwrite/rollback/re-upgrade across all four WordPress/database environments with exact existing grants, events, alerts and mail counters preserved. No plugin runtime changes. [Live run 47493028405](https://github.com/UIBMS/WPInternals/actions/runs/47493028405) installed active v0.0.39 and verified all eight component routes, manual history, previous routes, public homepage and exact CSS/scripts at 07:17:09 UTC. Live observed Automation profiles and email were off both before and after; no settings changed. Original milestone count 7/12. [completion handover](handovers/DIA-06-completion-2026-12-05.md). Next DIA-07 Frontend Diagnostics detailed scope for separate owner approval; no public release authorized.

## DIA-06 — owner-approved refinement, completed v0.0.40

Design A, native per-component automatic-update preferences, explicit native update refresh, confirmed individual/bounded sequential updates, retained maintenance history and explicit plugin/theme vulnerability checks reuse WPDI-01 provider architecture. [Scope](../docs/DIA-06-refinement.md); [main #100](https://github.com/UIBMS/WPInternals/pull/100) 9/9; [promotion #101](https://github.com/UIBMS/WPInternals/pull/101) 8/8 and pinned review; [live deployment](https://github.com/UIBMS/WPInternals/actions/runs/47497285225) verified at 08:07:42 UTC. Previous settings preserved. No new live third-party maintenance or advisory scan. Original milestone count remains 7/12; next proposed DIA-07 requires separate scope approval. [Handover](handovers/DIA-06-refinement-2026-12-05.md).

## UI-021 — responsive component correction, completed v0.0.41

Owner requested a workspace-wide mobile defect correction before DIA-07. Container-aware native table reflow with narrow records, readable column labels, unfragmented names/versions/actions, collapsed technical identifiers and source timestamps, existing UIBMS geometry tokens and no additional layout runtime. [Scope](../docs/UI-021-responsive-components.md); [main #104](https://github.com/UIBMS/WPInternals/pull/104), 9/9; [demo #105](https://github.com/UIBMS/WPInternals/pull/105), 8/8 and pinned review; 252 new cross-engine layout cases passed; [live deployment](https://github.com/UIBMS/WPInternals/actions/runs/47508522129) verified at 10:18:28 UTC. Existing settings unchanged. [Handover](handovers/UI-021-responsive-components-2026-12-05.md). Original milestones remain 7/12; next proposed DIA-07 scope requires separate approval.

## UI-022 — Design C compact component cards, completed v0.0.42

UI-022 v0.0.42: owner-selected Design C compact cards, [main #108](https://github.com/UIBMS/WPInternals/pull/108), [demo #109](https://github.com/UIBMS/WPInternals/pull/109), [package-only preflight](https://github.com/UIBMS/WPInternals/actions/runs/47512959199), [live verification](https://github.com/UIBMS/WPInternals/actions/runs/47513073235) at 11:12:37 UTC. One-time owner-directed full-CI exception; no full compatibility pass claimed for v0.0.42. Retained native controls and preferences. [Scope](../docs/UI-022-compact-component-cards.md). Design C retained and its browser regressions subsequently validated on v0.0.43.

## UI-023 — universal asynchronous administration, completed v0.0.43

Owner approved asynchronous reloading across the existing plugin. Native screen fragments, original PHP renderers, original capabilities/action nonces, exact same-origin routes, preserved browser history/chrome, no-JS fallback, bounded reads, single authorized mutations without automatic replay, and scoped controller lifecycle. UI-023 v0.0.43 is installed and active on btcy.eu; verified at 11:54:59 UTC. All ten authenticated native fragments, exact navigation asset, prior routes and recorded-only component/history controls verified. Existing three schedule profiles disabled, default intervals, email digest disabled and visible inbox/preferences unchanged. [9/9 main](https://github.com/UIBMS/WPInternals/actions/runs/47515986676), [8/8 demo](https://github.com/UIBMS/WPInternals/actions/runs/47515629861), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47515576660), [live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47516732355). [Scope](../docs/UI-023-asynchronous-administration.md); [UI-023 handover](handovers/UI-023-asynchronous-administration-2026-12-05.md). Original milestones remain 7/12. Next proposed DIA-07 scope requires separate approval; WPDI-06 remains deferred. No public release authorized.

## UI-024 — completed compact grouped primary navigation

UI-024 v0.0.44 is installed and active on btcy.eu; verified at 12:58:26 UTC. [Main #114](https://github.com/UIBMS/WPInternals/pull/114) and [demo #115](https://github.com/UIBMS/WPInternals/pull/115) merged after focused [main](https://github.com/UIBMS/WPInternals/actions/runs/47518434857) and [demo](https://github.com/UIBMS/WPInternals/actions/runs/47518444620) gates (2/2 applicable jobs each) and [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47518440791). [Live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47522222067) confirmed grouped route order, all ten asynchronous fragments, exact assets and existing Automation preferences preserved. Full compatibility matrix not rerun. [Handover](handovers/UI-024-compact-header-2026-12-05.md).

Owner requested the Infrastructure-style presentation of Themes & Plugins next (UI-025). Original milestones remain 7/12; no public release or new diagnostics authorized.

## UI-025 — Infrastructure-style component inventory

UI-025 v0.0.45 merged on main and demo after [main](https://github.com/UIBMS/WPInternals/actions/runs/47527522519) and [demo](https://github.com/UIBMS/WPInternals/actions/runs/47527700084) focused 2/2 gates and [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47527681554). Infrastructure-style Plugins and Themes inventory; 252 cross-engine component layouts passed. [Live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47541604719) verified installed and active at 16:24:52 UTC; owner confirmed visible on the website. Exact assets, retained component workspace, navigation and existing Automation preferences verified. [Handover](handovers/UI-025-component-disclosures-2026-12-05.md).

Original milestones remain 7/12. Other diagnostic report layouts unchanged; next proposed DIA-07 scope requires separate approval.
