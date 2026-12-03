# Current project status

Snapshot: 2026-12-03 — DIA-00 through DIA-04 validated and merged on main; DIA-05 demo development has advanced to INF-005 / 0.0.22. Verify live GitHub state at the beginning of each session. This record on the demo branch supplements the last formal main checkpoint.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Approved foundational decisions | 10/10; see PRINCIPLES.md |
| Repository | UIBMS/WPInternals (private) |
| Target branch | main |
| Completed batch | DIA-04 — MySQL/MariaDB Diagnostics |
| Software pull requests | [#15](https://github.com/UIBMS/WPInternals/pull/15), corrected and validated in [#16](https://github.com/UIBMS/WPInternals/pull/16) |
| Tested head | 194be1f6d7156b009cd096f832d3ae72d235b6ef |
| Corrective merge commit | e32a63fa9e7fa9088191706edbab70e909b59cbf |
| Application CI | [47057278379](https://github.com/UIBMS/WPInternals/actions/runs/47057278379), 8/8 jobs passed |
| Image publication | [46947689002](https://github.com/UIBMS/WPInternals/actions/runs/46947689002), 7/7 |
| Build | 0.0.6; [ZIP artifact](https://github.com/UIBMS/WPInternals/actions/runs/47057278379/artifacts/15695058868) |
| Completed batches | 5 of 12 |
| Current batch | DIA-05 — PHP Diagnostics and Upgrade Advisor; demo in progress, not formally complete |

## Demo checkpoint (not main)

- Current demo v0.0.22 / INF-005 deployed and verified: [PR #36](https://github.com/UIBMS/WPInternals/pull/36), [282 browser + 19 protocol/UI cases](https://github.com/UIBMS/WPInternals/actions/runs/47166901815), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47167937189) at ed0032fb2a96c4f7555946b1b5fc0e1ffaf8df6c. Equal-height context cards, explicit native scopes and account-quota/inode placeholders. No provider detection or account data collected. See [handover](handovers/INF-005-2026-12-03.md).
- Previous demo v0.0.21 / INF-004 deployed and verified: [PR #34](https://github.com/UIBMS/WPInternals/pull/34), [262 browser cases + 19 protocol/UI cases](https://github.com/UIBMS/WPInternals/actions/runs/47139119878), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47139780324) at 22e91b12aacbd1cf87f3936487936b3f339970ff. Owner-approved Option B shared visual cache dashboards for Redis/Valkey, Memcached and OPcache, actual bounded ratios and available-first groups. Owner reports previous Redis fix works. See [handover](handovers/INF-004-2026-12-03.md).
- Previous demo v0.0.20 / INF-003 deployed and verified: [PR #32](https://github.com/UIBMS/WPInternals/pull/32), [202 browser cases + 19 local protocol/UI cases](https://github.com/UIBMS/WPInternals/actions/runs/47128763178), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47132345399) at 801a7ba3cb670d9d1e96b5e0a1135b643e4b359a. Independent bounded Redis INFO sections retain partial metrics; immediate Settings test table, explicit diagnostic reasons and initial service card expansion. Affected host still needs real verification. See [handover](handovers/INF-003-2026-12-03.md).
- Previous demo v0.0.19 / INF-002 deployed and verified: [PR #30](https://github.com/UIBMS/WPInternals/pull/30), [198 browser cases + 12 local cache protocol cases](https://github.com/UIBMS/WPInternals/actions/runs/47124945178), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47125408943) at 1344b1362b02b3d5a4ad0b95e8cf49c13e3979dd. Redis/Valkey and Memcached configured-service tests and opt-in instance metrics, secure manual profiles, no saved credentials. Real service compatibility and actual live connectivity remain unverified. See [handover](handovers/INF-002-2026-12-03.md).
- Previous demo v0.0.18 / UI-018 deployed and verified: [PR #28](https://github.com/UIBMS/WPInternals/pull/28), [63 + 135 browser cases](https://github.com/UIBMS/WPInternals/actions/runs/47119275702), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47119661351) at 3bbb5abd009fff9240d974be53c60b3d264c488d. Available-first technical tables, compact duration selector, default live view 30 s, minimum 1 s, personal Settings, bounded compute-only fragments between detailed snapshots. See [handover](handovers/UI-018-2026-12-03.md).
- Previous demo v0.0.17 / INF-001 deployed and verified: [PR #26](https://github.com/UIBMS/WPInternals/pull/26), [63 existing + 116 infrastructure browser cases](https://github.com/UIBMS/WPInternals/actions/runs/47109823387), [deployment and live read-only snapshot passed](https://github.com/UIBMS/WPInternals/actions/runs/47110089722) at 2c13dd4f74e35ce91d8ae64088c1bc0f682903a0. Universal native-only infrastructure module, seven mockup sections, optional live view, bounded storage inventory. Actual provider quotas/inodes and cache server connectivity remain unavailable without adapters. See [handover](handovers/INF-001-2026-12-03.md).
- Previous demo v0.0.16 / UI-017 deployed and verified: [PR #24](https://github.com/UIBMS/WPInternals/pull/24), [63/63 browser fixture cases](https://github.com/UIBMS/WPInternals/actions/runs/47101720188), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47101930909) at 36a27d725a85253e135ffd71e2384ec9b2986305. Component descriptions have no redundant prefix; declared product links use Website. See [handover](handovers/UI-017-2026-12-03.md).
- Previous demo v0.0.15 / UI-016 deployed and verified: [PR #22](https://github.com/UIBMS/WPInternals/pull/22), [63/63 browser fixture cases](https://github.com/UIBMS/WPInternals/actions/runs/47098224732), [deployment passed](https://github.com/UIBMS/WPInternals/actions/runs/47098504963) at 35f0d014bf7a678bb9c84597413bf4272613f5dc. Category headlines are matching static summary cards with one reported fact, no unverified health status. See [handover](handovers/UI-016-2026-12-03.md).
- Main is v0.0.7, custom appearance [PR #18](https://github.com/UIBMS/WPInternals/pull/18), [8/8 CI passed](https://github.com/UIBMS/WPInternals/actions/runs/47063052242).
- Previous demo v0.0.14 / UI-015 was deployed and verified on btcy.eu: [PR #20](https://github.com/UIBMS/WPInternals/pull/20), [review](https://github.com/UIBMS/WPInternals/actions/runs/47095091199) 63/63 rendered cases, [deployment](https://github.com/UIBMS/WPInternals/actions/runs/47095399595) passed at 2a9fd064a5c79d2b03415020f23decd74a484b5b.
- Demo includes DIA-05A runtime/Upgrade Advisor, native Site Health, nine-category Site Information, UX-014 readable references, and owner-approved Option B universal horizontal disclosure cards. Previous recovery ZIP verified; live snapshot refresh and manual acceptance, full main compatibility CI and release gates remain outstanding.
- Superseded deployment PR #19 must not be merged as a new deployment. See [UI-015 completion handover](handovers/UI-015-2026-12-03-02.md).

## What exists on the last formal DIA-04 baseline

Light, capability-gated WordPress dashboard, scoped UIBMS CSS/GEO-002, universal diagnostic contracts, native site-prefixed SQL storage and bounded retention. DIA-03 adds eight on-demand core checks and a separately authorized six-file integrity sample. DIA-04 adds six on-demand database measurements: server version, query round-trip, core table metadata, option and autoload payload, expired transient markers, and revision sampling. No new schema or dependency.

Original PR #15 was merged before CI finished; its first run failed seven runtime jobs on the same stale version assertion. Corrective PR #16 removed the hardcoded version, retained version format validation, added direct-access guards for the two new files, passed all eight jobs and was merged. Four real WordPress/DB integrations verified authorized measurements, bounded queries/samples, privacy, retention, no cleanup, initialized frontend isolation and unchanged core fixtures. See [DIA-04 handover](handovers/DIA-04-2026-12-03.md).

## Remaining limitations

- Core group checks cached update data and configuration, not full reachability, TLS, scheduled task execution or malware. Native Site Health performs active REST and loopback checks outside our run. The six-file integrity sample is not a complete scan. Live official checksum service availability was not validated; CI used simulated responses.
- Database group uses up to six explicit diagnostic reads. Metadata covers ten exact site core tables, excluding shared user/network/plugin tables; sizes are estimates. Option/transient/revision queries sample up to 256 newest primary-key rows per query. No global totals, heap measurement, connection establishment time or actual disk usage claim. Expired markers do not establish that a corresponding value exists. No option names or values persisted; no cleanup or repair.
- Provisional local check limits unchanged (8 checks, 500 ms, 20 extra queries, 1 MiB retained check memory). Explicit integrity only: 3 s requested HTTP timeout, 1 MiB response cap, six 256 KiB files, 4 s/8 MiB cooperative runner budget. No hard interruption guarantees for slow I/O, DNS, SQL or third-party hooks.
- Storage defaults remain 500 diagnostic rows/site, 30 days, up to 50 expired-row deletions and 8 capacity evictions/run, 10 displayed findings. First-use schema requires InnoDB and advisory locks; expired records are pruned on later authorized runs. No event writes, automatic scans, optimizer, repair or background tasks.
- Actual multisite and restricted shared-hosting behavior, full real-admin browser/assistive technology testing and production performance/security/release gates remain open. Local fixtures and isolated/early-request probes do not certify these.
- Branch protection settings and measured CI billing savings remain to be verified. CI artifact expires after seven days; not a public release. Public distribution, license, naming clearance and support claims are not finalized. Do not modify production sites.

## Next action

Read approved principles and the INF-005 handover. Review live v0.0.22 layout and measurement scope. INF-006 universal hosting discovery is proposed, not yet approved for implementation. Complete DIA-05: consolidate the reviewed demo functionality into a clean main-bound candidate, validate lifecycle references and actual native integrations, adapt the real WordPress integration tests to the dedicated module routes, run full eight-job CI, verify ZIP and merge only after passing. No automatic upgrades; retain PHP 7.4-compatible core, explicit authorization, lightweight frontend and all mandatory CI gates.
