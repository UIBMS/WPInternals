# Current project status

Snapshot: 2026-12-11. Canonical on `main`. Verify live GitHub state before acting.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Repository | [UIBMS/WPInternals](https://github.com/UIBMS/WPInternals) (private) |
| Approved decisions | 10/10; [principles](PRINCIPLES.md) |
| Original roadmap | DIA-00 through DIA-06 complete (7/12); [roadmap](ROADMAP.md) |
| Latest software batch | POL-04 — approved compact navigation, success notices and metrics Overview; software validated and merged; live verification pending |
| Main / demo plugin version | 0.0.50 / 0.0.50 source; identical product tree `b76e1d36b583f8c99942ef2b73fee645053a2ff0`; live installation verification pending |
| Software PRs | [#139](https://github.com/UIBMS/WPInternals/pull/139) main merged; [#140](https://github.com/UIBMS/WPInternals/pull/140) demo merged |
| Applicable validation | [Main 9/9](https://github.com/UIBMS/WPInternals/actions/runs/48863051003), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/48863087021) passed; [demo 8/8](https://github.com/UIBMS/WPInternals/actions/runs/48863095168) passed |
| Live demo | [btcy.eu](https://btcy.eu) — installed and active 0.0.49, [verified 18:46:07 UTC](https://github.com/UIBMS/WPInternals/actions/runs/48850477992) |
| Latest software handover | [POL-04](handovers/POL-04-2026-12-11.md) — approved cleanup, cross-browser corrections, pinned promotion and evidence |
| Current polish work | POL-04 live installation and visual acceptance; no additional feature scope approved |
| Next proposed original milestone | DIA-07 — Frontend Diagnostics; postponed during product polish |

## Working state

- Native WordPress, scoped UIBMS/GEO-002 and authorized on-demand diagnostics; infrastructure monitoring remains scoped to its approved visible workspace. Existing database/PHP/Core, component, Infrastructure, Site Health and Findings capabilities retained.
- WPDI-11 Core/multisite acceptance, WPDI-07 opt-in scheduling/notifications, WPDI-08 historical diagnostics and Settings > Automation complete. UI-021 through UI-025 and POL-01–03 deployed; POL-04 validated/merged. Five clickable parents and four dropdowns with native fallback and two Findings entry points; success notices expire after five seconds, warnings remain. Six clickable Overview cards and compact versions bar use retained evidence and existing bounded PHP report; last permitted native observations retained only in current AJAX document, no extra background monitor. Owner screenshot after v0.0.49 installation showed Deep scan finished 8/8 stages, 56 saved steps, two unavailable stages; not a new assistant-initiated test.
- PHP Task Manager reads stored bounded aggregate observations and permitted native runtime status, automatically refreshing its visible display. Persistent PHP collection is separately site-opt-in; disabled at v0.0.48 initial deployment, saved rate verified unchanged during v0.0.49 replacement. Personal display interval and legacy preference preserved; seven PHP diagnostic checks retained. No raw request history, synthetic collection, scheduled collection or frontend assets. Selected observations use an isolated native database connection. See POL-03 for measurements and restrictions.
- Latest authenticated live verification: all three Automation profiles disabled, default intervals, email digest disabled; existing preferences/inbox controls unchanged. These are observed values, not required deployment defaults; preserve any existing owner-authorized settings.
- No new live PHP sampling, scans, maintenance actions, schedule enablement, email, public release or production changes authorized by this record.

## Open limitations

- DIA-07 through DIA-11 remain; optimizer, safe remediation, report export and alpha certification are not complete. WPDI-06 deferred; no scope expansion without approval.
- POL-03 persistent collection supports a native single-site 64-bit candidate only; custom DB drop-ins/persistent connections unsupported; no history reset/delete UI. Disposable benchmarks are not real-host latency or resource certification. No live passive collection test authorized.
- Real-host wildcard DNS/domain mapping/multiple networks, restricted shared hosting, physical devices, assistive technology and production performance/security/release validation remain open. No universal certification. Existing measurement/sample/retention bounds and limitations are defined in the approved specifications and batch records, not inferred from old baseline summaries.
- CI artifacts have seven-day intermediate retention. Account-level branch protection and measured CI billing savings remain unverified. Public distribution, license, naming clearance and support claims remain unresolved.

## Next exact action

Finish authenticated v0.0.50 deployment verification and preservation checks. Owner reviews live Overview, compact navigation, notifications and existing PHP Task Manager. No new active scanner execution included in normal deployment. Resume DIA-07 only after owner acceptance of product polish and approval of its detailed scope.

## Record maintenance

[DOC-001 — consolidated documentation procedure](handovers/DOC-001-2026-12-05.md). Detailed earlier checkpoints are in [handovers](handovers/README.md) and the [frozen pre-cleanup archive](archive/README.md). Update this file only for a material current-state change; do not append deployment history. Main is canonical; the demo branch has no independent current-status record.
