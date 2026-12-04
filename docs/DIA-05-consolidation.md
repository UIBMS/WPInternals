# DIA-05 — Main consolidation and acceptance

Status: candidate, mandatory validation pending. Owner approved return to original DIA sequence on 2026-12-04. See [refocus](../project/handovers/DIA-05-refocus-2026-12-04.md). No new diagnostics or repair/optimization features.

## Exact scope

- Main parent 9a5efed85868097f4d81c0049ff8bedeee5f83b1, v0.0.7. Demo checkpoint 7edf537e5e24f14820a0528b1abfe0c5ca232a85, v0.0.33. Product tree retained byte-for-byte: e2729ee16fe6c24214ff0f34baaac04c015123cf.
- Keep approved UI/INF/WPDI features, all prior scan plans and native storage. Bring applicable product tests, scripts, records and documentation onto main; exclude demo-only Actions, ci/demo scripts, recovery ZIP collection and live-site environment-bound automation. No production deployment or release. The prior demo review and installation evidence remain on the demo branch.
- Full candidate archive built once by Foundation, byte-for-byte verified against tracked product files, shared by four disposable integrations and the extended review. The previous main version is a separate disposable migration fixture, never a candidate artifact.
- Legacy WordPress 6.4/PHP 7.4 and supported modern WP/PHP/MySQL/MariaDB coverage preserved. PHP 8.6 lifecycle data is reference only, not a tested compatibility claim. Retain zero default frontend diagnostic overhead, bounded data, explicit authorization and no automatic upgrades.

## Lifecycle evidence reviewed on 2026-12-04

The existing bundled dates match the current official [PHP supported versions](https://www.php.net/supported-versions.php), [unsupported branches](https://www.php.net/eol.php), and [MariaDB maintenance table](https://mariadb.org/about/). PHP 8.2 security support through 2026-12-31, 8.3 through 2027-12-31, 8.4 through 2028-12-31, 8.5 through 2029-12-31, 8.6 through 2030-12-31; 7.4/8.0/8.1 unsupported upstream. MariaDB Community 10.5 and 10.6 EOL, 10.11 through 2028-02-16, 11.4 through 2029-05-29, 11.8 through 2028-06-04, 12.3 through 2029-06-12 (current official maintenance table, preferred over earlier dated announcements). [WordPress requirements](https://wordpress.org/about/requirements/) recommend PHP 8.3+, MariaDB 10.11+ or MySQL 8.4+ and HTTPS. Keep existing reviewed 2026-12-03 reference and 180-day freshness boundary; no fabricated vendor lifecycle, automatic update, installed patch or compatibility certification. No new runtime reference fetches.

## Acceptance

1. Verify main base, demo source tree, scope and exact candidate file differences. No demo deployment machinery.
2. Run standard eight-job Foundation matrix on exact head; real dedicated seven-check PHP and native local Site Health POSTs, read-only GET, capability/nonce/method negative tests, actual measured PHP/extensions/limits/WP/DB, independent same-HTTP-request effective limit evidence (not CLI SAPI settings), no new native health or WP Internals probe scheduled event. HTTP-only authenticated REST/loopback restricted; actual native WordPress.org method intercepted in disposable fixture must remain not verified. These tests are not live HTTPS connectivity certification.
3. Extended same-artifact review: all existing 305 Chromium cases, 19 local cache protocol/UI cases, positive native GD and optional unavailable editor paths; prior main v0.0.7 install/real records, replace with candidate, preserve schema, records and reserved event, no eager new report tables, verify new PHP group. Upgrade fixture covers pinned modern PHP/WP and MariaDB; not a broad migration certification.
4. Preserve all prior real scanner, Cron, cache/media and frontend query-parity regressions. Confirm actual CI logs, artifact SHA and exact product tree, review security and compatibility. Do not waive failed/missing checks. Public release/real-host multisite, assistive and full performance/security gates remain DIA-11 work.
5. Merge main only after applicable gates pass; record exact head, CI, artifact, results and remaining limits in a separate documentation-only handover. Do not change the live demo during consolidation. Resume DIA-06 after main acceptance.
