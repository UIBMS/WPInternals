# Current project status

Snapshot: 2026-12-12. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | POL-06 — Database Maintenance & Optimization; validated, merged and deployed; owner live visual acceptance pending |
| Main / demo plugin version | 0.0.52 / 0.0.52; identical product tree `d3eb3580dbc5abaf214a2a46b0d6cacc1dfcc378` |
| Software PRs | [#145](https://github.com/UIBMS/WPInternals/pull/145) main merged; [#146](https://github.com/UIBMS/WPInternals/pull/146) demo merged |
| Applicable validation | [Main 9/9](https://github.com/UIBMS/WPInternals/actions/runs/48962748918), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/48962775978), [demo 8/8](https://github.com/UIBMS/WPInternals/actions/runs/48962780348) passed |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.52, [verified 10:38:42 UTC, 2026-12-12](https://github.com/UIBMS/WPInternals/actions/runs/48963923005) |
| Latest software handover | [POL-06](handovers/POL-06-2026-12-12.md) — bounded cleanup, table maintenance, validation and verified deployment |
| Current polish work | POL-06 installed; owner live visual acceptance pending; POL-07 Autoload Manager/optimization advisor remains separate and unimplemented |
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- POL-06 Database Maintenance & Optimization: eleven cleanup categories, four native table actions; authorized native single-site only. Five-minute user-bound single-use preview, at most eight targets per explicit execution, mandatory backup and confirmation, eligibility revalidation, advisory lock and bounded operation history. Table operations limited to known site tables up to 32 MiB estimated data/index size; MyISAM repair requires recent matching corruption evidence. No scheduled or automatic maintenance. Live initial GET verified; no maintenance preview or execution requested. See POL-06.

- POL-05 Database Task Manager: 14 selectable, explicitly started read-only metrics; at most three fixed reads per observation, at least ten seconds between requests; bounded in-document history, pause when hidden, stop/dispose on navigation. No new persistent collector; POL-05 itself adds no maintenance operations. Distinguishes WordPress connection latency from shared server counters; unknown/restricted values and invalid deltas are not zero. All six existing diagnostics retained. See POL-05.

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 and POL-01–03 deployed; POL-04 validated/merged/deployed. Five clickable parents and four dropdowns with native fallback and two Findings entry points; success notices expire after five seconds, warnings remain. Six clickable Overview cards and compact versions bar use retained evidence and existing bounded PHP report; last permitted native observations retained only in current AJAX document, no extra background monitor. Owner screenshot after v0.0.49 installation showed Deep scan finished 8/8 stages, 56 saved steps, two unavailable stages; not a new assistant-initiated test.
- PHP Task Manager reads stored bounded aggregate observations and permitted native runtime status, automatically refreshing its visible display. Persistent PHP collection is separately site-opt-in; disabled at v0.0.48 initial deployment, saved rate verified unchanged during v0.0.49 through v0.0.52 replacements. Personal display interval and legacy preference preserved; seven PHP diagnostic checks retained. No raw request history, synthetic collection, scheduled collection or frontend assets. Selected observations use an isolated native database connection. See POL-03 for measurements and restrictions.
- Latest authenticated live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live database monitoring, PHP sampling, scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- POL-06 deliberately conservative: no multisite, arbitrary/plugin table operations, unknown taxonomy cleanup, external-cache transient removal, unbounded dependent cascades or InnoDB repair. User must independently create and verify backup and choose a quiet window. Native hooks/locks can affect related records or traffic; no universal transaction or disk-space recovery guarantee. Partial/unconfirmed outcomes require review, not automatic retry. Repair validation used a healthy disposable MyISAM table with synthetic corruption evidence; no damaged-table recovery or live mutation certified.

- POL-05 observes native MySQL/MariaDB aggregate counters only, subject to permissions and identifiable server scope; custom routing/drop-ins unsupported. No application query trace, persistent database history, host certification or live observation exercised during deployment. POL-06 bounded cleanup/table actions now implemented; autoload management and optimization advisor remain proposed POL-07 work.

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- POL-03 persistent collection supports a native single-site 64-bit candidate only; custom DB drop-ins/persistent connections unsupported; no history reset/delete UI. Disposable benchmarks are not real-host latency or resource certification. No live passive collection test authorized.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Authenticated v0.0.52 deployment and preservation checks passed. Owner reviews Database Maintenance & Optimization and the retained Database Task Manager. No live maintenance test is authorized by this record. POL-07 remains a separate future implementation batch. No new active scanner execution included in normal deployment. Resume DIA-07 only after owner acceptance of product polish and approval of its detailed scope.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
