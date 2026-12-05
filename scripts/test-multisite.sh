#!/usr/bin/env bash
# No live site or external network access; use the existing pinned CI image and database.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
[[ "${WPI_DISPOSABLE_TEST_SITE:-}" == yes ]] || exit 1
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
baseline="$root/dist/wp-internals-multisite-baseline-0.0.34.zip"
# Older security-backported Git reads safe.directory from global config only.
(
    git_home="$(mktemp -d)"
    trap 'rm -rf "$git_home"' EXIT
    export HOME="$git_home"
    git config --global --add safe.directory "$root"
    git -C "$root" archive --format=zip --output="$baseline" 6d93d1a080bd727ecccc7c77a652d4986992eb4f wp-internals
)
unzip -p "$baseline" wp-internals/wp-internals.php | grep -F 'Version: 0.0.34'
test -f "$archive"
for mode in directory subdomain; do
    site="$(mktemp -d)"
    cp -a /opt/uibms/wordpress/. "$site/"
    host="wpi-ms-$mode.test"
    wp_test(){ wp --path="$site" --url="http://$host" "$@"; }
    wp_test config create --dbname=wordpress --dbprefix="wpi_ms_${mode}_" --dbuser=wordpress --dbpass=disposable-wordpress --dbhost=database:3306 --skip-check
    wp_test config set DISABLE_WP_CRON true --raw --type=constant
    wp_test config set AUTOMATIC_UPDATER_DISABLED true --raw --type=constant
    wp_test config set WP_AUTO_UPDATE_CORE false --raw --type=constant
    wp_test config set WP_HTTP_BLOCK_EXTERNAL true --raw --type=constant
    flags=()
    if [[ "$mode" == subdomain ]]; then flags+=(--subdomains); fi
    wp_test core multisite-install --title='Disposable multisite' --admin_user=ciadmin --admin_password='disposable-ci-password-123' --admin_email=ci@example.invalid --skip-email "${flags[@]}"
    WPI_MS_SUPER="$(wp_test user get ciadmin --field=ID)"
    [[ "$WPI_MS_SUPER" =~ ^[1-9][0-9]*$ ]]
    export WPI_MS_SUPER
    WPI_MS_OTHER_SITE="$(wp_test site create --slug=second --title='Second fixture' --email=ci@example.invalid --porcelain)"
    [[ "$WPI_MS_OTHER_SITE" =~ ^[1-9][0-9]*$ ]]
    export WPI_MS_OTHER_SITE
    WPI_MS_ADMIN="$(wp_test user create cisiteadmin admin@example.invalid --role=administrator --user_pass=disposable-ci-admin-password-123 --porcelain)"
    [[ "$WPI_MS_ADMIN" =~ ^[1-9][0-9]*$ ]]
    export WPI_MS_ADMIN
    WPI_MS_READER="$(wp_test user create cireader reader@example.invalid --role=subscriber --user_pass=disposable-ci-reader-password-123 --porcelain)"
    [[ "$WPI_MS_READER" =~ ^[1-9][0-9]*$ ]]
    export WPI_MS_READER
    wp_test eval 'wp_update_network_counts();'
    mkdir -p "$site/wp-content/mu-plugins"
    cp "$root/tests/frontend-probe.php" "$site/wp-content/mu-plugins/wpi-ci-probe.php"
    work="$(mktemp -d)"
    php -S 127.0.0.1:80 -t "$site" >"$work/server.log" 2>&1 &
    pid=$!
    cleanup(){ kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; rm -rf "$site" "$work"; }
    trap cleanup EXIT
    request(){ curl --noproxy '*' --resolve "$host:80:127.0.0.1" --max-time 25 "$@"; }
    ready=false
    for attempt in {1..20}; do
        if request -fsS "http://$host/" >/dev/null; then ready=true; break; fi
        sleep 1
    done
    [[ "$ready" == true ]]
    sample(){
        local label="$1" key
        request -fsS -D "$work/$label.headers" -o "$work/$label.html" "http://$host/"
        awk 'tolower($1)=="x-wpi-boot-queries:" {gsub(/\r/,"",$2);print $2}' "$work/$label.headers" >"$work/$label.count"
        grep -Eq '^[0-9]+$' "$work/$label.count"
        for key in x-wpi-admin-loaded: x-wpi-plugin-http: x-wpi-storage-queries: x-wpi-engine-loaded:; do
            [[ "$(awk -v key="$key" 'tolower($1)==key {gsub(/\r/,"",$2);print $2}' "$work/$label.headers")" == 0 ]]
        done
        ! grep -Eiq '<(script|link)[^>]+(wp-internals/|wp-internals[^>]*\.(css|js))' "$work/$label.html"
    }
    sample baseline
    wp_test plugin install "$baseline"
    if [[ "$mode" == subdomain ]]; then wp_test plugin activate wp-internals --network; else wp_test plugin activate wp-internals; fi
    [[ "$(wp_test plugin get wp-internals --field=version)" == 0.0.34 ]]
    wp_test eval-file "$root/tests/core-multisite-wordpress.php" seed
    wp_test plugin install "$archive" --force
    [[ "$(wp_test plugin get wp-internals --field=version)" == "$(bash "$root/scripts/version.sh")" ]]
    if [[ "$mode" == subdomain ]]; then
        wp_test plugin is-active wp-internals --network
    else
        wp_test plugin is-active wp-internals
    fi
    wp_test eval-file "$root/tests/core-multisite-wordpress.php"
    sample active
    cmp "$work/baseline.count" "$work/active.count"
    login(){
        local user="$1" pass="$2" jar="$3"
        request -fsS -c "$jar" "http://$host/wp-login.php" -o /dev/null
        request -fsS -b "$jar" -c "$jar" --data-urlencode "log=$user" --data-urlencode "pwd=$pass" --data-urlencode "redirect_to=http://$host/wp-admin/" --data 'testcookie=1&wp-submit=Log+In' "http://$host/wp-login.php" -o /dev/null
        grep -q 'wordpress_logged_in_' "$jar"
    }
    login cisiteadmin disposable-ci-admin-password-123 "$work/admin.cookies"
    login ciadmin disposable-ci-password-123 "$work/super.cookies"
    login cireader disposable-ci-reader-password-123 "$work/reader.cookies"
    dashboard="http://$host/wp-admin/admin.php?page=wp-internals&wpi_view=core"
    post="http://$host/wp-admin/admin-post.php"
    request -fsS -b "$work/admin.cookies" "$dashboard&wpi_category=core.audit_integrity&wpi_detail=integrity&wpi_history=core.audit_integrity" -o "$work/admin.html"
    grep -Fq 'id="wpi-dashboard"' "$work/admin.html"
    grep -Fq 'Installation-wide scans require a multisite super administrator.' "$work/admin.html"
    ! grep -Fq 'core_audit_integrity_attention' "$work/admin.html"
    ! grep -Fq 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' "$work/admin.html"
    grep -Eq 'value="core_audit_deep" disabled' "$work/admin.html"
    request -fsS -b "$work/super.cookies" "$dashboard&wpi_category=core.audit_integrity&wpi_history=core.audit_integrity" -o "$work/super.html"
    grep -Fq 'id="wpi-dashboard"' "$work/super.html"
    nonce="$(sed -nE 's/.*name="wpi_nonce" value="([^"]+)".*/\1/p' "$work/admin.html" | head -n 1)"
    [[ "$nonce" =~ ^[a-zA-Z0-9]+$ ]]
    status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' "$post?action=wpi_run_diagnostics")"
    [[ "$status" == 405 ]]
    status="$(request -sS -b "$work/admin.cookies" -o /dev/null -w '%{http_code}' --data 'action=wpi_run_diagnostics&wpi_group=core_audit_deep&wpi_nonce=invalid' "$post")"
    [[ "$status" == 403 ]]
    status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_deep' "$post")"
    [[ "$status" == 403 ]]
    status="$(request -sS -b "$work/admin.cookies" -D "$work/denied.headers" -o /dev/null -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_deep&blog_id=2&network_id=99' "$post")"
    [[ "$status" == 303 ]]
    grep -Eiq '^location: .*wpi_run=restricted' "$work/denied.headers"
    status="$(request -sS -b "$work/admin.cookies" -o "$work/denied.json" -w '%{http_code}' --data-urlencode "wpi_nonce=$nonce" --data 'action=wpi_run_diagnostics&wpi_group=core_audit_continue&wpi_async=1&wpi_scan_id=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' "$post")"
    [[ "$status" == 409 ]]
    grep -Fq '"reason":"capability"' "$work/denied.json"
    ! grep -Fq 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' "$work/denied.json"
    wp_test eval 'require_once WP_PLUGIN_DIR."/wp-internals/src/Diagnostics/CoreReportStore.php"; global $wpdb; $r=(new UIBMS\WPInternals\Diagnostics\CoreReportStore($wpdb))->get("session"); if(($r["scan_id"]??"")!==str_repeat("a",32)||($r["phase"]??"")!=="quick_a")exit(1);'
    echo 'PASS: multisite native admin HTTP capability, nonce and continuation boundaries; public query and asset parity.'
    wp_test config set WPI_AUTOMATION_FIXTURE true --raw --type=constant
    cp "$root/tests/automation-mu.php" "$site/wp-content/mu-plugins/wpi-ci-automation.php"
    wp_test eval '_set_cron_array(array());'
    # Site-admin automation is independent of the shared-host Infrastructure gate.
    settings="http://$host/wp-admin/admin.php?page=wp-internals&wpi_view=settings"
    request -fsS -b "$work/admin.cookies" "$settings" -o "$work/settings-restricted.html"
    grep -Fq 'Infrastructure settings are restricted' "$work/settings-restricted.html"
    grep -Fq 'wpi_settings_category=automation' "$work/settings-restricted.html"
    request -fsS -b "$work/admin.cookies" "$settings&wpi_settings_category=automation" -o "$work/automation-settings.html"
    grep -Fq 'id="wpi-automation"' "$work/automation-settings.html"
    grep -Fq 'id="wpi-settings-heading"' "$work/automation-settings.html"
    ! grep -Fq 'wpi_settings_nonce' "$work/automation-settings.html"
    ! grep -Fq 'wpi_settings_category=integrations' "$work/automation-settings.html"
    request -fsS -b "$work/super.cookies" "$settings&wpi_settings_category=automation" -o "$work/super-automation-settings.html"
    grep -Fq 'wpi_settings_category=integrations' "$work/super-automation-settings.html"
    status="$(request -sS -b "$work/reader.cookies" -o /dev/null -w '%{http_code}' "$settings&wpi_settings_category=automation")"
    [[ "$status" == 403 ]]
    sample automation_disabled
    wp_test eval-file "$root/tests/automation-multisite.php" setup
    sample automation || { grep -i '^x-wpi-' "$work/automation.headers"; exit 1; }
    cmp "$work/automation_disabled.count" "$work/automation.count" || { cat "$work/automation_disabled.count" "$work/automation.count"; exit 1; }
    wp_test cron event run uibms_wpi_automation_dispatch
    wp_test eval-file "$root/tests/automation-multisite.php" observed
    if [[ "$mode" == subdomain ]]; then
        wp_test plugin deactivate wp-internals --network
        wp_test plugin activate wp-internals --network
    else
        wp_test plugin deactivate wp-internals
        wp_test plugin activate wp-internals
    fi
    wp_test eval-file "$root/tests/automation-multisite.php" reactivated
    wp_test eval-file "$root/tests/components-wordpress.php" multisite
    request -fsS -b "$work/admin.cookies" "http://$host/wp-admin/admin.php?page=wp-internals&wpi_view=components" -o "$work/components-restricted.html"
    grep -Fq 'id="wpi-components"' "$work/components-restricted.html" || { echo 'Missing component workspace for site admin'; exit 1; }
    grep -Fq 'Component diagnostics restricted' "$work/components-restricted.html" || { echo 'Missing component access denial'; exit 1; }
    ! grep -Fq 'Recorded component detail' "$work/components-restricted.html"
    request -fsS -b "$work/super.cookies" "http://$host/wp-admin/admin.php?page=wp-internals&wpi_view=components" -o "$work/components-super.html"
    grep -Fq 'id="wpi-components"' "$work/components-super.html" || { echo 'Missing component workspace for superadmin'; exit 1; }
    grep -Fq 'Recorded component detail' "$work/components-super.html" || { echo 'Missing authorized component detail'; exit 1; }
    (cd "$site" && sha256sum --quiet -c /opt/uibms/wordpress.SHA256SUMS)
    printf 'PASS: disposable %s multisite fixture with retained prior data and correct activation scope.\n' "$mode"
    cleanup
    trap - EXIT
done
