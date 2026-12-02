# Application CI — immutable reusable environments

The first UIBMS CI environment release was published successfully by trusted main run [46947689002](https://github.com/UIBMS/WPInternals/actions/runs/46947689002), attempt 1, source revision d1aadfc02aee2cfe8c6292a44824ef0f1991190c. All seven publish jobs passed. The seven JSON reports printed by those jobs are recorded in `images.lock.json`. These are the reported registry manifest references, not the digest of the downloadable report ZIP.

The active application workflow is [.github/workflows/ci.yml](../../.github/workflows/ci.yml). Its package job verifies the complete release lock, emits two matrices, builds and checksums one ZIP. Three lint jobs and four WordPress integration jobs reuse GHCR images by immutable digest with read-only package credentials. Integration jobs verify the ZIP and bundled WordPress fixture, use a fresh database and install a disposable site. No repeated PHP/WP-CLI/WordPress tool installation. Normal PR runs never publish images.

## Updating environments

1. Verify a successful, trusted main publication run, including all seven jobs and their exact source revision and attempt. Review all seven JSON reports and confirm access to the published package. Do not mix report sets, use mutable tags or substitute an artifact ZIP digest.
2. Run `python3 ci/consumer/prepare-matrix.py lock --source-revision VERIFIED_MAIN_SHA path/to/php-*.json` with the actual reports. Review the generated lock. The validator checks the complete set and consistent provenance fields; the successful GitHub run must be verified separately.
3. Run `python3 ci/consumer/prepare-matrix.py matrix`, review the matrices and commit the lock. The lock is outside the image-build trigger paths, so updating it does not rebuild the images.
4. Validate all eight application jobs on the exact candidate before merging. Registry pull and application test success must be verified by application CI; publication alone does not establish either. Record the artifact and run in the handover.

The older publication attempts 46947044558 (cancelled) and 46947274459 (failed) are superseded by the successful release. Do not use partial images from those attempts.
