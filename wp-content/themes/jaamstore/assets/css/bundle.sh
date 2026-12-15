#!/bin/sh
set -eu
cd "$(dirname "$0")"
cat reset.css fonts.css navigation.css > base.bundle.css
cat globals.css classic.css > classic.bundle.css
