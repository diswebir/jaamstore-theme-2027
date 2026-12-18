<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 10, agent A (core): audit-round-10
 * wp-woo/security/architect/QA/merchant proven defects.
 *
 * - wc/v1 product/coupon seller writes refused fail-closed
 *   at rest_pre_dispatch (v1 fires the non-_object filter
 *   nobody judged); admin + wc/v3 + reads unaffected.
 * - Clear -> reprice cannot reset the cap: first-pricing an
 *   existing id with history judged vs its own baseline,
 *   clearing (incl. type variable/grouped) judged/audited,
 *   genuine no-history product exempt unaudited.
 * - Crafted batch non-scalar money/date = clean audited 403
 *   at rest_pre_dispatch, all batch types, never Woo 500.
 * - Blocked queue payload carries applied stock/prices/sku;
 *   mixed-batch denominators exclude never-applied rows.
 * - Abandon audits after the seal: save failure + retry =
 *   exactly one success event.
 * - Non-scalar/bool reason = empty (abandon + REST confirm).
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceBatchStore;
use JaamStoreCore\Pricing\PriceHistory;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\WooRequestParse;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r10a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r10a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r10a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r10a_src . '/*/*.php') as $jaam_r10a_file) {
    require_once $jaam_r10a_file;
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        return (object) ['products' => [], 'total' => 0,
            'max_num_pages' => 1];
    }
}
if (!class_exists('WP_Error')) {
    final class WP_Error
    {
        public function __construct(
            private string $code = '',
            private string $message = '',
            private mixed $data = null
        ) {
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_data(): mixed { return $this->data; }
    }
}

final class JaamR10aProduct
{
    public function __construct(
        private int $id,
        public string $regular = '1000000',
        public string $sale = '500000',
        private int $parent = 0,
        public ?int $from = null,
        public ?int $to = null,
        private string $title = 'محصول آزمایشی'
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return $this->parent; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_name(): string { return $this->title; }
    public function get_sku(): string { return 'SKU-' . $this->id; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_meta(string $k): string { return ''; }
    public function get_category_ids(): array { return []; }
    public function get_status(): string { return 'publish'; }
    public function get_date_on_sale_from(): ?object
    {
        return null === $this->from ? null
            : new DateTimeImmutable('@' . $this->from);
    }
    public function get_date_on_sale_to(): ?object
    {
        return null === $this->to ? null
            : new DateTimeImmutable('@' . $this->to);
    }
    public function get_date_modified(): ?object { return null; }
}

final class JaamR10aRequest
{
    public function __construct(
        private string $route,
        private array $params,
        private string $method = 'PUT'
    ) {}
    public function get_route(): string { return $this->route; }
    public function get_params(): array { return $this->params; }
    public function get_method(): string { return $this->method; }
}

/** Fake $wpdb for WpdbPriceHistoryStore (history seam). */
final class JaamR10aWpdb
{
    public string $prefix = 'wp_';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    /** @var array<int,array<string,mixed>> */
    public array $names = [];

    public function insert(string $table, array $data): int
    {
        if (str_contains($table, 'price_history')) {
            $this->prices[] = $data;
        } else {
            $this->names[] = $data;
        }
        return 1;
    }

    public function prepare(string $sql, ...$args): array
    {
        return [$sql, $args];
    }

    public function query($prepared): int
    {
        return 1;
    }

    public function get_results($prepared, $format = null): array
    {
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'name_history')) {
            return [];
        }
        $rows = [];
        foreach ($this->prices as $row) {
            if (str_contains($sql, 'IN (')
                ? in_array((int) $row['product_id'],
                    array_map('intval', $args), true)
                : (int) $row['product_id'] === (int) ($args[0] ?? 0)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}

/** Store decorator throwing once on the abandon seal save. */
final class JaamR10aFlakyStore implements PriceBatchStore
{
    public bool $failSeal = true;
    public function __construct(private InMemoryPriceBatchStore $inner) {}
    public function save(array $batch): void
    {
        if ($this->failSeal
            && 'rollback_abandoned' === (string) ($batch['status'] ?? '')) {
            $this->failSeal = false;
            throw new RuntimeException('seal save failed');
        }
        $this->inner->save($batch);
    }
    public function get(string $batchId): ?array { return $this->inner->get($batchId); }
    public function claim(string $batchId, string $fromStatus, string $toStatus): bool { return $this->inner->claim($batchId, $fromStatus, $toStatus); }
    public function pruneExpiredPreviews(int $before): void { $this->inner->pruneExpiredPreviews($before); }
    public function heldQueue(int $limit = 500): array { return $this->inner->heldQueue($limit); }
    public function stuckBatchIds(int $leaseBefore, int $limit): array { return $this->inner->stuckBatchIds($leaseBefore, $limit); }
    public function childrenOf(string $parentBatchId): array { return $this->inner->childrenOf($parentBatchId); }
    public function pruneBatches(array $statuses, int $before): int { return $this->inner->pruneBatches($statuses, $before); }
    public function reclaim(string $batchId, string $status, ?int $expectedClaimedAt, int $newClaimedAt): bool { return $this->inner->reclaim($batchId, $status, $expectedClaimedAt, $newClaimedAt); }
    public function insertHeldChildIfNoneActive(array $child): bool { return $this->inner->insertHeldChildIfNoneActive($child); }
    public function rejectHeldItem(string $batchId, int $productId): bool { return $this->inner->rejectHeldItem($batchId, $productId); }
    public function heldQueueMeta(int $limit = 500): array { return $this->inner->heldQueueMeta($limit); }
    public function removeHeldChildItem(string $batchId, int $productId, ?int $now = null): bool { return $this->inner->removeHeldChildItem($batchId, $productId, $now); }
    public function blockedBatches(int $actorId, bool $isAdmin, int $limit = 50): array { return $this->inner->blockedBatches($actorId, $isAdmin, $limit); }
}

final class Phase2FixRound10ATest extends TestCase
{
    private array $auditRows = [];
    private array $savedGlobals = [];
    private JaamR10aWpdb $wpdb;

    protected function setUp(): void
    {
        $this->auditRows = [];
        $this->savedGlobals = [];
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps', 'jaam_b_user_id',
                  'jaam_c_test_user_id', 'jaam_r8b_user_id',
                  'jaam_test_timezone', 'jaam_d_products',
                  'jaam_test_transients', 'jaam_test_options',
                  'jaam_test_post_meta', 'wpdb',
                  'jaam_d_products_handler'] as $key) {
            $this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
            $this->savedGlobals['__has_' . $key] =
                array_key_exists($key, $GLOBALS);
        }
        AuditLog::setWriterForTests(
            function (string $e, int $a, array $d): bool {
                $this->auditRows[] = ['event' => $e, 'details' => $d];
                return true;
            });
        $caps = ['edit_products', 'edit_product', 'edit_shop_coupons',
            'jaam_edit_prices', 'jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
        $GLOBALS['jaam_b_user_id'] = 7;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        $GLOBALS['jaam_r8b_user_id'] = 7;
        $_REQUEST = $_POST = $_GET = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        unset($GLOBALS['jaam_d_products_handler']);
        $this->wpdb = new JaamR10aWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach ($this->savedGlobals as $key => $value) {
            if (str_starts_with($key, '__has_')) {
                continue;
            }
            if (empty($this->savedGlobals['__has_' . $key])) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
    }

    private function events(): array
    {
        return array_column($this->auditRows, 'event');
    }

    private function surfaces(): array
    {
        return array_map(
            static fn ($r) => $r['details']['surface'] ?? '',
            $this->auditRows);
    }

    private function product(int $id = 100): JaamR10aProduct
    {
        $from = (int) gmmktime(8, 30, 0, 1, 10, 2027);
        $to = (int) gmmktime(8, 30, 0, 1, 20, 2027);
        $product = new JaamR10aProduct($id, '1000000', '500000',
            0, $from, $to);
        $GLOBALS['jaam_d_products'][$id] = $product;
        return $product;
    }

    private function dispatch(
        string $route, string $method, array $params
    ): mixed {
        // Coalesce window must not hide each refusal's audit.
        $GLOBALS['jaam_test_transients'] = [];
        return RestDispatchGuard::guard(
            null, null, new JaamR10aRequest($route, $params, $method));
    }

    /* ---- 1. wc/v1 fail-closed ---- */

    public function testWcV1ProductCouponWritesRefusedSeller(): void
    {
        $writes = [
            ['/wc/v1/products/100', 'PUT',
                ['regular_price' => '100000']],
            ['/wc/v1/products/100', 'PUT',
                ['date_on_sale_from' => '2027-01-01T00:00:00',
                 'date_on_sale_to' => '2027-02-01T00:00:00']],
            ['/wc/v1/products', 'POST',
                ['name' => 'x', 'regular_price' => '1000']],
            ['/wc/v1/products/batch', 'POST',
                ['update' => [['id' => 100,
                    'regular_price' => '100000']]]],
            ['/wc/v1/products/100', 'PUT',
                ['type' => 'variable', 'variations' => [[
                    'id' => 101, 'regular_price' => '100000',
                    'date_on_sale_from' => '2027-01-01']]]],
            ['/wc/v1/products/100', 'DELETE', []],
            ['/wc/v1/coupons', 'POST',
                ['code' => 'x', 'amount' => '90']],
            ['/wc/v1/coupons/5', 'PUT', ['amount' => '90']],
            ['/wc/v1/coupons/batch', 'POST',
                ['create' => [['code' => 'y', 'amount' => '90']]]],
        ];
        foreach ($writes as [$route, $method, $params]) {
            $result = $this->dispatch($route, $method, $params);
            self::assertInstanceOf('WP_Error', $result,
                "$method $route must refuse");
            self::assertSame('price_guard_rejected',
                $result->get_error_code());
            self::assertSame(403,
                $result->get_error_data()['status']);
        }
        self::assertContains('rest_v1_write_forbidden',
            $this->surfaces());
        // Reads, v3 writes and other v1 families pass this
        // guard (orders sit under MetaCapGuard's dispatch).
        self::assertNull($this->dispatch(
            '/wc/v1/products/100', 'GET', []));
        self::assertNull($this->dispatch(
            '/wc/v3/products/100', 'PUT',
            ['regular_price' => '900000']));
        self::assertNull($this->dispatch(
            '/wc/v1/orders/55', 'PUT', ['status' => 'completed']));
        self::assertNull($this->dispatch(
            '/wc/v1/customers/9', 'PUT', ['first_name' => 'x']));
        // Admin unaffected.
        $GLOBALS['jaam_a_caps'][] = 'manage_options';
        $GLOBALS['jaam_c_test_caps'][] = 'manage_options';
        $GLOBALS['jaam_panel_test_caps'][] = 'manage_options';
        self::assertNull($this->dispatch(
            '/wc/v1/products/100', 'PUT',
            ['regular_price' => '100000']));
    }

    /* ---- 3. crafted batch types ---- */

    public function testCraftedBatchMoneyDateClean403AllTypes(): void
    {
        $cases = [
            ['/wc/v3/products/batch',
                ['update' => [['id' => 100,
                    'date_on_sale_from_gmt' => []]]],
                'update.date_on_sale_from_gmt'],
            ['/wc/v3/products/batch',
                ['create' => [['name' => 'x',
                    'regular_price' => ['a' => 1]]]],
                'create.regular_price'],
            ['/wc/v3/products/batch',
                ['update' => [['id' => 100, 'sale_price' => true]]],
                'update.sale_price'],
            ['/wc/v3/products/100/variations/batch',
                ['update' => [['id' => 101,
                    'date_on_sale_to_gmt' => ['x' => 1]]]],
                'update.date_on_sale_to_gmt'],
            ['/wc/v3/products/batch',
                ['update' => [['id' => 100, 'variations' => [[
                    'id' => 101, 'regular_price' => []]]]]],
                'update.variations.regular_price'],
            ['/wc/v3/coupons/batch',
                ['create' => [['code' => 'x',
                    'amount' => ['a' => 1]]]],
                'create.amount'],
            ['/wc/v3/coupons/batch',
                ['update' => [['id' => 5,
                    'date_expires' => []]]],
                'update.date_expires'],
            ['/wc/v2/products/batch',
                ['update' => [['id' => 100,
                    'regular_price' => []]]],
                'update.regular_price'],
            // Top-level crafted key rides into creates.
            ['/wc/v3/products/batch',
                ['regular_price' => [],
                 'create' => [['name' => 'x']]],
                'create.regular_price'],
        ];
        foreach ($cases as [$route, $params, $field]) {
            $result = $this->dispatch($route, 'POST', $params);
            self::assertInstanceOf('WP_Error', $result, $route);
            self::assertSame(403, $result->get_error_data()['status']);
            $last = end($this->auditRows);
            self::assertSame('rest_batch_crafted_type',
                $last['details']['surface']);
            self::assertSame($field, $last['details']['field']);
        }
        // Clean batch (null = not written) passes dispatch.
        self::assertNull($this->dispatch('/wc/v3/products/batch',
            'POST', ['update' => [['id' => 100,
                'regular_price' => '900000',
                'date_on_sale_from_gmt' => null]]]));
        self::assertNull($this->dispatch('/wc/v3/coupons/batch',
            'POST', ['update' => [['id' => 5,
                'amount' => '10']]]));
    }

    /* ---- 2. clear -> reprice ---- */

    public function testClearThenRepriceRefusedTwoRequests(): void
    {
        $product = $this->product(100);
        // Request 1: clear both prices (judged + audited,
        // baseline seeded from the priced state).
        $clear = new JaamR10aRequest('/wc/v3/products/100',
            ['regular_price' => '', 'sale_price' => '']);
        $result = PricingHooks::guardProductRest($product, $clear);
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertContains('price_single_changed', $this->events());
        self::assertNotEmpty($this->wpdb->prices,
            'clear must seed the baseline lock');
        self::assertSame(1000000,
            $this->wpdb->prices[0]['regular_price']);
        // Woo saves the clear; post-save records it.
        $product->regular = '';
        $product->sale = '';
        PricingHooks::recordProductRest($product, $clear);
        // Request 2: reprice at 100,000 (90% cut) refused.
        $reprice = new JaamR10aRequest('/wc/v3/products/100',
            ['regular_price' => '100000', 'sale_price' => '90000']);
        $result = PricingHooks::guardProductRest($product, $reprice);
        self::assertInstanceOf('WP_Error', $result);
        self::assertSame(403, $result->get_error_data()['status']);
        self::assertContains('price_single_rejected', $this->events());
        $rejected = array_values(array_filter($this->auditRows,
            static fn ($r) => 'price_single_rejected' === $r['event']));
        self::assertSame(1000000,
            end($rejected)['details']['baseline_regular']);
        // Even a bare 10,000 without sale is refused.
        $result = PricingHooks::guardProductRest($product,
            new JaamR10aRequest('/wc/v3/products/100',
                ['regular_price' => '10000']));
        self::assertInstanceOf('WP_Error', $result);
        // Reprice near the baseline still works.
        $result = PricingHooks::guardProductRest($product,
            new JaamR10aRequest('/wc/v3/products/100',
                ['regular_price' => '950000']));
        self::assertNotInstanceOf('WP_Error', $result);
    }

    public function testFirstPricingHistoryVsGenuineNewExempt(): void
    {
        // Leading null entry (created unpriced), priced, cleared:
        // baseline is the priced entry, not the leading null.
        $now = time();
        $this->wpdb->prices = [
            ['product_id' => 300, 'regular_price' => null,
             'sale_price' => null, 'created_at' => $now - 86400],
            ['product_id' => 300, 'regular_price' => 1000000,
             'sale_price' => 500000, 'created_at' => $now - 3600],
            ['product_id' => 300, 'regular_price' => null,
             'sale_price' => null, 'created_at' => $now - 60],
        ];
        $cleared = new JaamR10aProduct(300, '', '');
        $GLOBALS['jaam_d_products'][300] = $cleared;
        $result = PricingHooks::guardProductRest($cleared,
            new JaamR10aRequest('/wc/v3/products/300',
                ['regular_price' => '100000']));
        self::assertInstanceOf('WP_Error', $result,
            'own baseline must judge first-pricing with history');

        // Genuine no-history new product: exempt, unaudited.
        $this->auditRows = [];
        $new = new JaamR10aProduct(200, '', '', 0, null, null,
            'محصول کاملاً تازه یکتا');
        $GLOBALS['jaam_d_products'][200] = $new;
        $result = PricingHooks::guardProductRest($new,
            new JaamR10aRequest('/wc/v3/products/200',
                ['regular_price' => '100000',
                 'name' => 'محصول کاملاً تازه یکتا']));
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertSame([], $this->events(),
            'genuine new product stays exempt unaudited');

        // Baseline vectors: expired clear vs in-window priced.
        $entry = static fn (?int $r, int $at): array => [
            'regular_price' => $r, 'sale_price' => null,
            'created_at' => $at];
        self::assertSame(1000000, PriceHistory::baselineFromEntries(
            [$entry(null, $now - 40 * 86400),
             $entry(1000000, $now - 10 * 86400),
             $entry(null, $now - 86400)], $now)['regular']);
        self::assertNull(PriceHistory::baselineFromEntries(
            [$entry(1000000, $now - 40 * 86400),
             $entry(null, $now - 35 * 86400)], $now)['regular'],
            'cleared before the window: baseline expired');
        self::assertSame(900000, PriceHistory::baselineFromEntries(
            [$entry(1000000, $now - 40 * 86400),
             $entry(900000, $now - 35 * 86400),
             $entry(null, $now - 86400)], $now)['regular']);
    }

    public function testTypeChangeClearingJudgedAudited(): void
    {
        foreach (['variable', 'grouped'] as $i => $type) {
            $product = $this->product(100 + $i);
            $this->auditRows = [];
            $result = PricingHooks::guardProductRest($product,
                new JaamR10aRequest('/wc/v3/products/' . (100 + $i),
                    ['type' => $type]));
            self::assertNotInstanceOf('WP_Error', $result, $type);
            self::assertContains('rest_type_clear', $this->surfaces(),
                "$type clear must be judged/audited");
            self::assertContains('rest_type_clear_dates',
                $this->surfaces(), "$type date clear audited");
        }
        // Already-unpriced parent: nothing to clear, no audit.
        $this->auditRows = [];
        $parent = new JaamR10aProduct(150, '', '');
        $GLOBALS['jaam_d_products'][150] = $parent;
        PricingHooks::guardProductRest($parent,
            new JaamR10aRequest('/wc/v3/products/150',
                ['type' => 'variable']));
        self::assertSame([], $this->events());

        // Form surface: product-type variable with old prices
        // still posted clears in Woo — judged/audited here.
        $product = $this->product(160);
        $this->auditRows = [];
        $_POST = ['product-type' => 'variable',
            '_regular_price' => '1000000', '_sale_price' => '500000',
            '_sale_price_dates_from' => '2027-01-10',
            '_sale_price_dates_to' => '2027-01-20'];
        self::assertTrue(PricingHooks::guardSinglePrice(160));
        self::assertContains('product_meta_type_clear',
            $this->surfaces());
        self::assertContains('product_meta_type_clear_dates',
            $this->surfaces());
        // Then the cleared product cannot reprice cheap by form.
        $product->regular = '';
        $product->sale = '';
        $product->from = null;
        $product->to = null;
        $_POST = ['_regular_price' => '100000', '_sale_price' => '',
            'post_title' => 'محصول آزمایشی', '_sku' => 'SKU-160'];
        self::assertFalse(PricingHooks::guardSinglePrice(160));
        self::assertSame('', $_POST['_regular_price'],
            'rejected reprice restores the cleared price');
    }

    /* ---- 4. queue payload + denominator ---- */

    private function mixedBatch(string $status): array
    {
        $item = static fn (int $id, string $st): array => [
            'id' => $id, 'status' => $st, 'sku' => 'SKU-' . $id,
            'expected_regular' => 1000000, 'expected_sale' => null,
            'new_regular' => 900000, 'new_sale' => 850000,
            'expected_stock_status' => 'instock',
            'new_stock_status' => 'outofstock'];
        return ['batch_id' => 'pb_r10', 'status' => $status,
            'actor_id' => 7, 'source' => 'grid',
            'created_at' => time() - 90000,
            'applied_at' => time() - 86400,
            'blocked_at' => time() - 3600, 'claimed_at' => null,
            'items' => [
                $item(1, 'held'), $item(2, 'unchanged'),
                $item(3, 'invalid'), $item(4, 'error'),
                $item(5, 'rolled_back'), $item(6, 'applied'),
                $item(7, 'applied'), $item(8, 'applied'),
            ]];
    }

    public function testMixedDenominatorAndQueuePayload(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save($this->mixedBatch('applied'));
        $service = new BulkPriceBatch($store, null,
            static fn (): bool => true);
        $current = static fn (int $id): array => [
            'id' => $id, 'regular_price' => 123456,
            'sale_price' => null, 'stock_status' => 'instock'];
        $result = $service->rollback('pb_r10', $current,
            static fn (): bool => true, 7, false, 1);
        $progress = $result['progress'];
        // 4 applied-ever (1 restored + 3 applied), never 8.
        self::assertSame(4, $progress['total']);
        self::assertSame($progress['total'],
            $progress['restored'] + $progress['conflicts']
                + $progress['remaining'],
            'restored+conflicts+remaining reconciles');
        // Immediate conflict carries the applied target.
        $conflict = $result['conflicts'][0];
        self::assertSame(900000, $conflict['new_regular']);
        self::assertSame(850000, $conflict['new_sale']);
        self::assertSame('outofstock', $conflict['new_stock_status']);
        self::assertSame('SKU-6', $conflict['sku']);

        // Blocked queue: same denominator + payload.
        $store2 = new InMemoryPriceBatchStore();
        $store2->save($this->mixedBatch('rollback_blocked'));
        $queue = (new BulkPriceBatch($store2))
            ->blockedQueueView(7, false);
        $row = $queue['rows'][0];
        self::assertSame(4, $row['total_rows']);
        self::assertSame(4, $row['progress']['total']);
        self::assertSame(1, $row['restored_count']);
        self::assertSame(3, $row['conflict_count']);
        $queued = $row['conflicts'][0];
        self::assertSame('outofstock', $queued['new_stock_status']);
        self::assertSame(900000, $queued['new_regular']);
        self::assertSame(850000, $queued['new_sale']);
        self::assertSame('SKU-6', $queued['sku']);
    }

    /* ---- 5. abandon audit after seal ---- */

    public function testAbandonSaveFailureRetryOneAuditEvent(): void
    {
        $inner = new InMemoryPriceBatchStore();
        $inner->save($this->mixedBatch('rollback_blocked'));
        $store = new JaamR10aFlakyStore($inner);
        $events = [];
        $service = new BulkPriceBatch($store, null,
            static function (string $e) use (&$events): bool {
                $events[] = $e;
                return true;
            });
        $first = $service->abandonBlocked(
            'pb_r10', 7, false, 'قیمت فعلی درست است');
        self::assertFalse($first['ok']);
        self::assertSame('abandon_save_failed', $first['error']);
        self::assertSame([], $events,
            'failed seal must not claim abandonment in audit');
        self::assertSame('rollback_blocked',
            $inner->get('pb_r10')['status']);
        $second = $service->abandonBlocked(
            'pb_r10', 7, false, 'قیمت فعلی درست است');
        self::assertTrue($second['ok']);
        self::assertSame(['price_batch_rollback_abandoned'], $events,
            'retry writes exactly one success event');
        self::assertSame('rollback_abandoned',
            $inner->get('pb_r10')['status']);
    }

    /* ---- 6. reason helper ---- */

    public function testNonScalarReasonIsEmpty(): void
    {
        foreach ([['x'], ['a' => 1], new stdClass(), true, false,
                  null] as $bad) {
            self::assertSame('', WooRequestParse::reasonText($bad));
        }
        self::assertSame('دلیل', WooRequestParse::reasonText(' دلیل '));
        self::assertFalse(PricingHooks::confirmedWithReason([
            'jaam_price_second_confirm' => '1',
            'jaam_price_change_reason' => ['x']]));
        self::assertFalse(PricingHooks::confirmedWithReason([
            'jaam_price_second_confirm' => '1',
            'jaam_price_change_reason' => true]));
        self::assertTrue(PricingHooks::confirmedWithReason([
            'jaam_price_second_confirm' => '1',
            'jaam_price_change_reason' => 'دلیل واقعی']));
        // Abandon handler reads the reason through the helper.
        $hooks = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core/src'
            . '/Pricing/PricingHooks.php');
        self::assertStringContainsString(
            "WooRequestParse::reasonText(\$_POST['jaam_abandon_reason']",
            $hooks);

        // REST 15% cut: array reason does not confirm, scalar does.
        $product = $this->product(100);
        $result = PricingHooks::guardProductRest($product,
            new JaamR10aRequest('/wc/v3/products/100', [
                'regular_price' => '850000', 'sale_price' => '',
                'jaam_price_second_confirm' => '1',
                'jaam_price_change_reason' => ['x']]));
        self::assertInstanceOf('WP_Error', $result,
            'array reason must not satisfy second confirm');
        $result = PricingHooks::guardProductRest($product,
            new JaamR10aRequest('/wc/v3/products/100', [
                'regular_price' => '850000', 'sale_price' => '',
                'jaam_price_second_confirm' => '1',
                'jaam_price_change_reason' => 'دلیل واقعی']));
        self::assertNotInstanceOf('WP_Error', $result);
        $confirmed = array_values(array_filter($this->auditRows,
            static fn ($r) => 'price_single_confirmed' === $r['event']));
        self::assertSame('دلیل واقعی',
            end($confirmed)['details']['reason_text']);
    }
}
