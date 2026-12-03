#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
mkdir -p "$root/dist"
archive="$root/dist/wp-internals-$(bash "$root/scripts/version.sh").zip"
rm -f "$archive"
(cd "$root" && zip -q -r "$archive" wp-internals -x '*/.DS_Store' '*/.git/*')
unzip -tq "$archive"
entries="$(unzip -Z1 "$archive")"
for path in wp-internals.php src/Admin/Menu.php src/Admin/Dashboard.php src/Diagnostics/Engine.php src/Diagnostics/Storage.php src/Diagnostics/Service.php src/Diagnostics/Core.php src/Admin/CoreText.php src/Admin/DatabaseText.php src/Diagnostics/Database.php src/Diagnostics/Runtime.php src/Diagnostics/SiteHealth.php src/Admin/RuntimeText.php src/Admin/EvidenceText.php src/Admin/HealthText.php src/Admin/SiteInformation.php src/Admin/InformationReference.php src/Admin/Infrastructure.php src/Admin/InfrastructureSettings.php src/Diagnostics/Infrastructure.php src/Diagnostics/CacheServices.php assets/js/infrastructure.js assets/css/admin.css assets/css/uibms-custom.css assets/css/uibms.scoped.min.css assets/css/UIBMS-LICENSE.txt assets/css/uibms-source.json; do
    grep -Fxq "wp-internals/$path" <<< "$entries"
done
if grep -Eqv '^wp-internals(/|$)' <<< "$entries"; then
    echo 'Unexpected archive root.' >&2; exit 1
fi
printf 'Packaged %s\n' "$archive"
