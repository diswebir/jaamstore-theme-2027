<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Migration\CatalogCanonicalUrl;

/**
 * Facet landing identity + 301 (phase 5 doc 03 §2.3, governing
 * 00/03 §5 + 00/04 §8). A landing is (normalized facet definition
 * + base_path): definition keys are only brand / attr_storage /
 * attr_ram / attr_color / registered attr_{slug}, values always
 * string arrays in canonical order; a brand-only definition is
 * forbidden (that URL is the brand landing, never a facet 301).
 *
 * 301 rule: page-1 request whose normalized facet set EXACTLY
 * equals an ACTIVE landing definition AND whose request path
 * (trailing-slash normalized) EXACTLY equals that record's
 * base_path goes to /shop/landing/{slug}/. Same combo on another
 * base, near-miss combos, paginated combos and any extra facet
 * never 301 — they stay filter URLs (noindex). The landing path
 * itself is index,follow with canonical itself; presentation
 * params (orderby/per_page/view) canonicalise to the landing
 * base without a 301; an extra facet on the landing path is
 * noindex with canonical itself normalized.
 *
 * facet_definition_hash = sha256(canonical JSON . '|' .
 * base_path with trailing slash) — the separator is fixed here;
 * uniqueness of active landings rides active_facet_hash in the
 * governing schema (00/04 §8), this class adds no column.
 *
 * Wiring: CatalogWiring::register() calls register() beside
 * BrandLanding (priority 20 robots/canonical, after
 * CatalogCanonicalUrl). The archive template reads current()
 * when the jaam_landing query var is present.
 */
final class FacetLanding
{
    public const QUERY_VAR = 'jaam_landing';

    /** @var null|array<string,mixed> per-request landing record */
    private static ?array $current = null;
    private static bool $currentResolved = false;

    /**
     * Canonical facet definition from raw page params, or null
     * when the params cannot be a landing definition (no facet
     * key, brand-only, or a non-definition filter present:
     * s/price/in_stock/inquiry). Presentation params are ignored
     * (dropped before comparison, doc 03 §2.3).
     *
     * @param array<string, mixed> $params
     * @param list<string> $extraAttrSlugs
     * @return null|array<string, list<string>>
     */
    public static function definition(array $params, array $extraAttrSlugs = []): ?array
    {
        $normalized = CatalogCanonicalUrl::normalize($params, $extraAttrSlugs);
        unset($normalized['orderby'], $normalized['per_page'],
            $normalized['view']);
        foreach (['s', 'min_price', 'max_price', 'in_stock', 'inquiry']
                 as $forbidden) {
            if (isset($normalized[$forbidden])) {
                return null;
            }
        }
        if ([] === $normalized) {
            return null;
        }
        if (['brand'] === array_keys($normalized)) {
            return null; // brand-only = brand landing territory
        }
        $definition = [];
        foreach ($normalized as $key => $value) {
            $definition[$key] = explode(',', $value);
        }
        return $definition;
    }

    /**
     * Canonical JSON of a definition (keys in canonical order,
     * string arrays, storage/ram numeric-ascending).
     *
     * @param array<string, list<string>> $definition
     */
    public static function canonicalJson(array $definition): string
    {
        $ordered = [];
        foreach (self::orderedKeys(array_keys($definition)) as $key) {
            $values = array_values(array_unique(array_map(
                'strval', (array) $definition[$key])));
            if (in_array($key, ['attr_storage', 'attr_ram'], true)) {
                usort($values, static fn (string $a, string $b): int =>
                    (int) $a <=> (int) $b);
            } else {
                sort($values, SORT_STRING);
            }
            $ordered[$key] = $values;
        }
        return (string) json_encode($ordered,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, list<string>> $definition */
    public static function hash(array $definition, string $basePath): string
    {
        return hash('sha256', self::canonicalJson($definition) . '|'
            . CatalogCanonicalUrl::basePath($basePath));
    }

    /**
     * Pure 301 decision.
     *
     * @param array<string, mixed> $params raw page params
     * @param list<array<string, mixed>> $records active facet records
     *        (slug, base_path, facet_definition array|JSON string)
     * @param list<string> $extraAttrSlugs
     * @return null|array{slug:string,url:string} redirect target
     */
    public static function redirectTarget(
        array $params,
        string $requestPath,
        int $page,
        array $records,
        array $extraAttrSlugs = []
    ): ?array {
        if ($page > 1) {
            return null; // paginated combo never 301s
        }
        $definition = self::definition($params, $extraAttrSlugs);
        if (null === $definition) {
            return null;
        }
        $path = CatalogCanonicalUrl::basePath($requestPath);
        foreach ($records as $record) {
            if (empty($record['is_active'] ?? true)) {
                continue;
            }
            if (CatalogCanonicalUrl::basePath(
                    (string) ($record['base_path'] ?? '')) !== $path) {
                continue;
            }
            $recordDefinition = self::recordDefinition($record);
            if (null === $recordDefinition
                || self::canonicalJson($recordDefinition)
                    !== self::canonicalJson($definition)) {
                continue;
            }
            $slug = trim((string) ($record['slug'] ?? ''));
            if ('' === $slug) {
                continue;
            }
            return ['slug' => $slug,
                    'url' => '/shop/landing/' . $slug . '/'];
        }
        return null;
    }

    /**
     * Robots/canonical for the landing path itself.
     *
     * @param array<string, mixed> $record active landing record
     * @param array<string, mixed> $params raw params on landing URL
     * @param list<string> $extraAttrSlugs
     * @return array{index:bool,follow:bool,canonical:string}
     */
    public static function landingSeo(
        array $record,
        array $params,
        int $page = 1,
        array $extraAttrSlugs = []
    ): array {
        $slug = trim((string) ($record['slug'] ?? ''));
        $base = '/shop/landing/' . $slug . '/';
        $definition = self::recordDefinition($record) ?? [];
        $normalized = CatalogCanonicalUrl::normalize($params, $extraAttrSlugs);
        unset($normalized['orderby'], $normalized['per_page'],
            $normalized['view']);
        if ([] === $normalized) {
            $canonical = $base . ($page > 1 ? 'page/' . $page . '/' : '');
            return ['index' => true, 'follow' => true,
                    'canonical' => $canonical];
        }
        // Extra facet/search on the landing path: filter rules —
        // noindex, canonical itself normalized (definition facets
        // merged under the request's own values).
        $merged = [];
        foreach ($definition as $key => $values) {
            $merged[$key] = implode(',', $values);
        }
        foreach ($normalized as $key => $value) {
            $merged[$key] = $value;
        }
        return [
            'index' => false,
            'follow' => true,
            'canonical' => CatalogCanonicalUrl::canonicalTag(
                $base, $merged, $page, $extraAttrSlugs),
        ];
    }

    /**
     * Definition params as page-URL params (for the archive
     * query on the landing path).
     *
     * @param array<string, mixed> $record
     * @return array<string, string>
     */
    public static function definitionParams(array $record): array
    {
        $out = [];
        foreach (self::recordDefinition($record) ?? [] as $key => $values) {
            $out[$key] = implode(',', $values);
        }
        return $out;
    }

    /**
     * Category slug encoded by a category base_path
     * (/product-category/{slug}/), null for /shop/.
     */
    public static function baseCategorySlug(string $basePath): ?string
    {
        $path = CatalogCanonicalUrl::basePath($basePath);
        if (1 === preg_match('#/product-category/([^/]+)/$#', $path, $m)) {
            return urldecode($m[1]);
        }
        return null;
    }

    /** @param list<string> $keys @return list<string> canonical order */
    private static function orderedKeys(array $keys): array
    {
        $rank = static function (string $key): array {
            return match (true) {
                'brand' === $key => [0, ''],
                'attr_storage' === $key => [1, ''],
                'attr_ram' === $key => [2, ''],
                'attr_color' === $key => [3, ''],
                str_starts_with($key, 'attr_') => [4, $key],
                default => [5, $key],
            };
        };
        usort($keys, static fn (string $a, string $b): int =>
            $rank($a) <=> $rank($b));
        return $keys;
    }

    /**
     * @param array<string, mixed> $record
     * @return null|array<string, list<string>>
     */
    private static function recordDefinition(array $record): ?array
    {
        $raw = $record['facet_definition'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || [] === $raw) {
            return null;
        }
        $definition = [];
        foreach ($raw as $key => $values) {
            if (!is_string($key) || !is_array($values)) {
                return null;
            }
            $definition[$key] = array_values(array_map(
                static fn ($v): string => (string) $v, $values));
        }
        return $definition;
    }

    // ---------------------------------------------------------------
    // WordPress wiring
    // ---------------------------------------------------------------

    public static function register(): void
    {
        if (!function_exists('add_action') || !function_exists('add_filter')) {
            return;
        }
        add_action('init', [self::class, 'addRewrite']);
        add_filter('query_vars', static function (array $vars): array {
            $vars[] = self::QUERY_VAR;
            return $vars;
        });
        add_action('template_redirect', [self::class, 'maybeRedirect'], 1);
        add_action('template_redirect', [self::class, 'maybe404'], 2);
        add_filter('template_include', [self::class, 'templateInclude']);
        add_filter('wp_robots', [self::class, 'filterRobots'], 20);
        add_filter('get_canonical_url',
            [self::class, 'filterCanonicalUrl'], 20);
    }

    public static function addRewrite(): void
    {
        if (!function_exists('add_rewrite_rule')) {
            return;
        }
        add_rewrite_rule(
            '^shop/landing/([^/]+)/page/([0-9]+)/?$',
            'index.php?' . self::QUERY_VAR . '=$matches[1]&paged=$matches[2]',
            'top'
        );
        add_rewrite_rule(
            '^shop/landing/([^/]+)/?$',
            'index.php?' . self::QUERY_VAR . '=$matches[1]',
            'top'
        );
    }

    /** Combo URL exactly matching an active landing -> one 301. */
    public static function maybeRedirect(): void
    {
        if ('' !== self::requestedSlug()) {
            return;
        }
        $context = CatalogCanonicalUrl::currentContext();
        if (null === $context || $context['page'] > 1
            || 'taxonomy' === ($context['kind'] ?? '')) {
            return;
        }
        $path = (string) parse_url(
            (string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $target = self::redirectTarget(
            $context['params'], $path, $context['page'],
            self::activeRecords(),
            CatalogCanonicalUrl::extraAttrSlugs()
        );
        if (null === $target) {
            return;
        }
        $url = function_exists('home_url')
            ? home_url($target['url']) : $target['url'];
        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect($url, 301);
        } elseif (function_exists('wp_redirect')) {
            wp_redirect($url, 301); // phpcs:ignore -- fallback seam
        }
        exit;
    }

    /** Unknown/inactive landing slug = real 404. */
    public static function maybe404(): void
    {
        if ('' === self::requestedSlug() || null !== self::current()) {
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

    /** Landing renders through the shop archive template. */
    public static function templateInclude(mixed $template): mixed
    {
        if ('' === self::requestedSlug() || null === self::current()) {
            return $template;
        }
        $archive = function_exists('get_template_directory')
            ? get_template_directory() . '/woocommerce/archive-product.php'
            : '';
        return '' !== $archive && is_readable($archive)
            ? $archive : $template;
    }

    /**
     * Current landing record (active only), or null.
     *
     * @return null|array<string, mixed>
     */
    public static function current(): ?array
    {
        if (self::$currentResolved) {
            return self::$current;
        }
        self::$currentResolved = true;
        $slug = self::requestedSlug();
        if ('' === $slug) {
            return self::$current = null;
        }
        foreach (self::activeRecords() as $record) {
            if ((string) ($record['slug'] ?? '') === $slug) {
                return self::$current = $record;
            }
        }
        return self::$current = null;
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
        $record = self::current();
        if (null === $record) {
            return $robots;
        }
        $seo = self::landingSeo($record, self::rawParams(),
            self::currentPage(), CatalogCanonicalUrl::extraAttrSlugs());
        if ($seo['index']) {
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
        $record = self::current();
        if (null === $record) {
            return $url;
        }
        $seo = self::landingSeo($record, self::rawParams(),
            self::currentPage(), CatalogCanonicalUrl::extraAttrSlugs());
        return function_exists('home_url')
            ? home_url($seo['canonical']) : $seo['canonical'];
    }

    private static function requestedSlug(): string
    {
        if (!function_exists('get_query_var')) {
            return '';
        }
        $slug = get_query_var(self::QUERY_VAR);
        return is_string($slug) ? trim($slug) : '';
    }

    private static function currentPage(): int
    {
        return function_exists('get_query_var')
            ? max(1, (int) get_query_var('paged')) : 1;
    }

    /** @return array<string, mixed> */
    private static function rawParams(): array
    {
        $params = [];
        foreach ((array) ($_GET ?? []) as $key => $value) { // phpcs:ignore -- read-only, normalised downstream
            if (is_scalar($value)) {
                $params[(string) $key] = function_exists('wp_unslash')
                    ? wp_unslash((string) $value) : (string) $value;
            }
        }
        return $params;
    }

    /**
     * Active facet landing records (bounded: governing cap 20).
     *
     * @return list<array<string, mixed>>
     */
    private static function activeRecords(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $suppress = method_exists($wpdb, 'suppress_errors')
            ? $wpdb->suppress_errors(true) : null;
        $rows = $wpdb->get_results(
            "SELECT slug, title, body_html, base_path, facet_definition,"
            . " facet_definition_hash, is_active, updated_at"
            . " FROM `{$prefix}jaam_landings`"
            . " WHERE kind = 'facet' AND is_active = 1"
            . ' ORDER BY id ASC LIMIT 20',
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A'
        );
        if (null !== $suppress && method_exists($wpdb, 'suppress_errors')) {
            $wpdb->suppress_errors($suppress);
        }
        // Missing table (migration not run) = no landings, no 301.
        return is_array($rows) ? array_values($rows) : [];
    }
}
