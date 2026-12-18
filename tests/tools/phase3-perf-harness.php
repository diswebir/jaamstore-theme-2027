<?php
declare(strict_types=1);

/**
 * JS-P3-T30 measurement harness (fix round 1, builder E).
 *
 * Runs the PRODUCTION QueryCollection + QuerySqlIndex SQL over the
 * reference-752 fixture in an in-process SQLite database (real SQL
 * engine, production table/index definitions from IndexSchema).
 * Measures: per-scenario query count, p50/p95 wall time over N runs,
 * and EXPLAIN QUERY PLAN for the main candidate/facet queries.
 * Also cross-checks SQL results against QueryInMemoryIndex.
 *
 * HONEST LIMITS (printed in the report, do not strip):
 * - SQLite != MySQL/InnoDB: planner, EXPLAIN format and timings do
 *   NOT prove the MySQL budgets of plan README §7. MySQL EXPLAIN +
 *   p95 on the pinned WP/Woo stack remain integrator/live work.
 * - No WordPress/WooCommerce/DTO/REST/cache overhead is included;
 *   this measures the query engine layer only.
 * - Fixture sku/date/sales are synthetic (see fixture README).
 *
 * Usage: php tests/tools/phase3-perf-harness.php [--runs=50]
 *        [--out=plan/phase3-execution/fix-round-1/perf-results.json]
 */

$root = dirname(__DIR__, 2);
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
          'QueryIndexReader', 'QueryInMemoryIndex', 'QuerySqlIndex',
          'QueryCollection', 'IndexSchema'] as $class) {
    require_once $root . '/wp-content/plugins/jaamstore-core/src/Catalog/'
        . $class . '.php';
}
require_once $root . '/tests/fixtures/reference-752/loader.php';
require_once __DIR__ . '/sqlite-wpdb.php';

use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\QuerySqlIndex;

$runs = 50;
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--runs=')) {
        $runs = max(5, (int) substr($arg, 7));
    }
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    }
}

$rows = jaam_reference752_index_rows();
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
foreach (jaam_reference752_products() as $p) {
    foreach ((array) $p['categories'] as $c) {
        $cats[(string) $c['slug']] = (int) $c['id'];
    }
}
$params = new QueryParams([], $cats);
$sqlEngine = new QueryCollection(new QuerySqlIndex($wpdb), null, []);
$memEngine = new QueryCollection(new QueryInMemoryIndex($rows), null, []);

$scenarios = [
    'search-iphone17' => ['context' => 'search', 'q' => 'iphone17'],
    'search-multi-token' => ['context' => 'search', 'q' => 'ایفون ۱۷ پرو ۲۵۶'],
    'search-galaxy' => ['context' => 'search', 'q' => 'گلکسی'],
    'catalog-page1-24' => ['context' => 'catalog'],
    'catalog-page1-60' => ['context' => 'catalog', 'per_page' => '60'],
    'catalog-brand-storage' => ['context' => 'catalog',
        'brand' => 'samsung', 'attr_storage' => '262144'],
    'catalog-price-asc' => ['context' => 'catalog', 'orderby' => 'price'],
    'catalog-price-desc' => ['context' => 'catalog', 'orderby' => 'price-desc'],
    'catalog-date' => ['context' => 'catalog', 'orderby' => 'date'],
    'catalog-q-galaxy' => ['context' => 'catalog', 'q' => 'گلکسی'],
    'search-sku-exact' => ['context' => 'search', 'q' => 'REF-28050'],
];

$percentile = static function (array $xs, float $p): float {
    sort($xs);
    $idx = (int) ceil($p / 100 * count($xs)) - 1;
    return $xs[max(0, min(count($xs) - 1, $idx))];
};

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

    // Correctness cross-check SQL vs in-memory (ids + total).
    $wpdb->resetCount();
    $sqlResult = $run($sqlEngine);
    $queriesOneRun = $wpdb->queryCount;
    $capturedSql = $wpdb->queries;
    $memResult = $run($memEngine);
    $agree = ($sqlResult['ids'] ?? null) === ($memResult['ids'] ?? null)
        && ($sqlResult['total'] ?? null) === ($memResult['total'] ?? null);

    // Timing: warm once, then $runs measured runs.
    $run($sqlEngine);
    $times = [];
    for ($i = 0; $i < $runs; $i++) {
        $start = hrtime(true);
        $run($sqlEngine);
        $times[] = (hrtime(true) - $start) / 1e6;
    }

    // EXPLAIN QUERY PLAN for the distinct SQL shapes of one run.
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
        'ms_p50' => round($percentile($times, 50), 3),
        'ms_p95' => round($percentile($times, 95), 3),
        'ms_max' => round(max($times), 3),
        'runs' => $runs,
        'explain' => $plans,
    ];
}

$report = [
    'harness' => 'tests/tools/phase3-perf-harness.php',
    'engine' => 'SQLite3 in-process (NOT MySQL/InnoDB, NOT live WP)',
    'php' => PHP_VERSION,
    'fixture' => 'reference-752',
    'products' => count($rows),
    'token_rows' => $tokenCount,
    'facet_rows' => $facetCount,
    'fixture_load_ms' => round($loadMs, 1),
    'limits' => [
        'SQLite planner/timings do not prove MySQL README §7 budgets',
        'No WP/Woo/DTO/REST/cache overhead included (query layer only)',
        'Fixture sku/date/sales synthetic; titles/prices/brands real',
        'MySQL EXPLAIN + live p95 remain integrator work',
    ],
    'scenarios' => $results,
];

$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
if (null !== $out) {
    file_put_contents($root . '/' . $out, $json);
    echo "wrote {$out}\n";
}
printf("fixture: %d products, %d token rows, %d facet rows, load %.1f ms\n",
    count($rows), $tokenCount, $facetCount, $loadMs);
foreach ($results as $name => $r) {
    if (isset($r['error'])) {
        printf("%-24s ERROR %s\n", $name, json_encode($r['error']));
        continue;
    }
    printf("%-24s total=%-4d queries=%-3d agree=%s p50=%.3fms p95=%.3fms max=%.3fms\n",
        $name, $r['total'], $r['queries_per_run'],
        $r['sql_vs_inmemory_agree'] ? 'yes' : 'NO',
        $r['ms_p50'], $r['ms_p95'], $r['ms_max']);
}
