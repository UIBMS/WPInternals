# Development and security rules

Read project/README.md and project/PRINCIPLES.md before changing behavior. Consult project/STATUS.md and the latest handover; update them at material milestones or session boundaries. Each batch gets a focused branch and pull request. Protect the main branch with required checks when repository settings are available. Do not merge on a failed or missing required check. Do not publish an alpha until applicable acceptance gates, including real hosting validation, are met.

PHP code must parse on PHP 7.4 unless isolated behind a tested compatibility gate. Prefer native WordPress APIs, native SQL via $wpdb, prepared statements and allowlisted identifiers; no ORM. Keep runtime dependencies minimal. Avoid unrestricted file access, symlink escapes, unbounded requests or scans, and data leakage. Respect multisite/tenant boundaries. Authorize every mutation with explicit capabilities and CSRF protections; nonce checks are not authorization. Sanitize/validate inputs, escape output for its context, redact diagnostic exports, and use secure HTTPS for optional external communication. Never store or commit secrets, customer data or real diagnostic logs. Never download or execute arbitrary remote code.

The foundation is inert; the actual administrative UI and data schemas will be introduced in later batches. Add real unit/integration/compatibility tests when features are introduced. A failing performance gate is investigated rather than disabled. Keep docs accurate about what was tested and what remains restricted or unavailable.

Security reporting channel and public distribution license must be confirmed before a public release. No public release has been authorized by this starter alone.
