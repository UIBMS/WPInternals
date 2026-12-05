#!/usr/bin/env bash
# Native disposable component diagnostics, exact prior release and HTTP/CLI tests.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || exit 1
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
baseline="$root/dist/wp-internals-components-baseline-0.0.38.zip"
(
    git_home="$(mktemp -d)"
    trap 'rm -rf "$git_home"' EXIT
    export HOME="$git_home"
    git config --global --add safe.directory "$root"
    git -C "$root" archive --format=zip --output="$baseline" c321ba40ef6d42b8453022bb61c3e827824398fa wp-internals
)
unzip -p "$baseline" wp-internals/wp-internals.php | grep -F 'Version: 0.0.38'
site="$(mktemp -d)"; work="$(mktemp -d)"
url=http://127.0.0.1:8083
cp -a /opt/uibms/wordpress/. "$site/"
wp_test(){ wp --path="$site" --url="$url" "$@"; }
wp_test config create --dbname=wordpress --dbprefix=wpi_components_ --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
wp_test config set DISABLE_WP_CRON true --raw --type=constant
wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
wp_test config set WP_HTTP_BLOCK_EXTERNAL true --raw --type=constant
wp_test config set WPI_AUTOMATION_FIXTURE true --raw --type=constant
wp_test core install --title='Disposable components' --admin_user=ciadmin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email
mkdir -p "$site/wp-content/mu-plugins"
cp "$root/tests/frontend-probe.php" "$site/wp-content/mu-plugins/wpi-ci-frontend.php"
cp "$root/tests/automation-mu.php" "$site/wp-content/mu-plugins/wpi-ci-automation.php"
wp_test eval '_set_cron_array(array());'
wp_test option update timezone_string Europe/Nicosia
wp_test user create cireader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123
php -S 127.0.0.1:8083 -t "$site" >"$work/server.log" 2>&1 &
pid=$!
cleanup(){ local code=$?; if [[ "$code" != 0 ]]; then tail -n 100 "$work/server.log" || true; fi; kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; rm -rf "$site" "$work"; }
trap cleanup EXIT
request(){ curl --max-time 30 "$@"; }
ready=false
for attempt in {1..20}; do if request -fsS "$url/" >/dev/null; then ready=true; break; fi; sleep 1; done
[[ "$ready" == true ]]
sample(){
    local name="$1" key
    request -fsS -D "$work/$name.headers" -o "$work/$name.html" "$url/"
    awk 'tolower($1)=="x-wpi-boot-queries:" {gsub(/\r/,"",$2);print $2}' "$work/$name.headers" >"$work/$name.count"
    grep -Eq '^[0-9]+$' "$work/$name.count"
    for key in x-wpi-admin-loaded: x-wpi-plugin-http: x-wpi-storage-queries: x-wpi-engine-loaded:; do
        [[ "$(awk -v key="$key" 'tolower($1)==key {gsub(/\r/,"",$2);print $2}' "$work/$name.headers")" == 0 ]]
    done
    ! grep -Eiq '<(script|link)[^>]+(wp-internals/|wp-internals[^>]*\.(css|js))' "$work/$name.html"
}
phase(){ wp_test eval-file "$root/tests/components-wordpress.php" "$1"; }
phase fixtures
sample baseline
wp_test plugin install "$baseline" --activate
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.38 ]]
phase seed
wp_test cron event run uibms_wpi_automation_dispatch
phase prior
wp_test plugin install "$archive" --force
wp_test plugin is-active wp-internals
phase inert
sample upgraded
cmp "$work/baseline.count" "$work/upgraded.count"
login(){
    local user="$1" pass="$2" jar="$3"
    request -fsS -c "$jar" "$url/wp-login.php" -o /dev/null
    request -fsS -b "$jar" -c "$jar" --data-urlencode "log=$user" --data-urlencode "pwd=$pass" --data-urlencode "redirect_to=$url/wp-admin/" --data 'testcookie=1&wp-submit=Log+In' "$url/wp-login.php" -o /dev/null
    grep -q wordpress_logged_in_ "$jar"
}
login ciadmin disposable-ci-password-123 "$work/admin.cookies"
login cireader disposable-ci-reader-password-123 "$work/reader.cookies"
dashboard="$url/wp-admin/admin.php?page=wp-internals&wpi_view=components"
post="$url/wp-admin/admin-post.php"
request -fsS -b "$work/admin.cookies" "$dashboard" -o "$work/empty.html"
grep -Fq 'id="wpi-components"' "$work/empty.html"
grep -Fq 'No recorded component observation' "$work/empty.html"
nonce="$(sed -nE 's/.*name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/empty.html" | head -n 1)"
[[ "$nonce" =~ ^[a-zA-Z0-9]+$ ]]
status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' "$dashboard")"
[[ "$status" == 403 ]]
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_run_diagnostics&wpi_group=components.plugins")"
[[ "$status" == 405 ]]
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_group=components.plugins&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]]
status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data "action=wpi_run_diagnostics&wpi_group=components.plugins&wpi_nonce=$nonce" "$post")"
[[ "$status" == 403 ]]
phase inert
phase native
request -fsS -b "$work/admin.cookies" "$dashboard&wpi_category=components.plugins" -o "$work/records.html"
grep -Fq 'DIA Fixture Active' "$work/records.html"
grep -Fq 'Recorded component detail' "$work/records.html"
! grep -Fq 'PRIVATE_COMPONENT_CONTENT_FIXTURE' "$work/records.html"
status="$(request -sS -b "$work/admin.cookies" -D "$work/posted.headers" -o /dev/null -w '%{http_code}' --data "action=wpi_run_diagnostics&wpi_group=components.plugins&wpi_nonce=$nonce" "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_view=components&wpi_run=saved&wpi_category=components.plugins' "$work/posted.headers"
# Save a new exact rollback checkpoint after the successful HTTP source commit.
wp_test eval 'global $wpdb; $s=get_option("wpi_ci_components_completed"); $s["canonical"]=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}uibms_diagnostics ORDER BY id",ARRAY_A);$s["reports"]=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}uibms_wpi_components ORDER BY report_key",ARRAY_A);update_option("wpi_ci_components_completed",$s,false);'
request -fsS -b "$work/admin.cookies" "$url/wp-admin/admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history&wpi_area=components&wpi_check=components.plugins&wpi_lane=manual_web" -o "$work/history.html"
grep -Fq 'id="wpi-history"' "$work/history.html"
sample initialized
cmp "$work/baseline.count" "$work/initialized.count"
wp_test plugin install "$baseline" --force
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.38 ]]
phase rollback
wp_test plugin install "$archive" --force
wp_test plugin is-active wp-internals
phase rollback
# Separately prove the actual native ZIP overwrite path preserves existing
# enabled grants; keep the prior disabled rollback coverage above unchanged.
wp_test plugin install "$baseline" --force
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.38 ]]
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" seed
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" overwrite "$archive"
[[ "$(wp_test plugin get wp-internals --field=version)" == "$(bash "$root/scripts/version.sh")" ]]
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" check
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" overwrite "$baseline"
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.38 ]]
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" check
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" overwrite "$archive"
wp_test eval-file "$root/tests/deploy-automation-wordpress.php" check
wp_test eval-file "$root/tests/component-work-wordpress.php" "$work"
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_component_work")"
[[ "$status" == 405 ]]
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_component_work&wpi_category=components.plugins&wpi_operation=refresh&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]]
status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_component_work&wpi_category=components.plugins&wpi_operation=refresh' "$post")"
[[ "$status" == 403 ]]
request -fsS -b "$work/admin.cookies" "$dashboard&wpi_category=components.vulnerabilities" -o "$work/advisories.html"
grep -Fq 'Recorded component coverage' "$work/advisories.html"
sample maintained
cmp "$work/baseline.count" "$work/maintained.count"
(cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
echo "PASS: DIA-06 exact prior release, native HTTP permission and POST, read-only History, rollback and frontend parity."
