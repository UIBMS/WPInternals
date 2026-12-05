# UI-025 — Infrastructure-style Themes & Plugins inventory

Date: 2026-12-05 UTC. State: validated and merged; live acceptance pending; original roadmap milestone count 7/12.

## Owner decision and scope
Owner chose the existing Infrastructure presentation pattern and directed implementation, with focused HTML/CSS/browser validation rather than unnecessary PHP/database compatibility matrices. [Scope](../../docs/UI-025-component-disclosures.md). Regular Plugins and Themes inventory and retained detail now use full-width semantic records, responsive columns, native expandable names and recorded header declarations, visible state/version and existing maintenance controls. Other seven report layouts retain their previous structure. No new collectors, requests, maintenance actions, diagnostic changes, permissions, storage, frontend scripts or dependencies. Existing async administration, filters, pagination, sorting and mismatch states remain intact.

## Exact validation and merge
- [Main #118](https://github.com/UIBMS/WPInternals/pull/118), tested head b2fd57d6381d073db400e9285677d08870c6c2c2; [main CI 47527522519](https://github.com/UIBMS/WPInternals/actions/runs/47527522519), 2/2 applicable jobs passed. Merge 8ded3a422e20404397024cbeb82dc84431ee8d84.
- [Demo #119](https://github.com/UIBMS/WPInternals/pull/119), tested head 7325bba891bd33f7e6cff1dba54adb56a123d510; [demo CI 47527700084](https://github.com/UIBMS/WPInternals/actions/runs/47527700084), 2/2 applicable jobs passed. Merge b859384e1e7cc84f4105c2fdea5b674de6bbb177.
- [Browser evidence](https://github.com/UIBMS/WPInternals/actions/runs/47527522519/job/145697306815): 84 header layouts across three engines, 65 component layouts, 252 Chromium/Firefox/WebKit responsive component cases including expanded/collapsed inventory, and existing shared workspace regressions including 219 Infrastructure cases. [ZIP](https://github.com/UIBMS/WPInternals/actions/runs/47527522519/artifacts/15936040891), [browser screenshots](https://github.com/UIBMS/WPInternals/actions/runs/47527522519/artifacts/15936366610). Full PHP/WordPress/database matrix intentionally not repeated under the approved narrowly scoped presentation gate. Full compatibility is not claimed.
- [Pinned review 47527681554](https://github.com/UIBMS/WPInternals/actions/runs/47527681554) confirmed archive and previous recovery, exact source and 16 deployment tests. Source b2fd57d6381d073db400e9285677d08870c6c2c2; both merged product trees a9901fd4e4e4ba3fd73a3fe293d076eca5bf77a5. SHA-256 ebeba646261cb400009636243cdc49979392cda4406e50c8c8b450a16f14b919. v0.0.44 recovery source c59f41074d02334b415aef1496cf645f8ee0a658; SHA-256 f0ed5f27bb20763ebb420a25f9e77ea54f00655f7d0ce3b4a8cdae96999cef6e. Recovery archive is not a full server backup.

## Live acceptance
Deployment in_progress at checkpoint. Both software merges completed; [live run 47541604719](https://github.com/UIBMS/WPInternals/actions/runs/47541604719) is the authoritative pending acceptance. Last previously verified live build is v0.0.44, not a claim about the website mid-installation. Do not mark UI-025 live complete until the exact job confirms v0.0.45 installed, active, read-only acceptance and preservation.

## Next
Finish and verify the current UI-025 deployment; add the verified live acceptance record. Then prepare DIA-07 Frontend Diagnostics detailed scope separately for approval. WPDI-06 deferred. No new live scans, maintenance actions, schedule enablement, email, public release, physical-device or production certification.
