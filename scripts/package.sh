#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
mkdir -p "$root/dist"
archive="$root/dist/wp-internals-0.0.1.zip"
rm -f "$archive"
(cd "$root" && zip -q -r "$archive" wp-internals -x '*/.DS_Store' '*/.git/*')
unzip -tq "$archive"
unzip -Z1 "$archive" | grep -Fxq 'wp-internals/wp-internals.php'
printf 'Packaged %s\n' "$archive"
