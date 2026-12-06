# Current project status

Snapshot: 2026-12-06. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | POL-02 — unified monitoring settings; complete |
| Main / demo plugin version | 0.0.47 / 0.0.47; identical product tree `782d7442e065a3c9d2db37b7d069b8790c071e11` |
| Software PRs | [#130](https://github.com/UIBMS/WPInternals/pull/130) main and [#131](https://github.com/UIBMS/WPInternals/pull/131) demo, both merged |
| Applicable validation | [Main 9/9](https://github.com/UIBMS/WPInternals/actions/runs/47625135077), [demo 8/8](https://github.com/UIBMS/WPInternals/actions/runs/47628792414), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47625181921) passed; full functional gate |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.47, [verified 08:43:58 UTC](https://github.com/UIBMS/WPInternals/actions/runs/47629130888) |
| Latest software handover | [POL-02](handovers/POL-02-2026-12-06.md) — exact heads, artifacts, tests, archive/recovery digests, and live acceptance |
| Current polish work | POL-03 — owner selected Option C (Task Manager) and requested implementation; passive PHP collection architecture and measured resource budget require review |
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 refinements and POL-01 deployed; asynchronous navigation and focused presentation gates retained. PHP monitoring is off by default, shares personal monitoring preferences and supports explicit saved opt-in while the PHP page is visible; all seven recorded PHP checks remain.
- Latest live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live PHP sampling, scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Review POL-03: implement approved Option C presentation and a resource-bounded passive PHP-only monitoring candidate. Confirm explicit collection authorization, storage/sampling trade-offs, safety, and compatibility before software merge and demo promotion. Do not silently enable persistent live collection. Resume DIA-07 only after owner acceptance of product polish and approval of its detailed scope.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
