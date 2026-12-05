# WP Internals — project knowledge

**Canonical documentation: `UIBMS/WPInternals`, branch `main`.** Start here for every session. Historical files are evidence, not current instructions. Demo source and deployment manifests live on `demo/btcy-eu`.

## Read in this order

1. [STATUS.md](STATUS.md) — current software checkpoint, exact next action, blockers and one active/latest batch link.
2. [PRINCIPLES.md](PRINCIPLES.md) — ten approved decisions and permanent requirements; binding.
3. [ROADMAP.md](ROADMAP.md) — original milestones, approved additions, deferred work and acceptance.
4. Read the relevant consolidated batch record linked by STATUS. Use the [handover index](handovers/README.md) only to retrieve historical evidence needed for the task.
5. [CI-POLICY.md](CI-POLICY.md), [CONTRIBUTING.md](../CONTRIBUTING.md), [PERFORMANCE.md](../docs/PERFORMANCE.md) and the approved batch scope before implementation. [CI environment](CI-ENVIRONMENT.md) is a technical reference.
6. Verify real GitHub branch heads, open PRs, exact-head CI results, product-tree equality and deployment evidence. A status snapshot is not independent proof of current state.

## Ownership and update rules (DOC-001)

| Record | Purpose | When to change |
|---|---|---|
| STATUS.md | Current checkpoint and next exact action only; target under 100 lines | Material change in current state or blocker |
| PRINCIPLES.md | Approved requirements | Explicit owner decision only |
| ROADMAP.md | Milestone sequence, approved scope, acceptance and deferred work | Milestone/scope change only |
| CI-POLICY.md | Validation/deployment policy | Approved process change only |
| handovers/ | One consolidated record per software batch, evidence and limitations | Material progress checkpoint; finalize after actual live acceptance |
| handovers/README.md | Date, batch and link; no duplicated status | Add a record or correct navigation |
| archive/ | Frozen pre-consolidation reference links | Archive migration only; never mandatory startup reading |

Use a single reviewed documentation PR to update the necessary canonical main files. Prefer updating the same in-progress batch record over creating another session file. Mark intermediate checkpoints explicitly; retain important failures/corrections and original approvals. Once completed, preserve the record; append a dated correction only if needed. No routine mirrored documentation-only PR on demo. Product promotion still follows the exact package/recovery and live verification requirements. Approved principles and explicit owner decisions take precedence over suggestions; no new feature scope, diagnostic execution, repair or public release without the relevant approval.

Record source/PR head and run/job/artifact links, actual outcomes, installed version/time and limitations in the batch record, not four separate histories. Keep STATUS short; link rather than repeat evidence. Do not commit credentials, private logs, tokens or customer data. Follow [CI policy](CI-POLICY.md); documentation-only PRs require content/link review but no software CI. Never weaken or bypass software gates.

## Live deployment references

[Demo source](https://github.com/UIBMS/WPInternals/tree/demo/btcy-eu/ci/demo) · [Pinned manifest](https://github.com/UIBMS/WPInternals/blob/demo/btcy-eu/ci/demo/preview-release.json) · [Deployment workflow](https://github.com/UIBMS/WPInternals/blob/demo/btcy-eu/.github/workflows/demo-preview.yml) · [Actions](https://github.com/UIBMS/WPInternals/actions). Historical deployment notes are not a current deployment procedure.

## Quick resume prompt

> Continue WP Internals in UIBMS/WPInternals. Read the canonical project/README.md, STATUS.md, PRINCIPLES.md, ROADMAP.md and the current batch record on main. Verify real GitHub branch, PR, CI and deployment evidence. Follow the approved scope, CI policy and engineering principles; finish the next incomplete step before starting another batch.
