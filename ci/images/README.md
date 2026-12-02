# UIBMS CI image definitions

Independent provisioning pipeline for WP Internals and future UIBMS projects. See [approved design](../../project/CI-ENVIRONMENT.md) and [CI policy](../../project/CI-POLICY.md).

## Initial environment release

The manifest declares seven PHP minor versions with official PHP CLI base candidates. The first build resolves each candidate tag to an immutable digest, records it, builds from the resolved digest, and validates the resulting image. PHP 7.4 and 8.0 are legacy CI-only environments, not production recommendations. Base tag availability, current upstream Debian repositories and the full build still require runner validation; do not weaken package verification or TLS to fix failures.

Each image preinstalls WP-CLI 3.0.1 (release SHA-512 verified), shell tools, Git, curl, database client, ZIP/unzip and required PHP extensions. The four WordPress integration images additionally include pristine fixtures: 6.4 and pinned 7.1.5 (modern stable release at design time). The three standalone lint environments omit WordPress to save image space. WordPress core checksums are verified on build; a SHA-256 file manifest is retained and verified offline in the smoke test. Release checksums verify integrity against upstream-provided values, not independent signatures. Each fixture is copied into a writable disposable test directory; it contains no wp-config.php or database state.

## Validation and publishing

- Image-definition PRs trigger seven read-only build/smoke jobs only when ready for review. PRs cannot publish packages.
- On a reviewed merge to main affecting the image definitions, the separate trusted workflow builds and smoke-tests each candidate again before pushing it. Manual maintenance runs are allowed on main. Ordinary plugin changes do not rebuild images. This one-time/reviewed-maintenance revalidation prevents untrusted PR artifacts being promoted directly.
- Initial registry: `ghcr.io/uibms/ci-php`. The unique candidate tag includes PHP minor, source commit, run ID and attempt. Consumers must use the recorded immutable registry digest, never a moving tag. Keep the package private initially; confirm organization/package settings and cross-repository access before sharing.
- Each job uploads a JSON report containing resolved base digest, runtime version, fixture version, tool checksum, source commit and published image reference (null for PR validation). All seven reports must pass before adoption; partial publication is not an accepted environment release. Record the full image set and provenance in a reviewed lock manifest in GitHub before reports expire after seven days.
- No Docker images are included in the distributable plugin. No runtime Docker dependency is imposed on WordPress users. Do not mount production data, secrets, the Docker socket or a host network into test containers.
- The eight-job WP Internals application CI remains on temporary provisioning until this pipeline is validated and all image digests are recorded. Then switch to image-based jobs and verify the same ZIP in all integration tests. A smoke-passed image is not proof of full WordPress/database compatibility.

## Local development

From the repository root, with Docker Buildx, Bash, jq and outbound access to official registries and WordPress/WP-CLI release hosts:

~~~sh
bash ci/images/build.sh 8.4 validate
~~~

This command builds and tests one variant without publishing it. Use the reviewed published digest for repeatable day-to-day tests rather than rebuilding the image. No local or PR credentials are needed to publish (publication is intentionally restricted to trusted main workflows).
