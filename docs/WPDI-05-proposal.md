# WPDI-05 — Internal WordPress function tests (approved scope)

Status: owner approved the complete scope on 2026-12-04, including both separately authorized isolated probes and live demo verification. Date: 2026-12-04.
Baseline: verified WPDI-04 demo v0.0.32; candidate target v0.0.33. Completed on the demo 2026-12-04; main and the formal DIA-05 checkpoint remain unchanged.
Sources: [principles](../project/PRINCIPLES.md), [roadmap](../project/ROADMAP.md), [WPDI-04 completion](../project/handovers/WPDI-04-2026-12-04.md), [CI policy](../project/CI-POLICY.md).

## Purpose

Distinguish a function's existence/configuration from an observed successful, bounded native operation in the current site context. Reuse existing database connectivity and native Site Health REST, loopback and WordPress.org tests; link their saved results with original timestamps and scope, do not duplicate them or run them automatically. Preserve the existing 13 categories, Quick 11 checks, Deep eight stages and legacy session plans. Ordinary Quick/Deep only observe configuration. No new active test on GET or page visit.

## Approved local suite

Within the existing Internal functionality category, an explicitly selected Custom check or dedicated native POST button performs a fixed allowlist of local tests using synthetic, small, non-user-derived fixtures:

- Native JSON and serialization: verify round-trip of fixed small typed data; never unserialize arbitrary input or stored values.
- Text and HTML processing: test the native sanitization/escaping functions on inert controlled text; validate bounded safety and round-trip invariants, not theme-specific rendering.
- Block content and shortcode parsing: parse a fixed small paragraph/heading block sample, verify structure and serialization; parse fixed shortcode attributes only. Never render dynamic blocks, run arbitrary shortcodes or invoke arbitrary hooks.
- Native URL and date/time utilities: test fixed synthetic URLs and an explicit fixed timestamp/timezone without requesting an endpoint or changing site settings. Avoid locale-specific brittle string expectations.
- Native option/content metadata access: bounded reads of selected non-sensitive configuration and native post-type support; no raw values, content, identifiers, private options or unbounded enumeration retained. Treat legitimate overrides or unavailable metadata as limited evidence, not proof of failure.

Use the existing diagnostic result contract and cooperative local budgets (500 ms / 20 diagnostic queries / 1 MiB added memory target per invocation; caps between checks, not a hard interruption guarantee). Fixed test IDs, typed results, compact durations where observed, scope, source, timestamp, prerequisites, and actionable explanations. No arbitrary function names, user-defined code or external URLs. Isolate exceptions and unavailable prerequisites; do not make a misleading global health score or general WordPress functionality claim.

## Approved separately authorized tests

These are not part of Quick, Deep, or the default local suite. Each has a separate explicit POST, capability/nonce, fixed scope, bounded execution, and independently saved result.

- Native object cache round-trip: add a random collision-resistant synthetic key in a dedicated non-global WP Internals group, read and compare, delete only the exact owned key in cleanup, with a short expiry requested (60 seconds; actual backend expiry support not assumed). Never overwrite application keys, enumerate cache contents, change configuration or flush caches. Report cleanup failure explicitly. Same-request observation proves only the tested API path, not cross-request persistence or the health of Redis/Memcached.
- Native media editor: decode and resize one small fixed image shipped as a read-only test fixture via the native image-editor API. No upload, media attachment, output file save, regeneration or user media access. Respect missing editor/format support and cooperative resource limits; do not treat lack of optional support as failure. A successful in-memory transform does not prove uploads, filesystem writes, all formats or large-image handling.

The owner explicitly approved the local suite and both isolated tests; each probe remains individually triggered by an authorized POST.

## UI, storage and safety

Retain existing UIBMS-scoped compact grouped report, native controls, keyboard access and available-first evidence. Separate configuration, actual test results and links to existing diagnostic modules; show never tested, restricted, not verified, observed success, observed mismatch and any cleanup failure clearly. No automatic repair. Fixed site-local bounded latest/last usable report slots via existing $wpdb storage conventions, separate from regular scan findings; propose at most 2 report slots for the local suite and 1 latest slot for each separately approved probe, <=16 KiB each, fixed test IDs only, no raw fixtures, private values, paths, credentials, exception strings or user identities. GET reads saved evidence only, no scan or storage creation. Preserve prior usable local result when a run is incomplete. Explicit POST authorization with manage_options and multisite super-admin boundary for new functional tests; capability/nonce negative tests, no automatic changes to scanner sessions. No plugin frontend assets, diagnostic SQL or network requests on ordinary visitor requests; no scheduled monitoring, public endpoint, global debug instrumentation, arbitrary callback execution, new external services or mandatory dependencies.

Exclude actual email delivery, uploads/attachment creation, live content mutations, password/login tests, filesystem writes, database write tests, cache flushing, rewrite-rule regeneration, HTTP requests beyond existing separately authorized Site Health controls, and all repairs. Defer those to separately proposed and approved scopes.

## Validation and release

Only begin software work after specific scope approval. Mandatory exact-head Foundation eight-job matrix (including WordPress 6.4 / PHP 7.4 and supported modern PHP/WP and both database families), disposable WordPress integration tests, targeted Chromium/real admin route review, preservation of prior scanner regressions, negative authorization/nonce/method tests, fixture size and privacy checks, unavailable/exception/partial-budget cases, stable bounded report storage and public bootstrap isolation. For approved cache/media probes, verify isolated operations and non-interference in disposable CI first; live demo probes require explicit authorization within this approved scope. Validate exact release ZIP/tree and v0.0.32 recovery, then merge demo only, verify deployment, update all handovers. Do not equate fixture results with full runtime/hosting coverage. No public release or main merge authorized.

## Deployment completion — 2026-12-04

Approved scope [PR #53](https://github.com/UIBMS/WPInternals/pull/53); implemented and merged in [PR #54](https://github.com/UIBMS/WPInternals/pull/54). Exact promotion [Foundation 8/8](https://github.com/UIBMS/WPInternals/actions/runs/47335024528) and [305 browser + 19 protocol/UI cases, positive native GD and recovery review](https://github.com/UIBMS/WPInternals/actions/runs/47335015978) passed. [Demo deployment and live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47335533370) concluded success, active v0.0.33 verified at 12:35:59Z; Quick 11/11 and scanner fingerprint preserved, seven local operations (six successful and one informational), cache round-trip with exact-key cleanup and external cache active, media resize observed at 12:36:19Z. All probe report slots complete. This proves only bounded native operations in the observed context, not persistent cache health, upload or full media capability. No production/main release authorized. See [handover](../project/handovers/WPDI-05-2026-12-04.md).
