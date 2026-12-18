<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

use JaamStoreCore\Api\RestBootstrap;
use JaamStoreCore\Migration\Registry;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Security\StoreApiPriceGuard;

/**
 * Phase-3 integration wiring (builder E): the single place the
 * A/B/C seams meet. IndexService gets builder B's governing
 * Normalizer::tokens as its tokenizer (index tokens and query
 * tokens are the same canonical pipeline, Normalizer::VERSION
 * tracks IndexSchema::INDEX_VERSION); a real index write bumps
 * the scoped cache generations (dedupe writes bump nothing —
 * IndexWriter only calls onChange after a write/delete); the
 * catalog REST route registers on rest_api_init with the DTO
 * provider, rate limiter and schema version; the price-leak
 * guard registers beside them. Called post-guard from the plugin
 * bootstrap only — degrade/multisite/version guards untouched.
 * Everything is dynamic: tab-5 mapping from the panel options,
 * extra attributes and categories from live WooCommerce terms,
 * brand counts from the index, trusted proxies only from an
 * explicit wp-config constant (never from request headers).
 */
final class CatalogWiring
{
    private static ?IndexService $service = null;
    private static ?CacheCatalog $cache = null;

    /** The wired index service (tools tab / activation), if any. */
    public static function service(): ?IndexService
    {
        return self::$service;
    }

    /** The wired catalog cache (clear_cache tool), if any. */
    public static function cache(): ?CacheCatalog
    {
        if (null === self::$cache && is_object($GLOBALS['wpdb'] ?? null)) {
            self::makeService();
        }
        return self::$cache;
    }

    /** Tab-5 panel config provider (100% dynamic, no hardcode). */
    public static function configProvider(): callable
    {
        return static function (): array {
            try {
                $values = OptionsStore::make()->get();
            } catch (\Throwable) {
                return [];
            }
            $config = [];
            foreach (['attr_brand', 'attr_storage', 'attr_ram', 'attr_color',
                      'filter_attributes', 'spec_groups'] as $key) {
                if (array_key_exists($key, $values)) {
                    $config[$key] = $values[$key];
                }
            }
            return $config;
        };
    }

    /**
     * Build (once) the index service + cache pair. Activation and
     * the post-guard bootstrap share this construction so the
     * tokenizer/cache seams can never drift between them.
     */
    public static function makeService(): IndexService
    {
        if (null !== self::$service) {
            return self::$service;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $cache = is_object($wpdb)
            ? new CacheCatalog(new CacheWpStore($wpdb),
                new CacheSqlGenerations($wpdb))
            : null;
        self::$cache = $cache;
        // Fix round 1 integration: typed IndexChange signal.
        // Families are derived in CacheCatalog from changedFields
        // (builder B §3.4 mapping governs, NOT $change->families:
        // price-only bumps [price] only, sales/rating bump the
        // price/ordering family); scopes are old ∪ new brand /
        // category, so a move/delete/hidden invalidates the OLD
        // scope too. Dedupe writes send no signal at all.
        $onChange = null === $cache ? null
            : static function (IndexChange $change) use ($cache): void {
                $cache->onChangeSignal($change);
            };
        self::$service = IndexService::make(
            self::configProvider(),
            Normalizer::tokens(...),
            null,
            $onChange
        );
        return self::$service;
    }

    /** Post-guard registration: hooks, REST route, price guard. */
    public static function register(): void
    {
        $service = self::makeService();
        $service->register();
        StoreApiPriceGuard::register();
        // Daily cache cleanup (fix round 1, builder B): expired
        // transient-ledger/lock/degrade/rate rows. register() +
        // scheduleDaily() are idempotent; unschedule() runs on
        // deactivation (plugin bootstrap).
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (is_object($wpdb)) {
            (new CacheCleanup($wpdb))->register();
            CacheCleanup::scheduleDaily();
        }
        if (!function_exists('add_action')) {
            return;
        }
        // Tab-5 mapping change: count family bumps on EVERY
        // scope (facet counts change everywhere), beside the
        // full backfill IndexHooks restarts (fix round 1).
        $bumpCount = static function (mixed $option, mixed $old, mixed $new): void {
            if ('jaamstore_options' !== $option || null === self::$cache) {
                return;
            }
            if (is_array($old) && is_array($new)) {
                foreach (['attr_brand', 'attr_storage', 'attr_ram',
                          'attr_color', 'filter_attributes',
                          'spec_groups'] as $key) {
                    if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                        self::$cache->bumpFamilyAllScopes('count');
                        return;
                    }
                }
                return;
            }
            self::$cache->bumpFamilyAllScopes('count');
        };
        add_action('update_option', $bumpCount, 20, 3);
        add_action('add_option',
            static function (mixed $option, mixed $value) use ($bumpCount): void {
                $bumpCount($option, null, $value);
            }, 20, 2);
        add_action('rest_api_init', static function () use ($service): void {
            RestBootstrap::registerCatalog(self::endpoint($service));
        });
        // Schema drift + empty-index backfill trigger, cheap in
        // steady state: one option read each; DDL/backfill only
        // when something actually drifted (activation does both
        // unconditionally).
        add_action('init', static function () use ($service): void {
            if (Registry::ensureIfNeeded()) {
                BackfillScheduler::scheduleDailyReconcile();
                $service->maybeStartBackfill(true);
                return;
            }
            $state = function_exists('get_option')
                ? get_option(BackfillWpState::OPTION, []) : [];
            $version = is_array($state)
                ? (int) ($state['index_version'] ?? 0) : 0;
            if (0 === $version || $version !== IndexSchema::INDEX_VERSION) {
                $service->maybeStartBackfill();
            }
        }, 1);
    }

    /** Catalog REST endpoint with live registries injected. */
    public static function endpoint(IndexService $service): RestCatalogEndpoint
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $config = self::configProvider();
        [$extraAttrs, $labels] = self::extraAttrRegistry($config());
        $cache = self::$cache ?? (is_object($wpdb)
            ? new CacheCatalog(new CacheWpStore($wpdb),
                new CacheSqlGenerations($wpdb)) : null);
        $query = new QueryCollection(
            new QuerySqlIndex($wpdb), $cache, $labels);
        $source = new IndexWooSource();
        $dtos = new DtoCatalogProvider(
            $source, $service->adapter(), $config,
            self::brandCounter(), self::categoryResolver(),
            $service->selfHeal(),
            // Fix round 1 batch DTO supply (no N+1 in production):
            // one primed light-card batch load, one aggregate
            // brand-count query, one aggregate category-count
            // query per page (builder B contract).
            static fn (array $ids): array => $source->productsBatch($ids),
            self::brandCountsBatch(),
            self::categoryCountsBatch());
        $trusted = defined('JAAMSTORE_TRUSTED_PROXIES')
            && is_array(JAAMSTORE_TRUSTED_PROXIES)
            ? array_values(array_filter(
                JAAMSTORE_TRUSTED_PROXIES, 'is_string')) : [];
        $schema = function_exists('get_option')
            ? (int) get_option(Registry::VERSION_OPTION, Registry::version())
            : Registry::version();
        return new RestCatalogEndpoint(
            new QueryParams($extraAttrs, self::categorySlugs()),
            $query, $dtos,
            new RateLimit(new RateLimitSqlStore($wpdb), $trusted),
            max(1, $schema),
            // Registry degrade/health wired to the endpoint
            // (fix round 1): a failed/mismatched migration
            // answers the degrade contract, never stale data
            // presented as healthy. Health detail stays
            // server-side (admin notice), not in the response.
            static fn (): array => Registry::health());
    }

    /**
     * Cache scopes for one product from its index rows.
     *
     * @return list<string>
     */
    public static function scopesFor(int $productId): array
    {
        $scopes = ['all'];
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')
            || !method_exists($wpdb, 'prepare')) {
            return $scopes;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $brand = $wpdb->get_var($wpdb->prepare(
            "SELECT brand_key FROM `{$prefix}jaam_catalog_index`"
            . ' WHERE product_id = %d', $productId));
        if (is_string($brand) && '' !== $brand) {
            $scopes[] = 'brand:' . $brand;
        }
        if (method_exists($wpdb, 'get_col')) {
            $categories = $wpdb->get_col($wpdb->prepare(
                "SELECT facet_value FROM `{$prefix}jaam_catalog_facets`"
                . " WHERE product_id = %d AND facet_key = 'category'",
                $productId));
            foreach ((array) $categories as $termId) {
                if ((int) $termId > 0) {
                    $scopes[] = 'category:' . (int) $termId;
                }
            }
        }
        return array_values(array_unique($scopes));
    }

    /**
     * Registered extra attributes (tab 5) => live term values.
     *
     * @param array<string,mixed> $config
     * @return array{0:array<string,list<string>>,1:array<string,string>}
     */
    public static function extraAttrRegistry(array $config): array
    {
        $attrs = [];
        $labels = [];
        foreach ((array) ($config['filter_attributes'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slug = trim((string) ($row['slug'] ?? ''));
            if ('' === $slug || isset($attrs[$slug])) {
                continue;
            }
            $labels[$slug] = trim((string) ($row['label'] ?? '')) ?: $slug;
            $values = [];
            if (function_exists('get_terms')) {
                $terms = get_terms([
                    'taxonomy' => 'pa_' . $slug,
                    'hide_empty' => false, 'fields' => 'slugs',
                ]);
                if (is_array($terms)) {
                    $values = array_values(array_filter(
                        array_map('strval', $terms)));
                }
            }
            $attrs[$slug] = $values;
        }
        return [$attrs, $labels];
    }

    /** @return array<string,int> product_cat slug => term id (live) */
    public static function categorySlugs(): array
    {
        $out = [];
        if (function_exists('get_terms')) {
            $terms = get_terms([
                'taxonomy' => 'product_cat',
                'hide_empty' => false, 'fields' => 'id=>slug',
            ]);
            if (is_array($terms)) {
                foreach ($terms as $id => $slug) {
                    $out[(string) $slug] = (int) $id;
                }
            }
        }
        return $out;
    }

    /**
     * Aggregate brand counts for a page: ONE GROUP BY query for
     * every distinct brand (fix round 1; replaces per-card COUNT).
     *
     * @return callable(list<string>): array<string, int>
     */
    private static function brandCountsBatch(): callable
    {
        return static function (array $brandKeys): array {
            $wpdb = $GLOBALS['wpdb'] ?? null;
            if ([] === $brandKeys || !is_object($wpdb)
                || !method_exists($wpdb, 'get_results')
                || !method_exists($wpdb, 'prepare')) {
                return [];
            }
            $prefix = (string) ($wpdb->prefix ?? 'wp_');
            $ph = implode(',', array_fill(0, count($brandKeys), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT brand_key, COUNT(*) AS cnt"
                . " FROM `{$prefix}jaam_catalog_index`"
                . " WHERE brand_key IN ({$ph})"
                . " AND visibility IN ('visible','catalog')"
                . ' GROUP BY brand_key',
                ...array_values($brandKeys)
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
            $out = [];
            foreach ($rows as $row) {
                $out[(string) $row['brand_key']] = (int) $row['cnt'];
            }
            return $out;
        };
    }

    /**
     * Aggregate category counts for suggestions: ONE facet
     * aggregate for every matched category (fix round 1).
     *
     * @return callable(list<int>): array<int, int>
     */
    private static function categoryCountsBatch(): callable
    {
        return static function (array $termIds): array {
            $wpdb = $GLOBALS['wpdb'] ?? null;
            $termIds = array_values(array_filter(
                array_map('intval', $termIds),
                static fn (int $id): bool => $id > 0));
            if ([] === $termIds || !is_object($wpdb)
                || !method_exists($wpdb, 'get_results')
                || !method_exists($wpdb, 'prepare')) {
                return [];
            }
            $prefix = (string) ($wpdb->prefix ?? 'wp_');
            $ph = implode(',', array_fill(0, count($termIds), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT f.facet_value, COUNT(DISTINCT f.product_id) AS cnt"
                . " FROM `{$prefix}jaam_catalog_facets` f"
                . " JOIN `{$prefix}jaam_catalog_index` c"
                . ' ON c.product_id = f.product_id'
                . " WHERE f.facet_key = 'category'"
                . " AND f.facet_value IN ({$ph})"
                . " AND c.visibility IN ('visible','catalog')"
                . ' GROUP BY f.facet_value',
                ...array_map('strval', $termIds)
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
            $out = [];
            foreach ($rows as $row) {
                $out[(int) $row['facet_value']] = (int) $row['cnt'];
            }
            return $out;
        };
    }

    /** BrandDTO.count: visible+catalog rows in the index. */
    private static function brandCounter(): callable
    {
        return static function (string $brandKey): int {
            $wpdb = $GLOBALS['wpdb'] ?? null;
            if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')
                || !method_exists($wpdb, 'prepare')) {
                return 0;
            }
            $prefix = (string) ($wpdb->prefix ?? 'wp_');
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM `{$prefix}jaam_catalog_index`"
                . " WHERE brand_key = %s"
                . " AND visibility IN ('visible','catalog')",
                $brandKey));
        };
    }

    /** CategoryDTO slug/url/name/image from the live term. */
    private static function categoryResolver(): callable
    {
        return static function (int $termId): ?array {
            if (!function_exists('get_term')) {
                return null;
            }
            $term = get_term($termId, 'product_cat');
            if (!is_object($term) || !isset($term->slug)) {
                return null;
            }
            $url = function_exists('get_term_link')
                ? get_term_link($term) : '';
            return [
                'slug' => (string) $term->slug,
                'url' => is_string($url) ? $url : '',
                'name' => (string) ($term->name ?? $term->slug),
                'image_key' => null,
            ];
        };
    }
}
