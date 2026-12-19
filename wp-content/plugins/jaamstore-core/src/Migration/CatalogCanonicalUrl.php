<?php
declare(strict_types=1);

namespace JaamStoreCore\Migration;

/**
 * Canonical catalog/search URL (JS-P3-T29; phase 3 step 2 §3.3/§3.8,
 * governing 00/03 §5). One builder for every generated catalog link
 * and for rel=canonical, so one filter can never mint two URLs:
 *
 * - parameter order is the governing fixed sequence only:
 *   s, brand, attr_storage, attr_ram, attr_color, attr_{slug}
 *   (registered tab-5 slugs, ascending), min_price, max_price,
 *   in_stock, inquiry, orderby, per_page, view;
 * - defaults never appear (orderby=popularity, per_page=24,
 *   view=grid, page 1); pagination is /page/{n}/ on the same path;
 * - multi values are sorted (brand/color/extra alphabetical,
 *   storage/ram numeric), deduplicated, lowercased after one
 *   urldecode; prices are canonical integers (no leading zeros);
 * - invalid or legacy parameter names (q in a page URL, storage,
 *   ram, color, min, max, available, sort, page, paged, price-asc,
 *   tracking, unregistered attr_{slug}) are dropped, never 400/500;
 * - inquiry=1 never combines with a price range (the range drops,
 *   mirroring the lenient page-URL parse); min>max drops both.
 *
 * rel=canonical subset (00/03 §5): a search URL canonicalises to
 * the same normalised catalog URL without `s` and is noindex,follow;
 * facet filters canonicalise to themselves normalised; presentation
 * parameters (orderby/per_page/view) canonicalise away to the base
 * facet URL. The phase-8 matrix may refine the subset; the order
 * above never changes.
 */
final class CatalogCanonicalUrl
{
    /** Fixed governing key sequence (extra attrs slot in marked). */
    public const ORDER = [
        's', 'brand', 'attr_storage', 'attr_ram', 'attr_color',
        'min_price', 'max_price', 'in_stock', 'inquiry',
        'orderby', 'per_page', 'view',
    ];

    private const ORDERBY = ['popularity', 'date', 'price', 'price-desc'];

    /**
     * Normalise raw page-URL parameters to canonical key => value.
     *
     * @param array<string,mixed> $params raw $_GET-shaped input
     * @param list<string> $extraAttrSlugs registered tab-5 slugs
     * @return array<string,string> canonical params in fixed order
     */
    public static function normalize(array $params, array $extraAttrSlugs = []): array
    {
        $extra = [];
        foreach ($extraAttrSlugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if (1 === preg_match('/^[a-z][a-z0-9_]{1,31}$/', $slug)
                && !in_array($slug, ['storage', 'ram', 'color'], true)) {
                $extra[$slug] = true;
            }
        }
        $extraSlugs = array_keys($extra);
        sort($extraSlugs, SORT_STRING);

        $out = [];
        if (isset($params['s']) && is_string($params['s'])) {
            $s = trim($params['s']);
            // Search under 2 visible chars is no search (§5.0 mirror).
            if (mb_strlen(preg_replace('/\s+/u', '', $s) ?? '') >= 2) {
                $out['s'] = mb_substr($s, 0, 64);
            }
        }
        $brand = self::slugList($params['brand'] ?? null);
        if ([] !== $brand) {
            $out['brand'] = implode(',', array_slice($brand, 0, 10));
        }
        foreach (['storage', 'ram'] as $key) {
            $values = self::intList($params['attr_' . $key] ?? null);
            if ([] !== $values) {
                $out['attr_' . $key] = implode(',', $values);
            }
        }
        $color = self::slugList($params['attr_color'] ?? null);
        if ([] !== $color) {
            $out['attr_color'] = implode(',', $color);
        }
        foreach ($extraSlugs as $slug) {
            $values = self::slugList($params['attr_' . $slug] ?? null);
            if ([] !== $values) {
                $out['attr_' . $slug] = implode(',', $values);
            }
        }
        $min = self::price($params['min_price'] ?? null);
        $max = self::price($params['max_price'] ?? null);
        if (null !== $min && null !== $max && $min > $max) {
            $min = $max = null;
        }
        $inquiry = '1' === (string) ($params['inquiry'] ?? '');
        if ($inquiry) {
            $min = $max = null;
        }
        if (null !== $min) {
            $out['min_price'] = (string) $min;
        }
        if (null !== $max) {
            $out['max_price'] = (string) $max;
        }
        if ('1' === (string) ($params['in_stock'] ?? '')) {
            $out['in_stock'] = '1';
        }
        if ($inquiry) {
            $out['inquiry'] = '1';
        }
        $orderby = is_string($params['orderby'] ?? null) ? $params['orderby'] : '';
        if (in_array($orderby, self::ORDERBY, true) && 'popularity' !== $orderby) {
            $out['orderby'] = $orderby;
        }
        if ('60' === (string) ($params['per_page'] ?? '')) {
            $out['per_page'] = '60';
        }
        if ('list' === (string) ($params['view'] ?? '')) {
            $out['view'] = 'list';
        }
        return $out;
    }

    /**
     * Build the canonical generated URL on a base path/URL.
     * Page 1 has no suffix; page n>1 is {base}page/{n}/.
     *
     * @param array<string,mixed> $params
     * @param list<string> $extraAttrSlugs
     */
    public static function build(string $base, array $params = [], int $page = 1, array $extraAttrSlugs = []): string
    {
        $path = self::basePath($base);
        if ($page > 1) {
            $path .= 'page/' . $page . '/';
        }
        $query = self::queryString(self::normalize($params, $extraAttrSlugs));
        return $path . ('' !== $query ? '?' . $query : '');
    }

    /**
     * rel=canonical URL for a catalog/search request (see class doc
     * for the subset rule). Search keeps its facet filters, drops s.
     *
     * @param array<string,mixed> $params
     * @param list<string> $extraAttrSlugs
     */
    public static function canonicalTag(string $base, array $params = [], int $page = 1, array $extraAttrSlugs = []): string
    {
        $normalized = self::normalize($params, $extraAttrSlugs);
        unset($normalized['s'], $normalized['orderby'],
            $normalized['per_page'], $normalized['view']);
        $path = self::basePath($base);
        if ($page > 1) {
            $path .= 'page/' . $page . '/';
        }
        $query = self::queryString($normalized);
        return $path . ('' !== $query ? '?' . $query : '');
    }

    /**
     * Robots decision for a catalog/search URL (matrix 08/01
     * §1.3 via phase-5 doc 03 §2.3): search and any facet filter
     * is noindex,follow; the plain base, its pagination and
     * presentation-only state (orderby/view/per_page alone) stay
     * index,follow with canonical to the base. Brand-landing
     * indexability needs the landing record + threshold (00/03
     * §5); BrandLanding overrides at priority 20, so a brand
     * filter alone is noindex here until eligible.
     *
     * @param array<string,mixed> $params
     * @param list<string> $extraAttrSlugs
     * @return array{index:bool,follow:bool}
     */
    public static function robots(array $params, array $extraAttrSlugs = []): array
    {
        $normalized = self::normalize($params, $extraAttrSlugs);
        unset($normalized['orderby'], $normalized['per_page'],
            $normalized['view']);
        return ['index' => [] === $normalized, 'follow' => true];
    }

    /**
     * Whitelisted query for alias redirects: only canonical catalog
     * parameters survive, normalised and in fixed order.
     *
     * @param array<string,mixed> $params
     * @param list<string> $extraAttrSlugs
     */
    public static function allowedQuery(array $params, array $extraAttrSlugs = []): string
    {
        return self::queryString(self::normalize($params, $extraAttrSlugs));
    }

    /** @param array<string,string> $normalized */
    public static function queryString(array $normalized): string
    {
        $pairs = [];
        foreach ($normalized as $key => $value) {
            // Commas stay literal (canonical multi-value separator);
            // everything else is RFC3986-encoded once.
            $pairs[] = $key . '=' . str_replace('%2C', ',', rawurlencode($value));
        }
        return implode('&', $pairs);
    }

    /** Base with exactly one trailing slash, query/fragment removed. */
    public static function basePath(string $base): string
    {
        $base = trim($base);
        $cut = strcspn($base, '?#');
        $base = substr($base, 0, $cut);
        if ('' === $base) {
            $base = '/';
        }
        // Strip an existing /page/{n}/ so callers may pass the
        // current paginated URL as the base.
        $base = (string) preg_replace('#/page/\d+/?$#', '/', $base);
        return rtrim($base, '/') . '/';
    }

    /** @return list<string> sorted unique slugs */
    private static function slugList(mixed $value): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        // Raw cap before explode/regex (fix round 2, audit R8):
        // only a bounded prefix is ever processed.
        $text = (string) $value;
        if (strlen($text) > 2048) {
            $text = substr($text, 0, 2048);
            $cut = strrpos($text, ',');
            $text = false === $cut ? $text : substr($text, 0, $cut);
        }
        $pieces = array_slice(explode(',', $text), 0, 64);
        $out = [];
        foreach ($pieces as $piece) {
            $piece = mb_strtolower(trim(urldecode($piece)));
            if ('' !== $piece
                && 1 === preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-_]*$/u', $piece)) {
                $out[$piece] = true;
            }
        }
        $out = array_keys($out);
        sort($out, SORT_STRING);
        return $out;
    }

    /** @return list<int> sorted unique positive integers */
    private static function intList(mixed $value): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }
        // Raw cap before explode/regex (fix round 2, audit R8):
        // only a bounded prefix is ever processed.
        $text = (string) $value;
        if (strlen($text) > 2048) {
            $text = substr($text, 0, 2048);
            $cut = strrpos($text, ',');
            $text = false === $cut ? $text : substr($text, 0, $cut);
        }
        $pieces = array_slice(explode(',', $text), 0, 64);
        $out = [];
        foreach ($pieces as $piece) {
            $piece = trim($piece);
            if (1 === preg_match('/^\d+$/', $piece) && (int) $piece > 0) {
                $out[(int) $piece] = true;
            }
        }
        $out = array_keys($out);
        sort($out, SORT_NUMERIC);
        return $out;
    }

    private static function price(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && 1 === preg_match('/^\d+$/', trim($value))) {
            return (int) trim($value);
        }
        return null;
    }

    // ---------------------------------------------------------------
    // WordPress wiring: rel=canonical + robots on shop/category.
    // ---------------------------------------------------------------

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('wp_head', [self::class, 'printCanonical'], 1);
        if (function_exists('add_filter')) {
            add_filter('wp_robots', [self::class, 'filterRobots']);
            add_filter('get_canonical_url', [self::class, 'filterCanonicalUrl']);
        }
    }

    /** Registered tab-5 extra-attribute slugs from panel options. */
    /** @return list<string> */
    public static function extraAttrSlugs(): array
    {
        $slugs = [];
        if (function_exists('get_option')) {
            $options = get_option('jaamstore_options', []);
            $rows = is_array($options) ? ($options['filter_attributes'] ?? []) : [];
            foreach ((array) $rows as $row) {
                if (is_array($row) && '' !== trim((string) ($row['slug'] ?? ''))) {
                    $slugs[] = trim((string) $row['slug']);
                }
            }
        }
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_canonical_extra_attrs', $slugs);
            if (is_array($filtered)) {
                $slugs = array_values(array_filter(array_map('strval', $filtered)));
            }
        }
        return $slugs;
    }

    /**
     * Current catalog context, or null outside a catalog archive.
     * Taxonomy archives (product_tag / product_brand / pa_*)
     * render the same archive template with a forced filter in
     * the path, so they sit in the same canonical/robots matrix
     * (fix round 2): plain term archive index,follow with the
     * term link as canonical; any extra facet/search parameter
     * is noindex,follow exactly like shop/category.
     *
     * @return array{base:string,params:array<string,mixed>,page:int}|null
     */
    public static function currentContext(): ?array
    {
        $isShop = function_exists('is_shop') && is_shop();
        $isCategory = function_exists('is_product_category') && is_product_category();
        $isTaxonomy = !$isCategory && function_exists('is_tax') && is_tax()
            && function_exists('get_queried_object')
            && is_object(get_queried_object())
            && isset(get_queried_object()->term_id);
        if (!$isShop && !$isCategory && !$isTaxonomy) {
            return null;
        }
        $base = '';
        if (($isCategory || $isTaxonomy)
            && function_exists('get_queried_object')
            && function_exists('get_term_link')) {
            $term = get_queried_object();
            $link = is_object($term) ? get_term_link($term) : '';
            $base = is_string($link) ? $link : '';
        }
        if ('' === $base && function_exists('wc_get_page_permalink')) {
            $base = (string) wc_get_page_permalink('shop');
        }
        if ('' === $base && function_exists('home_url')) {
            $base = (string) home_url('/shop/');
        }
        if ('' === $base) {
            return null;
        }
        $params = [];
        foreach ((array) ($_GET ?? []) as $key => $value) { // phpcs:ignore -- read-only canonical input, normalised below
            if (is_scalar($value)) {
                $params[(string) $key] = function_exists('wp_unslash')
                    ? wp_unslash((string) $value) : (string) $value;
            }
        }
        $page = function_exists('get_query_var')
            ? max(1, (int) get_query_var('paged')) : 1;
        return ['base' => $base, 'params' => $params, 'page' => $page,
            'kind' => $isTaxonomy ? 'taxonomy'
                : ($isCategory ? 'category' : 'shop')];
    }

    public static function printCanonical(): void
    {
        $context = self::currentContext();
        if (null === $context) {
            return;
        }
        // Ours replaces the core canonical on catalog archives:
        // exactly one rel=canonical, never two competing tags.
        if (function_exists('remove_action')) {
            remove_action('wp_head', 'rel_canonical');
        }
        $url = self::canonicalTag($context['base'], $context['params'],
            $context['page'], self::extraAttrSlugs());
        echo '<link rel="canonical" href="'
            . (function_exists('esc_url') ? esc_url($url) : htmlspecialchars($url, ENT_QUOTES, 'UTF-8'))
            . '">' . "\n";
    }

    /**
     * @param array<string,bool> $robots
     * @return array<string,bool>
     */
    public static function filterRobots(array $robots): array
    {
        $context = self::currentContext();
        if (null === $context) {
            return $robots;
        }
        $decision = self::robots($context['params'], self::extraAttrSlugs());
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
        $context = self::currentContext();
        if (null === $context) {
            return $url;
        }
        return self::canonicalTag($context['base'], $context['params'],
            $context['page'], self::extraAttrSlugs());
    }
}
