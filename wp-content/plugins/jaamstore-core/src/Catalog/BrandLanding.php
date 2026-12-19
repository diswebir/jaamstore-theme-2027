<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Migration\CatalogCanonicalUrl;

/**
 * Indexable brand landing (JS-P3-T06/T29; governing 00/03 §5 +
 * 00/04 §8, fix round 2 builder C). The only brand URL is
 * /shop/?brand={brand_key}; it is index,follow ONLY when all
 * three hold together:
 *   ① an ACTIVE jaam_landings record kind='brand',
 *      landing_key={brand_key},
 *   ② at least MIN_PURCHASABLE (4) purchasable visible+catalog
 *      products of that brand counted from INDEX rows (same
 *      basis as sitemap/ItemList/facet counts — a 4th product
 *      still missing its row keeps the landing noindex until
 *      its single index lands, then it qualifies by itself),
 *   ③ a real H1 (record title) and intro text (record body_html)
 *      from that record — term description / auto text from the
 *      brand label never substitutes.
 * Known-vs-unknown is judged on LIVE visible+catalog existence
 * (self-heal window: a just-published sole product must not 404
 * its brand): zero live products = real 404, also inside a
 * multi-brand URL (one unknown key 404s the whole URL, the key
 * is never silently dropped from canonical). A known brand
 * without a record / without text / under threshold = 200
 * noindex,follow, canonical itself normalised, out of sitemap.
 * Multi-brand, brand-in-category and brand+other-filters are
 * filters: 200 noindex,follow, canonical itself. Pagination of
 * an eligible landing stays index,follow (canonical itself,
 * sitemap page 1 only); sort/view/per_page canonicalise to the
 * landing base and never add noindex (CatalogCanonicalUrl
 * already drops them from canonical).
 *
 * Wiring (integrator, one line post-guard):
 *   BrandLanding::register();
 * register() hooks wp_robots/get_canonical_url at priority 20
 * (after CatalogCanonicalUrl, so an eligible landing is no
 * longer noindex just for carrying ?brand=) and template_redirect
 * for the unknown-brand 404. Phase-5 templates read the H1/intro
 * via BrandLanding::current() / filter jaam_brand_landing.
 */
final class BrandLanding
{
    /** Governing threshold: purchasable visible+catalog rows. */
    public const MIN_PURCHASABLE = 4;

    /** @var null|array<string,mixed> per-request decision cache */
    private static ?array $current = null;
    private static bool $currentResolved = false;

    /**
     * Pure decision (unit-testable, no WP).
     *
     * @param array{
     *   brand_keys:list<string>,
     *   known_counts:array<string,int>,
     *   purchasable_indexed:int,
     *   record:?array<string,mixed>,
     *   base_is_shop:bool,
     *   other_filters:bool,
     *   page?:int,
     *   canonical_params?:array<string,string>
     * } $input known_counts = LIVE visible+catalog per key;
     *        purchasable_indexed = INDEX-row count for the single
     *        key; other_filters = s/attr/price/in_stock/inquiry
     *        present (presentation params do not count)
     * @return array{status:int,index:bool,follow:bool,reason:string,
     *   brand_key:?string,h1:?string,body_html:?string,
     *   canonical_params:array<string,string>,sitemap:bool,
     *   lastmod:?int}
     */
    public static function decide(array $input): array
    {
        $keys = array_values(array_unique(array_filter(array_map(
            static fn ($k): string => trim((string) $k),
            (array) ($input['brand_keys'] ?? [])))));
        $canonical = (array) ($input['canonical_params'] ?? []);
        $base = [
            'status' => 200, 'index' => false, 'follow' => true,
            'reason' => 'filter', 'brand_key' => null,
            'h1' => null, 'body_html' => null,
            'canonical_params' => $canonical, 'sitemap' => false,
            'lastmod' => null,
        ];
        if ([] === $keys) {
            return $base;
        }
        $known = (array) ($input['known_counts'] ?? []);
        foreach ($keys as $key) {
            if ((int) ($known[$key] ?? 0) <= 0) {
                // Unknown brand = real 404 (00/03 §5), never an
                // empty 200; one unknown key in a multi-brand
                // URL 404s the whole URL.
                return [...$base, 'status' => 404,
                    'reason' => 'unknown_brand', 'brand_key' => $key];
            }
        }
        if (1 !== count($keys) || empty($input['base_is_shop'])
            || !empty($input['other_filters'])) {
            return [...$base, 'reason' => 1 !== count($keys)
                ? 'multi_brand_filter' : 'brand_filter'];
        }
        $key = $keys[0];
        $canonical = ['brand' => $key];
        $record = is_array($input['record'] ?? null)
            ? $input['record'] : null;
        $reason = null;
        if (null === $record
            || 'brand' !== (string) ($record['kind'] ?? '')
            || $key !== (string) ($record['landing_key'] ?? '')) {
            $reason = 'no_record';
        } elseif (empty($record['is_active'])) {
            $reason = 'inactive_record';
        } elseif ('' === trim((string) ($record['title'] ?? ''))
            || '' === trim(strip_tags(
                (string) ($record['body_html'] ?? '')))) {
            $reason = 'missing_content';
        } elseif ((int) ($input['purchasable_indexed'] ?? 0)
            < self::MIN_PURCHASABLE) {
            $reason = 'below_threshold';
        }
        if (null !== $reason) {
            // Known brand, not (yet) a landing: 200 noindex,
            // canonical itself, never in sitemap, no auto text.
            return [...$base, 'reason' => $reason, 'brand_key' => $key,
                'canonical_params' => $canonical];
        }
        $page = max(1, (int) ($input['page'] ?? 1));
        return [...$base,
            'index' => true, 'reason' => 'eligible',
            'brand_key' => $key,
            'h1' => trim((string) $record['title']),
            'body_html' => (string) $record['body_html'],
            'canonical_params' => $canonical,
            'sitemap' => 1 === $page,
            'lastmod' => self::timestamp($record['updated_at'] ?? null),
        ];
    }

    // ---------------------------------------------------------------
    // WordPress wiring
    // ---------------------------------------------------------------

    public static function register(): void
    {
        if (!function_exists('add_filter') || !function_exists('add_action')) {
            return;
        }
        // Priority 20: after CatalogCanonicalUrl (default 10), so
        // an eligible landing overrides the brand-filter noindex
        // and an unknown brand is not masked by it.
        add_filter('wp_robots', [self::class, 'filterRobots'], 20);
        add_filter('get_canonical_url',
            [self::class, 'filterCanonicalUrl'], 20);
        add_action('template_redirect',
            [self::class, 'maybe404'], 2);
        add_filter('jaam_brand_landing',
            static fn (): ?array => self::current());
    }

    /**
     * Current request decision, or null outside a brand URL on
     * shop/category. Phase-5 templates render h1/body_html from
     * an eligible decision; sitemap builders include the landing
     * only when decision['sitemap'] is true.
     *
     * @return null|array<string,mixed>
     */
    public static function current(): ?array
    {
        if (self::$currentResolved) {
            return self::$current;
        }
        self::$currentResolved = true;
        self::$current = self::resolveCurrent();
        return self::$current;
    }

    /** Test seam: forget the per-request cache. */
    public static function resetCurrent(): void
    {
        self::$current = null;
        self::$currentResolved = false;
    }

    /** @param array<string,bool> $robots @return array<string,bool> */
    public static function filterRobots(array $robots): array
    {
        $decision = self::current();
        if (null === $decision || 404 === $decision['status']) {
            return $robots;
        }
        if ($decision['index']) {
            $robots['index'] = true;
            unset($robots['noindex']);
        } else {
            $robots['noindex'] = true;
            unset($robots['index']);
        }
        $robots['follow'] = true;
        unset($robots['nofollow']);
        return $robots;
    }

    public static function filterCanonicalUrl(mixed $url): mixed
    {
        $decision = self::current();
        if (null === $decision || 404 === $decision['status']
            || 'eligible' !== $decision['reason']) {
            return $url;
        }
        // Eligible landing canonical is itself (page path kept,
        // presentation params dropped by canonicalTag).
        $context = CatalogCanonicalUrl::currentContext();
        if (null === $context) {
            return $url;
        }
        return CatalogCanonicalUrl::canonicalTag(
            $context['base'], $context['params'], $context['page'],
            CatalogCanonicalUrl::extraAttrSlugs());
    }

    /** Unknown brand key = real 404, not an empty archive. */
    public static function maybe404(): void
    {
        $decision = self::current();
        if (null === $decision || 404 !== $decision['status']) {
            return;
        }
        global $wp_query;
        if (is_object($wp_query) && method_exists($wp_query, 'set_404')) {
            $wp_query->set_404();
        }
        if (function_exists('status_header')) {
            status_header(404);
        }
        if (function_exists('nocache_headers')) {
            nocache_headers();
        }
    }

    /** @return null|array<string,mixed> */
    private static function resolveCurrent(): ?array
    {
        $context = CatalogCanonicalUrl::currentContext();
        if (null === $context
            || 'taxonomy' === ($context['kind'] ?? '')) {
            return null; // brand landing is a shop/category URL
        }
        $normalized = CatalogCanonicalUrl::normalize(
            $context['params'], CatalogCanonicalUrl::extraAttrSlugs());
        if (!isset($normalized['brand'])) {
            return null;
        }
        $keys = explode(',', $normalized['brand']);
        $otherFilters = [] !== array_diff(array_keys($normalized),
            ['brand', 'orderby', 'per_page', 'view']);
        $isCategory = function_exists('is_product_category')
            && is_product_category();
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $known = [];
        foreach ($keys as $key) {
            $known[$key] = self::knownCount($wpdb, $key);
        }
        return self::decide([
            'brand_keys' => $keys,
            'known_counts' => $known,
            'purchasable_indexed' => 1 === count($keys)
                ? self::purchasableIndexedCount($wpdb, $keys[0]) : 0,
            'record' => 1 === count($keys)
                ? self::record($wpdb, $keys[0]) : null,
            'base_is_shop' => !$isCategory,
            'other_filters' => $otherFilters,
            'page' => $context['page'],
            'canonical_params' => array_diff_key($normalized,
                array_flip(['s', 'orderby', 'per_page', 'view'])),
        ]);
    }

    /**
     * Live known count for one brand key: indexed visible+catalog
     * rows PLUS missing-row products recorded by
     * MissingRowSelfHeal for this brand (self-heal window), so a
     * brand whose only product is freshly published is known
     * (200) before its row lands. Integrator may override via
     * filter jaam_brand_known_count(int $count, string $key).
     */
    private static function knownCount(mixed $wpdb, string $key): int
    {
        $count = self::indexCount($wpdb, $key, false);
        if (function_exists('get_option')) {
            $missing = get_option(
                MissingRowSelfHeal::WARNING_OPTION, []);
            foreach ((array) (is_array($missing)
                ? ($missing['rows'] ?? []) : []) as $row) {
                if (is_array($row)
                    && $key === (string) ($row['brand_key'] ?? '')) {
                    $count++;
                }
            }
        }
        if (function_exists('apply_filters')) {
            $count = (int) apply_filters(
                'jaam_brand_known_count', $count, $key);
        }
        return max(0, $count);
    }

    private static function purchasableIndexedCount(
        mixed $wpdb,
        string $key
    ): int {
        return self::indexCount($wpdb, $key, true);
    }

    private static function indexCount(
        mixed $wpdb,
        string $key,
        bool $purchasableOnly
    ): int {
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')
            || !method_exists($wpdb, 'prepare')) {
            return 0;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$prefix}jaam_catalog_index`"
            . " WHERE brand_key = %s"
            . " AND visibility IN ('visible','catalog')"
            . ($purchasableOnly ? ' AND can_order = 1' : ''),
            $key));
    }

    /** @return null|array<string,mixed> jaam_landings brand record */
    private static function record(mixed $wpdb, string $key): ?array
    {
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_row')
            || !method_exists($wpdb, 'prepare')) {
            return null;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $suppress = method_exists($wpdb, 'suppress_errors')
            ? $wpdb->suppress_errors(true) : null;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT kind, landing_key, title, body_html, is_active,"
            . " updated_at FROM `{$prefix}jaam_landings`"
            . " WHERE kind = 'brand' AND landing_key = %s LIMIT 1",
            $key), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        if (null !== $suppress && method_exists($wpdb, 'suppress_errors')) {
            $wpdb->suppress_errors($suppress);
        }
        // Missing table (migration not run yet) = no record:
        // honest noindex, never a fatal or an invented landing.
        return is_array($row) ? $row : null;
    }

    private static function timestamp(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && '' !== trim($value)) {
            $ts = strtotime($value . ' UTC');
            return false === $ts ? null : $ts;
        }
        return null;
    }
}
