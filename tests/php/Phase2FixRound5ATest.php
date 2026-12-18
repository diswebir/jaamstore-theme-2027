<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 5, agent A (core security/WP):
 * audit-round-5 security §3.1-3.5/3.7/3.8 + wp-woo
 * §1/2/3/5 + architect held-approve eviction.
 *
 * Every proven defect gets a regression here: delete_refund
 * / delete_order_note, cross-order item ids, REST direct
 * props + coupon_lines:[], tax-row shape, qty-cut stock,
 * subtotal compare, coupon echo subset/static/batch,
 * sale-date effective price, held conflict/writer-error
 * retryable, order-meta rename/delete, uninstall exact
 * namespace, INF fee, tax-wipe clean refusal.
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r5a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r5a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r5a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r5a_src . '/*/*.php') as $jaam_r5a_file) {
    require_once $jaam_r5a_file;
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
if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        return in_array($cap, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => false, 'status' => $status, 'data' => $data]));
    }
}

/** Line/shipping/fee item (real generic API). */
final class JaamR5aItem
{
    public function __construct(
        private int $id, private float $total,
        private float $quantity = 2, private string $type = 'line_item',
        private int $orderId = 55, private float $tax = 0.0,
        private ?float $subtotal = null
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->subtotal ?? $this->total; }
    public function get_total_tax(): float { return $this->tax; }
    public function get_quantity(): float { return $this->quantity; }
    public function get_type(): string { return $this->type; }
    public function get_order_id(): int { return $this->orderId; }
}

/** Tax row: WC_Order_Item_Tax has NO get_total (r5 wp-woo §1). */
final class JaamR5aTaxItem
{
    public function __construct(
        private int $id, private float $taxTotal,
        private float $shippingTaxTotal = 0.0, private int $orderId = 55
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_tax_total(): float { return $this->taxTotal; }
    public function get_shipping_tax_total(): float { return $this->shippingTaxTotal; }
    public function get_type(): string { return 'tax'; }
    public function get_order_id(): int { return $this->orderId; }
}

/** Coupon row: WC_Order_Item_Coupon has NO get_total. */
final class JaamR5aCouponItem
{
    public function __construct(
        private int $id, private float $discount, private string $code,
        private int $orderId = 55, private float $discountTax = 0.0
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_discount(): float { return $this->discount; }
    public function get_discount_tax(): float { return $this->discountTax; }
    public function get_code(): string { return $this->code; }
    public function get_type(): string { return 'coupon'; }
    public function get_order_id(): int { return $this->orderId; }
}

final class JaamR5aOrder
{
    /** @param array<string,object[]> $itemsByType */
    public function __construct(
        private int $id, private float $total, private string $status,
        private bool $datePaid, private array $itemsByType = [],
        private array $meta = []
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->datePaid ? new DateTimeImmutable('@1700000000') : null;
    }
    public function get_items($types = 'line_item'): array
    {
        $out = [];
        foreach ((array) $types as $type) {
            $out = array_merge($out, $this->itemsByType[$type] ?? []);
        }
        return $out;
    }
    // Direct props (paid record).
    public function get_discount_total(): float { return 2000000.0; }
    public function get_discount_tax(): float { return 0.0; }
    public function get_shipping_total(): float { return 500000.0; }
    public function get_shipping_tax(): float { return 0.0; }
    public function get_cart_tax(): float { return 900000.0; }
    public function get_total_tax(): float { return 900000.0; }
    public function get_customer_id(): int { return 42; }
    public function get_transaction_id(): string { return 'TXN-1'; }
    public function get_payment_method(): string { return 'zarinpal'; }
    public function get_date_completed(): ?object
    {
        return new DateTimeImmutable('@1700003600');
    }
    public function get_currency(): string { return 'IRT'; }
    public function get_meta_data(): array { return $this->meta; }
}

final class JaamR5aProduct
{
    public function __construct(
        public int $id, public string $regular, public string $sale,
        public ?int $from, public ?int $to
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return 0; }
    public function get_name(): string { return 'گوشی'; }
    public function get_sku(): string { return 'S1'; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_manage_stock(): bool { return false; }
    public function get_status(): string { return 'publish'; }
    public function get_meta(string $k) { return ''; }
    public function get_category_ids(): array { return []; }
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
}

final class Phase2FixRound5ATest extends TestCase
{
    /** @var array<int,array{event:string,details:array}> */
    private array $auditRows = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $e, int $a, array $d): bool {
            $this->auditRows[] = ['event' => $e, 'details' => $d];
            return true;
        });
        $GLOBALS['jaam_r3a_orders'] = [];
        // Rate-limit coalesce window must not leak across
        // tests (r11 seed sweep: r6 note-delete ran first).
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_persisted_order_items'] = [];
        $GLOBALS['jaam_d_products'] = [];
        $this->setCaps(['edit_shop_orders', 'jaam_manage_orders',
            'jaam_manage_storefront', 'jaam_edit_prices', 'edit_products']);
        $this->setUser(7);
        $_REQUEST = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($GLOBALS['wpdb']);
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $this->setUser(0);
        $_REQUEST = [];
        $_POST = [];
        unset($GLOBALS['wpdb']);
    }

    private function setCaps(array $caps): void
    {
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
    }

    private function setUser(int $id): void
    {
        $GLOBALS['jaam_b_user_id'] = $id;
        $GLOBALS['jaam_c_test_user_id'] = $id;
    }

    /** @return string[] */
    private function auditEvents(): array
    {
        return array_column($this->auditRows, 'event');
    }

    private function paidOrder(): JaamR5aOrder
    {
        return new JaamR5aOrder(55, 10000000, 'completed', true, [
            // qty 2, subtotal 10M, discounted total 8M, tax 900k
            'line_item' => [new JaamR5aItem(1, 8000000, 2, 'line_item', 55, 900000, 10000000)],
            'shipping' => [new JaamR5aItem(2, 500000, 1, 'shipping', 55, 45000)],
            'fee' => [new JaamR5aItem(3, 100000, 1, 'fee')],
            'coupon' => [new JaamR5aCouponItem(4, 2000000, 'WELCOME'),
                         new JaamR5aCouponItem(6, 500000, 'SECOND')],
            'tax' => [new JaamR5aTaxItem(5, 855000, 45000)],
        ]);
    }

    private function paidShape(): array
    {
        $order = $this->paidOrder();
        return MetaCapGuard::existingOrderShape(
            $order, MetaCapGuard::orderSnapshot($order));
    }

    private function restRequest(array $params, string $route = '/wc/v3/orders/55'): object
    {
        return new class($params, $route) {
            public function __construct(
                public array $params, private string $route) {}
            public function get_route(): string { return $this->route; }
            public function get_method(): string { return 'PUT'; }
            public function get_params(): array { return $this->params; }
            public function set_param(string $k, mixed $v): void
            {
                $this->params[$k] = $v;
            }
            public function offsetUnset(mixed $k): void
            {
                unset($this->params[$k]);
            }
            public array $attributes = ['args' => [
                'coupon_lines' => ['default' => []]]];
            public function get_attributes(): array { return $this->attributes; }
            public function set_attributes(array $a): void { $this->attributes = $a; }
        };
    }

    /* ---- 1. delete_refund / delete_order_note ---- */

    public function testDeleteRefundBlockedForSellerZeroDbChange(): void
    {
        $db = ['refund_9' => true, 'notes' => 3];
        $_REQUEST = ['action' => 'woocommerce_delete_refund',
            'refund_id' => 9, 'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardDeleteRefundAjax();
            unset($db['refund_9']); // Woo handler would run here
            self::fail('seller delete_refund must be refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertTrue($db['refund_9'], 'zero DB change');
        self::assertContains('refund_attempt_rejected', $this->auditEvents());
        // Array shape + refund-cap holder passes.
        $_REQUEST = ['refund_id' => [9, 10], 'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardDeleteRefundAjax();
            self::fail('array refund_id must be refused');
        } catch (RuntimeException) {
        }
        $this->setCaps(['jaam_refund_orders']);
        MetaCapGuard::guardDeleteRefundAjax();
        // Registered at priority 0.
        $core = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Roles/MetaCapGuard.php');
        self::assertStringContainsString(
            "'wp_ajax_woocommerce_delete_refund'", $core);
        self::assertStringContainsString(
            "'wp_ajax_woocommerce_delete_order_note'", $core);
    }

    public function testDeleteOrderNoteBlockedAndAudited(): void
    {
        $_REQUEST = ['action' => 'woocommerce_delete_order_note',
            'note_id' => 77, 'security' => 'nonce-delete-order-note'];
        $GLOBALS['jaam_test_comments'][77] = (object) [
            'comment_ID' => 77, 'comment_type' => 'order_note'];
        try {
            MetaCapGuard::guardDeleteOrderNoteAjax();
            self::fail('seller note delete must be refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertContains('paid_order_reduction_rejected', $this->auditEvents());
        // Refund-cap holder: audited first, then passes.
        $this->auditRows = [];
        $this->setCaps(['jaam_refund_orders', 'edit_shop_orders']);
        MetaCapGuard::guardDeleteOrderNoteAjax();
        self::assertContains('order_note_deleted', $this->auditEvents());
        self::assertContains('order_note_deleted', AuditLog::EVENTS);
    }

    /* ---- 2. cross-order item ids ---- */

    public function testCrossOrderItemSaveCalcAddRemoveBlocked(): void
    {
        // Unpaid target order shape; item 1 belongs to paid 55.
        $unpaid = new JaamR5aOrder(56, 100000, 'pending', false, [
            'line_item' => [new JaamR5aItem(20, 100000, 1, 'line_item', 56)],
        ]);
        $shape = MetaCapGuard::existingOrderShape(
            $unpaid, MetaCapGuard::orderSnapshot($unpaid));
        $payload = 'order_item_id[]=1&order_item_qty[1]=0'
            . '&line_total[1]=8000000&line_subtotal[1]=10000000';
        foreach (['save_order_items', 'calc_line_taxes'] as $action) {
            self::assertSame('cross_order_item',
                MetaCapGuard::orderItemAjaxReduction(
                    $action, ['items' => $payload], $shape), $action);
        }
        self::assertSame('cross_order_item',
            MetaCapGuard::orderItemAjaxReduction('add_order_item',
                ['items' => $payload, 'data' => [['id' => 9, 'qty' => 1]]],
                $shape));
        self::assertSame('cross_order_item',
            MetaCapGuard::orderItemAjaxReduction('remove_order_item',
                ['order_item_ids' => [1]], $shape));
        self::assertSame('cross_order_item',
            MetaCapGuard::saveOrderItemsReduction(
                ['order_item_id' => [1],
                 'order_item_qty' => [1 => '0']], $shape));
        // Shipping id of another order likewise.
        self::assertSame('cross_order_item',
            MetaCapGuard::saveOrderItemsReduction(
                ['shipping_method_id' => [2],
                 'shipping_cost' => [2 => '500000']], $shape));
        // Own items on the unpaid order still pass.
        self::assertNull(MetaCapGuard::orderItemAjaxReduction(
            'save_order_items',
            ['items' => 'order_item_id[]=20&order_item_qty[20]=0'
                . '&line_total[20]=0&line_subtotal[20]=0'], $shape));
        // Handler level: unpaid order_id + paid item id = 403
        // before Woo (stock untouched).
        $GLOBALS['jaam_r3a_orders'][56] = $unpaid;
        $stock = 3;
        $_REQUEST = ['action' => 'woocommerce_save_order_items',
            'order_id' => 56, 'items' => $payload,
            'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardOrderItemAjax();
            $stock++; // Woo stock restore would run here
            self::fail('cross-order save must 403');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertSame(3, $stock);
        // Woo-layer backstop throws before any write, unpaid too.
        try {
            MetaCapGuard::guardBeforeSaveOrderItems(56,
                ['order_item_id' => [1], 'order_item_qty' => [1 => '0']]);
            self::fail('before_save_order_items must throw');
        } catch (Exception $e) {
            self::assertStringContainsString('پرداخت‌شده', $e->getMessage());
        }
        // REST unknown/cross-order line id on paid order.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 999, 'total' => '8000000']]],
            $this->paidShape()));
    }

    /* ---- 3. REST direct props + coupon_lines:[] ---- */

    public function testRestDirectPropsFalsifiableOnPaidBlocked(): void
    {
        $shape = $this->paidShape();
        $falsify = [
            ['discount_total' => '9000000'],
            ['shipping_total' => '0'],
            ['total_tax' => '0'],
            ['cart_tax' => '0'],
            ['customer_id' => 99],
            ['transaction_id' => 'FORGED'],
            ['payment_method' => 'cod'],
            ['date_completed' => ''],
            ['currency' => 'USD'],
            ['coupon_lines' => []], // removes coupons + usage
            ['tax_lines' => [['id' => 5, 'tax_total' => '0',
                              'shipping_tax_total' => '0']]],
            ['meta_data' => [['key' => '_order_total', 'value' => '1']]],
            ['meta_data' => [['key' => '_customer_user', 'value' => '99']]],
        ];
        foreach ($falsify as $payload) {
            self::assertTrue(
                MetaCapGuard::paidPayloadReducesMoney($payload, $shape),
                json_encode($payload));
        }
        // Echoing persisted values passes.
        $echo = ['discount_total' => '2000000',
            'shipping_total' => '500000', 'total_tax' => '900000',
            'customer_id' => 42, 'transaction_id' => 'TXN-1',
            'payment_method' => 'zarinpal', 'currency' => 'IRT'];
        self::assertFalse(
            MetaCapGuard::paidPayloadReducesMoney($echo, $shape));
        // Handler: clean 403, honest, before Woo.
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        foreach ([['discount_total' => '9000000'],
                  ['customer_id' => 99], ['coupon_lines' => []]] as $payload) {
            $result = MetaCapGuard::guardRefundRest(
                null, null, $this->restRequest($payload));
            self::assertInstanceOf(WP_Error::class, $result,
                json_encode($payload));
            self::assertSame(403, $result->get_error_data()['status']);
        }
        // Save-gate backstop: customer rewrite throws.
        $before = MetaCapGuard::orderSnapshot($this->paidOrder());
        $after = $before;
        $after['props']['customer_id'] = 99;
        self::assertSame('paid_prop_changed:customer_id',
            MetaCapGuard::paidOrderReductionReason($before, $after));
        $after = $before;
        $after['props']['discount_total'] = 9000000.0;
        self::assertSame('paid_prop_changed:discount_total',
            MetaCapGuard::paidOrderReductionReason($before, $after));
        // Legit recalc directions pass (coupon removal lowers
        // discount_total; shipping addition raises shipping).
        $after = $before;
        $after['props']['discount_total'] = 0.0;
        $after['props']['shipping_total'] = 900000.0;
        $after['total'] = 12000000.0; $after['computed_total'] = 12000000.0;
        self::assertNull(
            MetaCapGuard::paidOrderReductionReason($before, $after));
    }

    /* ---- 4. tax row shape ---- */

    public function testTaxRowShapeAndRemoveOrderTaxBlocked(): void
    {
        $shape = $this->paidShape();
        self::assertSame(900000.0, $shape['items'][5]['total'],
            'tax_total + shipping_tax_total');
        self::assertSame('tax', $shape['items'][5]['type']);
        self::assertSame(-2000000.0, $shape['items'][4]['total'],
            'coupon value is negative discount');
        self::assertSame('paid_item_deleted',
            MetaCapGuard::orderItemAjaxReduction(
                'remove_order_tax', ['rate_id' => 5], $shape));
        // Direct tax-row cut via $item->save() layer.
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $cut = new JaamR5aTaxItem(5, 0.0, 0.0);
        try {
            MetaCapGuard::guardBeforeOrderItemSave($cut);
            self::fail('tax row cut must throw');
        } catch (Exception) {
            self::assertContains('paid_order_reduction_rejected',
                $this->auditEvents());
        }
        // Delete hooks judge the tax row too.
        $GLOBALS['jaam_persisted_order_items'][5] =
            new JaamR5aTaxItem(5, 855000, 45000);
        self::assertFalse(MetaCapGuard::guardPreDeleteOrderItem(
            null, $GLOBALS['jaam_persisted_order_items'][5]));
    }

    /* ---- 5. qty cut / subtotal compare ---- */

    public function testQtyCutWithoutTotalCutAndSubtotalCompare(): void
    {
        $shape = $this->paidShape();
        // AJAX save: qty 2->1, totals unchanged: stock restore.
        self::assertSame('paid_item_quantity_cut',
            MetaCapGuard::saveOrderItemsReduction([
                'order_item_id' => [1],
                'order_item_qty' => [1 => '1'],
                'line_total' => [1 => '8000000'],
                'line_subtotal' => [1 => '10000000'],
                'line_tax' => [1 => [5 => '900000']],
                'line_subtotal_tax' => [1 => [5 => '900000']],
            ], $shape));
        // REST: same.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'quantity' => 1,
                               'total' => '8000000']]], $shape));
        // REST subtotal cut 10M -> 8.5M (above total 8M):
        // compared to subtotal now, blocked.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'subtotal' => '8500000']]],
            $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'subtotal' => '10000000',
                               'total' => '8000000', 'quantity' => 2]]],
            $shape));
        // Item-save layer: subtotal-only and qty-only cuts.
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        foreach ([new JaamR5aItem(1, 8000000, 2, 'line_item', 55, 900000, 8500000),
                  new JaamR5aItem(1, 8000000, 1, 'line_item', 55, 900000, 10000000),
                  new JaamR5aItem(0, -500000, 1, 'line_item', 55),
                  new JaamR5aItem(0, -500000, 1, 'shipping', 55)] as $item) {
            try {
                MetaCapGuard::guardBeforeOrderItemSave($item);
                self::fail('item save cut must throw');
            } catch (Exception) {
            }
        }
    }

    /* ---- 6. coupon echo subset / static / batch ---- */

    public function testCouponEchoSubsetStaticScopeAndBatch(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        // Subset echo (one of two coupons): honest 403, not
        // silent strip.
        $result = MetaCapGuard::guardRefundRest(null, null,
            $this->restRequest(['coupon_lines' =>
                [['code' => 'welcome', 'discount' => '2000000']]]));
        self::assertInstanceOf(WP_Error::class, $result, 'subset echo');
        // Changed discount in full echo: 403.
        $result = MetaCapGuard::guardRefundRest(null, null,
            $this->restRequest(['coupon_lines' => [
                ['id' => 4, 'code' => 'welcome', 'discount' => '9000000'],
                ['id' => 6, 'code' => 'second', 'discount' => '500000'],
            ]]));
        self::assertInstanceOf(WP_Error::class, $result, 'changed discount');
        // Exact echo strips, scoped to THIS request object.
        $req = $this->restRequest(['coupon_lines' => [
            ['id' => 4, 'code' => 'welcome', 'discount' => '2000000'],
            ['id' => 6, 'code' => 'second', 'discount' => '500000'],
        ], 'customer_note' => 'یادداشت']);
        self::assertNull(MetaCapGuard::guardRefundRest(null, null, $req));
        self::assertNull($req->params['coupon_lines']);
        $req->params['coupon_lines'] = []; // sanitize default
        // A different dispatch must NOT inherit the strip.
        $other = $this->restRequest(['coupon_lines' => []]);
        MetaCapGuard::stripCouponEcho(null, $other, '/wc/v3/orders/55', null);
        self::assertSame([], $other->params['coupon_lines'],
            'strip is request-scoped');
        MetaCapGuard::stripCouponEcho(null, $req, '/wc/v3/orders/55', null);
        self::assertArrayNotHasKey('coupon_lines', $req->params);
        // Leftover state cleared at post_dispatch.
        $req2 = $this->restRequest(['coupon_lines' => [
            ['code' => 'welcome'], ['code' => 'second']]]);
        self::assertNull(MetaCapGuard::guardRefundRest(null, null, $req2));
        MetaCapGuard::clearCouponEchoStrips(null, null, $req2);
        $req2->params['coupon_lines'] = [];
        MetaCapGuard::stripCouponEcho(null, $req2, '/wc/v3/orders/55', null);
        self::assertSame([], $req2->params['coupon_lines'],
            'post_dispatch cleared the strip');
        // Batch: exact echo in update[0] stripped, update[1]
        // untouched; subset in batch 403s.
        $batch = $this->restRequest(['update' => [
            ['id' => 55, 'coupon_lines' => [
                ['code' => 'welcome'], ['code' => 'second']]],
            ['id' => 55, 'customer_note' => 'x'],
        ]], '/wc/v3/orders/batch');
        self::assertNull(MetaCapGuard::guardRefundRest(null, null, $batch));
        self::assertArrayNotHasKey('coupon_lines', $batch->params['update'][0]);
        self::assertSame('x', $batch->params['update'][1]['customer_note']);
        MetaCapGuard::stripCouponEcho(null, $batch, '/wc/v3/orders/batch', null);
        $batchBad = $this->restRequest(['update' => [
            ['id' => 55, 'coupon_lines' => []],
        ]], '/wc/v3/orders/batch');
        self::assertInstanceOf(WP_Error::class,
            MetaCapGuard::guardRefundRest(null, null, $batchBad));
    }

    /* ---- 7. sale dates ---- */

    public function testSaleDateEffectivePriceGuarded(): void
    {
        $future = time() + 7 * 86400;
        // Pure decision bands.
        self::assertSame('reject', PricingHooks::saleDateDecision(
            1000000, 500000, $future, null, time() - 86400, null)['decision']);
        self::assertSame('reject', PricingHooks::saleDateDecision(
            1000000, 500000, null, $future, null, null)['decision'],
            'clearing to extends deep sale');
        self::assertSame('confirm', PricingHooks::saleDateDecision(
            1000000, 850000, $future, null, time(), null)['decision']);
        self::assertSame('allow', PricingHooks::saleDateDecision(
            1000000, 850000, $future, null, time(), null,
            false, true)['decision']);
        self::assertSame('allow', PricingHooks::saleDateDecision(
            1000000, 500000, time() - 86400, null, $future, null)['decision'],
            'delaying sale raises effective price');
        self::assertSame('allow', PricingHooks::saleDateDecision(
            1000000, 500000, $future, null, time(), null, true)['decision'],
            'admin');
        // Product meta surface: seller pulls sale start to
        // today, prices unchanged -> rejected, dates restored.
        $GLOBALS['jaam_d_products'][1] = new JaamR5aProduct(
            1, '1000000', '500000', $future, null);
        $_POST = ['_regular_price' => '1000000', '_sale_price' => '500000',
            '_sale_price_dates_from' => gmdate('Y-m-d', time() - 86400),
            '_sale_price_dates_to' => ''];
        self::assertFalse(PricingHooks::guardSinglePrice(1));
        self::assertSame(gmdate('Y-m-d', $future),
            $_POST['_sale_price_dates_from'], 'persisted window restored');
        self::assertContains('price_single_rejected', $this->auditEvents());
        // Date-only post (no price keys) is judged too.
        $_POST = ['_sale_price_dates_from' => gmdate('Y-m-d', time() - 86400),
            '_sale_price_dates_to' => ''];
        self::assertFalse(PricingHooks::guardSinglePrice(1));
        // REST date-only payload: 403.
        $req = new class {
            public function get_params(): array
            {
                return ['date_on_sale_from' =>
                    gmdate('Y-m-d', time() - 86400)];
            }
        };
        $product = new class {
            public function get_id(): int { return 1; }
        };
        $out = PricingHooks::guardProductRest($product, $req, false);
        self::assertInstanceOf(WP_Error::class, $out);
        // Quick edit surface.
        $_REQUEST = ['_sale_price_dates_from' =>
            gmdate('Y-m-d', time() - 86400), '_sale_price_dates_to' => ''];
        $_POST = $_REQUEST;
        self::assertFalse(PricingHooks::guardQuickEditPrice(
            $GLOBALS['jaam_d_products'][1]));
        self::assertSame(gmdate('Y-m-d', $future),
            $_REQUEST['_sale_price_dates_from']);
    }

    /* ---- 8. held approve conflict / writer error ---- */

    private function heldBatch(string $id, int $at, array $ids): array
    {
        $items = [];
        foreach ($ids as $pid) {
            $items[] = ['id' => $pid, 'sku' => 'S' . $pid, 'title' => 'م',
                'expected_regular' => 1000000, 'expected_sale' => null,
                'new_regular' => 500000, 'new_sale' => null,
                'expected_stock_status' => 'instock',
                'new_stock_status' => 'instock', 'status' => 'held',
                'reasons' => ['change_over_20_percent']];
        }
        return ['batch_id' => $id, 'parent_batch_id' => null,
            'actor_id' => 7, 'source' => 'grid', 'status' => 'applied',
            'apply_token_hash' => null, 'token_expires_at' => null,
            'snapshot_hash' => '', 'items' => $items, 'report' => [],
            'created_at' => $at, 'applied_at' => $at, 'claimed_at' => null];
    }

    public function testHeldApproveConflictAndWriterErrorStayRetryable(): void
    {
        $current = static fn (int $id): ?array => [
            'regular_price' => 1000000, 'sale_price' => null,
            'stock_status' => 'instock'];
        // Conflict: row stays in queue, retry + reject work.
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_c', 1000, [3]));
        $batch = new BulkPriceBatch($store, static fn (): int => 3000);
        $r = $batch->approveHeldRow('pb_c', 3, 1,
            static fn (int $id): ?array => [
                'regular_price' => 900000, 'sale_price' => null,
                'stock_status' => 'instock'],
            static fn (array $i): bool => true);
        self::assertFalse($r['ok']);
        self::assertSame('held_conflict', $r['error']);
        self::assertTrue($r['retryable']);
        self::assertSame('held',
            $store->get('pb_c')['items'][0]['status'],
            'parent row stays held');
        self::assertCount(1, $store->heldQueue(500),
            'queue still holds the row');
        // Retry approve now succeeds (price back to expected).
        $r = $batch->approveHeldRow('pb_c', 3, 1, $current,
            static fn (array $i): bool => true);
        self::assertTrue($r['ok'], json_encode($r));
        self::assertSame('applied',
            $store->get('pb_c')['items'][0]['status']);
        // Writer error: honest label, row retryable, reject works.
        $store2 = new InMemoryPriceBatchStore();
        $store2->save($this->heldBatch('pb_w', 1000, [4]));
        $batch2 = new BulkPriceBatch($store2, static fn (): int => 3000);
        $r = $batch2->approveHeldRow('pb_w', 4, 1, $current,
            static function (array $i): bool {
                throw new RuntimeException('db down');
            });
        self::assertFalse($r['ok']);
        self::assertSame('held_writer_error', $r['error'],
            'writer failure is not held_row_invalid');
        self::assertSame([4], $r['errors']);
        self::assertSame('held',
            $store2->get('pb_w')['items'][0]['status']);
        self::assertCount(1, $store2->heldQueue(500));
        $rej = $batch2->rejectHeldRow('pb_w', 4, 1);
        self::assertTrue($rej['ok'], json_encode($rej));
        // Invalid row also stays queued for a decision.
        $store3 = new InMemoryPriceBatchStore();
        $bad = $this->heldBatch('pb_bad', 1000, [5]);
        $bad['items'][0]['new_sale'] = 600000;
        $store3->save($bad);
        $batch3 = new BulkPriceBatch($store3, static fn (): int => 3000);
        $r = $batch3->approveHeldRow('pb_bad', 5, 1, $current,
            static fn (array $i): bool => true);
        self::assertSame('held_row_invalid', $r['error']);
        self::assertSame('held',
            $store3->get('pb_bad')['items'][0]['status']);
    }

    /* ---- 9. order meta rename/delete ---- */

    public function testOrderMetaRenameDeleteGuardAndAudit(): void
    {
        $existing = [
            11 => ['key' => 'tracking_code', 'value' => 'ABC'],
            12 => ['key' => '_jaam_seller_coupon', 'value' => 'yes'],
            13 => ['key' => 'note', 'value' => 'x'],
        ];
        // Rename custom -> money key blocked + restored.
        [$posted, $changes, $blocked] = MetaCapGuard::orderMetaDecision([
            'meta' => [11 => ['key' => '_order_total', 'value' => '1'],
                       13 => ['key' => 'note', 'value' => 'y']],
            'metakeyinput' => '_jaam_evil', 'metavalue' => '1',
            'deletemeta' => [12 => '1'],
        ], $existing, false);
        self::assertCount(3, $blocked);
        self::assertSame('tracking_code', $posted['meta'][11]['key'],
            'blocked rename restored to persisted row');
        self::assertSame('', $posted['metakeyinput']);
        self::assertArrayNotHasKey(12, $posted['deletemeta']);
        self::assertCount(1, $changes, 'legit update named for audit');
        // Legit rename/add/delete pass and are reported.
        [, $changes, $blocked] = MetaCapGuard::orderMetaDecision([
            'meta' => [11 => ['key' => 'tracking', 'value' => 'ABC']],
            'metakeyinput' => 'gift_wrap', 'metavalue' => 'yes',
            'deletemeta' => [13 => '1'],
        ], $existing, false);
        self::assertSame([], $blocked);
        self::assertCount(3, $changes);
        // Form surface: $_POST sanitized + audited before Woo.
        $meta = [];
        foreach ($existing as $mid => $row) {
            $meta[] = new class($mid, $row) {
                public function __construct(
                    private int $mid, private array $row) {}
                public function get_data(): array
                {
                    return ['id' => $this->mid, 'key' => $this->row['key'],
                        'value' => $this->row['value']];
                }
            };
        }
        $GLOBALS['jaam_r3a_orders'][55] = new JaamR5aOrder(
            55, 10000000, 'completed', true, [], $meta);
        $_POST = ['meta' => [11 => ['key' => '_date_paid', 'value' => '']],
                  'metakeyinput' => '', 'metavalue' => ''];
        MetaCapGuard::guardOrderMetaForm(55, $GLOBALS['jaam_r3a_orders'][55]);
        self::assertSame('tracking_code', $_POST['meta'][11]['key']);
        self::assertContains('order_meta_rejected', $this->auditEvents());
        self::assertContains('order_meta_rejected', AuditLog::EVENTS);
        self::assertContains('order_meta_changed', AuditLog::EVENTS);
    }

    /* ---- 10. uninstall exact namespace ---- */

    public function testUninstallExactNamespaceAndLeftovers(): void
    {
        $core = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        // No broad LIKE sweeps remain.
        foreach (["esc_like( 'jaam_' )", "esc_like( 'jaamstore_' )",
                  "esc_like( '_jaam_' )",
                  "esc_like( '_transient_jaam_' )"] as $broad) {
            self::assertStringNotContainsString($broad, $core, $broad);
        }
        foreach (['wc_orders_meta', 'woocommerce_order_itemmeta',
                  'commentmeta', 'jaamstore_budget_drops',
                  '_jaam_logo_sanitized', 'jaamstore/logo.svg',
                  'wp_cache_flush', 'alloptions',
                  'jaam_search_', 'jaam_pwreset_u_',
                  "'_jaam_price_draft'", "'_jaam_seller_coupon'"] as $needle) {
            self::assertStringContainsString($needle, $core, $needle);
        }
    }

    /* ---- 11. INF fee + tax wipe ---- */

    public function testInfFeeAndTaxWipeCleanRefusal(): void
    {
        self::assertSame('fee_amount_non_finite',
            MetaCapGuard::feeAmountRefusal('1e999'));
        self::assertSame('fee_amount_non_finite',
            MetaCapGuard::feeAmountRefusal(INF));
        self::assertSame('fee_amount_out_of_range',
            MetaCapGuard::feeAmountRefusal('2000%'));
        self::assertNull(MetaCapGuard::feeAmountRefusal('50000'));
        self::assertNull(MetaCapGuard::feeAmountRefusal('90%'));
        $_REQUEST = ['amount' => '1e999', 'order_id' => 55, 'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardNegativeFeeAjax();
            self::fail('INF fee must be refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        // REST INF fee line detected.
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55', 'PUT',
            ['fee_lines' => [['total' => '1e999']]]));
        // Tax wipe: absent/scalar line_tax, cut subtotal tax,
        // absent shipping_taxes — clean reasons, no partial.
        $shape = $this->paidShape();
        $base = ['order_item_id' => [1],
            'order_item_qty' => [1 => '2'],
            'line_total' => [1 => '8000000'],
            'line_subtotal' => [1 => '10000000']];
        self::assertSame('paid_item_tax_wiped',
            MetaCapGuard::saveOrderItemsReduction($base, $shape));
        self::assertSame('paid_item_tax_wiped',
            MetaCapGuard::saveOrderItemsReduction($base + [
                'line_tax' => [1 => '900000']], $shape), 'scalar');
        self::assertSame('paid_item_tax_cut',
            MetaCapGuard::saveOrderItemsReduction($base + [
                'line_tax' => [1 => [5 => '900000']],
                'line_subtotal_tax' => [1 => [5 => '0']]], $shape));
        self::assertNull(MetaCapGuard::saveOrderItemsReduction($base + [
            'line_tax' => [1 => [5 => '900000']],
            'line_subtotal_tax' => [1 => [5 => '900000']]], $shape));
        self::assertSame('paid_shipping_tax_wiped',
            MetaCapGuard::saveOrderItemsReduction([
                'shipping_method_id' => [2],
                'shipping_cost' => [2 => '500000']], $shape));
        self::assertNull(MetaCapGuard::saveOrderItemsReduction([
            'shipping_method_id' => [2],
            'shipping_cost' => [2 => '500000'],
            'shipping_taxes' => [2 => [5 => '45000']]], $shape));
    }
}
