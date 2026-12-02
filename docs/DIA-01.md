# DIA-01 — administration foundation

Candidate version 0.0.2. Not a public release. The site-level WordPress menu appears only for users with manage_options. Ordinary frontend requests short-circuit after is_admin(); AJAX, network admin and user admin do not register this dashboard. Menu registration and rendering independently check capability; styles enqueue only on the exact native page hook. No admin class is loaded on ordinary public requests. The page has no forms, actions, diagnostic runs, settings writes, custom tables, REST endpoints, cron, JavaScript or network dependency.

The dashboard explicitly shows Not verified, no diagnostic run, plain-language planned module descriptions, and a native details disclosure of reported software versions. Future modules are not active links or fake health metrics. Native WordPress notices and menu remain outside the UIBMS root. Automatic light/dark follows browser preference; the small scoped admin bridge addresses the unlayered WordPress cascade and preserves a usable fallback when newer CSS features are unavailable.

Framework: exact scoped minified UIBMS CSS distribution from [05aafa60b114](https://github.com/UIBMS/UIBMSCSS/tree/05aafa60b114cfd74db8cfa701a838b96cdbf956), 46,541 bytes, MIT notice included, SHA-256 verified by the PHP test. Source metadata lives with the asset. No CDN, @import or remote font. Bridge uses framework spacing, radius, border, surface and target tokens, derives surface padding and nested inset radii; no hardcoded per-component geometry profiles. Browser appearance, real device behavior and full WCAG AAA compliance are not certified by these tests.

## Validation

- Isolated PHP 7.4–8.5 lint, no public module load/output, direct-access guards, bootstrap microbenchmark, exact vendored CSS checksum, mocked admin contract (site/AJAX/network/user, permission denial, exact screen hook, escaped runtime facts, local styles, no mutation controls).
- Four real WordPress/database integration jobs install the same checksummed ZIP, exercise active/inactive public pages, compare boot-query parity, check no public admin class or attributable WP HTTP call during boot, confirm no public assets, and log in over HTTP as administrator and subscriber. Assert dashboard/asset scope, served CSS byte parity, anonymous redirect and subscriber denial. No production data.
- The package version comes from the plugin header; one ZIP per batch. Existing digest-locked eight-job CI remains; no image rebuild for this batch.
- Real-browser layout/contrast/keyboard/assistive technology testing and full paired frontend overhead measurements remain necessary before release-level claims. Current tests validate server-rendered semantics and scope, not comprehensive accessibility or performance certification.

No product decision, diagnostic engine, storage schema or edition policy is changed. DIA-02 introduces diagnostic contracts and storage after DIA-01 acceptance.

## First validation and targeted local browser checks

The first run [46965031249](https://github.com/UIBMS/WPInternals/actions/runs/46965031249) passed packaging and isolated PHP checks. All four HTTP jobs failed due to a malformed shell test generated during implementation (not evidence of a plugin defect). Corrected the shell script, added local Bash syntax verification, and moved a syntax gate into the existing package job before matrix fan-out. Revalidate the exact fixed commit; no test removed.

The first build artifact was independently downloaded, ZIP checksum verified, pinned CSS SHA-256 verified and isolated PHP 8.4.24 admin tests passed. Local Chromium 144 render fixture using the actual packaged dashboard markup and styles (not a full WordPress browser session) passed 320, 768 and 1440 px in both light and dark. Checked no horizontal overflow, 44 px disclosure target, keyboard open, settled details content, unchanged mock surrounding chrome, derived panel/inset geometry and sampled text contrast (light 17.93:1 and 7.81:1, dark 17.83:1 and 10.34:1). Reproduce with `python3 tests/browser-check.py --chromium /usr/bin/chromium` on a machine with PHP, Chromium and Python Playwright installed. No browser dependency added to the plugin or standard CI images. These are targeted checks, not a complete WCAG AAA, real-admin cross-browser or assistive technology audit.
