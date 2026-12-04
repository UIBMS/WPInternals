#!/usr/bin/env bash
# Targeted positive test only, not a change to the standard immutable matrix.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
: "${GHCR_TOKEN:?Missing read-only GHCR token}"
: "${GITHUB_ACTOR:?Missing GitHub actor}"
matrix="$(python3 ci/consumer/prepare-matrix.py matrix | sed -n 's/^integration_matrix=//p')"
image="$(python3 -c 'import json,sys; print(next(x["image"] for x in json.load(sys.stdin)["include"] if x["php"]=="8.4"))' <<<"$matrix")"
db_image="$(python3 -c 'import json,sys; print(next(x["db_image"] for x in json.load(sys.stdin)["include"] if x["php"]=="8.4"))' <<<"$matrix")"
version="$(bash scripts/version.sh)"
archive="dist/wp-internals-$version.zip"
test -f "$archive"
network="wpi-media-${GITHUB_RUN_ID:-$$}-${GITHUB_RUN_ATTEMPT:-1}"
database="$network-db"
cleanup(){ docker rm -f "$database" >/dev/null 2>&1 || true; docker network rm "$network" >/dev/null 2>&1 || true; docker logout ghcr.io >/dev/null 2>&1 || true; }
trap cleanup EXIT
printf '%s' "$GHCR_TOKEN" | docker login ghcr.io -u "$GITHUB_ACTOR" --password-stdin
unset GHCR_TOKEN
docker pull "$image"
docker network create "$network" >/dev/null
docker run --detach --name "$database" --network "$network" --network-alias database \
    -e MYSQL_ROOT_PASSWORD=disposable-root -e MYSQL_DATABASE=wordpress \
    -e MYSQL_USER=wordpress -e MYSQL_PASSWORD=disposable-wordpress "$db_image" >/dev/null
ready=false
for attempt in {1..60}; do
    if docker exec "$database" mariadb-admin ping -h 127.0.0.1 -u root -pdisposable-root >/dev/null 2>&1; then ready=true; break; fi
    sleep 2
done
[[ "$ready" == true ]]
# Ephemeral container based on the verified immutable image; compile only
# the optional PNG editor extension if needed, without publishing an image.
docker run --rm -i --network "$network" -v "$root:/workspace:ro" \
    -e WPI_DISPOSABLE_TEST_SITE=yes -e WP_CLI_ALLOW_ROOT=1 -e WPI_ARCHIVE="$archive" -e WPI_MAIN_UPGRADE_ARCHIVE="${WPI_MAIN_UPGRADE_ARCHIVE:-}" \
    "$image" bash -s <<'BASH'
set -euo pipefail
if ! php -r 'exit(extension_loaded("gd") && function_exists("imagecreatefrompng") ? 0 : 1);'; then
    apt-get -o Acquire::Retries=3 -o APT::Update::Error-Mode=any update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends libpng-dev
    docker-php-ext-install -j2 gd
fi
php -r 'if(!extension_loaded("gd") || !function_exists("imagecreatefrompng"))exit(1); echo "PASS: real GD PNG support enabled in disposable fixture.".PHP_EOL;'
(cd /opt/uibms/wordpress && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
site="$(mktemp -d)"
cp -a /opt/uibms/wordpress/. "$site/"
wp_test(){ wp --path="$site" "$@"; }
wp_test config create --dbname=wordpress --dbprefix=wpi_media_ --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
wp_test config set DISABLE_WP_CRON true --raw --type=constant
wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
wp_test core install --url=http://example.invalid --title='Disposable media test' --admin_user=ci_admin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email
if [[ -n "$WPI_MAIN_UPGRADE_ARCHIVE" ]]; then
    [[ "$WPI_MAIN_UPGRADE_ARCHIVE" == dist/wp-internals-main-baseline-0.0.7.zip ]]
    wp_test plugin install "/workspace/$WPI_MAIN_UPGRADE_ARCHIVE" --activate
    [[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.7 ]]
    wp_test eval-file /workspace/tests/upgrade-main-wordpress.php before
    wp_test plugin install "/workspace/$WPI_ARCHIVE" --force
    wp_test plugin is-active wp-internals
    wp_test eval-file /workspace/tests/upgrade-main-wordpress.php after
else
    wp_test plugin install "/workspace/$WPI_ARCHIVE" --activate
fi
wp_test eval-file /workspace/tests/core-functions-media-wordpress.php
(cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
echo 'PASS: pinned WordPress fixture files unchanged after actual native GD test.'
BASH
