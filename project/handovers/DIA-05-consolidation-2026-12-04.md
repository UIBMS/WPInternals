# DIA-05 — Main consolidation complete

Date: 2026-12-04. Owner approved return to original DIA sequence and consolidation. See [scope refocus](DIA-05-refocus-2026-12-04.md). WPDI-06 deferred, [PR #56](https://github.com/UIBMS/WPInternals/pull/56) closed unmerged; [PR #57](https://github.com/UIBMS/WPInternals/pull/57) recorded the decision. No new diagnostic expansion or automatic repair.

## Exact evidence

- Previous main: 9a5efed85868097f4d81c0049ff8bedeee5f83b1 (v0.0.7).
- Demo refocus checkpoint: 7edf537e5e24f14820a0528b1abfe0c5ca232a85; active v0.0.33 verified in [WPDI-05 live deployment](https://github.com/UIBMS/WPInternals/actions/runs/47335533370).
- [Main consolidation PR #58](https://github.com/UIBMS/WPInternals/pull/58); tested head af2a1387109109820d860bee6dfb5f92fe8530aa; software merge bba50c7a8b94328561f75d69451805d136da30bc.
- Main and demo product tree: e2729ee16fe6c24214ff0f34baaac04c015123cf. Product bytes identical to reviewed v0.0.33; no plugin source changes in consolidation. Main includes applicable product tests, prior records and new acceptance checks; environment-bound demo workflows, ci/demo scripts and recovery collection remain on demo. Do not merge old demo deployment PR #19 as a current product candidate.
- [Exact-head Foundation and extended review](https://github.com/UIBMS/WPInternals/actions/runs/47347967423): 9/9 passed (eight standard jobs plus main-bound review).
- [Shared verified ZIP artifact](https://github.com/UIBMS/WPInternals/actions/runs/47347967423/artifacts/15849095701) — outer artifact digest sha256:aabfe751b5c9bd61aaf0b3acb40cd4d87f6d38e01335e7ec61ea626b4d091d3e. This is the outer artifact digest, not the inner plugin ZIP digest; SHA256SUMS included, all consumers verified it, and the archive was checked byte-for-byte against tracked product files.
- [Browser artifact](https://github.com/UIBMS/WPInternals/actions/runs/47347967423/artifacts/15847129818) — outer artifact digest sha256:b2f2a03748d4adde295e3db0510c5e2bfb6e16161ffb1d459cb90c42fa75d648.

## Acceptance

| Gate | Actual result |
|---|---|
| Lifecycle reference | Official PHP supported/unsupported branch dates, MariaDB maintenance table and WordPress recommendation match bundled data. Review date 2026-12-04; retain existing 2026-12-03 reference window. [Details](../../docs/DIA-05-consolidation.md). |
| Foundation | 8/8; package and PHP 8.0/8.1/8.2 lint/bootstrap; WP6.4/PHP7.4/MariaDB10.11 and pinned WP7.1.5 with PHP8.3/MySQL8.4, PHP8.4/MariaDB10.11, PHP8.5/MySQL8.4. |
| Native PHP and Site Health | All four disposable integrations verified seven PHP checks and five native health outcomes, actual HTTP limit values, denied authority/nonce/method, inert reads, no new relevant scheduled events, no leaked private exception text. Plain HTTP authenticated REST/loopback restricted; intercepted native WordPress.org response not verified. No live external service success inferred. |
| Prior main upgrade | Real v0.0.7 installed in separate pinned PHP8.4/WP/MariaDB fixture, old runtime/core/DB records and reserved event created; replace with exact candidate, existing schema and findings preserved, no eager new report tables; seven new PHP results stored, prior evidence/events retained. |
| Extended review | 305 Chromium layouts/regressions (63 + 3 + 6 + 5 + 3 + 3 + 3 + 219), 19 cache protocol/UI cases, isolated contracts, actual native GD 16x16 to 8x8, absent editor path, unchanged fixture and no media output. |
| Frontend | Four real disposable HTTP integrations confirmed boot query parity (zero incremental), no public plugin admin classes, attributable boot HTTP calls or assets, unchanged pinned WordPress fixture files. This is not end-to-end production latency certification. |
| Main merge | Exact-head 9/9 verified; merged PR #58; product tree unchanged. |
| Demo | No new installation, active test or deployment performed. Already-accepted v0.0.33 product tree matches main. No production changes. |

The full matrix passed, but live HTTPS Site Health connectivity, real shared-host/VPS and multisite coverage, assistive technology, comprehensive performance/security and public alpha validation remain separate. Existing known release archives remain demo-only; not full site/database backups. PHP 8.6 support dates do not certify runtime compatibility. All ten foundational decisions remain binding; no automatic upgrades, paid service or public distribution authorized.

## Next action

DIA-00 through DIA-05 formally complete on main (6/12 batches). Resume DIA-06 — Theme and plugin diagnostics: bounded native inventory, active/inactive/parent-child/block theme state, cached update/version and compatibility metadata, safe attribution, actionable findings. Define scope and obtain owner approval before new feature implementation. DIA-07–11 retain original sequence. WPDI-06 and INF-006 onward are deferred; do not expand beyond alpha priorities. Use main as product baseline, preserve separately scoped demo deployment machinery and validate exact future promotion without merging demo-only files into main.
