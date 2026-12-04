#!/usr/bin/env bash
# No live site or external network access; use the existing pinned CI image and database.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || exit 1
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
baseline="$root/dist/wp-internals-multisite-baseline-0.0.34.zip"
git -C "$root" archive --format=zip --output="$baseline" 6d93d1a080bd727ecccc7c77a652d4986992eb4f wp-internals
unzip -p "$baseline" wp-internals/wp-internals.php | grep -F 'Version: 0.0.34'
test -f "$archive"
for mode in directory subdomain; do
    site="$(mktemp -d)"
    cp -a /opt/uibms/wordpress/. "$site/"
    host="wpi-ms-$mode.test"
    wp_test(){ wp --path="$site" --url="http://$host" "$@"; }
    wp_test config create --dbname=wordpress --dbprefix="wpi_ms_${mode}_" --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
    wp_test config set DISABLE_WP_CRON true --raw --type=constant
    wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
    wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
    wp_test config set WP_HTTP_BLOCK_EXTERNAL true --raw --type=constant
    flags=()
    if [[ "$mode" == subdomain ]]; then flags+=(--subdomains); fi
    wp_test core multisite-install --title='Disposable multisite' --admin_user=ci_admin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email "${flags[@]}"
    export WPI_MS_SUPER="$(wp_test user get ci_admin --field=ID)"
    export WPI_MS_OTHER_SITE="$(wp_test site create --slug=second --title='Second fixture' --email=ci@example.invalid --porcelain)"
    export WPI_MS_ADMIN="$(wp_test user create ci_site_admin admin@example.invalid --role=administrator --user_pass=disposable-ci-admin-password-123 --porcelain)"
    export WPI_MS_READER="$(wp_test user create ci_reader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123 --porcelain)"
    wp_test eval 'wp_update_network_counts();'
    wp_test plugin install "$baseline"
    if [[ "$mode" == subdomain ]]; then wp_test plugin activate wp-internals --network; else wp_test plugin activate wp-internals; fi
    [[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.34 ]]
    wp_test eval-file "$root/tests/core-multisite-wordpress.php" seed
    wp_test plugin install "$archive" --force
    [[ "$(wp_test plugin get wp-internals --field=version)" == "$(bash "$root/scripts/version.sh")" ]]
    wp_test plugin is-active wp-internals
    wp_test eval-file "$root/tests/core-multisite-wordpress.php"
    (cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
    printf 'PASS: disposable %s multisite fixture with retained prior data and correct activation scope.\n' "$mode"
    rm -rf "$site"
done
