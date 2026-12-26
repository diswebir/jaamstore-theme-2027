# Changelog

All notable changes to the **JaamStore** WordPress theme (`wp-content/themes/jaamstore`) are documented in this file.

The format follows [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and this project strictly adheres to [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html).

> The companion plugin `jaamstore-orders` (`wp-content/plugins/jaamstore-orders`) is versioned independently (currently `1.0.0`).

## [Unreleased]

## [1.2.0] - 2026-12-26

### Added
- Complete phases 4–8 storefront, catalog, live search, mega menu, responsive footer, product rails, archive filters, single product gallery, daily price list, compare tray, wishlist, order tracking, magazine/journal, and service templates.
- Classic settings studio (`jaamstore-studio`) with Persian typography studio, drag-and-drop header/footer frame builders, custom variant swatches, live search across settings, and revision-safe batch saves.
- Capability-scoped staff activity journal with daily Bale notifications and queued WooCommerce alerts.
- Automated SemVer validation (`tools/check-version.mjs`), version bump helper (`tools/bump-version.mjs`), pure-stdlib gettext `.mo` compiler (`tools/compile-mo.py`), and GitHub Releases publishing of installable WordPress ZIP archives (`jaamstore-<version>.zip` + SHA-256 checksum).
- Automated CI debug log artifacts on failures and downloadable theme ZIP artifacts on every branch/PR run.

### Changed
- Derived `Project-Id-Version` in `tools/theme-pot.py` directly from `wp-content/themes/jaamstore/style.css` as the single source of truth, with cross-platform UTF-8/LF/POSIX path output.
- Extended `tools/build-zip.mjs` with optional `--out <path>` for versioned release archive output while keeping the internal root folder strictly `jaamstore/` for direct WordPress installation and upgrades.

### Fixed
- Fixed `jaamstore-studio` submenu asset loading by matching WordPress's actual hook suffix returned by `add_menu_page()` and `add_submenu_page()` instead of a hardcoded Latin hook name that failed with the Persian parent menu title (`جم استور`).
- Aligned all `.j-field.j-toggle` admin checkbox controls onto a single RTL row with each checkbox beside its label text.
- Fixed desktop navigation hover scrollbars by wrapping `.nav-row` cleanly instead of using `overflow-x: auto`.
- Hardened admin accessibility, staff operations, REST/AJAX/settings guards, session recovery, and PHPStan level 6 narrowing across the theme.

## [1.1.0]

### Added
- Initial foundation and core phases 0–3: classic mode, design tokens, SVG registry, typed catalog indexes, core theme options, and metaboxes.
