<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheCleanup;
use JaamStoreCore\Catalog\CacheDegraded;
use JaamStoreCore\Catalog\CacheFreshStore;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Catalog\CacheSqlGenerations;
use JaamStoreCore\Catalog\CacheWpStore;
use JaamStoreCore\Catalog\DtoCatalogProvider;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\IndexDb;
use JaamStoreCore\Catalog\IndexSchema;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RateLimitSqlStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\RestDtoProvider;
use JaamStoreCore\Catalog\SelfHealService;
use PHPUnit\Framework\TestCase;

// Transient / object-cache / scheduler stubs (guarded; a stub
// loaded earlier by another suite wins and these tests adapt by
// asserting on the recorded invalidations / underlying store).
if (!function_exists('get_transient')) {
    function get_transient(string $key)
    {
        // Simulate WP in-request option cache incl. notoptions:
        // a miss is replayed until wp_cache_delete invalidates.
        if (isset($GLOBALS['jaam_fixb_reqcache'][$key])) {
            return $GLOBALS['jaam_fixb_reqcache'][$key];
        }
        $value = $GLOBALS['jaam_test_transients'][$key] ?? false;
        $GLOBALS['jaam_fixb_reqcache'][$key] = $value;
        return $value;
    }
    function set_transient(string $key, $value, int $expiration = 0): bool
    {
        $GLOBALS['jaam_test_transients'][$key] = $value;
        $GLOBALS['jaam_fixb_reqcache'][$key] = $value;
        return true;
    }
    function delete_transient(string $key): bool
    {
        unset($GLOBALS['jaam_test_transients'][$key],
            $GLOBALS['jaam_fixb_reqcache'][$key]);
        return true;
    }
}
if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete(string $key, string $group = ''): bool
    {
        $GLOBALS['jaam_fixb_cache_deletes'][] = $group . '|' . $key;
        if ('options' === $group) {
            // Invalidate transient in-request cache entries.
            foreach (array_keys($GLOBALS['jaam_fixb_reqcache'] ?? []) as $k) {
                if ('_transient_' . $k === $key
                    || '_transient_timeout_' . $k === $key
                    || 'notoptions' === $key || 'alloptions' === $key) {
                    unset($GLOBALS['jaam_fixb_reqcache'][$k]);
                }
            }
        }
        return true;
    }
}
if (!function_exists('wp_using_ext_object_cache')) {
    function wp_using_ext_object_cache(): bool
    {
        return !empty($GLOBALS['jaam_fixb_ext_cache']);
    }
}
if (!function_exists('as_has_scheduled_action')) {
    function as_has_scheduled_action(string $hook, array $args = [], string $group = ''): bool
    {
        return !empty($GLOBALS['jaam_fixb_as_scheduled'][$hook]);
    }
    function as_schedule_recurring_action(int $when, int $interval, string $hook, array $args = [], string $group = '', bool $unique = false): int
    {
        $GLOBALS['jaam_fixb_as_scheduled'][$hook] = true;
        $GLOBALS['jaam_fixb_as_calls'][] = [$when, $interval, $hook, $args, $group];
        return 1;
    }
}

foreach ([
    'NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
    'QueryIndexReader', 'QueryInMemoryIndex', 'QuerySqlIndex',
    'QueryCollection', 'CacheStore', 'CacheFreshStore', 'CacheInMemoryStore',
    'CacheWpStore', 'CacheGenerations', 'CacheSqlGenerations',
    'CacheInMemoryGenerations', 'CacheDegraded', 'CacheCatalog',
    'CacheCleanup', 'RateLimitStore', 'RateLimitSqlStore',
    'RateLimitInMemoryStore', 'RateLimit', 'RestDtoProvider',
    'RestCatalogEndpoint', 'BrandAliases', 'DtoBrand', 'DtoPrice',
    'DtoBadge', 'DtoImage', 'DtoProductCard', 'DtoProductSummary',
    'DtoProductDetail', 'DtoMetaDecoder', 'AttributeCapacity',
    'AttributeMapper', 'BrandResolver', 'DtoProductAdapter',
    'IndexSchema', 'IndexDb', 'IndexSource', 'IndexHash', 'IndexChange',
    'IndexTokenizer', 'IndexBuilder', 'SelfHealService',
    'DtoCatalogProvider',
] as $class) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/Catalog/' . $class . '.php';
}

/** Counting fake wpdb recording every query. */
final class Phase3FixBFakeDb
{
    public string $prefix = 'wp_';
    public string $options = 'wp_options';
    /** @var list<string> */
    public array $queries = [];
    public mixed $getVarResult = '1';
    public mixed $getRowResult = null;
    /** @var list<mixed> */
    public array $getColResult = [];
    /** @var list<array<string, mixed>>|callable */
    public mixed $getResultsResult = [];

    public function prepare(string $sql, mixed ...$args): string
    {
        foreach ($args as $arg) {
            $sql = preg_replace('/%[sd]/', is_int($arg)
                ? (string) $arg : "'" . $arg . "'", $sql, 1);
        }
        return $sql;
    }

    public mixed $queryResult = 1;

    public function query(string $sql): int
    {
        $this->queries[] = $sql;
        return is_callable($this->queryResult)
            ? ($this->queryResult)($sql) : $this->queryResult;
    }

    public function get_var(string $sql): mixed
    {
        $this->queries[] = $sql;
        return is_callable($this->getVarResult)
            ? ($this->getVarResult)($sql) : $this->getVarResult;
    }

    public function get_row(string $sql): mixed
    {
        $this->queries[] = $sql;
        return $this->getRowResult;
    }

    public function get_col(string $sql): array
    {
        $this->queries[] = $sql;
        return $this->getColResult;
    }

    public function get_results(string $sql, mixed $mode = null): array
    {
        $this->queries[] = $sql;
        return is_callable($this->getResultsResult)
            ? ($this->getResultsResult)($sql)
            : $this->getResultsResult;
    }
}

/** Counting IndexDb: rowMeta vs rowMetaMany calls. */
final class Phase3FixBCountingDb implements IndexDb
{
    public int $rowMetaCalls = 0;
    public int $rowMetaManyCalls = 0;

    public function rowMeta(int $productId): ?array
    {
        $this->rowMetaCalls++;
        return ['source_hash' => 'h', 'index_version' => IndexSchema::INDEX_VERSION];
    }

    public function rowMetaMany(array $ids): array
    {
        $this->rowMetaManyCalls++;
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['source_hash' => 'h',
                'index_version' => IndexSchema::INDEX_VERSION];
        }
        return $out;
    }

    public function writeProduct(array $row, array $tokens, array $facets): void
    {
    }

    public function deleteProduct(int $productId): void
    {
    }

    public function countRows(): int
    {
        return 0;
    }

    public function idsAfter(int $cursor, int $limit): array
    {
        return [];
    }
}

/** Counting single-product source (must stay unused in batch path). */
final class Phase3FixBCountingSource implements IndexSource
{
    public int $productCalls = 0;

    public function product(int $productId): ?array
    {
        $this->productCalls++;
        return null;
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        return [];
    }

    public function publishedCount(): int
    {
        return 0;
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

/**
 * Phase 3 fix round 1, builder B: exact cache invalidation,
 * batch DTO (query count locked at per_page=60), stampede fresh
 * reads + shared nested budget, atomic transient ledger +
 * daily cleanup, normalized cache keys, ETag/caps, self-
 * sufficient chips + real suggestion source/global count,
 * degrade/429 body contract, session-rotation rate buckets.
 */
final class Phase3FixBTest extends TestCase
{
    private static function params(): QueryParams
    {
        return new QueryParams(
            ['sim' => ['dual', 'single']],
            ['mobile' => 10, 'laptop' => 20]
        );
    }

    /** @param array<string, mixed> $params */
    private static function query(array $params): array
    {
        $parsed = self::params()->parseRest(['context' => 'catalog'] + $params);
        self::assertTrue($parsed['ok'], json_encode($parsed['fields']));
        return $parsed['query'];
    }

    // ---- 1. Exact invalidation ----

    public function testPriceOnlyChangeBumpsOnlyPriceFamily(): void
    {
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $apple = self::query(['brand' => 'apple']);
        $samsung = self::query(['brand' => 'samsung']);
        $appleResult = $cache->resultKey($apple);
        $samsungResult = $cache->resultKey($samsung);
        $appleCountFacet = $cache->facetKey($apple, 'storage');
        $ranged = self::query(['brand' => 'apple', 'min_price' => '5']);
        $rangedFacet = $cache->facetKey($ranged, 'storage');

        $row = ['brand_key' => 'apple', 'category_ids' => [10, 5]];
        $cache->onIndexChange($row, $row, ['price_min', 'price_max']);

        self::assertNotSame($appleResult, $cache->resultKey($apple));
        self::assertSame($samsungResult, $cache->resultKey($samsung));
        // Count facet without price range survives a price change.
        self::assertSame($appleCountFacet, $cache->facetKey($apple, 'storage'));
        // Facet WITH price range refreshes.
        self::assertNotSame($rangedFacet, $cache->facetKey($ranged, 'storage'));
    }

    public function testBrandMoveAndDeleteBumpOldAndNewScopes(): void
    {
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $apple = self::query(['brand' => 'apple']);
        $samsung = self::query(['brand' => 'samsung']);
        $mobile = self::query(['category' => 'mobile']);
        $laptop = self::query(['category' => 'laptop']);
        $keys = [$cache->resultKey($apple), $cache->resultKey($samsung),
            $cache->resultKey($mobile), $cache->resultKey($laptop)];

        // Move apple/mobile -> samsung/laptop.
        $cache->onIndexChange(
            ['brand_key' => 'apple', 'category_ids' => [10]],
            ['brand_key' => 'samsung', 'category_ids' => [20]],
            ['brand_key', 'category_ids']
        );
        self::assertNotSame($keys[0], $cache->resultKey($apple), 'old brand');
        self::assertNotSame($keys[1], $cache->resultKey($samsung), 'new brand');
        self::assertNotSame($keys[2], $cache->resultKey($mobile), 'old category');
        self::assertNotSame($keys[3], $cache->resultKey($laptop), 'new category');

        // Delete/hidden: old scopes bump even though row is gone.
        $before = $cache->resultKey($apple);
        $beforeMobile = $cache->resultKey($mobile);
        $cache->onIndexChange(
            ['brand_key' => 'apple', 'category_ids' => [10]], null, []);
        self::assertNotSame($before, $cache->resultKey($apple));
        self::assertNotSame($beforeMobile, $cache->resultKey($mobile));

        // Dedupe (no changed fields) bumps nothing.
        $stable = $cache->resultKey($apple);
        $row = ['brand_key' => 'apple', 'category_ids' => [10]];
        $cache->onIndexChange($row, $row, []);
        self::assertSame($stable, $cache->resultKey($apple));

        // Title-only bumps search only: count facet without q stays.
        $facet = $cache->facetKey($apple, 'storage');
        $cache->onIndexChange($row, $row, ['title_norm']);
        self::assertSame($facet, $cache->facetKey($apple, 'storage'));
        self::assertSame(['search'],
            CacheCatalog::familiesForChangedFields(['title']));
        self::assertSame(['count', 'price', 'search'],
            CacheCatalog::familiesForChangedFields(['unknown_field']));
    }

    public function testClearAllBumpsEveryScope(): void
    {
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $apple = self::query(['brand' => 'apple']);
        $mobile = self::query(['category' => 'mobile']);
        $all = self::query([]);
        $keys = [$cache->resultKey($apple), $cache->resultKey($mobile),
            $cache->resultKey($all), $cache->facetKey($apple, 'brand')];
        $cache->clearAll();
        self::assertNotSame($keys[0], $cache->resultKey($apple), 'brand scope');
        self::assertNotSame($keys[1], $cache->resultKey($mobile), 'category scope');
        self::assertNotSame($keys[2], $cache->resultKey($all), 'all scope');
        self::assertNotSame($keys[3], $cache->facetKey($apple, 'brand'));
    }

    public function testOnChangeSignalObjectShape(): void
    {
        // Builder A IndexChange shape (public props).
        $generations = new CacheInMemoryGenerations();
        $cache = new CacheCatalog(new CacheInMemoryStore(), $generations);
        $apple = self::query(['brand' => 'apple']);
        $facet = $cache->facetKey($apple, 'storage');
        $result = $cache->resultKey($apple);
        // Fix round 2: onChangeSignal is typed IndexChange.
        $cache->onChangeSignal(new \JaamStoreCore\Catalog\IndexChange(
            1, 'written', ['price'],
            ['brand_key' => 'apple', 'category_ids' => [10, 5]],
            ['brand_key' => 'apple', 'category_ids' => [10, 5]],
            ['all', 'brand:apple', 'category:10', 'category:5']));
        self::assertNotSame($result, $cache->resultKey($apple));
        self::assertSame($facet, $cache->facetKey($apple, 'storage'));
    }

    public function testSqlGenerationsScopesUnionIndex(): void
    {
        $db = new Phase3FixBFakeDb();
        $db->getColResult = ['brand:apple', 'category:10'];
        $generations = new CacheSqlGenerations($db);
        self::assertSame(['all', 'brand:apple', 'category:10'],
            $generations->scopes());
        $sql = implode("\n", $db->queries);
        self::assertStringContainsString('jaam_catalog_index', $sql);
        self::assertStringContainsString('jaam_catalog_facets', $sql);
    }

    // ---- 5. Normalized cache keys ----

    public function testCacheKeyNormalization(): void
    {
        $cache = new CacheCatalog(
            new CacheInMemoryStore(), new CacheInMemoryGenerations());
        $fa = self::query(['q' => 'ایفون ۱۷']);
        $en = self::query(['q' => 'iphone17']);
        $upper = self::query(['q' => 'IPHONE 17']);
        self::assertSame($cache->resultKey($fa), $cache->resultKey($en));
        self::assertSame($cache->resultKey($fa), $cache->resultKey($upper));

        // Facet key independent of page/per_page/orderby/raw q and
        // of its own group's selection.
        $a = self::query(['brand' => 'apple', 'page' => '1',
            'per_page' => '24', 'orderby' => 'price', 'q' => 'ایفون ۱۷']);
        $b = self::query(['brand' => 'samsung', 'page' => '3',
            'per_page' => '60', 'orderby' => 'date', 'q' => 'iphone17']);
        self::assertSame($cache->facetKey($a, 'brand'),
            $cache->facetKey($b, 'brand'));
        // ...but a different other-group filter changes it.
        $c = self::query(['brand' => 'apple', 'attr_storage' => '262144']);
        self::assertNotSame($cache->facetKey($a, 'brand'),
            $cache->facetKey($c, 'brand'));
    }

    // ---- 3. Stampede: fresh poll + shared nested budget ----

    public function testWaiterPollSeesFreshWriteTransient(): void
    {
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_fixb_reqcache'] = [];
        $GLOBALS['jaam_fixb_cache_deletes'] = [];
        $GLOBALS['jaam_fixb_ext_cache'] = false;
        $db = new Phase3FixBFakeDb();
        // Fix round 2: value keys read value+timeout rows in
        // one direct query; the fake serves those rows from the
        // same underlying transient store the holder writes.
        $db->getResultsResult = static function (string $sql): array {
            $rows = [];
            foreach ($GLOBALS['jaam_test_transients'] as $k => $v) {
                $rows[] = ['option_name' => '_transient_' . $k,
                    'option_value' => serialize($v)];
                $rows[] = ['option_name' => '_transient_timeout_' . $k,
                    'option_value' => (string) (time() + 600)];
            }
            return $rows;
        };
        $store = new CacheWpStore($db);
        // First read misses and (in WP) poisons notoptions.
        self::assertNull($store->get('jaam_cat_x'));
        // Holder in another process writes the underlying store.
        $GLOBALS['jaam_test_transients']['jaam_cat_x'] =
            ['data' => 'holder', 'expires' => time() + 600];
        // Fresh read invalidates the option cache and sees it.
        $fresh = $store->getFresh('jaam_cat_x');
        self::assertSame('holder', $fresh['data']);
        // When this suite's recording wp_cache_delete stub is the
        // loaded one, the invalidations are asserted exactly; an
        // earlier suite's stub may win in the full run, where the
        // fresh value above is the behavioural assertion.
        if ([] !== $GLOBALS['jaam_fixb_cache_deletes']) {
            self::assertContains('options|_transient_jaam_cat_x',
                $GLOBALS['jaam_fixb_cache_deletes']);
            self::assertContains('options|notoptions',
                $GLOBALS['jaam_fixb_cache_deletes']);
        }
    }

    public function testNestedRememberSharesWaitBudget(): void
    {
        $store = new CacheInMemoryStore();
        $now = 1000.0;
        $sleeps = 0;
        $cache = new CacheCatalog(
            $store, new CacheInMemoryGenerations(),
            static function () use (&$now): float { return $now; },
            static function (int $us) use (&$now, &$sleeps): void {
                $now += $us / 1000000;
                $sleeps++;
            }
        );
        // Outer + 3 facet keys all lock-held by other holders.
        foreach (['outer', 'facet1', 'facet2', 'facet3'] as $key) {
            $store->add('jaam_lock_' . hash('sha256', $key), 'other', 60);
        }
        $result = $cache->remember('outer', 'catalog',
            static function () use ($cache): array {
                $out = [];
                foreach (['facet1', 'facet2', 'facet3'] as $key) {
                    $out[] = $cache->remember($key, 'catalog',
                        static fn (): string => 'degraded-' . $key);
                }
                return $out;
            });
        self::assertSame(
            ['degraded-facet1', 'degraded-facet2', 'degraded-facet3'], $result);
        // One shared 150ms budget, not 4 x 150ms.
        self::assertLessThanOrEqual(0.160, $now - 1000.0);
        self::assertLessThanOrEqual(16, $sleeps);
    }

    public function testDegradeRateNotBurnedWithoutSlot(): void
    {
        $store = new CacheInMemoryStore();
        $now = 2000.0;
        $cache = new CacheCatalog(
            $store, new CacheInMemoryGenerations(),
            static function () use (&$now): float { return $now; },
            static function (int $us) use (&$now): void { $now += $us / 1000000; }
        );
        $hash = hash('sha256', 'hot');
        $store->add('jaam_lock_' . $hash, 'other', 60);
        for ($i = 0; $i < 4; $i++) {
            $store->add('jaam_deg_' . $hash . '_' . $i, 'x', 60);
        }
        try {
            $cache->remember('hot', 'search', static fn (): string => 'v');
            self::fail('expected CacheDegraded');
        } catch (CacheDegraded) {
        }
        // No slot => rate budget untouched.
        $minute = intdiv(time(), 60);
        self::assertNull($store->get('jaam_deg_rate_' . $hash . '_' . $minute));
        // Free the slots (round 3: 2 best-effort attempts):
        // degrade runs and consumes exactly 1 rate.
        for ($i = 0; $i < 4; $i++) {
            $store->delete('jaam_deg_' . $hash . '_' . $i);
        }
        self::assertSame('v',
            $cache->remember('hot', 'search', static fn (): string => 'v'));
        self::assertSame(1,
            $store->get('jaam_deg_rate_' . $hash . '_' . $minute));
    }

    // ---- 4. Atomic ledger + cleanup + caps ----

    public function testLedgerReserveIsAtomicUnderNamedLock(): void
    {
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_fixb_reqcache'] = [];
        $GLOBALS['jaam_fixb_ext_cache'] = false;
        $db = new Phase3FixBFakeDb();
        $db->getRowResult = (object) ['entries' => 0, 'bytes' => 0,
            'mine' => 0, 'my_bytes' => 0];
        $store = new CacheWpStore($db);
        $store->set('jaam_cat_a', ['data' => 1], 600);
        $sql = $db->queries;
        $lockAt = $insertAt = $releaseAt = null;
        foreach ($sql as $i => $q) {
            if (str_contains($q, 'GET_LOCK')) {
                $lockAt = $i;
            }
            if (str_contains($q, 'INSERT INTO wp_jaam_transient_ledger')) {
                $insertAt = $i;
            }
            if (str_contains($q, 'RELEASE_LOCK')) {
                $releaseAt = $i;
            }
        }
        self::assertNotNull($lockAt);
        self::assertNotNull($insertAt);
        self::assertNotNull($releaseAt);
        self::assertLessThan($insertAt, $lockAt);
        self::assertLessThan($releaseAt, $insertAt);
        self::assertArrayHasKey('jaam_cat_a', $GLOBALS['jaam_test_transients']);

        // Lock denied => refuse to cache, no ledger insert.
        $db2 = new Phase3FixBFakeDb();
        $db2->getVarResult = '0';
        (new CacheWpStore($db2))->set('jaam_cat_b', ['data' => 2], 600);
        self::assertStringNotContainsString('INSERT INTO wp_jaam_transient_ledger',
            implode("\n", $db2->queries));
        self::assertArrayNotHasKey('jaam_cat_b', $GLOBALS['jaam_test_transients']);
    }

    public function testDailyCleanupAndScheduling(): void
    {
        $db = new Phase3FixBFakeDb();
        $db->getRowResult = (object) ['entries' => 7, 'bytes' => 1234];
        $db->getVarResult = '9';
        $report = (new CacheCleanup($db))->run();
        $sql = implode("\n", $db->queries);
        self::assertStringContainsString('jaam_transient_ledger', $sql);
        self::assertStringContainsString('jaam_rate_limits', $sql);
        self::assertStringContainsString('deg\\_rate', $sql);
        self::assertStringContainsString('lock\\_', $sql);
        self::assertSame(7, $report['ledger_entries']);
        self::assertSame(1234, $report['ledger_bytes']);
        self::assertSame(9, $report['generation_scopes']);

        $GLOBALS['jaam_fixb_as_scheduled'] = [];
        $GLOBALS['jaam_fixb_as_calls'] = [];
        self::assertTrue(CacheCleanup::scheduleDaily());
        self::assertSame(CacheCleanup::HOOK,
            $GLOBALS['jaam_fixb_as_calls'][0][2]);
        self::assertSame([], $GLOBALS['jaam_fixb_as_calls'][0][3]);
        self::assertSame('jaamstore-catalog',
            $GLOBALS['jaam_fixb_as_calls'][0][4]);
        // Idempotent: second call does not re-schedule.
        self::assertTrue(CacheCleanup::scheduleDaily());
        self::assertCount(1, $GLOBALS['jaam_fixb_as_calls']);
    }

    public function testLockCapPurgesExpiredBeforeRefusing(): void
    {
        $GLOBALS['jaam_fixb_ext_cache'] = false;
        // Fix round 3 INSERT-first: winner inserts, count
        // 501 > cap purges expired, recount 3 keeps the row.
        $counts = [501, 3];
        $db = new Phase3FixBFakeDb();
        $db->getVarResult = static function (string $sql) use (&$counts): mixed {
            if (str_contains($sql, 'COUNT(*)')) {
                return (string) array_shift($counts);
            }
            return null; // no existing lock row
        };
        $store = new CacheWpStore($db);
        self::assertTrue($store->add('jaam_lock_new', 'token', 5));
        $sql = implode("\n", $db->queries);
        self::assertStringContainsString('DELETE FROM wp_options', $sql);
        self::assertStringContainsString('INSERT IGNORE INTO wp_options', $sql);
        // Still over cap after purge: refuse, delete own row.
        $counts = [501, 501];
        $db2 = new Phase3FixBFakeDb();
        $db2->getVarResult = static function (string $sql) use (&$counts): mixed {
            if (str_contains($sql, 'COUNT(*)')) {
                return (string) array_shift($counts);
            }
            return null;
        };
        self::assertFalse(
            (new CacheWpStore($db2))->add('jaam_lock_new', 'token', 5));
    }

    // ---- 6. Input caps / overflow ----

    public function testPageAndFilterCapsNever500(): void
    {
        $p = self::params();
        $huge = $p->parseRest(['context' => 'catalog',
            'page' => '99999999999999999999999']);
        self::assertFalse($huge['ok']);
        self::assertArrayHasKey('page', $huge['fields']);
        self::assertFalse($p->parseRest(['context' => 'catalog',
            'page' => (string) (QueryParams::MAX_PAGE + 1)])['ok']);
        self::assertTrue($p->parseRest(['context' => 'catalog',
            'page' => (string) QueryParams::MAX_PAGE])['ok']);

        $many = implode(',', array_map(
            static fn (int $i): string => 'color' . $i, range(1, 2000)));
        $parsed = $p->parseRest(['context' => 'catalog', 'attr_color' => $many]);
        self::assertFalse($parsed['ok']);
        self::assertArrayHasKey('attr_color', $parsed['fields']);

        $manyInts = implode(',', range(1, 2000));
        self::assertFalse($p->parseRest(['context' => 'catalog',
            'attr_storage' => $manyInts])['ok']);
        // Page URL is lenient: huge page dropped to 1, lists sliced.
        $page = $p->parsePage(['page' => '99999999999999999999999',
            'attr_color' => $many]);
        self::assertSame(1, $page['page']);
        self::assertCount(QueryParams::MAX_FILTER_VALUES,
            $page['filters']['color']);
    }

    // ---- 2. Batch DTO: query count locked at per_page=60 ----

    /** @return array<string, mixed> */
    private static function liveProduct(int $id, string $brandTitle): array
    {
        return [
            'id' => $id, 'slug' => 'p' . $id,
            'url' => 'https://example.test/p' . $id,
            'title' => $brandTitle . ' مدل ' . $id,
            'short_name' => '', 'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SKU' . $id,
            'price' => 1000000 + $id, 'regular_price' => null,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => ['src' => 'https://example.test/a.jpg',
                'srcset' => '', 'alt' => 'a'],
            'rating_avg' => 4.0, 'rating_count' => 3, 'total_sales' => 1,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [], 'attributes' => [],
            'brand_terms' => [], 'manual_brand' => null,
            'colors_meta' => [], 'specs_meta' => [],
            'warranty' => '', 'included_items' => [], 'variations' => [],
        ];
    }

    public function testDtoBatchQueryCountPerPage60(): void
    {
        $db = new Phase3FixBCountingDb();
        $source = new Phase3FixBCountingSource();
        $adapter = new DtoProductAdapter();
        $scheduled = [];
        $heal = new SelfHealService($db, $source, $adapter,
            static function (int $id) use (&$scheduled): void {
                $scheduled[] = $id;
            });
        $batchCalls = 0;
        $brandBatchCalls = 0;
        $brandBatchKeys = null;
        $provider = new DtoCatalogProvider(
            $source, $adapter, static fn (): array => [],
            static function (string $key): int {
                throw new RuntimeException('single brand counter must not run');
            },
            null, $heal,
            static function (array $ids) use (&$batchCalls): array {
                $batchCalls++;
                $out = [];
                foreach ($ids as $id) {
                    // Two brands across the 60-card page.
                    $out[$id] = self::liveProduct($id,
                        $id % 2 === 0 ? 'آیفون اپل' : 'گلکسی سامسونگ');
                }
                return $out;
            },
            static function (array $keys) use (&$brandBatchCalls, &$brandBatchKeys): array {
                $brandBatchCalls++;
                $brandBatchKeys = $keys;
                return array_fill_keys($keys, 752);
            }
        );
        $ids = range(1, 60);
        $cards = $provider->cards($ids);
        self::assertCount(60, $cards);
        // Locked query budget for the DTO page, independent of 60:
        // 1 batch product load + 1 rowMetaMany + 1 brand aggregate.
        self::assertSame(1, $batchCalls, 'batch product loads');
        self::assertSame(1, $db->rowMetaManyCalls, 'rowMetaMany');
        self::assertSame(0, $db->rowMetaCalls, 'per-card rowMeta');
        self::assertSame(0, $source->productCalls, 'per-card product()');
        self::assertSame(1, $brandBatchCalls, 'brand aggregate');
        self::assertLessThanOrEqual(2, count($brandBatchKeys));
        self::assertSame(752, $cards[1]['brand']['count']);
        self::assertSame([], $scheduled);

        $summaries = $provider->summaries($ids);
        self::assertCount(60, $summaries);
        self::assertSame(2, $batchCalls);
        self::assertSame(2, $db->rowMetaManyCalls);
        self::assertSame(0, $source->productCalls);
    }

    // ---- 7. Chips + suggestions ----

    /** @return list<array<string, mixed>> */
    private static function chipCatalog(): array
    {
        $mk = static function (int $id, string $title, ?string $brand,
            ?string $label, ?string $source, array $facets): array {
            $index = \JaamStoreCore\Catalog\Normalizer::indexTokens($title);
            return [
                'product_id' => $id, 'brand_key' => $brand,
                'brand_source' => $source, 'price_min' => 1000,
                'can_order' => 1, 'has_image' => 1, 'total_sales' => 0,
                'date_created_gmt' => '2026-01-01 00:00:00',
                'visibility' => 'visible', 'sku_norm' => null,
                'title_norm' => \JaamStoreCore\Catalog\Normalizer::normalize($title),
                'tokens' => ['title' => $index['canonical'],
                    'alias' => $index['alias'],
                    'brand' => null === $brand ? [] : [$brand]],
                'facets' => $facets,
            ];
        };
        $cat = ['key' => 'category', 'value' => '10',
            'label' => 'گوشی موبایل', 'numeric' => null];
        return [
            $mk(1, 'آیفون ۱۷ پرو', 'apple', 'اپل', 'taxonomy',
                [['key' => 'brand', 'value' => 'apple', 'label' => 'اپل',
                    'numeric' => null], $cat]),
            // Same brand, NOT matched by the search below: global
            // count must include it, matched count would not.
            $mk(2, 'مک بوک ایر', 'apple', 'اپل', 'manual',
                [['key' => 'brand', 'value' => 'apple', 'label' => 'اپل',
                    'numeric' => null],
                 ['key' => 'category', 'value' => '20',
                    'label' => 'لپ‌تاپ', 'numeric' => null]]),
            $mk(3, 'آیفون ۱۶', 'apple', 'اپل', 'taxonomy',
                [['key' => 'brand', 'value' => 'apple', 'label' => 'اپل',
                    'numeric' => null], $cat]),
        ];
    }

    public function testChipsSelfSufficientPersianLabels(): void
    {
        $engine = new QueryCollection(
            new QueryInMemoryIndex(self::chipCatalog()), null,
            ['sim' => 'سیم‌کارت']);
        $result = $engine->catalog(self::query([
            'q' => 'آیفون', 'brand' => 'apple', 'category' => 'mobile',
            'min_price' => '100', 'max_price' => '200',
            'attr_color' => 'midnight-blue',
        ]));
        $byKey = [];
        foreach ($result['chips'] as $chip) {
            $byKey[$chip['facet_key']] = $chip;
            // No raw Latin slug / numeric id as a user label.
            self::assertMatchesRegularExpression('/\p{Arabic}/u',
                $chip['label'], json_encode($chip, JSON_UNESCAPED_UNICODE));
        }
        self::assertSame('آیفون', $byKey['q']['value']);
        self::assertSame(['q', 's'],
            QueryCollection::chipRemovalParams($byKey['q']));
        // Category chip value is the slug, removal drops `category`.
        self::assertSame('mobile', $byKey['category']['value']);
        self::assertSame('گوشی موبایل', $byKey['category']['label']);
        self::assertSame(['category'],
            QueryCollection::chipRemovalParams($byKey['category']));
        self::assertSame('100-200', $byKey['price']['value']);
        self::assertSame(['min_price', 'max_price'],
            QueryCollection::chipRemovalParams($byKey['price']));
        self::assertSame(['attr_color'],
            QueryCollection::chipRemovalParams($byKey['color']));
        self::assertSame('اپل', $byKey['brand']['label']);
    }

    public function testSuggestionsRealSourceGlobalCount(): void
    {
        $engine = new QueryCollection(
            new QueryInMemoryIndex(self::chipCatalog()));
        $search = self::params()->parseRest(
            ['context' => 'search', 'q' => 'آیفون'])['query'];
        $result = $engine->search($search);
        $brand = $result['suggestions']['brands'][0];
        self::assertSame('apple', $brand['key']);
        // Global visible+catalog count (3), not matched count (2).
        self::assertSame(3, $brand['count']);
        // Dominant real source (2 taxonomy vs 1 manual).
        self::assertSame('taxonomy', $brand['source']);
        $category = $result['suggestions']['categories'][0];
        self::assertSame(10, $category['id']);
        self::assertSame(2, $category['count']);

        // Provider never invents a source.
        $provider = new DtoCatalogProvider(
            new Phase3FixBCountingSource(), new DtoProductAdapter(),
            static fn (): array => []);
        self::assertSame([], $provider->brandSuggestions([
            ['key' => 'apple', 'label' => 'اپل', 'count' => 3,
                'source' => null],
        ]));
        $ok = $provider->brandSuggestions([
            ['key' => 'apple', 'label' => 'apple', 'count' => 3,
                'source' => 'manual'],
        ]);
        self::assertSame('manual', $ok[0]['source']);
        self::assertSame('اپل', $ok[0]['label']);
        self::assertSame(3, $ok[0]['count']);
    }

    // ---- 6+8. ETag early/short-q, degrade/429 body ----

    private function endpoint(
        ?RateLimit $rate = null,
        ?QueryCollection $engine = null,
        ?RestDtoProvider $dtos = null
    ): RestCatalogEndpoint {
        $dtos ??= new class implements RestDtoProvider {
            public int $summaryCalls = 0;
            public function summaries(array $ids): array
            {
                $this->summaryCalls++;
                $out = [];
                foreach ($ids as $id) {
                    $out[$id] = ['id' => $id, 'title' => 'محصول ' . $id,
                        'price' => ['price_toman' => 1000,
                            'regular_price_toman' => null,
                            'on_sale' => false, 'is_inquiry' => false]];
                }
                return $out;
            }
            public function cards(array $ids): array
            {
                return $this->summaries($ids);
            }
            public function categorySuggestions(array $matched): array
            {
                return [];
            }
            public function brandSuggestions(array $matched): array
            {
                return [];
            }
        };
        $engine ??= new QueryCollection(
            new QueryInMemoryIndex(self::chipCatalog()),
            new CacheCatalog(new CacheInMemoryStore(),
                new CacheInMemoryGenerations()));
        return new RestCatalogEndpoint(self::params(), $engine, $dtos,
            $rate ?? new RateLimit(new RateLimitInMemoryStore()));
    }

    public function testEtagShortQAndEarlyRevalidation(): void
    {
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        $endpoint = $this->endpoint();
        $short = $endpoint->handle(
            ['context' => 'search', 'q' => 'ا'], $server, null);
        self::assertSame(200, $short['status']);
        self::assertArrayHasKey('ETag', $short['headers']);
        self::assertSame('public, s-maxage=60',
            $short['headers']['Cache-Control']);
        $shortAgain = $endpoint->handle(['context' => 'search', 'q' => 'ب'],
            $server, null, $short['headers']['ETag']);
        self::assertSame(304, $shortAgain['status']);

        $first = $endpoint->handle(
            ['context' => 'search', 'q' => 'آیفون'], $server, null);
        self::assertSame(200, $first['status']);
        $etag = $first['headers']['ETag'];
        // Weak, list and * forms all revalidate.
        foreach (['W/' . $etag, '"nope", ' . $etag, '*'] as $header) {
            $again = $endpoint->handle(
                ['context' => 'search', 'q' => 'iphone'], $server, null, $header);
            self::assertSame(304, $again['status'], $header);
        }
        self::assertTrue(RestCatalogEndpoint::etagMatches('W/"x"', '"x"'));
        self::assertFalse(RestCatalogEndpoint::etagMatches('"y"', '"x"'));
    }

    public function testDegradeAnd429BodyRetryAfter(): void
    {
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        // 429 body carries retry_after + seconds in message_fa.
        $rate = new RateLimit(new RateLimitInMemoryStore(), [],
            static fn (): int => 3600);
        $endpoint = $this->endpoint($rate);
        for ($i = 0; $i < 60; $i++) {
            $endpoint->handle(['context' => 'search', 'q' => 'آیفون'],
                $server, null);
        }
        $blocked = $endpoint->handle(
            ['context' => 'search', 'q' => 'آیفون'], $server, null);
        self::assertSame(429, $blocked['status']);
        self::assertSame(60, $blocked['body']['error']['retry_after']);
        self::assertSame('60', $blocked['headers']['Retry-After']);
        self::assertStringContainsString('۶۰',
            $blocked['body']['error']['message_fa']);

        // Degrade: cache lock+slots held, cold key.
        $store = new CacheInMemoryStore();
        $cache = new CacheCatalog($store, new CacheInMemoryGenerations());
        $engine = new QueryCollection(
            new QueryInMemoryIndex(self::chipCatalog()), $cache);
        $endpoint = $this->endpoint(null, $engine);
        $searchQuery = self::params()->parseRest(
            ['context' => 'search', 'q' => 'آیفون'])['query'];
        $key = $cache->resultKey($searchQuery);
        $store->add('jaam_lock_' . hash('sha256', $key), 'other', 60);
        for ($i = 0; $i < 4; $i++) {
            $store->add('jaam_deg_' . hash('sha256', $key) . '_' . $i, 'x', 60);
        }
        $degraded = $endpoint->handle(
            ['context' => 'search', 'q' => 'آیفون'], $server, null);
        self::assertSame(200, $degraded['status']);
        self::assertTrue($degraded['body']['data']['meta']['degraded']);
        self::assertSame(1, $degraded['body']['data']['meta']['retry_after']);
        self::assertArrayHasKey('message_fa',
            $degraded['body']['data']['meta']);
        self::assertSame('private, no-store',
            $degraded['headers']['Cache-Control']);

        $catalogQuery = self::query(['brand' => 'apple']);
        $ckey = $cache->resultKey($catalogQuery);
        $store->add('jaam_lock_' . hash('sha256', $ckey), 'other', 60);
        for ($i = 0; $i < 4; $i++) {
            $store->add('jaam_deg_' . hash('sha256', $ckey) . '_' . $i, 'x', 60);
        }
        $unavailable = $endpoint->handle(
            ['context' => 'catalog', 'brand' => 'apple'], $server, null);
        self::assertSame(503, $unavailable['status']);
        self::assertSame(1, $unavailable['body']['error']['retry_after']);
        self::assertSame('1', $unavailable['headers']['Retry-After']);
    }

    // ---- 9. Session rotation / IPv6 ----

    public function testSessionRotationBoundedByIpAndCombinedBucket(): void
    {
        $limit = new RateLimit(new RateLimitInMemoryStore(), [],
            static fn (): int => 3600);
        $server = ['REMOTE_ADDR' => '203.0.113.7'];
        // Rotating the session cookie every request: the plan IP
        // limit (60 search) still bounds the rotation.
        $allowed = 0;
        for ($i = 0; $i < 70; $i++) {
            if ($limit->check('search', $server, 'rot-' . $i)['allowed']) {
                $allowed++;
            }
        }
        self::assertSame(60, $allowed);
        // Dropping the cookie does not reset the IP bucket either.
        self::assertFalse($limit->check('search', $server, null)['allowed']);

        // Same session from a second IP hits the session bucket;
        // combined ip+session binds session to IP at session limit.
        $limit2 = new RateLimit(new RateLimitInMemoryStore(), [],
            static fn (): int => 3600);
        for ($i = 0; $i < 20; $i++) {
            self::assertTrue($limit2->check('search',
                ['REMOTE_ADDR' => '203.0.113.8'], 'sess')['allowed']);
        }
        self::assertFalse($limit2->check('search',
            ['REMOTE_ADDR' => '203.0.113.9'], 'sess')['allowed']);

        // IPv6 rotation inside one /64 shares the IP bucket.
        self::assertSame(
            RateLimit::bucketIp('2001:db8:1:2::1'),
            RateLimit::bucketIp('2001:db8:1:2:ffff::99'));
        self::assertNotSame(
            RateLimit::bucketIp('2001:db8:1:2::1'),
            RateLimit::bucketIp('2001:db8:1:3::1'));
        self::assertSame('203.0.113.7', RateLimit::bucketIp('203.0.113.7'));
    }

    public function testRateSqlStoreZeroFailsClosedAndCleanup(): void
    {
        $db = new Phase3FixBFakeDb();
        $db->getVarResult = '0';
        $store = new RateLimitSqlStore($db);
        self::assertNull($store->hit(hash('sha256', 'x'), 3600, 60));
        self::assertSame(1, $store->cleanupExpired());
        self::assertStringContainsString(
            'DELETE FROM wp_jaam_rate_limits',
            implode("\n", $db->queries));
    }
}
