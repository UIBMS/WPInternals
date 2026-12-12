#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
find "$root/wp-internals" "$root/tests" -name '*.php' -print0 | xargs -0 -n1 php -l
php "$root/tests/bootstrap.php"
for context in site ajax network user; do
    php "$root/tests/admin-bootstrap.php" "$context"
done
php "$root/tests/diagnostics.php"
php "$root/tests/core.php"
php "$root/tests/database.php"
php "$root/tests/runtime.php"
php "$root/tests/site-health.php"
php "$root/tests/infrastructure.php"
php "$root/tests/cache-services.php"
php "$root/tests/core-audit.php"
php "$root/tests/core-filesystem.php"
php "$root/tests/core-security.php"
php "$root/tests/core-cron.php"
php "$root/tests/core-functions.php"
php "$root/tests/cron-bootstrap.php" cron
php "$root/tests/cron-bootstrap.php" cli
php "$root/tests/diagnostic-presentation.php"
php "$root/tests/automation.php"
php "$root/tests/history.php"
php "$root/tests/components.php"

php "$root/tests/component-work.php"

php "$root/tests/navigation.php"

php "$root/tests/php-performance.php"
php "$root/tests/php-passive.php"

php "$root/tests/database-performance.php"

php "$root/tests/database-maintenance.php"
