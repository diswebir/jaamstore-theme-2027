<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 4, agent C (perf/QA/tooling):
 *  - lazy-tab endpoint unit coverage (audit r4 QA mutation 10:
 *    unknown tab 422 -> 200 stayed green): unknown tab, nonce
 *    failure, no view cap, per-tab forbidden, known tab 200
 *    shape — and proof the render context (revisions query)
 *    is not built for unknown/forbidden/non-tools tabs.
 *  - rowsByIds batched include queries (seo-perf §1 N+1) with
 *    currentRow-identical semantics + single-lookup fallback.
 *  - held reject = one targeted conditional item UPDATE, not
 *    a whole-batch rewrite (seo-perf §12).
 *  - prune chunk magnitudes hard-pinned as literals (QA
 *    mutation 9): batch 100 x 5, history/audit 1000 x 5.
 *  - picker search: sub-minimum query touches no transient;
 *    SKU LIKE scan skipped when title hits fill the cap.
 *  - CSV export chunks concatenate byte-identically.
 *  - search-index description no longer repeats label/key.
 */

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\Panel;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceCsv;
use JaamStoreCore\Pricing\WooPriceRepository;
use JaamStoreCore\Pricing\WpdbPriceBatchStore;
use JaamStoreCore\Pricing\WpdbPriceHistoryStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r4c_root = dirname(__DIR__, 2);
$jaam_r4c_src = $jaam_r4c_root . '/wp-content/plugins/jaamstore-core/src';
foreach ([
    '/Support/ProductSearch.php',
    '/Pricing/PriceBatchStore.php',
    '/Pricing/InMemoryPriceBatchStore.php',
    '/Pricing/WpdbPriceBatchStore.php',
    '/Pricing/PriceHistoryStore.php',
    '/Pricing/InMemoryPriceHistoryStore.php',
    '/Pricing/WpdbPriceHistoryStore.php',
    '/Pricing/PriceHistory.php',
    '/Pricing/PriceMath.php',
    '/Pricing/BulkPriceEditor.php',
    '/Pricing/BulkPriceBatch.php',
    '/Pricing/PriceCsv.php',
    '/Pricing/WooPriceRepository.php',
] as $jaam_r4c_file) {
    require_once $jaam_r4c_src . $jaam_r4c_file;
}
foreach ([
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
] as $jaam_r4c_file) {
    require_once $jaam_r4c_root . $jaam_r4c_file;
}

/* Guarded stubs mirroring Phase2PanelTest/FixRound2DTest seams,
 * so this file also runs standalone. First definition wins. */
if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        $caps = array_merge($GLOBALS['jaam_a_caps'] ?? [], $GLOBALS['jaam_panel_test_caps'] ?? []);
        return in_array($capability, $caps, true);
    }
}
if (!function_exists('check_ajax_referer')) {
    function check_ajax_referer(string $action, $queryArg = false, bool $die = true)
    {
        $given = $_REQUEST['_wpnonce'] ?? '';
        return 'nonce-' . $action === $given ? 1 : false;
    }
}
if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(['success' => true, 'status' => $status, 'data' => $data]));
    }
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(['success' => false, 'status' => $status, 'data' => $data]));
    }
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        $GLOBALS['jaam_r4c_single_lookups'][] = (int) $id;
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        $GLOBALS['jaam_d_product_queries'][] = $args;
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        return (object) ['products' => [], 'total' => 0, 'max_num_pages' => 1];
    }
}

final class FixRound4CFakeProduct
{
    /** @var int[] */
    public array $categoryIds = [];
    /** @var array<string,string> */
    public array $meta = [];

    public function __construct(
        public int $id,
        public string $name = 'محصول',
        public string $sku = 'SKU',
        public string $regular = '1000',
        public string $sale = '',
        public string $type = 'simple',
        public int $parentId = 0,
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_parent_id(): int
    {
        return $this->parentId;
    }

    public function get_meta(string $key): string
    {
        return $this->meta[$key] ?? '';
    }

    /** @return int[] */
    public function get_category_ids(): array
    {
        return $this->categoryIds;
    }

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_sku(): string
    {
        return $this->sku;
    }

    public function get_regular_price(): string
    {
        return $this->regular;
    }

    public function get_sale_price(): string
    {
        return $this->sale;
    }

    public function get_stock_status(): string
    {
        return 'instock';
    }

    public function get_manage_stock(): bool
    {
        return false;
    }

    public function get_status(): string
    {
        return 'publish';
    }

    public function is_type(string $type): bool
    {
        return $this->type === $type;
    }
}

final class FixRound4CFakeWpdb
{
    public string $prefix = 'wp_';
    /** @var string[] */
    public array $queries = [];
    public int $queryResult = 1;

    public function prepare(string $sql, ...$args): string
    {
        foreach ($args as $arg) {
            $sql = preg_replace('/%[sd]/', is_int($arg) ? (string) $arg : "'" . $arg . "'", $sql, 1);
        }
        return $sql;
    }

    public function query(string $sql): int
    {
        $this->queries[] = $sql;
        return $this->queryResult;
    }
}

final class FixRound4CTest extends TestCase
{
    private int $revisionsCalls = 0;

    protected function setUp(): void
    {
        $_POST = [];
        $_REQUEST = [];
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_product_queries'] = [];
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_r4c_single_lookups'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_transient_writes'] = 0;
        $GLOBALS['jaam_test_transient_reads'] = 0;
        $GLOBALS['jaam_search_test_calls'] = [];
        unset($GLOBALS['jaam_search_test_handler'], $GLOBALS['wpdb']);
        $this->revisionsCalls = 0;
        CoreOptions::setDoubleForTests($this->coreDouble());
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        $_POST = [];
        $_REQUEST = [];
        unset($GLOBALS['jaam_search_test_handler']);
        // r19 QA isolation: rowsByIds tests install a
        // jaam_d_products_handler that asserts include
        // batching; leaking it made seed 42424242 red
        // when it landed before the r16 heal tests.
        $GLOBALS['jaam_d_products_handler'] = null;
    }

    /** @return array<string,callable> */
    private function coreDouble(): array
    {
        return [
            'tabs' => static fn () => [
                'identity' => ['label' => 'هویت'],
                'contact' => ['label' => 'تماس'],
                'shop' => ['label' => 'قیمت'],
                'orders' => ['label' => 'اعلان'],
                'tools' => ['label' => 'ابزارها'],
            ],
            'fields' => static fn () => [
                ['key' => 'brand_name', 'type' => 'string', 'label' => 'نام برند', 'tab' => 'identity', 'max_length' => 40],
                ['key' => 'phone', 'type' => 'string', 'label' => 'تلفن', 'tab' => 'contact', 'max_length' => 20],
            ],
            'values' => static fn () => [
                'values' => ['brand_name' => 'جم', 'phone' => '031'],
                'corrupted' => false,
                'warnings' => [],
                'revision_token' => 'token-1',
            ],
            'revision_token' => static fn () => 'token-1',
            'revisions' => function () {
                $this->revisionsCalls++;
                return [['id' => 1, 'tab' => 'identity', 'user' => 'مدیر',
                    'created_at' => '1405-09-26', 'summary' => 'نام برند']];
            },
        ];
    }

    /**
     * Run the lazy-tab endpoint and decode its JSON seam.
     *
     * @return array{success:bool,status:int,data:array<string,mixed>}
     */
    private function callTabEndpoint(string $tab, bool $validNonce = true): array
    {
        $_POST = ['tab' => $tab];
        $_REQUEST = ['_wpnonce' => $validNonce ? 'nonce-jaam_panel' : 'bogus'];
        try {
            Panel::ajaxTabPanel();
            self::fail('endpoint must answer through the JSON seam');
        } catch (RuntimeException $e) {
            self::assertStringStartsWith('json:', $e->getMessage());
            return json_decode(substr($e->getMessage(), 5), true);
        }
    }

    public function testLazyTabUnknownIs422AndBuildsNoContext(): void
    {
        $result = $this->callTabEndpoint('nope');
        self::assertFalse($result['success']);
        self::assertSame(422, $result['status']);
        self::assertSame('tab_unknown', $result['data']['code']);
        self::assertArrayNotHasKey('html', $result['data']);
        self::assertSame(0, $this->revisionsCalls,
            'unknown tab must 422 before revisions/context work');
    }

    public function testLazyTabNonceAndCapFailuresAre403(): void
    {
        $badNonce = $this->callTabEndpoint('contact', false);
        self::assertSame(403, $badNonce['status']);
        self::assertSame('nonce_expired', $badNonce['data']['code']);

        $GLOBALS['jaam_panel_test_caps'] = ['read'];
        $GLOBALS['jaam_a_caps'] = ['read'];
        $noCap = $this->callTabEndpoint('contact');
        self::assertSame(403, $noCap['status']);
        self::assertSame('forbidden', $noCap['data']['code']);
        self::assertSame(0, $this->revisionsCalls);
    }

    public function testLazyTabPerTabForbiddenForPriceOnlySeller(): void
    {
        // Seller with bulk_prices only: shop is viewable, the
        // orders/tools HTML (readonly sensitive values) is not.
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_edit_prices'];
        $GLOBALS['jaam_a_caps'] = ['jaam_edit_prices'];
        $orders = $this->callTabEndpoint('orders');
        self::assertSame(403, $orders['status']);
        self::assertSame('tab_forbidden', $orders['data']['code']);
        $tools = $this->callTabEndpoint('tools');
        self::assertSame(403, $tools['status']);
        self::assertSame('tab_forbidden', $tools['data']['code']);
        self::assertSame(0, $this->revisionsCalls,
            'forbidden tab must not build the tools context');
    }

    public function testLazyTabKnownReturns200ShapeWithoutToolsData(): void
    {
        $result = $this->callTabEndpoint('contact');
        self::assertTrue($result['success']);
        self::assertSame(200, $result['status']);
        self::assertSame('contact', $result['data']['tab']);
        self::assertIsString($result['data']['html']);
        self::assertStringContainsString('data-jaam-tab-form="contact"',
            $result['data']['html']);
        self::assertStringContainsString('تلفن', $result['data']['html']);
        self::assertStringNotContainsString('نام برند', $result['data']['html'],
            'single-tab HTML carries only that tab');
        self::assertSame(0, $this->revisionsCalls,
            'non-tools tab must not pay the revisions query');
    }

    public function testLazyTabToolsStillGetsRevisions(): void
    {
        $result = $this->callTabEndpoint('tools');
        self::assertSame(200, $result['status']);
        self::assertSame(1, $this->revisionsCalls,
            'tools tab keeps its revisions/onboarding data');
    }

    public function testRowsByIdsBatchesIncludeAndParents(): void
    {
        $parent = new FixRound4CFakeProduct(10, 'پدر', 'P', '', '', 'variable');
        $parent->categoryIds = [7];
        $parent->meta['_jaam_price_mode'] = 'inquiry';
        $variation = new FixRound4CFakeProduct(11, 'فرزند', 'P-1', '500', '', 'variation', 10);
        $simple = new FixRound4CFakeProduct(12, 'ساده', 'S-1', '900', '800');
        // 999 exists for single lookup but the batch query
        // never returns it (status outside the editor set):
        // the currentRow fallback must still surface it.
        $outsideBatch = new FixRound4CFakeProduct(999, 'خارج', 'X-9', '700');
        foreach ([$parent, $variation, $simple, $outsideBatch] as $p) {
            $GLOBALS['jaam_d_products'][$p->id] = $p;
        }
        // Batch handler: include queries only; variation parent
        // (10) is deliberately absent from the first answer when
        // only the variation is requested, to force the parent
        // batch. Order of the answer is shuffled on purpose.
        $GLOBALS['jaam_d_products_handler'] = static function (array $args) {
            self::assertArrayHasKey('include', $args, 'rowsByIds must batch, not loop');
            $out = [];
            foreach (array_reverse($args['include']) as $id) {
                if (999 !== $id && isset($GLOBALS['jaam_d_products'][$id])) {
                    $out[] = $GLOBALS['jaam_d_products'][$id];
                }
            }
            return $out;
        };
        $rows = WooPriceRepository::rowsByIds([11, 12, 11, 999, 998]);
        self::assertSame([11, 12, 999], array_column($rows, 'id'),
            'input order kept, duplicates collapsed, missing skipped, '
            . 'batch-missed id recovered by single-lookup fallback');
        self::assertSame('variation', $rows[0]['type']);
        self::assertSame([7], $rows[0]['category_ids']);
        self::assertTrue($rows[0]['inquiry'], 'inquiry inherited from batched parent');
        self::assertSame(900, $rows[1]['regular_price']);
        $queries = $GLOBALS['jaam_d_product_queries'];
        self::assertCount(2, $queries,
            'one include query for ids + one for parents, not one per id');
        self::assertSame([11, 12, 999, 998], $queries[0]['include']);
        self::assertSame([10], $queries[1]['include']);
    }

    public function testRowsByIdsChunksLargeIdSets(): void
    {
        for ($id = 1; $id <= 600; $id++) {
            $GLOBALS['jaam_d_products'][$id] = new FixRound4CFakeProduct($id);
        }
        $GLOBALS['jaam_d_products_handler'] = static fn (array $args) => array_map(
            static fn (int $id) => $GLOBALS['jaam_d_products'][$id], $args['include']);
        $rows = WooPriceRepository::rowsByIds(range(1, 600));
        self::assertCount(600, $rows);
        $includes = array_column($GLOBALS['jaam_d_product_queries'], 'include');
        self::assertSame([250, 250, 100], array_map('count', $includes),
            'include lists are chunk-bounded at 250');
    }

    public function testHeldRejectIsOneTargetedUpdate(): void
    {
        $wpdb = new FixRound4CFakeWpdb();
        $store = new WpdbPriceBatchStore($wpdb);
        self::assertTrue($store->rejectHeldItem('pb_1', 42));
        self::assertCount(1, $wpdb->queries, 'exactly one query');
        $sql = $wpdb->queries[0];
        self::assertStringStartsWith('UPDATE wp_jaam_price_batch_items', $sql);
        self::assertStringContainsString("status = 'rejected'", $sql);
        self::assertStringContainsString("batch_id = 'pb_1'", $sql);
        self::assertStringContainsString('product_id = 42', $sql);
        self::assertStringContainsString("status = 'held'", $sql,
            'conditional on still-held (concurrent reject loses)');
        self::assertStringNotContainsString('DELETE', $sql);
        self::assertStringNotContainsString('INSERT', $sql);

        $wpdb->queryResult = 0;
        self::assertFalse($store->rejectHeldItem('pb_1', 42),
            'zero changed rows = no longer held, honest false');
    }

    public function testHeldRejectFlowRemainingAndSecondRejectFails(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save([
            'batch_id' => 'pb_held', 'status' => 'applied', 'actor_id' => 1,
            'items' => [
                ['id' => 1, 'status' => 'held', 'reasons' => ['big_jump']],
                ['id' => 2, 'status' => 'held', 'reasons' => []],
                ['id' => 3, 'status' => 'applied', 'reasons' => []],
            ],
        ]);
        $batch = new BulkPriceBatch($store, static fn (): int => 1_700_000_000);
        $result = $batch->rejectHeldRow('pb_held', 1, 1);
        self::assertTrue($result['ok']);
        self::assertSame(1, $result['held_remaining']);
        $items = $store->get('pb_held')['items'];
        self::assertSame('rejected', $items[0]['status']);
        self::assertSame(['big_jump', 'admin_rejected'], $items[0]['reasons']);
        self::assertSame('held', $items[1]['status'], 'other held rows stay queued');
        $again = $batch->rejectHeldRow('pb_held', 1, 1);
        self::assertFalse($again['ok'], 'double reject fails closed');
    }

    public function testPruneChunkMagnitudesAreLiteralPinned(): void
    {
        // QA mutation 9: magnitudes are literals here, never
        // derived from the constants under test.
        self::assertSame(100, WpdbPriceBatchStore::PRUNE_CHUNK);
        self::assertSame(5, WpdbPriceBatchStore::PRUNE_RETENTION_CHUNKS);
        self::assertSame(1000, WpdbPriceHistoryStore::PRUNE_CHUNK);
        self::assertSame(5, WpdbPriceHistoryStore::PRUNE_CHUNKS);
    }

    public function testSearchShortQueryTouchesNoTransient(): void
    {
        self::assertSame([], Panel::searchItems('گ', 'product'));
        self::assertSame([], Panel::searchItems('a', 'category'));
        self::assertSame(0, $GLOBALS['jaam_test_transient_reads'] ?? 0,
            'sub-minimum query must not read the transient');
        self::assertSame(0, $GLOBALS['jaam_test_transient_writes'],
            'sub-minimum query must not write the transient');
        self::assertSame([], $GLOBALS['jaam_search_test_calls']);
    }

    public function testSearchSkipsSkuScanWhenTitleFillsCap(): void
    {
        $GLOBALS['jaam_search_test_handler'] = static function (array $args) {
            if (isset($args['post__in'])) {
                return array_map(
                    static fn (int $id): object => (object) [
                        'ID' => $id, 'post_title' => 'محصول ' . $id,
                    ],
                    $args['post__in'],
                );
            }
            if (isset($args['meta_query'])) {
                return [999]; // SKU hit that must never be asked for
            }
            return range(1, 20); // title hits fill LIMIT=20
        };
        $items = Panel::searchItems('گوشی', 'product');
        self::assertCount(20, $items);
        foreach ($GLOBALS['jaam_search_test_calls'] as $args) {
            self::assertArrayNotHasKey('meta_query', $args,
                'SKU LIKE scan skipped once title hits fill the cap');
        }
    }

    public function testCsvChunksConcatenateToExport(): void
    {
        $rows = [
            ['sku' => 'A-1', 'regular_price' => 100, 'sale_price' => null, 'stock_status' => 'instock'],
            ['sku' => '=evil', 'regular_price' => 200, 'sale_price' => 150, 'stock_status' => 'outofstock'],
            ['sku' => 'B-2', 'regular_price' => null, 'sale_price' => null, 'stock_status' => 'onbackorder'],
        ];
        $streamed = PriceCsv::exportChunk(array_slice($rows, 0, 2), true)
            . PriceCsv::exportChunk(array_slice($rows, 2), false);
        self::assertSame(PriceCsv::export($rows), $streamed);
        self::assertSame(PriceCsv::export([]), PriceCsv::exportChunk([], true));
    }

    public function testSearchIndexDescriptionDoesNotRepeatLabelOrKey(): void
    {
        $html = Panel::renderHtml([
            'available' => true,
            'tabs' => [['id' => 'identity', 'label' => 'هویت']],
            'fields' => [[
                'key' => 'brand_name', 'type' => 'string',
                'label' => 'نام برند', 'tab' => 'identity',
                'description' => 'نام نمایشی فروشگاه',
            ]],
            'values' => ['brand_name' => 'جم'],
            'caps' => ['manage_options'],
            'nonce' => 'n', 'preview_nonce' => 'p',
            'revision_token' => 't',
            'preview_url' => '/', 'site_url' => '/',
            'revisions' => [], 'onboarding' => [],
        ]);
        self::assertSame(1, preg_match(
            '/data-jaam-search-index>(.*?)<\/script>/s', $html, $m));
        $index = json_decode($m[1], true);
        self::assertSame('نام نمایشی فروشگاه', $index[0]['description'],
            'description ships once; label/key already separate fields');
        self::assertSame('نام برند', $index[0]['label']);
        self::assertSame('brand_name', $index[0]['key']);
    }
}
