# Application CI migration — staged

Status: image-definition PR #4 merged after 7/7 build/smoke jobs passed on 46942893811, corrected head cb847b6014175f867c58a577b5dcff01ee3be360. Trusted main merge d1aadfc02aee2cfe8c6292a44824ef0f1991190c. Publication not yet observed in the Actions runs API. No image references are fabricated.

The current application workflow remains on temporary setup-based provisioning. The candidate `foundation-ci.yml` here is deliberately outside .github/workflows and is not executable by Actions. Do not mark the application PR ready until the intended workflow is reviewed and its prerequisites are available.

## Activation procedure

1. Inspect [UIBMS CI images](https://github.com/UIBMS/WPInternals/actions/workflows/ci-images.yml). If the main publication run did not start, use Run workflow on main. Verify all seven publishing jobs passed and collect their JSON reports from that exact run/attempt.
2. Confirm GHCR package visibility and read access for this repository. Do not expose private images or use persistent privileged credentials. Check that the release source SHA is on main and that each reported digest corresponds to the published package.
3. From the repository root, run `python3 ci/consumer/prepare-matrix.py lock --source-revision VERIFIED_MAIN_SHA path/to/php-*.json` using the seven actual publication reports. Review the resulting images.lock.json and run `python3 ci/consumer/prepare-matrix.py matrix`. The lock validator rejects incomplete, mixed, unverified or mutable-reference reports; it does not independently query GitHub or prove the reports authentic. A reviewer must verify the live run first.
4. Move foundation-ci.yml into .github/workflows/ci.yml (remove the staging copy), commit the real lock, and validate DIA-00 on the resulting exact head. The package job outputs the two matrices; three lint jobs and four integration jobs consume pinned GHCR digests. Each integration job uses the one checksummed ZIP, a fresh DB service and a copy of the preverified fixture. There are no PHP, WP-CLI or WordPress download/install setup steps.
5. Check all eight jobs, the packaged artifact, and CI time before merging. Record results in the handover. This is application validation, not a repeat of image build validation. No actual registry publication or application CI pass is claimed by this staged configuration.

Image maintenance changes are handled separately by ci-images.yml. Lock updates live under ci/consumer, outside the image-build paths, so recording the lock does not itself rebuild the image set.
