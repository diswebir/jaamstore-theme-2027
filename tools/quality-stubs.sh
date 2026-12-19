#!/usr/bin/env bash
set -eu
mkdir -p .cache/jaam
fetch() {
    local name="$1" sha="$2" dir=.cache/jaam
    curl --fail --silent --show-error --location "https://codeload.github.com/php-stubs/$name-stubs/zip/$sha" -o "$dir/$name.zip"
    unzip -p "$dir/$name.zip" "*/$name-stubs.php" > "$dir/$name-stubs.php"
}
fetch wordpress 7abed94e7b07f13aa0ddeb4d4eda33ea0a611137
fetch woocommerce 250c96ad365b8d01adf3bbf156123a5d70e2c5e5
