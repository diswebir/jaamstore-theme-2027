<?php
declare(strict_types=1);

namespace JaamStore\Setup;

/**
 * Front asset wiring + explicit block-asset dequeue (step 1 §4 rows 6–7,
 * JS-P1-T06).
 *
 * Removal is an explicit tested handle list plus assets whose
 * registered src path (query/fragment stripped, exact directory
 * provenance) lives in the WP-core / WooCommerce block asset
 * directories; a block-registry handle is removed only when its src
 * is absent or has that provenance. It is NEVER a handle-prefix or
 * raw-substring sweep: a payment-gateway script that merely starts
 * with wc-blocks-, or whose src path/query merely contains a block
 * directory name under its own plugin folder, survives (security
 * S-8, fix round 2 S2-6).
 * The NEVER_DEQUEUE handles (cart/checkout/payment scripts and jQuery)
 * must survive on cart, checkout and order-pay; JS-P1-T06 asserts both
 * directions. Removal is deregister, not dequeue-only, so a queued
 * dependency cannot pull a block asset back at print time. Theme CSS/JS files themselves are owned by step 2/3
 * builders under assets/; this class only enqueues what exists, through
 * the jaamstore_front_stylesheets / jaamstore_front_scripts filters, so
 * a not-yet-built asset never 404s.
 *
 * CSS delivery (fix round 1, agent B): ONE deterministic route bundle
 * (scripts/build-css-bundles.mjs -> assets/css/bundles/bundle-<route>
 * [-nofont].css) is enqueued, never the six separate modules, so the
 * README §7 gzip budget measures the actual delivered file. The
 * -nofont variant (fonts.css excluded) is chosen while the variable
 * font file is absent, so no @font-face ever requests a missing file;
 * delivering the font switches variant with no rebuild (the bundle
 * builder rebases relative url()s to the bundle directory, so the
 * font-present @font-face resolves to the same file fontPreload()
 * preloads). Delivery is BUNDLE-ONLY (fix round 2, agent A): if the
 * bundle file is missing, no theme CSS is enqueued at all — the old
 * per-module fallback summed 757–1982 gzip bytes OVER the README §7
 * route caps, so it silently broke the budget it claimed to keep.
 * Honest degrade: unstyled-but-functional page + the
 * jaamstore_missing_css_bundle action for observability; the release
 * packager asserts every bundle entry, so this only fires on a broken
 * deploy. The editor is the one exception (ClassicMode): its fallback
 * is three small files with no route cap, font file included only
 * when present.
 */
final class Enqueue
{
    /**
     * Block styles removed from every front response: the explicit
     * base list (step 1 §4 row 7) plus the WooCommerce block style
     * handles registered in the pinned Woo 11.3.2 AssetsController.
     * Per-block core handles (wp-block-paragraph, ...) and per-block
     * Woo handles (wc-blocks-style-cart, ...) are enumerated at sweep
     * time from the block registry / asset provenance, not by prefix.
     */
    public const DEQUEUE_STYLES = [
        'wp-block-library',
        'wp-block-library-theme',
        'wp-block-directory',
        'wp-block-template-skip-link',
        'wp-block-styles-placeholder',
        'wc-blocks-style',
        'wc-blocks-packages-style',
        'wc-block-library-style',
        'wc-blocks-style-all-products',
        'wc-blocks-style-product-query',
        'global-styles',
        'classic-theme-styles',
    ];

    /**
     * Block scripts removed from every front response: explicit
     * handles from pinned WP 7.2 / Woo 11.3.2 (AssetsController).
     * wc-types/wc-entities/wc-price-format/wc-schema-parser are Woo
     * Blocks data packages, not classic-checkout scripts.
     */
    public const DEQUEUE_SCRIPTS = [
        'wp-block-library',
        'wp-block-directory',
        'wp-block-styles',
        'wc-blocks',
        'wc-block-library',
        'wc-blocks-vendors',
        'wc-blocks-frontend-vendors',
        'wc-cart-checkout-vendors',
        'wc-cart-checkout-base',
        'wc-blocks-checkout',
        'wc-blocks-checkout-events',
        'wc-blocks-middleware',
        'wc-blocks-data-store',
        'wc-blocks-registry',
        'wc-blocks-shared-context',
        'wc-blocks-shared-hocs',
        'wc-blocks-components',
        'wc-cart-block-frontend',
        'wc-checkout-block-frontend',
        'wc-types',
        'wc-entities',
        'wc-price-format',
        'wc-schema-parser',
    ];

    /**
     * ES-module entry registry: handle => theme-relative path. This is
     * the module contract (architect #3): route entries in phases 4-6
     * register here (or through the jaamstore_module_entries filter /
     * an explicit 'module' => true script entry) instead of relying on
     * a single hard-coded handle in module_tag().
     */
    public const MODULE_ENTRIES = [
        'jaamstore-main' => 'assets/js/main.js',
        // Phase 5 route entries (integration E): every front
        // module is registered here so the JS manifest/version
        // graph and the route budget pool cover all of them;
        // templates never enqueue scripts themselves.
        'jaamstore-hero-slider' => 'assets/js/hero-slider.js',
        'jaamstore-product-card' => 'assets/js/product-card.js',
        'jaamstore-sliders' => 'assets/js/sliders.js',
        'jaamstore-archive-filters' => 'assets/js/archive-filters.js',
        'jaamstore-variation-picker' => 'assets/js/variation-picker.js',
        'jaamstore-gallery' => 'assets/js/gallery.js',
        'jaamstore-sticky-buy' => 'assets/js/sticky-buy.js',
        'jaamstore-reviews' => 'assets/js/reviews.js',
        'jaamstore-daily-price' => 'assets/js/daily-price.js',
        // Phase 6 doc 02 (builder B): compare board, tray, picker.
        'jaamstore-compare' => 'assets/js/compare.js',
        'jaamstore-compare-tray' => 'assets/js/compare-tray.js',
        'jaamstore-compare-picker' => 'assets/js/compare-picker.js',
        // Phase 6 doc 03 (builder C): cart/checkout/trace/wishlist.
        'jaamstore-orders' => 'assets/js/orders.js',
    ];

    /** @var string[] Module handles declared by validated script entries at enqueue time. */
    private static array $runtimeModuleHandles = [];

    /**
     * Unified per-request JS budget pool (fix round 4, architect
     * #3): route => used gzip bytes + counted paths. Script
     * entries, their static import graphs and modulepreloads all
     * charge the SAME pool, so delivered JS cannot exceed the
     * route cap while two separate guards each stay green. A path
     * already counted (entry import also preloaded, duplicate
     * entry) is one delivered file and charges once.
     *
     * @var array<string, array{used: int, counted: array<string, int>}>
     */
    private static array $jsBudgetPool = [];

    /** Reset the JS budget pool (tests simulating a new request). */
    public static function resetJsBudgetPool(): void
    {
        self::$jsBudgetPool = [];
    }

    /**
     * Static import graph of a theme JS entry, entry first:
     * relative static import/export-from specifiers resolved
     * against the importer, query stripped, contained to theme
     * .js paths, cycles visited once. Bare specifiers are not
     * theme files and are not charged here. Dynamic import()
     * chunks are NOT in this graph (fix round 1 item 1):
     * the auto Store chunk is charged via AUTO_CHUNKS under
     * the same caps; intent/data-conditional chunks carry
     * LAZY_JS_BUDGETS caps + fixed session ceilings in the
     * budget test. Stateless routes load no Store at all.
     *
     * @return string[] theme-relative paths
     */
    public static function jsImportGraph(string $entry): array
    {
        $dir = get_template_directory();
        $graph = [];
        $queue = [$entry];
        while ([] !== $queue) {
            $relative = array_shift($queue);
            if (isset($graph[$relative])) {
                continue;
            }
            $graph[$relative] = true;
            $contents = @file_get_contents($dir . '/' . $relative);
            if (!is_string($contents)) {
                continue;
            }
            // Comments are not imports (modal.js documents an
            // example import in its header; that specifier must
            // not enter the graph).
            $contents = (string) preg_replace('#/\*.*?\*/#s', '', $contents);
            $contents = (string) preg_replace('#^\s*//.*$#m', '', $contents);
            if (!preg_match_all(
                '/(?:\bimport\s+(?:[^\'"]*?\bfrom\s*)?|\bexport\s+[^\'"]*?\bfrom\s*)[\'"]([^\'"]+)[\'"]/',
                $contents,
                $matches
            )) {
                continue;
            }
            foreach ($matches[1] as $specifier) {
                $specifier = preg_split('/[?#]/', $specifier)[0];
                if (!str_starts_with($specifier, './')
                    && !str_starts_with($specifier, '../')) {
                    continue;
                }
                $segments = explode('/', dirname($relative));
                foreach (explode('/', $specifier) as $segment) {
                    if ('' === $segment || '.' === $segment) {
                        continue;
                    }
                    if ('..' === $segment) {
                        array_pop($segments);
                        continue;
                    }
                    $segments[] = $segment;
                }
                $resolved = self::containedRelativePath(
                    implode('/', $segments), 'js'
                );
                if (null !== $resolved && !isset($graph[$resolved])) {
                    $queue[] = $resolved;
                }
            }
        }
        return array_keys($graph);
    }

    /**
     * Charge an entry plus its import graph to the route pool.
     * Atomic: an entry that would exceed the cap is refused
     * uncharged (and reported), unless $deliverOverCap (the
     * default main entry: delivered with a report, like CSS).
     */
    private static function chargeJsGraph(
        string $route,
        string $entry,
        string $kind,
        bool $deliverOverCap
    ): bool {
        $pool = self::$jsBudgetPool[$route]
            ?? ['used' => 0, 'counted' => []];
        $new = [];
        $bytes = 0;
        foreach (self::jsImportGraph($entry) as $relative) {
            if (isset($pool['counted'][$relative])) {
                continue;
            }
            $gzip = self::gzipBytes(get_template_directory() . '/' . $relative);
            if (null === $gzip) {
                continue; // Missing import: nothing delivered.
            }
            $new[$relative] = $gzip;
            $bytes += $gzip;
        }
        $cap = self::scriptBudgetForRoute($route);
        if ($pool['used'] + $bytes > $cap) {
            self::reportBudgetExceeded(
                $route, $entry, $pool['used'] + $bytes, $cap, $kind
            );
            if (!$deliverOverCap) {
                return false;
            }
        }
        if ($pool['used'] + $bytes <= $cap) {
            self::clearBudgetRecord($route, $entry, $kind);
        }
        $pool['used'] += $bytes;
        $pool['counted'] += $new;
        self::$jsBudgetPool[$route] = $pool;
        return true;
    }

    /** Charge one preload file to the same route pool. */
    private static function chargeJsFile(
        string $route,
        string $relative,
        string $kind
    ): bool {
        $pool = self::$jsBudgetPool[$route]
            ?? ['used' => 0, 'counted' => []];
        if (isset($pool['counted'][$relative])) {
            return true; // Already delivered via entry/graph.
        }
        $gzip = self::gzipBytes(get_template_directory() . '/' . $relative);
        if (null === $gzip) {
            return false;
        }
        $cap = self::scriptBudgetForRoute($route);
        if ($pool['used'] + $gzip > $cap) {
            self::reportBudgetExceeded(
                $route, $relative, $pool['used'] + $gzip, $cap, $kind
            );
            return false;
        }
        self::clearBudgetRecord($route, $relative, $kind);
        $pool['used'] += $gzip;
        $pool['counted'][$relative] = $gzip;
        self::$jsBudgetPool[$route] = $pool;
        return true;
    }

    /** Valid CSS matrix routes (01/02 §6.2). */
    public const ROUTES = ['home', 'shop', 'search', 'compare', 'content', 'orders', 'base'];

    /**
     * Route CSS gzip caps (README §7 via plan/00/css-inventory.md;
     * architect round 2 #2). The stylesheet filter is validated
     * against these at enqueue time, not only for path containment:
     * entries that would push the route over its cap are dropped, so
     * a filter cannot silently break the route budget.
     *
     * @var array<string,int>
     */
    public const ROUTE_CSS_BUDGET = [
        'home' => 19456, 'shop' => 17408, 'search' => 17408,
        'compare' => 15360, 'content' => 15360, 'orders' => 15360,
        'base' => 15360,
    ];

    /**
     * Route JS gzip caps (README §7 JS column, 1024 reading: home
     * 20KB, shop/search 22KB, compare/orders 20KB, content 17KB;
     * base takes the tightest front cap like CSS). Fix round 3
     * (architect #5 / SEO-perf): filter script entries and module
     * preloads get the same runtime budget guard CSS already had,
     * instead of silently exceeding the route cap.
     *
     * @var array<string,int>
     */
    public const ROUTE_JS_BUDGET = [
        'home' => 20480, 'shop' => 22528, 'search' => 22528,
        'compare' => 20480, 'content' => 17408, 'orders' => 20480,
        'base' => 17408,
    ];

    /** Auto-loaded on state routes, charged like static entries
     *  (item 1, caps unchanged). @var string[] */
    public const AUTO_CHUNKS = ['assets/js/store.js'];
    /** Tray chunk: auto on tray routes, charged to route cap (ADR-033). */
    public const TRAY_CHUNK = 'assets/js/compare-tray.js';
    /** Intent-lazy chunk budgets (ADR-033). @var array<string,int> */
    public const LAZY_JS_BUDGETS = [
        'assets/js/header-search.js' => 4600, 'assets/js/megamenu.js' => 1900,
        'assets/js/archive-render.js' => 4100, 'assets/js/compare-tray.js' => 1900,
        'assets/js/compare-picker.js' => 3000, 'assets/js/ui/modal.js' => 2400,
    ];

    /** Handles that must NEVER be dequeued (step 1 §4 warning list). */
    public const NEVER_DEQUEUE = [
        'jquery',
        'woocommerce',
        'wc-cart',
        'wc-cart-fragments',
        'wc-checkout',
        'wc-add-to-cart',
        'wc-add-to-cart-variation',
        'wc-single-product',
        'wc-credit-card-form',
    ];

    /** Route-conditional page CSS module (plan 01/02 §6.2, JS-P1-T22).
     *  Search is a shop route (README §7 search row = shop caps;
     *  css/js inventories agree) — not content. */
    private const ROUTE_CSS = [
        // product-card rides the home/shop bundles (phase 5 E):
        // the card renders on home rails, archive and related;
        // single/daily CSS is context-conditional (routeStyles)
        // so the archive does not pay for it under the shop cap.
        'home' => ['storefront', 'product-card'],
        'shop' => ['shop', 'product-card'],
        'search' => ['shop', 'product-card'],
        'compare' => ['compare'], 'content' => ['content'],
        'orders' => ['orders'], 'base' => [],
    ];

    /** Theme asset version: must equal style.css Version (asserted in
     *  tests). main.js imports and modulepreload URLs carry
     *  ?ver=<this>, so entry and dependencies cache-bust together. */
    public const ASSET_VERSION = '1.0.0+8c5a9042';

    /** Single variable font file (owner-delivered 2026-12-17, ADR-029). */
    public const FONT_REL = 'assets/fonts/vazirmatn/vazirmatn-variable.woff2';

    /** Static imports of assets/js/main.js, modulepreloaded so the
     *  footer module entry does not waterfall (fix round 1). Keep in
     *  sync with main.js imports; tests/js/fix-round1-b.test.mjs
     *  asserts the graph matches this list exactly. */
    public const MODULE_PRELOAD = [
        'assets/js/timings.js',
        'assets/js/ui/toast.js',
        'assets/js/ui/bars.js',
        'assets/js/navigation.js',
        // megamenu/search/modal NOT preloaded: intent-lazy.
    ];

    /** Base CSS bundle on every front route, in cascade order. */
    private const BASE_CSS = ['fonts', 'tokens', 'reset', 'globals', 'navigation'];

    /** True only when the variable font file is actually present. */
    public static function fontPresent(): bool
    {
        return is_readable(get_template_directory() . '/' . self::FONT_REL);
    }

    /**
     * @return list<string> ordered CSS module names for a matrix route;
     *         fonts is dropped while the font file is absent so no
     *         @font-face points at a missing file (404 guard). This is
     *         the matrix contract the bundle builder mirrors — it is NOT
     *         a delivery fallback (bundle-only, see class docblock).
     */
    public static function cssModulesForRoute(string $route, ?bool $fontPresent = null): array
    {
        $page = self::ROUTE_CSS[$route] ?? [];
        $modules = [...self::BASE_CSS, ...$page];
        if (!($fontPresent ?? self::fontPresent())) {
            $modules = array_values(array_diff($modules, ['fonts']));
        }
        return $modules;
    }

    /** Delivered bundle path for a route/admin/editor, font-aware. */
    public static function bundlePath(string $name, ?bool $fontPresent = null): string
    {
        if (!isset(self::ROUTE_CSS[$name]) && !in_array($name, ['admin', 'editor'], true)) {
            $name = 'base';
        }
        // Search is a shop route with byte-identical modules
        // (fix round 2, seo-perf §9): deliver the shop bundle so
        // the release package ships one copy, not two duplicates.
        if ('search' === $name) {
            $name = 'shop';
        }
        $suffix = ($fontPresent ?? self::fontPresent()) ? '' : '-nofont';
        return "assets/css/bundles/bundle-{$name}{$suffix}.css";
    }

    /**
     * Governing page-template names per route (00/03 routing table +
     * 00/02 §3 tree: page-templates/template-{categories,daily-price,
     * compare,tracing}.php). Fix round 3 (architect #1): detectRoute
     * previously matched dead names (template-price-list /
     * template-all-categories / template-order-tracking) that no plan
     * document defines, so phase-5/6 pages would have fallen to the
     * content bundle/cap. is_page_template() compares against the
     * stored _wp_page_template slug, which includes the
     * page-templates/ directory (phase-5 E live probe proved the
     * bare file name never matches).
     *
     * @var array<string,string[]>
     */
    public const ROUTE_PAGE_TEMPLATES = [
        'shop' => ['page-templates/template-daily-price.php',
            'page-templates/template-categories.php'],
        'compare' => ['page-templates/template-compare.php'],
        'orders' => ['page-templates/template-tracing.php',
            'page-templates/template-wishlist.php'],
    ];

    /** Detect the §6.2 matrix route; templates may override via filter. */
    public static function detectRoute(): string
    {
        $route = 'base';
        if (is_front_page()) {
            $route = 'home';
        } elseif ((function_exists('is_shop') && (is_shop() || is_product_category()
                || is_product_tag() || is_product()
                || self::isProductTaxonomyArchive()))
            || is_page_template(self::ROUTE_PAGE_TEMPLATES['shop'])) {
            $route = 'shop'; // storefront forbidden here; card style is in globals
        } elseif (is_search()) {
            $route = 'search'; // shop module + shop caps (README §7)
        } elseif (is_page_template(self::ROUTE_PAGE_TEMPLATES['compare'])) {
            $route = 'compare';
        } elseif ((function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page()))
            || is_page_template(self::ROUTE_PAGE_TEMPLATES['orders'])) {
            $route = 'orders';
        } elseif (is_home() || is_singular('post') || is_category() || is_tag()
            || is_author() || is_date() || is_archive()
            || is_page() || is_404()) {
            // Author/date archives are content routes (fix round 1,
            // wp-woo #6e): they need content.css like other archives.
            $route = 'content';
        }
        $filtered = apply_filters('jaamstore_css_route', $route);
        // Route filter is validated against the matrix whitelist; an
        // unknown route falls back to the detected route instead of
        // silently breaking the CSS budget matrix (architect #3).
        return is_string($filtered) && in_array($filtered, self::ROUTES, true)
            ? $filtered
            : $route;
    }

    /** product_brand / pa_* archives render archive-product.php. */
    private static function isProductTaxonomyArchive(): bool
    {
        if (!function_exists('is_tax') || !is_tax()
            || !function_exists('get_queried_object')) {
            return false;
        }
        $term = get_queried_object();
        $taxonomy = is_object($term) ? (string) ($term->taxonomy ?? '') : '';
        return 'product_brand' === $taxonomy
            || str_starts_with($taxonomy, 'pa_');
    }

    /**
     * Phase 5 page context inside a matrix route: which route
     * entries the page actually needs. Unknown = main only.
     */
    public static function detectContext(string $route): string
    {
        if ('home' === $route) {
            return 'home';
        }
        if (function_exists('is_product') && is_product()) {
            return 'single';
        }
        if (is_page_template('page-templates/template-daily-price.php')) {
            return 'daily';
        }
        if (is_page_template('page-templates/template-categories.php')) {
            return 'categories';
        }
        if (is_page_template('page-templates/template-compare.php')) {
            return 'compare';
        }
        if (in_array($route, ['shop', 'search'], true)) {
            return 'archive';
        }
        if ('orders' === $route) {
            return 'orders';
        }
        return '';
    }

    /**
     * Route JS entries (phase 5 E), charged to the same unified
     * budget pool in front(). Measured minified gzip incl. the
     * main graph: home 17.6KB/20KB, archive 21.9KB/22KB (no rail
     * slider there — it would break the shop cap), single
     * 21.6KB/22KB, daily 15.7KB/22KB.
     *
     * @return list<string>
     */
    public static function routeScripts(string $route, string $context): array
    {
        // Compare tray is lazy-loaded by main.js on first compare
        // state/click and the picker by compare.js on add intent
        // (fix round 1 item 1: both carry LAZY_JS_BUDGETS caps);
        // compare page first load is board + Store auto chunk.
        $extra = match ($context) {
            'home' => ['hero-slider', 'product-card', 'sliders'],
            'archive' => ['archive-filters', 'product-card'],
            'single' => ['variation-picker', 'gallery', 'sticky-buy',
                'reviews', 'product-card'],
            'daily' => ['daily-price'],
            'compare' => ['compare'], // picker: lazy chunk, see below
            'orders' => ['orders'],
            default => [],
        };
        return ['assets/js/main.js',
            ...array_map(static fn (string $n): string =>
                "assets/js/$n.js", $extra)];
    }

    /**
     * Context CSS delivered beside the route bundle through the
     * same validated/budget-guarded front() path (single/daily
     * only; archive/home pay nothing for them).
     *
     * @return list<string>
     */
    public static function routeStyles(string $route, string $context): array
    {
        return match ($context) {
            'single' => ['assets/css/single-product.css'],
            'daily' => ['assets/css/daily-price.css'],
            default => [],
        };
    }

    public static function register(): void
    {
        // Late priority: run after WooCommerce registered its assets.
        add_action('wp_enqueue_scripts', [self::class, 'front'], 999);
        // Second sweep just before styles print, for block assets
        // enqueued during content rendering (legacy block pages).
        add_action('wp_print_styles', [self::class, 'sweep_block_styles'], 9999);
        // Head scripts: sweep before wp_print_head_scripts prints, so
        // a block script enqueued in the head cannot escape (wp-woo #2).
        add_action('wp_print_scripts', [self::class, 'sweep_block_assets'], 9999);
        // Kill WooCommerce block prefetch/prerender hints (wc-blocks-*
        // asset URLs in <head>) on every front route (wp-woo #1).
        add_filter('wp_resource_hints', [self::class, 'strip_block_resource_hints'], 999, 2);
        // Legacy block content enqueues its assets while rendering in
        // the body; sweep again before footer assets print.
        // Priority 19: after footer asset producers (priority 10),
        // immediately before wp_print_footer_scripts (priority 20).
        add_action('wp_footer', [self::class, 'sweep_block_assets'], 19);
        add_action('admin_enqueue_scripts', [self::class, 'admin']);
        // Budget drops recorded on front requests surface here.
        add_action('admin_notices', [self::class, 'budget_admin_notice']);
        add_filter('script_loader_tag', [self::class, 'module_tag'], 10, 3);
        add_filter('wp_robots', [ClientConfig::class, 'robots']);
        add_action('wp_head', [self::class, 'fontPreload'], 1);
        add_action('wp_head', [self::class, 'modulePreload'], 2);
        add_action('wp_head', [self::class, 'favicon'], 5);
    }

    /**
     * Validated module-entry registry (handle => path). Filter entries
     * must use a plain handle and a theme-contained .js path; anything
     * else is dropped, never enqueued or tagged.
     *
     * @return array<string,string>
     */
    public static function moduleEntries(): array
    {
        $entries = apply_filters('jaamstore_module_entries', self::MODULE_ENTRIES);
        $valid = [];
        foreach ((array) $entries as $handle => $path) {
            if (!is_string($handle) || !is_string($path)
                || self::isReservedHandle($handle)) {
                continue; // A filter cannot module-ify jquery & co (S2-6).
            }
            $relative = self::containedRelativePath($path, 'js');
            if (null !== $relative && self::isValidHandle($handle)) {
                $valid[$handle] = $relative;
            }
        }
        return $valid;
    }

    /** Handles that must be served as ES modules. @return string[] */
    public static function moduleHandles(): array
    {
        return array_values(array_unique([
            ...array_keys(self::moduleEntries()),
            ...self::$runtimeModuleHandles,
        ]));
    }

    /** Record a validated 'module' => true script entry for tagging. */
    public static function registerModuleHandle(string $handle): void
    {
        if (self::isValidHandle($handle) && !self::isReservedHandle($handle)) {
            self::$runtimeModuleHandles[] = $handle;
        }
    }

    /**
     * Handles a filter/entry may never claim or module-ify: the
     * protected classic handles and the explicit block lists (S2-6).
     */
    public static function isReservedHandle(string $handle): bool
    {
        return in_array($handle, self::NEVER_DEQUEUE, true)
            || in_array($handle, self::DEQUEUE_STYLES, true)
            || in_array($handle, self::DEQUEUE_SCRIPTS, true);
    }

    public static function isValidHandle(string $handle): bool
    {
        return 1 === preg_match('/^[a-z0-9][a-z0-9_-]*$/', $handle);
    }

    /**
     * Normalise a theme-relative asset path, or null when it escapes
     * the theme root (../, absolute, URL, backslash tricks) or has the
     * wrong extension (security S-8 path containment).
     */
    public static function containedRelativePath(string $path, string $extension): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        // Encoded separators/dots (%2e%2e, %2f, %5c) are decoded by
        // some server layers AFTER this check (S2-6): a theme asset
        // path never needs them, so they reject outright, as do
        // query/fragment/control characters.
        if ('' === $path || str_contains($path, '://') || str_starts_with($path, '//')
            || preg_match('/%(?:2e|2f|5c)/i', $path)
            || preg_match('/[\x00-\x20\x7F?#]/', $path)) {
            return null;
        }
        // Decode-then-check the rest: %252e%252e double-encoding and
        // encoded traversal must not reappear after one decode.
        $decoded = $path;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
            if (str_contains($decoded, '\\')
                || preg_match('#(?:^|/)\.\.(?:/|$)#', $decoded)) {
                return null;
            }
        }
        $path = ltrim($path, '/');
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                return null;
            }
            $segments[] = $segment;
        }
        $relative = implode('/', $segments);
        if (!str_ends_with(strtolower($relative), '.' . $extension)) {
            return null;
        }
        return $relative;
    }

    /**
     * Explicit handle for a theme asset: the full relative path is
     * encoded injectively. '-' is the escape introducer and every
     * escape uses only [a-z0-9-] so sanitize_key() cannot collapse
     * it afterwards (fix round 3, S3-6/architect #4: the round-2
     * '.' -> '-.' encoding lost the dot to sanitize_key, so
     * a.b/c.js and a/b.c.js and a/b-c.js all became
     * jaamstore-a-b-c and one asset silently dropped):
     *   '-' -> '--'   '.' -> '-d'   uppercase X -> '-u' . lower(X)
     *   any other byte -> '-x' . two hex digits (e.g. '+' -> '-x2b')
     * [a-z0-9_] pass through. A literal '-d' in a name encodes to
     * '--d', distinct from the '-d' a dot produces.
     *
     * The segment separator is '-s' (fix round 4, architect #4):
     * joining with '-' made a-/b.js and a/-b.js both
     * jaamstore-a---b, and every boundary-dash variant of the
     * separator collided with a literal segment spelling. '-s' is
     * unproducible inside a segment (a literal '-s' encodes to
     * '--s', an 's' after a separator is just a segment starting
     * with s), so the encoding is reversible and collision-free,
     * brute-force asserted over hostile segment alphabets in
     * tests. Handles stay readable: assets/js/ui/modal.js is
     * jaamstore-assets-sjs-sui-smodal.
     */
    public static function handleForPath(string $relative): string
    {
        $withoutExtension = (string) preg_replace('/\.[a-z0-9]+$/i', '', $relative);
        $segments = [];
        foreach (explode('/', $withoutExtension) as $segment) {
            $encoded = '';
            $length = strlen($segment);
            for ($i = 0; $i < $length; $i++) {
                $char = $segment[$i];
                if (preg_match('/[a-z0-9_]/', $char)) {
                    $encoded .= $char;
                } elseif ('-' === $char) {
                    $encoded .= '--';
                } elseif ('.' === $char) {
                    $encoded .= '-d';
                } elseif (preg_match('/[A-Z]/', $char)) {
                    $encoded .= '-u' . strtolower($char);
                } else {
                    $encoded .= '-x' . bin2hex($char);
                }
            }
            $segments[] = sanitize_key($encoded);
        }
        return 'jaamstore-' . implode('-s', $segments);
    }

    /**
     * Validate one front stylesheet/script filter entry. Entries are
     * either a theme-relative path string or
     * ['handle' => ..., 'path' => ..., 'module' => bool, 'deps' => []]
     * with an explicit handle. Returns the normalised entry or null.
     *
     * @param mixed $entry
     * @return array{handle:string,path:string,module:bool,deps:string[]}|null
     */
    public static function validateAssetEntry($entry, string $extension): ?array
    {
        $handle = null;
        $path = null;
        $module = false;
        $deps = [];
        if (is_string($entry)) {
            $path = $entry;
        } elseif (is_array($entry)) {
            $path = isset($entry['path']) && is_string($entry['path']) ? $entry['path'] : null;
            $handle = isset($entry['handle']) && is_string($entry['handle']) ? $entry['handle'] : null;
            $module = !empty($entry['module']);
            if (isset($entry['deps']) && is_array($entry['deps'])) {
                foreach ($entry['deps'] as $dep) {
                    // Deps are validated, not just shaped (S2-6 /
                    // architect #2): a block handle as a dependency
                    // would pull the swept asset back at print time.
                    // Judged with its REGISTERED src (S3-6): an
                    // unknown handle whose registered file lives in a
                    // block directory is a block dep even though it is
                    // on no explicit/registry list.
                    if (is_string($dep) && self::isValidHandle($dep)
                        && !self::isBlockAsset($dep, self::registeredSrc($dep))) {
                        $deps[] = $dep;
                    }
                }
            }
        }
        if (null === $path) {
            return null;
        }
        $relative = self::containedRelativePath($path, $extension);
        if (null === $relative) {
            return null;
        }
        if (null !== $handle && (!self::isValidHandle($handle)
            || self::isReservedHandle($handle))) {
            return null; // Cannot claim jquery / a block handle (S2-6).
        }
        // A registered module entry keeps its registry handle so
        // module_tag() and the enqueue agree.
        if (null === $handle && 'js' === $extension) {
            $registryHandle = array_search($relative, self::moduleEntries(), true);
            if (is_string($registryHandle)) {
                $handle = $registryHandle;
                $module = true;
            }
        }
        $finalHandle = $handle ?? self::handleForPath($relative);
        return [
            'handle' => $finalHandle,
            'path' => $relative,
            // Reserved handles never become modules, however declared.
            'module' => $module && !self::isReservedHandle($finalHandle),
            // No self-dependency, no duplicates.
            'deps' => array_values(array_unique(array_diff($deps, [$finalHandle]))),
        ];
    }

    /**
     * ES-module entries must carry type="module" or their imports never
     * run. Only registered module handles are rewritten, and only the
     * opening <script ...> tag's real attributes are touched (S2-6):
     * an unquoted type=text/javascript is replaced (not duplicated),
     * and a `type='x'` string inside the src value is left alone.
     * Reserved handles (jquery & co) are never module-ified, even if
     * a filter/runtime entry named them.
     */
    public static function module_tag(string $tag, string $handle, string $src): string
    {
        if (self::isReservedHandle($handle)
            || !in_array($handle, self::moduleHandles(), true)) {
            return $tag;
        }
        // Only the opening tag at the very start of the string is
        // rewritten (S3-6): a comment or text containing "<script"
        // before the real tag must not be tagged instead of it.
        if (!preg_match('/^\s*<script(?=[\s>\/])/i', $tag, $open, PREG_OFFSET_CAPTURE)) {
            return $tag;
        }
        $tagStart = (int) strpos($tag, '<');
        // Find the end of the opening tag, respecting quoted values.
        $length = strlen($tag);
        $quote = null;
        $tagEnd = null;
        for ($i = $tagStart + 7; $i < $length; $i++) {
            $char = $tag[$i];
            if (null !== $quote) {
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ('>' === $char) {
                $tagEnd = $i;
                break;
            }
        }
        if (null === $tagEnd) {
            return $tag;
        }
        $opening = substr($tag, $tagStart, $tagEnd - $tagStart + 1);
        // Tokenise attributes: name, optional =value (quoted/unquoted).
        // Quoted values are consumed whole, so type= inside src is data.
        $attrPattern = '/([a-zA-Z][a-zA-Z0-9_\-]*)(\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/';
        if (preg_match_all($attrPattern, substr($opening, 7), $attrs, PREG_OFFSET_CAPTURE)) {
            foreach ($attrs[1] as $index => $nameMatch) {
                if ('type' !== strtolower($nameMatch[0])) {
                    continue;
                }
                $full = $attrs[0][$index];
                $value = trim((string) ($attrs[2][$index][0] ?? ''), " \t\n\r=\"'");
                if ('module' === strtolower($value)) {
                    return $tag; // Already a module: idempotent.
                }
                $offset = $tagStart + 7 + $full[1];
                return substr($tag, 0, $offset) . 'type="module"'
                    . substr($tag, $offset + strlen($full[0]));
            }
        }
        return substr($tag, 0, $tagStart + 7) . ' type="module"'
            . substr($tag, $tagStart + 7);
    }

    /**
     * Admin: fonts + tokens + admin-panel, only on the theme's own
     * screens — the panel AND the classic metabox screens (product/
     * post/page edit + product_cat term screens, gated by post type/
     * taxonomy in Metaboxes::isOwnScreen). Without the metabox half
     * the metaboxes rendered unstyled (audit round 1, ux §2).
     */
    public static function admin(string $hookSuffix): void
    {
        $own = str_contains($hookSuffix, 'jaamstore')
            || (class_exists('\\JaamStore\\Admin\\Metaboxes')
                && \JaamStore\Admin\Metaboxes::isOwnScreen($hookSuffix));
        $own = (bool) apply_filters(
            'jaamstore_is_own_admin_screen',
            $own,
            $hookSuffix
        );
        if (!$own) {
            return;
        }
        $bundle = self::bundlePath('admin');
        $bundlePath = get_template_directory() . '/' . $bundle;
        if (!is_readable($bundlePath)) {
            // Bundle-only delivery (see class docblock): no per-module
            // fallback that would break the §7 admin cap.
            do_action('jaamstore_missing_css_bundle', 'admin', $bundle);
            return;
        }
        wp_enqueue_style('jaamstore-admin-bundle',
            get_template_directory_uri() . '/' . $bundle, [],
            (string) filemtime($bundlePath));
    }

    /** Front-only preload of the single variable font, when it exists. */
    public static function fontPreload(): void
    {
        if (!self::fontPresent()) {
            return; // Font file absent: no preload, Tahoma fallback (404 guard)
        }
        printf(
            '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "
",
            esc_url(get_template_directory_uri() . '/' . self::FONT_REL)
        );
    }

    /**
     * modulepreload for main.js static imports: the entry is discovered
     * in the footer, so without this its imports waterfall after it.
     * Only files that exist are printed (never a preload 404).
     */
    public static function modulePreload(): void
    {
        $dir = get_template_directory();
        if (!is_readable($dir . '/assets/js/main.js')) {
            return;
        }
        // Conditional: preloads exist only while the entry that imports
        // them is actually enqueued. If the front-scripts filter removed
        // main.js, printing modulepreloads would fetch modules nothing
        // executes (audit r2 SEO section 2).
        $route = self::detectRoute();
        $scripts = apply_filters('jaamstore_front_scripts',
            self::routeScripts($route, self::detectContext($route)));
        $entryEnqueued = false;
        foreach ((array) $scripts as $entry) {
            $validated = self::validateAssetEntry($entry, 'js');
            if (null !== $validated && 'assets/js/main.js' === $validated['path']) {
                $entryEnqueued = true;
                break;
            }
        }
        if (!$entryEnqueued) {
            return;
        }
        // Unified pool (fix round 4): the entry and its import
        // graph charge the route budget here too, so preloads
        // below share one cap with front() entries instead of a
        // second, separate allowance. When front() already charged
        // the graph this is a no-op (counted paths charge once).
        $route = self::detectRoute();
        self::chargeJsGraph($route, 'assets/js/main.js', 'js-preload', true);
        // Fix round 3 (SEO-perf disposition): preload the entry itself
        // too — it is enqueued in the footer, so without this the
        // browser discovers main.js late even though its imports are
        // preloaded. Same versioned URL as the enqueued script, so it
        // is one cache entry / one fetch, not a second request, and it
        // is not double-counted in the preload budget below.
        // Fix round 4 (audit r4 QA finding 3, agent B minimal PHP):
        // WordPress prints the enqueued src with the '+' of
        // 1.0.0+<hash> percent-encoded (?ver=1.0.0%2B<hash>), while
        // this href carried a raw '+', so preload and src were two
        // different URLs and the preload never warmed the cache.
        // rawurlencode makes the preload href byte-identical to src.
        // (The four import preloads below keep the raw '+' because
        // main.js import specifiers carry it raw — those already
        // match byte-for-byte.)
        printf(
            '<link rel="modulepreload" href="%s">' . "\n",
            esc_url(get_template_directory_uri()
                . '/assets/js/main.js?ver=' . rawurlencode(self::ASSET_VERSION))
        );
        $preloads = apply_filters('jaamstore_module_preloads', self::MODULE_PRELOAD);
        // Preloads charge the unified route pool (SEO-perf r3,
        // architect r4 #3): the filter cannot preload unbounded JS
        // past the cap, and files already counted through the
        // entry import graph are not charged twice.
        foreach ((array) $preloads as $relative) {
            $relative = is_string($relative)
                ? self::containedRelativePath($relative, 'js')
                : null;
            if (null === $relative || !is_readable($dir . '/' . $relative)) {
                continue;
            }
            if (!self::chargeJsFile($route, $relative, 'js-preload')) {
                continue;
            }
            // Versioned identically to the import specifiers in main.js
            // (?ver=ASSET_VERSION) so preload and import share one cache
            // entry and bust together on release.
            // Interaction modules are low priority: they must not
            // compete with the CSS bundle / LCP image (fix round 3).
            printf(
                '<link rel="modulepreload" fetchpriority="low" href="%s">' . "\n",
                esc_url(get_template_directory_uri() . '/' . $relative
                    . '?ver=' . self::ASSET_VERSION)
            );
        }
        $storePreload = ClientConfig::storePreloadPath($route);
        if (null !== $storePreload && is_readable($dir . '/' . $storePreload)
            && self::chargeJsFile($route, $storePreload, 'js-preload')) {
            printf('<link rel="modulepreload" fetchpriority="low" href="%s">' . "\n",
                esc_url(get_template_directory_uri() . '/' . $storePreload . '?ver=' . self::ASSET_VERSION));
        }
    }

    /**
     * Handles the block-type registry itself declares for front-end
     * styles/scripts (per-block handles such as wp-block-paragraph).
     * Enumerated from the registry, never guessed by prefix.
     *
     * @return string[]
     */
    public static function registryBlockHandles(): array
    {
        if (!class_exists('WP_Block_Type_Registry')) {
            return [];
        }
        $handles = [];
        foreach (\WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type) {
            foreach (['style_handles', 'view_style_handles', 'script_handles', 'view_script_handles'] as $property) {
                foreach ((array) ($block_type->$property ?? []) as $handle) {
                    if (is_string($handle) && '' !== $handle) {
                        $handles[] = $handle;
                    }
                }
            }
        }
        return array_values(array_unique($handles));
    }

    /**
     * Normalised path segments of a src URL: query/fragment stripped,
     * percent-decoded to a fixed point, backslashes folded, case
     * folded, empty/dot segments dropped and `..` resolved the way
     * the browser/server resolve it (S3-6: /wp-includes/./blocks/,
     * //, %2e and uppercase variants escaped the substring sweep).
     *
     * @return string[]
     */
    private static function normalizedPathSegments(string $src): array
    {
        // Control characters are stripped before judging (S4-5):
        // esc_url() removes tab/newline/NUL when the src is printed,
        // so /wp-includes\t/blocks/x.js reaches the browser as
        // /wp-includes/blocks/x.js while the literal segment
        // "wp-includes\t" escaped provenance. Strip them the same
        // way, before and after percent-decoding (%09/%00 forms).
        $src = (string) preg_replace('/[\x00-\x20\x7F]/', '', trim($src));
        $path = parse_url($src, PHP_URL_PATH);
        if (!is_string($path) || '' === $path) {
            $path = preg_split('/[?#]/', $src)[0];
        }
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode($path);
            if ($decoded === $path) {
                break;
            }
            $path = $decoded;
        }
        $path = (string) preg_replace('/[\x00-\x20\x7F]/', '', $path);
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', strtolower($path))) as $segment) {
            // Path parameters (blocks;jsessionid=...) are not part
            // of the directory identity some servers route on
            // (S4-5): judge the segment before the first ';'.
            $segment = explode(';', $segment)[0];
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }
        return $segments;
    }

    /**
     * Known asset roots as normalised segment prefixes, derived from
     * WordPress itself (fix round 3, WP-woo #5): a custom content/
     * plugin directory (WP_CONTENT_DIR / WP_PLUGIN_DIR) or a
     * subdirectory install moves these roots, and the old hard-coded
     * wp-content/plugins/woocommerce/ string let Woo block assets
     * escape the sweep there. Falls back to the stock layout only
     * when the WP URL functions are unavailable (unit fixtures).
     *
     * @return array{includes: string[], plugins: string[]}
     */
    private static function assetRoots(): array
    {
        $includes = function_exists('includes_url')
            ? self::normalizedPathSegments((string) includes_url())
            : ['wp-includes'];
        $plugins = function_exists('plugins_url')
            ? self::normalizedPathSegments((string) plugins_url())
            : (function_exists('content_url')
                ? [...self::normalizedPathSegments((string) content_url()), 'plugins']
                : ['wp-content', 'plugins']);
        return [
            'includes' => [] !== $includes ? $includes : ['wp-includes'],
            'plugins' => [] !== $plugins ? $plugins : ['wp-content', 'plugins'],
        ];
    }

    /** @param string[] $segments @param string[] $prefix */
    private static function segmentsStartWith(array $segments, array $prefix): bool
    {
        return array_slice($segments, 0, count($prefix)) === $prefix;
    }

    /**
     * Exact block-asset provenance of a src URL (S2-6, anchored in
     * S3-6): the normalised PATH must START with a known core/Woo
     * block directory under the real includes/plugins roots. A
     * gateway src under its own plugin folder — even one nesting a
     * full wp-content/plugins/woocommerce/assets/client/blocks/
     * sequence or a wp-includes/blocks/ tail under its own folder —
     * is not provenance, and neither is a query string.
     */
    public static function hasBlockProvenance(?string $src): bool
    {
        if (null === $src || '' === trim($src)) {
            return false;
        }
        $segments = self::normalizedPathSegments($src);
        $roots = self::assetRoots();
        foreach ([
            [...$roots['includes'], 'blocks'],
            [...$roots['includes'], 'css', 'dist', 'block-library'],
            [...$roots['includes'], 'css', 'dist', 'block-editor'],
            [...$roots['plugins'], 'woocommerce', 'assets', 'client', 'blocks'],
        ] as $provenance) {
            if (self::segmentsStartWith($segments, $provenance)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Registered src of a handle in $wp_scripts/$wp_styles, or null
     * when unregistered/alias (S3-6 dep validation).
     */
    private static function registeredSrc(string $handle): ?string
    {
        foreach (['wp_scripts', 'wp_styles'] as $global) {
            $registry = $GLOBALS[$global] ?? null;
            if (is_object($registry) && isset($registry->registered[$handle])) {
                $src = $registry->registered[$handle]->src ?? null;
                return is_string($src) && '' !== $src ? $src : null;
            }
        }
        return null;
    }

    /**
     * Decide whether a registered front asset is a block asset to
     * remove. True only for: the explicit DEQUEUE lists, exact src
     * provenance (hasBlockProvenance), or a block-registry handle
     * whose src is absent (alias handle) — a registry handle served
     * from a gateway/other plugin folder survives, because the
     * registry declaring a handle does not make another plugin's
     * file a block asset (S2-6). NEVER_DEQUEUE always wins.
     */
    public static function isBlockAsset(string $handle, ?string $src): bool
    {
        if (in_array($handle, self::NEVER_DEQUEUE, true)) {
            return false;
        }
        if (in_array($handle, self::DEQUEUE_STYLES, true)
            || in_array($handle, self::DEQUEUE_SCRIPTS, true)) {
            return true;
        }
        if (self::hasBlockProvenance($src)) {
            return true;
        }
        return (null === $src || '' === trim($src))
            && in_array($handle, self::registryBlockHandles(), true);
    }

    /**
     * Strip WooCommerce block prefetch/prerender resource hints
     * (wc-blocks-data/registry/middleware/shared-* asset URLs Woo adds
     * when a cart/checkout page contains a block). Non-block hints
     * pass through untouched.
     *
     * @param array<int,mixed> $urls
     * @return array<int,mixed>
     */
    public static function strip_block_resource_hints(array $urls, string $relation_type): array
    {
        if (!in_array($relation_type, ['prefetch', 'prerender', 'preload', 'modulepreload'], true)) {
            return $urls;
        }
        $kept = [];
        foreach ($urls as $url) {
            $href = is_array($url) ? (string) ($url['href'] ?? '') : (string) $url;
            // Exact provenance on the normalised path (S2-6/S3-6):
            // Woo expands block hints to dependency URLs across its
            // own assets/client tree and wp-includes/js/dist, so those
            // anchored trees (under the real includes/plugins roots)
            // strip. A gateway hint — even named wc-blocks-*.js under
            // its own folder, nesting a block sequence, or carrying a
            // block path in its query — survives.
            $segments = self::normalizedPathSegments($href);
            $roots = self::assetRoots();
            $isBlockHint = self::hasBlockProvenance($href)
                || self::segmentsStartWith($segments,
                    [...$roots['plugins'], 'woocommerce', 'assets', 'client'])
                || self::segmentsStartWith($segments,
                    [...$roots['includes'], 'js', 'dist']);
            if (!$isBlockHint) {
                $kept[] = $url;
            }
        }
        return $kept;
    }

    /**
     * Deregister (not dequeue-only) every explicit/registry/provenance
     * block style, including per-block handles, so a dependency queued
     * later cannot pull it back at print time (wp-woo #2).
     */
    public static function sweep_block_styles(): void
    {
        global $wp_styles;
        foreach (self::DEQUEUE_STYLES as $handle) {
            wp_dequeue_style($handle);
            wp_deregister_style($handle);
        }
        if (!$wp_styles instanceof \WP_Styles) {
            return;
        }
        foreach ((array) $wp_styles->registered as $handle => $dependency) {
            $src = isset($dependency->src) && is_string($dependency->src)
                ? $dependency->src
                : null;
            if (self::isBlockAsset((string) $handle, $src)) {
                wp_dequeue_style((string) $handle);
                wp_deregister_style((string) $handle);
            }
        }
    }

    /**
     * Same deregister sweep for scripts; runs before head scripts
     * print and again before footer scripts, because legacy block
     * content enqueues assets while rendering in the body. Protected
     * and gateway handles survive by construction (isBlockAsset()).
     */
    public static function sweep_block_assets(): void
    {
        global $wp_scripts;
        self::sweep_block_styles();
        foreach (self::DEQUEUE_SCRIPTS as $handle) {
            wp_dequeue_script($handle);
            wp_deregister_script($handle);
        }
        if (!$wp_scripts instanceof \WP_Scripts) {
            return;
        }
        foreach ((array) $wp_scripts->registered as $handle => $dependency) {
            $src = isset($dependency->src) && is_string($dependency->src)
                ? $dependency->src
                : null;
            if (self::isBlockAsset((string) $handle, $src)) {
                wp_dequeue_script((string) $handle);
                wp_deregister_script((string) $handle);
            }
        }
    }

    /** Route CSS gzip cap; unknown routes get the tightest cap. */
    public static function stylesheetBudgetForRoute(string $route): int
    {
        return self::ROUTE_CSS_BUDGET[$route] ?? min(self::ROUTE_CSS_BUDGET);
    }

    /** Route JS gzip cap; unknown routes get the tightest cap. */
    public static function scriptBudgetForRoute(string $route): int
    {
        return self::ROUTE_JS_BUDGET[$route] ?? min(self::ROUTE_JS_BUDGET);
    }

    /**
     * Gzip size of a theme asset (fix round 3, SEO-perf/architect
     * #5): bundle files read their recorded gzip from
     * bundle-manifest.json instead of re-gzipping 60KB+ on every
     * front request (measured 8-11ms CPU/request in audit r3). The
     * manifest value is trusted only while its recorded byte size
     * still matches the file on disk; on drift (dev rebuild without
     * manifest update) or for non-bundle files the size is computed
     * once per request and memoised by path+mtime.
     */
    public static function gzipBytes(string $path): ?int
    {
        static $memo = [];
        $mtime = @filemtime($path);
        $key = $path . '@' . (false === $mtime ? '?' : (string) $mtime);
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }
        $manifestGzip = self::manifestGzipBytes($path);
        if (null !== $manifestGzip) {
            return $memo[$key] = $manifestGzip;
        }
        $contents = @file_get_contents($path);
        if (false === $contents) {
            return $memo[$key] = null;
        }
        $gzipped = gzencode($contents, 9);
        return $memo[$key] = false === $gzipped ? null : strlen($gzipped);
    }

    /**
     * Recorded delivered gzip, verified against the file on disk:
     * CSS bundles from bundle-manifest.json; front JS graph files
     * from assets/js/js-manifest.json (ADR-032 — recorded gzip is
     * the packager-minified size, trusted only while source size +
     * sha256 match; in the release package the minified file itself
     * is gzipped by the caller fallback).
     */
    private static function manifestGzipBytes(string $path): ?int
    {
        $jsGzip = self::jsManifestGzipBytes($path);
        if (null !== $jsGzip) {
            return $jsGzip;
        }
        static $manifest = null;
        if (null === $manifest) {
            $manifest = [];
            $file = get_template_directory()
                . '/assets/css/bundles/bundle-manifest.json';
            $json = is_readable($file) ? @file_get_contents($file) : false;
            $decoded = is_string($json) ? json_decode($json, true) : null;
            if (is_array($decoded) && is_array($decoded['bundles'] ?? null)) {
                $manifest = $decoded['bundles'];
            }
        }
        $entry = $manifest[basename($path)] ?? null;
        if (!is_array($entry) || !is_int($entry['gzip'] ?? null)
            || !is_int($entry['bytes'] ?? null)) {
            return null;
        }
        // Only trust the manifest while it describes this exact file
        // (size and, when recorded, sha256 — a same-size rebuild must
        // not inherit a stale gzip number).
        if (@filesize($path) !== $entry['bytes']
            || false === strpos(str_replace('\\', '/', $path), '/assets/css/bundles/')) {
            return null;
        }
        if (is_string($entry['sha256'] ?? null)
            && @hash_file('sha256', $path) !== $entry['sha256']) {
            return null;
        }
        return $entry['gzip'];
    }

    /** Recorded delivered gzip for a front JS graph file (ADR-032). */
    private static function jsManifestGzipBytes(string $path): ?int
    {
        $normalised = str_replace('\\', '/', $path);
        $pos = strpos($normalised, '/assets/js/');
        if (false === $pos || !str_ends_with($normalised, '.js')) {
            return null;
        }
        static $manifest = null;
        if (null === $manifest) {
            $manifest = [];
            $file = get_template_directory() . '/assets/js/js-manifest.json';
            $json = is_readable($file) ? @file_get_contents($file) : false;
            $decoded = is_string($json) ? json_decode($json, true) : null;
            if (is_array($decoded) && is_array($decoded['files'] ?? null)) {
                $manifest = $decoded['files'];
            }
        }
        $relative = 'assets/js/' . substr($normalised, $pos + strlen('/assets/js/'));
        $entry = $manifest[$relative] ?? null;
        if (!is_array($entry) || !is_int($entry['gzip'] ?? null)
            || !is_int($entry['bytes'] ?? null)
            || @filesize($path) !== $entry['bytes']) {
            return null;
        }
        if (is_string($entry['sha256'] ?? null)
            && @hash_file('sha256', $path) !== $entry['sha256']) {
            return null;
        }
        return $entry['gzip'];
    }

    /**
     * Budget-drop observability (architect #5): a dropped or
     * over-cap asset is never silent. Fires
     * jaamstore_asset_budget_exceeded(route, path, gzip, cap, kind)
     * and records a transient the admin notice below surfaces, so a
     * filter that breaks the route budget is visible to the shop
     * admin instead of only to whoever reads the page source.
     */
    private static function reportBudgetExceeded(
        string $route,
        string $relative,
        int $gzipBytes,
        int $budgetCap,
        string $kind
    ): void {
        do_action(
            'jaamstore_asset_budget_exceeded',
            $route,
            $relative,
            $gzipBytes,
            $budgetCap,
            $kind
        );
        if (function_exists('set_transient') && function_exists('get_transient')) {
            $drops = get_transient('jaamstore_budget_drops');
            $drops = is_array($drops) ? $drops : [];
            $record = [
                'route' => $route, 'path' => $relative,
                'gzip' => $gzipBytes, 'cap' => $budgetCap, 'kind' => $kind,
            ];
            // Write only on change (fix round 4, architect #3): an
            // over-cap asset reports on every front request, and
            // rewriting the same transient each time was a database
            // write per page view for as long as the cause lasted.
            if (($drops[$kind . ':' . $route . ':' . $relative] ?? null) !== $record) {
                $drops[$kind . ':' . $route . ':' . $relative] = $record;
                set_transient(
                    'jaamstore_budget_drops',
                    $drops,
                    defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400
                );
            }
        }
    }

    /**
     * Stale-record cleanup (fix round 4 integration, architect #3
     * second half): once the same route/path/kind fits the budget
     * again, its recorded drop is removed instead of warning the
     * admin until the one-day transient expires. Write only when a
     * record actually disappears; an emptied record set deletes the
     * transient outright.
     */
    private static function clearBudgetRecord(
        string $route,
        string $relative,
        string $kind
    ): void {
        if (!function_exists('get_transient')
            || !function_exists('set_transient')) {
            return;
        }
        $drops = get_transient('jaamstore_budget_drops');
        $key = $kind . ':' . $route . ':' . $relative;
        if (!is_array($drops) || !isset($drops[$key])) {
            return;
        }
        unset($drops[$key]);
        if ([] === $drops && function_exists('delete_transient')) {
            delete_transient('jaamstore_budget_drops');
            return;
        }
        set_transient(
            'jaamstore_budget_drops',
            $drops,
            defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400
        );
    }

    /** Admin notice for recorded budget drops (see above). */
    public static function budget_admin_notice(): void
    {
        if (!function_exists('get_transient')
            || !(current_user_can('activate_plugins')
                || current_user_can('manage_woocommerce'))) {
            return;
        }
        $drops = get_transient('jaamstore_budget_drops');
        if (!is_array($drops) || [] === $drops) {
            return;
        }
        foreach ($drops as $drop) {
            if (!is_array($drop)) {
                continue;
            }
            printf(
                '<div class="notice notice-warning"><p>%s</p></div>',
                esc_html(sprintf(
                    /* translators: 1: asset path, 2: route, 3: gzip bytes, 4: cap bytes. */
                    __('دارایی «%1$s» در مسیر «%2$s» از سقف حجم عبور کرده است (%3$s از %4$s بایت فشرده) و برای حفظ سرعت فروشگاه بارگذاری نشد یا با هشدار تحویل شد. لطفاً با توسعه‌دهنده قالب هماهنگ کنید.', 'jaamstore'),
                    (string) ($drop['path'] ?? ''),
                    (string) ($drop['route'] ?? ''),
                    (string) ($drop['gzip'] ?? ''),
                    (string) ($drop['cap'] ?? '')
                ))
            );
        }
    }

    /**
     * Would these theme-relative stylesheets fit the route cap?
     * Pure budget decision behind front() (unit-testable).
     *
     * @param string[] $relativePaths
     */
    public static function stylesheetsWithinBudget(array $relativePaths, string $route): bool
    {
        $used = 0;
        foreach ($relativePaths as $relative) {
            $bytes = self::gzipBytes(get_template_directory() . '/' . $relative);
            if (null === $bytes) {
                return false;
            }
            $used += $bytes;
            if ($used > self::stylesheetBudgetForRoute($route)) {
                return false;
            }
        }
        return true;
    }

    public static function front(): void
    {
        self::sweep_block_assets();

        $dir = get_template_directory();
        $uri = get_template_directory_uri();

        /**
         * Front stylesheets relative to the theme root, in load order.
         * Step 2 (design system) owns assets/css/*; defaults below are
         * enqueued only when the file exists.
         *
         * @param string[] $styles
         */
        $route = self::detectRoute();
        $bundle = self::bundlePath($route);
        // Bundle-only (class docblock): a missing bundle enqueues no
        // theme CSS rather than over-cap per-module files.
        $context = self::detectContext($route);
        $defaults = is_readable($dir . '/' . $bundle)
            ? [$bundle, ...self::routeStyles($route, $context)] : [];
        if ([] === $defaults) {
            do_action('jaamstore_missing_css_bundle', $route, $bundle);
        }
        // Filter entries are validated (contained .css path, explicit
        // or path-derived collision-free handle, duplicate handles
        // dropped, route gzip budget enforced) so a filter cannot
        // break the route matrix, escape the theme root, or silently
        // exceed the route CSS cap (architect #3 + round 2 #2).
        $styles = apply_filters('jaamstore_front_stylesheets', $defaults);
        $previous = [];
        $seenHandles = [];
        $budgetUsed = 0;
        $budgetCap = self::stylesheetBudgetForRoute($route);
        foreach ((array) $styles as $entry) {
            $validated = self::validateAssetEntry($entry, 'css');
            if (null === $validated) {
                continue;
            }
            $relative = $validated['path'];
            $path = $dir . '/' . $relative;
            if (!is_readable($path)) {
                continue;
            }
            $handle = is_string($entry) && str_contains($relative, '/bundles/')
                ? 'jaamstore-bundle-' . sanitize_key($route)
                : $validated['handle'];
            if (isset($seenHandles[$handle])) {
                continue;
            }
            // Budget guard: gzip of each delivered file counts toward
            // the route cap (manifest-recorded for bundles, no
            // per-request re-gzip). A filter entry that would exceed
            // the cap is dropped AND reported (action + admin notice,
            // never silent). The default route bundle is the page's
            // only stylesheet: if it ever exceeds the cap it is still
            // delivered — a styled page over budget beats an unstyled
            // page — with the same report firing (SEO-perf r3).
            $gzipBytes = self::gzipBytes($path);
            if (null === $gzipBytes) {
                continue;
            }
            if ($budgetUsed + $gzipBytes > $budgetCap) {
                self::reportBudgetExceeded(
                    $route, $relative, $budgetUsed + $gzipBytes, $budgetCap, 'css'
                );
                if ($relative !== $bundle) {
                    continue;
                }
            }
            if ($budgetUsed + $gzipBytes <= $budgetCap) {
                self::clearBudgetRecord($route, $relative, 'css');
            }
            $budgetUsed += $gzipBytes;
            $seenHandles[$handle] = true;
            $deps = array_values(array_unique([...$previous, ...$validated['deps']]));
            wp_enqueue_style($handle, $uri . '/' . $relative, $deps, (string) filemtime($path));
            $previous = [$handle];
        }

        /**
         * Front scripts relative to the theme root. Step 3+ owns
         * assets/js/* entries; none is assumed to exist yet.
         *
         * @param string[] $scripts
         */
        // Phase-1 UI primitives (modal/toast/bars) are needed on every
        // front route; main.js is an ES module entry (imports ui/* and
        // timings.js), served with type="module" by module_tag() below
        // and defer strategy. Route entries (phases 4-6) append through
        // the same filter.
        $scripts = apply_filters('jaamstore_front_scripts',
            self::routeScripts($route, $context));
        $seenHandles = [];
        // Runtime JS budget guard, mirroring CSS (architect #5) on
        // the unified pool (fix round 4, architect #3): each entry
        // charges itself plus its static import graph; the default
        // entry is delivered with a report if it ever exceeds the
        // cap, filter entries over the cap drop with a report.
        // modulePreload() charges the same pool later in the
        // request, so entry + graph + preloads share one cap.
        foreach ((array) $scripts as $entry) {
            $validated = self::validateAssetEntry($entry, 'js');
            if (null === $validated || isset($seenHandles[$validated['handle']])) {
                continue;
            }
            $relative = $validated['path'];
            $path = $dir . '/' . $relative;
            if (!is_readable($path)) {
                continue;
            }
            if (!self::chargeJsGraph(
                $route, $relative, 'js', 'assets/js/main.js' === $relative
            )) {
                continue;
            }
            $seenHandles[$validated['handle']] = true;
            if ($validated['module']) {
                self::registerModuleHandle($validated['handle']);
            }
            wp_enqueue_script($validated['handle'], $uri . '/' . $relative,
                $validated['deps'],
                $validated['module'] ? self::ASSET_VERSION : (string) filemtime($path),
                ['in_footer' => true, 'strategy' => 'defer']);
        }
        // Auto chunks (Store/tray) charge the same pool (ADR-033).
        foreach (ClientConfig::autoChunks($route, $context) as $chunk) {
            self::chargeJsGraph($route, $chunk, 'js-auto', true);
        }
        // Injected config; main.js reads window.jaamConfig only.
        if (isset($seenHandles['jaamstore-main'])
            && function_exists('wp_add_inline_script')) {
            wp_add_inline_script('jaamstore-main',
                'window.jaamConfig = '
                . wp_json_encode(ClientConfig::clientConfig()) . ';',
                'before');
        }
    }

    /**
     * Reference favicon (yellow diamond, hash-identical copy of
     * refrence/src/app/icon.svg). A Site Icon set in the Customizer or
     * a panel choice (phase 2) wins; this is only the fallback.
     */
    public static function favicon(): void
    {
        if (has_site_icon()) {
            return;
        }
        $relative = apply_filters('jaamstore_favicon_path', 'assets/images/favicon.svg');
        $relative = is_string($relative)
            ? self::containedRelativePath($relative, 'svg')
            : null;
        if (null === $relative
            || !is_readable(get_template_directory() . '/' . $relative)) {
            return;
        }
        printf(
            '<link rel="icon" type="image/svg+xml" href="%s">' . "\n",
            esc_url(get_template_directory_uri() . '/' . $relative)
        );
    }
}
