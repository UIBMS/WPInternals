# WP Internals — repository instructions

At the start of a session, read [project/README.md](project/README.md), [project/PRINCIPLES.md](project/PRINCIPLES.md), [project/ROADMAP.md](project/ROADMAP.md), [project/STATUS.md](project/STATUS.md) and the latest applicable [handover](project/handovers/README.md). Read [CONTRIBUTING.md](CONTRIBUTING.md) and [docs/PERFORMANCE.md](docs/PERFORMANCE.md) before implementation.

Inspect the real GitHub branch, PR and CI state before acting. The user approves product decisions; do not invent approvals. Preserve the lightweight, native-first, evidence-driven and safe architecture. PHP 7.4 and shared hosting compatibility remain required targets. No own caching engine, remote executable code, mandatory cloud dependency, or default-mode frontend diagnostic queries/assets/network blocking. Work on a batch branch, keep tests meaningful, and merge only after applicable gates pass for the exact current head.

Maintain project/STATUS.md and add a dated handover at material milestones or session boundaries. Record evidence and blockers, do not claim unverified results, and never commit secrets. Approved specification governs implementation; do not silently alter it.

Follow [the CI policy](project/CI-POLICY.md): use separate documentation-only PRs (review, no CI); draft software PRs until ready, retain mandatory software validation and avoid redundant runs. Never merge unvalidated software under the documentation exception.
