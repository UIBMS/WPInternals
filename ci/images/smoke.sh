#!/usr/bin/env bash
set -euo pipefail
php_minor="$1"
wp_cli="$2"
wp_version="$3"
actual_php="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
[[ "$actual_php" == "$php_minor" ]]
for ext in mysqli pdo_mysql mbstring zip curl; do
    php -r "if (!extension_loaded('$ext')) { fwrite(STDERR, 'Missing extension: $ext'.PHP_EOL); exit(1); }"
done
for tool in bash curl git zip unzip sha256sum sha512sum mysql; do
    command -v "$tool" >/dev/null
done
[[ "$(wp cli version)" == "WP-CLI $wp_cli" ]]
expected_hash="$(awk 'NR==1 {print $1}' /opt/uibms/wp-cli.sha512)"
[[ "$(sha512sum /usr/local/bin/wp | awk '{print $1}')" == "$expected_hash" ]]
if [[ -n "$wp_version" ]]; then
    test -f /opt/uibms/wordpress/wp-includes/version.php
    test ! -e /opt/uibms/wordpress/wp-config.php
    (cd /opt/uibms/wordpress && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
    actual_wp="$(wp core version --path=/opt/uibms/wordpress)"
    [[ "$actual_wp" == "$wp_version" ]]
else
    test ! -e /opt/uibms/wordpress
fi
printf 'PASS: PHP %s, WP-CLI %s, WordPress fixture %s; offline tool and integrity smoke test.\n' "$actual_php" "$wp_cli" "${wp_version:-none}"
