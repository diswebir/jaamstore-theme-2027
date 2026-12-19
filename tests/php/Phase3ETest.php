<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\DtoCatalogProvider;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexService;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RateLimitSqlStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\RestDtoProvider;
use JaamStoreCore\Migration\Registry;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
foreach (['DtoBrand', 'DtoPrice', 'DtoBadge', 'DtoImage', 'DtoProductCard',
    'DtoProductSummary', 'DtoProductDetail', 'DtoMetaDecoder',
    'AttributeCapacity', 'AttributeMapper', 'BrandAliases', 'BrandResolver',
    'DtoProductAdapter', 'RestDtoProvider', 'DtoCatalogProvider',
    'IndexSchema', 'IndexDb', 'IndexWpdb', 'IndexInMemoryDb', 'IndexHash',
    'IndexTokenizer', 'IndexBuilder', 'IndexSource', 'IndexWriter',
    'IndexQueue', 'IndexHooks', 'IndexWooSource', 'IndexService',
    'BackfillState', 'BackfillWpState', 'BackfillScheduler',
    'BackfillRunner', 'SelfHealService', 'SelfHealReconciler',
    'NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
    'QueryIndexReader', 'QueryInMemoryIndex', 'QuerySqlIndex',
    'QueryCollection', 'CacheStore', 'CacheInMemoryStore', 'CacheWpStore',
    'CacheGenerations', 'CacheSqlGenerations', 'CacheInMemoryGenerations',
    'CacheDegraded', 'CacheCatalog', 'RateLimitStore', 'RateLimitSqlStore',
    'RateLimitInMemoryStore', 'RateLimit', 'RestCatalogEndpoint',
    'CatalogWiring'] as $class) {
    require_once $src . 'Catalog/' . $class . '.php';
}
require_once $src . 'Migration/Registry.php';
require_once $src . 'Security/StoreApiPriceGuard.php';

/** In-memory product source (same shape as builder A's fake). */
final class Phase3EFakeSource implements IndexSource
{
    /** @var array<int,array<string,mixed>> */
    public array $products = [];

    public function product(int $productId): ?array
    {
        return $this->products[$productId] ?? null;
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        $ids = [];
        foreach ($this->products as $id => $p) {
            if ($id > $cursor && 'publish' === ($p['status'] ?? '')) {
                $ids[] = $id;
            }
        }
        sort($ids);
        return array_slice($ids, 0, $limit);
    }

    public function publishedCount(): int
    {
        return count(array_filter($this->products,
            static fn (array $p): bool => 'publish' === ($p['status'] ?? '')));
    }

    public function parentId(int $productId): int
    {
        return $productId;
    }

    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array
    {
        return [];
    }
}

/** Fake wpdb for registry/rate SQL: records, simulates upserts. */
final class Phase3EFakeWpdb
{
    public string $prefix = 'wp_';
    public string $charset = 'utf8mb4';
    public string $options = 'wp_options';
    /** @var list<string> */
    public array $queries = [];
    /** @var array<string,string> migration id => checksum */
    public array $migrations = [];
    public bool $failQueries = false;
    private int $lastInsertId = 0;
    /** @var array<string,int> */
    private array $buckets = [];

    public function get_charset_collate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public function prepare(string $sql, mixed ...$args): string
    {
        foreach ($args as $arg) {
            $sql = preg_replace('/%[sd]/',
                is_int($arg) ? (string) $arg : "'" . $arg . "'", $sql, 1);
        }
        return $sql;
    }

    public function query(string $sql): int|false
    {
        $this->queries[] = $sql;
        if ($this->failQueries) {
            return false;
        }
        if (str_contains($sql, 'INSERT INTO `wp_jaam_migrations`')
            && 1 === preg_match("/VALUES \('([^']+)', '([0-9a-f]{64})'/", $sql, $m)) {
            $this->migrations[$m[1]] = $m[2];
        }
        if (str_contains($sql, 'jaam_rate_limits')
            && 1 === preg_match("/VALUES \('([0-9a-f]{64})'/", $sql, $m)) {
            $this->buckets[$m[1]] = ($this->buckets[$m[1]] ?? 0) + 1;
            $this->lastInsertId = $this->buckets[$m[1]];
        }
        return 1;
    }

    public function get_var(string $sql): mixed
    {
        if ('SELECT LAST_INSERT_ID()' === $sql) {
            return $this->lastInsertId;
        }
        if (str_contains($sql, 'jaam_migrations')
            && 1 === preg_match("/migration_id = '([^']+)'/", $sql, $m)) {
            return $this->migrations[$m[1]] ?? null;
        }
        return null;
    }

    public function get_col(string $sql): array
    {
        return ['product_id']; // columns exist: no ALTER in unit fake
    }
}

/**
 * Phase-3 integration E: A/B/C seams really closed — Persian
 * index tokens meet Latin query tokens through the one governing
 * Normalizer, DTOs flow index -> REST, the inquiry price guard
 * holds on catalog REST output, rate limits fail closed until
 * the registry creates their table, cache generations bump only
 * on real index writes, and the bootstrap wiring is present.
 */
final class Phase3ETest extends TestCase
{
    /** @param array<string,mixed> $o @return array<string,mixed> */
    private function product(int $id, string $title, array $o = []): array
    {
        return array_merge([
            'id' => $id, 'slug' => 'p-' . $id,
            'url' => 'https://example.test/p/' . $id, 'title' => $title,
            'short_name' => '', 'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SKU-' . $id,
            'price' => 10000000 + $id, 'regular_price' => 12000000 + $id,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => ['src' => 'https://example.test/' . $id . '.jpg',
                        'srcset' => '', 'alt' => 'x'],
            'rating_avg' => 4.0, 'rating_count' => 3, 'total_sales' => $id,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [['id' => 10, 'slug' => 'mobile',
                'name' => 'موبایل', 'ancestors' => []]],
            'attributes' => [], 'brand_terms' => [], 'manual_brand' => null,
            'colors_meta' => [], 'specs_meta' => [], 'warranty' => '',
            'included_items' => [], 'variations' => [],
        ], $o);
    }

    /**
     * Wire A+B exactly as CatalogWiring does (Normalizer::tokens
     * injected, onChange bumps generations), index the fixture,
     * and hand back every seam object.
     *
     * @return array<string,mixed>
     */
    private function wired(): array
    {
        $source = new Phase3EFakeSource();
        $source->products = [
            1 => $this->product(1, 'گوشی موبایل اپل آیفون ۱۷ ظرفیت ۲۵۶ گیگ'),
            2 => $this->product(2, 'گوشی سامسونگ گلکسی S26 اولترا'),
            3 => $this->product(3, 'گوشی پوکو X8 پرو'),
            4 => $this->product(4, 'لپ‌تاپ مک‌بوک ایر MRYQ3',
                ['inquiry' => true, 'price' => 987654321,
                 'regular_price' => 987654321]),
        ];
        $db = new IndexInMemoryDb();
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $config = static fn (): array => [];
        $service = new IndexService($db, $source, $config,
            Normalizer::tokens(...), null,
            static function (int $id) use ($cache): void {
                $cache->bumpCoalesced(['all'], ['count', 'price', 'search']);
            });
        foreach (array_keys($source->products) as $id) {
            self::assertSame('written',
                $service->writer()->indexProduct($id, []), 'index ' . $id);
        }
        // A index rows -> B in-memory index shape (the SQL reader
        // reads the same three tables in production).
        $rows = [];
        foreach ($db->rows as $id => $row) {
            $tokens = [];
            foreach ($db->tokens[$id] ?? [] as $t) {
                $tokens[$t['token_type']][] = $t['token'];
            }
            $facets = [];
            foreach ($db->facets[$id] ?? [] as $f) {
                $facets[] = ['key' => $f['facet_key'],
                    'value' => $f['facet_value'],
                    'label' => $f['facet_label'],
                    'numeric' => $f['numeric_value']];
            }
            $rows[] = $row + ['tokens' => $tokens, 'facets' => $facets];
        }
        $query = new QueryCollection(new QueryInMemoryIndex($rows), $cache);
        $dtos = new DtoCatalogProvider($source, $service->adapter(),
            $config, static fn (string $k): int => 1,
            static fn (int $id): ?array => ['slug' => 'mobile',
                'url' => 'https://example.test/c/mobile',
                'name' => 'موبایل', 'image_key' => null],
            $service->selfHeal());
        $endpoint = new RestCatalogEndpoint(new QueryParams(), $query,
            $dtos, new RateLimit(new RateLimitInMemoryStore()), 4);
        return ['source' => $source, 'db' => $db, 'service' => $service,
                'cache' => $cache, 'generations' => $generations,
                'query' => $query, 'dtos' => $dtos, 'endpoint' => $endpoint];
    }

    public function testPersianIndexMeetsLatinQueryProbes(): void
    {
        $w = $this->wired();
        $probes = ['iphone17' => 1, 'ایفون ۱۷' => 1, 'گلکسی' => 2,
                   'samsung' => 2, 'پوکو' => 3, 'مک بوک' => 4];
        foreach ($probes as $q => $expectedId) {
            $res = $w['endpoint']->handle(
                ['context' => 'search', 'q' => $q],
                ['REMOTE_ADDR' => '127.0.0.1'], null);
            self::assertSame(200, $res['status'], $q);
            $items = $res['body']['data']['items'];
            self::assertCount(1, $items, 'probe ' . $q . ' exactly one');
            self::assertSame($expectedId, $items[0]['id'], 'probe ' . $q);
        }
        // Index tokens are canonical Latin, not raw Persian spellings.
        $titleTokens = array_column(
            array_filter($w['db']->tokens[2],
                static fn ($t) => 'title' === $t['token_type']), 'token');
        self::assertContains('galaxy', $titleTokens);
        self::assertContains('samsung', $titleTokens);
    }

    public function testDtoFlowsIndexToRestAndInquiryPriceNeverLeaks(): void
    {
        $w = $this->wired();
        self::assertInstanceOf(RestDtoProvider::class, $w['dtos']);
        $res = $w['endpoint']->handle(
            ['context' => 'catalog', 'per_page' => '24'],
            ['REMOTE_ADDR' => '127.0.0.1'], null);
        self::assertSame(200, $res['status']);
        $items = $res['body']['data']['items'];
        self::assertCount(4, $items);
        $byId = array_column($items, null, 'id');
        self::assertSame(10000001, $byId[1]['price']['price_toman'] ?? null);
        // Inquiry product: every price field null, stored price
        // absent from the whole encoded response.
        self::assertTrue($byId[4]['price']['is_inquiry']);
        self::assertNull($byId[4]['price']['price_toman']);
        self::assertNull($byId[4]['price']['regular_price_toman']);
        self::assertNull($w['db']->rows[4]['price_min']);
        self::assertStringNotContainsString('987654321',
            (string) json_encode($res['body']));
        // Guard also nulls a deliberately leaking DTO.
        $leaking = $byId[4];
        $leaking['price']['price_toman'] = 987654321;
        $guarded = RestCatalogEndpoint::guardPrice($leaking);
        self::assertNull($guarded['price']['price_toman']);
    }

    public function testRateLimitFailsClosedUntilTableExistsThenCounts(): void
    {
        $wpdb = new Phase3EFakeWpdb();
        $wpdb->failQueries = true; // jaam_rate_limits not created yet
        $rate = new RateLimit(new RateLimitSqlStore($wpdb));
        $denied = $rate->check('search', ['REMOTE_ADDR' => '1.2.3.4'], null);
        self::assertFalse($denied['allowed']);
        self::assertTrue($denied['failed'], 'fail-closed, not fail-open');

        $wpdb->failQueries = false; // registry created the table
        $allowed = $rate->check('search', ['REMOTE_ADDR' => '1.2.3.4'], null);
        self::assertTrue($allowed['allowed']);
        // Search IP limit is 60/min (00/04 §5.4): the 61st is 429.
        $last = $allowed;
        for ($i = 0; $i < 60; $i++) {
            $last = $rate->check('search', ['REMOTE_ADDR' => '1.2.3.4'], null);
        }
        self::assertFalse($last['allowed']);
        self::assertFalse($last['failed']);
    }

    public function testRegistryStepsIdempotentAndChecksumMismatchStops(): void
    {
        $wpdb = new Phase3EFakeWpdb();
        $first = Registry::run($wpdb);
        self::assertTrue($first['ok']);
        self::assertSame(['20261218_001_catalog_index',
            '20261218_002_rate_limits', '20261218_003_cache_generations',
            '20261218_004_transient_ledger',
            '20261219_005_landings', '20261219_006_sessions_idempotency',
            '20261219_007_orders'], $first['applied']); // +phase 6 A/C
        $ddl = implode("\n", $wpdb->queries);
        foreach (['jaam_catalog_index', 'jaam_catalog_tokens',
                  'jaam_catalog_facets', 'jaam_rate_limits',
                  'jaam_cache_generations', 'jaam_transient_ledger', 'jaam_landings',
                  'jaam_sessions', 'jaam_idempotency',
                  'jaam_order_tracking', 'jaam_notification_claims',
                  'jaam_migrations'] as $table) {
            self::assertStringContainsString($table, $ddl);
        }
        self::assertStringContainsString('COLLATE utf8mb4_bin', $ddl,
            'hash column binary collate derived from charset');
        $second = Registry::run($wpdb);
        self::assertTrue($second['ok']);
        self::assertSame([], $second['applied'], 're-run applies zero steps');

        $wpdb->migrations['20261218_002_rate_limits'] = str_repeat('0', 64);
        $drift = Registry::run($wpdb);
        self::assertFalse($drift['ok']);
        self::assertSame('20261218_002_rate_limits', $drift['mismatch']);
    }

    public function testCacheBumpOnlyOnRealWriteNotDedupe(): void
    {
        $w = $this->wired();
        $gen = $w['generations']->current(['all'], ['count'])['all|count'];
        self::assertGreaterThan(0, $gen, 'real writes bumped generations');
        $again = $w['service']->writer()->indexProduct(1, []);
        self::assertSame('skipped', $again, 'dedupe: zero writes');
        self::assertSame($gen,
            $w['generations']->current(['all'], ['count'])['all|count'],
            'dedupe bumped nothing');
    }

    public function testBootstrapWiringPresentAndGuardsUntouched(): void
    {
        $root = dirname(__DIR__, 2);
        $bootstrap = (string) file_get_contents(
            $root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        foreach (['CatalogWiring::register()', 'Registry::run()',
                  'scheduleDailyReconcile()', 'maybeStartBackfill( true )',
                  'BackfillScheduler::unscheduleAll()',
                  "'jaam_rate_limits', 'jaam_cache_generations'",
                  "'jaam_schema_version', 'jaam_catalog_backfill_state'",
                  'is_multisite()'] as $needle) {
            self::assertStringContainsString($needle, $bootstrap, $needle);
        }
        $wiring = (string) file_get_contents($root
            . '/wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php');
        // Fix round 1 wiring contract: typed IndexChange ->
        // onChangeSignal (families from changedFields), daily
        // CacheCleanup, RestBootstrap route registration,
        // batch DTO callables, registry health to endpoint.
        foreach (['Normalizer::tokens(...)', 'rest_api_init',
                  'StoreApiPriceGuard::register()',
                  'new RateLimitSqlStore',
                  'function (IndexChange $change)',
                  '$cache->onChangeSignal($change)',
                  'CacheCleanup::scheduleDaily()',
                  'RestBootstrap::registerCatalog',
                  'productsBatch', 'brandCountsBatch',
                  'categoryCountsBatch', 'Registry::health()',
                  "bumpFamilyAllScopes('count')"] as $needle) {
            self::assertStringContainsString($needle, $wiring, $needle);
        }
        $tools = (string) file_get_contents($root
            . '/wp-content/plugins/jaamstore-core/src/Support/SystemTools.php');
        self::assertStringContainsString('$cache->clearAll()', $tools,
            'clear_cache bumps every scope x family');
        self::assertSame(
            Normalizer::VERSION,
            \JaamStoreCore\Catalog\IndexSchema::INDEX_VERSION,
            'normalizer and index versions stay in lockstep');
    }
}
