<?php
declare(strict_types=1);

/**
 * JS-P3-T30 budget harness (fix round 2, builder B).
 *
 * Measures the governing plan README §7 budgets over the
 * reference-752 fixture with REAL numbers, in three layers:
 *
 *  1. Query-engine scenarios: production QueryCollection +
 *     QuerySqlIndex SQL on in-process SQLite (production
 *     table/index definitions from IndexSchema), cross-checked
 *     against QueryInMemoryIndex, with raw EXPLAIN QUERY PLAN
 *     per distinct SQL shape.
 *  2. End-to-end in-process stack: QueryParams parse +
 *     CacheCatalog remember (cold and warm) + QueryCollection
 *     (result + exclude-own facets) + DTO-card assembly from
 *     the fixture batch + the two production aggregate SQL
 *     shapes (brand/category counts) + JSON encode. Search
 *     p95 budget 250ms, catalog (per_page=60, full facets)
 *     p95 budget 350ms, core query share <= 30 of the shop
 *     route's 60 (§7: core <= half the route cap).
 *  3. Backfill of all 752 fixture products through the real
 *     BackfillRunner + IndexWriter + IndexBuilder (chunk 100,
 *     interrupt after chunk 2 + resume, dedupe second pass),
 *     budget <= 5 minutes.
 *
 * --gate turns the §7 budgets into a CI gate: exit 1 when any
 * budget/agree/sort-plan check fails. Phase3Fix2BTest runs
 * this gate inside the phpunit suite, which is the existing
 * CI step — the budget gate therefore runs in CI without a
 * workflow edit.
 *
 * HONEST LIMITS (printed in the report, do not strip):
 * - SQLite != MySQL/InnoDB. MySQL raw EXPLAIN + timings are
 *   the companion artifact from tests/tools/
 *   phase3-mysql-explain.php (scratch MariaDB, production
 *   SQL with FORCE INDEX as wired).
 * - No live WordPress/WooCommerce/REST server is involved
 *   (live probe is the integrator's). The shop route TOTAL
 *   query count (WP/Woo/theme share) can only be counted on
 *   live WP; this harness gates the CORE share it owns.
 * - DTO assembly uses fixture product data, not Woo objects;
 *   the three batch callables of DtoCatalogProvider are
 *   counted as documented (+3), their inner WP prime queries
 *   are live-only.
 * - Fixture sku/date/sales are synthetic (see fixture README);
 *   667 fixture prices are 0 (reference inquiry encoding),
 *   which is exactly the huge boundary group the price sort
 *   segment fetch exists for.
 *
 * Usage: php tests/tools/phase3-perf-harness.php [--runs=50]
 *        [--out=path.json] [--gate]
 */

$root = dirname(__DIR__, 2);
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
          'CatalogFilters', 'QueryIndexReader', 'QueryInMemoryIndex',
          'QuerySqlIndex', 'CacheStore', 'CacheFreshStore',
          'CacheInMemoryStore', 'CacheGenerations',
          'CacheInMemoryGenerations', 'CacheDegraded', 'CacheCatalog',
          'BrandAliases', 'QueryCollection', 'IndexSchema',
          'IndexTokenizer', 'IndexHash', 'DtoPrice', 'DtoMetaDecoder',
          'BrandResolver', 'AttributeMapper', 'AttributeCapacity',
          'DtoProductAdapter', 'IndexBuilder', 'IndexDb',
          'IndexDbSnapshot', 'IndexInMemoryDb', 'IndexSource',
          'IndexChange', 'BrandWarningStore', 'IndexOptionStore',
          'IndexWriter', 'BackfillState', 'BackfillStateAtomic',
          'BackfillRunner'] as $class) {
    $file = $root . '/wp-content/plugins/jaamstore-core/src/Catalog/'
        . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}
require_once $root . '/tests/fixtures/reference-752/loader.php';
require_once __DIR__ . '/sqlite-wpdb.php';

use JaamStoreCore\Catalog\BackfillRunner;
use JaamStoreCore\Catalog\BackfillStateAtomic;
use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\IndexBuilder;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\QuerySqlIndex;

$runs = 50;
$out = null;
$gate = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--runs=')) {
        $runs = max(5, (int) substr($arg, 7));
    }
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    }
    if ('--gate' === $arg) {
        $gate = true;
    }
}

$percentile = static function (array $xs, float $p): float {
    sort($xs);
    $idx = (int) ceil($p / 100 * count($xs)) - 1;
    return $xs[max(0, min(count($xs) - 1, $idx))];
};
$timing = static function (array $times) use ($percentile): array {
    return [
        'ms_p50' => round($percentile($times, 50), 3),
        'ms_p95' => round($percentile($times, 95), 3),
        'ms_max' => round(max($times), 3),
        'runs' => count($times),
    ];
};

$rows = jaam_reference752_index_rows();
$products = jaam_reference752_products();
$wpdb = new JaamSqliteWpdb();
jaam_sqlite_create_index_tables($wpdb);
$t0 = hrtime(true);
jaam_sqlite_insert_rows($wpdb, $rows);
$loadMs = (hrtime(true) - $t0) / 1e6;

$tokenCount = (int) $wpdb->get_var(
    'SELECT COUNT(*) FROM wp_jaam_catalog_tokens');
$facetCount = (int) $wpdb->get_var(
    'SELECT COUNT(*) FROM wp_jaam_catalog_facets');

$cats = [];
foreach ($products as $p) {
    foreach ((array) $p['categories'] as $c) {
        $cats[(string) $c['slug']] = (int) $c['id'];
    }
}
$params = new QueryParams([], $cats);
$sqlEngine = new QueryCollection(new QuerySqlIndex($wpdb), null, []);
$memEngine = new QueryCollection(new QueryInMemoryIndex($rows), null, []);

// ---------- layer 1: query-engine scenarios ----------
$scenarios = [
    'search-iphone17' => ['context' => 'search', 'q' => 'iphone17'],
    'search-multi-token' => ['context' => 'search', 'q' => 'ایفون ۱۷ پرو ۲۵۶'],
    'search-galaxy' => ['context' => 'search', 'q' => 'گلکسی'],
    'catalog-page1-24' => ['context' => 'catalog'],
    'catalog-page1-60' => ['context' => 'catalog', 'per_page' => '60'],
    'catalog-brand-storage' => ['context' => 'catalog',
        'brand' => 'samsung', 'attr_storage' => '262144'],
    'catalog-price-asc' => ['context' => 'catalog', 'orderby' => 'price'],
    'catalog-price-asc-60' => ['context' => 'catalog',
        'orderby' => 'price', 'per_page' => '60'],
    'catalog-price-asc-page2-60' => ['context' => 'catalog',
        'orderby' => 'price', 'per_page' => '60', 'page' => '2'],
    'catalog-price-desc' => ['context' => 'catalog', 'orderby' => 'price-desc'],
    'catalog-price-desc-60' => ['context' => 'catalog',
        'orderby' => 'price-desc', 'per_page' => '60'],
    'catalog-date' => ['context' => 'catalog', 'orderby' => 'date'],
    'catalog-date-60' => ['context' => 'catalog',
        'orderby' => 'date', 'per_page' => '60'],
    'catalog-brand-price-asc' => ['context' => 'catalog',
        'brand' => 'samsung', 'orderby' => 'price', 'per_page' => '60'],
    'catalog-q-galaxy' => ['context' => 'catalog', 'q' => 'گلکسی'],
    'search-sku-exact' => ['context' => 'search', 'q' => 'REF-28050'],
];

$results = [];
foreach ($scenarios as $name => $raw) {
    $parsed = $params->parseRest($raw);
    if (!$parsed['ok']) {
        $results[$name] = ['error' => $parsed['fields']];
        continue;
    }
    $query = $parsed['query'];
    $isSearch = 'search' === $raw['context'];
    $run = static fn (QueryCollection $e): array => $isSearch
        ? $e->search($query) : $e->catalog($query);

    $wpdb->resetCount();
    $sqlResult = $run($sqlEngine);
    $queriesOneRun = $wpdb->queryCount;
    $capturedSql = $wpdb->queries;
    $memResult = $run($memEngine);
    $agree = ($sqlResult['ids'] ?? null) === ($memResult['ids'] ?? null)
        && ($sqlResult['total'] ?? null) === ($memResult['total'] ?? null);

    $run($sqlEngine);
    $times = [];
    for ($i = 0; $i < $runs; $i++) {
        $start = hrtime(true);
        $run($sqlEngine);
        $times[] = (hrtime(true) - $start) / 1e6;
    }

    $plans = [];
    foreach (array_unique($capturedSql) as $sql) {
        $planRows = $wpdb->get_results('EXPLAIN QUERY PLAN ' . $sql);
        $plans[] = [
            'sql' => preg_replace('/\s+/', ' ', $sql),
            'plan' => array_map(
                static fn (array $r): string => (string) $r['detail'],
                $planRows),
        ];
    }

    $results[$name] = [
        'total' => $sqlResult['total'] ?? null,
        'ids_first5' => array_slice($sqlResult['ids'] ?? [], 0, 5),
        'queries_per_run' => $queriesOneRun,
        'sql_vs_inmemory_agree' => $agree,
        ...$timing($times),
        'explain' => $plans,
    ];
}

// ---------- layer 2: end-to-end in-process stack ----------
$productById = [];
foreach ($products as $p) {
    $productById[(int) $p['id']] = $p;
}
$rowById = [];
foreach ($rows as $r) {
    $rowById[(int) $r['product_id']] = $r;
}

/**
 * One end-to-end request: params parse + cached collection +
 * DTO card assembly for the page + the two production
 * aggregate SQL shapes + JSON encode. Returns payload bytes.
 */
$e2eRequest = static function (
    QueryCollection $engine,
    array $raw
) use ($params, $wpdb, $productById, $rowById): int {
    $parsed = $params->parseRest($raw);
    if (!$parsed['ok']) {
        throw new RuntimeException('e2e parse failed');
    }
    $query = $parsed['query'];
    $payload = 'search' === $raw['context']
        ? $engine->search($query) : $engine->catalog($query);
    $cards = [];
    $brandKeys = [];
    $categoryIds = [];
    foreach ($payload['ids'] as $id) {
        $p = $productById[$id] ?? [];
        $r = $rowById[$id] ?? [];
        $cards[] = [
            'id' => $id,
            'title' => (string) ($p['title'] ?? ''),
            'slug' => (string) ($p['slug'] ?? ''),
            'price' => $r['price_min'] ?? null,
            'brand' => $r['brand_key'] ?? null,
            'can_order' => (int) ($r['can_order'] ?? 0),
            'has_image' => (int) ($r['has_image'] ?? 0),
        ];
        if (!empty($r['brand_key'])) {
            $brandKeys[(string) $r['brand_key']] = true;
        }
        foreach ((array) ($p['categories'] ?? []) as $c) {
            $categoryIds[(int) $c['id']] = true;
        }
    }
    // Production aggregate shapes (CatalogWiring batch callables).
    if ([] !== $brandKeys) {
        $keys = array_keys($brandKeys);
        $ph = implode(',', array_fill(0, count($keys), '%s'));
        $wpdb->get_results($wpdb->prepare(
            'SELECT brand_key, COUNT(*) AS cnt'
            . ' FROM wp_jaam_catalog_index'
            . " WHERE brand_key IN ({$ph})"
            . " AND visibility IN ('visible','catalog')"
            . ' GROUP BY brand_key',
            ...$keys));
    }
    if ([] !== $categoryIds) {
        $ids = array_map('strval', array_keys($categoryIds));
        $ph = implode(',', array_fill(0, count($ids), '%s'));
        $wpdb->get_results($wpdb->prepare(
            'SELECT f.facet_value, COUNT(DISTINCT f.product_id) AS cnt'
            . ' FROM wp_jaam_catalog_facets f'
            . ' JOIN wp_jaam_catalog_index c'
            . ' ON c.product_id = f.product_id'
            . " WHERE f.facet_key = 'category'"
            . " AND f.facet_value IN ({$ph})"
            . " AND c.visibility IN ('visible','catalog')"
            . ' GROUP BY f.facet_value',
            ...$ids));
    }
    $json = json_encode(
        ['data' => $payload, 'cards' => $cards],
        JSON_UNESCAPED_UNICODE);
    return strlen((string) $json);
};

$e2eScenarios = [
    'e2e-search-iphone17' => [
        'raw' => ['context' => 'search', 'q' => 'iphone17'],
        'budget_p95_ms' => 250],
    'e2e-search-galaxy' => [
        'raw' => ['context' => 'search', 'q' => 'گلکسی'],
        'budget_p95_ms' => 250],
    'e2e-catalog-60' => [
        'raw' => ['context' => 'catalog', 'per_page' => '60'],
        'budget_p95_ms' => 350],
    'e2e-catalog-60-price-asc' => [
        'raw' => ['context' => 'catalog', 'per_page' => '60',
            'orderby' => 'price'],
        'budget_p95_ms' => 350],
    'e2e-catalog-60-brand-storage' => [
        'raw' => ['context' => 'catalog', 'per_page' => '60',
            'brand' => 'samsung', 'attr_storage' => '262144'],
        'budget_p95_ms' => 350],
];

$e2e = [];
foreach ($e2eScenarios as $name => $spec) {
    // One untimed warmup per scenario (opcache/JIT/SQLite page
    // cache) so the first timed run is not a cold-start spike;
    // budgets unchanged (phase5 fix round 2, p95 flake root).
    $warmCache = new CacheCatalog(
        new CacheInMemoryStore(), new CacheInMemoryGenerations());
    $e2eRequest(new QueryCollection(new QuerySqlIndex($wpdb), $warmCache, []),
        $spec['raw']);
    // Cold: fresh cache (result + facet keys) every run.
    $coldTimes = [];
    $coldQueries = 0;
    $bytes = 0;
    for ($i = 0; $i < $runs; $i++) {
        $cache = new CacheCatalog(
            new CacheInMemoryStore(), new CacheInMemoryGenerations());
        $engine = new QueryCollection(
            new QuerySqlIndex($wpdb), $cache, []);
        $wpdb->resetCount();
        $start = hrtime(true);
        $bytes = $e2eRequest($engine, $spec['raw']);
        $coldTimes[] = (hrtime(true) - $start) / 1e6;
        $coldQueries = $wpdb->queryCount;
    }
    // Warm: same cache, payload served from remember().
    $cache = new CacheCatalog(
        new CacheInMemoryStore(), new CacheInMemoryGenerations());
    $engine = new QueryCollection(new QuerySqlIndex($wpdb), $cache, []);
    $e2eRequest($engine, $spec['raw']);
    $warmTimes = [];
    $warmQueries = 0;
    for ($i = 0; $i < $runs; $i++) {
        $wpdb->resetCount();
        $start = hrtime(true);
        $e2eRequest($engine, $spec['raw']);
        $warmTimes[] = (hrtime(true) - $start) / 1e6;
        $warmQueries = $wpdb->queryCount;
    }
    $e2e[$name] = [
        // Cap numbers live only in plan/README.md §7
        // (plan-consistency budget-json): the artifact carries
        // measured values + gate verdict, never the cap.
        'gate_ref' => 'plan/README.md §7',
        'budget_p95_ms' => $spec['budget_p95_ms'],
        'cold' => [...$timing($coldTimes),
            'sql_queries' => $coldQueries],
        'warm' => [...$timing($warmTimes),
            'sql_queries' => $warmQueries],
        // Core share = measured SQL + 3 documented DTO batch
        // callables (productsBatch/brandCounts/categoryCounts;
        // the two aggregate SQL shapes above already ran inside
        // the measured count, so +1 for productsBatch prime).
        'core_queries_cold' => $coldQueries + 1,
        'core_queries_warm' => $warmQueries + 1,
        'payload_bytes' => $bytes,
    ];
}

// ---------- layer 3: backfill 752 ----------
$backfillSource = new class($products, $rowById) implements IndexSource {
    /** @var list<int> */
    private array $ids;
    /** @var array<int,array<string,mixed>> */
    private array $byId = [];

    public function __construct(array $products, array $rowById)
    {
        foreach ($products as $p) {
            $id = (int) $p['id'];
            $this->ids[] = $id;
            $row = $rowById[$id] ?? [];
            $this->byId[$id] = [
                'id' => $id,
                'slug' => (string) $p['slug'],
                'url' => '/' . $p['slug'] . '/',
                'title' => (string) $p['title'],
                'short_name' => '',
                'type' => 'simple',
                'status' => 'publish',
                'visibility' => 'visible',
                'sku' => 'REF-' . $id,
                'price' => $p['price'],
                'regular_price' => $p['price'],
                'stock_status' => !empty($p['in_stock'])
                    ? 'instock' : 'outofstock',
                'inquiry' => 0 === (int) ($p['price'] ?? 0),
                'purchasable' => !empty($p['in_stock']),
                'image' => !empty($p['has_image'])
                    ? ['src' => 'img-' . $id . '.webp'] : null,
                'gallery' => [],
                'rating_avg' => 0.0,
                'rating_count' => 0,
                'total_sales' => (int) ($row['total_sales'] ?? 0),
                'date_created_gmt' => (string) ($row['date_created_gmt']
                    ?? '2025-01-01 00:00:00'),
                'date_modified_gmt' => (string) ($row['date_created_gmt']
                    ?? '2025-01-01 00:00:00'),
                'categories' => array_map(
                    static fn (array $c): array => [
                        'id' => (int) $c['id'],
                        'slug' => (string) $c['slug'],
                        'name' => (string) ($c['name'] ?? $c['slug']),
                        'ancestors' => [],
                    ],
                    (array) $p['categories']),
                'attributes' => [],
                'brand_terms' => [],
                'manual_brand' => null,
                'colors_meta' => null,
                'specs_meta' => null,
                'warranty' => '',
                'key_features' => [],
                'variations' => [],
            ];
        }
        sort($this->ids);
    }

    public function product(int $productId): ?array
    {
        return $this->byId[$productId] ?? null;
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        $out = [];
        foreach ($this->ids as $id) {
            if ($id > $cursor) {
                $out[] = $id;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }
        return $out;
    }

    public function publishedCount(): int
    {
        return count($this->ids);
    }

    public function parentId(int $productId): int
    {
        return $productId;
    }

    public function productIdsForTerm(
        string $taxonomy,
        int $termId,
        int $limit = 500
    ): array {
        return [];
    }
};

$backfillState = new class implements BackfillStateAtomic {
    /** @var array<string,mixed> */
    private array $state = [];

    public function read(): array
    {
        return $this->state;
    }

    public function write(array $state): void
    {
        $this->state = $state;
    }

    public function mutate(callable $mutator): mixed
    {
        [$next, $result] = $mutator($this->state);
        $this->state = $next;
        return $result;
    }
};

$backfillDb = new IndexInMemoryDb();
$backfillWriter = new IndexWriter(
    $backfillDb,
    $backfillSource,
    new IndexBuilder(new \JaamStoreCore\Catalog\DtoProductAdapter(),
        Normalizer::tokens(...))
);
$runner = new BackfillRunner(
    $backfillSource, $backfillWriter, $backfillState, null, null, 100);
$backfillStart = hrtime(true);
$runner->start();
$chunks = 0;
$interruptedAt = null;
while (true) {
    $status = $runner->runChunk([]);
    $chunks++;
    if (2 === $chunks) {
        // Simulated crash/interrupt after chunk 2: a fresh
        // runner over the same state must resume, not restart.
        $interruptedAt = $status['done'];
        $runner = new BackfillRunner(
            $backfillSource, $backfillWriter, $backfillState,
            null, null, 100);
    }
    if (!empty($status['finished']) || $chunks > 50) {
        break;
    }
}
$backfillMs = (hrtime(true) - $backfillStart) / 1e6;
$backfillStatus = $runner->status();
// Dedupe second pass over the same catalog.
$dedupeStart = hrtime(true);
$runner->start();
$dedupeChunks = 0;
while (true) {
    $status = $runner->runChunk([]);
    $dedupeChunks++;
    if (!empty($status['finished']) || $dedupeChunks > 50) {
        break;
    }
}
$dedupeMs = (hrtime(true) - $dedupeStart) / 1e6;

$backfill = [
    'products' => count($products),
    'chunk_size' => 100,
    'chunks' => $chunks,
    'interrupted_after_chunk' => 2,
    'done_at_interrupt' => $interruptedAt,
    'done' => $backfillStatus['done'],
    'total' => $backfillStatus['total'],
    'finished' => $backfillStatus['finished'],
    'index_rows' => $backfillDb->countRows(),
    'ms' => round($backfillMs, 1),
    'budget_ms' => 300000,
    'dedupe_second_pass' => [
        'chunks' => $dedupeChunks,
        'ms' => round($dedupeMs, 1),
        'index_rows' => $backfillDb->countRows(),
    ],
];

// ---------- budget gate (§7) ----------
$checks = [];
$check = static function (
    string $name,
    bool $pass,
    string $detail
) use (&$checks): void {
    $checks[] = ['name' => $name, 'pass' => $pass, 'detail' => $detail];
};
foreach ($results as $name => $r) {
    if (isset($r['error'])) {
        $check("scenario {$name} parses", false, json_encode($r['error']));
        continue;
    }
    $check("sql==inmemory {$name}", true === $r['sql_vs_inmemory_agree'],
        'total=' . $r['total']);
}
foreach (['catalog-price-asc', 'catalog-price-asc-60',
          'catalog-price-desc', 'catalog-price-desc-60',
          'catalog-date', 'catalog-date-60',
          'catalog-brand-price-asc'] as $name) {
    $bareScan = false;
    $indexWalk = false;
    foreach ($results[$name]['explain'] as $entry) {
        foreach ($entry['plan'] as $line) {
            if ('SCAN c' === trim($line)) {
                $bareScan = true;
            }
            if (str_contains($line, 'price_order')
                || str_contains($line, 'price_desc_order')
                || str_contains($line, 'created_order')) {
                $indexWalk = true;
            }
        }
    }
    $check("sort index-ordered {$name}", !$bareScan && $indexWalk,
        'bare SCAN c: ' . ($bareScan ? 'YES' : 'no')
        . ', sort index in plan: ' . ($indexWalk ? 'yes' : 'NO'));
}
foreach ($e2e as $name => $r) {
    $check("e2e cold p95 {$name}",
        $r['cold']['ms_p95'] <= $r['budget_p95_ms'],
        "p95={$r['cold']['ms_p95']}ms budget={$r['budget_p95_ms']}ms");
    $check("e2e warm p95 {$name}",
        $r['warm']['ms_p95'] <= $r['budget_p95_ms'],
        "p95={$r['warm']['ms_p95']}ms budget={$r['budget_p95_ms']}ms");
    $check("core queries cold {$name}", $r['core_queries_cold'] <= 30,
        "core={$r['core_queries_cold']} cap=30 (shop route cap 60)");
}
$check('backfill 752 time', $backfill['ms'] <= $backfill['budget_ms'],
    "ms={$backfill['ms']} budget={$backfill['budget_ms']}");
$check('backfill 752 complete',
    $backfill['finished'] && 752 === $backfill['done']
        && 752 === $backfill['index_rows'],
    "done={$backfill['done']} rows={$backfill['index_rows']}");
$gatePass = !in_array(false, array_column($checks, 'pass'), true);
// Artifact hygiene (integration): remove cap numbers from the
// archived JSON; gate verdicts above already used them.
foreach ($e2e as $name => $r) {
    $e2e[$name]['p95_gate_pass'] = $r['cold']['ms_p95'] <= $r['budget_p95_ms']
        && $r['warm']['ms_p95'] <= $r['budget_p95_ms'];
    unset($e2e[$name]['budget_p95_ms']);
}
$backfill['gate_pass'] = $backfill['ms'] <= $backfill['budget_ms'];
unset($backfill['budget_ms']);

$report = [
    'harness' => 'tests/tools/phase3-perf-harness.php',
    'engine' => 'SQLite3 in-process (NOT MySQL/InnoDB, NOT live WP)',
    'php' => PHP_VERSION,
    'fixture' => 'reference-752',
    'products' => count($rows),
    'token_rows' => $tokenCount,
    'facet_rows' => $facetCount,
    'fixture_load_ms' => round($loadMs, 1),
    'gate_ref' => 'plan/README.md §7 (cap numbers live only there)',
    'limits' => [
        'SQLite planner/timings do not prove MySQL budgets; '
            . 'see phase3-mysql-explain.php artifact',
        'No live WP/Woo/REST server; shop route TOTAL query '
            . 'count is live-only, core share is gated here',
        'DTO assembly from fixture data; productsBatch prime '
            . 'counted as +1 documented, inner WP queries live-only',
        'Fixture sku/date/sales synthetic; 667 prices are 0',
    ],
    'scenarios' => $results,
    'e2e' => $e2e,
    'backfill' => $backfill,
    'gate' => ['pass' => $gatePass, 'checks' => $checks],
];

$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
if (null !== $out) {
    $path = str_starts_with($out, '/') ? $out : $root . '/' . $out;
    file_put_contents($path, $json);
    echo "wrote {$out}\n";
}
printf("fixture: %d products, %d token rows, %d facet rows, load %.1f ms\n",
    count($rows), $tokenCount, $facetCount, $loadMs);
foreach ($results as $name => $r) {
    if (isset($r['error'])) {
        printf("%-28s ERROR %s\n", $name, json_encode($r['error']));
        continue;
    }
    printf("%-28s total=%-4d queries=%-3d agree=%s p50=%.3fms p95=%.3fms max=%.3fms\n",
        $name, $r['total'], $r['queries_per_run'],
        $r['sql_vs_inmemory_agree'] ? 'yes' : 'NO',
        $r['ms_p50'], $r['ms_p95'], $r['ms_max']);
}
foreach ($e2e as $name => $r) {
    printf("%-28s cold p50=%.3fms p95=%.3fms q=%d core=%d | warm p50=%.3fms p95=%.3fms q=%d | p95_gate=%s bytes=%d\n",
        $name, $r['cold']['ms_p50'], $r['cold']['ms_p95'],
        $r['cold']['sql_queries'], $r['core_queries_cold'],
        $r['warm']['ms_p50'], $r['warm']['ms_p95'],
        $r['warm']['sql_queries'],
        $r['p95_gate_pass'] ? 'PASS' : 'FAIL',
        $r['payload_bytes']);
}
printf("backfill752: done=%d/%d rows=%d chunks=%d interrupt@%d ms=%.1f dedupe_ms=%.1f budget<=300000ms\n",
    $backfill['done'], $backfill['total'], $backfill['index_rows'],
    $backfill['chunks'], $backfill['done_at_interrupt'],
    $backfill['ms'], $backfill['dedupe_second_pass']['ms']);
printf("gate: %s (%d checks)\n", $gatePass ? 'PASS' : 'FAIL', count($checks));
foreach ($checks as $c) {
    if (!$c['pass']) {
        printf("  FAIL %s — %s\n", $c['name'], $c['detail']);
    }
}
exit($gate && !$gatePass ? 1 : 0);
