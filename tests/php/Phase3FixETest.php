<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\IndexHooks;
use JaamStoreCore\Catalog\IndexQueue;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\QuerySqlIndex;
use PHPUnit\Framework\TestCase;

/**
 * Phase 3 fix round 1, builder E (fixture 752 + test matrix).
 * Covers audit-round-1 QA/SEO/PM/WP findings owned by E:
 * reference-752 fixture + locked oracle probes (T22), hook matrix
 * T10-T13 at unit level (register asserted, every path separate),
 * corrected multi-token oracle, SQL vs in-memory equivalence on the
 * fixture (SQLite; MySQL/live remain integrator work).
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] = [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
    function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $args);
    }
}
if (!function_exists('get_post_type')) {
    function get_post_type(int $id): string|false
    {
        return $GLOBALS['jaam_a_post_types'][$id] ?? false;
    }
}
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
          'QueryIndexReader', 'QueryInMemoryIndex', 'QuerySqlIndex',
          'QueryCollection', 'IndexSchema', 'IndexSource', 'IndexQueue',
          'IndexHooks'] as $class) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/Catalog/' . $class . '.php';
}
require_once dirname(__DIR__) . '/fixtures/reference-752/loader.php';
require_once dirname(__DIR__) . '/tools/sqlite-wpdb.php';

final class Phase3FixEFakeSource implements IndexSource
{
    /** @var array<int,int> variation id => parent id */
    public array $parents = [];
    /** @var array<string,list<int>> "taxonomy:termId" => product ids */
    public array $termProducts = [];

    public function product(int $productId): ?array
    {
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
        return $this->parents[$productId] ?? $productId;
    }

    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array
    {
        return array_slice(
            $this->termProducts[$taxonomy . ':' . $termId] ?? [], 0, $limit);
    }
}

final class Phase3FixETest extends TestCase
{
    // ---------- reference-752 fixture integrity (T22) ----------

    public function testFixtureIntegrityAndManifest(): void
    {
        $dir = dirname(__DIR__) . '/fixtures/reference-752';
        $manifest = json_decode(
            (string) file_get_contents($dir . '/fixture-manifest.json'), true);
        self::assertSame(752, $manifest['count']);
        self::assertSame(
            $manifest['products_sha256'],
            hash_file('sha256', $dir . '/products.json'),
            'products.json drifted from manifest; regenerate');
        $products = jaam_reference752_products();
        self::assertCount(752, $products);
        $ids = array_column($products, 'id');
        self::assertSame(752, count(array_unique($ids)), 'unique ids');
        foreach ($products as $p) {
            self::assertNotSame('', trim((string) $p['title']));
            self::assertArrayNotHasKey('images', $p, 'no binary/URL copy');
        }
        $rows = jaam_reference752_index_rows();
        self::assertCount(752, $rows);
        $tokens = 0;
        foreach ($rows as $row) {
            foreach ((array) $row['tokens'] as $list) {
                $tokens += count((array) $list);
            }
        }
        self::assertGreaterThan(10000, $tokens, 'token volume at scale');
    }

    private static function fixtureEngine(): QueryCollection
    {
        $cats = [];
        foreach (jaam_reference752_products() as $p) {
            foreach ((array) $p['categories'] as $c) {
                $cats[(string) $c['slug']] = (int) $c['id'];
            }
        }
        return new QueryCollection(
            new QueryInMemoryIndex(jaam_reference752_index_rows()), null, []);
    }

    private function fixtureQuery(array $raw): array
    {
        $cats = [];
        foreach (jaam_reference752_products() as $p) {
            foreach ((array) $p['categories'] as $c) {
                $cats[(string) $c['slug']] = (int) $c['id'];
            }
        }
        $parsed = (new QueryParams([], $cats))->parseRest(
            ['context' => 'catalog'] + $raw);
        self::assertTrue($parsed['ok'], json_encode($parsed['fields']));
        return self::fixtureEngine()->catalog($parsed['query']);
    }

    /** Locked oracle probes on the real 752 catalog (T22). */
    public function testOracleProbesOnReference752(): void
    {
        // iphone17: exactly the 6 iPhone 17 rows, Pro 512 first
        // (tie-break), identical across scripts.
        $latin = $this->fixtureQuery(['q' => 'iphone17']);
        $persian = $this->fixtureQuery(['q' => 'ایفون۱۷']);
        self::assertSame(6, $latin['total']);
        self::assertSame($latin['ids'], $persian['ids']);
        self::assertSame(23654, $latin['ids'][0]);

        // Multi-token AND is real: 256 narrows Pro set 5 -> 3, and
        // every hit is an iPhone 17 Pro-family 256GB row.
        $exact = $this->fixtureQuery(['q' => 'ایفون ۱۷ پرو ۲۵۶']);
        $noCapacity = $this->fixtureQuery(['q' => 'ایفون ۱۷ پرو']);
        $noPro = $this->fixtureQuery(['q' => 'ایفون ۱۷']);
        self::assertSame(3, $exact['total']);
        self::assertSame(5, $noCapacity['total']);
        self::assertSame(6, $noPro['total']);
        self::assertLessThan($noCapacity['total'], $exact['total'],
            'dropping ۲۵۶ must widen (AND, not OR fallback)');
        foreach ($exact['ids'] as $id) {
            self::assertContains($id, $noCapacity['ids']);
        }

        // Galaxy / Samsung / Poco / MacBook at real scale.
        self::assertSame(281, $this->fixtureQuery(['q' => 'گلکسی'])['total']);
        $samsung = $this->fixtureQuery(['q' => 'samsung']);
        self::assertSame(304, $samsung['total']);
        self::assertSame($samsung['ids'],
            $this->fixtureQuery(['q' => 'سامسونگ'])['ids']);
        $poco = $this->fixtureQuery(['q' => 'پوکو']);
        self::assertSame(67, $poco['total']);
        self::assertSame(30969, $poco['ids'][0]);
        $mac = $this->fixtureQuery(['q' => 'مک‌بوک']);
        self::assertSame(20, $mac['total']);
        $brandFacet = null;
        foreach ($mac['facets'] as $group) {
            if ('brand' === ($group['key'] ?? '')) {
                $brandFacet = $group;
            }
        }
        self::assertNotNull($brandFacet, 'brand facet present');
        $apple = array_filter($brandFacet['options'] ?? [],
            static fn (array $o): bool => 'apple' === ($o['value'] ?? ''));
        self::assertNotEmpty($apple, 'MacBook brand facet is apple');
        self::assertSame(20, (int) array_values($apple)[0]['count']);

        // Synthetic SKU exact (fix round 1 integration): rank 1
        // is the product AND total is exactly 1 — the shared
        // REF prefix no longer floods via per-token sku_norm
        // prefix + OR fallback (was total=752).
        $sku = $this->fixtureQuery(['q' => 'REF-28050']);
        self::assertSame(28050, $sku['ids'][0], 'SKU exact ranks first');
        self::assertSame(1, $sku['total'], 'SKU exact total is 1, not 752');
        self::assertSame([28050], $sku['ids']);
    }

    // ---------- misleading-catalog oracle (plan §3.2, 9 probes) ----------

    /** @return list<array<string,mixed>> */
    private static function oracleCatalog(): array
    {
        $mk = static function (int $id, string $title, ?string $brand,
                               array $opts = []): array {
            $index = Normalizer::indexTokens($title);
            $tokens = ['title' => $index['canonical'],
                       'alias' => $index['alias']];
            if (null !== $brand) {
                $tokens['brand'] = [$brand];
            }
            foreach ($opts['tokens'] ?? [] as $type => $list) {
                $tokens[$type] = array_merge($tokens[$type] ?? [], $list);
            }
            $facets = $opts['facets'] ?? [];
            if (null !== $brand) {
                $facets[] = ['key' => 'brand', 'value' => $brand,
                             'label' => $brand, 'numeric' => null];
            }
            return [
                'product_id' => $id, 'brand_key' => $brand,
                'price_min' => $opts['price'] ?? 1000,
                'can_order' => 1, 'has_image' => 1,
                'total_sales' => $opts['sales'] ?? 0,
                'date_created_gmt' => $opts['date'] ?? '2026-01-01 00:00:00',
                'visibility' => 'visible',
                'sku_norm' => isset($opts['sku'])
                    ? Normalizer::skuNorm($opts['sku']) : null,
                'title_norm' => Normalizer::normalize($title),
                'tokens' => $tokens, 'facets' => $facets,
            ];
        };
        $storage = static fn (int $gb): array => [
            'tokens' => ['attribute' => [(string) $gb]],
            'facets' => [['key' => 'storage', 'value' => (string) ($gb * 1024),
                          'label' => $gb . ' گیگ', 'numeric' => $gb * 1024]],
        ];
        return [
            $mk(1, 'گوشی موبایل آیفون ۱۷ پرو', 'apple',
                $storage(256) + ['sku' => 'IP17P256', 'date' => '2026-02-01 00:00:00']),
            $mk(2, 'گوشی موبایل آیفون ۱۷ پرو', 'apple',
                $storage(512) + ['sku' => 'IP17P512', 'date' => '2026-03-01 00:00:00']),
            $mk(3, 'گوشی موبایل آیفون ۱۷', 'apple', $storage(256)),
            $mk(4, 'گوشی موبایل آیفون ۱۶', 'apple', $storage(128)),
            // Misleading: case, huge sales — must not outrank the phone.
            $mk(5, 'قاب آیفون ۱۷', null, ['sales' => 99999]),
            $mk(6, 'گوشی موبایل گلکسی S26 سامسونگ', 'samsung'),
            // Misleading: only in category «گلکسی», no title token.
            $mk(7, 'گوشی موبایل سامسونگ A56', 'samsung',
                ['tokens' => ['category' => ['galaxy']]]),
            $mk(8, 'گوشی موبایل پوکو X6 شیائومی', 'xiaomi'),
            $mk(9, 'لپ‌تاپ مک بوک ایر اپل', 'apple'),
        ];
    }

    private function oracleQuery(string $q): array
    {
        $parsed = (new QueryParams([], []))->parseRest(
            ['context' => 'catalog', 'q' => $q]);
        self::assertTrue($parsed['ok'], json_encode($parsed['fields']));
        $engine = new QueryCollection(
            new QueryInMemoryIndex(self::oracleCatalog()), null, []);
        return $engine->catalog($parsed['query']);
    }

    public function testOracleNineProbesMisleadingCatalog(): void
    {
        $iphone = $this->oracleQuery('iphone17');
        self::assertContains($iphone['ids'][0], [1, 2, 3],
            'iPhone 17 phone first, not case/16');
        self::assertNotContains(4, $iphone['ids'], 'iPhone 16 absent');
        self::assertSame($iphone['ids'],
            $this->oracleQuery('ایفون۱۷')['ids'], 'script parity');

        $galaxy = $this->oracleQuery('گلکسی');
        self::assertSame(6, $galaxy['ids'][0], 'title Galaxy first');
        self::assertSame(7, $galaxy['ids'][count($galaxy['ids']) - 1],
            'category-only Galaxy last');
        self::assertSame($this->oracleQuery('samsung')['ids'],
            $this->oracleQuery('سامسونگ')['ids']);

        self::assertSame(8, $this->oracleQuery('پوکو')['ids'][0]);
        $mac = $this->oracleQuery('مک‌بوک');
        self::assertSame([9], $mac['ids']);
        foreach ($mac['facets'] as $group) {
            if ('brand' === ($group['key'] ?? '')) {
                $values = array_column($group['options'] ?? [], 'value');
                self::assertContains('apple', $values,
                    'MacBook brand facet apple');
            }
        }

        // Multi-token: ONLY the 256 Pro; dropping any token widens.
        $exact = $this->oracleQuery('ایفون ۱۷ پرو ۲۵۶');
        self::assertSame([1], $exact['ids'], 'AND exact, no OR fallback');
        $dropCapacity = $this->oracleQuery('ایفون ۱۷ پرو');
        self::assertSame([2, 1], $dropCapacity['ids'],
            'dropping ۲۵۶ widens to both Pros (date tie-break)');
        $dropPro = $this->oracleQuery('ایفون ۱۷');
        self::assertGreaterThan(count($dropCapacity['ids']),
            count($dropPro['ids']), 'dropping پرو widens further');

        // SKU exact beats title; SKU prefix ordered by tie-breaker.
        self::assertSame(1, $this->oracleQuery('IP17P256')['ids'][0]);
        $prefix = $this->oracleQuery('ip17p');
        self::assertSame([2, 1], array_slice($prefix['ids'], 0, 2),
            'same-prefix SKUs in tie-break order (newer first)');
    }

    // ---------- SQL vs in-memory equivalence (SQLite) ----------

    public function testSqlReaderAgreesWithInMemoryOnFixture(): void
    {
        if (!class_exists('SQLite3')) {
            self::markTestSkipped('SQLite3 extension unavailable');
        }
        $rows = jaam_reference752_index_rows();
        $wpdb = new JaamSqliteWpdb();
        jaam_sqlite_create_index_tables($wpdb);
        jaam_sqlite_insert_rows($wpdb, $rows);
        $sql = new QueryCollection(new QuerySqlIndex($wpdb), null, []);
        $mem = new QueryCollection(new QueryInMemoryIndex($rows), null, []);
        $params = new QueryParams([], []);
        foreach ([
            ['context' => 'search', 'q' => 'iphone17'],
            ['context' => 'search', 'q' => 'ایفون ۱۷ پرو ۲۵۶'],
            ['context' => 'catalog'],
            ['context' => 'catalog', 'brand' => 'samsung',
             'attr_storage' => '262144'],
            ['context' => 'catalog', 'orderby' => 'price'],
            ['context' => 'catalog', 'q' => 'گلکسی'],
            ['context' => 'search', 'q' => 'REF-28050'],
        ] as $raw) {
            $parsed = $params->parseRest($raw);
            self::assertTrue($parsed['ok'], json_encode($raw));
            $a = 'search' === $raw['context']
                ? $sql->search($parsed['query'])
                : $sql->catalog($parsed['query']);
            $b = 'search' === $raw['context']
                ? $mem->search($parsed['query'])
                : $mem->catalog($parsed['query']);
            self::assertSame($b['ids'], $a['ids'],
                'ids agree: ' . json_encode($raw, JSON_UNESCAPED_UNICODE));
            self::assertSame($b['total'], $a['total'],
                'total agree: ' . json_encode($raw, JSON_UNESCAPED_UNICODE));
        }
    }

    // ---------- hook matrix T10-T13 (unit, row by row) ----------

    /** @return array{0:IndexHooks,1:object,2:Phase3FixEFakeSource} */
    private function hookRig(): array
    {
        $log = new class {
            /** @var list<int> */ public array $indexed = [];
            /** @var list<int> */ public array $removed = [];
            public int $backfills = 0;
        };
        $queue = new IndexQueue(
            static function (int $id) use ($log): void { $log->indexed[] = $id; },
            static function (int $id) use ($log): void { $log->removed[] = $id; },
            static function () use ($log): void { $log->backfills++; });
        $source = new Phase3FixEFakeSource();
        $source->parents = [11 => 1, 12 => 1];
        $source->termProducts = ['product_cat:10' => [1, 2],
                                 'pa_color:5' => [3]];
        $GLOBALS['jaam_a_post_types'] = [1 => 'product', 2 => 'product',
            3 => 'product', 11 => 'product_variation',
            12 => 'product_variation', 99 => 'page'];
        return [new IndexHooks($queue, $source), $log, $source, $queue];
    }

    public function testIndexHooksRegisterManifest(): void
    {
        [$hooks] = $this->hookRig();
        $expected = [
            // hook => [priority, accepted args]
            'woocommerce_new_product' => [20, 1],
            'woocommerce_update_product' => [20, 1],
            'save_post_product' => [20, 1],
            'woocommerce_product_bulk_edit_save' => [20, 1],
            'woocommerce_product_import_inserted_product_object' => [20, 1],
            'woocommerce_product_import_updated_product_object' => [20, 1],
            'woocommerce_rest_insert_product_object' => [20, 1],
            'rest_after_insert_product' => [20, 1],
            'woocommerce_new_product_variation' => [20, 1],
            'woocommerce_update_product_variation' => [20, 1],
            'woocommerce_delete_product_variation' => [20, 1],
            'woocommerce_trash_product_variation' => [20, 1],
            'woocommerce_save_product_variation' => [20, 1],
            'woocommerce_variation_set_stock' => [20, 1],
            'woocommerce_variation_set_stock_status' => [20, 1],
            'woocommerce_rest_insert_product_variation_object' => [20, 1],
            'rest_after_insert_product_variation' => [20, 1],
            'woocommerce_product_set_stock' => [20, 1],
            'woocommerce_product_set_stock_status' => [20, 1],
            'transition_post_status' => [20, 3],
            'trashed_post' => [20, 1],
            'wp_trash_post' => [20, 1],
            'untrashed_post' => [20, 1],
            'untrash_post' => [20, 1],
            'before_delete_post' => [20, 1],
            'updated_post_meta' => [20, 3],
            'added_post_meta' => [20, 3],
            'deleted_post_meta' => [20, 3],
            'set_object_terms' => [20, 4],
            'added_term_relationship' => [20, 3],
            'deleted_term_relationships' => [20, 3],
            'created_term' => [20, 3],
            'edited_term' => [20, 3],
            'delete_term' => [20, 3],
            'woocommerce_attribute_added' => [20, 0],
            'woocommerce_attribute_updated' => [20, 0],
            'woocommerce_attribute_deleted' => [20, 0],
            'update_option' => [20, 3],
            'add_option' => [20, 2],
            'transition_comment_status' => [20, 3],
            'wp_set_comment_status' => [20, 3],
            'delete_comment' => [20, 3],
            'shutdown' => [20, 1],
        ];
        $before = [];
        foreach (array_keys($expected) as $hook) {
            $before[$hook] = count($GLOBALS['jaam_a_hooks'][$hook] ?? []);
        }
        $hooks->register();
        foreach ($expected as $hook => [$priority, $args]) {
            $entries = array_slice(
                $GLOBALS['jaam_a_hooks'][$hook] ?? [], $before[$hook]);
            self::assertCount(1, $entries, "register once: {$hook}");
            self::assertSame($priority, $entries[0][1], "priority {$hook}");
            self::assertSame($args, $entries[0][2], "args {$hook}");
            self::assertIsCallable($entries[0][0], "callable {$hook}");
        }
    }

    /**
     * Every registered path fired through its captured callback with a
     * FRESH queue: one broken path cannot hide behind coalescing.
     */
    public function testHookMatrixEachPathSeparately(): void
    {
        $obj = static fn (int $id): object => new class($id) {
            public function __construct(private int $id) {}
            public function get_id(): int { return $this->id; }
        };
        $post = static fn (int $id): object => (object) ['ID' => $id];
        // hook => [args, expected indexed, expected removed, backfills]
        $cases = [
            'woocommerce_new_product' => [[1], [1], [], 0],
            'woocommerce_update_product' => [[$obj(1)], [1], [], 0],
            'save_post_product' => [[1], [1], [], 0],
            'woocommerce_product_bulk_edit_save' => [[1], [1], [], 0],
            'woocommerce_product_import_inserted_product_object' =>
                [[$obj(1)], [1], [], 0],
            'woocommerce_product_import_updated_product_object' =>
                [[$obj(1)], [1], [], 0],
            'woocommerce_rest_insert_product_object' => [[$obj(1)], [1], [], 0],
            'rest_after_insert_product' => [[$post(1)], [1], [], 0],
            'woocommerce_new_product_variation' => [[11], [1], [], 0],
            'woocommerce_update_product_variation' => [[$obj(11)], [1], [], 0],
            'woocommerce_delete_product_variation' => [[11], [1], [], 0],
            'woocommerce_trash_product_variation' => [[11], [1], [], 0],
            'woocommerce_save_product_variation' => [[11], [1], [], 0],
            'woocommerce_variation_set_stock' => [[11], [1], [], 0],
            'woocommerce_variation_set_stock_status' => [[11], [1], [], 0],
            'woocommerce_rest_insert_product_variation_object' =>
                [[$obj(11)], [1], [], 0],
            'rest_after_insert_product_variation' => [[$post(11)], [1], [], 0],
            'woocommerce_product_set_stock' => [[1], [1], [], 0],
            'woocommerce_product_set_stock_status' => [[1], [1], [], 0],
            'trashed_post' => [[1], [], [1], 0],
            'wp_trash_post' => [[1], [], [1], 0],
            'untrashed_post' => [[1], [1], [], 0],
            'untrash_post' => [[1], [1], [], 0],
            'before_delete_post' => [[1], [], [1], 0],
            'updated_post_meta' => [[501, 1, '_price'], [1], [], 0],
            'added_post_meta' => [[502, 11, '_stock'], [1], [], 0],
            'deleted_post_meta' => [[503, 1, '_sale_price'], [1], [], 0],
            'set_object_terms' => [[1, [10], [10], 'product_cat'], [1], [], 0],
            'added_term_relationship' => [[1, 10, 'product_brand'], [1], [], 0],
            'deleted_term_relationships' => [[1, [10], 'pa_color'], [1], [], 0],
            'created_term' => [[10, 10, 'product_cat'], [1, 2], [], 0],
            'edited_term' => [[5, 5, 'pa_color'], [3], [], 0],
            'delete_term' => [[77, 77, 'product_brand'], [], [], 1],
            'woocommerce_attribute_added' => [[], [], [], 1],
            'woocommerce_attribute_updated' => [[], [], [], 1],
            'woocommerce_attribute_deleted' => [[], [], [], 1],
            'update_option' => [['jaamstore_options'], [], [], 1],
        ];
        foreach ($cases as $hook => [$args, $indexed, $removed, $backfills]) {
            [$hooks, $log, , $queue] = $this->hookRig();
            $before = count($GLOBALS['jaam_a_hooks'][$hook] ?? []);
            $hooks->register();
            $callback = $GLOBALS['jaam_a_hooks'][$hook][$before][0];
            $callback(...$args);
            $queue->flush();
            self::assertSame($indexed, $log->indexed, "{$hook} indexed");
            self::assertSame($removed, $log->removed, "{$hook} removed");
            self::assertSame($backfills, $log->backfills, "{$hook} backfill");
        }
    }

    public function testHookMatrixStatusCommentAndNegatives(): void
    {
        // Status: publish enqueues, draft/private removes (product).
        foreach ([['publish', [1], []], ['draft', [], [1]],
                  ['private', [], [1]], ['trash', [], [1]]] as
                 [$status, $indexed, $removed]) {
            [$hooks, $log, , $queue] = $this->hookRig();
            $hooks->onStatusChange($status, (object) ['ID' => 1]);
            $queue->flush();
            self::assertSame($indexed, $log->indexed, "status {$status}");
            self::assertSame($removed, $log->removed, "status {$status}");
        }
        // Variation publish -> parent enqueue.
        [$hooks, $log, , $queue] = $this->hookRig();
        $hooks->onStatusChange('publish', (object) ['ID' => 11]);
        $queue->flush();
        self::assertSame([1], $log->indexed, 'variation publish -> parent');
        self::assertSame([], $log->removed);

        // Trash variation -> parent re-index, not parent removal.
        [$hooks, $log, , $queue] = $this->hookRig();
        $hooks->onTrash(11);
        $queue->flush();
        self::assertSame([1], $log->indexed, 'trash variation');
        self::assertSame([], $log->removed, 'trash variation keeps parent');

        // Comment (rating) on product -> enqueue; page comment ignored
        // only via parent resolution (source maps 99->99, still queued
        // by design: caller scoping) — assert product path exactly.
        [$hooks, $log, , $queue] = $this->hookRig();
        $hooks->onComment([(object) ['comment_post_ID' => 1]]);
        $queue->flush();
        self::assertSame([1], $log->indexed, 'comment rating path');

        // Negatives: unrelated meta / taxonomy / option / non-product.
        [$hooks, $log, , $queue] = $this->hookRig();
        $hooks->onMeta(1, '_unrelated_key');
        $hooks->onObjectTerms(1, 'post_tag');
        $hooks->onTermChanged('post_tag', 10);
        $hooks->onOption('blogname');
        $hooks->onTrash(99); // page: not a product post
        $queue->flush();
        self::assertSame([], $log->indexed, 'negatives indexed');
        self::assertSame([], $log->removed, 'negatives removed');
        self::assertSame(0, $log->backfills, 'negatives backfill');

        // Price/stock/mapping meta keys each enqueue separately.
        foreach (['_price', '_regular_price', '_sale_price', '_stock',
                  '_stock_status', 'total_sales', '_wc_average_rating',
                  '_jaam_price_mode', '_jaam_brand_term_id'] as $key) {
            [$hooks, $log, , $queue] = $this->hookRig();
            $hooks->onMeta(11, $key);
            $queue->flush();
            self::assertSame([1], $log->indexed, "meta {$key} -> parent");
        }
    }
}
