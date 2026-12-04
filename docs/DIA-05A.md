# DIA-05A — Native Site Health and human-readable evidence

Status: locally tested demo candidate 0.0.10, combining approved UI-001 and DIA-05 runtime/upgrade-advisor work. Not full compatibility CI or public release. The owner explicitly authorized demo-only milestone deployment and manual acceptance without the full CI matrix; the main/release merge gates remain unchanged.

## UX-013 — Human-readable diagnostic evidence
Every finding presents selected numeric/boolean measurements using contextual labels, units and explanations. Original JSON, source and identifiers remain in nested Developer details; storage and schema unchanged. Unknown keys are not silently interpreted. Never infer successful connectivity from the availability of rest_url() or a capability.

## Native Site Health
DIA-METHOD-001: prefer appropriate native diagnostic APIs.
DIA-METHOD-002: consolidate equivalent findings; do not run the same check twice.
DIA-METHOD-003: distinguish cached, observed and unverified results.

Site Health screen reads the native cached summary (unknown collection date), separately provides local scheduled-event and TLS capability checks, and explicit native REST API, loopback and WordPress.org transport tests. The adapter calls only five reviewed methods of WP_Site_Health, maps native status to existing Finding contract and discards native labels, HTML, errors and actions. Local tests require manage_options and view_site_health_checks. Network tests individually use cooperative extended 4-second/8-MiB runner budget, one permitted exact request with 3-second requested timeout, 1-MiB response cap, verified HTTPS, no redirects; authenticated targets must be same origin as admin. Intercepted, blocked or incomplete results not verified. Native WordPress.org test does not establish all service response validity. DNS and extension hooks are not hard-interruptible. No plugin-owned scheduled task. Scope filters are restored. Existing core configuration checks remain; the prerequisites-only connectivity placeholder is hidden when both native records are available.

## Site Information
Separate capability-gated, nonce-protected POST refresh of public WP_Debug_Data::debug_data(). Native Info may execute installed extension callbacks and do local work; display only explicitly selected non-private fields and capped inventory (50 entries per section), strip markup and escape output, omit DB identity/credentials/paths/private fields and unrelated custom sections. Ordinary GET does not collect. Block WordPress HTTP API during collection, do not request directory-size scans, do not save or export snapshots. This is not a full native dump or a hard resource bound. For large inventories or custom callbacks native behavior can still be expensive.

References: https://developer.wordpress.org/reference/classes/wp_site_health/ ; https://developer.wordpress.org/reference/classes/wp_debug_data/debug_data/ ; https://developer.wordpress.org/reference/classes/wp_site_health/wp_cron_scheduled_check/ .

## Validation
Local PHP syntax, runtime contracts and native adapter/evidence tests passed. 63 Chromium fixture cases (seven views, three states, three widths) passed; simulated admin chrome and synthetic results, no live native service verification. The supplied custom CSS and pinned framework are unchanged. Existing WordPress integration matrix still requires adaptation to dedicated module routes and real native tests before main merge. No automatic server changes, frontend assets, new diagnostic tables or new external dependencies. Next: demo acceptance, full integration validation before main merge, then DIA-06.

## Consolidation checkpoint — 2026-12-04

The owner-approved refocus returns to DIA-05 and the original sequence. See [consolidation acceptance](DIA-05-consolidation.md); older demo-only test statements above are historical. The main-bound candidate adds dedicated real PHP and native Site Health HTTP integration, shared artifact review and prior main upgrade validation. The exact-head validation and main merge are complete; see the verified completion record.


[Main consolidation acceptance](https://github.com/UIBMS/WPInternals/pull/58) passed [9/9 jobs](https://github.com/UIBMS/WPInternals/actions/runs/47347967423) and merged v0.0.33, with actual PHP and native Site Health integration and prior main upgrade. See [completion](DIA-05-consolidation.md). Earlier demo-only statements remain historical.
