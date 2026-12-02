# Current project status

Snapshot: 2026-12-02 — DIA-00 through DIA-03 completed. Verify live GitHub state at the beginning of each session.

| Item | Last verified state |
|---|---|
| Product | WP Internals by UIBMS |
| Approved foundational decisions | 10/10; see PRINCIPLES.md |
| Repository | UIBMS/WPInternals (private) |
| Target branch | main |
| Completed batch | DIA-03 — WordPress Core Diagnostics |
| Software pull request | [#13](https://github.com/UIBMS/WPInternals/pull/13), merged |
| Tested head | 08328a0ec8f51b684885d17bac5409896daeac2c |
| Software merge commit | 91b5a90f4d3e7f0cd1132cb0aa4b7ac13c9c4fe3 |
| Application CI | [46972255274](https://github.com/UIBMS/WPInternals/actions/runs/46972255274), 8/8 jobs passed |
| Image publication | [46947689002](https://github.com/UIBMS/WPInternals/actions/runs/46947689002), 7/7 |
| Build | 0.0.5; [ZIP artifact](https://github.com/UIBMS/WPInternals/actions/runs/46972255274/artifacts/15654764729) |
| Completed batches | 4 of 12 |
| Next batch | DIA-04 — MySQL/MariaDB Diagnostics; not started |

## What exists

Light, capability-gated WordPress dashboard, scoped UIBMS CSS/GEO-002, universal diagnostic contracts, native site-prefixed SQL storage and bounded retention. DIA-03 adds eight on-demand core checks: version/cached updates, HTTPS configuration, debug, memory, cron, filesystem, drop-ins and connectivity limitations. The existing PHP runtime measurement remains available. A separately authorized integrity action compares six fixed core files against version/locale-specific WordPress.org checksums. No live REST/loopback result is fabricated; native Site Health link provides active testing. No new schema or dependency.

All eight CI jobs passed on the first full run. Four real WordPress/DB integrations verified authenticated execution, stored findings, mocked checksum responses against fixture files, rejection of invalid groups, unchanged core fixture and all previous storage and frontend isolation gates. Independently verified exact ZIP checksum, all 12 packaged Git blobs, PHP lint and 12 local Chromium fixture cases. See [DIA-03 handover](handovers/DIA-03-2026-12-02.md).

## Remaining limitations

- Local core group checks cached update data and configuration, not full reachability, TLS, scheduled task execution or malware. Native Site Health performs active REST and loopback checks outside our run. The six-file integrity sample is not a complete core scan. Live official checksum service availability was not validated; CI used simulated responses. Full enumeration and independent active connectivity probes remain follow-up scope.
- Provisional local check limits unchanged (8 checks, 500 ms, 20 extra queries, 1 MiB retained check memory). Explicit integrity only: 3 s requested HTTP timeout, 1 MiB response cap, six 256 KiB files, 4 s/8 MiB cooperative runner budget. No hard interruption guarantees for slow I/O, DNS, SQL or third-party hooks.
- Storage defaults remain 500 diagnostic rows/site, 30 days, 50 expired-row deletions/run and 10 displayed findings. First-use schema requires InnoDB and advisory locks; expired records are pruned on later authorized runs. No event writes, automatic scans, optimizer, repair or background tasks.
- Actual multisite and restricted shared-hosting behavior, full real-admin browser/assistive technology testing and production performance/security/release gates remain open. Local fixtures and isolated/early-request probes do not certify these.
- Branch protection settings and measured CI billing savings remain to be verified. CI artifact expires after seven days; not a public release. Public distribution, license, naming clearance and support claims are not finalized. Do not modify production sites.

## Next action

Read approved principles, DIA-02/03 implementation and handovers. Implement DIA-04 database diagnostics using bounded native SQL, actual site prefixes, metadata-first measurements, privacy-safe evidence and graceful restriction. No database cleanup or repair in diagnostic batch. Keep explicit authorization, light appearance and zero default frontend diagnostic overhead. Reuse existing CI images; run all mandatory checks before merge.
