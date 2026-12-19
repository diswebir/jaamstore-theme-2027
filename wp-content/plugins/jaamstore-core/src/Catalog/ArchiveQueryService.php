<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/QueryParams.php';
require_once __DIR__ . '/QueryCollection.php';
require_once __DIR__ . '/RestCatalogEndpoint.php';

/**
 * Shop/category archive server query (phase 5 doc 03, JS-P5-T13..
 * T15). The archive renders from the SAME phase-3 catalog engine
 * the AJAX filter calls (GET /catalog?context=catalog): page URL
 * params go through QueryParams::parsePage (lenient, s -> q,
 * unregistered attr_{slug} dropped), results/facets/chips come
 * from QueryCollection (exclude-own facets, scoped-generation
 * cache — plan 03/02 §3.4, consumed, never redefined), cards are
 * the governing ProductCardDTO via the DTO provider. Server/AJAX
 * parity is therefore structural, not a second query to keep in
 * sync; no postmeta scan, no HTML-fragment endpoint, and the
 * server render does not consume the REST rate limit.
 *
 * live() wires the production objects from CatalogWiring's public
 * seams; the constructor stays injectable for unit tests.
 */
final class ArchiveQueryService
{
    public function __construct(
        private QueryParams $params,
        private QueryCollection $query,
        private RestDtoProvider $dtos,
    ) {
    }

    /**
     * Production wiring, or null when core catalog is not wired
     * (theme then falls back to the classic Woo loop shell).
     */
    public static function live(): ?self
    {
        $service = CatalogWiring::service();
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (null === $service || !is_object($wpdb)) {
            return null;
        }
        $config = CatalogWiring::configProvider();
        try {
            $configValues = $config();
        } catch (\Throwable $e) {
            error_log('[jaamstore] archive config_provider_failed: '
                . $e->getMessage());
            $configValues = [];
        }
        [, $labels] = CatalogWiring::extraAttrSlugsAndLabels($configValues);
        $query = new QueryCollection(
            new QuerySqlIndex($wpdb, true),
            CatalogWiring::cache(),
            $labels,
            static fn (): array => CatalogWiring::registries()[1]
        );
        $source = new IndexWooSource();
        $dtos = new DtoCatalogProvider(
            $source,
            $service->adapter(),
            $config,
            null,
            null,
            $service->selfHeal(),
            static fn (array $ids): array => $source->productsBatch($ids),
            self::brandCountsBatch()
        );
        return new self(
            new QueryParams([], [], static function (): array {
                $registries = CatalogWiring::registries();
                return [$registries[0], $registries[2]];
            }),
            $query,
            $dtos
        );
    }

    /**
     * One archive page: normalized query + DTO cards + facets +
     * chips + meta, exactly the catalog REST payload shape
     * (data.items/facets/chips/meta) plus the parsed query/view.
     *
     * @param array<string, mixed> $params raw page-URL params ($_GET shape)
     * @return array{query: array<string, mixed>, view: string,
     *               items: list<array<string, mixed>>,
     *               facets: list<array<string, mixed>>,
     *               chips: list<array<string, string>>,
     *               meta: array<string, mixed>}
     */
    public function archive(array $params, ?string $categorySlug = null, int $page = 1): array
    {
        // No-JS filter form submits checkbox groups as arrays
        // (brand[]=a&brand[]=b); the governing param shape is the
        // comma list, so flatten before the lenient parse.
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $params[$key] = implode(',', array_filter(
                    array_map(static fn ($v): string => is_scalar($v)
                        ? (string) $v : '', $value)));
            }
        }
        $params['page'] = (string) max(1, $page);
        $query = $this->params->parsePage($params, $categorySlug);
        $result = $this->query->catalog($query);
        $cards = $this->dtos->cards($result['ids']);
        $items = [];
        foreach ($result['ids'] as $id) {
            if (isset($cards[$id])) {
                $items[] = RestCatalogEndpoint::guardPrice($cards[$id]);
            }
        }
        return [
            'query' => $query,
            'view' => 'list' === ($query['view'] ?? 'grid') ? 'list' : 'grid',
            'items' => $items,
            'facets' => $result['facets'],
            'chips' => $result['chips'],
            'meta' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
                'context' => 'catalog',
                'sort' => $result['sort'],
            ],
        ];
    }

    /**
     * Visible+catalog product count per product_cat term id, ONE
     * aggregate over the typed index (search-only products never
     * count — doc 03 §2.1). Empty array without a DB.
     *
     * @return array<int, int>
     */
    public static function categoryCounts(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')) {
            return [];
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $rows = $wpdb->get_results(
            "SELECT f.facet_value, COUNT(DISTINCT f.product_id) AS cnt"
            . " FROM `{$prefix}jaam_catalog_facets` f"
            . " JOIN `{$prefix}jaam_catalog_index` c"
            . ' ON c.product_id = f.product_id'
            . " WHERE f.facet_key = 'category'"
            . " AND c.visibility IN ('visible','catalog')"
            . ' GROUP BY f.facet_value',
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A'
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['facet_value']] = (int) $row['cnt'];
        }
        return $out;
    }

    /**
     * Price-filter ceiling: dearest price_min in the current
     * scope (category subtree facet rows already include
     * descendants), visible+catalog only. Null = no priced
     * product in scope (price group then renders without a cap).
     */
    public static function priceCeiling(?int $categoryId = null): ?int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return null;
        }
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        if (null !== $categoryId && $categoryId > 0
            && method_exists($wpdb, 'prepare')) {
            $value = $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(c.price_min) FROM `{$prefix}jaam_catalog_index` c"
                . " JOIN `{$prefix}jaam_catalog_facets` f"
                . ' ON f.product_id = c.product_id'
                . " WHERE f.facet_key = 'category' AND f.facet_value = %s"
                . " AND c.visibility IN ('visible','catalog')"
                . ' AND c.price_min IS NOT NULL',
                (string) $categoryId
            ));
        } else {
            $value = $wpdb->get_var(
                "SELECT MAX(price_min) FROM `{$prefix}jaam_catalog_index`"
                . " WHERE visibility IN ('visible','catalog')"
                . ' AND price_min IS NOT NULL'
            );
        }
        return null === $value ? null : max(0, (int) $value);
    }

    /**
     * All-categories families (doc 03 §2.1), pure assembly:
     * top-level terms with their subtree visible+catalog total
     * (own + descendants, each product counted once per family
     * via the per-term counts of the subtree roots' leaves —
     * counts arrive per term from categoryCounts(), whose facet
     * rows already carry ancestor terms, so a family's total is
     * simply its own term count), children with their own
     * subtree counts. Empty default category and childless empty
     * parents are hidden; at most $max families, input order kept.
     *
     * @param list<array{id:int,slug:string,name:string,parent:int,url:string,image:?string}> $terms
     * @param array<int, int> $counts term id => visible+catalog count
     * @return list<array{id:int,slug:string,name:string,url:string,image:?string,
     *                    count:int,children:list<array{id:int,slug:string,name:string,url:string,count:int}>}>
     */
    public static function categoryFamilies(
        array $terms,
        array $counts,
        int $defaultTermId = 0,
        int $max = 24
    ): array {
        $childrenOf = [];
        foreach ($terms as $term) {
            if ((int) $term['parent'] > 0) {
                $childrenOf[(int) $term['parent']][] = $term;
            }
        }
        $families = [];
        foreach ($terms as $term) {
            if ((int) $term['parent'] > 0) {
                continue;
            }
            $count = max(0, (int) ($counts[(int) $term['id']] ?? 0));
            $children = [];
            foreach ($childrenOf[(int) $term['id']] ?? [] as $child) {
                $children[] = [
                    'id' => (int) $child['id'],
                    'slug' => (string) $child['slug'],
                    'name' => (string) $child['name'],
                    'url' => (string) $child['url'],
                    'count' => max(0, (int) ($counts[(int) $child['id']] ?? 0)),
                ];
            }
            $hasProductChild = false;
            foreach ($children as $child) {
                if ($child['count'] > 0) {
                    $hasProductChild = true;
                    break;
                }
            }
            if (0 === $count && !$hasProductChild) {
                continue; // empty parent (incl. empty default) hidden
            }
            if ((int) $term['id'] === $defaultTermId && 0 === $count) {
                continue;
            }
            $families[] = [
                'id' => (int) $term['id'],
                'slug' => (string) $term['slug'],
                'name' => (string) $term['name'],
                'url' => (string) $term['url'],
                'image' => $term['image'] ?? null,
                'count' => $count,
                'children' => $children,
            ];
            if (count($families) >= max(1, $max)) {
                break;
            }
        }
        return $families;
    }

    /**
     * Aggregate brand counts for DTO parity with REST (one
     * GROUP BY; same basis as CatalogWiring's batch counter).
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
}
