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
wp_test core is-installed
wp_test plugin install "$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip" --force
mkdir -p "$WP_TEST_PATH/wp-content/mu-plugins"
cp "$root/tests/frontend-probe.php" "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-probe.php"
work="$(mktemp -d)"
cleanup() { rm -f "$WP_TEST_PATH/wp-content/mu-plugins/wpi-ci-probe.php"; rm -rf "$work"; }
trap cleanup EXIT
sample() {
  local name="$1"
  curl -fsS --max-time 30 "$WP_TEST_URL/" >/dev/null
  curl -fsS --max-time 30 -D "$work/$name.headers" -o "$work/$name.html" "$WP_TEST_URL/"
  awk 'tolower($1)=="x-wpi-boot-queries:" {gsub(/\r/,"",$2); print $2}' "$work/$name.headers" > "$work/$name.count"
  grep -Eq '^[0-9]+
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
  echo 'FAIL: detected plugin asset on public page.' >&2
  exit 1
fi
# Actual browser-facing admin routes via HTTP and real WordPress sessions.
login() {
  local user="$1" password="$2" jar="$3"
  curl -fsS --max-time 30 -c "$jar" "$WP_TEST_URL/wp-login.php" -o "$work/login.html"
  if grep -Eq 'wp-internals-(uibms|admin)-css' "$work/login.html"; then
    echo 'FAIL: plugin styles on login screen.' >&2; exit 1
  fi
  curl -fsS --max-time 30 -b "$jar" -c "$jar" \
    --data-urlencode "log=$user" --data-urlencode "pwd=$password" \
    --data-urlencode "redirect_to=$WP_TEST_URL/wp-admin/" \
    --data 'testcookie=1&wp-submit=Log+In' \
    "$WP_TEST_URL/wp-login.php" -o /dev/null
  grep -q 'wordpress_logged_in_' "$jar"
}
no_dashboard() {
  if grep -Eq 'id="wpi-dashboard"|wp-internals-(uibms|admin)-css' "$1"; then
    echo 'FAIL: dashboard or plugin CSS leaked to another screen.' >&2; exit 1
  fi
}
dashboard="$WP_TEST_URL/wp-admin/admin.php?page=wp-internals"
status="$(curl -sS --max-time 30 -o "$work/anonymous.html" -w '%{http_code}' "$dashboard")"
[[ "$status" == 302 || "$status" == 303 ]]
no_dashboard "$work/anonymous.html"
login ci_admin disposable-ci-password-123 "$work/admin.cookies"
curl -fsS --max-time 30 -b "$work/admin.cookies" "$dashboard" -o "$work/admin.html"
grep -Fq 'id="wpi-dashboard"' "$work/admin.html"
grep -Fq 'Not verified' "$work/admin.html"
grep -Fq 'No diagnostics have been run.' "$work/admin.html"
grep -Fq '<details>' "$work/admin.html"
grep -Eq "id=['\"]wp-internals-uibms-css['\"]" "$work/admin.html"
grep -Eq "id=['\"]wp-internals-admin-css['\"]" "$work/admin.html"
if grep -Eiq '<script[^>]+(wp-internals/|wp-internals[^>]*\.js)' "$work/admin.html"; then
  echo 'FAIL: unexpected plugin JavaScript.' >&2; exit 1
fi
for asset in uibms.scoped.min.css admin.css; do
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
wp_test plugin deactivate wp-internals
sample deactivated
printf 'PASS: WordPress install, activate, HTTP smoke test, boot query parity (%s), no detected plugin frontend assets, deactivate.\n' "$(cat "$work/active.count")"
 "$work/$name.count"
  for key in x-wpi-admin-loaded: x-wpi-plugin-http:; do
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
  echo 'FAIL: detected plugin asset on public page.' >&2
  exit 1
fi
wp_test plugin deactivate wp-internals
sample deactivated
printf 'PASS: WordPress install, activate, HTTP smoke test, boot query parity (%s), no detected plugin frontend assets, deactivate.\n' "$(cat "$work/active.count")"
