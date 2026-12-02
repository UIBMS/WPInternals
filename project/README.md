# WP Internals project knowledge

**Start here for every development or handover session.**

This folder is the canonical project record for WP Internals by UIBMS (formerly UIBMS Diagnostics). It contains approved requirements, the implementation sequence, the current status snapshot, and session handovers. Do not rely on conversation memory or assume a previous assistant completed an action.

## Read in this order

1. [Principle model and approved decisions](PRINCIPLES.md) — binding product and engineering requirements; includes all ten decisions, initial scope, approved commercial direction and unresolved decisions.
2. [Development roadmap](ROADMAP.md) — DIA-00 through DIA-11, acceptance criteria and deferred milestones.
3. [Current status](STATUS.md) — current batch, last verified repository state, blockers and next action.
4. [Handover index](handovers/README.md) — session records and handover procedure; read the latest applicable record and any earlier record needed to understand dependencies.
5. [Performance methodology](../docs/PERFORMANCE.md) and [contribution/security rules](../CONTRIBUTING.md).
6. [CI policy](CI-POLICY.md) — documentation-only exception and resource-efficient software validation.
7. Actual GitHub state: branch heads, open PRs, CI jobs/artifacts, source and recent commits. Documentation is a snapshot, not evidence that CI is currently green.

## Authority and updates

- Approved principles and explicit owner decisions take precedence over proposed future features and previous session suggestions. Ask for explicit approval of new product decisions, with 3–4 simple options when appropriate.
- Use the live repository for implementation status. If it differs from STATUS.md or a handover, disclose the mismatch and reconcile it; do not silently override an approved requirement.
- Maintain one canonical copy of the principles and roadmap here. Legacy docs paths link here rather than duplicating content.
- At each material milestone or session boundary, add a dated handover using the template and update STATUS.md in a reviewed change. Preserve historical handovers; append a correction or new record instead of rewriting history.
- Record evidence precisely: exact head SHA tested, workflow run/job links, artifact link, actual test outcome, limitations and the next action. No untested claims, no secrets, no private site logs or credentials.
- No software batch is complete before its applicable CI, review, packaging and merge gates. Documentation-only PRs may merge after content review without CI, as specified in CI-POLICY.md. Do not skip tests or weaken checks to get green. Do not change production websites without explicit authorization.

## Quick resume prompt

> Continue WP Internals in UIBMS/WPInternals. Read project/README.md, project/PRINCIPLES.md, project/ROADMAP.md, project/STATUS.md, and the latest handover in project/handovers/. Check the live GitHub branch, PR and CI state. Follow our approved engineering principles and resume the next incomplete batch. Do not merge until mandatory checks pass.
