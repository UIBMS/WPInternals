# UIBMS CI — reusable testing environment

Status: architecture approved and initial reusable environment implementation validated and merged 2026-12-02 (Option B). This design applies first to WP Internals; other UIBMS projects can adopt the same versioned environments when appropriate.

## Approved direction

- GitHub-hosted Linux runners using reusable preconfigured Docker images.
- A versioned PHP test environment per required PHP version (7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5), not seven different installations on every validation run.
- Preinstall necessary PHP extensions and tooling, WP-CLI compatible with each supported PHP version, shell tools, curl, ZIP/unzip and required quality tools. Keep browser tooling in a separate image added only when browser tests are needed.
- Package WordPress fixtures or use an immutable, checksum-verified fixture cache when justified. Maintain a pinned minimum WordPress 6.4 fixture and a refreshed modern fixture; record exact WordPress versions in CI. A stale cached release must not be described as latest.
- Keep test databases disposable. Every integration run gets a clean MySQL or MariaDB instance, isolated temporary WordPress configuration, unique work directory and no production credentials/data. Never cache installed site state, secrets or diagnostic/customer records.

## Standard validation plan

| PHP | WordPress | Database | Job type |
|---|---|---|---|
| — | — | — | Build and verify ZIP once |
| 7.4 | 6.4 | MariaDB 10.11 | Integration + PHP checks |
| 8.0 | — | — | PHP checks |
| 8.1 | — | — | PHP checks |
| 8.2 | — | — | PHP checks |
| 8.3 | Modern validated fixture | MySQL 8.4 | Integration + PHP checks |
| 8.4 | Modern validated fixture | MariaDB 10.11 | Integration + PHP checks |
| 8.5 | Modern validated fixture | MySQL 8.4 | Integration + PHP checks |

The ZIP is produced once, checksummed and uploaded; integration jobs download, verify and install that exact ZIP. All applicable tests must pass at the candidate head. Do not require seven separate full WordPress installations or duplicate packaging steps. Other compatibility pairs, legacy databases and release-specific tests are added based on the approved compatibility and safety gates. PHP 7.4 remains required for this plugin even if upstream support has ended.

## Image lifecycle

1. Keep image definitions and manifests in version control. Build images from reviewed, pinned base images and verified tool releases. Legacy PHP containers are isolated CI-only fixtures, not production recommendations.
2. Build and smoke-test each image on trusted CI, record versions, verify runtime/tools and retain build provenance. Do not assume compatibility of one WP-CLI release across all PHP versions.
3. Publish approved versioned images to an organization-controlled registry (GitHub Container Registry is the initial proposed implementation). Record immutable image digests; application workflows consume tested digests, not moving latest tags.
4. Use least privilege (read-only package access for application testing, write access only for trusted publishing). Never expose publishing credentials to untrusted PRs. Verify registry visibility and cross-repository package permissions before use. Review image/base/tool changes and revalidate before upgrading.
5. Images are reused across batches, rebuilt only for reviewed environment changes and planned maintenance. GitHub-hosted runners remain ephemeral and must pull images each time; measure pull time and total minutes. Reuse an identical image for local Docker tests where practical.

## Rollout

- First implement the eight-job batch workflow with draft gating, documentation exclusions, cancel-in-progress and one artifact. Retain the current setup-based tool provisioning as a temporary compatibility bootstrap until images exist and pass validation.
- Introduce image source definitions and build/publish workflow separately, using a trusted default-branch workflow or separately validated CI repository. Confirm registry and publication authorization. Do not point required jobs at images that do not yet exist.
- After publishing and verifying image digests, switch the same eight-job validation matrix to those images and rerun required validation. Compare setup/pull time, runtime and actual CI minutes against baseline; report real results rather than estimated billing savings.
- Keep application tests and image provisioning separate so future use of a dedicated self-hosted CI machine does not require redesign. Self-hosting remains out of scope unless explicitly approved; do not install runners on UIBMS production hosting servers.

## Verified initial release

Seven images published in [46947689002](https://github.com/UIBMS/WPInternals/actions/runs/46947689002). The immutable [image lock](../ci/consumer/images.lock.json) records exact PHP versions, WP-CLI 3.0.1, WordPress 6.4/7.1.5 fixtures, base and registry digests. The eight-job [application validation](https://github.com/UIBMS/WPInternals/actions/runs/46962755652) passed using these images; [PR #1](https://github.com/UIBMS/WPInternals/pull/1) merged. Registry access from this repository is proven. Cross-repository package permissions and actual CI minute savings remain to be checked. No self-hosted runner or production changes.
