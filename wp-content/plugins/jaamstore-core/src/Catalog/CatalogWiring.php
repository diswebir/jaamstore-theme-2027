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
    /**
     * In-request memo of the live term registries (fix round 2).
     *
     * @var null|array{0:array<string,list<string>>,1:array<string,string>,2:array<string,int>}
     */
    private static ?array $registriesMemo = null;
    private const REGISTRIES_CACHE_KEY = 'jaam_catalog_registries_v1';
    private const INIT_CHECK_OPTION = 'jaam_catalog_init_checked_at';
    private const INIT_CHECK_THROTTLE = 60;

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

    /**
     * Tab-5 panel config provider (100% dynamic, no hardcode).
     * Fix round 2: failures are NOT swallowed here — they
     * propagate to the caller that owns the log
     * (IndexService::config logs config_provider_failed via
     * its ring-buffer logger; DtoCatalogProvider and
     * endpoint() error_log it). Silently returning [] made
     * the index run with an empty mapping and no trace.
     */
    public static function configProvider(): callable
    {
        return static function (): array {
            $values = OptionsStore::make()->get();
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
        // Families derive from changedFields via the ONE
        // mapping (IndexChange::FIELD_FAMILIES, §3.4; the same
        // derivation behind $change->families:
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
        // Brand landing SEO decision (fix round 2, builder C):
        // wp_robots/canonical at priority 20, unknown-brand 404.
        BrandLanding::register();
        // Facet landing (phase 5 doc 03, builder C): combo-URL
        // 301 to /shop/landing/{slug}/, landing rewrite/404/SEO.
        FacetLanding::register();
        // Phase 5 integration (E): homepage rails / related rail
        // card DTOs and homepage brand facet DTOs. One card DTO
        // source (the governing provider, inquiry price already
        // null + guardPrice) and one brand facet source (typed
        // index aggregate) — theme templates never query either.
        if (function_exists('add_filter')) {
            // Degrade, never fatal the home/single page when the
            // catalog seam throws (phase5 fix1 #10).
            $cardsFilter = static function (mixed $cards, mixed $ids = []): array {
                try {
                    return self::cardsForIds(is_array($ids) ? $ids : []);
                } catch (\Throwable $e) {
                    error_log('[jaamstore] cards filter failed: '
                        . $e->getMessage());
                    return is_array($cards) ? $cards : [];
                }
            };
            add_filter('jaamstore_homepage_cards', $cardsFilter, 10, 2);
            add_filter('jaamstore_product_cards', $cardsFilter, 10, 2);
            add_filter('jaamstore_homepage_brands',
                static function (mixed $brands): array {
                    try {
                        return HomepageQueryService::wpBrandFacet();
                    } catch (\Throwable $e) {
                        error_log('[jaamstore] brands filter failed: '
                            . $e->getMessage());
                        return is_array($brands) ? $brands : [];
                    }
                }, 10, 1);
        }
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
        // Registry cache invalidation (fix round 2): term or
        // tab-5 mapping changes drop the cached live registries
        // so lazy resolution never serves a stale slug/value set.
        $invalidateRegistries = static function (): void {
            self::resetRegistryCache();
        };
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, $invalidateRegistries, 20, 0);
        }
        add_action('update_option',
            static function (mixed $option) use ($invalidateRegistries): void {
                if ('jaamstore_options' === $option) {
                    $invalidateRegistries();
                }
            }, 21, 1);
        add_action('add_option',
            static function (mixed $option, mixed $value) use ($bumpCount): void {
                $bumpCount($option, null, $value);
            }, 20, 2);
        add_action('rest_api_init', static function () use ($service): void {
            $extraAttrSlugs = [];
            $endpoint = self::endpoint($service, $extraAttrSlugs);
            RestBootstrap::registerCatalog($endpoint, $extraAttrSlugs);
        });
        // Schema drift + empty-index backfill trigger. Fix
        // round 2 (audit wp-woo 1): ensureIfNeeded() paid a
        // SHOW TABLES on EVERY init. Steady state (stamp ==
        // code version, health ok — both autoloaded option
        // reads, no query) now runs the full check at most
        // once per INIT_CHECK_THROTTLE window across requests;
        // any drift signal runs it immediately. A dropped
        // table under a healthy stamp is therefore healed
        // within the window, not on the very next request.
        add_action('init', static function () use ($service): void {
            if (function_exists('get_option')) {
                $steady = (int) get_option(
                        Registry::VERSION_OPTION, 0)
                    === Registry::version()
                    && 'ok' === (Registry::health()['status'] ?? 'ok');
                $last = (int) get_option(self::INIT_CHECK_OPTION, 0);
                if ($steady && $last > 0
                    && time() - $last < self::INIT_CHECK_THROTTLE) {
                    return;
                }
                if (function_exists('update_option')) {
                    update_option(self::INIT_CHECK_OPTION, time(), true);
                }
            }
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

    /**
     * THE DTO provider factory (phase5 fix1 #10): REST, archive
     * and card rails all build the provider here, with identical
     * dependencies, so card DTO == REST DTO by construction.
     */
    public static function dtoProvider(
        IndexService $service, ?IndexWooSource &$source = null
    ): DtoCatalogProvider {
        $source = new IndexWooSource();
        return new DtoCatalogProvider(
            $source, $service->adapter(), self::configProvider(),
            self::brandCounter(), self::categoryResolver(),
            $service->selfHeal(),
            static fn (array $ids): array => $source->productsBatch($ids),
            self::brandCountsBatch(),
            self::categoryCountsBatch());
    }

    /** THE query-collection factory (same labels/cache/registry). */
    public static function queryCollection(array $labels): QueryCollection
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $cache = self::$cache ?? (is_object($wpdb)
            ? new CacheCatalog(new CacheWpStore($wpdb),
                new CacheSqlGenerations($wpdb)) : null);
        return new QueryCollection(
            new QuerySqlIndex($wpdb, true), $cache, $labels,
            static fn (): array => self::registries()[1]);
    }

    /** THE query-params factory (lazy live registries). */
    public static function queryParams(): QueryParams
    {
        return new QueryParams([], [], static function (): array {
            $registries = self::registries();
            return [$registries[0], $registries[2]];
        });
    }

    /**
     * ProductCardDTO arrays for explicit ids, input order kept,
     * missing/invalid dropped (no backfill). Same provider +
     * price guard as the archive/REST path, so an inquiry
     * product can never leak a stored price into a rail.
     *
     * @param list<mixed> $ids
     * @return list<array<string,mixed>>
     */
    public static function cardsForIds(array $ids): array
    {
        $ids = array_slice(array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0))), 0, 24);
        $service = self::service();
        if ([] === $ids || null === $service) {
            return [];
        }
        $dtos = self::dtoProvider($service);
        $cards = $dtos->cards($ids);
        $out = [];
        foreach ($ids as $id) {
            if (isset($cards[$id])) {
                $out[] = RestCatalogEndpoint::guardPrice($cards[$id]);
            }
        }
        return $out;
    }

    /**
     * Catalog REST endpoint with live registries injected.
     *
     * @param list<string>|null $extraAttrSlugs out: registered
     *        tab-5 slugs, for dynamic attr_{slug} route args
     */
    public static function endpoint(
        IndexService $service,
        ?array &$extraAttrSlugs = null
    ): RestCatalogEndpoint {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $config = self::configProvider();
        try {
            $configValues = $config();
        } catch (\Throwable $e) {
            // Real log, never silent (fix round 2); the empty
            // registry is only the degrade value.
            error_log('[jaamstore] catalog config_provider_failed: '
                . $e->getMessage());
            $configValues = [];
        }
        // Fix round 2 (audit wp-woo 1): route-arg slugs/labels
        // come from tab-5 config only (no get_terms); the live
        // term values + category slug map resolve lazily on
        // first catalog-parameter need, through the cached
        // registries() — endpoint construction on rest_api_init
        // for unrelated routes (Store API, wc/v3) pays no
        // get_terms at all.
        [, $labels] = self::extraAttrSlugsAndLabels($configValues);
        $extraAttrSlugs = array_keys($labels);
        $query = self::queryCollection($labels);
        $source = null;
        $dtos = self::dtoProvider($service, $source);
        $trusted = defined('JAAMSTORE_TRUSTED_PROXIES')
            && is_array(JAAMSTORE_TRUSTED_PROXIES)
            ? array_values(array_filter(
                JAAMSTORE_TRUSTED_PROXIES, 'is_string')) : [];
        $schema = function_exists('get_option')
            ? (int) get_option(Registry::VERSION_OPTION, Registry::version())
            : Registry::version();
        return new RestCatalogEndpoint(
            self::queryParams(),
            $query, $dtos,
            new RateLimit(new RateLimitSqlStore($wpdb), $trusted),
            max(1, $schema),
            // Registry degrade/health wired to the endpoint
            // (fix round 1): a failed/mismatched migration
            // answers the degrade contract, never stale data
            // presented as healthy. Health detail stays
            // server-side (admin notice), not in the response.
            static fn (): array => Registry::health(),
            // T31 missing-row self-heal in the result path
            // (fix round 2, builder C; wired at integration):
            // one bounded candidate query + batch load, matched
            // products visible in this response, single index
            // scheduled, seller warning recorded.
            is_object($wpdb) ? new MissingRowSelfHeal(
                MissingRowSelfHeal::wpdbCandidates($wpdb),
                static fn (array $ids): array =>
                    $source->productsBatch($ids),
                new IndexBuilder(
                    $service->adapter(), Normalizer::tokens(...)),
                $config,
                static fn (int $id): bool =>
                    $service->scheduleSingle($id)) : null);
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
        [, $labels] = self::extraAttrSlugsAndLabels($config);
        $attrs = [];
        foreach (array_keys($labels) as $slug) {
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

    /**
     * Tab-5 extra-attribute slugs + labels from config ONLY
     * (fix round 2): no get_terms, safe at rest_api_init for
     * dynamic route args.
     *
     * @param array<string,mixed> $config
     * @return array{0:list<string>,1:array<string,string>}
     */
    public static function extraAttrSlugsAndLabels(array $config): array
    {
        $labels = [];
        foreach ((array) ($config['filter_attributes'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slug = trim((string) ($row['slug'] ?? ''));
            if ('' === $slug || isset($labels[$slug])) {
                continue;
            }
            $labels[$slug] = trim((string) ($row['label'] ?? '')) ?: $slug;
        }
        return [array_keys($labels), $labels];
    }

    /**
     * Live term registries, cached (fix round 2, audit wp-woo
     * 1): in-request memo + object cache (5 min, group
     * jaamstore-catalog) with invalidation on term/mapping
     * change (register()). Without a persistent object cache
     * wp_cache is per-request, which still removes the
     * get_terms-per-rest_api_init cost for unrelated routes
     * because resolution is lazy. Config is read through the
     * same provider the endpoint uses.
     *
     * @return array{0:array<string,list<string>>,1:array<string,string>,2:array<string,int>}
     *         [extra attr values, extra attr labels, category slugs]
     */
    public static function registries(): array
    {
        if (null !== self::$registriesMemo) {
            return self::$registriesMemo;
        }
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get(
                self::REGISTRIES_CACHE_KEY, 'jaamstore-catalog');
            if (is_array($cached) && isset($cached[0], $cached[1], $cached[2])) {
                return self::$registriesMemo = $cached;
            }
        }
        $config = self::configProvider();
        try {
            $configValues = $config();
        } catch (\Throwable $e) {
            error_log('[jaamstore] catalog config_provider_failed: '
                . $e->getMessage());
            $configValues = [];
        }
        [$extraAttrs, $labels] = self::extraAttrRegistry($configValues);
        $registries = [$extraAttrs, $labels, self::categorySlugs()];
        if (function_exists('wp_cache_set')) {
            wp_cache_set(self::REGISTRIES_CACHE_KEY, $registries,
                'jaamstore-catalog', 300);
        }
        return self::$registriesMemo = $registries;
    }

    /** Drop memoized/cached registries (term/mapping change). */
    public static function resetRegistryCache(): void
    {
        self::$registriesMemo = null;
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(
                self::REGISTRIES_CACHE_KEY, 'jaamstore-catalog');
        }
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
                "SELECT c.brand_key, COUNT(*) AS cnt"
                . " FROM `{$prefix}jaam_catalog_index` c"
                . " JOIN `{$wpdb->posts}` p ON p.ID = c.product_id"
                . " AND p.post_type = 'product'"
                . " AND p.post_status = 'publish'"
                . " WHERE c.brand_key IN ({$ph})"
                . " AND c.visibility IN ('visible','catalog')"
                . ' GROUP BY c.brand_key',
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
                "SELECT COUNT(*) FROM `{$prefix}jaam_catalog_index` c"
                . " JOIN `{$wpdb->posts}` p ON p.ID = c.product_id"
                . " AND p.post_type = 'product'"
                . " AND p.post_status = 'publish'"
                . " WHERE c.brand_key = %s"
                . " AND c.visibility IN ('visible','catalog')",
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
