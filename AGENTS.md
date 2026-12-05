# WP Internals — repository instructions

## Resume any session

Use the canonical **main** branch even when working on a demo or feature branch.

1. Read [project/README.md](https://github.com/UIBMS/WPInternals/blob/main/project/README.md), [STATUS.md](https://github.com/UIBMS/WPInternals/blob/main/project/STATUS.md), [PRINCIPLES.md](https://github.com/UIBMS/WPInternals/blob/main/project/PRINCIPLES.md) and [ROADMAP.md](https://github.com/UIBMS/WPInternals/blob/main/project/ROADMAP.md).
2. Read the one current batch record linked by STATUS; retrieve older records only for relevant dependencies, decisions or corrections.
3. Inspect real branch heads, product tree, PRs, applicable CI and live deployment evidence. If documentation is stale, reconcile STATUS and the applicable batch record; do not infer completion.
4. Before implementation read [CI-POLICY.md](https://github.com/UIBMS/WPInternals/blob/main/project/CI-POLICY.md), [CONTRIBUTING.md](https://github.com/UIBMS/WPInternals/blob/main/CONTRIBUTING.md), [PERFORMANCE.md](https://github.com/UIBMS/WPInternals/blob/main/docs/PERFORMANCE.md) and the approved scope.

## Binding rules

The user approves product decisions; do not invent approvals. Preserve the lightweight, native-first, evidence-driven and safe architecture. PHP 7.4 and shared hosting compatibility remain required targets. No own caching engine, remote executable code, mandatory cloud dependency, or default-mode frontend diagnostic queries/assets/network blocking. Work on a batch branch, keep tests meaningful, and merge software only after applicable gates pass for the exact current head.

For approved software batches continue through pinned demo promotion, verified installation/activation and settings preservation. Do not authorize new live tests, repairs, schedule enablement, mail or public release implicitly. Report blockers and actual evidence.

## Keep documentation clean

Maintain one canonical current STATUS and one consolidated handover per batch on **main**. Update the roadmap only for milestone or scope changes; keep the archive index descriptive, not a second status register. No routine documentation-only PR on the demo branch; its source, manifest and deployment workflow remain authoritative for deployment. Historical snapshots are never silently rewritten. Follow [DOC-001](https://github.com/UIBMS/WPInternals/blob/main/project/handovers/DOC-001-2026-12-05.md) and the [CI policy](https://github.com/UIBMS/WPInternals/blob/main/project/CI-POLICY.md): separate reviewed Markdown-only PRs, no software CI; draft software PRs until ready and never merge unvalidated software. Never commit secrets.
