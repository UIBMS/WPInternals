#!/usr/bin/env bash
# Actual native events and intercepted mail on a pinned disposable single site only.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || exit 1
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
baseline="$root/dist/wp-internals-automation-baseline-0.0.35.zip"
(
    git_home="$(mktemp -d)"
    trap 'rm -rf "$git_home"' EXIT
    export HOME="$git_home"
    git config --global --add safe.directory "$root"
    git -C "$root" archive --format=zip --output="$baseline" 50ba93cb8360e2890a88a792f73e5c35559b3ad4 wp-internals
)
unzip -p "$baseline" wp-internals/wp-internals.php | grep -F 'Version: 0.0.35'
site="$(mktemp -d)"; work="$(mktemp -d)"
url=http://127.0.0.1:8081
cp -a /opt/uibms/wordpress/. "$site/"
wp_test(){ wp --path="$site" --url="$url" "$@"; }
wp_test config create --dbname=wordpress --dbprefix=wpi_auto_ --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
wp_test config set DISABLE_WP_CRON true --raw --type=constant
wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
wp_test config set WP_HTTP_BLOCK_EXTERNAL true --raw --type=constant
wp_test config set WPI_AUTOMATION_FIXTURE true --raw --type=constant
wp_test core install --title='Disposable automation' --admin_user=ciadmin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email
mkdir -p "$site/wp-content/mu-plugins"
cp "$root/tests/frontend-probe.php" "$site/wp-content/mu-plugins/wpi-ci-frontend.php"
cp "$root/tests/automation-mu.php" "$site/wp-content/mu-plugins/wpi-ci-automation.php"
wp_test eval '_set_cron_array(array());'
wp_test option update timezone_string Europe/Nicosia
wp_test user create cireader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123
wp_test user create ciautoowner owner@example.invalid --role=administrator --user_pass=disposable-ci-owner-password-123
php -S 127.0.0.1:8081 -t "$site" >"$work/server.log" 2>&1 &
pid=$!
cleanup(){ local code=$?; if [[ "$code" != 0 ]]; then tail -n 120 "$work/server.log" || true; fi; kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; rm -rf "$site" "$work"; }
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
phase(){ wp_test eval-file "$root/tests/automation-wordpress.php" "$1"; }
sample baseline
wp_test plugin install "$baseline" --activate
[[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.35 ]]
phase seed
wp_test plugin install "$archive" --force
wp_test plugin is-active wp-internals
phase inert
sample disabled
cmp "$work/baseline.count" "$work/disabled.count"
login(){
    local user="$1" pass="$2" jar="$3"
    request -fsS -c "$jar" "$url/wp-login.php" -o /dev/null
    request -fsS -b "$jar" -c "$jar" --data-urlencode "log=$user" --data-urlencode "pwd=$pass" --data-urlencode "redirect_to=$url/wp-admin/" --data 'testcookie=1&wp-submit=Log+In' "$url/wp-login.php" -o /dev/null
    grep -q wordpress_logged_in_ "$jar"
}
login ciadmin disposable-ci-password-123 "$work/admin.cookies"
login cireader disposable-ci-reader-password-123 "$work/reader.cookies"
dashboard="$url/wp-admin/admin.php?page=wp-internals&wpi_view=settings&wpi_settings_category=automation"
legacy="$url/wp-admin/admin.php?page=wp-internals&wpi_view=automation"
post="$url/wp-admin/admin-post.php"
request -fsS -b "$work/admin.cookies" "$dashboard" -o "$work/schedule.html"
grep -Fq 'id="wpi-automation"' "$work/schedule.html"
grep -Fq 'id="wpi-settings-heading"' "$work/schedule.html"
grep -Fq 'wpi_settings_category=automation' "$work/schedule.html"
! grep -Fq 'wpi_settings_nonce' "$work/schedule.html"
request -fsS -b "$work/admin.cookies" "$legacy" -o "$work/legacy-schedule.html"
grep -Fq 'id="wpi-automation"' "$work/legacy-schedule.html"
grep -Fq 'id="wpi-settings-heading"' "$work/legacy-schedule.html"
request -fsS -b "$work/admin.cookies" "$legacy&wpi_tab=notifications" -o "$work/legacy-notifications.html"
grep -Fq 'Local inbox' "$work/legacy-notifications.html"
request -fsS -b "$work/admin.cookies" "$url/wp-admin/admin.php?page=wp-internals&wpi_view=settings" -o "$work/settings.html"
grep -Fq 'wpi_settings_category=automation' "$work/settings.html"
! grep -Fq 'id="wpi-automation"' "$work/settings.html"
status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' "$dashboard")"
[[ "$status" == 403 ]]
grep -Fq 'Nothing runs until you explicitly enable it.' "$work/schedule.html"
! grep -Eq 'name="wpi_enabled" value="1" checked' "$work/schedule.html"
nonce="$(sed -nE 's/.*name="wpi_action" value="save_profile".*name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/schedule.html" | head -n 1)"
[[ "$nonce" =~ ^[a-zA-Z0-9]+$ ]]
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_automation&wpi_action=save_profile")"
[[ "$status" == 405 ]]
status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data "action=wpi_automation&wpi_action=save_profile&wpi_nonce=$nonce" "$post")"
[[ "$status" == 403 ]]
status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data "action=wpi_automation&wpi_action=save_profile&wpi_nonce=invalid" "$post")"
[[ "$status" == 403 ]]
status="$(request -sS -b "$work/admin.cookies" -D "$work/invalid.headers" -o /dev/null -w '%{http_code}' --data "action=wpi_automation&wpi_action=save_profile&wpi_nonce=$nonce&wpi_profile=wordpress&wpi_enabled=1&wpi_hours=0" "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_view=settings&wpi_settings_category=automation&wpi_tab=schedules&wpi_auto_result=restricted' "$work/invalid.headers"
phase inert
status="$(request -sS -b "$work/admin.cookies" -D "$work/enable.headers" -o /dev/null -w '%{http_code}' --data "action=wpi_automation&wpi_action=save_profile&wpi_nonce=$nonce&wpi_profile=wordpress&wpi_enabled=1&wpi_hours=1&blog_id=999" "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_view=settings&wpi_settings_category=automation&wpi_tab=schedules&wpi_auto_result=saved' "$work/enable.headers"
phase setup
sample enabled
cmp "$work/baseline.count" "$work/enabled.count"
# Only the owned due event exists; the unrelated fixture sentinel is in the future.
request -fsS "$url/wp-cron.php" -o "$work/cron.html"
phase check_cron
wp_test cron event run uibms_wpi_automation_dispatch
phase check_repeat
wp_test cron event run uibms_wpi_automation_digest
phase check_empty
wp_test cron event run uibms_wpi_automation_dispatch
phase check_recovery
wp_test cron event run uibms_wpi_automation_dispatch
phase check_recur
wp_test cron event run uibms_wpi_automation_digest
phase check_mail
wp_test cron event run uibms_wpi_automation_digest
phase check_rate
wp_test cron event run uibms_wpi_automation_digest
phase check_failure
wp_test cron event run uibms_wpi_automation_digest
phase check_changed
wp_test cron event run uibms_wpi_automation_dispatch
phase check_db
wp_test cron event run uibms_wpi_automation_dispatch
phase check_php
wp_test cron event run uibms_wpi_automation_dispatch
phase check_revoked
request -fsS -b "$work/admin.cookies" "$dashboard&wpi_tab=notifications" -o "$work/notifications.html"
grep -Fq 'Local inbox' "$work/notifications.html"
grep -Fq 'Warnings and critical findings' "$work/notifications.html"
grep -Fq 'Warning' "$work/notifications.html"
! grep -Fq 'PRIVATE' "$work/notifications.html"
phase capacity
sample initialized
cmp "$work/baseline.count" "$work/initialized.count"
wp_test plugin deactivate wp-internals
wp_test plugin activate wp-internals
phase disabled
wp_test plugin install "$baseline" --force
wp_test plugin install "$archive" --force
phase disabled
(cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
echo "PASS: real native Cron and CLI automation, HTTP permissions, intercepted email, upgrade/lifecycle, frontend parity and unchanged WordPress fixture."
