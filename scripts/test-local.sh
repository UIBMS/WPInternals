#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for script in "$root"/scripts/*.sh; do bash -n "$script"; done
bash "$root/scripts/test-php.sh"
bash "$root/scripts/package.sh"
