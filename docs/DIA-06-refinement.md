# DIA-06 refinement — grouped component diagnostics, native maintenance, advisory intelligence

Owner approval: 2026-12-05, following the live v0.0.39 screenshot and selection of HTML design A. Implement the complete agreed refinement, retaining all ten foundational decisions, GEO-002, UI-019, mandatory CI and approved deployment-preservation policy. Original DIA-06 is completed at 7/12; do not advance to DIA-07 until the refinement is accepted.

## A — Grouped sidebar and geometry

Use a single scoped neutral panel, four logical groups (Inventory, Assessment, Maintenance, Inspection), semantic native links, real icon/label/chevron tracks, keyboard focus, active state independent of color, no word fragmentation. Fix the root cause: DIA-06 links used the 24px icon track for text. At small widths switch to intrinsic stacked layout. Test actual labels at 320, 390, 768, 1195 and 1440 widths in all retained/restricted states, not merely document overflow. Keep the eight existing categories, routes, access, history, retained-only GET, native POST and existing result semantics.

## B/C — Native auto-update preferences and confirmed updates

Use native WordPress policy, capabilities and filesystem restrictions; multisite requires network authority. Verify the retained component identity/version against fresh native metadata at action time. No generic arbitrary package URLs, automatic installs or new scheduling engine. Display saved native per-component preference separately from effective policy, explicit authorized controls, confirm exact target/version and revalidate the cached update offer. Individual and bounded sequential bulk actions stop on unconfirmed failure; do not promise recovery beyond native support. Never automatically update this plugin through its own maintenance controller. Explicit check for updates uses native WordPress APIs only and discloses outbound metadata. Do not execute live component maintenance or enable preferences in deployment testing.

## D — Plugin/theme vulnerability checks

Extend existing WPDI-01 provider architecture. WPVulnerability public slug endpoints, strict stable-version range and product identity matching, bounded HTTPS/no redirects, explicit manual scan, local retained results, source freshness and coverage. NVD core CPE query is not a plugin/theme query. Use CVE references for supplementary manual verification; Wordfence and Patchstack manual links/attribution, no full Wordfence feed or credentials distributed. Unsupported/custom/ambiguous identities, stale/malformed/partial/null response and missing range cannot become clean results. No malware scan, exploit test, scheduled/background requests or frontend changes. Validate providers with disposable HTTP fixtures; no new live vulnerability lookup without explicit authorization. 

## E — Acceptance

Target development v0.0.40, exact-head package/browser/native integration gates, existing lifecycle protection, preserve prior reports and settings, pin reviewed package/recovery on demo; live GET-only verification and synchronized handovers. Do not mark unimplemented or unverified stages complete.

## Acceptance completion — 2026-12-05

Implemented, validated, merged and deployed v0.0.40. [Main #100](https://github.com/UIBMS/WPInternals/pull/100), [demo #101](https://github.com/UIBMS/WPInternals/pull/101), [main CI 9/9](https://github.com/UIBMS/WPInternals/actions/runs/47496594662), [demo CI 8/8](https://github.com/UIBMS/WPInternals/actions/runs/47496889716), [pinned review](https://github.com/UIBMS/WPInternals/actions/runs/47496818900), [live verified](https://github.com/UIBMS/WPInternals/actions/runs/47497285225). See [full handover](../project/handovers/DIA-06-refinement-2026-12-05.md) for test corrections, immutable identity, scope and limitations.
