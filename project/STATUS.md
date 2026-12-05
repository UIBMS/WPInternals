# Current project status

Snapshot: 2026-12-05. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | POL-01 — unified PHP dashboard, approved Option A; complete |
| Main / demo plugin version | 0.0.46 / 0.0.46; identical product tree `b8873b807a47113676a3e9b148d3b0b43131df03` |
| Software PRs | [#127](https://github.com/UIBMS/WPInternals/pull/127) main and [#128](https://github.com/UIBMS/WPInternals/pull/128) demo, both merged |
| Applicable validation | [Main 9/9](https://github.com/UIBMS/WPInternals/actions/runs/47549075174), [demo 8/8](https://github.com/UIBMS/WPInternals/actions/runs/47549884672), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47549123678) passed; full functional gate |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.46, [verified 17:54:10 UTC](https://github.com/UIBMS/WPInternals/actions/runs/47550235342) |
| Latest software handover | [POL-01](handovers/POL-01-2026-12-05.md) — exact heads, artifacts, tests, archive/recovery digests, and live acceptance |
| Pending software work | No known deployment blocker; owner visual acceptance and real-host PHP sampling verification remain separate |
| Current polish work | POL-01 deployed; await owner review before further polish or proposed DIA-07 scope |
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 refinements and POL-01 deployed; asynchronous navigation and focused presentation gates retained. PHP monitoring is explicitly started, visible-page-only and session-bounded; all seven recorded PHP checks remain.
- Latest live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live PHP sampling, scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Review the deployed [PHP Option A dashboard](https://btcy.eu/wp-admin/admin.php?page=wp-internals&wpi_view=runtime) with the owner. Use [POL-01](handovers/POL-01-2026-12-05.md) for its accepted scope and exact evidence. No new active live measurements initiated by the verifier. Resume DIA-07 only after the owner accepts existing product polish and approves detailed scope. Read the roadmap, principles and applicable CI policy first; inspect current repository/live state at session start.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
