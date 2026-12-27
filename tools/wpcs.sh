#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p .cache
install_standard() {
    local repo=$1 version=$2 digest=$3 archive=.cache/$2.zip
    if ! echo "$digest  $archive" | sha256sum --check --status 2>/dev/null; then
        curl -fsSL --retry 3 "https://codeload.github.com/$repo/zip/refs/tags/$version" -o "$archive"
    fi
    echo "$digest  $archive" | sha256sum --check
    unzip -oq "$archive" -d .cache
}
install_standard PHPCSStandards/PHP_CodeSniffer 3.13.5 7684dbac53b9acb362829cb4db5d6da94ccc20fc65c6571a2281cdbc50721880
install_standard PHPCSStandards/PHPCSUtils 1.1.2 537fa137c6caa9cd316215f4f0ccda97e02bb12a99cb3338c50738eb8477df01
install_standard PHPCSStandards/PHPCSExtra 1.4.0 468b2bc2cca1c01069e234844261b78e0e7132ce83bc0fc17ac64755d17834b8
install_standard WordPress/WordPress-Coding-Standards 3.2.0 93591d24c54c87885fea152c5d5039d4ae0a8d10df77b1289eca63ee26ff6db5
bin=.cache/PHP_CodeSniffer-3.13.5/bin
"${PHP_BINARY:-php}" "$bin/phpcs" --config-set installed_paths '../PHPCSExtra-1.4.0,../PHPCSUtils-1.1.2,../WordPress-Coding-Standards-3.2.0'
"${PHP_BINARY:-php}" "$bin/phpcs" --standard=phpcs.xml --report=csv wp-content/themes/jaamstore/inc/Admin/Fields.php wp-content/themes/jaamstore/inc/Admin/ThemeOptions/AjaxHandlers.php wp-content/themes/jaamstore/inc/Admin/ThemeOptions/FrameSchema.php wp-content/themes/jaamstore/inc/Admin/ThemeOptions/OptionsPage.php wp-content/themes/jaamstore/inc/Navigation/Frame.php 2>&1 | tail -n +2 | while IFS= read -r line; do echo "::error::$line"; done
