# Core polishing — verified main correction

Date: 2026-12-04. Owner requested finishing and polishing the approved existing WordPress diagnostics before DIA-06. [Source review and checklist](CORE-final-acceptance-2026-12-04.md); [PR #61](https://github.com/UIBMS/WPInternals/pull/61) documentation and [PR #63](https://github.com/UIBMS/WPInternals/pull/63) demo documentation sync. No scope expansion or new live test authorization inferred.

## Exact software evidence

- [PR #62](https://github.com/UIBMS/WPInternals/pull/62) merged to main: 6d93d1a080bd727ecccc7c77a652d4986992eb4f. Tested head b9edd6d081327715785534eb8eb277b2ff52ab13; plugin tree 2d5682d39c85c6507ab0a03c3e06e242fcafdb31.
- [Foundation and extended review](https://github.com/UIBMS/WPInternals/actions/runs/47351671770): 9/9 success at exact head. Four real WordPress/PHP/database integrations including WP 6.4/PHP 7.4 and WP 7.1.5/PHP 8.3–8.5; PHP 8.0–8.2 lint/bootstrap. Native GD and v0.0.7 upgrade preserve prior evidence/schema/reserved event. No incremental public bootstrap queries, no unexpected public admin classes/assets or attributable boot HTTP. Pinned fixture files unchanged.
- [Installable ZIP](https://github.com/UIBMS/WPInternals/actions/runs/47351671770/artifacts/15850732560), exact tree bytes verified; outer artifact SHA-256 66dc7262616f9c9e44c0330cd70cd2f720386dd3270252d9a1488c1afd0238d8 (not the inner plugin ZIP digest). [Browser artifact](https://github.com/UIBMS/WPInternals/actions/runs/47351671770/artifacts/15850738338): 308 cases, including three new Core polishing layouts; 19 local cache protocol/UI cases. All existing regressions passed.

## Corrections

- Integrity cap: distinguish exactly full directory from an over-cap directory with remaining entries, including the slice boundary; report partial coverage independently of warning severity. Retain last usable result behavior.
- Quick/Deep unavailable counts: count partial Cron/permission evidence even alongside an observed warning. Integrity stage completeness uses coverage rather than severity.
- URLs: production HTTP-only configuration requires attention; local HTTP-only remains information. Active assigned-page publication/protection observations are separate from existence; unused static assignments do not warn on a posts front. This is local configuration, not reachability/TLS.
- Permissions: explain other-readable config mode without claiming external access; distinguish unreadability/unknown metadata from verified mode observation.
- UX: preserve allowlisted selected category across Custom check/native continuation/cancellation; explicit evidence sources; authority-gated related native Site Health and installation-wide report links; incomplete integrity indicator.

Deterministic tests cover exact cap versus over-cap, local URL environment/assignment cases and config mode; disposable WordPress integration covers simultaneous Cron warning/partial counts and real selected-category POST, including invalid choice rejection. Browser fixture source label corrected before final CI. Connector operation-limit issue resolved by smaller commits. No resulting runtime blocker.

## Remaining gate

Main v0.0.34 is validated, not deployed. Last verified demo v0.0.33, demo documentation merge 9944a2e08fe15fda570fbceb7da65247a6e49703; no active live scan, deployment or other site change occurred in this correction. Promote exact product tree only with the normal recovery/validation gate, then obtain separately authorized final live acceptance. Old reports are unchanged; new scan evidence is needed to verify corrected live counts. Real hosting/multisite/accessibility/performance/public-release gates remain distinct. Prior two unavailable Deep stages were not resolved merely by passing CI. Permission unreadability and mixed-warning integrity stage counts are covered by isolated logic/regressions, not new live tests. Keep all 13 categories, 11 Quick checks and eight Deep stages (legacy seven); no new feature scope, schema, external destination or scheduled work. WPDI-06 deferred. DIA-06 starts only after final Core acceptance and scope approval. Original completed batches remain 6/12.
