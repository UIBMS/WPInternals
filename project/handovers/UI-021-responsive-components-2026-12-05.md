# UI-021 — responsive component workspace correction

Date: 2026-12-05 UTC. Status: completed, validated, merged, deployed and live acceptance verified. Original roadmap milestone count 7/12.

## Owner decision and delivered scope

The owner identified mobile word/column fragmentation across Themes & Plugins and approved a workspace-wide correction aligned with the full UIBMS philosophy. [Scope](../../docs/UI-021-responsive-components.md). Narrow record geometry is the safe CSS fallback; actual container width governs desktop table enhancement. Preserve semantic table roles, labels, native form controls, permissions, report data, diagnostic and maintenance behavior. Keep the existing scoped UIBMS tokens. Technical identity and complete source timestamps use native disclosures. The plugin and asset version are 0.0.41. No additional layout runtime, provider requests, diagnostic actions, or frontend assets introduced.

## Exact validation and merge evidence

- [Main PR #104](https://github.com/UIBMS/WPInternals/pull/104); tested head 1597900cace010c0e0fce49fb7a3ef5db30e82bb; main merge e3ce5a01f84a22f2853c77d937da3a1ba514ede8; [Foundation CI 47507817659](https://github.com/UIBMS/WPInternals/actions/runs/47507817659) 9/9, all four WordPress/PHP/database integrations and the extended browser/native review passed. [Installable ZIP](https://github.com/UIBMS/WPInternals/actions/runs/47507817659/artifacts/15926823507); [browser artifacts](https://github.com/UIBMS/WPInternals/actions/runs/47507817659/artifacts/15927523428).
- Earlier candidate had a fragmented intermediate-width column heading; corrected source was revalidated rather than weakening the geometry assertion. Draft-only validation was skipped; the final ready-for-review exact-head run passed. [Final browser job](https://github.com/UIBMS/WPInternals/actions/runs/47507817659/job/145636046012) records 65 existing component layout cases and 252 new UI-021 layout cases across Chromium, Firefox and WebKit, including narrow records, nested panes, word-range geometry, native semantics, desktop tables and native targets. Mobile WebKit emulation is not a real iPhone test or assistive-technology certification.
- [Demo PR #105](https://github.com/UIBMS/WPInternals/pull/105); tested head e11a21acc96cbff5febc2e6bc4f1b8bdd3487b57; [Foundation CI 47508216190](https://github.com/UIBMS/WPInternals/actions/runs/47508216190) 8/8; [pinned archive review 47507876277](https://github.com/UIBMS/WPInternals/actions/runs/47507876277), 16 deployment tests passed; demo merge 39d87a06a90230cd516d53d5d6cb72715904c15e.
- Both merged product trees equal 28a16dfa9fa56c0c31b3e67b34d4293c28bf9569. Pinned v0.0.41 ZIP source 1597900cace010c0e0fce49fb7a3ef5db30e82bb, SHA-256 524ad43b112492a7133104418cdd7b4e4dcc169695129488618b1223f02b2089. Previous v0.0.40 recovery source 038b699d64f6093bebe048996c505f225b328f94, SHA-256 d4c1168df35a66dfec5d47072bf5c60b957f9f8db6018cd7f0e29699b752afaf. Recovery archive is not a full server backup.

## Live acceptance

[Deployment run 47508522129](https://github.com/UIBMS/WPInternals/actions/runs/47508522129), [job 145638211591](https://github.com/UIBMS/WPInternals/actions/runs/47508522129/job/145638211591) succeeded for exact demo merge. Observed v0.0.40 at 10:16:57 UTC, replacement confirmed, v0.0.41 installed at 10:17:48 and active at 10:17:49. At 10:18:28 UTC: DEPLOYMENT VERIFIED: btcy.eu WP Internals 0.0.41. All nine grouped component routes, maintenance and advisory controls, manual history, existing diagnostic routes, Settings, exact deployed CSS, public homepage and active dashboard verified. Existing authorized read-only Infrastructure snapshots passed. Saved schedule profiles (three, zero enabled, zero nondefault intervals), digest disabled, notification preference and prior visible inbox controls unchanged. No Automation action, third-party maintenance or new live advisory request submitted. The live acceptance verifies deployed assets/routes, not a physical mobile device rendering.

## Next action

UI-021 complete. Keep the responsive regression permanent. Prepare DIA-07 Frontend Diagnostics detailed scope separately for owner approval; no new batch or public release authorized. Wider real hosting compatibility and physical-device/assistive-technology review remain separate.
