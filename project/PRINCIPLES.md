# WP Internals by UIBMS — approved project specification

Status: ten foundational decisions approved, product renamed from UIBMS Diagnostics. This document consolidates the approved direction; implementation and compatibility claims remain subject to testing. New product decisions require explicit owner approval.

## Identity

- Name: WP Internals by UIBMS.
- Repository target: UIBMS/WPInternals; slug/text domain: wp-internals; namespace: `UIBMS\WPInternals`.
- Mission: help website owners understand, diagnose, repair and optimize WordPress in plain language without unnecessary overhead.
- Intended first public alpha: 0.1.0. Foundation build: 0.0.1 (not a public alpha).
- Boundaries: diagnostics, optimization, remediation and independent evaluation of existing cache technologies. No page/object/browser cache engine, CDN, minification/asset combination or image compression engine. Not a general-purpose WordPress management suite. No dependency on a UIBMS theme, cloud connection, root, SSH or extra services.

## Approved decisions

| ID | Choice | Binding direction |
|---|---|---|
| DEC-01 | C | Diagnostics, optimization and remediation; not caching. |
| DEC-02 | B | Adaptive, performance-first: on demand initially, bounded scheduled work and optional sampling later. |
| DEC-03 | A (revised) | Backward compatibility with Upgrade Advisor; WP 6.4+, PHP 7.4+, legacy databases detectable/best effort, subject to tests. |
| DEC-04 | B | One installable plugin, independent modules, conditional loading and optional future cloud processing. |
| DEC-05 | C | Guided dashboard inside WP admin, UIBMS CSS/GEO-002, simple explanations and expandable technical detail. |
| DEC-06 | C | Evidence-driven, environment-aware diagnostics and historical comparison progressively. |
| DEC-07 | B | Initial core, database, PHP, themes/plugins, frontend, optimizer, safe repairs, upgrade guidance and reports. |
| DEC-08 | B | User-controlled repairs and optimizations; explicit approval, verification and recovery safeguards. |
| DEC-09 | A (revised) | Dedicated MySQL/MariaDB tables using existing `$wpdb`; no SQLite/JSON engine initially. |
| DEC-10 | B | Structured batches; mandatory CI, review, packaging and acceptance before merge/release. |

## Permanent engineering principles

The identifiers below follow the approved ENG, ARC, COM, UX, REM, DATA and QA families. Diagnostic methodology is recorded under DIA-METHOD to avoid collisions with batch IDs and earlier discussion identifiers. Earlier requirements remain applicable through these consolidated rules; this identifier clarification is editorial, not a feature change.

### ENG — performance-first

| ID | Requirement |
|---|---|
| ENG-001 | Extreme lightweight runtime; measure the plugin itself. |
| ENG-002 | Native WordPress APIs first. |
| ENG-003 | Independent modules, loaded and executed only when needed. |
| ENG-004 | Zero frontend CSS/JS by default. |
| ENG-005 | Zero additional diagnostic DB queries/writes on ordinary unsampled frontend requests in default mode; optional settings/instrumentation measured separately. |
| ENG-006 | Zero blocking external API requests during frontend rendering. |
| ENG-007 | Shared hosting is first-class. |
| ENG-008 | Evidence-backed findings, not guesses. |
| ENG-009 | Safe, reversible modifications wherever technically possible. |
| ENG-010 | Local functionality remains independent of cloud availability. |
| ENG-011 | No unnecessary external dependencies. |
| ENG-012 | Permanent performance regression testing. |
| ENG-013 | Privacy and security by design. |
| ENG-014 | No caching engine. |
| ENG-015 | Graceful degradation with restricted capabilities. |

Performance targets: median added execution time under 1 ms and added PHP memory under 1 MB in default mode; no frontend assets or diagnostic queries; no blocking network calls. These are engineering budgets, not measured production claims. Bound scheduled batches by time, query count, memory, storage, and job overlap; stop/defer safely under pressure. No continuous full query/hook tracing or global frontend output buffering by default. The dashboard reads previously collected results, not an expensive scan on every visit.

### COM — compatibility

- COM-001/010: PHP 7.4-compatible core; review lifecycle requirements. Isolate newer PHP syntax in files never loaded on older runtimes. Support/detection does not imply upstream security support.
- COM-002/003/004: shared hosting and hosting/theme independence; Apache, Nginx, LiteSpeed and OpenLiteSpeed; classic, child and block themes.
- COM-005/006/007: use actual DB prefixes; capability detection, not assumed configuration; distinguish restricted, unsupported and unhealthy.
- COM-008/009: no mandatory Redis, additional PHP extensions, server agent or cloud; verify compatibility through tests.
- WordPress 6.4+ and PHP 7.4+ are targets; actual supported pairs must be tested. MySQL/MariaDB legacy support is best effort, including detection of old installations; do not promise untested combinations or encourage insecure versions. Modern reference targets MySQL 8.4 LTS and MariaDB 10.11 LTS, subject to lifecycle review. Multisite-ready architecture; explicitly test before official multisite support. HTTP can be diagnosed; HTTPS recommended.
- Upgrade Advisor explains security, compatibility and possible performance benefits, gives staged upgrade guidance, and does not guarantee improvement. Never automatically upgrade server/database runtimes.

### ARC — software architecture

- ARC-001–004: minimal bootstrap, conditionally loaded independent modules, common diagnostic contract, core-first instrumentation with specialist adapters where valuable.
- ARC-005–008: native PHP, WordPress APIs and SQL via `$wpdb`, local-first operation, optional authenticated HTTPS cloud; no downloaded executable code, arbitrary SQL or shell commands from remote rules.
- ARC-009–014: diagnosis separated from remediation; one shared architecture for editions; documented extension contracts; PHP 7.4-safe core; minimal dependencies; isolate module failures.
- Administration: UIBMS CSS scoped only to plugin screens, GEO-002, native lightweight JS, WordPress REST API and capability/nonce checks when endpoints exist; no ORM or mandatory frontend framework. CSS framework version and scope must be validated rather than assumed.
- Module contract: stable identifier, prerequisites/capabilities, check execution, status/severity, evidence with source/timestamp/scope, plain-language explanation, recommendation, optional authorized repair and verification. Do not initialize unrelated modules on frontend requests.
- Future hybrid service: cloud can do expensive analytics, external HTTP/browser probes, incident correlation and benchmarking. Offline local diagnostics must remain usable; external calls bounded, optional, asynchronous to normal page rendering; signed declarative rules only. No required external dependency or unconsented telemetry.

### UX — guided interface

- UX-001–006: human-readable explanations first; technical details expandable; actionable suggestions; distinguish facts from hypotheses; no arbitrary health score; consistent results.
- UX-007–012: responsive, accessible, light/dark administration; restrained visual effects; plugin-screen-only assets; opening dashboard does not trigger heavy diagnostics; data freshness and measurement limits visible; consistent UX across editions.
- Administration appearance clarification (owner request, DIA-01): the dashboard defaults to explicit light, not OS-driven dark appearance. Retain the UIBMS scoped design, native WordPress surrounding chrome and forced-colors accessibility. Any future optional dark-mode controls are separate work, not part of this correction.
- Navigation proposed for initial scope: Overview, WordPress, Database, Themes & Plugins, Frontend, Optimizer, Repairs, Reports, Settings. Infrastructure page may remain unavailable until its module exists. Exact layout and visual choices to be validated in DIA-01.
- Finding template: what happened, why it matters, evidence, recommendation, confidence, technical details, last verified.

Owner-approved UI-019 clarification (2026-12-03): WordPress, Database, PHP and Site Health use the shared two-pane diagnostic workspace with native keyboard selection, recorded-only summaries, meaningful observed facts and available-first technical evidence. Developer details remain available in collapsed disclosures. No synthetic measurements, status inference, additional requests or automatic tests. The aggregate Findings view is unchanged; preserve all action authorization, evidence, scope, and GEO-002 geometry.

### DIA-METHOD — diagnostics

- Evidence and context before recommendation; fixed rules initially and website-specific baselines when adequate comparable data exists. Historical correlation is not proof of cause.
- States: Healthy, Information, Optimization, Warning, Critical, Restricted, Not verified. Separate unavailable data from genuine failure.
- Never invent metrics, imply complete coverage, or perform expensive background profiling without bounded resource controls. Verify changes with comparable measurements.
- Scope: application, database, theme/plugin assets, host/services and external experience progressively. Cache diagnostic adapters inspect installed/active/verified behavior and conflicts without replacing caching engines. A page served entirely from server/edge cache may bypass PHP; external probes are needed for that visibility. Server metrics and privileged logs are permission-dependent; optional future read-only agent is not required.

### REM — optimization and remediation

- REM-001–010: diagnose first; authorize changes explicitly; preview benefits/risks; reversible settings; appropriate recovery safeguards; verify results; audit history; detect conflicts; bound resource use; never automatically rewrite WordPress/plugin/theme source files.
- Default: no repairs/optimizations enabled. On-demand opt-in optimizations through native hooks. Never silently disable essential REST, autosave, editor or security functions. Check for duplicate functionality and dependencies. Later automated maintenance only with explicit operation-specific authorization and safety controls.
- Destructive operations must have a credible recovery strategy (or remain unsupported), scoped preview and bounded execution. Do not retry unknown business-critical tasks or delete allegedly abandoned data based only on plugin inactivity.

### DATA — storage and privacy

- DATA-001–012: local-first, small footprint, native SQL, automatic retention/cleanup, strict resource caps, no unnecessary visitor writes, optional cloud sync, explicit consent, export/delete, protect recovery records, multisite/prefix awareness, avoid sensitive data.
- Dedicated tables via existing `$wpdb`: `<prefix>uibms_diagnostics` for findings/measurements; `<prefix>uibms_events` for changes/repairs. Small configuration in WP options only; do not autoload large results or history. Schema, indexes, migration and storage budgets to be designed in DIA-02 and validated. No SQLite/JSON database requirement.
- Store measurements, not raw content, credentials, personal/customer records, tokens or unredacted query parameters. Use capability-based access. Do not create tables before a documented activation/migration mechanism is implemented. Storage failures degrade safely; never fill the host. Retention and deletion must protect required recovery data until no longer needed.

### QA — release gates

- QA-001–014: mandatory CI, installable artifact each completed batch, PHP/WP and database compatibility, shared-hosting validation, accessible/responsive admin, permanent performance tests, no frontend assets/diagnostic queries in default mode, repair safety tests, settings/data preservation, synchronized docs, no unresolved critical security issues, correct failures rather than bypassing them.
- All modifications via scoped branches and reviewed pull requests. Required software checks must pass for the exact head commit before merge. Owner-approved documentation-only PRs require content review but no CI; mixed changes remain software PRs. See [CI policy](CI-POLICY.md). Tests cannot be skipped or weakened merely to obtain a green result. Batch completion includes verified artifact and documented handover; actual host testing and any unverified combinations must be disclosed.
- First release through GitHub/UIBMS distribution subject to approval; WordPress.org listing requires separate review and compliance. Foundation CI is a smoke-test framework, not full coverage or production certification.

## Initial scope (public alpha 0.1.0)

| Module | Bounded initial checks |
|---|---|
| WordPress | Version/updates, core integrity against trusted checksums where available, configuration, memory, REST, loopback, WP-Cron, HTTPS, debug exposure, filesystem, drop-ins; reuse Site Health where appropriate. |
| MySQL/MariaDB | Engine/version, connection health and round-trip latency (not connection establishment unless actually measured), DB/table size estimates, autoloaded settings and largest options, engines/collations, missing core tables, expired transients, revisions; metadata first, bounded scans. |
| PHP/Upgrade Advisor | Version, extensions, limits, lifecycle status and safe guidance for WordPress/PHP/database upgrades. |
| Themes/plugins | Parent/child/theme file inventory, sizes, templates/configuration, installed components and update information; attribute assets only when evidence supports ownership. |
| Frontend | Sample selected page HTML, JS/CSS inventory and bytes, inline code, external resources, dependency/loading strategies and potential duplicate libraries; do not claim unused code or runtime errors from static inspection alone. |
| Optimizer | Opt-in emoji fallback, legacy metadata, revision limits and selected native overhead reductions; conditional assets only after compatibility validation. |
| Repairs | Verified expired transients, selected revision deletion only with confirmation/recovery safeguards, restore optimization settings; previews, permissions, verification, audit history. |
| Reports | Plain-language results with technical evidence and export; recent snapshots, no heavy real-time tracing. |

Owner-approved 2026-12-03 clarification — **INF-001: read-only infrastructure observability.** WP Internals observes and explains permitted hosting resources and services; never provides shell/SSH access, executes arbitrary system commands, requires root or mandatory provider credentials, changes host resource limits, installs/restarts services, or bypasses hosting restrictions. Scope and source accompany measurements; missing readings are not zero or healthy. UI-018 owner-approved refinement: other diagnostic modules remain on demand; Infrastructure alone defaults to live view when its authorized dashboard is visible, 30-second default, custom duration from 1 second, one request per page at a time, faster compute-only samples separated from automatic detailed snapshots (minimum 30 seconds). Hidden/leaving pages stop future collection, no scheduled or frontend work; browser-only session measurements. Permanent personal display/monitoring preferences require explicit save. Available-first technical disclosures group missing readings separately without treating real zero/disabled readings as missing. Native-only foundation moved into current demo, subject to all acceptance gates. INF-002 owner-approved cache connectivity: only supported explicit existing cache endpoints or operator-authorized manual profiles, independent read-only connection tests, explicit saved opt-in for instance statistics, no browser-defined arbitrary targets, no stored credentials, strict TLS and bounded connections; no frontend, background or fast-sample connection work. INF-004 owner-approved cache dashboard standard: use a shared visual ratio panel and available-first technical groups for Redis/Valkey, Memcached and OPcache; only meaningful observed ratios with valid denominators, never invent a third ratio, no arbitrary health score; preserve scoped facts and diagnostics, no additional commands or frontend/background collection. INF-005 owner-approved refinement: adjacent context panels stretch intrinsically, without fixed heights; native OS, current cgroup, filesystem and account resource scopes must never be conflated, even in warnings or summary gauges. Account quotas and inode counts not collected must be explicitly identified as such; bounded file inventories are not inode quotas. Advanced provider/cache adapters, persistent performance history, advanced profiling, browser coverage, cloud and predictive intelligence remain subsequent scope. No automatic server changes, unknown table deletion, blind plugin disabling, or source rewrites in the initial release.

## Commercial direction (approved pricing; feature allocation deferred)

- Community: free, with 40-day Professional trial concept then Community remains usable.
- Professional: EUR 25/month or EUR 220/year.
- Ultimate: future edition, additional early vulnerability/zero-day updates and ecosystem plugin performance reporting; price and precise scope not set. No guarantee of detecting undisclosed vulnerabilities or vendor patch availability.
- Design complete functionality before allocating edition entitlements. All editions share safety/privacy and essential security fixes. Trial/licensing architecture must comply with distribution rules; no local trialware in a WordPress.org submission. Separate paid add-on or genuine external service design is to be approved later. Downgrade must not break sites or silently delete user data. No billing/trial functionality in DIA-00.

## Unresolved items

Exact retention/storage budgets, supported matrix breadth, benchmark baseline details, UI implementation, repair recovery mechanics, cloud technology/pricing, product license and trademark/slug clearance, edition allocation, payment and trial design, and release dates remain subject to validation or later approval. No untested performance or compatibility claims. Product decisions are approved individually by the owner; proposals are not treated as approvals.

Owner-approved UI-021 correction (2026-12-05): use actual container width, not viewport width alone, to select readable report geometry. Native semantic records must remain operable and retain labels, accessible names, technical disclosures, actions and evidence at narrow widths; preserve GEO-002 and existing scoped tokens. Ordinary headings, names, versions and action text must not fragment, even when the page itself has no horizontal overflow. Exceptional long technical paths may wrap in a disclosure. Do not duplicate controls or add layout runtime. Include permanent actual word/target/column geometry regression across Chromium, Firefox and WebKit for all component report categories, retained/mismatch states and nested narrow panes. See [UI-021 scope](../docs/UI-021-responsive-components.md) and [verified handover](handovers/UI-021-responsive-components-2026-12-05.md).
