# Changelog

All notable changes to the **JaamStore** WordPress theme (`wp-content/themes/jaamstore`) are documented in this file.

The format follows [Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and this project strictly adheres to [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.5.4] - 2027-01-01

### Fixed
- **Product Card ID Attribute on Inquiry/OOS Cards (`template-parts/catalog/product-card.php`)**: Preserved `data-product_id` on non-buyable product cards (while continuing to emit `data-cart-api` and `data-quantity` exclusively on buyable simple products) so storefront card selectors (`tests/clean-browser.cjs`) match REST catalog results. Supersedes unpublished `v2.5.3` (whose `PHP 8.2 / WP 6.6` matrix passed completely, while `PHP 8.4 / WP 7.2` failed only on the `clean-browser.cjs` `[data-product_id]` selector).

## [2.5.3] - 2027-01-01

### Fixed
- **Catalog Index Self-Healing Under Lock (`inc/Catalog/IndexStore.php`, `inc/Catalog/ProductIndex.php`)**: Restored immediate locked self-healing (`GET_LOCK('jaam_idx_repair', 0)` with forced reprojection bypassing the `catalog` fingerprint skip when `tokens`/`capacities` are truncated) while keeping `jaam_idx_ready` transient caching on web requests and avoiding `jaam_projection_generation` rotation during repair. Supersedes unpublished `v2.5.2` (whose `wordpress` matrix failed in `tests/wordpress-integration.php` recovery probes).
- **CI Error Reporting (`.github/workflows/theme.yml`)**: Expanded the `wp()` diagnostic grep pattern to catch `failed:` and `uncaught` messages in GitHub annotations.

## [2.5.2] - 2027-01-01

### Fixed
- **Critical Security & Concurrency Fixes (`newbugs.md` C1–C3)**: Protected `jaam_sms_settings` in `Owner` (`jaam_protected_payment_options`), blocked secondary admins in `SmsPage::handle_ajax()`, permanently blocked `JAAM_OWNER_ID` from OTP login, removed unverified `billing_phone` OTP login fallback while guarding checkout/inquiry uniqueness, and wrapped wallet refund paths (`Refunds::auto_refund_on_cancel`, `handle_admin_refund`, `Gateway::process_refund`) with MySQL `GET_LOCK`/`RELEASE_LOCK`.
- **High-Priority Audit Fixes (`newbugs.md` H4–H41)**: Hardened `LostPasswordGuard`, IPPanel/webhook SSRF (`wp_safe_remote_*`, no redirect, no saved `api_key` leak), atomic `rest_verify()` attempt lock & IP rate limiting, `X-Jaam-Otp` header requirement, `rest_save_profile` guards, DLR header-only secret & UI masking, `Owner::add_option` & wallet key guards, transient SMS cron context & OTP failover restrictions, top-up refund rollback, duplicate debit validation, `Transfers::approve()` `FOR UPDATE` lock & approval gating, `Ledger` transaction checks, per-user top-up lock, `TopUp::approve()`/`reject()` order lock, unified `Wallet::toman_from_wc()` currency conversion (`IRT`/`IRR`/`IRHR`/`IRHT`), top-up order filtering across emails/notes/tracking/dashboard, `validate_order_pay()` fix, `Sessions` cookie rotation & GET write avoidance, `IndexStore` readiness caching, `CollectionQuery`/`Storefront` cache priming & discount candidate pool sorting, `ThemeUpdater` private GitHub downloads & relative redirects, `CustomFonts` option persistence check, `AttributeGroups` `manage_options` & revision control, frontend JS race/null/rollback fixes (`sms-admin.js`, `variations.js`, `store.js`, `session.js`, `wallet.js`, `sms-auth.js`), template `WC_Product`/`WP_Post` guards, iframe host allowlist in `single.php`, `--theme()` removal in `reset.css`, restored password-reveal toggle, WCAG 1.4.11 focus ring contrast (`#936d00`), and static `JaamLalezar` weight (`400`).
- **Medium & Low Audit Fixes (`newbugs.md` M1–M35, L1–L5)**: Fixed HPOS search, Jalali invalid-date filters, `Menu::handle_adjust` idempotency binding, `Transfers` strict parsing, `Receipts` 16MP cap & auth guard, fixed-window rate limits, `PersianDate` RFC/ISO exclusions, `uninstall.php` cleanup, DLR status validation, CSV formula escaping, `Audit` coverage, `Permalinks` non-trash lookup & full alias map, `Seo` plugin detection & canonical stripping, `ClassicMode` shortcode checks, `Enqueue::asset_ver()`, `AttributeMapper` color priority & termmeta caching, `Normalizer::capacities()` unit requirement, `ProductAdapter` tax alignment & hooks, `VariationOptions` empty override filter, `CollectionQuery` fallback when index not ready, `FrameSchema` empty mobile preservation, `Journal` `PersianDate` delegation, `ContentParser` entity decoding, JS clipboard/URL/sortable/a11y/edge-case fixes, shared `Shell::tel_href()`, `terms.php` `the_content`, journal pagination `array_merge`, external host check, single showcase `<h1>`, compare tray on PDP/search, CSS grid/hit-area/z-index/RTL/AA contrast/`dvh`/font-weight normalization, `Ledger` int-overflow guards, generic admin OTP message, `JAAM_SMS_API_KEY` constant support, and PHP 8.2 guards.
- **PHPStan Level 6 Strictness**: Resolved all 10 PHPStan level 6 notices introduced during the audit fixes (`FrameSchema.php`, `AttributeMapper.php`, `Orders.php`, `Permalinks.php`, `ThemeUpdater.php`, `Owner.php`, `Receipts.php`).

### Added
- **5 Automated Regression Suites**: Added `tests/security-regressions.php` (43 checks), `tests/wallet-regressions.php` (34 checks), `tests/backend-regressions.php` (18 checks), `tests/frontend-regressions.cjs` (15 checks), and `tests/template-css-regressions.cjs` (30 checks) covering every `newbugs.md` finding.

### Changed
- **Upgraded GitHub Actions CI Workflow (`.github/workflows/theme.yml`)**: Split fast static/unit/regression/package checks into a dedicated `quality` job before spinning up the `wordpress` MySQL matrix (`PHP 8.2/WP 6.6` & `PHP 8.4/WP 7.2`), added explicit `timeout-minutes` on every job, integrated all 5 new regression test suites plus code-hygiene checks, exported structured Markdown summaries to `$GITHUB_STEP_SUMMARY`, and gated `Publish GitHub Release` on both `quality` and `wordpress` jobs.

## [2.5.1] - 2027-01-01

### Fixed
- **CI PHPStan Memory Limit (`.github/workflows/theme.yml`)**: Raised `--memory-limit` from `3G` to `5G` in the `Lint and rebuild CSS` step after the new SMS/OTP and Wallet top-up classes pushed single-process `--debug` analysis past 3 GB (`exit code 255` on `v2.5.0`, so no `v2.5.0` release was published). This release supersedes the unpublished `v2.5.0` tag and includes all `v2.5.0` features and fixes below.

## [2.5.0] - 2027-01-01

### Added
- **IPPanel Edge v1 SMS Studio (`inc/Sms/`, `assets/css/sms-admin.css`, `assets/js/sms-admin.js`)**: Added the Design 1 Studio Light admin panel (`جم استور ← پنل پیامک`) implementing IPPanel Edge v1 (`POST /api/send` for single-recipient `pattern`, `webservice` with UTC `send_time`, and `votp`; `auth/login`, `auth/check_token`, `payment/credit/mine`, `number/numbers`, paginated `patterns`, `report/by_bulk`, and `report/recipients` DLR polling), HMAC-hashed OTP storage, rate limits, lockout, blacklist/whitelist, quiet hours, failover, JSON backup/import, audit trail, DLR webhook (`POST /wp-json/jaamstore/v1/sms/dlr`), and WooCommerce order/postal/low-stock/Wallet triggers.
- **Selectable OTP Login & Registration Forms (`template-parts/auth/otp-login.php`, `assets/css/sms-auth.css`, `assets/js/sms-auth.js`)**: Added two production mobile OTP styles selectable in SMS admin Tab 01 (`auth.form_style`): Dynamic Island Super-App (`island`, default) and Obsidian Titanium Pro (`titanium`), with dynamic 4–8 digit boxes, full-SMS paste extraction, Persian/Arabic digit normalization, WebOTP autofill, circular SVG resend countdown ring, optional Voice OTP (`VOTP`), error shake feedback, and animated success checkmark burst.
- **Lost-Password Anti-Enumeration Guard (`inc/Setup/LostPasswordGuard.php`, `woocommerce/myaccount/lost-password-confirmation.php`)**: Prevented account enumeration on WooCommerce `/my_account/lost-password/` and `wp-login.php` by suppressing emails/reset keys for unknown accounts while returning an identical neutral Persian confirmation message, gated cleanly by `jaam_lost_password_email_guard` when SMS-only login replaces email auth.
- **Wallet Online Top-Up Admin Approval (`inc/Wallet/`)**: Added admin review queue (`TopUpsTable.php`) and approval workflow for online wallet top-ups.

### Fixed
- **SMS Security, Concurrency & Reliability Audit**: Hardened `billing_phone` ownership against unverified takeover (`guard_billing_phone_save`), disabled admin OTP login by default (`allow_admin_otp`), synchronized `$_COOKIE[LOGGED_IN_COOKIE]` before minting `wp_rest` nonces on profile completion, blocked direct `POST` to `lost-password` at `wp_loaded` priority 10, added atomic MySQL `GET_LOCK` per phone with failed-send OTP rollback, deduplicated order SMS by event key, prevented duplicate log rows on queued retries, added daily `jaam_sms_check_credit` cron, enabled unsaved draft testing/syncing in admin AJAX actions, surfaced `send_block`/`document_block`/`error_message` diagnostics, and fixed `Undefined array key "redirect_mode"` in `Settings::sanitize_all()`.

## [2.4.2] - 2026-12-31

### Changed
- **Theme Author Metadata (`style.css`)**: Updated WordPress theme header `Author` to `تیم disweb` and `Author URI` to `https://disweb.ir`.

## [2.4.1] - 2026-12-31

### Added
- **Storefront Product Card Variants & Minimal Brand Logos**: Added 3 selectable product card designs (`dark`, `ticket`, `tray`) across all storefront card slots (`Customization`, `OptionsPage`, `Storefront::card_style()`, `product-card.php`, `session.js`, `storefront.css`, `catalog.min.css`) and minimal monochrome brand SVG marks with brand-color hover states in "خرید بر اساس برند" (`Icons::brand_mark()`, `Storefront::brand_mark_key()`, `choices.php`).

### Fixed
- **Legacy `wp_jaam_sessions` Migration (`inc/Commerce/Sessions.php`)**: Added `Sessions::reset_legacy_table()` to detect and recreate incompatible pre-2.x `wp_jaam_sessions` tables (whose `PRIMARY KEY (session_id)` caused per-request `Multiple primary key defined` DB errors and cross-user session row collisions).
- **Wallet Ownership, Refund Rollback & Receipt Dropzone (`inc/Wallet/`, `assets/js/wallet.js`)**: Enforced customer order ownership on `order-pay` in `Gateway::is_available()`, `Gateway::required_toman()`, and `Wallet::render_order_pay_deficit_notice()`; rolled back orphaned WooCommerce refund objects (`$refund->delete( true )`) if `Ledger::post()` fails in `Refunds::handle_admin_refund()`; cleared stale selected receipt files in `wallet.js` when a subsequent invalid file is chosen.
- **Catalog `'sale'` Rails & Image Fallbacks (`inc/Catalog/Storefront.php`, `template-daily-price.php`, `woocommerce/single-product.php`)**: Resolved variation sale IDs to parent product IDs in `Storefront::products()` so discounted variable products appear in `'sale'` rails; added `data-jaam-fallback` studio image fallbacks on `/daily-price/` and single-product gallery/lightbox images.
- **CI & PHPStan Level 6**: Resolved all PHPStan Level 6 findings across `inc/Wallet/` and `inc/Commerce/Sessions.php` and synchronized `languages/jaamstore.pot`.

## [2.4.0] - 2026-12-29

### Added
- **JaamStore Wallet (`inc/Wallet/`) — Design A (Executive Charcoal Card)**: Added a built-in, immutable, HMAC-hash-chained Toman ledger (`jaam_wallets`, `jaam_wallet_tx`, `jaam_wallet_transfers`, InnoDB row locking, idempotency keys, daily reconciliation cron with auto-freeze) with zero `mbstring`/`intl` dependency.
- **Online Gateway Top-Up**: Customers can top up any amount (within configured min/max/daily limits) via fee-only WooCommerce orders (`created_via = 'jaam_wallet'`) compatible with all Iranian bank gateways, disabled automatically in inquiry mode (`orders.mode !== 'online'`), excluded from `JM` tracking codes/standard order emails/Bale purchase alerts, with idempotent crediting and balance-checked refund reversal.
- **Card-to-Card Transfer Requests & Private Receipts**: Admin-configured destination bank cards (Luhn & ISO 7064 mod-97 IBAN validation), customer submission with Drag & Drop receipt upload re-encoded via `wp_get_image_editor()` into `uploads/jaam-private/wallet/` and streamed only to authorized owners/reviewers, DB-enforced single-pending-transfer lock (`UNIQUE pending_lock`), user cancellation while pending, duplicate reference/SHA-256 detection, and admin approve (editable amount)/reject (mandatory reason) queue.
- **Full-Balance Wallet Payment Gateway & Refunds**: Added `jaam_wallet` WooCommerce gateway supporting full wallet payment only (no partial/mixed payment; shows deficit card + top-up shortcut when balance is insufficient), automatic wallet refund on cancellation (configurable), order-edit refund-to-wallet metabox (CPT & HPOS), and wallet payment summary row.
- **Wallet Admin Dashboard, User Profile & Theme Settings**: Top-level `کیف پول` menu (`jaam_wallet_view` / `jaam_wallet_review` / `jaam_wallet_manage`) with liability KPIs, Transfers/Ledger/Balances tables, formula-safe UTF-8 BOM CSV export, user profile manual adjust/freeze (with optional Bale owner approval threshold), audit logging, email/Bale notifications, WordPress privacy exporter, and new `wallet` Theme Options tab (export format version 8 with automatic v7→v8 migration).

## [2.3.0] - 2026-12-29

### Added
- **Jalali (Shamsi) Order & Admin Dates**: Added pure-PHP, zero-dependency `JaamStore\Commerce\PersianDate` (no `intl`/`mbstring` required) converting WooCommerce and JaamStore display dates to Jalali across My Account orders/details/notes, Thank-You pages, tracking results, order emails, WP Admin order lists/notes/month filters, single order edit (`assets/js/order-admin.js` two-way synced with hidden Gregorian `order_date`), and Staff/Owner/Updater screens while keeping database timestamps strictly Gregorian.
- **Order Postal Tracking Code System**: Added per-order CPT/HPOS side metabox (`کد پیگیری پستی جم استور`), carrier selector, per-order customer visibility toggle, private order-note logging, admin orders list column & search (`jaam_postal` / `postal_search_fields`), global theme controls (`orders.show_postal_tracking`, `orders.postal_tracking_url`), and customer-facing rendering across My Account orders table, View Order/Thank-You card, dashboard rows, `/tracing/` results, and order emails.
- **Daily Price List Tabs & Mega-Menu Polish**: Separated `/daily-price/` into mobile phones and accessories tabs (`daily-tabs`, `CollectionQuery::daily_tab_counts()`) with Apple → Samsung → Xiaomi priority sorting and responsive mobile card layout, added a compact Daily Price CTA inside the desktop mega-menu rail (`desktop-megamenu.php`), and switched dense single-column mega-menu panels (`>= 4` links) to a clean 2-column card grid (`columns.php`, `navigation.css`).

### Changed
- **Homepage Brand & Product Priority**: Reordered default "خرید بر اساس برند" (`Storefront::sort_brand_terms()`) to Apple → Samsung → Xiaomi → remaining brands, and curated the homepage first product rail (`Storefront::interleave_priority_brands()`) to open with up to 2 buyable products per priority brand (Apple, Samsung, Xiaomi; brand-new before used/stock) before diversifying from slot 7 onward.
- **Removed Second Support Phone Line**: Removed deprecated `phone_alt` (`03132245873` / «خط دوم» / «پشتیبانی دوم») from contact page, default mega menu, mobile drawer, theme options, and footer support while stripping deprecated keys on legacy JSON backup import.
- Refined mobile single-product layout ordering in `assets/css/shop.css` (`@media (max-width: 735px)`).

### Fixed
- Fixed `shop.daily_category` integer-to-string handling in `template-daily-price.php` and `CollectionQuery::daily_tab_counts()`.
- Saved postal tracking metadata at `woocommerce_process_shop_order_meta` priority `35` (before WooCommerce's priority `40` status save) so status-change emails triggered on the same save immediately include the tracking code.

## [2.2.0] - 2026-12-27

### Added
- **Row-Based Header/Footer Builder**: Replaced the lane-based builder model entirely. Each device now owns an ordered list of rows; every row is a canvas card with a layout (stack, right/left split, right/center/left trio, or equal columns), a top-border toggle, duplicate-structure and reorder controls, and dashed drop areas for components. A clickable live preview mirrors the real rows, a sticky inspector edits the selected component (move to any row/area or the library) or row (layout, column count, separator), and unplaced components stay in a searchable library. Standard/minimal/extended templates ship separate desktop and mobile rows, with undo/redo, copy-across-devices, drag plus keyboard/touch fallbacks, and a fully responsive admin UI.
- **Automatic Lane Migration**: Existing header/footer settings saved with the old top/main/bottom lane boards are converted to rows on read (top lane → stack row, main lane → split/columns row, bottom lane → bordered stack row in the footer; per-page variants and JSON imports up to export version 6 included), so current layouts keep rendering without manual rebuilding. Settings export format is now version 7.

### Changed
- **Builder Front-End Rendering**: `Frame::render()` now emits one DOM tree whose components carry per-device row order, area alignment (auto margins) and column widths, separated by device-specific row breaks with optional top borders. The old global footer column count moved onto each columns row.

## [2.1.2] - 2026-12-27

### Fixed
- **Release Line Cleanup**: Supersedes the orphaned `v2.1.0` and `v2.1.1` tags created from parallel development lines. `v2.1.2` is the first release cut from current `main`, which contains both merged professional header/footer builder updates with no settings migration required.

## [2.1.0] - 2026-12-27

### Added
- **Unified Responsive Frame Builder (Header/Footer)**: Rebuilt the header (`masthead`) and footer (`footbuilder`) builders as a single professional canvas per section with desktop/mobile device tabs, a live browser-frame preview that mirrors the real top/main/bottom rows (including footer column grids and the configured spacing/accent), a recognizable component library for hidden parts, per-component icons and hints, one-click show/hide, lane clearing, in-builder component search, live active/hidden counts, and a highlighted active preset (base/minimal/extended) with copy-across-devices, undo/redo and full keyboard/touch fallbacks. Drag, arrow and lane-select interactions all work from the same cards, and the admin UI is fully responsive (stacked cards, wrapping controls and a phone-width mobile preview on small screens). Storage format is unchanged, so existing header/footer settings continue to work without migration.
- **Frame Component Metadata**: Added `FrameSchema::components()` (icon + hint per component for header and footer) consumed by the builder cards and preview cells, and exposed each built item's lane as `data-lane-desktop` / `data-lane-mobile` in `Frame::render()` for front-end styling.

### Changed
- **Builder Front-End Rendering**: Polished built headers/footers with sticky elevation, lane-aware rhythm (compact top strip, full-width bottom rows with divider in the footer, full-width search in the header bottom lane), pill account/links/back-top affordances and balanced mobile badge sizing — all driven by the builder's existing background/foreground/accent/spacing settings.

## [2.0.3] - 2026-12-27

### Added
- **Per-Device Header Brand Display**: Split logo and brand name visibility in Header/Footer Builder (`FrameSchema`: `brand_desktop` and `brand_mobile` with `both` / `logo` / `name` modes), honored in both Builder and Classic headers via `template-parts/ui/brand.php` so desktop can show logo + name while mobile shows logo only (or vice versa).

### Fixed
- **Mobile Footer Support & Trust Badges Layout**: Fixed `.footer-support-col` and `.footer-trust` mobile grid placement (`grid-column: 1 / -1`, full-width `display: block`) so the support card no longer squeezes into a half-width column wrapping phone numbers across lines, and `.ft-dark` / `.ft-bento` trust badge cards span full width with balanced responsive tiles on mobile.

## [2.0.2] - 2026-12-27

### Changed
- **Account Page Guest Privacy**: Hid `.account-cards` shortcut cards for logged-out guests on `/my_account/` while preserving clean spacing above the login/register form and full cards for signed-in users.
- **Footer Address Placement & Two-Part Copyright**: Moved the store address out of the About column into the Footer Support column (right above the social icons alongside office phone and email) across all 5 selectable layouts (`minimal`, `card`, `contrast`, `editorial`, `dock`) with `show_address` and `address_label` controls; upgraded `.footer-end` into a two-part bar featuring JaamStore copyright and DisWeb (`disweb.ir`) agency credit.
- **Instant Product Lightbox Transitions**: Added immediate stage clearing with a centered loading spinner on `#image-viewer` plus background neighbor preloading when stepping through product gallery photos.

## [2.0.1] - 2026-12-27

### Fixed
- Eliminated fatal `Call to undefined function mb_strtolower()` / `mb_strlen()` / `mb_substr()` errors on PHP hosts without the optional `mbstring` extension enabled by routing lowercasing through `Normalizer::lower()` and using core PCRE UTF-8 checks in `ProductAdapter`, `Storefront`, `Shell`, `Orders`, and `Staff\Panel`.

## [2.0.0] - 2026-12-27

### Added
- **WooCommerce Online Checkout & Security Overhaul**: Switched default `orders.mode` to `'online'` (keeping `'inquiry'` available in settings) with native `[woocommerce_checkout]`, Design 2 dark summary header, styled Select2/SelectWoo controls, shipping method cards, bank gateway cards, `order-pay` page, and `order-received` Thank-You page with copyable tracking code (`.code-box` / `data-copy-code`) and post-purchase action links.
- **Account-Required Checkout & Iranian National ID**: Enforced login before checkout with a 2-tab login/quick-register gate (`.checkout-auth-card`) redirecting back to `/checkout/`, automatic profile prefill (including `mobits_mobile_number`/`mobits_mobile` fallback), Persian/Arabic digit normalization, and Iranian mod-11 national ID validation persisted under existing DB keys (`_billing__codemeli` on orders, `billing__codemeli` on users). Displayed buyer national ID and mobile on order details, Thank-You pages, order emails, WP-Admin order edit screens, and a new `jaam_codemeli` admin column (with CPT/HPOS search).
- **Special Offers Showcase & Configurable Card/Buy-Box Designs**: Added homepage Special Offers section (`template-parts/catalog/special-offers.php`, `home.offers` schema options, `on_sale` archive filter, live countdown timer, highest managed variation stock), selectable product card designs (`classic`, `modern`, `commerce`, `compact`), and selectable single-product Buy Box designs (`dark`, `split`) with warranty duration/type lines and distinct `file-badge` vs `shield-check` icons.
- **Cart Design 2 & Product Attribute Groups**: Implemented Executive Dark Summary (`سربرگ ذغالی شاخص`) cart/order flow with item count badges, clear-cart control, savings row, and inline color/discount tags; added product attribute groups manager, bulk-add toolbar, and grouped specs UI.
- **In-Theme Order Tracking Search**: Moved CPT/HPOS tracking-code search and filters into `Admin\MetaBoxes\OrderAdminColumns` and retired the separate `jaamstore-orders` plugin.
- **Footer Trust Badges & Support Layouts**: Added customizable footer trust badges, dark support banner, and redesigned header support hotline pill.

### Changed
- Redesigned Color Swatch picker (Design 2) with concentric ring checkmark, top-center tooltip with stock status, expanded active color pill up to `20px` before the vertically aligned inline `×` clear button, and product-card filtering to show only in-stock buyable colors when `mode === 'buy'`.
- Replaced `.detail-caption` with a natural Persian SEO lead (deduping repeated `رم رم`) and internal-linking category chips on single product pages.
- Redesigned mobile drawer contact/social expanded columns (card rows with `<bdi dir="ltr">` chips for phones/emails/handles and real social brand icons without duplicate chevrons) and fixed `.drawer-services` link padding (`14px` left/right).
- Auto-scaled long product card prices (`money-len-8`, `money-len-9`, `money-len-10`) using CSS container queries so action/arrow buttons stay inside card borders across all viewports.
- Refined homepage banners/rails, categories hover/leaf-products list, compare page sticky card and spinner, contact page, logged-in/logged-out account UI, and AJAX in-stock archive filtering with default availability-first sorting.

### Security & Fixed
- Blocked WooCommerce Store API checkout bypasses (`POST`/`PUT /wc/store/*/checkout` → `401`/`403`/`409` + defense-in-depth `woocommerce_store_api_checkout_order_processed`), zero-total / 100%-coupon bypasses and disabled/fake gateways in classic checkout and `order-pay`, and mode mismatches between `online` and `inquiry`.
- Enforced held-stock-aware availability checks (`Orders::available_stock_ok()`) accounting for pending-order reservations across add-to-cart, REST cart sync, inquiry submission, cart validation, and `order-pay`.
- Added immediate `wc_delete_product_transients()`, `WC_Product_Variable::sync_stock_status()`, and `ProductIndex` re-sync on `woocommerce_reduce_order_stock` and `woocommerce_restore_order_stock`, clamped variation quantity max to `20`, replaced misleading Thank-You text on unpaid `pending` orders with `.jaam-unpaid-banner`, and fixed `tests/catalog.php` `WC_Product::get_children()` stub.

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
