<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 9, agent A (core): audit-round-9
 * wp-woo/security/architect/QA/merchant proven defects.
 *
 * - REST _gmt sale dates judged as the effective bound
 *   (products + variations, only-_gmt, beside price, batch).
 * - REST local date parse mirrors WC_Data::set_date_prop
 *   (space/fractional/+0330 double-shift probe table).
 * - Rejection restore re-asserts exact persisted epochs
 *   after Woo's Y-m-d truncation (product/variation/quick).
 * - Overflow amounts refused fail-closed, audit truthful.
 * - REST non-scalar id refused (batch-create/single/create).
 * - Blocked lifecycle: persistent queue, audited abandon
 *   terminal, blocked_at retention clock + deadline.
 * - Progress restored cumulative from row states.
 */

use JaamStoreCore\Options\SchemaSetup;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestSaleDates;
use JaamStoreCore\Pricing\VariationBulkGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\WooRequestParse;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r9a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r9a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r9a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r9a_src . '/*/*.php') as $jaam_r9a_file) {
    require_once $jaam_r9a_file;
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action): bool
    {
        return 'nonce-' . $action === $nonce;
    }
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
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

final class JaamR9aProduct
{
    /** @var array<string,mixed> setter capture */
    public array $set = [];
    public function __construct(
        private int $id = 100,
        private string $regular = '1000000',
        private string $sale = '500000',
        private int $parent = 0,
        private ?int $from = null,
        private ?int $to = null,
        private string $title = 'محصول'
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
    public function set_date_on_sale_from($v): void { $this->set['from'] = $v; }
    public function set_date_on_sale_to($v): void { $this->set['to'] = $v; }
    public function set_regular_price($v): void { $this->set['regular'] = $v; }
    public function set_sale_price($v): void { $this->set['sale'] = $v; }
}

final class JaamR9aRequest
{
    public function __construct(
        private string $route,
        private array $params
    ) {}
    public function get_route(): string { return $this->route; }
    public function get_params(): array { return $this->params; }
}

final class Phase2FixRound9ATest extends TestCase
{
    private array $auditRows = [];
    private array $batchEvents = [];
    private array $savedGlobals = [];
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->auditRows = [];
        $this->batchEvents = [];
        // Preserve downstream suites' caps/user globals:
        // several rely on admin caps an earlier suite left.
        $this->savedGlobals = [];
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps', 'jaam_b_user_id',
                  'jaam_c_test_user_id', 'jaam_test_timezone'] as $key) {
            $this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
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
        $_REQUEST = $_POST = $_GET = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_d_products_handler']);
        RestSaleDates::flushExactRestore();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        RestSaleDates::flushExactRestore();
        $_REQUEST = $_POST = $_GET = [];
        foreach ($this->savedGlobals as $key => $value) {
            if (null === $value) {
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

    private function lastDetails(string $event): array
    {
        foreach (array_reverse($this->auditRows) as $row) {
            if ($event === $row['event']) {
                return $row['details'];
            }
        }
        return [];
    }

    /** Deep-sale product, window from 2027-01-10 12:00 Tehran. */
    private function deepProduct(int $id = 100, int $parent = 0): JaamR9aProduct
    {
        $from = (int) gmmktime(8, 30, 0, 1, 10, 2027);
        $product = new JaamR9aProduct($id, '1000000', '500000',
            $parent, $from, null);
        $GLOBALS['jaam_d_products'][$id] = $product;
        if ($parent > 0) {
            $GLOBALS['jaam_d_products'][$parent] =
                new JaamR9aProduct($parent, '', '', 0, null, null, 'والد');
        }
        return $product;
    }

    /* ---- 1+2. REST _gmt effective bound + parse mirror ---- */

    public function testRestDateProbeTableExactWooMirror(): void
    {
        $strict = (int) gmmktime(1, 0, 0, 1, 10, 2027) - 12600;
        // E live-found: WP iso8601_timezone_to_offset drops
        // :MM minutes ((int) ':30' = 0), so Woo stores the
        // strict +03:30 bound at gmmktime - 3h (22:00Z),
        // 30 min later than the named instant (21:30Z).
        $strictStored = (int) gmmktime(1, 0, 0, 1, 10, 2027) - 10800;
        $shifted = (int) gmmktime(18, 0, 0, 1, 9, 2027);
        self::assertSame($strictStored, RestSaleDates::parseLocal(
            '2027-01-10T01:00:00+03:30'));
        self::assertSame((int) gmmktime(1, 0, 0, 1, 10, 2027),
            RestSaleDates::parseLocal('2027-01-10T01:00:00Z'));
        foreach (['2027-01-10 01:00:00+03:30',
                  '2027-01-10T01:00:00.000+03:30',
                  '2027-01-10T01:00:00+0330'] as $form) {
            self::assertSame($shifted,
                RestSaleDates::parseLocal($form), $form);
        }
        // Naive + date-only: site-local wall time.
        self::assertSame($strict, RestSaleDates::parseLocal(
            '2027-01-10T01:00:00'));
        self::assertSame($strict, RestSaleDates::parseLocal(
            '2027-01-10 01:00:00'));
        self::assertSame((int) gmmktime(0, 0, 0, 1, 10, 2027) - 12600,
            RestSaleDates::parseLocal('2027-01-10'));
        // Numeric = absolute epoch; empty/zero clears;
        // garbage stores 1970-01-01 00:00 site-local.
        self::assertSame(1799440200,
            RestSaleDates::parseLocal('1799440200'));
        self::assertSame(1799440200,
            RestSaleDates::parseLocal(1799440200));
        self::assertNull(RestSaleDates::parseLocal(''));
        self::assertNull(RestSaleDates::parseLocal('0'));
        self::assertNull(RestSaleDates::parseLocal(null));
        self::assertSame(-12600, RestSaleDates::parseLocal('garbage'));
        // _gmt: strtotime UTC, numeric setter, falsy clears,
        // invalid clears, JSON number clears.
        self::assertSame((int) gmmktime(0, 0, 0, 12, 18, 2026),
            RestSaleDates::parseGmt('2026-12-18T00:00:00'));
        self::assertSame($strict, RestSaleDates::parseGmt(
            '2027-01-10 01:00:00+03:30'));
        self::assertSame($strict, RestSaleDates::parseGmt(
            '2027-01-10T01:00:00.000+03:30'));
        self::assertNull(RestSaleDates::parseGmt(''));
        self::assertNull(RestSaleDates::parseGmt('0'));
        self::assertNull(RestSaleDates::parseGmt('garbage'));
        self::assertNull(RestSaleDates::parseGmt(1799440200));
        // Effective bound: _gmt overrides local, null is
        // not written (isset), absent keeps persisted.
        $persisted = 111;
        self::assertSame(222, RestSaleDates::bound(
            ['date_on_sale_from' => '2027-01-10T01:00:00+03:30',
             'date_on_sale_from_gmt' => '1970-01-01T00:03:42'],
            'from', $persisted));
        self::assertSame($strictStored, RestSaleDates::bound(
            ['date_on_sale_from' => '2027-01-10T01:00:00+03:30',
             'date_on_sale_from_gmt' => null], 'from', $persisted));
        self::assertSame($persisted, RestSaleDates::bound(
            ['date_on_sale_from' => null], 'from', $persisted));
        self::assertFalse(RestSaleDates::posted(
            ['date_on_sale_from_gmt' => null]));
        self::assertTrue(RestSaleDates::posted(
            ['date_on_sale_to_gmt' => '']));
        self::assertSame('date_on_sale_from_gmt',
            RestSaleDates::invalidField(
                ['date_on_sale_from_gmt' => [9]]));
        self::assertSame('date_on_sale_to',
            RestSaleDates::invalidField(['date_on_sale_to' => true]));
        self::assertNull(RestSaleDates::invalidField(
            ['date_on_sale_to' => '2027-01-10']));
    }

    public function testOnlyGmtDeepSaleActivationRefusedProduct(): void
    {
        $product = $this->deepProduct();
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100',
                ['date_on_sale_from_gmt' => '2026-12-18T00:00:00']),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame(403, $result->get_error_data()['status']);
        $details = $this->lastDetails('price_single_rejected');
        self::assertSame((int) gmmktime(0, 0, 0, 12, 18, 2026),
            $details['new_sale_date_from']);
        self::assertSame('rest_sale_dates', $details['surface']);
    }

    public function testGmtBesideAllowedPriceAndToClearRefused(): void
    {
        $product = $this->deepProduct();
        // Allowed +1% regular beside _gmt expansion: refused.
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100', [
                'regular_price' => '1010000',
                'date_on_sale_from_gmt' => '2026-12-18T00:00:00']),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        // _gmt overrides a shrinking local bound.
        $this->auditRows = [];
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100', [
                'date_on_sale_from' => '2027-02-01T00:00:00',
                'date_on_sale_from_gmt' => '2026-12-18T00:00:00']),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        // Clearing the end bound via _gmt expands: refused.
        $to = (int) gmmktime(8, 30, 0, 1, 20, 2027);
        $bounded = new JaamR9aProduct(101, '1000000', '500000', 0,
            (int) gmmktime(8, 30, 0, 1, 10, 2027), $to);
        $GLOBALS['jaam_d_products'][101] = $bounded;
        $result = PricingHooks::guardProductRest($bounded,
            new JaamR9aRequest('/wc/v3/products/101',
                ['date_on_sale_to_gmt' => '']), false);
        self::assertInstanceOf(WP_Error::class, $result);
        // Shrinking via _gmt is allowed and audited.
        $this->auditRows = [];
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100',
                ['date_on_sale_from_gmt' => '2027-02-01T00:00:00']),
            false);
        self::assertSame($product, $result);
        self::assertContains('price_single_changed', $this->events());
    }

    public function testOnlyGmtVariationAndBatchItemRefused(): void
    {
        $variation = $this->deepProduct(11, 100);
        $result = PricingHooks::guardVariationRest($variation,
            new JaamR9aRequest(
                '/wc/v3/products/100/variations/11',
                ['date_on_sale_from_gmt' => '2026-12-18T00:00:00']),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('rest_variation_sale_dates',
            $this->lastDetails('price_single_rejected')['surface']);
        // Batch item shape: guard runs per item, route is
        // the batch route, params are the item's.
        $product = $this->deepProduct(102);
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/batch', [
                'id' => 102,
                'date_on_sale_from_gmt' => '2026-12-18T00:00:00']),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        // Crafted-type date refused cleanly, audited.
        $this->auditRows = [];
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/batch', [
                'id' => 102,
                'date_on_sale_from_gmt' => ['2026-12-18']]),
            false);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame(['sale_date_invalid_type'],
            $this->lastDetails('price_single_rejected')['reasons']);
    }

    public function testDivergentLocalFormsJudgedAsStored(): void
    {
        // Persisted from Jan 9 20:00Z: divergent forms store
        // 18:00Z (expansion, refuse), strict stores 22:00Z
        // (WP offset-minutes drop; shrink, allow).
        $from = (int) gmmktime(20, 0, 0, 1, 9, 2027);
        $product = new JaamR9aProduct(100, '1000000', '500000',
            0, $from, null);
        $GLOBALS['jaam_d_products'][100] = $product;
        foreach (['2027-01-10 01:00:00+03:30',
                  '2027-01-10T01:00:00.000+03:30',
                  '2027-01-10T01:00:00+0330'] as $form) {
            $this->auditRows = [];
            $result = PricingHooks::guardProductRest($product,
                new JaamR9aRequest('/wc/v3/products/100',
                    ['date_on_sale_from' => $form]), false);
            self::assertInstanceOf(WP_Error::class, $result, $form);
            self::assertSame((int) gmmktime(18, 0, 0, 1, 9, 2027),
                $this->lastDetails('price_single_rejected')
                    ['new_sale_date_from'], $form);
        }
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100',
                ['date_on_sale_from' => '2027-01-10T01:00:00+03:30']),
            false);
        self::assertSame($product, $result);
    }

    /* ---- 3. Rejection restore exact epochs ---- */

    private function middayMeta(int $id): array
    {
        $from = (int) gmmktime(8, 30, 0, 1, 10, 2027); // 12:00 Tehran
        $to = (int) gmmktime(8, 30, 0, 1, 20, 2027);
        $GLOBALS['jaam_test_post_meta'][$id] = [
            '_sale_price_dates_from' => (string) $from,
            '_sale_price_dates_to' => (string) $to,
            '_price' => '1000000',
        ];
        return [$from, $to];
    }

    private function simulateWooTruncation(int $id): void
    {
        // Woo form save: from -> day-start, to -> 23:59:59
        // site-local, _price synced to the sale price.
        $GLOBALS['jaam_test_post_meta'][$id][
            '_sale_price_dates_from'] =
            (string) ((int) gmmktime(0, 0, 0, 1, 10, 2027) - 12600);
        $GLOBALS['jaam_test_post_meta'][$id][
            '_sale_price_dates_to'] =
            (string) ((int) gmmktime(23, 59, 59, 1, 20, 2027) - 12600);
        $GLOBALS['jaam_test_post_meta'][$id]['_price'] = '500000';
    }

    public function testProductFormRejectionRestoresExactEpochs(): void
    {
        [$from, $to] = $this->middayMeta(100);
        $before = $GLOBALS['jaam_test_post_meta'][100];
        $product = new JaamR9aProduct(100, '1000000', '500000',
            0, $from, $to);
        $GLOBALS['jaam_d_products'][100] = $product;
        $_POST = ['_regular_price' => '1000000',
            '_sale_price' => '100000', // deep cut: rejected
            '_sale_price_dates_from' => '2027-01-10',
            '_sale_price_dates_to' => '2027-01-20'];
        self::assertFalse(PricingHooks::guardSinglePrice(100));
        self::assertSame([100], RestSaleDates::pendingRestoreIds());
        $this->simulateWooTruncation(100);
        self::assertNotSame($before,
            $GLOBALS['jaam_test_post_meta'][100]);
        self::assertSame([100], RestSaleDates::flushExactRestore());
        self::assertSame($before, $GLOBALS['jaam_test_post_meta'][100],
            'rejected save is hash-identical on bounds + _price');
    }

    public function testQuickEditRejectionRestoresExactEpochs(): void
    {
        [$from, $to] = $this->middayMeta(100);
        $before = $GLOBALS['jaam_test_post_meta'][100];
        $GLOBALS['jaam_d_products'][100] = new JaamR9aProduct(
            100, '1000000', '500000', 0, $from, $to);
        $_REQUEST = ['woocommerce_quick_edit' => '1',
            '_regular_price' => '1000000', '_sale_price' => '100000',
            '_sale_price_dates_from' => '2027-01-10',
            '_sale_price_dates_to' => '2027-01-20'];
        $_POST = $_REQUEST;
        $post = (object) ['post_type' => 'product'];
        self::assertFalse(
            PricingHooks::guardBulkQuickEditPrice(100, $post));
        $this->simulateWooTruncation(100);
        RestSaleDates::flushExactRestore();
        self::assertSame($before, $GLOBALS['jaam_test_post_meta'][100]);
    }

    public function testVariationRejectionRestoresExactEpochs(): void
    {
        [$from, $to] = $this->middayMeta(11);
        $before = $GLOBALS['jaam_test_post_meta'][11];
        $this->deepProduct(11, 100);
        $GLOBALS['jaam_d_products'][11] = new JaamR9aProduct(
            11, '1000000', '500000', 100, $from, $to);
        // Posted-values surface.
        $_POST = [
            'variable_regular_price' => ['1000000'],
            'variable_sale_price' => ['100000'],
            'variable_sale_price_dates_from' => ['2027-01-10'],
            'variable_sale_price_dates_to' => ['2027-01-20'],
        ];
        self::assertFalse(PricingHooks::guardVariationPrice(11, 0));
        $this->simulateWooTruncation(11);
        RestSaleDates::flushExactRestore();
        self::assertSame($before, $GLOBALS['jaam_test_post_meta'][11]);
        // Object surface: exact site-local datetime setters.
        $variation = new JaamR9aProduct(11, '1000000', '100000',
            100, $from, $to);
        self::assertFalse(
            PricingHooks::guardVariationPriceObject($variation, 0));
        self::assertSame('2027-01-10 12:00:00', $variation->set['from']);
        self::assertSame('2027-01-20 12:00:00', $variation->set['to']);
        $this->simulateWooTruncation(11);
        RestSaleDates::flushExactRestore();
        self::assertSame($before, $GLOBALS['jaam_test_post_meta'][11]);
    }

    /* ---- 4. Overflow ---- */

    public function testOverflowAmountStateAndBulkRefusal(): void
    {
        $huge = str_repeat('9', 400);
        self::assertNull(WooRequestParse::decimal($huge),
            'decimal never returns INF');
        self::assertSame('overflow',
            WooRequestParse::amountState($huge));
        self::assertSame('overflow',
            WooRequestParse::amountState('-' . $huge));
        self::assertSame('clear', WooRequestParse::amountState('abc'));
        self::assertSame('clear', WooRequestParse::amountState(''));
        self::assertSame('finite',
            WooRequestParse::amountState('1000000'));
        self::assertSame('invalid',
            WooRequestParse::amountState(['9']));
        self::assertSame('invalid',
            WooRequestParse::amountState(true));
        self::assertSame(WooRequestParse::AMOUNT_INVALID,
            WooRequestParse::priceInt($huge));
        self::assertNull(WooRequestParse::priceInt('abc'));
        $rows = [['id' => 11, 'regular_price' => 1000000,
            'sale_price' => 500000, 'sale_date_from' => null,
            'sale_date_to' => null]];
        $baseline = static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
        foreach ([$huge, ['9'], true] as $value) {
            $plan = VariationBulkGuard::plan(
                'variable_regular_price', ['value' => $value],
                $rows, [], $baseline);
            self::assertFalse($plan['ok'], 'bulk set overflow refused');
            self::assertSame('variation_bulk_value_invalid',
                $plan['error']);
            self::assertNotNull(
                $plan['audits'][0]['details']['attempted_amount'],
                'audit names the overflow, never new_regular=null');
        }
        // Genuine clear still judges as a clear.
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => 'abc'], $rows, [], $baseline);
        self::assertTrue($plan['ok']);
        self::assertNull(
            $plan['audits'][0]['details']['new_regular']);
        // Other shapes overflow fail-closed too.
        foreach (['variable_regular_price_increase',
                  'variable_sale_price_from_regular_price'] as $action) {
            $plan = VariationBulkGuard::plan($action,
                ['value' => $huge], $rows, [], $baseline);
            self::assertFalse($plan['ok'], $action);
        }
    }

    public function testOverflowRestAndFormRefusedTruthfulAudit(): void
    {
        $huge = str_repeat('9', 400);
        $product = $this->deepProduct();
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/100',
                ['regular_price' => $huge]), false);
        self::assertInstanceOf(WP_Error::class, $result);
        $details = $this->lastDetails('price_single_rejected');
        self::assertSame('overflow', $details['new_regular']);
        self::assertSame(['amount_invalid'], $details['reasons']);
        // Form surface likewise.
        $this->auditRows = [];
        $_POST = ['_regular_price' => $huge, '_sale_price' => '500000'];
        self::assertFalse(PricingHooks::guardSinglePrice(100));
        self::assertSame('1000000', $_POST['_regular_price'],
            'persisted price restored into the form');
        self::assertSame('overflow',
            $this->lastDetails('price_single_rejected')['new_regular']);
    }

    /* ---- 5. Non-scalar REST id ---- */

    public function testNonScalarRestIdRefusedEverywhere(): void
    {
        foreach ([[9], ['x' => 1], true, false, []] as $id) {
            self::assertSame(1, WooRequestParse::restIdViolation(
                ['id' => $id], true), 'create');
            self::assertSame(1, WooRequestParse::restIdViolation(
                ['id' => $id], false, '/wc/v3/products/55'), 'update');
            self::assertSame(1, WooRequestParse::restIdViolation(
                ['id' => $id], false, '/wc/v3/products/batch'),
                'batch update');
        }
        self::assertNull(WooRequestParse::restIdViolation(
            ['id' => null], true), 'null id is not written by Woo');
        self::assertNull(WooRequestParse::restIdViolation(
            ['id' => 55], false, '/wc/v3/products/55'));
        // Orders: batch-create item, batch top-level, single
        // create, batch-update item.
        foreach ([['create' => [['id' => [9]]]],
                  ['create' => [['id' => ['x' => 1]]]],
                  ['create' => [[]], 'id' => [9]],
                  ['update' => [['id' => [9]]]]] as $params) {
            $violation = WooRequestParse::restOrderIdViolation(
                '/wc/v3/orders/batch', 'POST', $params);
            self::assertNotNull($violation);
            self::assertSame(1, $violation['order_id']);
        }
        self::assertNotNull(WooRequestParse::restOrderIdViolation(
            '/wc/v3/orders', 'POST', ['id' => ['x' => 1]]));
        // Products/coupons/variations through the guard.
        $product = $this->deepProduct(1);
        $result = PricingHooks::guardProductRest($product,
            new JaamR9aRequest('/wc/v3/products/batch',
                ['id' => [9], 'regular_price' => '1000000']), true);
        self::assertInstanceOf(WP_Error::class, $result);
        $result = PricingHooks::guardCouponRest(new JaamR9aProduct(1),
            new JaamR9aRequest('/wc/v3/coupons/batch',
                ['id' => ['x' => 1]]), true);
        self::assertInstanceOf(WP_Error::class, $result);
        $variation = $this->deepProduct(11, 100);
        $result = PricingHooks::guardVariationRest($variation,
            new JaamR9aRequest('/wc/v3/products/100/variations/batch',
                ['id' => [9]]), true);
        self::assertInstanceOf(WP_Error::class, $result);
    }

    /* ---- 6+7. Blocked lifecycle + cumulative progress ---- */

    /** @return array{0:BulkPriceBatch,1:InMemoryPriceBatchStore} */
    private function batchService(): array
    {
        $store = new InMemoryPriceBatchStore();
        $service = new BulkPriceBatch($store,
            fn (): int => $this->now,
            function (string $e, int $a, array $d): bool {
                $this->batchEvents[] = ['event' => $e,
                    'actor' => $a, 'details' => $d];
                return true;
            });
        return [$service, $store];
    }

    private function appliedBatch(
        InMemoryPriceBatchStore $store, string $batchId,
        array $ids, int $actor = 7, ?int $appliedAt = null
    ): void {
        $items = [];
        foreach ($ids as $id) {
            $items[] = ['id' => $id, 'sku' => 'SKU-' . $id,
                'expected_regular' => 1000000, 'expected_sale' => null,
                'new_regular' => 1050000, 'new_sale' => null,
                'expected_stock_status' => 'instock',
                'new_stock_status' => 'instock',
                'status' => 'applied', 'reasons' => []];
        }
        $store->save([
            'batch_id' => $batchId, 'parent_batch_id' => null,
            'actor_id' => $actor, 'source' => 'grid',
            'status' => 'applied', 'apply_token_hash' => null,
            'token_expires_at' => null, 'snapshot_hash' => '',
            'items' => $items, 'report' => [],
            'created_at' => ($appliedAt ?? $this->now) - 3600,
            'applied_at' => $appliedAt ?? $this->now,
            'claimed_at' => null, 'blocked_at' => null,
        ]);
    }

    private function liveRow(int $regular): array
    {
        return ['regular_price' => $regular, 'sale_price' => null,
            'stock_status' => 'instock'];
    }

    public function testProgressRestoredCumulativeSlice2(): void
    {
        [$service, $store] = $this->batchService();
        $ids = range(1, 60);
        $this->appliedBatch($store, 'pb_60', $ids);
        $live = array_fill_keys($ids, 1050000);
        $current = function (int $id) use (&$live): ?array {
            return isset($live[$id]) ? $this->liveRow($live[$id]) : null;
        };
        $writer = static function (array $item) use (&$live): bool {
            $live[(int) $item['id']] = (int) $item['new_regular'];
            return true;
        };
        $slice1 = $service->rollback('pb_60', $current, $writer,
            7, false, 25);
        self::assertSame(25, $slice1['progress']['restored']);
        self::assertSame(35, $slice1['progress']['remaining']);
        $slice2 = $service->rollback('pb_60', $current, $writer,
            7, false, 25);
        self::assertSame(50, $slice2['progress']['restored'],
            'slice 2 cumulative, not slice-local 25');
        self::assertSame(50,
            $slice2['progress']['restored_cumulative']);
        self::assertSame(10, $slice2['progress']['remaining']);
        $slice3 = $service->rollback('pb_60', $current, $writer,
            7, false, 25);
        self::assertTrue($slice3['ok']);
        self::assertSame(60, $slice3['progress']['restored']);
    }

    public function testBlockedQueueAbandonAndRetentionClock(): void
    {
        [$service, $store] = $this->batchService();
        // Applied 6 days ago (inside rollback window),
        // blocked today; clock then advances past
        // applied+90d. Retention must run from blocked_at.
        $appliedAt = $this->now - 6 * 86400;
        $this->appliedBatch($store, 'pb_blocked', [1, 2, 3], 7,
            $appliedAt);
        $live = [1 => 1050000, 2 => 1050000]; // 3 deleted
        $current = function (int $id) use (&$live): ?array {
            return isset($live[$id]) ? $this->liveRow($live[$id]) : null;
        };
        $writer = static function (array $item) use (&$live): bool {
            $live[(int) $item['id']] = (int) $item['new_regular'];
            return true;
        };
        $result = $service->rollback('pb_blocked', $current,
            $writer, 7, false, 25);
        self::assertFalse($result['ok']);
        self::assertSame('rollback_conflicts', $result['error']);
        self::assertSame(2, $result['progress']['restored_cumulative'],
            'blocked summary total restored is cumulative');
        $batch = $store->get('pb_blocked');
        self::assertSame('rollback_blocked', $batch['status']);
        self::assertSame($this->now, $batch['blocked_at'],
            'blocked_at stamped at seal');
        // Persistent queue: actor-scoped, admin sees all.
        $view = $service->blockedQueueView(7, false, 50);
        self::assertSame(1, $view['total']);
        self::assertFalse($view['truncated']);
        $row = $view['rows'][0];
        self::assertSame('pb_blocked', $row['batch_id']);
        self::assertSame(1, $row['conflict_count']);
        self::assertSame([3], $row['conflict_ids']);
        self::assertSame(2, $row['restored_count']);
        self::assertSame(3, $row['total_rows']);
        self::assertSame($this->now, $row['blocked_at']);
        self::assertSame($this->now + BulkPriceBatch::RETENTION,
            $row['deadline']);
        self::assertSame($row['deadline'], $row['retention_deadline']);
        self::assertSame(0,
            $service->blockedQueueView(8, false, 50)['total'],
            'other seller sees nothing');
        self::assertSame(1,
            $service->blockedQueueView(8, true, 50)['total'],
            'admin sees all');
        // Prune inside the announced deadline keeps it even
        // past applied_at + RETENTION (the old silent clock).
        $blockedAt = $this->now;
        $this->now = $appliedAt + BulkPriceBatch::RETENTION + 86400;
        self::assertLessThan($blockedAt + BulkPriceBatch::RETENTION,
            $this->now);
        $pruned = $service->pruneRetention();
        self::assertSame(0, $pruned['batches_deleted']);
        self::assertNotNull($store->get('pb_blocked'));
        // Abandon: reason required, actor-bound, audited,
        // terminal rows, deleted-product batch terminable.
        self::assertSame('abandon_reason_required',
            $service->abandonBlocked('pb_blocked', 7, false, '')['error']);
        self::assertSame('actor_mismatch',
            $service->abandonBlocked('pb_blocked', 8, false,
                'قیمت تازه درست است')['error']);
        $abandoned = $service->abandonBlocked('pb_blocked', 7,
            false, 'محصول حذف شده است');
        self::assertTrue($abandoned['ok']);
        self::assertSame('rollback_abandoned', $abandoned['status']);
        self::assertSame(2, $abandoned['restored_count']);
        self::assertSame([3], $abandoned['conflict_ids']);
        $batch = $store->get('pb_blocked');
        self::assertSame('rollback_abandoned', $batch['status']);
        $statuses = array_column($batch['items'], 'status', 'id');
        self::assertSame('rolled_back', $statuses[1]);
        self::assertSame('rollback_abandoned', $statuses[3]);
        self::assertSame(0,
            $service->blockedQueueView(7, false, 50)['total'],
            'terminal batch leaves the queue');
        $auditEvents = array_column($this->batchEvents, 'event');
        self::assertContains('price_batch_rollback_blocked',
            $auditEvents);
        self::assertContains('price_batch_rollback_abandoned',
            $auditEvents);
        foreach ($this->batchEvents as $event) {
            if ('price_batch_rollback_abandoned' === $event['event']) {
                self::assertSame(7, $event['actor']);
                self::assertSame('محصول حذف شده است',
                    $event['details']['reason_text']);
                self::assertSame([3],
                    $event['details']['conflict_ids']);
            }
        }
        // Retry after abandon is terminal, not resurrectable.
        self::assertSame('batch_not_applied',
            $service->rollback('pb_blocked', $current, $writer,
                7, false, 25)['error']);
        self::assertSame('batch_not_blocked',
            $service->abandonBlocked('pb_blocked', 7, false,
                'دوباره')['error']);
    }

    public function testBlockedQueueBoundedAndLegacyDeadline(): void
    {
        [$service, $store] = $this->batchService();
        for ($i = 1; $i <= 3; $i++) {
            $this->appliedBatch($store, 'pb_' . $i, [$i], 7,
                $this->now - $i * 86400);
            $batch = $store->get('pb_' . $i);
            $batch['status'] = 'rollback_blocked';
            $batch['blocked_at'] = null; // legacy pre-v5 row
            $store->save($batch);
        }
        $view = $service->blockedQueueView(7, false, 2);
        self::assertSame(3, $view['total']);
        self::assertTrue($view['truncated']);
        self::assertCount(2, $view['rows']);
        // Legacy deadline honestly falls back to applied_at.
        self::assertNull($view['rows'][0]['blocked_at']);
        self::assertSame(
            $view['rows'][0]['applied_at'] + BulkPriceBatch::RETENTION,
            $view['rows'][0]['deadline']);
        // Schema v5 carries blocked_at in the derived map.
        self::assertSame(5, SchemaSetup::VERSION);
        self::assertArrayHasKey('blocked_at',
            SchemaSetup::expectedColumns()['jaam_price_batches']);
        self::assertContains('price_batch_rollback_abandoned',
            AuditLog::EVENTS);
    }

    public function testAbandonAuditFailureRestoresBlocked(): void
    {
        $store = new InMemoryPriceBatchStore();
        $now = $this->now;
        $service = new BulkPriceBatch($store,
            static fn (): int => $now,
            static fn (string $e): bool =>
                'price_batch_rollback_abandoned' !== $e);
        $this->appliedBatch($store, 'pb_audit', [1], 7);
        $batch = $store->get('pb_audit');
        $batch['status'] = 'rollback_blocked';
        $batch['blocked_at'] = $now;
        $store->save($batch);
        $result = $service->abandonBlocked('pb_audit', 7, false,
            'دلیل');
        self::assertFalse($result['ok']);
        self::assertSame('audit_failed', $result['error']);
        self::assertSame('rollback_blocked',
            $store->get('pb_audit')['status'],
            'unaudited abandon never seals');
        self::assertSame('applied',
            $store->get('pb_audit')['items'][0]['status']);
    }
}
