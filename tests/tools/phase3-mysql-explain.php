<?php
declare(strict_types=1);

/**
 * Raw MySQL/MariaDB EXPLAIN + timing artifact (fix round 2,
 * builder B; audit seo 1 + qa 6/7).
 *
 * Boots a scratch MariaDB (pinned portable runtime, own
 * datadir/socket under /tmp — never the live test WP DB),
 * creates the production index tables via IndexSchema,
 * loads the reference-752 fixture, then runs the production
 * QueryCollection + QuerySqlIndex exactly as wired
 * (FORCE INDEX on the price/date sort walk) and records:
 *  - raw EXPLAIN rows for every distinct SQL shape,
 *  - p50/p95/max + query count per scenario,
 *  - backfill of 752 products through BackfillRunner +
 *    IndexWriter + IndexWpdb into the real tables (chunk
 *    100, interrupt after chunk 2 + resume), budget 5 min.
 *
 * Usage: php tests/tools/phase3-mysql-explain.php [--runs=30]
 *        [--out=plan/phase3-execution/fix-round-2/mysql-explain.json]
 * Exit 2 (explicit skip) when no MariaDB runtime is present.
 */

$root = dirname(__DIR__, 2);
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
          'CatalogFilters', 'QueryIndexReader', 'QueryInMemoryIndex',
          'QuerySqlIndex', 'BrandAliases', 'QueryCollection',
          'IndexSchema', 'IndexTokenizer', 'IndexHash', 'DtoPrice',
          'DtoMetaDecoder', 'BrandResolver', 'AttributeMapper',
          'AttributeCapacity', 'DtoProductAdapter', 'IndexBuilder',
          'IndexDb', 'IndexDbSnapshot', 'IndexWpdb', 'IndexSource',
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
require_once __DIR__ . '/mariadb-scratch.php';

use JaamStoreCore\Catalog\BackfillRunner;
use JaamStoreCore\Catalog\BackfillStateAtomic;
use JaamStoreCore\Catalog\IndexBuilder;
use JaamStoreCore\Catalog\IndexSchema;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWpdb;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\QuerySqlIndex;

$runs = 30;
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--runs=')) {
        $runs = max(5, (int) substr($arg, 7));
    }
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    }
}

$scratch = jaam_mariadb_scratch_start('jaam_perf752');
if (null === $scratch) {
    fwrite(STDERR, "SKIP: no MariaDB runtime found "
        . "(JAAM_MARIADB_DIR or ~/workspace/wordpress-test/runtime/mariadb)\n");
    exit(2);
}

try {
    $mysqli = jaam_mariadb_connect($scratch);
    $wpdb = new JaamMysqliWpdb($mysqli);
    if (!IndexSchema::createTables($wpdb)) {
        throw new RuntimeException('IndexSchema::createTables failed');
    }

    $rows = jaam_reference752_index_rows();
    $products = jaam_reference752_products();
    $loadStart = hrtime(true);
    $mysqli->begin_transaction();
    $cat = $mysqli->prepare(
        'INSERT INTO wp_jaam_catalog_index'
        . ' (product_id, sku_norm, title_norm, brand_key, price_min,'
        . ' price_max, can_order, visibility, has_image, total_sales,'
        . ' date_created_gmt, source_hash, index_version)'
        . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)');
    $tok = $mysqli->prepare(
        'INSERT IGNORE INTO wp_jaam_catalog_tokens'
        . ' (product_id, token, token_type, weight) VALUES (?,?,?,?)');
    $fac = $mysqli->prepare(
        'INSERT IGNORE INTO wp_jaam_catalog_facets'
        . ' (product_id, facet_key, facet_value, facet_label, numeric_value)'
        . ' VALUES (?,?,?,?,?)');
    $weights = ['title' => 100, 'brand' => 80, 'alias' => 60,
        'attribute' => 30, 'category' => 20, 'sku' => 400];
    foreach ($rows as $r) {
        $hash = hash('sha256', (string) $r['product_id']);
        $cat->bind_param('isssiiisiiss',
            $r['product_id'], $r['sku_norm'], $r['title_norm'],
            $r['brand_key'], $r['price_min'], $r['price_min'],
            $r['can_order'], $r['visibility'], $r['has_image'],
            $r['total_sales'], $r['date_created_gmt'], $hash);
        $cat->execute();
        foreach ((array) $r['tokens'] as $type => $list) {
            foreach ((array) $list as $token) {
                $weight = $weights[$type] ?? 0;
                $tok->bind_param('issi',
                    $r['product_id'], $token, $type, $weight);
                $tok->execute();
            }
        }
        foreach ((array) $r['facets'] as $f) {
            $value = (string) $f['value'];
            $label = (string) $f['label'];
            $tok2 = $f['numeric'];
            $fac->bind_param('isssi',
                $r['product_id'], $f['key'], $value, $label, $tok2);
            $fac->execute();
        }
    }
    $mysqli->commit();
    $mysqli->query('ANALYZE TABLE wp_jaam_catalog_index,'
        . ' wp_jaam_catalog_tokens, wp_jaam_catalog_facets');
    $loadMs = (hrtime(true) - $loadStart) / 1e6;

    $cats = [];
    foreach ($products as $p) {
        foreach ((array) $p['categories'] as $c) {
            $cats[(string) $c['slug']] = (int) $c['id'];
        }
    }
    $params = new QueryParams([], $cats);
    // Exactly as CatalogWiring wires production (FORCE INDEX).
    $engine = new QueryCollection(new QuerySqlIndex($wpdb, true), null, []);

    $scenarios = [
        'search-iphone17' => ['context' => 'search', 'q' => 'iphone17'],
        'search-multi-token' => ['context' => 'search',
            'q' => 'ایفون ۱۷ پرو ۲۵۶'],
        'search-galaxy' => ['context' => 'search', 'q' => 'گلکسی'],
        'search-sku-exact' => ['context' => 'search', 'q' => 'REF-28050'],
        'catalog-page1-60' => ['context' => 'catalog', 'per_page' => '60'],
        'catalog-price-asc-60' => ['context' => 'catalog',
            'orderby' => 'price', 'per_page' => '60'],
        'catalog-price-desc-60' => ['context' => 'catalog',
            'orderby' => 'price-desc', 'per_page' => '60'],
        'catalog-date-60' => ['context' => 'catalog',
            'orderby' => 'date', 'per_page' => '60'],
        'catalog-brand-storage-60' => ['context' => 'catalog',
            'brand' => 'samsung', 'attr_storage' => '262144',
            'per_page' => '60'],
        'catalog-brand-price-asc-60' => ['context' => 'catalog',
            'brand' => 'samsung', 'orderby' => 'price',
            'per_page' => '60'],
        'catalog-q-galaxy' => ['context' => 'catalog', 'q' => 'گلکسی'],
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
        $run = static fn (): array => $isSearch
            ? $engine->search($query) : $engine->catalog($query);
        $wpdb->resetCount();
        $result = $run();
        $queriesOneRun = $wpdb->queryCount;
        $captured = $wpdb->queries;
        $run();
        $times = [];
        for ($i = 0; $i < $runs; $i++) {
            $start = hrtime(true);
            $run();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        $explain = [];
        foreach (array_unique($captured) as $sql) {
            $planRows = $wpdb->get_results('EXPLAIN ' . $sql);
            $explain[] = [
                'sql' => preg_replace('/\s+/', ' ', $sql),
                'rows' => $planRows,
            ];
        }
        $results[$name] = [
            'total' => $result['total'] ?? null,
            'ids_first5' => array_slice($result['ids'] ?? [], 0, 5),
            'queries_per_run' => $queriesOneRun,
            'ms_p50' => round($percentile($times, 50), 3),
            'ms_p95' => round($percentile($times, 95), 3),
            'ms_max' => round(max($times), 3),
            'runs' => $runs,
            'explain' => $explain,
        ];
        printf("%-28s total=%-4d queries=%-3d p50=%.3fms p95=%.3fms max=%.3fms\n",
            $name, $results[$name]['total'], $queriesOneRun,
            $results[$name]['ms_p50'], $results[$name]['ms_p95'],
            $results[$name]['ms_max']);
        foreach ($explain as $entry) {
            foreach ($entry['rows'] as $planRow) {
                printf("    EXPLAIN table=%s type=%s key=%s rows=%s Extra=%s\n",
                    $planRow['table'] ?? '?', $planRow['type'] ?? '?',
                    $planRow['key'] ?? 'NULL', $planRow['rows'] ?? '?',
                    $planRow['Extra'] ?? '');
            }
        }
    }

    // Backfill 752 into the real tables (fresh pass over the
    // fixture-loaded index: writer dedupe/overwrite path with
    // real SQL writes, chunk 100, interrupt + resume).
    $rowById = [];
    foreach ($rows as $r) {
        $rowById[(int) $r['product_id']] = $r;
    }
    $source = new class($products, $rowById) implements IndexSource {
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
                    'id' => $id, 'slug' => (string) $p['slug'],
                    'url' => '/' . $p['slug'] . '/',
                    'title' => (string) $p['title'], 'short_name' => '',
                    'type' => 'simple', 'status' => 'publish',
                    'visibility' => 'visible', 'sku' => 'REF-' . $id,
                    'price' => $p['price'],
                    'regular_price' => $p['price'],
                    'stock_status' => !empty($p['in_stock'])
                        ? 'instock' : 'outofstock',
                    'inquiry' => 0 === (int) ($p['price'] ?? 0),
                    'purchasable' => !empty($p['in_stock']),
                    'image' => !empty($p['has_image'])
                        ? ['src' => 'img-' . $id . '.webp'] : null,
                    'gallery' => [], 'rating_avg' => 0.0,
                    'rating_count' => 0,
                    'total_sales' => (int) ($row['total_sales'] ?? 0),
                    'date_created_gmt' => (string) (
                        $row['date_created_gmt'] ?? '2025-01-01 00:00:00'),
                    'date_modified_gmt' => (string) (
                        $row['date_created_gmt'] ?? '2025-01-01 00:00:00'),
                    'categories' => array_map(
                        static fn (array $c): array => [
                            'id' => (int) $c['id'],
                            'slug' => (string) $c['slug'],
                            'name' => (string) ($c['name'] ?? $c['slug']),
                            'ancestors' => []],
                        (array) $p['categories']),
                    'attributes' => [], 'brand_terms' => [],
                    'manual_brand' => null, 'colors_meta' => null,
                    'specs_meta' => null, 'warranty' => '',
                    'key_features' => [], 'variations' => [],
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
    $state = new class implements BackfillStateAtomic {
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
    $writer = new IndexWriter($wpdbDb = new IndexWpdb($wpdb), $source,
        new IndexBuilder(new \JaamStoreCore\Catalog\DtoProductAdapter(),
            Normalizer::tokens(...)));
    $runner = new BackfillRunner($source, $writer, $state, null, null, 100);
    $backfillStart = hrtime(true);
    $runner->start();
    $chunks = 0;
    $doneAtInterrupt = null;
    while (true) {
        $status = $runner->runChunk([]);
        $chunks++;
        if (2 === $chunks) {
            $doneAtInterrupt = $status['done'];
            $runner = new BackfillRunner(
                $source, $writer, $state, null, null, 100);
        }
        if (!empty($status['finished']) || $chunks > 50) {
            break;
        }
    }
    $backfillMs = (hrtime(true) - $backfillStart) / 1e6;
    $indexRows = (int) $wpdb->get_var(
        'SELECT COUNT(*) FROM wp_jaam_catalog_index');
    $backfill = [
        'products' => count($products),
        'chunk_size' => 100,
        'chunks' => $chunks,
        'done_at_interrupt' => $doneAtInterrupt,
        'done' => $status['done'],
        'total' => $status['total'],
        'finished' => $status['finished'],
        'index_rows' => $indexRows,
        'ms' => round($backfillMs, 1),
        // Cap number lives only in plan/README.md §7.
        'gate_ref' => 'plan/README.md §7',
        'gate_pass' => $backfillMs <= 300000,
        'note' => 'real SQL writes via IndexWpdb into scratch '
            . 'MariaDB; source is fixture-shaped, not WooCommerce',
    ];
    printf("backfill752-mysql: done=%d rows=%d chunks=%d interrupt@%d ms=%.1f budget<=300000ms\n",
        $backfill['done'], $indexRows, $chunks,
        $doneAtInterrupt, $backfill['ms']);

    $report = [
        'tool' => 'tests/tools/phase3-mysql-explain.php',
        'engine' => 'MariaDB scratch instance (pinned portable runtime)',
        'server_version' => $scratch['version'],
        'php' => PHP_VERSION,
        'fixture' => 'reference-752',
        'products' => count($rows),
        'fixture_load_ms' => round($loadMs, 1),
        'production_sql' => 'QuerySqlIndex with FORCE INDEX on '
            . 'price/date sort walk, exactly as CatalogWiring wires it',
        'limits' => [
            'Scratch MariaDB on this VM, not the live WP/Woo stack; '
                . 'no WP/DTO/REST overhead in scenario timings',
            'Fixture sku/date/sales synthetic; 667 prices are 0',
        ],
        'scenarios' => $results,
        'backfill' => $backfill,
    ];
    if (null !== $out) {
        $path = str_starts_with($out, '/') ? $out : $root . '/' . $out;
        file_put_contents($path, json_encode($report,
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
        echo "wrote {$out}\n";
    }
} finally {
    jaam_mariadb_scratch_stop($scratch);
}
