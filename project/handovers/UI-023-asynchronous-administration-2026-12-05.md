# UI-023 — Universal asynchronous administration

- Date/time: 2026-12-05, live accepted at 11:54:59 UTC.
- Status: complete; validated, merged, deployed and verified.
- Repository: UIBMS/WPInternals; main and demo/btcy-eu.
- PRs: [#110](https://github.com/UIBMS/WPInternals/pull/110), [#111](https://github.com/UIBMS/WPInternals/pull/111).
- Exact validated main head: `4014f482e9acccb8ee518b363212cc76b63adb55`; demo head: `334a5dd34a5a10e17d98e94bc5a5461c241f3a3e`.
- Software merge commits: main `c72873c5077d5038e92f29213fc26a0d4539f699`, demo `b9b54907a279bbe10cf90fa43b4fec75e0c9cc15`.

## Approved requirements and decisions

Owner requested asynchronous reloading across the entire plugin, then explicitly authorized merge and website update after checks passed. Follow DEC-02/04/05/08/10, ENG-001–004/011/013, ARC-001–014, UX-007–012, GEO-002 and CI-014. Keep the existing PHP server rendering, native authorizations, scoped assets, Design C and separately approved visible Infrastructure live default. No new automatic diagnostics, repairs, updates, schedules, mail, dependencies or frontend hooks. [UI-023 scope](../../docs/UI-023-asynchronous-administration.md).

## Work completed

- Added `wp-internals/src/Admin/Navigation.php` and `wp-internals/assets/js/navigation.js`: authenticated native screen fragments, same-origin URL allowlist, bounded no-cache responses, exact version, capability and navigation nonce checks, native action completion, persistent header/footer and WordPress chrome, history, focus, cancellation of superseded reads and explicit error/native fallback. Existing native action-specific guards remain authoritative. No automatic POST replay.
- Updated Menu, Dashboard, ComponentActions, Automation and the three scoped JavaScript controllers (core-scan, infrastructure, component-advisory) to preserve existing contracts and dispose listeners/timers when leaving a workspace. Already accepted server-side work may finish; no additional continuation should begin on a detached workspace.
- Extended screen-only asset and HTTP integration contracts, added `tests/navigation.php` and `tests/review-navigation.py`, retained legacy compatibility and existing cross-engine geometry tests. Corrected old Design C collapsed-filter assertion by testing both the closed and expanded state. No tests disabled.
- Demo deployment verifies navigation asset bytes, all ten authenticated read-only native screen fragments, all previous required checks and preference preservation. Both branches retain identical product tree.

## Validation evidence

| Check | Result | Evidence |
|---|---|---|
| Main exact-head Foundation CI | 9/9 | [9/9 main](https://github.com/UIBMS/WPInternals/actions/runs/47515986676) |
| Demo exact-head Foundation CI | 8/8 after retry | [8/8 demo](https://github.com/UIBMS/WPInternals/actions/runs/47515629861) |
| Credential-free exact package, recovery and 16 deployment tests | Passed | [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47515576660) |
| Browser review | New navigation interaction fixture; 65 component and 252 Chromium/Firefox/WebKit responsive component cases plus previous regressions passed | [Job 145661567923](https://github.com/UIBMS/WPInternals/actions/runs/47515986676/job/145661567923); [browser artifact](https://github.com/UIBMS/WPInternals/actions/runs/47515986676/artifacts/15931515980) |
| Native compatibility | Four WordPress/PHP/database environments, including WP 6.4/PHP 7.4 and WP 7.1.5/PHP 8.3–8.5; permissions, multisite, native updates, saved records, Automation and upgrade regressions | Main and demo CI above |
| Installable ZIP | Verified | [Artifact 15930289023](https://github.com/UIBMS/WPInternals/actions/runs/47515986676/artifacts/15930289023) |
| Live | Installed 11:54:15, active 11:54:16, final verified 11:54:59 UTC | [live acceptance](https://github.com/UIBMS/WPInternals/actions/runs/47516732355), job 145663830255 |

Earlier CI failures were the former no-JS Overview assertion, use of Python in the pinned PHP-only test images, and the Design C hidden filter assertion. All corrected, with full checks retained. Demo PHP 8.3/MySQL multisite current-site report assertion initially failed despite passing main; successful rerun on unchanged candidate. No CI bypass in UI-023.

Pinned archive source `3d428b1281e0af59503cfe17db0e1d22dbf2a538` (final main head differed only in browser-test correction), product tree `2e304b8703f9eb3db65a5077bfe12f4317b523e3`, SHA-256 `df2595e3ebcb46272ca778e846a72977841a4e8b27c6c2362a16c6ef18fdc5b5`. Recovery v0.0.42 source `2cfa4b7f54c171e3610712dad9eccb403acf3150`, SHA-256 `949b37571d31024896d19a40fbc29f6360bf3040e43c34e263bdfb4f3e65bec9`. Known prior development ZIP, not full server backup.

## Prior UI-022 checkpoint reconciliation

UI-022 v0.0.42: owner-selected Design C compact cards, [main #108](https://github.com/UIBMS/WPInternals/pull/108), [demo #109](https://github.com/UIBMS/WPInternals/pull/109), [package-only preflight](https://github.com/UIBMS/WPInternals/actions/runs/47512959199), [live verification](https://github.com/UIBMS/WPInternals/actions/runs/47513073235) at 11:12:37 UTC. One-time owner-directed full-CI exception; no full compatibility pass claimed for v0.0.42. Retained native controls and preferences. [Scope](../../docs/UI-022-compact-component-cards.md). Design C retained and its browser regressions subsequently validated on v0.0.43. The prior owner-authorized exception was specific to v0.0.42, not a permanent modification to CI policy. This handover reconciles the stale v0.0.41 status/roadmap.

## Live safety, limitations and next action

Native in-place replacement confirmed v0.0.42 before installation. Ten native screen fragments and exact navigation JS bytes verified, nine component routes, retained manual history, previous core/health/settings routes, read-only authorized infrastructure samples and public homepage verified. All three schedule profiles were disabled with default intervals; digest disabled, severity preference and prior visible inbox controls unchanged. No live maintenance, diagnostic run, external vulnerability scan, Automation submission or email. Mutation and navigation lifecycle tests ran in isolated fixtures; no interactive live-browser or physical iPhone certification. No production-wide compatibility/performance or full accessibility certification claimed.

No outstanding UI-023 acceptance blocker. Original milestones remain 7/12. Next: prepare detailed DIA-07 Frontend Diagnostics scope for separate owner approval; WPDI-06 deferred. No new active live tests or public release without explicit authorization.
