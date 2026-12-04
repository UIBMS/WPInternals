# WPDI-01 — Provider reliability, first candidate

Owner approved starting the batch on 2026-12-04. Baseline: demo v0.0.26, commit 6ed3ca750030dab198e98416d50a9a550130f357. Candidate v0.0.27.

Scope: explicit public core advisory lookups, structured safe provider failure explanations, version-specific live probe of 7.1.5 as well as a 6.4.3 reference, NVD pagination and persistence. Existing active session and fixed report slots remain compatible. One NVD page per authorized continuation, up to 10 pages / 500 records, at least six seconds between continuation page requests. The browser waits without keeping a PHP request open. Page failure, shifted total, duplicate identifiers, stalled cursor or bounded stop remains incomplete. Earlier observations and prior usable provider reports are retained. The NVD response timestamp is not a database freshness guarantee. No runtime network on GET, background checks, automatic updates, plugin/theme scanning or direct authenticated provider integration.

WPVulnerability public envelope: https://docs.wpvulnerability.com/. Until live response or endpoint-specific schema confirms otherwise, ambiguous null or missing product data is unverified, not zero. NVD API: https://nvd.nist.gov/developers/vulnerabilities. Wordfence account API key and applicable license notices required for direct access: https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/. A dedicated bounded feed ingestion design is required before direct Wordfence integration; no credentials requested in chat.

Status: initial candidate; live diagnostics and all CI gates pending. No demo promotion until exact-head review and rollback package verified.
