# UI-025 — Infrastructure-style Themes & Plugins inventory

Owner requested the clean Infrastructure pattern (recorded summary, compact rows and native expandable details) after UI-024, then directed implementation. Candidate v0.0.45; presentation only. The first refinement applies to regular Plugins and Themes inventory and retained detail; special, advisory, compatibility, dependency, update, filesystem and ownership reports retain their existing layouts pending any further approved change.

- Use existing recorded summary facts; no synthetic counts, unrecorded descriptions, performance or advisory claims. Category icon and summary metrics use the existing restrained UIBMS design tokens.
- One full-width semantic record list at every width, readable component name, activation state and installed version, existing observed theme facts/issues, existing action controls. Native title disclosure reveals technical identity on demand; no duplicated controls or new runtime JS. Real report container width governs additional columns; narrow records stack.
- Preserve existing selection, pagination, sorting, incomplete/mismatched retained reports, authorizations, native update preferences, review/confirmation and asynchronous navigation. No new data collection or automatic scans, updates, schedules, mail or frontend overhead.
- Retain all existing cross-engine text/target/overflow and native table tests. Inventory intentionally replaces prior multi-column card expectation with single-list and disclosure geometry; other report layouts keep existing assertion. Verify expanded and collapsed identity, maintenance controls, responsive rows and all existing workspace regression tests.
- Run exact-head focused presentation CI (ZIP, syntax, Chromium/Firefox/WebKit and shared browser suite), no full compatibility matrix for this scoped markup/CSS candidate. Promotion requires pinned package/recovery and read-only live acceptance; no deployment before gates pass. No physical device or full production certification claim.

After verified promotion, update project handover; original milestones remain 7/12 and DIA-07 is next for separate scope approval.
