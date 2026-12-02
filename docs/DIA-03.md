# DIA-03 — WordPress Core Diagnostics

Completed development build 0.0.5; [PR #13](https://github.com/UIBMS/WPInternals/pull/13) merged after [8/8 CI checks](https://github.com/UIBMS/WPInternals/actions/runs/46972255274). Uses the existing registry, evidence contract, storage and authorized POST route. Three fixed groups: runtime (existing single check); core (eight local checks); integrity (explicit optional checksum request). Reject all unknown/non-scalar group values. Dashboard is read-only except the authorized diagnostic action, stays light, and displays localized explanations and recommendations alongside measured evidence. No settings, core files, caches, cron configuration, repair or optimizer changes. No new dependencies or schema changes.

## Core checks and limitations

| Check | Evidence and scope |
|---|---|
| Version and updates | Installed numeric version and existing version-matched update metadata no older than 24 hours; at most 32 entries. No explicit update refresh; absent, stale or unknown metadata is Not verified. Cached latest is Information, not a security guarantee. |
| HTTPS | Native wp_is_using_https and is_ssl helpers. Configured URLs only, not TLS validity, reachability or mixed-content audit. |
| Debug | WP_DEBUG, display/logging flags and production environment. Does not read error log paths/content or test public error output. |
| Memory | Native conversion of PHP/WP/admin limit values; no load test or invented adequacy verdict. |
| WP-Cron | Page-triggered/alternate cron constants; external scheduling and successful execution are not established. |
| Filesystem | Writability of five fixed directories and native file-modification policy; no write, traversal or permission change. |
| Drop-ins | Six fixed filenames, WP_CACHE and runtime external object-cache flag. Presence does not prove cache function/performance. |
| REST/loopback | Explicit Not verified; link to native Site Health for active tests, available to users with native capability. No claim of independent REST or loopback probing. |

WordPress native helpers and Site Health page are reused instead of running potentially expensive Site Health asynchronous tests inside our engine/DB lock. The cached update transient is a native read and may use WordPress internal cache/expiry behavior. Trusted third-party hooks may themselves do work; no hard resource guarantees.

## Optional integrity

User explicitly selects Verify core file sample. Fixed official HTTPS api.wordpress.org/core/checksums/1.0 endpoint with only installed stable numeric version and locale query parameters; neutral plugin user agent, no cookies supplied, no redirects or HTTP fallback. As with any outbound request, network metadata such as server IP is visible to the destination. TLS validation enabled. Request timeout 3 seconds, response cap 1 MiB; six allowlisted core files, 256 KiB per file, streamed MD5 comparison with WordPress-provided checksums. No file contents or paths transmitted, no filename enumeration, no symlinked/outside-root/special file reads intended. Missing/oversized/unreadable files or unusable manifests produce incomplete/not-verified results, mismatches Warning, all sample matches Information (never full installation integrity). Official checksum service availability is not guaranteed. MD5 here matches the official manifest format, not a signature or malware detection method. Ordinary local group does not request the service. Only this one explicit check gets the separate provisional 4-second/8-MiB cooperative budget; DNS, I/O and PHP callbacks cannot be hard-interrupted. Full checksum enumeration and active connectivity probes remain follow-up scope, not complete coverage in this batch.

## Validation

Isolated PHP tests cover actual core check semantics using fixed stubs, stale/mismatched update metadata, debug environment, native memory conversion contract, cron, file-policy, drop-ins and no local HTTP; simulated official endpoint with exact request arguments, unavailable/malformed/oversized response, matching/mismatched/oversized/missing/symlinked local samples. Existing eight-job CI additionally runs real administrator POST for core and integrity on four pinned WordPress/DB pairs, rejects unknown and array groups, checks stored findings and native Site Health link, preserves storage cap/events and reruns initialized public isolation. Integrity HTTP response is mocked by a CI-only MU plugin using the fixture's real file hashes: this tests integration and comparison, not live official service reachability/authenticity. All previous tests retained. No public release authorized.

## Verified completion

See [DIA-03 completion handover](../project/handovers/DIA-03-2026-12-02.md) for exact head/merge/run/job/artifact evidence, local render fixture and residual limitations. No public release authorized.
