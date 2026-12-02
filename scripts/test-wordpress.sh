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
wp_test plugin install "$root/dist/wp-internals-0.0.1.zip" --force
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
  grep -Eq '^[0-9]+$' "$work/$name.count"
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
