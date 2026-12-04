# WPDI-01 — Authenticated Wordfence verification

Owner supplied a repository Actions secret named WORDFENCE_API_KEY on 2026-12-04.

This one-purpose branch runs an explicit authenticated request to the official v3 production feed. No checkout, dependencies, repository token permissions, redirects, raw response logging, raw feed artifacts, scheduled job, public cache, plugin change or credential transfer to the demo. Only aggregate feed shape, size and fixed reference version counts are reported. Bound: 256 MiB, 120-second cooperative download budget, 20-second socket timeout and 5-minute job deadline. Unsupported ranges are not silently interpreted as safe.

Official documentation: https://www.wordfence.com/help/wordfence-intelligence/v3-accessing-and-consuming-the-vulnerability-data-feed/
Terms: https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/

The feed is a full download rather than a per-version lookup. Future runtime integration should use an explicitly refreshed bounded local index, with record provenance, required copyright/license notices (including MITRE where applicable), distinct feed retrieval time and partial/unavailable status. No feed data is distributed by this probe. Direct Wordfence is not yet a runtime provider in v0.0.27. The existing provider-reliability PR #43 is unaffected.
