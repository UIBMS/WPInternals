#!/usr/bin/env bash
# Native disposable history upgrade, HTTP/CLI, failure and retention tests.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || exit 1
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
baseline="$root/dist/wp-internals-history-baseline-0.0.36.zip"
(
    git_home="$(mktemp -d)"
    trap 'rm -rf "$git_home"' EXIT
    export HOME="$git_home"
    git config --global --add safe.directory "$root"
    git -C "$root" archive --format=zip --output="$baseline" b06127d70f64c3f75a0966d1ff809270a2322cdf wp-internals
)
unzip -p "$baseline" wp-internals/wp-internals.php | grep -F 'Version: 0.0.36'
site="$(mktemp -d)"; work="$(mktemp -d)"
url=http://127.0.0.1:8082
cp -a /opt/uibms/wordpress/. "$site/"
wp_test(){ wp --path="$site" --url="$url" "$@"; }
wp_test config create --dbname=wordpress --dbprefix=wpi_hist_ --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
wp_test config set DISABLE_WP_CRON true --raw --type=constant
wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
wp_test config set WP_HTTP_BLOCK_EXTERNAL true --raw --type=constant
wp_test config set WPI_AUTOMATION_FIXTURE true --raw --type=constant
wp_test core install --title='Disposable history' --admin_user=ciadmin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email
mkdir -p "$site/wp-content/mu-plugins"
cp "$root/tests/frontend-probe.php" "$site/wp-content/mu-plugins/wpi-ci-frontend.php"
cp "$root/tests/automation-mu.php" "$site/wp-content/mu-plugins/wpi-ci-automation.php"
wp_test eval '_set_cron_array(array());'
wp_test option update timezone_string Europe/Nicosia
wp_test user create cireader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123
php -S 127.0.0.1:8082 -t "$site" >"$work/server.log" 2>&1 &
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
phase(){ wp_test eval-file "$root/tests/history-wordpress.php" "$1"; }
sample baseline
wp_test plugin install "$baseline" --activate
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.36 ]]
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
history="$url/wp-admin/admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history"
request -fsS -b "$work/admin.cookies" "$history&wpi_area=runtime&wpi_check=runtime.php_version&wpi_lane=legacy&wpi_range=retained" -o "$work/legacy.html"
grep -Fq 'id="wpi-history"' "$work/legacy.html"
grep -Fq 'Method provenance not recorded' "$work/legacy.html"
! grep -Fq 'wp-internals-core-scan-js' "$work/legacy.html"
! grep -Fq 'wp-internals-infrastructure-js' "$work/legacy.html"
status="$(request -sS -b "$work/reader.cookies" -o "$work/denied.html" -w '%{http_code}' "$history&wpi_area=runtime&wpi_check=runtime.php_version")"
[[ "$status" == 403 ]]
! grep -Fq 'id="wpi-history"' "$work/denied.html"
phase inert
phase manual
request -fsS -b "$work/admin.cookies" "$history&wpi_area=runtime&wpi_check=runtime.php_version&wpi_lane=manual_cli&wpi_range=retained" -o "$work/manual.html"
grep -Fq 'No change among compared fields' "$work/manual.html"
grep -Fq '2 retained observations in this selection.' "$work/manual.html"
sample enabled
cmp "$work/baseline.count" "$work/enabled.count"
request -fsS "$url/wp-cron.php" -o "$work/cron.html"
phase cron
wp_test cron event run uibms_wpi_automation_dispatch
phase cli
wp_test cron event run uibms_wpi_automation_dispatch
phase recovery
wp_test cron event run uibms_wpi_automation_dispatch
phase partial
request -fsS -b "$work/admin.cookies" "$history&wpi_area=core&wpi_check=core.audit_version&wpi_lane=scheduled_cli&wpi_range=retained" -o "$work/partial.html"
grep -Fq 'Comparable evidence unavailable or incomplete' "$work/partial.html"
grep -Fq 'Last retained usable observation' "$work/partial.html"
phase failures
phase capacity
wp_test cron event run uibms_wpi_automation_dispatch
phase capped
sample initialized
cmp "$work/baseline.count" "$work/initialized.count"
wp_test plugin install "$baseline" --force
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.36 ]]
wp_test plugin install "$archive" --force
wp_test plugin is-active wp-internals
phase rollback
(cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
echo "PASS: WPDI-08 exact prior release upgrade, native source history, read-only HTTP, failure isolation, retention, disabled rollback and frontend parity."
