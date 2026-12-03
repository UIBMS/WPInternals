# Current project status

Snapshot: 2026-12-03 — DIA-00 through DIA-04 validated and merged. Verify live GitHub state at the beginning of each session.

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
| Next batch | DIA-05 — PHP Diagnostics and Upgrade Advisor; not started |

## What exists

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

Read approved principles and previous handovers. Implement DIA-05 — PHP Diagnostics and Upgrade Advisor: bounded runtime/version/extensions/limits and lifecycle-aware staged compatibility guidance with verified authoritative evidence. No automatic upgrades. Retain PHP 7.4-compatible core, explicit authorization, lightweight frontend and all mandatory CI gates.
