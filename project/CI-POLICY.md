# CI policy — approved 2026-12-02

The owner approved documentation-only merges without CI and avoiding unnecessary use of GitHub Actions minutes. This refines QA-001 and QA-014 without relaxing software validation.

## Change classification

- Documentation-only: Markdown project records, handovers, principles, roadmap, README, contributor instructions and documentation. No executable files, configuration, build/test scripts, workflow files, dependencies or plugin-distributed assets. Review content and links; no automated CI required. Merge in a separate PR. Do not mix documentation with unvalidated executable changes.
- Software or CI changes: mandatory applicable validation before merging. Changes to tests, workflows, scripts, packaging, security, database, runtime or assets are software changes. A mixed PR is a software PR. Never label executable changes as documentation to avoid CI.

## Efficient workflow

1. Develop in a draft PR; collect related changes, run targeted local checks, and update the handover without repeatedly starting the full matrix.
2. When a batch is ready for validation, mark it ready for review. Run the required compatibility/integration/packaging checks once for that candidate head. New changes to a ready software PR require validation of the new head. Cancel superseded runs when a newer commit is submitted.
3. Reuse coverage within the matrix: an integration job can also perform PHP lint and bootstrap checks for its PHP version. Keep standalone PHP jobs for versions not covered by the integration jobs. Never remove compatibility or safety coverage merely to save minutes.
4. Do not automatically repeat the full matrix on a push to main after a validated PR merge. Manual workflow dispatch is available once the workflow is on the default branch. Use full validation for release candidates, changes affecting compatibility/security and unresolved regressions.
5. Documentation-only PRs do not trigger the full workflow. If branch protection/rulesets are later configured, account for skipped workflows: a required check from a path-filtered workflow can remain pending. Do not weaken the software merge gate; establish a compatible conditional required check or explicit documentation review policy before enabling such a rule.

All required software checks must pass for the exact current candidate before merge. Failures are corrected rather than bypassed. Record CI run IDs, exact SHA, job results and ZIP artifact in the handover. PHP 7.4 and supported modern PHP, representative WordPress/MySQL/MariaDB combinations, performance and repair safety requirements remain in force. No automatic claim of full production compatibility.

The workflow implementation is tracked in DIA-00 PR #1. The repository's Actions availability, billing, and branch protection settings must be verified separately; these rules do not change GitHub account-level quotas.
