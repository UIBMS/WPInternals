# WPDI-03 — Scanner correction and acceptance checkpoint

Date: 2026-12-04. Scope: owner-authorized live demo troubleshooting and corrective promotion only. Main remains unchanged at 9a5efed85868097f4d81c0049ff8bedeee5f83b1. DIA-05 formal main integration remains outstanding.

## Root cause and correction

[Original live reproduction](https://github.com/UIBMS/WPInternals/actions/runs/47316730024) confirmed native Quick check 11/11 and unchanged saved session, but asynchronous Next step failed. [Transport probe](https://github.com/UIBMS/WPInternals/actions/runs/47317182373) timed out because it expected a request to the correct endpoint. [DOM endpoint probe](https://github.com/UIBMS/WPInternals/actions/runs/47319365484) confirmed the hidden WordPress action input shadowed form.action; getAttribute('action') resolved the correct admin-post.php endpoint and the same authorized request saved exactly one step with HTTP 200. No permission, nonce, transport encoding, security protection, storage schema or backend scanner changes.

[PR #48](https://github.com/UIBMS/WPInternals/pull/48) fixes native form attribute access, keeps the same-origin HTTP(S) guard and existing native fallback, increments plugin/asset version to 0.0.31, and requires exact WordPress POST destination in regression fixtures, including real loopback server and named-property collision. Prior broad fixture routing accepted an invalid URL, a validation gap. Live browser verification now covers Quick, existing-session preservation, explicit automatic start, manual continuation, pause/resume and durable fresh eight-stage completion.

- Reviewed source: 1d3ee9e8e30f5051f2cc1a9585cbe3e2fcee71c0
- Exact promotion head: 26c1f68ae19223e0b24b4f065d32b5fc7aac4758
- Software merge: 03a0f8380085817312acff7c525e4ae7538fa82f
- Unchanged plugin tree through both promotions: ecd404c6a6ae9e1c874decabde906bbc12a7ce3a
- Reviewed ZIP SHA-256: 496a4ed1780142f7d7aa0c0be84d911effe81ab684262e2eacec371a0bfb7ede
- [Exact-head Foundation](https://github.com/UIBMS/WPInternals/actions/runs/47320220877) 8/8, [browser/recovery review](https://github.com/UIBMS/WPInternals/actions/runs/47320211534) 299 Chromium cases and 19 cache protocol/UI cases; previous v0.0.30 and all pinned recovery archives verified.

## Deployment and live evidence

[Deployment run](https://github.com/UIBMS/WPInternals/actions/runs/47320790571) verified installation, activation, public homepage, exact deployed assets and admin report routes at 10:59:16Z. Overall workflow failed after successful installation because ubuntu-latest resolved to Ubuntu 26.04, unsupported by pinned Playwright 1.57.0.

[Supported Ubuntu 24.04 live run](https://github.com/UIBMS/WPInternals/actions/runs/47321098771) confirmed authenticated Quick 11/11 and existing session preservation. Both preserved and fresh Deep scans reached durable complete phase: 8/8 stages, 53 saved steps, 3750 filesystem paths each, two unavailable stages each. Automatic initiation, pause, manual advance, resume all exercised; 106 scanner POSTs, 102 captured successful JSON, zero wrong endpoints, failed POSTs or script errors. The test rejected two terminal response bodies not captured as JSON during reload; do not label the full workflow passed. Completion is not evidence that all diagnostic sources were available. No raw credentials, session identities or account evidence logged.

Owner subsequently reported scanner seems to work and requested continuation to the next milestone. This is owner functional acceptance, separate from the outstanding strict automated gate.

## Workflow correction

[PR #49](https://github.com/UIBMS/WPInternals/pull/49) pins Ubuntu 24.04 and observes parsed response JSON before navigation, requiring every HTTP 200 scanner POST to have a successful decoded response and each terminal response to agree with the durable saved completion. No plugin source edits. Exact head ca1f1e46ea1c7c97f2430cef3ad27696d581fc4f passed [Foundation 8/8](https://github.com/UIBMS/WPInternals/actions/runs/47321737174) and [browser/recovery review](https://github.com/UIBMS/WPInternals/actions/runs/47321728760). Merged at 7704863c6b672d69c179389507117e7c151ee2d0. [New exact merged demo rerun](https://github.com/UIBMS/WPInternals/actions/runs/47322329758) in progress at this checkpoint. Check conclusion and logs before marking strict automated live acceptance complete; if failed, retain the actual evidence and investigate. Do not start a parallel live scanner run or replace an active owner session.

## Next milestone

WPDI-04 — Cron execution monitoring, proposed scope awaiting explicit approval. Current cron inventory is bounded and on-demand, observes scheduled, recurring, overdue, frequent and duplicate-time events plus configuration flags; it cannot prove actual execution. Design a native-first, evidence-based extension without automatic execution, rescheduling, default frontend hooks or unapproved persistent instrumentation. Distinguish inventory, scheduler configuration, measured execution and unavailable evidence. Any canary, execution history, optional observer or scheduled collection requires explicit scope and validated resource/privacy budgets. Retain all ten approved principles and exact-head gates, PHP 7.4 support, demo-only scope and main consolidation boundary.

## Final acceptance closure

[Exact merged demo rerun](https://github.com/UIBMS/WPInternals/actions/runs/47322329758) completed successfully. Fresh Deep 8/8, 53 saved steps, 3,750 paths, two unavailable stages, 52 successful decoded JSON responses, one terminal JSON matching durable completion, zero failed POSTs/wrong endpoints/script errors. Owner subsequently approved WPDI-04 and its isolated test. No remaining WPDI-03 acceptance blocker.
