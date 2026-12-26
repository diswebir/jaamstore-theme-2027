# Changelog

All notable changes to the **JaamStore** WordPress theme (`wp-content/themes/jaamstore`) are documented in this file.

The format follows [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and this project strictly adheres to [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html).

> The companion plugin `jaamstore-orders` (`wp-content/plugins/jaamstore-orders`) is versioned independently (currently `1.0.0`).

## [Unreleased]

## [1.3.3] - 2026-12-26

### Fixed
- Fixed `WordPress-Core` PHPCS violations in `inc/Staff/Panel.php` (`kind_meta()` multi-line associative arrays, removed short ternary `?:`, and aligned assignments and array arrows) that caused the unpublished `v1.3.2` release CI to fail.
- Preserved `JaamStore\Commerce\Sessions::install()`'s default `$verify = true` contract so `tests/wordpress-commerce.php` table recovery continues to pass, while `init` calls `Sessions::install( false )` to keep skipping the per-request `SHOW TABLES LIKE` query.
- Hardened PHPStan level 6 narrowing in `inc/Staff/Panel.php` (`(string)` casts on `wp_date()` outputs and removed redundant `is_array()` on `get_plugins()`).

### Added
- Added repository `AGENTS.md` documenting local pre-push checks, mandatory post-push GitHub Actions monitoring, and local Laragon sync hygiene.

> Supersedes the unpublished `v1.3.2` tag and includes all `1.3.2` Staff Operations UI redesign and admin performance improvements listed below.

## [1.3.2] - 2026-12-26

### Changed
- Redesigned the Staff Operations Bale bot & daily report settings card (`inc/Staff/Panel.php`, `assets/css/admin-panel.css`) with a structured header status pill, security warning callout, 3 grouped `<fieldset>` sections, titled notification cards, humanized delivery queue items, and a clean empty state.
- Humanized the Staff Operations activity log table (`دفتر فعالیت‌ها`) for non-technical store owners with quick filter chips (including `فقط تغییرات مهم (بدون بازدیدها)` / `hide_views=1`), relative Persian timestamps, circular user-icon/initial avatars with role labels, semantic action/category pills, and plain-Persian translations of screen IDs, option keys, plugin names, and product/order changes (retaining raw technical strings in hover tooltips).
- Aligned all 4 Staff Operations filter bar controls at `42px` height with a single vertically centered custom SVG chevron (`::picker-icon` separated from `::-ms-expand` to prevent selector-list invalidation in Chromium).

### Performance
- Eliminated the per-request `SHOW TABLES LIKE 'wp_jaam_sessions'` query on every `init` by running physical table verification only on `after_switch_theme` (`inc/Commerce/Sessions.php`: `1.56 ms / +1 query` → `0.06 ms / 0 queries`).
- Primed system page post caches in `Setup\Permalinks::tools()` before rendering URLs (`12.07 ms / +17 queries` → `3.59 ms / +6 queries`).
- Wrapped static `Vazirmatn` `@font-face` fallbacks in `@supports not (font-variation-settings: normal)` and rebuilt `base.min.css`, cutting font downloads on modern browsers from 12 static+variable files to 2 variable `.woff2` files.
- Lazy-hydrated `wpColorPicker` Iris instances, preset thumbnail `<img>` tags, and saved ID `lookup` AJAX calls in `assets/js/admin-panel.js` so hidden studio tabs and closed `<details>` rows defer work until opened (`0` Iris pickers and `0` `store/*.webp` downloads on `#brand` load).
- Removed sticky `backdrop-filter: blur()` from `.jaam-studio .j-workbench` and `.j-bar` to eliminate Chrome scroll compositing jank, primed actor users via `cache_users()` and lazy-loaded `get_plugins()` only when plugin rows exist in `Staff\Panel::render()`, and passed explicit column formats in `Staff\Audit::log()`.

## [1.3.1] - 2026-12-26

### Changed
- Redesigned admin boolean toggles (`.j-field.j-toggle`) as crisp RTL card rows with custom `44×24px` pill switches (navy track + golden-yellow thumb when ON, slate track + white thumb when OFF, warm cream highlight when active), fully overriding default WordPress/browser checkbox styling.
- Redesigned non-toggle checkboxes across the settings panel, metaboxes, and staff operations panel (`.jaam-staff-check`) as crisp `20×20px` rounded checkboxes with vector checkmarks and matching hover/active card highlights.
- Added click-anywhere toggle delegation for `.j-field.j-toggle` cards across both the settings studio/dashboard and post/term metaboxes, and aligned `ThemeUpdater` toggles in a responsive grid (`.j-update-toggles`).

### Fixed
- Scoped text-input `:focus` shadows in `admin-panel.css` to `input:not([type=checkbox])` so custom toggles and checkboxes retain their crisp inner ring and yellow keyboard focus outline.
- Fixed PHPStan level 6 narrowing in `CustomFonts` and `tools/phpstan-bootstrap.php`, and tightened `tests/admin.cjs` and `tests/interactive.cjs` selectors.

## [1.3.0] - 2026-12-26

### Added
- 12 bundled local Persian fonts (Lalezar, Sahel, Shabnam, Samim, Parastoo, Gandom, Noto Kufi Arabic, Rubik, Changa, Baloo Bhaijaan 2, El Messiri, Markazi Text) plus custom font uploader/manager (`CustomFonts.php`) with live preview, weight/style detection, rename/delete controls, and strict security validation (SVG uploads rejected).
- Native WordPress inline updates (`Setup\ThemeUpdater`) powered by GitHub Releases (`releases/latest` and optional `prerelease` channel), with SHA-256 verification, fail-closed download checks, SemVer 2.0.0 comparator, redirect host allowlist with `Authorization` header stripping, single- and bulk-upgrade cache clearing, and a dedicated settings panel inside the Tools tab (`#tools`) synced with WordPress's `auto_update_themes`.
- Save/action feedback states in the admin panel and comprehensive unit/integration tests in `tests/theme-updater.php`.

### Changed
- Removed the legacy Studio Gallery picker button from image fields in favour of the native WordPress media library (`tests/admin.cjs` updated).
- Hardened release and localization tooling (`tools/compile-mo.py`, `tools/check-version.mjs`, `tools/build-zip.mjs`, `tools/bump-version.mjs`, `tools/theme-pot.py`) and refreshed `jaamstore.pot`, `fa_IR.po`, `fa_IR.mo`, and both Persian Jed JS translation catalogs.

### Fixed
- Fixed empty plural entry compilation in `tools/compile-mo.py` (which caused `MO::translate_plural()` to return empty strings) and added UTF-8 BOM, `msgctxt`, and atomic write support.
- Fixed `ThemeUpdater` edge cases: single-theme `after_upgrade()` cache clearing, fail-closed verification on GitHub API outage/stale URLs, SemVer prerelease ordering (`preview`/`-0`), stale `no_update` clearing when disabled, and `JAAM_DISABLE_AUTO_UPDATE` guard on settings saves.
- Fixed `WordPress-Core` and `WordPress.Security` PHPCS findings in `AjaxHandlers.php`, `CustomFonts.php`, and `ThemeUpdater.php`.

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
