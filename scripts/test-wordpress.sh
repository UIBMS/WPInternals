#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
: "${WP_TEST_PATH:?Set WP_TEST_PATH to a disposable, installed WordPress directory}"
: "${WP_TEST_URL:?Set WP_TEST_URL to its local HTTP address}"
WP_CLI="${WP_CLI:-wp}"
wp_test() { "$WP_CLI" --path="$WP_TEST_PATH" "$@"; }
# Only an explicitly designated disposable installation may be used.
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || { echo 'Refusing to modify a non-disposable site.' >&2; exit 1; }
[[ "$WP_TEST_URL" =~ ^http://(127\.0\.0\.1|localhost):[0-9]+$ ]] || { echo 'Only loopback test URLs are permitted.' >&2; exit 1; }
[[ -f "$WP_TEST_PATH/wp-config.php" ]] || { echo 'Missing test wp-config.php' >&2; exit 1; }
set -E
trap 'printf "FAIL: HTTP test at line %s\n" "$LINENO" >&2' ERR
wp_test core is-installed
wp_test plugin install "$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip" --force
mkdir -p "$WP_TEST_PATH/wp-content/mu-plugins"
cp "$root/tests/frontend-probe.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-probe.php"
work="$(mktemp -d)"
cleanup() { rm -f "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-probe.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-checksums.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-health.php"; rm -rf "$work"; }
trap cleanup EXIT
sample() {
  local name="$1" key count
  curl -fsS --max-time 30 "$WP_TEST_URL/" >/dev/null
  curl -fsS --max-time 30 -D "$work/$name.headers" -o "$work/$name.html" "$WP_TEST_URL/"
  awk 'tolower($1)=="x-wpi-boot-queries:" {gsub(/\r/,"",$2); print $2}' "$work/$name.headers" > "$work/$name.count"
  grep -Eq '^[0-9]+$' "$work/$name.count"
  for key in x-wpi-admin-loaded: x-wpi-plugin-http: x-wpi-storage-queries: x-wpi-engine-loaded:; do
    count="$(awk -v key="$key" 'tolower($1)==key {gsub(/\r/,"",$2); print $2}' "$work/$name.headers")"
    [[ "$count" == 0 ]] || { echo "FAIL: $key $count during $name" >&2; exit 1; }
  done
  test -s "$work/$name.html"
}
if wp_test plugin is-active wp-internals; then wp_test plugin deactivate wp-internals; fi
sample baseline
wp_test plugin activate wp-internals
wp_test plugin is-active wp-internals
sample active
if ! cmp -s "$work/baseline.count" "$work/active.count"; then
  echo "FAIL: plugin load changed boot query count ($(cat "$work/baseline.count") -> $(cat "$work/active.count"))" >&2
  exit 1
fi
if grep -Eiq '<(script|link)[^>]+(wp-internals/|wp-internals[^>]*\.css|wp-internals[^>]*\.js)' "$work/active.html"; then
  echo 'FAIL: detected plugin asset on public page.' >&2; exit 1
fi
printf 'PASS: public bootstrap query parity (%s), no public admin classes, attributable boot HTTP calls or assets.\n' "$(cat "$work/active.count")"
# Actual browser-facing admin routes via HTTP and real WordPress sessions.
login() {
  local user="$1" password="$2" jar="$3"
  curl -fsS --max-time 30 -c "$jar" "$WP_TEST_URL/wp-login.php" -o "$work/login.html"
  if grep -Eq 'wp-internals-(uibms|custom|admin)-css' "$work/login.html"; then
    echo 'FAIL: plugin styles on login screen.' >&2; exit 1
  fi
  curl -fsS --max-time 30 -b "$jar" -c "$jar" \
    --data-urlencode "log=$user" --data-urlencode "pwd=$password" \
    --data-urlencode "redirect_to=$WP_TEST_URL/wp-admin/" \
    --data 'testcookie=1&wp-submit=Log+In' \
    "$WP_TEST_URL/wp-login.php" -o /dev/null
  grep -q 'wordpress_logged_in_' "$jar" || { echo "FAIL: no authenticated cookie for $user" >&2; exit 1; }
}
no_dashboard() {
  if grep -Eq 'id="wpi-dashboard"|wp-internals-(uibms|custom|admin)-css' "$1"; then
    echo 'FAIL: dashboard or plugin CSS leaked to another screen.' >&2; exit 1
  fi
}
dashboard="$WP_TEST_URL/wp-admin/admin.php?page=wp-internals"
status="$(curl -sS --max-time 30 -o "$work/anonymous.html" -w '%{http_code}' "$dashboard")"
[[ "$status" == 302 || "$status" == 303 ]] || { echo "FAIL: anonymous HTTP status $status" >&2; exit 1; }
no_dashboard "$work/anonymous.html"
login ci_admin disposable-ci-password-123 "$work/admin.cookies"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard" -o "$work/admin.html"
grep -Fq 'id="wpi-dashboard"' "$work/admin.html"
grep -Fq 'data-theme="light"' "$work/admin.html"
grep -Fq 'Not yet analyzed' "$work/admin.html"
grep -Fq 'Automatic diagnostics are optional; no automatic repairs or setting changes.' "$work/admin.html"
grep -Fq '<details>' "$work/admin.html"
grep -Eq "id=['\"]wp-internals-uibms-css['\"]" "$work/admin.html"
grep -Eq "id=['\"]wp-internals-custom-css['\"]" "$work/admin.html"
grep -Eq "id=['\"]wp-internals-admin-css['\"]" "$work/admin.html"
for appearance in 'data-palette="custom"' 'data-density="compact"' 'data-shape="sharp"' 'data-border="subtle"' 'data-shadow="default"'; do
  grep -Fq "$appearance" "$work/admin.html"
done
# WordPress must emit styles in framework -> configuration -> bridge order.
framework_line="$(grep -nE "id=['\"]wp-internals-uibms-css['\"]" "$work/admin.html" | head -n 1 | cut -d: -f1)"
custom_line="$(grep -nE "id=['\"]wp-internals-custom-css['\"]" "$work/admin.html" | head -n 1 | cut -d: -f1)"
admin_line="$(grep -nE "id=['\"]wp-internals-admin-css['\"]" "$work/admin.html" | head -n 1 | cut -d: -f1)"
[[ "$framework_line" -lt "$custom_line" && "$custom_line" -lt "$admin_line" ]]
grep -Fq 'wp-internals-navigation-js' "$work/admin.html"
if grep -Eiq '<script[^>]+wp-internals/assets/js/(core-scan|infrastructure|component-advisory|php-performance|database-performance)\.js' "$work/admin.html"; then
    echo "FAIL: unrelated module scripts loaded on Overview" >&2; exit 1
fi
# Authenticated read-only native screen fragments; no full WP admin chrome.
nav_nonce="$(sed -nE 's/.*data-wpi-nav-nonce="([^"]+)".*/\1/p' "$work/admin.html" | head -n 1)"
[[ "$nav_nonce" =~ ^[a-zA-Z0-9]+$ ]]
for view in overview core database runtime components health site_info infrastructure findings settings; do
    curl -fsS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" "$dashboard&wpi_view=$view" -o "$work/nav-$view.json"
    php -r '$x=json_decode(file_get_contents($argv[1]),true);$h=$x["data"]["html"]??"";if(($x["success"]??null)!==true||!is_string($h)||strpos($h,"id=\"wpi-dashboard\"")===false||strpos($h,"id=\"wpadminbar\"")!==false||strpos($h,"data-wpi-view=\"".$argv[2]."\"")===false){fwrite(STDERR,"FAIL: fragment ".$argv[2]."\n");exit(1);}' "$work/nav-$view.json" "$view"
done
nav_status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H 'X-WPI-Nav-Nonce: invalid' -o /dev/null -w '%{http_code}' "$dashboard")"
[[ "$nav_status" == 403 ]]
nav_status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" -o /dev/null -w '%{http_code}' --data 'wpi_info_action=refresh' "$dashboard&wpi_view=overview")"
[[ "$nav_status" == 400 ]]

for asset in uibms.scoped.min.css uibms-custom.css admin.css; do
  curl -fsS --max-time 30 "$WP_TEST_URL/wp-content/plugins/wp-internals/assets/css/$asset" -o "$work/$asset"
  cmp "$root/wp-internals/assets/css/$asset" "$work/$asset"
done
curl -fsS --max-time 30 -b "$work/admin.cookies" "$WP_TEST_URL/wp-admin/index.php" -o "$work/other-admin.html"
no_dashboard "$work/other-admin.html"
wp_test user create wpi_ci_reader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123 --porcelain >/dev/null
login wpi_ci_reader disposable-ci-reader-password-123 "$work/reader.cookies"
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o "$work/denied.html" -w '%{http_code}' "$dashboard")"
[[ "$status" == 403 ]] || { echo "FAIL: subscriber HTTP status $status" >&2; exit 1; }
no_dashboard "$work/denied.html"
printf 'PASS: actual administrator dashboard, exact served local CSS, no unrelated screen assets, anonymous redirect, subscriber 403.\n'
# Fresh activation and read-only dashboard do not create storage.
wp_test eval 'global $wpdb; if (get_option("uibms_wpi_schema_version",false)!==false || $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix."uibms_diagnostics")))!==null || $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix."uibms_events")))!==null) { exit(1); }'
nonce="$(sed -nE 's/.*name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/admin.html" | head -n 1)"
[[ "$nonce" =~ ^[a-zA-Z0-9]+$ ]]
post="$WP_TEST_URL/wp-admin/admin-post.php"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_run_diagnostics")"
[[ "$status" == 405 ]] || { echo "FAIL: diagnostic GET status $status" >&2; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]] || { echo "FAIL: invalid nonce status $status" >&2; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/run.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics' "$post")"
[[ "$status" == 303 ]] || { echo "FAIL: diagnostic POST status $status" >&2; exit 1; }
grep -Eiq '^location: .*wpi_run=saved' "$work/run.headers" || { echo 'FAIL: authorized run not saved' >&2; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=findings" -o "$work/results.html"
grep -Fq 'Recent findings' "$work/results.html"
grep -Fq 'runtime_version_observed' "$work/results.html"
grep -Fq 'data-theme="light"' "$work/results.html"
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics' "$post")"
[[ "$status" == 403 ]] || { echo "FAIL: subscriber action status $status" >&2; exit 1; }
status="$(curl -sS --max-time 30 -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics' "$post")"
[[ "$status" == 400 || "$status" == 403 ]] || { echo "FAIL: anonymous action status $status" >&2; exit 1; }
wp_test eval-file "$root/tests/storage-wordpress.php"
# Preserve DIA-02 storage tests, then exercise the newly allowlisted groups.
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=unknown' "$post")"
[[ "$status" == 400 ]] || { echo "FAIL: unknown group status $status" >&2; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group[]=core' "$post")"
[[ "$status" == 400 ]] || { echo "FAIL: array group status $status" >&2; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" -o "$work/core-response.json" -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core' "$post")"
[[ "$status" == 200 ]]
php -r '$x=json_decode(file_get_contents($argv[1]),true);if(($x["success"]??null)!==true||strpos($x["data"]["location"]??"","wpi_view=core&wpi_run=saved")===false){fwrite(STDERR,"FAIL: core action envelope\n");exit(1);}' "$work/core-response.json"
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" -o /dev/null -w '%{http_code}' "$dashboard")"
[[ "$status" == 403 ]]
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core" -o "$work/core.html"
for id in core.version core.https core.debug core.memory core.cron core.filesystem core.dropins core.connectivity; do
    grep -Fq "$id" "$work/core.html"
done
grep -Fq 'Run native connectivity checks in WP Internals' "$work/core.html"
grep -Fq 'wpi-core-controls-heading' "$work/core.html"
cp "$root/tests/core-http-fixture.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-checksums.php"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/integrity.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=integrity' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved' "$work/integrity.headers" || { echo 'FAIL: integrity group not saved' >&2; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core" -o "$work/integrity.html"
grep -Fq 'core_integrity_sample_matched' "$work/integrity.html"
grep -Fq 'data-theme="light"' "$work/integrity.html"
rm -f "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-checksums.php"
wp_test eval-file "$root/tests/core-wordpress.php"
# DIA-04: real authorized database group and explicit negative authorization.
wp_test eval-file "$root/tests/database-wordpress.php" seed
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=database' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: subscriber database action'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_group=database&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: database nonce'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/database.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=database' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved' "$work/database.headers" || { echo 'FAIL: database group not saved'; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=database" -o "$work/database.html"
for id in database.version database.connection database.tables database.options database.transients database.revisions; do
    grep -Fq "$id" "$work/database.html"
done
grep -Fq 'Options and autoload payload' "$work/database.html"
if grep -Fq 'wpi_ci_private_option_name' "$work/database.html"; then echo 'FAIL: private option name exposed'; exit 1; fi
# POL-05: explicitly request a read-only observation from the authenticated native screen.
db_nonce="$(sed -nE 's/.*data-database-nonce="([^"]+)".*/\1/p' "$work/database.html" | head -n 1)"
[[ "$db_nonce" =~ ^[a-zA-Z0-9]+$ ]]
grep -Fq 'wp-internals-database-performance-js' "$work/database.html"
db_url="$dashboard&wpi_view=database"
db_code="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Database-Observation: 1' -H "X-WPI-Database-Nonce: $db_nonce" -o /dev/null -w '%{http_code}' "$db_url")"
[[ "$db_code" == 405 ]]
db_code="$(curl -sS --max-time 30 -X POST -b "$work/admin.cookies" -H 'X-WPI-Database-Observation: 1' -H 'X-WPI-Database-Nonce: invalid' -o /dev/null -w '%{http_code}' "$db_url")"
[[ "$db_code" == 403 ]]
db_code="$(curl -sS --max-time 30 -X POST -b "$work/reader.cookies" -H 'X-WPI-Database-Observation: 1' -H "X-WPI-Database-Nonce: $db_nonce" -o /dev/null -w '%{http_code}' "$db_url")"
[[ "$db_code" == 403 ]]
curl -fsS --max-time 30 -X POST -b "$work/admin.cookies" -H 'X-WPI-Database-Observation: 1' -H "X-WPI-Database-Nonce: $db_nonce" "$db_url" -o "$work/database-monitor.json"
php -r '$x=json_decode(file_get_contents($argv[1]),true);$s=$x["data"]["sample"]??[];if(($x["success"]??null)!==true||($s["state"]??null)!=="observed"||!isset($s["latency_ms"],$s["status"]["questions"],$s["limits"]["max_connections"])||isset($s["limits"]["hostname"]))exit(1);' "$work/database-monitor.json"
wp_test eval-file "$root/tests/database-wordpress.php"
wp_test eval-file "$root/tests/database-maintenance-wordpress.php"
# POL-06 cleanup forms expose independent preview actions, not radio selection.
for op in transients spam trash_comments auto_drafts trash_posts revisions autosaves orphan_postmeta orphan_commentmeta orphan_termmeta orphan_relationships; do
    grep -Fq "data-db-cleanup=\"$op\"" "$work/database.html"
    grep -Fq "data-db-cleanup-button=\"$op\"" "$work/database.html"
done
[[ "$(grep -o 'type="radio" name="operation"' "$work/database.html" | wc -l)" -eq 4 ]]
grep -Fq 'No recorded result' "$work/database.html"
# POL-06 native HTTP authorization and actual selected-table preview/execute.
maintenance_nonce="$(sed -nE 's/.*name="wpi_db_intent" value="preview"><input type="hidden" name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/database.html" | head -n 1)"
[[ "$maintenance_nonce" =~ ^[a-zA-Z0-9]+$ ]]
payload='action=wpi_database_maintenance&wpi_db_intent=preview&operation=check&table=links'
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" --data "$payload&wpi_nonce=$maintenance_nonce" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 403 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" --data "$payload&wpi_nonce=invalid" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 403 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_database_maintenance")"
[[ "$status" == 405 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" --data "$payload&wpi_nonce=$maintenance_nonce" -D "$work/maintenance.headers" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_db_result=preview' "$work/maintenance.headers"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$db_url&wpi_db_result=preview" -o "$work/maintenance-preview.html"
grep -Fq 'data-db-maint-preview' "$work/maintenance-preview.html"
execute_nonce="$(sed -nE 's/.*name="wpi_db_intent" value="execute"><input type="hidden" name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/maintenance-preview.html" | head -n 1)"
plan_token="$(sed -nE 's/.*name="wpi_db_intent" value="execute".*name="wpi_db_token" value="([a-f0-9]{48})".*/\1/p' "$work/maintenance-preview.html" | head -n 1)"
[[ "$execute_nonce" =~ ^[a-zA-Z0-9]+$ && "$plan_token" =~ ^[a-f0-9]{48}$ ]]
execute="action=wpi_database_maintenance&wpi_db_intent=execute&wpi_nonce=$execute_nonce&wpi_db_token=$plan_token&wpi_db_confirm=1"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" --data "$execute" -D "$work/maintenance-denied.headers" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_db_result=confirmation' "$work/maintenance-denied.headers"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" --data "$execute&wpi_db_backup=1" -D "$work/maintenance-done.headers" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_db_result=completed' "$work/maintenance-done.headers"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" --data "$execute&wpi_db_backup=1" -D "$work/maintenance-replay.headers" -o /dev/null -w '%{http_code}' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_db_result=stale' "$work/maintenance-replay.headers"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$db_url&wpi_db_result=completed&wpi_db_record=$plan_token" -o "$work/maintenance-result.html"
grep -Fq 'The selected operation was verified.' "$work/maintenance-result.html"
grep -Fq '1 / 1' "$work/maintenance-result.html"
echo 'PASS: POL-06 authenticated native preview, backup confirmation, execution result, replay rejection and retained audit.'
# DIA-05 main acceptance: actual dedicated PHP and native Site Health routes.
# All new writes and intercepted requests are confined to this disposable site.
wp_test eval-file "$root/tests/runtime-health-wordpress.php" before
for group in php health_local health_rest health_loopback health_dotorg; do
    status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data "action=wpi_run_diagnostics&wpi_group=$group" "$post")"
    [[ "$status" == 403 ]] || { echo 'FAIL: subscriber PHP/health action'; exit 1; }
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data "action=wpi_run_diagnostics&wpi_group=$group&wpi_nonce=invalid" "$post")"
    [[ "$status" == 403 ]] || { echo 'FAIL: PHP/health nonce'; exit 1; }
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_run_diagnostics&wpi_group=$group&wpi_nonce=$nonce")"
    [[ "$status" == 405 ]] || { echo 'FAIL: PHP/health GET execution'; exit 1; }
done
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=runtime" -o "$work/php-before.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=health" -o "$work/health-before.html"
grep -Fq 'Run PHP diagnostics' "$work/php-before.html"
# POL-01 is explicitly invoked in this disposable environment only.
php_nonce="$(sed -nE 's/.*data-php-nonce="([^"]+)".*/\1/p' "$work/php-before.html" | head -n 1)"
[[ "$php_nonce" =~ ^[a-zA-Z0-9]+$ ]]
php_screen="$dashboard&wpi_view=runtime"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Sample: 1' -H "X-WPI-PHP-Nonce: $php_nonce" -o /dev/null -w '%{http_code}' "$php_screen")"
[[ "$status" == 405 ]] || { echo 'FAIL: PHP sample GET'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Sample: 1' -H 'X-WPI-PHP-Nonce: invalid' -o /dev/null -w '%{http_code}' -X POST "$php_screen")"
[[ "$status" == 403 ]] || { echo 'FAIL: PHP sample nonce'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -H 'X-WPI-PHP-Sample: 1' -H "X-WPI-PHP-Nonce: $php_nonce" -o /dev/null -w '%{http_code}' -X POST "$php_screen")"
[[ "$status" == 403 ]] || { echo 'FAIL: PHP sample subscriber'; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Sample: 1' -H "X-WPI-PHP-Nonce: $php_nonce" -X POST "$php_screen" -o "$work/php-sample.json"
php -r '
$env = json_decode(file_get_contents($argv[1]), true);
if (!is_array($env) || ($env["success"] ?? null) !== true || !is_array($env["data"]["sample"] ?? null)) {
    fwrite(STDERR, "FAIL: PHP sample response envelope\n"); exit(1);
}
$s = $env["data"]["sample"];
if ((!is_int($s["time"] ?? null) && !is_float($s["time"] ?? null)) ||
    !isset($s["peak"], $s["memory"]) || $s["peak"] < $s["memory"] || $s["memory"] < 0 ||
    array_intersect(array_keys($s), ["active","idle","total","accepted","queue","pool_token"]) ||
    array_diff(array_keys($s), ["time","limit","memory","peak","elapsed","op_used","op_free","op_wasted","op_total","op_hits","fpm_supported","opcache_supported"])) {
    fwrite(STDERR, "FAIL: invalid PHP sample or synthetic FPM fields\n"); exit(1);
}
' "$work/php-sample.json"
echo 'PASS: actual authorized PHP admin sample, denied requests and unsupported FPM state.'
# POL-02 personal settings: actual native HTTP save, fresh page reads,
# invalid submission, legacy open-form preservation and restore. Disposable only.
monitor_url="$dashboard&wpi_view=settings&wpi_settings_category=monitoring"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$monitor_url" -o "$work/monitor-settings.html"
monitor_nonce="$(sed -nE 's/.*name="wpi_settings_nonce" value="([^"]+)".*/\1/p' "$work/monitor-settings.html" | head -n 1)"
[[ "$monitor_nonce" =~ ^[a-zA-Z0-9]+$ ]]
infra_fields='wpi_settings_category=monitoring&wpi_duration_hours=00&wpi_duration_minutes=00&wpi_duration_seconds=17&wpi_missing_open=1'
php_fields='wpi_php_duration_hours=00&wpi_php_duration_minutes=02&wpi_php_duration_seconds=17&wpi_php_default_live=1'
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data "$infra_fields&$php_fields&wpi_settings_action=save&wpi_settings_nonce=$monitor_nonce" "$monitor_url")"
[[ "$status" == 403 ]] || { echo 'FAIL: subscriber monitoring settings'; exit 1; }
# Native wp-admin may already have emitted its HTML headers before
# check_admin_referer invokes wp_nonce_ays. Require the actual denial page
# and unchanged preferences, not just a transport status.
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o "$work/monitor-nonce-denied.html" -w '%{http_code}' --data "$infra_fields&$php_fields&wpi_settings_action=save&wpi_settings_nonce=invalid" "$monitor_url")"
[[ "$status" == 403 || "$status" == 200 ]] && grep -Fq 'The link you followed has expired' "$work/monitor-nonce-denied.html" || { echo 'FAIL: monitoring preference nonce denial'; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" "$php_screen" -o "$work/php-settings-denied.html"
grep -Fq 'data-interval="30" data-live-default="0"' "$work/php-settings-denied.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=infrastructure" -o "$work/infra-settings-denied.html"
grep -Fq 'data-interval="30" data-live-default="1"' "$work/infra-settings-denied.html"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" -o "$work/monitor-ajax-denied.html" -w '%{http_code}' --data "$infra_fields&$php_fields&wpi_settings_action=save&wpi_settings_nonce=invalid" "$monitor_url")"
[[ "$status" == 403 ]] && grep -Fq 'The link you followed has expired' "$work/monitor-ajax-denied.html" || { echo 'FAIL: asynchronous monitoring preference nonce'; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" --data "$infra_fields&$php_fields&wpi_settings_action=save&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/monitor-saved.json"
php -r '$e=json_decode(file_get_contents($argv[1]),true); if(($e["success"]??null)!==true || strpos($e["data"]["html"]??"", "Preferences saved.")===false)exit(1);' "$work/monitor-saved.json"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$php_screen" -o "$work/php-settings-saved.html"
grep -Fq 'data-interval="137" data-live-default="1"' "$work/php-settings-saved.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=infrastructure" -o "$work/infra-settings-saved.html"
grep -Fq 'data-interval="17" data-live-default="0"' "$work/infra-settings-saved.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "$infra_fields&wpi_php_duration_seconds=60&wpi_settings_action=save&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/monitor-invalid.html"
grep -Fq 'Preferences were not changed.' "$work/monitor-invalid.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "$infra_fields&wpi_default_live=1&wpi_settings_action=save&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/monitor-legacy.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$php_screen" -o "$work/php-settings-legacy.html"
grep -Fq 'data-interval="137" data-live-default="1"' "$work/php-settings-legacy.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "wpi_settings_action=restore&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/monitor-restored.html"
grep -Fq 'Default preferences restored.' "$work/monitor-restored.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$php_screen" -o "$work/php-settings-restored.html"
grep -Fq 'data-interval="30" data-live-default="0"' "$work/php-settings-restored.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=infrastructure" -o "$work/infra-settings-restored.html"
grep -Fq 'data-interval="30" data-live-default="1"' "$work/infra-settings-restored.html"
echo 'PASS: POL-02 native settings HTTP permission, nonce, independent persistence, invalid/legacy forms and restore.'
# POL-03: actual passive collection only on the designated disposable site.
bench_file="$(wp_test eval 'echo sys_get_temp_dir()."/wpi-pol03-".hash("sha256",ABSPATH).".jsonl";')"
bench_php() {
  local mode="$1"
  rm -f "$bench_file"
  for i in {1..20}; do curl -fsS --max-time 30 -H 'X-WPI-Bench: 1' "$WP_TEST_URL/" >/dev/null; done
  # The PHP server runs each request's shutdown callbacks before accepting the next request.
  curl -fsS --max-time 30 "$WP_TEST_URL/wp-login.php" >/dev/null
  mv "$bench_file" "$work/$mode.jsonl"
}
wp_test eval-file "$root/tests/php-passive-wordpress.php" before
bench_php passive_off
grep -Fq 'design-c' "$work/php-settings-restored.html"
if grep -Fq 'id="wpi-php-start"' "$work/php-settings-restored.html"; then echo 'FAIL: PHP collection controls in dashboard'; exit 1; fi
php_report() { curl -fsS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Report: 1' -H "X-WPI-PHP-Nonce: $php_nonce" "$php_screen" -o "$1"; }
php_report "$work/php-passive-disabled.json"
php -r '$e=json_decode(file_get_contents($argv[1]),true);if(($e["success"]??null)!==true||$e["data"]["report"]["state"]!=="disabled"||$e["data"]["report"]["recent"]!==[]||isset($e["data"]["runtime"]["elapsed"],$e["data"]["runtime"]["memory"]))exit(1);' "$work/php-passive-disabled.json"
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -H 'X-WPI-PHP-Report: 1' -H "X-WPI-PHP-Nonce: $php_nonce" -o /dev/null -w '%{http_code}' "$php_screen")"
[[ "$status" == 403 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Report: 1' -H 'X-WPI-PHP-Nonce: invalid' -o /dev/null -w '%{http_code}' "$php_screen")"
[[ "$status" == 403 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-PHP-Report: 1' -H "X-WPI-PHP-Nonce: $php_nonce" -X POST -o /dev/null -w '%{http_code}' "$php_screen")"
[[ "$status" == 405 ]]
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" --data "wpi_settings_action=save_php_passive&wpi_php_passive_rate=100&wpi_settings_nonce=$monitor_nonce" -o /dev/null -w '%{http_code}' "$monitor_url")"
[[ "$status" == 403 ]]
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -H 'X-WPI-Navigation: 1' -H "X-WPI-Nav-Nonce: $nav_nonce" --data 'wpi_settings_action=save_php_passive&wpi_php_passive_rate=100&wpi_settings_nonce=invalid' -o /dev/null -w '%{http_code}' "$monitor_url")"
[[ "$status" == 403 ]]
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "wpi_settings_action=save_php_passive&wpi_php_passive_rate=50&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/php-passive-invalid.html"
grep -Fq 'PHP collection preference could not be saved.' "$work/php-passive-invalid.html"
wp_test eval-file "$root/tests/php-passive-wordpress.php" before
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "wpi_settings_action=save_php_passive&wpi_php_passive_rate=100&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/php-passive-enable.html"
grep -Fq 'PHP collection preference saved.' "$work/php-passive-enable.html"
for i in 1 2 3; do curl -fsS --max-time 30 "$WP_TEST_URL/" >/dev/null; done
php_report "$work/php-passive-first.json"
php_report "$work/php-passive-second.json"
php -r '$a=json_decode(file_get_contents($argv[1]),true)["data"]["report"];$b=json_decode(file_get_contents($argv[2]),true)["data"]["report"];$front=array_sum(array_column(array_filter($a["recent"],function($r){return $r["lane"]==="frontend";}),"n"));if($a["state"]!=="ready"||$a["rate"]!==100||$front<3||$a["recent"]!==$b["recent"]||$a["records"]!==$b["records"])exit(1);' "$work/php-passive-first.json" "$work/php-passive-second.json"
wp_test eval-file "$root/tests/php-passive-wordpress.php" exercise
bench_php passive_on
curl -fsS --max-time 30 -b "$work/admin.cookies" --data "wpi_settings_action=save_php_passive&wpi_php_passive_rate=0&wpi_settings_nonce=$monitor_nonce" "$monitor_url" -o "$work/php-passive-disable.html"
grep -Fq 'PHP collection preference saved.' "$work/php-passive-disable.html"
php_report "$work/php-passive-stopped.json"
curl -fsS --max-time 30 "$WP_TEST_URL/" >/dev/null
php_report "$work/php-passive-still.json"
php -r '$a=json_decode(file_get_contents($argv[1]),true)["data"]["report"];$b=json_decode(file_get_contents($argv[2]),true)["data"]["report"];if($a["state"]!=="disabled"||$a["rate"]!==0||$a["recent"]!==$b["recent"]||$a["records"]!==$b["records"])exit(1);' "$work/php-passive-stopped.json" "$work/php-passive-still.json"
bench_php passive_off_after
php "$root/tests/php-passive-benchmark.php" "$work/passive_off.jsonl" "$work/passive_on.jsonl" "$work/passive_off_after.jsonl"
wp_test eval-file "$root/tests/php-passive-wordpress.php" cleanup
echo 'PASS: POL-03 native authorization, inert initial state, actual public sampling, read-only report, disable and bounded aggregate SQL.'
grep -Fq 'Native tests' "$work/health-before.html"
wp_test eval-file "$root/tests/runtime-health-wordpress.php" inert
# Intercept outbound HTTP in this disposable fixture only. Native methods
# still execute; intercepted transport must never be reported as observed success.
cp "$root/tests/native-health-http-fixture.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-health.php"
for group in php health_local health_rest health_loopback health_dotorg; do
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/dia05.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data "action=wpi_run_diagnostics&wpi_group=$group" "$post")"
    if [[ "$group" == php ]]; then view=runtime; else view=health; fi
    [[ "$status" == 303 ]] && grep -Eiq "^location: .*wpi_view=$view.*wpi_run=saved" "$work/dia05.headers" || { echo "FAIL: $group authorized result not saved"; exit 1; }
done
rm -f "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-health.php"
wp_test eval-file "$root/tests/runtime-health-wordpress.php" after
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=runtime" -o "$work/php-after.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=health" -o "$work/health-after.html"
for id in runtime.php_version runtime.lifecycle runtime.extensions runtime.memory runtime.request_limits runtime.wordpress runtime.database_advisor; do grep -Fq "$id" "$work/php-after.html"; done
for id in health.scheduled_events health.ssl_support health.rest_availability health.loopback_requests health.dotorg_communication; do grep -Fq "$id" "$work/health-after.html"; done
grep -Fq 'health_same_origin_required' "$work/health-after.html"
if grep -Fq 'WPI_PRIVATE_NATIVE_HEALTH_FIXTURE' "$work/health-after.html"; then echo 'FAIL: raw native error disclosed'; exit 1; fi
echo 'PASS: dedicated PHP and native Site Health HTTP routes, inert GET, authorization and recorded restricted/intercepted evidence.'
# Explicit WPDI POST authorization, then real storage/scan contracts in the disposable site.
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_quick' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: subscriber core audit action'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_group=core_audit_quick&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: WPDI nonce'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_quick' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved' "$work/wpdi.headers" || { echo 'FAIL: quick group not saved'; exit 1; }
# Local Custom check must return to the exact selected category.
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi-url-custom.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_custom&wpi_choice=core.audit_urls' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved.*wpi_category=core.audit_urls' "$work/wpdi-url-custom.headers" || { echo 'FAIL: Custom URL selection not retained'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi-url-invalid.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_custom&wpi_choice=database.version' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=restricted' "$work/wpdi-url-invalid.headers" && ! grep -Eiq '^location: .*wpi_category=' "$work/wpdi-url-invalid.headers" || { echo 'FAIL: invalid custom category was reflected'; exit 1; }
wp_test eval-file "$root/tests/core-audit-wordpress.php"
# WPDI-04: GET is inert, authorized POST schedules only the isolated callback.
cron_url="$dashboard&wpi_view=core&wpi_category=core.audit_cron&wpi_detail=cron"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$cron_url" -o "$work/cron.html"
grep -Fq 'Scheduler and execution context' "$work/cron.html"
grep -Fq 'No readable test record' "$work/cron.html"
wp_test eval 'global $wpdb; if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix."uibms_core_cron")))!==null) exit(1);'
status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_cron_test_start' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: subscriber Cron test'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_group=core_audit_cron_test_start&wpi_nonce=invalid' "$post")"
[[ "$status" == 403 ]] || { echo 'FAIL: Cron test nonce'; exit 1; }
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/cron-start.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_cron_test_start' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved.*wpi_detail=cron' "$work/cron-start.headers" || { echo 'FAIL: authorized Cron test not saved'; exit 1; }
wp_test eval-file "$root/tests/core-cron-wordpress.php" scheduled
curl -fsS --max-time 30 -b "$work/admin.cookies" "$cron_url" -o "$work/cron-pending.html"
grep -Fq 'Awaiting execution' "$work/cron-pending.html"
# Only our own hook runs in the explicitly disposable fixture. Never run all
# due jobs or make a live wp-cron.php request to force execution.
sleep 16
wp_test cron event run uibms_wpi_cron_probe
wp_test eval-file "$root/tests/core-cron-wordpress.php" observed
curl -fsS --max-time 30 -b "$work/admin.cookies" "$cron_url" -o "$work/cron-observed.html"
grep -Fq 'Test callback observed' "$work/cron-observed.html"
grep -Fq 'Execution delay (seconds)' "$work/cron-observed.html"
echo 'PASS: actual authorized Cron test POST and isolated native execution; report GET read-only.'
# WPDI-05: explicit local suite and independent fixed probes; no GET or Quick execution.
function_url="$dashboard&wpi_view=core&wpi_category=core.audit_functionality&wpi_detail=functions"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$function_url" -o "$work/function-before.html"
grep -Fq 'Internal function tests' "$work/function-before.html"
grep -Fq 'Not tested — no readable saved result.' "$work/function-before.html"
wp_test eval-file "$root/tests/core-functions-wordpress.php" before
for group in core_audit_function_tests core_audit_cache_test core_audit_media_test; do
    status="$(curl -sS --max-time 30 -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data "action=wpi_run_diagnostics&wpi_group=$group" "$post")"
    [[ "$status" == 403 ]] || { echo 'FAIL: subscriber functional test'; exit 1; }
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data "action=wpi_run_diagnostics&wpi_group=$group&wpi_nonce=invalid" "$post")"
    [[ "$status" == 403 ]] || { echo 'FAIL: function test nonce'; exit 1; }
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_run_diagnostics&wpi_group=$group&wpi_nonce=$nonce")"
    [[ "$status" == 405 ]] || { echo 'FAIL: function test GET'; exit 1; }
done
wp_test eval-file "$root/tests/core-functions-wordpress.php" before
for group in core_audit_function_tests core_audit_cache_test core_audit_media_test; do
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/function.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data "action=wpi_run_diagnostics&wpi_group=$group" "$post")"
    [[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved.*wpi_detail=functions' "$work/function.headers" || { echo 'FAIL: functional test not saved'; exit 1; }
done
wp_test eval-file "$root/tests/core-functions-wordpress.php" after
curl -fsS --max-time 30 -b "$work/admin.cookies" "$function_url" -o "$work/function-after.html"
grep -Fq 'JSON round-trip' "$work/function-after.html"
grep -Fq 'Owned key cleanup verified.' "$work/function-after.html"
grep -Fq 'Last usable local result' "$work/function-after.html"
echo 'PASS: real authorized native functionality tests, isolated probes, saved report and inert GET.'
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core&wpi_detail=vulnerabilities&wpi_category=core.audit_vulnerabilities" -o "$work/wpdi-report.html"
grep -Fq '50 advisory records reported' "$work/wpdi-report.html"
grep -Fq 'A later NVD page was unavailable' "$work/wpdi-report.html"
grep -Eq 'CVE-2026-200[0-4][0-9]' "$work/wpdi-report.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core&wpi_detail=vulnerabilities_previous&wpi_category=core.audit_vulnerabilities" -o "$work/wpdi-previous.html"
grep -Fq '51 advisory records reported' "$work/wpdi-previous.html"
grep -Fq 'Recorded response complete within its scope.' "$work/wpdi-previous.html"
grep -Fq 'wpi-core-report' "$work/wpdi-report.html"
grep -Fq 'core.audit_vulnerabilities' "$work/wpdi-report.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core&wpi_category=core.audit_security&wpi_detail=security_latest" -o "$work/wpdi-security.html"
grep -Fq 'Selected stored primitive grants' "$work/wpdi-security.html"
grep -Fq 'Membership and direct grants' "$work/wpdi-security.html"
if grep -Eq 'PRIVATE_SESSION_FIXTURE|PRIVATE_PASSWORD_HASH_FIXTURE|wpi_private_security_fixture' "$work/wpdi-security.html"; then echo 'FAIL: private security data exposed'; exit 1; fi
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core&wpi_detail=file_latest&wpi_category=core.audit_permissions" -o "$work/wpdi-files.html"
grep -Fq 'Core filesystem survey incomplete' "$work/wpdi-files.html"
grep -Fq 'wp-includes/wpi-ci-file-link' "$work/wpdi-files.html"
grep -Fq 'Symbolic link not followed' "$work/wpdi-files.html"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core&wpi_detail=file_usable&wpi_category=core.audit_permissions&wpi_filter=changes" -o "$work/wpdi-file-previous.html"
grep -Fq 'Core filesystem survey complete within its scope.' "$work/wpdi-file-previous.html"
grep -Fq 'wp-includes/wpi-ci-file-observation.txt' "$work/wpdi-file-previous.html"
grep -Fq '>Added<' "$work/wpdi-file-previous.html"
if grep -Fq 'disposable content fixture' "$work/wpdi-file-previous.html"; then echo 'FAIL: file content exposed'; exit 1; fi
# Corrective regression: use actual authenticated native and JSON HTTP requests,
# not just CLI calls. Six bounded local filesystem steps in the disposable site.
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi-local.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_custom&wpi_choice=core.audit_permissions' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved.*wpi_category=core.audit_permissions' "$work/wpdi-local.headers" || { echo 'FAIL: local scan HTTP start'; exit 1; }
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core" -o "$work/wpdi-local.html"
sid="$(sed -nE 's/.*data-scan-id="([a-f0-9]{32})".*/\1/p' "$work/wpdi-local.html" | head -n 1)"
[[ "$sid" =~ ^[a-f0-9]{32}$ ]] || { echo 'FAIL: no saved local session'; exit 1; }
for step in 2 3 4 5 6; do
    status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi-step.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data-urlencode "wpi_scan_id=$sid" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_continue' "$post")"
    [[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved' "$work/wpdi-step.headers" || { echo 'FAIL: manual HTTP step'; exit 1; }
    curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard&wpi_view=core" -o "$work/wpdi-step.html"
    grep -Fq "data-core-field=\"saved_steps\">$step<" "$work/wpdi-step.html" || { echo "FAIL: saved step counter $step"; exit 1; }
done
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -o "$work/wpdi-async.json" -w '%{http_code}' --form "wpi_nonce=$nonce" --form "wpi_scan_id=$sid" --form 'action=wpi_run_diagnostics' --form 'wpi_group=core_audit_continue' --form 'wpi_async=1' "$post")"
[[ "$status" == 200 ]] || { echo 'FAIL: async HTTP step'; exit 1; }
php -r '$data=json_decode(file_get_contents($argv[1]),true);if(($data["success"]??false)!==true||($data["data"]["session"]["saved_steps"]??null)!==7||($data["data"]["session"]["file_entries"]??0)<=0){fwrite(STDERR,"FAIL: JSON continuation did not advance\n");exit(1);}' "$work/wpdi-async.json"
status="$(curl -sS --max-time 30 -b "$work/admin.cookies" -D "$work/wpdi-local-cancel.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data-urlencode "wpi_scan_id=$sid" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_cancel' "$post")"
[[ "$status" == 303 ]] && grep -Eiq '^location: .*wpi_run=saved' "$work/wpdi-local-cancel.headers" || { echo 'FAIL: cancel disposable local scan'; exit 1; }
echo 'PASS: actual native HTTP steps 2-6, JSON step 7, and explicit cancel.'
sample initialized
cmp -s "$work/baseline.count" "$work/initialized.count" || { echo 'FAIL: initialized storage changes public boot queries' >&2; exit 1; }
no_dashboard "$work/initialized.html"
printf 'PASS: explicit POST/nonce authorization, real recorded results, storage invariants and initialized frontend isolation.\n'
wp_test plugin deactivate wp-internals
sample deactivated
wp_test eval 'global $wpdb; if ((string)get_option("uibms_wpi_schema_version",false)!=="1" || (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_diagnostics")!==500 || (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}uibms_events")!==1) { exit(1); }'
printf 'PASS: WordPress install, activate, HTTP smoke test, boot query parity (%s), no detected plugin frontend assets, deactivate.\n' "$(cat "$work/active.count")"
