#!/bin/sh
set -eu
cd "$(dirname "$0")"
# Keep relative font/image paths and source order. CI rebuilds and checks the outputs.
minify() { "${ESBUILD:-esbuild}" --loader=css --minify --charset=utf8 --legal-comments=inline --log-level=error; }
cat reset.css fonts.css navigation.css | minify > base.bundle.css
cat globals.css classic.css | minify > classic.bundle.css
for file in storefront shop compare content orders; do
    minify < "$file.css" > "$file.min.css"
done
