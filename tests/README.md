# JaamStore: regression tests and operational notes

- `php tests/catalog.php` runs without WordPress. Enable SQLite3 for the SQL assertions.
- `php tests/staff-settings.php` runs without WordPress and checks safe defaults, malformed stored values, recipient validation, and supported notification schedules.
- `php tests/owner-routes.php` exercises the owner-only payment-route guard with lightweight WordPress hook stubs, including multi-digit REST namespaces.
- `php tests/staff-query-failures.php` injects empty results from the staff database adapter and ensures report/queue paths fail without PHP warnings.
- `wp eval-file /path/to/tests/wordpress-smoke.php` checks an installed site after creating its structural pages. It does not create products.
- **Populated staging smoke**: with `WP_ENVIRONMENT_TYPE=staging`, run `JAAM_STAGING=1 wp eval-file /path/to/tests/wordpress-integration.php --user=administrator-login`. This branch compares the real catalog with REST and returns before all fixture writes, table drops and page changes. Normal WordPress caches and theme index maintenance still run. Do not run the subsequent destructive scripts on staging.
- **Disposable, empty database named `jaam_tests` only** (a repeat on a populated catalog selects the smoke path): `JAAM_DISPOSABLE=1 wp eval-file /path/to/tests/wordpress-integration.php --user=fixture`, then `JAAM_DISPOSABLE=1 wp eval-file /path/to/tests/wordpress-admin.php --user=fixture`. This creates pages and test products, changes options and drops/rebuilds the three derived tables. Never run on a store. See `.github/workflows/theme.yml` for the complete sequence.
- `node tools/build-css.mjs` rebuilds the shipped minified bundles. `bash tools/quality-stubs.sh` fetches pinned symbol stubs for `phpstan analyse --debug --memory-limit=3G`. `bash tools/wpcs.sh` checks the theme.

## Runtime boundaries

The theme's jQuery usage is restricted to `wp-admin` (`admin-panel.js`, WordPress media and jQuery UI sortable). Storefront modules use DOM events. A successful theme AJAX add dispatches `jaam:cart` on `document` with `{action: 'add', button, fragments}`. WooCommerce's native `wc-blocks_added_to_cart` and `wc-blocks_removed_from_cart` notifications also refresh the session. Gateways and WooCommerce may load their own dependencies on native checkout and endpoints; the theme does not enqueue a storefront bridge.

The minimum test lane pairs WordPress 6.6 with PHP 8.2 and period-compatible plugin releases on a disposable database only. The 7.2 / 8.4 lane tests current plugin releases. Use supported, patched releases in production; plugin requirements can exceed the theme minimum.

## Search and upgrades

Search is **AND of normalized word prefixes**, not arbitrary substring matching. `iph` finds `iPhone`; `phone` does not. `iphone17` and `ایفون ۱۷` produce the same two tokens. Series such as `A56` emit a combined token to avoid matching `S56`. This permits prefix range scans on `(token, post_id)` instead of scanning flattened post metadata. Brand uses a numeric lookup key with a full label comparison; a capacity is an exact integer GB value, with a separate row for each selectable capacity. Facets use the visible category/search scope before individual selections. Counts include the selections. A changed projection rotates the cache stamp; old entries expire after five minutes.

Version 1 metadata remains available for compatibility. The theme installs version 2 with `dbDelta`, immediately indexes a first batch of 50 published products and schedules the remaining work via WP-Cron. The unfiltered catalog uses a left join so posts remain visible during migration. Filtered results can be incomplete until the scheduled batches finish; sites disabling WP-Cron need a system cron runner. The manual rebuild uses the same projection. Keep the cron runner active after currency and mapping changes.

WordPress does not run plugin uninstall hooks when deleting a theme. For explicit index removal, first deactivate the theme and back up the database. From WP-CLI with this theme's files still installed, run `wp eval 'define("WP_UNINSTALL_PLUGIN", "jaamstore"); require get_theme_root()."/jaamstore/uninstall.php";'`. Only derived tables, scheduled index tasks and index state are removed. Products, settings, pages and compatibility metadata are preserved.

### Offline wp-admin core replay

On a disposable site at `http://example.test/site` with `CONCATENATE_SCRIPTS=false`, save the **complete HTML responses** for the theme dashboard, Add Product, Product Categories, Add Page and Add Post as `admin.html`, `post-new.html`, `edit-tags.html`, `page.html` and `post.html` in a private temporary directory outside Git. Use the default visible metaboxes. Do not share these responses: they contain session nonces.

With `playwright-core` installed, run `WP_CORE_DIR=/path/to/site CHROMIUM_PATH=/path/to/chromium node tests/admin-core.cjs /path/to/responses`. The replay uses installed WordPress and plugin assets plus the working tree's theme assets. It blocks remote and PHP requests; it tests the actual media modal opening, Iris color changes and form serialization, not live media uploads or persistence. Run `wordpress-admin.php` separately for persistence checks.

### WooCommerce compatibility registry

`FeaturesUtil` resolves WordPress **plugin** IDs, not theme paths. The optional `wp-content/plugins/jaamstore-orders` integration preserves tracking-code search when switching themes. It is distributed separately from the standalone theme as `jaamstore-orders-<version>.zip` (attached alongside the theme archive in GitHub Releases). Activate it before running `JAAM_TEST_ORDER_LOOKUP=1 wp eval-file tests/wordpress-commerce.php --user=fixture` on the disposable fixture. CI requires explicit declarations for both feature IDs from the WooCommerce controller, without resolving uncertain defaults. This does not enable block editing or replace classic checkout, and is not an end-to-end block checkout test.

To regenerate both WordPress Jed filenames after updating `fa_IR.po`, install `polib==1.2.0` in a Python virtual environment and run `python tools/script-translations.py`. `node tests/package.cjs` compares every JS message to the actual ZIP.
