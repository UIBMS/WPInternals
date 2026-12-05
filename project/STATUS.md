# Current project status

Snapshot: 2026-12-05. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | UI-025 — Infrastructure-style Plugins and Themes inventory; complete |
| Main / demo plugin version | 0.0.45 / 0.0.45; identical product tree `a9901fd4e4e4ba3fd73a3fe293d076eca5bf77a5` |
| Software PRs | [#118](https://github.com/UIBMS/WPInternals/pull/118) main and [#119](https://github.com/UIBMS/WPInternals/pull/119) demo, both merged |
| Applicable validation | [Main 2/2](https://github.com/UIBMS/WPInternals/actions/runs/47527522519), [demo 2/2](https://github.com/UIBMS/WPInternals/actions/runs/47527700084), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47527681554) passed; full matrix intentionally not repeated |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.45, [verified 16:24:52 UTC](https://github.com/UIBMS/WPInternals/actions/runs/47541604719); owner confirmed visible |
| Latest software handover | [UI-025](https://github.com/UIBMS/WPInternals/blob/main/project/handovers/UI-025-component-disclosures-2026-12-05.md) — exact heads, artifacts, tests, archive/recovery digests, and live acceptance |
| Pending software work | No open PRs at the DOC-001 baseline; no known deployment blocker |
| Current polish work | POL-01 — PHP unified dashboard; Option A visual design approved; v0.0.46 implementation draft [PR #127](https://github.com/UIBMS/WPInternals/pull/127); validation pending | 
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 refinements deployed; asynchronous navigation and focused presentation gates retained.
- Latest live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Use the approved [POL-01 Option A design and acceptance record](handovers/POL-01-2026-12-05.md) for the PHP polish work. The exact original HTML reference is frozen. Candidate v0.0.46 is in draft PR #127; complete applicable validation, review, merge, separately pinned demo promotion and live verification before marking complete. Apply the functional validation gate for new measurement code, preserve existing diagnostics and do not initiate new live monitoring as a deployment test. Resume DIA-07 only after the owner accepts existing product polish. Read the roadmap, principles and applicable CI policy first; inspect current repository/live state at session start.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
