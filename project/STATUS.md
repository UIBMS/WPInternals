# Current project status

Snapshot: 2026-12-11. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | Scanner 0.0.49 — active-session navigation regression; main validated and merged, demo promotion pending |
| Main / demo plugin version | 0.0.49 / 0.0.48; demo promotion pending |
| Software PRs | [#136](https://github.com/UIBMS/WPInternals/pull/136) main merged; [#137](https://github.com/UIBMS/WPInternals/pull/137) demo pending |
| Applicable validation | [Main 9/9](https://github.com/UIBMS/WPInternals/actions/runs/48847656433), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/48849799452) passed; [demo CI](https://github.com/UIBMS/WPInternals/actions/runs/48849820776) pending |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.48, [verified 17:04:56 UTC](https://github.com/UIBMS/WPInternals/actions/runs/47676646080) |
| Latest software handover | [Scanner 0.0.49](handovers/SCANNER-049-2026-12-11.md) — regression, candidate, promotion and evidence |
| Current polish work | Owner-reported scanner regression; complete promotion and verify saved session; no new feature scope approved |
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 and POL-01–03 deployed; asynchronous navigation and focused presentation gates retained.
- PHP Task Manager reads stored bounded aggregate observations and permitted native runtime status, automatically refreshing its visible display. Persistent PHP collection is separately site-opt-in and disabled on the demo. Personal display interval and legacy preference preserved; seven PHP diagnostic checks retained. No raw request history, synthetic collection, scheduled collection or frontend assets. Selected observations use an isolated native database connection. See POL-03 for measurements and restrictions.
- Latest authenticated live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live PHP sampling, scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- POL-03 persistent collection supports a native single-site 64-bit candidate only; custom DB drop-ins/persistent connections unsupported; no history reset/delete UI. Disposable benchmarks are not real-host latency or resource certification. No live passive collection test authorized.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Finish exact-head demo CI and pinned promotion, verify installed/active v0.0.49 and preservation of existing settings and scanner session. No new live diagnostic run is part of this deployment. Owner reviews the scanner and existing PHP Task Manager. Resume DIA-07 only after owner acceptance of product polish and approval of its detailed scope.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
