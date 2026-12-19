<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\BackfillRunner;
use JaamStoreCore\Catalog\BackfillScheduler;
use JaamStoreCore\Catalog\BackfillStateAtomic;
use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheDegraded;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\CacheWpStore;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexPendingQueue;
use JaamStoreCore\Catalog\IndexService;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\QuerySqlIndex;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
foreach ([
    'NormalizeAliases', 'Normalizer', 'SearchScoring', 'CatalogFilters',
    'QueryParams', 'QueryIndexReader', 'QueryInMemoryIndex',
    'QuerySqlIndex', 'BrandAliases', 'CacheStore', 'CacheFreshStore',
    'CacheInMemoryStore', 'CacheGenerations',
    'CacheInMemoryGenerations', 'CacheDegraded', 'CacheCatalog',
    'CacheWpStore', 'QueryCollection', 'IndexSchema', 'IndexTokenizer',
    'IndexHash', 'DtoPrice', 'DtoMetaDecoder', 'BrandResolver',
    'AttributeMapper', 'AttributeCapacity', 'DtoProductAdapter',
    'IndexBuilder', 'IndexDb', 'IndexDbSnapshot', 'IndexInMemoryDb',
    'IndexSource', 'IndexChange', 'BrandWarningStore',
    'IndexOptionStore', 'IndexPendingQueue', 'IndexQueue',
    'IndexHooks', 'IndexWriter', 'BackfillState',
    'BackfillStateAtomic', 'BackfillWpState', 'BackfillScheduler',
    'BackfillRunner', 'SelfHealService', 'SelfHealReconciler',
    'IndexService',
] as $class) {
    $file = dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/Catalog/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}
require_once dirname(__DIR__) . '/fixtures/reference-752/loader.php';
require_once dirname(__DIR__) . '/tools/sqlite-wpdb.php';

/**
 * Phase-3 fix round 2, builder B (performance/core):
 * index-ordered price/date sorts, T30 budget gate, stampede
 * bounds, per-request cost, pending-queue claim ownership,
 * restart/reconcile/total. Audit round 2: seo-performance,
 * wp-woo-senior, qa-test.
 */
final class Phase3Fix2BTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_options'] = [];
        BackfillScheduler::setBackend(null);
    }

    protected function tearDown(): void
    {
        BackfillScheduler::setBackend(null);
    }

    // ---- 1: price/date sorts are index-ordered and exact ----

    public function testPriceDateSortsMatchOracleWithoutTableScan(): void
    {
        $rows = jaam_reference752_index_rows();
        $wpdb = new JaamSqliteWpdb();
        jaam_sqlite_create_index_tables($wpdb);
        jaam_sqlite_insert_rows($wpdb, $rows);
        $cats = [];
        foreach (jaam_reference752_products() as $p) {
            foreach ((array) $p['categories'] as $c) {
                $cats[(string) $c['slug']] = (int) $c['id'];
            }
        }
        $params = new QueryParams([], $cats);
        $sql = new QueryCollection(new QuerySqlIndex($wpdb), null, []);
        $mem = new QueryCollection(new QueryInMemoryIndex($rows), null, []);

        $cases = [];
        foreach (['price', 'price-desc', 'date'] as $orderby) {
            foreach ([1, 2, 3, 13] as $page) {
                $cases[] = ['context' => 'catalog', 'orderby' => $orderby,
                    'per_page' => '60', 'page' => (string) $page];
            }
            $cases[] = ['context' => 'catalog', 'orderby' => $orderby,
                'brand' => 'samsung', 'per_page' => '60'];
            $cases[] = ['context' => 'catalog', 'orderby' => $orderby,
                'in_stock' => '1', 'per_page' => '60'];
        }
        foreach ($cases as $raw) {
            $parsed = $params->parseRest($raw);
            self::assertTrue($parsed['ok'], json_encode($raw));
            $wpdb->resetCount();
            $sqlResult = $sql->catalog($parsed['query']);
            $captured = $wpdb->queries;
            $memResult = $mem->catalog($parsed['query']);
            self::assertSame($memResult['ids'], $sqlResult['ids'],
                'ids differ for ' . json_encode($raw));
            self::assertSame($memResult['total'], $sqlResult['total']);
            // No bare table scan in any candidate/facet query.
            foreach (array_unique($captured) as $query) {
                $plan = array_column(
                    $wpdb->get_results('EXPLAIN QUERY PLAN ' . $query),
                    'detail');
                self::assertNotContains('SCAN c', $plan,
                    'bare SCAN c for ' . json_encode($raw)
                    . ' :: ' . $query);
            }
        }
    }

    public function testNullPriceTailSegmentIsExact(): void
    {
        // Synthetic catalog: 3 priced + 30 inquiry (NULL price),
        // page 1 (24) reaches into the NULL tail.
        $rows = [];
        for ($i = 1; $i <= 33; $i++) {
            $rows[] = [
                'product_id' => $i,
                'sku_norm' => 'sku' . $i,
                'title_norm' => 'product ' . $i,
                'brand_key' => 'apple',
                'price_min' => $i <= 3 ? $i * 1000 : null,
                'can_order' => $i % 2,
                'visibility' => 'visible',
                'has_image' => ($i % 3 === 0) ? 0 : 1,
                'total_sales' => $i,
                'date_created_gmt' => sprintf(
                    '2025-01-%02d 00:00:00', ($i % 28) + 1),
                'tokens' => ['title' => ['product']],
                'facets' => [[
                    'key' => 'brand', 'value' => 'apple',
                    'label' => 'اپل', 'numeric' => null]],
            ];
        }
        $wpdb = new JaamSqliteWpdb();
        jaam_sqlite_create_index_tables($wpdb);
        jaam_sqlite_insert_rows($wpdb, $rows);
        $params = new QueryParams([], []);
        $sql = new QueryCollection(new QuerySqlIndex($wpdb), null, []);
        $mem = new QueryCollection(new QueryInMemoryIndex($rows), null, []);
        foreach (['price', 'price-desc'] as $orderby) {
            foreach ([1, 2] as $page) {
                $parsed = $params->parseRest([
                    'context' => 'catalog', 'orderby' => $orderby,
                    'per_page' => '24', 'page' => (string) $page]);
                self::assertTrue($parsed['ok']);
                self::assertSame(
                    $mem->catalog($parsed['query'])['ids'],
                    $sql->catalog($parsed['query'])['ids'],
                    "{$orderby} page {$page} NULL tail order");
            }
        }
    }

    // ---- 5: pending queue / backfill ----

    public function testPendingFailChecksClaimOwnership(): void
    {
        $now = 1000000;
        $queue = new IndexPendingQueue(
            new \JaamStoreCore\Catalog\IndexOptionStore(),
            static function () use (&$now): int {
                return $now;
            });
        $queue->enqueue(42);
        $claimed = $queue->claimDue('worker-a');
        self::assertArrayHasKey(42, $claimed);
        // Claim expires; worker-b re-claims.
        $now += IndexPendingQueue::CLAIM_TTL + 1;
        $reclaimed = $queue->claimDue('worker-b');
        self::assertArrayHasKey(42, $reclaimed);
        // Stale worker-a fails: must not touch worker-b's entry.
        $result = $queue->fail(42, 'worker-a', 'stale failure');
        self::assertSame('not_owner', $result['status']);
        $entry = $queue->entries()[42];
        self::assertSame('worker-b', $entry['claimed_by']);
        self::assertSame(0, $entry['attempts']);
        // Owner fail still records the attempt.
        $result = $queue->fail(42, 'worker-b', 'real failure');
        self::assertSame('retry', $result['status']);
        self::assertSame(1, $queue->entries()[42]['attempts']);
    }

    /** @return array{0:IndexSource,1:object} source + count control */
    private function fakeSource(int $count): array
    {
        $control = new class {
            public int $count = 0;
        };
        $control->count = $count;
        $source = new class($control) implements IndexSource {
            public function __construct(private object $control)
            {
            }

            public function product(int $productId): ?array
            {
                return [
                    'id' => $productId, 'slug' => 'p' . $productId,
                    'url' => '/p' . $productId . '/',
                    'title' => 'Product ' . $productId,
                    'short_name' => '', 'type' => 'simple',
                    'status' => 'publish', 'visibility' => 'visible',
                    'sku' => 'SKU' . $productId, 'price' => 1000,
                    'regular_price' => 1000, 'stock_status' => 'instock',
                    'inquiry' => false, 'purchasable' => true,
                    'image' => ['src' => 'x.webp'], 'gallery' => [],
                    'rating_avg' => 0.0, 'rating_count' => 0,
                    'total_sales' => 0,
                    'date_created_gmt' => '2025-01-01 00:00:00',
                    'date_modified_gmt' => '2025-01-01 00:00:00',
                    'categories' => [], 'attributes' => [],
                    'brand_terms' => [], 'manual_brand' => null,
                    'colors_meta' => null, 'specs_meta' => null,
                    'warranty' => '', 'key_features' => [],
                    'variations' => [],
                ];
            }

            public function publishedIdsAfter(int $cursor, int $limit): array
            {
                $out = [];
                for ($id = $cursor + 1;
                     $id <= $this->control->count
                     && count($out) < $limit; $id++) {
                    $out[] = $id;
                }
                return $out;
            }

            public function publishedCount(): int
            {
                return $this->control->count;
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
        return [$source, $control];
    }

    private function fakeState(): BackfillStateAtomic
    {
        return new class implements BackfillStateAtomic {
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
    }

    public function testRestartFirstChunkDoesNotWaitForRevival(): void
    {
        [$source] = $this->fakeSource(30);
        $writer = new IndexWriter(new IndexInMemoryDb(), $source);
        $scheduled = [];
        $refuseEmpty = true;
        $runner = new BackfillRunner(
            $source, $writer, $this->fakeState(), null,
            static function (array $args) use (&$scheduled, &$refuseEmpty): bool {
                $scheduled[] = $args;
                // Simulate AS unique refusal: the [] chunk is
                // the one currently running, nothing pending.
                return !($refuseEmpty && [] === $args);
            });
        $result = $runner->start();
        self::assertTrue($result['started']);
        self::assertTrue($result['scheduled'],
            'fresh pass schedules immediately via distinct args');
        self::assertSame([[], [-1]], $scheduled);

        // Idle start keeps the pinned [] args.
        $scheduled = [];
        $refuseEmpty = false;
        $runner2 = new BackfillRunner(
            $source, $writer, $this->fakeState(), null,
            static function (array $args) use (&$scheduled): bool {
                $scheduled[] = $args;
                return true;
            });
        $runner2->start();
        self::assertSame([[]], $scheduled);
    }

    public function testBackfillTotalStaysFresh(): void
    {
        [$source, $control] = $this->fakeSource(30);
        $writer = new IndexWriter(new IndexInMemoryDb(), $source);
        $runner = new BackfillRunner(
            $source, $writer, $this->fakeState(), null, null, 25);
        $runner->start();
        self::assertSame(30, $runner->status()['total']);
        $runner->runChunk([]);
        // Catalog grows mid-pass: total must follow, not stale.
        $control->count = 80;
        $status = $runner->runChunk([]);
        self::assertSame(80, $status['total']);
        self::assertSame(80, $runner->status()['total']);
    }

    public function testDailyReconcileRevival(): void
    {
        $pending = false;
        $recurring = [];
        BackfillScheduler::setBackend([
            'schedule_single' => static fn (): int => 1,
            'schedule_recurring' => static function (
                int $when, int $interval, string $hook,
                array $args, string $group
            ) use (&$recurring): int {
                $recurring[] = [$hook, $args, $group];
                return 7;
            },
            'has_pending' => static function (
                string $hook, ?array $args, string $group
            ) use (&$pending): bool {
                return $pending;
            },
            'has_running' => static fn (): bool => false,
            'unschedule_group' => static function (): void {
            },
            'clear_hook' => static function (): void {
            },
        ]);
        // Chain deleted: revival re-registers it.
        self::assertTrue(BackfillScheduler::reviveDailyReconcile());
        self::assertCount(1, $recurring);
        self::assertSame(
            BackfillScheduler::HOOK_RECONCILE, $recurring[0][0]);
        // Chain alive: revival leaves it alone.
        $pending = true;
        self::assertTrue(BackfillScheduler::reviveDailyReconcile());
        self::assertCount(1, $recurring);
    }

    public function testReviveStuckThrottledAndRevivesReconcile(): void
    {
        [$source] = $this->fakeSource(3);
        $recurring = 0;
        BackfillScheduler::setBackend([
            'schedule_single' => static fn (): int => 1,
            'schedule_recurring' => static function () use (&$recurring): int {
                $recurring++;
                return 7;
            },
            'has_pending' => static fn (): bool => false,
            'has_running' => static fn (): bool => false,
            'unschedule_group' => static function (): void {
            },
            'clear_hook' => static function (): void {
            },
        ]);
        $now = 2000000;
        $service = new IndexService(
            new IndexInMemoryDb(), $source,
            static fn (): array => [], null, null, null,
            static function () use (&$now): int {
                return $now;
            });
        $service->reviveStuck();
        self::assertSame(1, $recurring,
            'first init check revives the reconcile chain');
        $service->reviveStuck();
        self::assertSame(1, $recurring,
            'second init inside the window is throttled');
        $now += IndexService::REVIVE_THROTTLE + 1;
        $service->reviveStuck();
        self::assertSame(2, $recurring,
            'after the window the check runs again');
    }

    // ---- 3: degrade cap + ledger lock bound ----

    public function testDegradeComputeCapCutsLatePayload(): void
    {
        $store = new CacheInMemoryStore();
        // Dead holder lock.
        $store->add(
            'jaam_lock_' . hash('sha256', 'cap-key'), 'dead', 300);
        $now = 1000.0;
        $cache = new CacheCatalog(
            $store, new CacheInMemoryGenerations(),
            static function () use (&$now): float {
                return $now;
            },
            static function (int $us) use (&$now): void {
                $now += $us / 1000000;
            });
        $steps = 0;
        try {
            $cache->remember('cap-key', 'catalog',
                static function () use ($cache, &$now, &$steps): array {
                    for ($i = 0; $i < 20; $i++) {
                        $now += 0.05; // 50ms sub-query steps
                        $steps++;
                        $cache->assertWithinDegradeDeadline();
                    }
                    return ['late' => true];
                });
            self::fail('late degrade payload must not be returned');
        } catch (CacheDegraded $e) {
            self::assertStringContainsString(
                'p95 budget', $e->getMessage());
        }
        // Wait 150ms + compute capped at 350ms from entry:
        // steps stop near (350-150)/50 = 4, never all 20.
        self::assertLessThan(10, $steps);
        self::assertLessThanOrEqual(1000.0 + 0.45, $now);
    }

    public function testLedgerLockWaitIsBounded(): void
    {
        $db = new class {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';

            public function prepare(string $q, mixed ...$args): string
            {
                return $q;
            }

            public function get_var(string $q): mixed
            {
                return 0; // GET_LOCK never granted
            }

            public function query(string $q): bool
            {
                return true;
            }
        };
        CacheWpStore::resetLedgerLockStats();
        $store = new CacheWpStore($db);
        $start = microtime(true);
        $store->set('jaam_cat_x', ['a' => 1], 60);
        $elapsedMs = (microtime(true) - $start) * 1000;
        self::assertLessThan(500, $elapsedMs,
            'ledger lock wait must stay far below the old 2s');
        self::assertSame(1, CacheWpStore::$ledgerLockStats['refused']);
        self::assertLessThan(250,
            CacheWpStore::$ledgerLockStats['wait_ms_max']);
    }

    // ---- 4: lazy registries ----

    public function testQueryParamsRegistryResolvesLazilyOnce(): void
    {
        $calls = 0;
        $params = new QueryParams([], [], static function () use (&$calls): array {
            $calls++;
            return [['material' => ['steel']],
                ['phones' => 12]];
        });
        // Search: no registry need.
        self::assertTrue($params->parseRest(
            ['context' => 'search', 'q' => 'iphone'])['ok']);
        self::assertSame(0, $calls);
        // Catalog without category/extra-attr: still no need.
        self::assertTrue($params->parseRest(
            ['context' => 'catalog'])['ok']);
        self::assertSame(0, $calls);
        // Category: resolves once, memoized after.
        self::assertTrue($params->parseRest(
            ['context' => 'catalog', 'category' => 'phones'])['ok']);
        self::assertSame(1, $calls);
        self::assertTrue($params->parseRest(
            ['context' => 'catalog', 'attr_material' => 'steel'])['ok']);
        self::assertSame(1, $calls);
    }

    public function testQueryCollectionLabelsResolveLazily(): void
    {
        $rows = jaam_reference752_index_rows();
        $calls = 0;
        $engine = new QueryCollection(
            new QueryInMemoryIndex($rows), null, [],
            static function () use (&$calls): array {
                $calls++;
                return [];
            });
        $params = new QueryParams([], []);
        $search = $params->parseRest(
            ['context' => 'search', 'q' => 'iphone17']);
        $engine->search($search['query']);
        self::assertSame(0, $calls, 'search never builds facet labels');
        $catalog = $params->parseRest(['context' => 'catalog']);
        $engine->catalog($catalog['query']);
        self::assertSame(1, $calls);
    }

    // ---- 2+3: budget gate + stampede tool (CI evidence) ----

    public function testBudgetGateHarnessPasses(): void
    {
        $root = dirname(__DIR__, 2);
        // runs=30 (phase5 fix round 2): at runs=10 the p95 is
        // the max, so one machine-load spike fails the gate;
        // 30 samples make p95 a real percentile. Budgets in
        // the harness are unchanged — this is not a weakening.
        $cmd = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($root . '/tests/tools/phase3-perf-harness.php')
            . ' --runs=30 --gate 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        self::assertSame(0, $code,
            "budget gate failed:\n" . implode("\n", $output));
        self::assertStringContainsString(
            'gate: PASS', implode("\n", $output));
    }

    public function testStampedeObjectModeBounds(): void
    {
        if (!function_exists('pcntl_fork')) {
            self::markTestSkipped('pcntl unavailable');
        }
        $root = dirname(__DIR__, 2);
        $outFile = tempnam(sys_get_temp_dir(), 'jaam-stampede-') . '.json';
        $cmd = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($root . '/tests/tools/phase3-stampede.php')
            . ' --procs=30 --mode=object --out='
            . escapeshellarg($outFile) . ' 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        self::assertSame(0, $code, implode("\n", $output));
        $report = json_decode(
            (string) file_get_contents($outFile), true);
        @unlink($outFile);
        $cold = $report['modes']['object']['cold'];
        self::assertSame(1, $cold['result_computes'],
            'exactly one holder computes the cold key');
        self::assertSame(30, $cold['ok']);
        $crash = $report['modes']['object']['holder_crash'];
        self::assertLessThanOrEqual(20, $crash['degrade_computes'],
            'degrade computes bounded by slot+rate caps');
        self::assertGreaterThan(0, $crash['degraded']);
        $cap = $report['modes']['object']['degrade_cap'];
        self::assertSame(0, $cap['ok_late'],
            'no late degrade payload past the p95 cap');
    }
}
