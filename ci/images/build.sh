#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
minor="${1:?PHP minor required}"
mode="${2:-validate}"
[[ "$mode" == validate || "$mode" == publish ]]
if [[ "$mode" == publish ]]; then
    [[ "${GITHUB_REF:-}" == refs/heads/main && ( "${GITHUB_EVENT_NAME:-}" == push || "${GITHUB_EVENT_NAME:-}" == workflow_dispatch ) ]] || {
        echo 'Publishing is restricted to the trusted main workflow.' >&2; exit 1;
    }
fi
manifest="$root/ci/images/environments.json"
row="$(jq -ce --arg php "$minor" '[.environments[] | select(.php == $php)] | if length == 1 then .[0] else error("unknown or duplicate PHP minor") end' "$manifest")"
base="$(jq -er '.base' <<<"$row")"
wp="$(jq -r '.wordpress // ""' <<<"$row")"
cli="$(jq -er '.wp_cli' "$manifest")"
registry="$(jq -er '.registry' "$manifest")"
platform="$(jq -er '.platform' "$manifest")"
[[ "$registry" == ghcr.io/uibms/ci-php && "$platform" == linux/amd64 ]]
[[ "$base" =~ ^docker\.io/library/php:[0-9][A-Za-z0-9.-]*$ ]]
[[ "$minor" =~ ^[0-9]+\.[0-9]+$ ]]
revision="${GITHUB_SHA:-$(git -C "$root" rev-parse HEAD)}"
[[ "$revision" =~ ^[a-f0-9]{40}$ ]]
# Resolve the official tag once; build from that immutable manifest, never the moving tag.
digest="$(docker buildx imagetools inspect "$base" --format '{{json .Manifest}}' | jq -er '.digest')"
[[ "$digest" =~ ^sha256:[a-f0-9]{64}$ ]]
base_ref="${base%:*}@$digest"
tag="php-${minor}-${revision}-${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-1}"
image="$registry:$tag"
docker build --platform "$platform" --pull \
    --build-arg "BASE_IMAGE=$base_ref" \
    --build-arg "PHP_MINOR=$minor" \
    --build-arg "WP_CLI_VERSION=$cli" \
    --build-arg "WP_VERSION=$wp" \
    --build-arg "SOURCE_REVISION=$revision" \
    --build-arg "BASE_REFERENCE=$base_ref" \
    -t "$image" -f "$root/ci/images/Dockerfile" "$root/ci/images"
# The smoke test runs without network or writable image layers.
docker run --rm -i --platform "$platform" --network none --read-only \
    --tmpfs /tmp:rw,nosuid,nodev,size=128m -e HOME=/tmp \
    --entrypoint /bin/bash "$image" -s -- "$minor" "$cli" "$wp" \
    < "$root/ci/images/smoke.sh"
image_id="$(docker image inspect --format '{{.Id}}' "$image")"
php_version="$(docker run --rm --network none --entrypoint php "$image" -r 'echo PHP_VERSION;')"
cli_sha="$(docker run --rm --network none --entrypoint cat "$image" /opt/uibms/wp-cli.sha512 | awk '{print $1}')"
published=""
if [[ "$mode" == publish ]]; then
    docker push "$image"
    published="$(docker buildx imagetools inspect "$image" --format '{{json .Manifest}}' | jq -er '.digest')"
    [[ "$published" =~ ^sha256:[a-f0-9]{64}$ ]]
fi
mkdir -p "$root/ci-image-report"
jq -n --arg php "$php_version" --arg minor "$minor" --arg cli "$cli" \
    --arg cli_sha512 "$cli_sha" --arg wp "$wp" --arg base_tag "$base" \
    --arg base_ref "$base_ref" --arg revision "$revision" \
    --arg image_id "$image_id" --arg image "$image" --arg registry "$registry" \
    --arg digest "$published" --arg mode "$mode" \
    '{schema:1, mode:$mode, php:$php, php_minor:$minor, wp_cli:$cli, wp_cli_sha512:$cli_sha512, wordpress:(if $wp == "" then null else $wp end), base_tag:$base_tag, base_reference:$base_ref, source_revision:$revision, local_image_id:$image_id, candidate_tag:$image, published_reference:(if $digest == "" then null else ($registry+"@"+$digest) end), smoke:"passed"}' \
    > "$root/ci-image-report/php-${minor}.json"
cat "$root/ci-image-report/php-${minor}.json"
