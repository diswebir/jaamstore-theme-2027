<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 4, agent A (core security/WP): adversarial
 * regressions for audit-round-4 security §3 + wp-woo §1/§4/§8
 * + architect D2/D3.
 *
 * - Direct order-item AJAX / item hooks cannot delete or cut a
 *   paid order's items before the gate (zero DB change).
 * - Money normalization mirrors Woo (scientific, RTL mark,
 *   underscore, %, zero-width, percent fee AJAX).
 * - existingOrderShape sees shipping/fee/coupon (explicit
 *   get_items types; stub mirrors Woo's line_item default).
 * - Status-only paid laundering, coupon usage burn,
 *   SystemTools actor-0, per-tab view caps, draft INF percent
 *   + void save seam, held dedupe/reject/child integrity,
 *   graceful price rejection, uninstall residue, perf
 *   early exits (paid guard customer path, DDL self-heal cache).
 */

use JaamStoreCore\Options\SchemaSetup;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceDraft;
use JaamStoreCore\Pricing\PriceMath;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Support\SystemTools;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r4a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r4a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r4a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r4a_src . '/*/*.php') as $jaam_r4a_file) {
    require_once $jaam_r4a_file;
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
    function wp_send_json_success($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => true, 'status' => $status, 'data' => $data]));
    }
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => false, 'status' => $status, 'data' => $data]));
    }
}

/** Fake persisted order item. */
final class JaamR4aItem
{
    public function __construct(
        private int $id,
        private float $total,
        private float $quantity = 1,
        private ?string $code = null,
        private string $type = 'line_item',
        private int $orderId = 55,
        private float $tax = 0.0
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return $this->tax; }
    public function get_quantity(): float { return $this->quantity; }
    public function get_code(): ?string { return $this->code; }
    public function get_type(): string { return $this->type; }
    public function get_order_id(): int { return $this->orderId; }
}

/** Fake tax row: real WC_Order_Item_Tax API (NO get_total). */
final class JaamR4aTaxItem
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

/** Fake coupon row: real WC_Order_Item_Coupon API (NO get_total). */
final class JaamR4aCouponItem
{
    public function __construct(
        private int $id, private float $discount,
        private string $code, private int $orderId = 55,
        private float $discountTax = 0.0
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_discount(): float { return $this->discount; }
    public function get_discount_tax(): float { return $this->discountTax; }
    public function get_code(): string { return $this->code; }
    public function get_type(): string { return 'coupon'; }
    public function get_order_id(): int { return $this->orderId; }
}

/** Fake order; get_items() default mirrors Woo: line_item only. */
final class JaamR4aOrder
{
    /** @param array<string,JaamR4aItem[]> $itemsByType */
    public function __construct(
        private int $id,
        private float $total,
        private string $status,
        private bool $datePaid,
        private array $itemsByType = []
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->datePaid ? new DateTimeImmutable('@1700000000') : null;
    }
    /** @param string|string[] $types @return JaamR4aItem[] */
    public function get_items($types = 'line_item'): array
    {
        $out = [];
        foreach ((array) $types as $type) {
            $out = array_merge($out, $this->itemsByType[$type] ?? []);
        }
        return $out;
    }
}

final class Phase2FixRound4ATest extends TestCase
{
    /** @var array<int,array{event:string,details:array}> */
    private array $auditRows = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $event, int $actor, array $details): bool {
            $this->auditRows[] = ['event' => $event, 'details' => $details];
            return true;
        });
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_persisted_order_items'] = [];
        $this->setCaps(['edit_shop_orders', 'jaam_manage_orders',
            'jaam_manage_storefront', 'jaam_edit_prices']); // seller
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

    /** @param string[] $caps */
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

    private function paidOrder(): JaamR4aOrder
    {
        return new JaamR4aOrder(55, 10000000, 'completed', true, [
            'line_item' => [new JaamR4aItem(1, 9500000, 1)],
            'shipping' => [new JaamR4aItem(2, 500000, 1, null, 'shipping')],
            'fee' => [new JaamR4aItem(3, 0, 1, null, 'fee')],
            'coupon' => [new JaamR4aCouponItem(4, 100000, 'WELCOME')],
            'tax' => [new JaamR4aTaxItem(5, 900000)],
        ]);
    }

    /** @return array<string,mixed> persisted shape of the paid order */
    private function paidShape(): array
    {
        $order = $this->paidOrder();
        return MetaCapGuard::existingOrderShape(
            $order, MetaCapGuard::orderSnapshot($order));
    }

    // ---------- 2. money normalization mirrors Woo ----------

    public function testNormalizeMoneyMirrorsWooAdversarialVariants(): void
    {
        $negative = [
            '-9000000e0' => -90000000.0,      // scientific: Woo strips e
            "-9000000\u{200F}" => -9000000.0, // RTL mark glued
            '-9_000_000' => -9000000.0,       // underscore
            '-9000000%' => -9000000.0,        // percent suffix
            "-\u{200B}9000000" => -9000000.0, // zero-width space
            "-\u{FEFF}9000000" => -9000000.0, // BOM / ZWNBSP
            '+ -9000000' => -9000000.0,       // plus-space-minus
            '-9,000,000' => -9000000.0,
            '-9 000 000' => -9000000.0,
            "-\u{00A0}9\u{202F}000\u{066C}000" => -9000000.0,
            '-۹٬۰۰۰٬۰۰۰' => -9000000.0,       // Persian digits (stricter)
            '−9000000' => -9000000.0,          // unicode minus
            '-90%' => -90.0,
            '-0.5%' => -0.5,
            '-999999999999999999999' => -1.0e21,
        ];
        foreach ($negative as $raw => $expected) {
            self::assertSame($expected, MetaCapGuard::normalizeMoneyValue($raw),
                'variant ' . json_encode($raw));
        }
        // Legitimate values still read as themselves.
        self::assertSame(9000000.0, MetaCapGuard::normalizeMoneyValue('9,000,000'));
        self::assertSame(100.5, MetaCapGuard::normalizeMoneyValue('100.50'));
        self::assertSame(0.5, MetaCapGuard::normalizeMoneyValue('.5'));
        self::assertSame(100.0, MetaCapGuard::normalizeMoneyValue('+100'));
        self::assertSame(90.0, MetaCapGuard::normalizeMoneyValue('90%'));
        self::assertSame(0.0, MetaCapGuard::normalizeMoneyValue('0'));
        self::assertNull(MetaCapGuard::normalizeMoneyValue('abc'));
        self::assertNull(MetaCapGuard::normalizeMoneyValue('-'));
        self::assertNull(MetaCapGuard::normalizeMoneyValue(null));
        self::assertNull(MetaCapGuard::normalizeMoneyValue(['x']));
    }

    public function testNegativeFeeAjaxPercentAndScientificBlocked(): void
    {
        foreach (['-90%', '-9000000e0', "-9000000\u{200F}", '-9_000_000'] as $amount) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = []; // fresh audit window (r7 rate-limit)
            $_REQUEST = ['amount' => $amount, 'order_id' => 55, 'security' => 'nonce-order-item'];
            try {
                MetaCapGuard::guardNegativeFeeAjax();
                self::fail("fee amount {$amount} must be refused");
            } catch (RuntimeException $e) {
                self::assertStringContainsString('"status":403', $e->getMessage());
            }
            self::assertContains('refund_attempt_rejected', $this->auditEvents());
        }
        // Positive percent / flat fees pass untouched.
        foreach (['90%', '50000', '5e4'] as $amount) {
            $_REQUEST = ['amount' => $amount, 'order_id' => 55, 'security' => 'nonce-order-item'];
            MetaCapGuard::guardNegativeFeeAjax();
        }
        // Refund-cap holder passes even negative.
        $this->setCaps(['jaam_refund_orders']);
        $_REQUEST = ['amount' => '-90%', 'order_id' => 55, 'security' => 'nonce-order-item'];
        MetaCapGuard::guardNegativeFeeAjax();
    }

    public function testRestNegativeFeeScientificVariantDetected(): void
    {
        foreach (['-9000000e0', "-9000000\u{200F}", '-9_000_000', '-9000000%'] as $total) {
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                '/wc/v3/orders/55', 'PUT',
                ['fee_lines' => [['total' => $total]]]), $total);
        }
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55', 'PUT', ['fee_lines' => [['total' => '50000']]]));
    }

    // ---------- 3. existingOrderShape explicit types ----------

    public function testExistingShapeSeesShippingFeeCoupon(): void
    {
        $shape = $this->paidShape();
        self::assertArrayHasKey(1, $shape['items']); // line
        self::assertArrayHasKey(2, $shape['items']); // shipping
        self::assertArrayHasKey(3, $shape['items']); // fee
        self::assertSame(['WELCOME'], $shape['coupon_codes']);
        // The stub itself mirrors Woo's default, proving the
        // explicit-types call is what makes this pass.
        self::assertCount(1, $this->paidOrder()->get_items());
    }

    public function testRestShippingFeeCut403CouponEchoPasses(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $request = static fn (array $params) => new class($params) {
            public function __construct(private array $params) {}
            public function get_route(): string { return '/wc/v3/orders/55'; }
            public function get_method(): string { return 'PUT'; }
            public function get_params(): array { return $this->params; }
        };
        // Shipping cut: clean 403 at the pre-check (was a
        // dishonest 200 from the swallowed Woo-layer throw).
        $result = MetaCapGuard::guardRefundRest(null, null,
            $request(['shipping_lines' => [['id' => 2, 'total' => '0']]]));
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame(403, $result->get_error_data()['status']);
        // Fee row cut likewise.
        $GLOBALS['jaam_r3a_orders'][55] = new JaamR4aOrder(
            55, 10000000, 'completed', true, [
                'line_item' => [new JaamR4aItem(1, 9500000, 1)],
                'fee' => [new JaamR4aItem(3, 500000, 1, null, 'fee')],
            ]);
        $result = MetaCapGuard::guardRefundRest(null, null,
            $request(['fee_lines' => [['id' => 3, 'total' => '100']]]));
        self::assertInstanceOf(WP_Error::class, $result);
        // Echoing the order's OWN coupon_lines (normal REST
        // client pattern) is not a new coupon: no false 403.
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $result = MetaCapGuard::guardRefundRest(null, null, $request([
            'coupon_lines' => [['id' => 4, 'code' => 'welcome']],
            'billing' => ['first_name' => 'رضا'],
        ]));
        self::assertNull($result, 'existing coupon echo must pass');
        // A genuinely new coupon on the paid order still 403s.
        $result = MetaCapGuard::guardRefundRest(null, null,
            $request(['coupon_lines' => [['code' => 'ADMIN90']]]));
        self::assertInstanceOf(WP_Error::class, $result);
    }

    // ---------- 1. item-level paid-order gate ----------

    public function testOrderItemAjaxDecisionMatrix(): void
    {
        $shape = $this->paidShape();
        $blocked = [
            // remove_order_item deletes the paid line (+stock).
            ['remove_order_item', ['order_item_ids' => [1]]],
            ['remove_order_item', ['order_item_ids' => '1']],
            ['remove_order_item', ['order_item_ids' => [999]]], // unknown: fail-closed
            ['remove_order_tax', ['rate_id' => 5]], // real tax row id
            // save_order_items line-total cut / qty zero / wipe.
            ['save_order_items', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=100&line_subtotal[1]=100']],
            ['save_order_items', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=0&line_total[1]=9500000&line_subtotal[1]=9500000']],
            ['save_order_items', ['items' => 'order_item_id[]=1&order_item_qty[1]=1']],
            ['save_order_items', ['items' =>
                'shipping_method_id[]=2&shipping_cost[2]=0']],
            ['calc_line_taxes', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=100&line_subtotal[1]=9500000']],
            // add_order_item save-first cut riding along.
            ['add_order_item', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=100&line_subtotal[1]=100',
                'data' => [['id' => 9, 'qty' => 1]]]],
            ['add_coupon_discount', ['coupon' => 'ADMIN90']],
            ['add_order_fee', ['amount' => '-90%']],
            ['mark_order_status', ['status' => 'refunded']],
        ];
        foreach ($blocked as [$action, $request]) {
            self::assertNotNull(
                MetaCapGuard::orderItemAjaxReduction($action, $request, $shape),
                $action . ' must block: ' . json_encode($request));
        }
        $allowed = [
            // Removing the coupon row raises the total.
            ['remove_order_item', ['order_item_ids' => [4]]],
            ['remove_order_coupon', ['coupon' => 'WELCOME']],
            // Name-only / unchanged save.
            ['save_order_items', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=9500000&line_subtotal[1]=9500000']],
            // Increase.
            ['save_order_items', ['items' =>
                'order_item_id[]=1&order_item_qty[1]=2&line_total[1]=19000000&line_subtotal[1]=19000000']],
            ['add_order_item', ['data' => [['id' => 9, 'qty' => 1]]]],
            ['add_order_shipping', []],
            ['add_order_tax', ['rate_id' => 1]],
            ['add_order_fee', ['amount' => '50000']],
            ['add_coupon_discount', ['coupon' => 'welcome']], // already applied
            ['mark_order_status', ['status' => 'completed']],
        ];
        foreach ($allowed as [$action, $request]) {
            self::assertNull(
                MetaCapGuard::orderItemAjaxReduction($action, $request, $shape),
                $action . ' must pass: ' . json_encode($request));
        }
        // Unpaid order: everything is ordinary management.
        $unpaid = $shape;
        $unpaid['status'] = 'pending';
        $unpaid['date_paid'] = false;
        self::assertNull(MetaCapGuard::orderItemAjaxReduction(
            'remove_order_item', ['order_item_ids' => [1]], $unpaid));
        self::assertNull(MetaCapGuard::orderItemAjaxReduction(
            'add_coupon_discount', ['coupon' => 'ADMIN90'], $unpaid));
    }

    public function testItemAjaxHandlerBlocksBeforeAnyDbChange(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        // Simulated Woo handler effect: only runs if the
        // priority-0 guard lets the request through.
        $db = ['items' => [1 => 9500000, 2 => 500000], 'stock' => 3,
               'coupon_usage' => 0, 'notes' => 0];
        $wooRemove = static function () use (&$db): void {
            unset($db['items'][1]);
            $db['stock']++;
            $db['notes']++;
        };
        $_REQUEST = ['action' => 'woocommerce_remove_order_item',
            'order_id' => 55, 'order_item_ids' => [1],
            'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardOrderItemAjax();
            $wooRemove();
            self::fail('paid item removal must be refused at the guard');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertSame([1 => 9500000, 2 => 500000], $db['items'],
            'zero DB change: item row intact');
        self::assertSame(3, $db['stock'], 'zero DB change: no stock restore');
        self::assertSame(0, $db['notes']);
        self::assertContains('paid_order_reduction_rejected', $this->auditEvents());
        $details = $this->auditRows[0]['details'];
        self::assertSame('ajax_remove_order_item', $details['surface']);
        self::assertSame('paid_item_deleted', $details['reason']);

        // save_order_items cut: same zero-change refusal.
        $_REQUEST = ['action' => 'woocommerce_save_order_items',
            'order_id' => 55, 'security' => 'nonce-order-item',
            'items' => 'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=100&line_subtotal[1]=100'];
        try {
            MetaCapGuard::guardOrderItemAjax();
            self::fail('paid line cut must be refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertSame(9500000, $db['items'][1]);

        // Coupon on paid: refused before usage burn.
        $_REQUEST = ['action' => 'woocommerce_add_coupon_discount',
            'order_id' => 55, 'coupon' => 'ADMIN90',
            'security' => 'nonce-order-item'];
        try {
            MetaCapGuard::guardOrderItemAjax();
            $db['coupon_usage']++;
            self::fail('paid coupon must be refused');
        } catch (RuntimeException) {
        }
        self::assertSame(0, $db['coupon_usage']);

        // Unpaid order passes; refund-cap and system actors pass.
        $GLOBALS['jaam_r3a_orders'][56] = new JaamR4aOrder(
            56, 10000000, 'pending', false,
            ['line_item' => [new JaamR4aItem(1, 9500000, 1, null, 'line_item', 56)]]);
        $_REQUEST = ['action' => 'woocommerce_remove_order_item',
            'order_id' => 56, 'order_item_ids' => [1],
            'security' => 'nonce-order-item'];
        MetaCapGuard::guardOrderItemAjax();
        $this->setCaps(['jaam_refund_orders']);
        $_REQUEST = ['action' => 'woocommerce_remove_order_item',
            'order_id' => 55, 'order_item_ids' => [1],
            'security' => 'nonce-order-item'];
        MetaCapGuard::guardOrderItemAjax();
        $this->setCaps(['edit_shop_orders']);
        $this->setUser(0); // system actor
        MetaCapGuard::guardOrderItemAjax();
    }

    public function testItemHooksBlockDirectWrites(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $GLOBALS['jaam_persisted_order_items'][1] =
            new JaamR4aItem(1, 9500000, 1);
        // wc_save_order_items backstop throws before any write.
        try {
            MetaCapGuard::guardBeforeSaveOrderItems(55, [
                'order_item_id' => [1],
                'order_item_qty' => [1 => '1'],
                'line_total' => [1 => '100'],
                'line_subtotal' => [1 => '100'],
            ]);
            self::fail('before_save_order_items must throw on paid cut');
        } catch (Exception $e) {
            self::assertStringContainsString('پرداخت‌شده', $e->getMessage());
        }
        // wc_delete_order_item hook throws; pre-delete filter
        // refuses cleanly with false.
        try {
            MetaCapGuard::guardBeforeDeleteOrderItem(1);
            self::fail('before_delete_order_item must throw');
        } catch (Exception) {
        }
        self::assertFalse(MetaCapGuard::guardPreDeleteOrderItem(
            null, new JaamR4aItem(1, 9500000, 1), false));
        // Direct $item->set_total(cut); $item->save() shape.
        try {
            MetaCapGuard::guardBeforeOrderItemSave(
                new JaamR4aItem(1, 100, 1), null);
            self::fail('item save cut must throw');
        } catch (Exception) {
        }
        // New negative fee row from an order-editing actor.
        try {
            MetaCapGuard::guardBeforeOrderItemSave(
                new JaamR4aItem(0, -9000000, 1, null, 'fee'), null);
            self::fail('new negative fee item must throw');
        } catch (Exception) {
        }
        // New coupon row on paid order via add_item.
        try {
            MetaCapGuard::guardBeforeOrderItemSave(
                new JaamR4aItem(0, -9000000, 1, 'ADMIN90', 'coupon'), null);
            self::fail('new coupon item on paid order must throw');
        } catch (Exception) {
        }
        // Increases, coupon-row resave and unpaid pass.
        MetaCapGuard::guardBeforeOrderItemSave(
            new JaamR4aItem(1, 9900000, 1), null);
        MetaCapGuard::guardBeforeOrderItemSave(
            new JaamR4aItem(4, -100000, 1, 'WELCOME', 'coupon'), null);
        self::assertContains('paid_order_reduction_rejected', $this->auditEvents());
    }

    public function testAppliedCouponHookPreventsUsageBurn(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $usage = 0;
        try {
            // apply_coupon() fires this hook BEFORE save +
            // increase_usage_count(); the throw is the burn stop.
            MetaCapGuard::guardAppliedCoupon(
                new stdClass(), $this->paidOrder());
            $usage++;
            self::fail('coupon on paid order must throw before usage');
        } catch (Exception) {
        }
        self::assertSame(0, $usage);
        // Unpaid order coupon passes (ordinary management).
        $unpaid = new JaamR4aOrder(56, 10000000, 'pending', false);
        $GLOBALS['jaam_r3a_orders'][56] = $unpaid;
        MetaCapGuard::guardAppliedCoupon(new stdClass(), $unpaid);
    }

    // ---------- 4. status laundering / caps / actor-0 ----------

    public function testStatusOnlyPaidLaunderingBlocked(): void
    {
        $before = ['total' => 10000000.0, 'computed_total' => 10000000.0,
            'date_paid' => false, 'status' => 'completed'];
        $after = static fn (string $status, float $total = 10000000.0): array => [
            'total' => $total, 'computed_total' => $total,
            'date_paid' => false, 'status' => $status];
        self::assertSame('paid_status_downgraded',
            MetaCapGuard::paidOrderReductionReason($before, $after('pending')));
        self::assertSame('paid_status_downgraded',
            MetaCapGuard::paidOrderReductionReason($before, $after('cancelled')));
        self::assertSame('paid_status_downgraded',
            MetaCapGuard::paidOrderReductionReason($before, $after('on-hold')));
        self::assertNull(
            MetaCapGuard::paidOrderReductionReason($before, $after('processing')));
        // With date_paid the order stays paid: cancel is
        // ordinary seller work, reduction still gated after.
        $beforePaid = $before;
        $beforePaid['date_paid'] = true;
        $afterPaid = $after('cancelled');
        $afterPaid['date_paid'] = true;
        self::assertNull(
            MetaCapGuard::paidOrderReductionReason($beforePaid, $afterPaid));
        $afterCut = $after('cancelled', 100.0);
        $afterCut['date_paid'] = true;
        self::assertSame('total_reduced',
            MetaCapGuard::paidOrderReductionReason($beforePaid, $afterCut));
        // REST payload + mark_order_status shapes.
        $shape = $this->paidShape();
        $shape['date_paid'] = false;
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['status' => 'pending'], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['status' => 'processing'], $shape));
        self::assertSame('paid_status_downgraded',
            MetaCapGuard::orderItemAjaxReduction(
                'mark_order_status', ['status' => 'pending'], $shape));
    }

    public function testPerTabViewCapsFromMatrix(): void
    {
        $storefrontOnly = ['jaam_manage_storefront'];
        self::assertTrue(CapabilityMatrix::canViewTab($storefrontOnly, 'identity'));
        self::assertTrue(CapabilityMatrix::canViewTab($storefrontOnly, 'tools'));
        self::assertFalse(CapabilityMatrix::canViewTab($storefrontOnly, 'orders'),
            'any-view-cap must not fetch orders HTML');
        $ordersOnly = ['jaam_manage_orders'];
        self::assertTrue(CapabilityMatrix::canViewTab($ordersOnly, 'orders'));
        self::assertFalse(CapabilityMatrix::canViewTab($ordersOnly, 'identity'));
        $priceOnly = ['jaam_edit_prices'];
        self::assertTrue(CapabilityMatrix::canViewTab($priceOnly, 'shop'));
        self::assertFalse(CapabilityMatrix::canViewTab($priceOnly, 'orders'));
        self::assertFalse(CapabilityMatrix::canViewTab(['manage_options'], 'nope'),
            'unknown tab denied even for admin');
        self::assertTrue(CapabilityMatrix::canViewTab(
            ['manage_options', 'jaam_manage_orders'], 'orders'));
    }

    public function testSystemToolsActorZeroFailClosed(): void
    {
        $this->setUser(0);
        $result = SystemTools::runClearCache();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('اجرا نشد', $result['message']);
        self::assertContains('system_tool_run', $this->auditEvents(),
            'actor-0 refusal is audited, not silent');
        self::assertSame('no_actor', $this->auditRows[0]['details']['reason']);
    }

    // ---------- 5. draft seam / INF / held / uninstall ----------

    public function testDraftSaveSeamReturnsRealPersistence(): void
    {
        $changes = [1 => ['regular_price' => 100]];
        // Save closure persists nothing (architect probe):
        // autosave must NOT claim saved:true.
        $void = new PriceDraft(
            static fn (): ?array => null,
            static fn (): bool => false);
        self::assertFalse($void->autosave(7, $changes));
        $throwing = new PriceDraft(
            static fn (): ?array => null,
            static function (): bool { throw new RuntimeException('db down'); });
        self::assertFalse($throwing->autosave(7, $changes));
        $stored = null;
        $real = new PriceDraft(
            static function () use (&$stored): ?array { return $stored; },
            static function (int $uid, ?array $value) use (&$stored): bool {
                $stored = $value;
                return true;
            });
        self::assertTrue($real->autosave(7, $changes));
        self::assertSame($changes, $stored['changes']);
    }

    public function testDraftPercentInfRejected(): void
    {
        foreach (['1e999', '-1e999', 'INF', 'abc', '1001', '-101', ['x']] as $raw) {
            self::assertFalse(PricingHooks::parsePercentInput($raw)['valid'],
                'percent ' . json_encode($raw) . ' invalid');
        }
        self::assertSame(5.0, PricingHooks::parsePercentInput('5')['value']);
        self::assertSame(-5.5, PricingHooks::parsePercentInput('-5.5')['value']);
        self::assertNull(PricingHooks::parsePercentInput('')['value']);
        self::assertTrue(PricingHooks::parsePercentInput('')['valid']);
        // Legacy INF already in a draft never becomes a price.
        self::assertNull(PriceMath::applyPercent(1000000, INF));
        self::assertNull(PriceMath::applyPercent(1000000, NAN));
        $response = PricingHooks::draftAutosaveResponse(false, 0, 'percent_invalid');
        self::assertSame(422, $response['status']);
        self::assertSame('draft_percent_invalid', $response['body']['code']);
        self::assertFalse($response['body']['saved']);
    }

    /** @return array<string,mixed> applied batch with held rows */
    private function heldBatch(string $id, int $appliedAt, array $heldIds): array
    {
        $items = [];
        foreach ($heldIds as $productId) {
            $items[] = ['id' => $productId, 'sku' => 'S' . $productId,
                'expected_regular' => 1000000, 'expected_sale' => null,
                'new_regular' => 500000, 'new_sale' => null,
                'expected_stock_status' => 'instock',
                'new_stock_status' => 'instock',
                'status' => 'held', 'reasons' => ['change_over_20_percent']];
        }
        return ['batch_id' => $id, 'parent_batch_id' => null,
            'actor_id' => 7, 'source' => 'grid', 'status' => 'applied',
            'apply_token_hash' => null, 'token_expires_at' => null,
            'snapshot_hash' => '', 'items' => $items,
            'report' => [], 'created_at' => $appliedAt,
            'applied_at' => $appliedAt, 'claimed_at' => null];
    }

    public function testHeldQueueCrossBatchDedupeAndTruncationMeta(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_old', 1000, [1, 2]));
        $store->save($this->heldBatch('pb_new', 2000, [1, 3]));
        $batch = new BulkPriceBatch($store, static fn (): int => 3000);
        $view = $batch->heldQueueView();
        self::assertCount(3, $view['rows'], 'one decision per product');
        self::assertSame(3, $view['total']);
        self::assertSame(4, $view['raw_total']);
        self::assertSame(1, $view['duplicates_suppressed']);
        self::assertFalse($view['truncated']);
        $row1 = null;
        foreach ($view['rows'] as $row) {
            if (1 === (int) $row['id']) {
                $row1 = $row;
            }
        }
        self::assertSame('pb_new', $row1['batch_id'], 'newest proposal shown');
        self::assertSame(['pb_old'], $row1['duplicate_batch_ids']);
        self::assertSame(1000, $row1['held_since'],
            'deadline counts from the oldest held row');
        // Truncation meta surfaced, row beyond limit not silent.
        $limited = $batch->heldQueueView(2);
        self::assertTrue($limited['truncated']);
        self::assertSame(4, $limited['raw_total']);
    }

    public function testRejectHeldRowChildAndDuplicateIntegrity(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_old', 1000, [1, 2]));
        $store->save($this->heldBatch('pb_new', 2000, [1]));
        $audits = [];
        $batch = new BulkPriceBatch($store, static fn (): int => 3000,
            static function (string $e, int $a, array $d) use (&$audits): bool {
                $audits[] = [$e, $d];
                return true;
            });
        // Preview child containing product 1.
        $child = $this->heldBatch('pb_child', 2500, [1]);
        $child['status'] = 'preview';
        $child['parent_batch_id'] = 'pb_new';
        $child['items'][0]['status'] = 'changed';
        $child['token_expires_at'] = 9999;
        $store->save($child);

        $result = $batch->rejectHeldRow('pb_new', 1, 1);
        self::assertTrue($result['ok']);
        self::assertSame(['pb_old'], $result['also_rejected_batches'],
            'duplicate held row settles with the decision');
        self::assertSame('pb_child', $result['child_batch_id']);
        $childAfter = $store->get('pb_child');
        self::assertSame([], $childAfter['items'],
            'rejected row removed from preview child');
        self::assertLessThan(3000, $childAfter['token_expires_at'],
            'emptied child expires, not claimable');
        self::assertSame('rejected', $store->get('pb_old')['items'][0]['status']);
        self::assertSame('held', $store->get('pb_old')['items'][1]['status'],
            'other product stays queued');
        self::assertSame('price_held_rejected', $audits[0][0]);

        // Applying child refuses the reject.
        $store->save($this->heldBatch('pb_a', 1000, [5]));
        $applying = $this->heldBatch('pb_a_child', 1500, [5]);
        $applying['status'] = 'applying';
        $applying['parent_batch_id'] = 'pb_a';
        $store->save($applying);
        $result = $batch->rejectHeldRow('pb_a', 5, 1);
        self::assertFalse($result['ok']);
        self::assertSame('held_child_applying', $result['error']);
        self::assertSame('held', $store->get('pb_a')['items'][0]['status']);

        // Audit AFTER save: audit failure reports honestly
        // and the rejection stands (never audit-first).
        $store->save($this->heldBatch('pb_b', 1000, [6]));
        $failing = new BulkPriceBatch($store, static fn (): int => 3000,
            static fn (): bool => false);
        $result = $failing->rejectHeldRow('pb_b', 6, 1);
        self::assertFalse($result['ok']);
        self::assertSame('audit_failed', $result['error']);
        self::assertSame('rejected', $store->get('pb_b')['items'][0]['status'],
            'rejection persisted before the audit attempt');
    }

    public function testCreateHeldChildSkipsSupersededRows(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_old', 1000, [1]));
        $store->save($this->heldBatch('pb_new', 2000, [1]));
        $batch = new BulkPriceBatch($store, static fn (): int => 3000);
        $result = $batch->createHeldChild('pb_old', 1);
        self::assertFalse($result['ok']);
        self::assertSame('held_superseded', $result['error']);
        $result = $batch->createHeldChild('pb_new', 1);
        self::assertTrue(isset($result['batch_id']), 'newest batch decides');
    }

    public function testUninstallRemovesAuditAlertAndPhase1Residue(): void
    {
        $core = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        self::assertStringContainsString("'jaam_audit_failure_alert'", $core);
        self::assertStringContainsString(
            "wp_clear_scheduled_hook( 'jaam_price_batch_recovery_check' )", $core);
        self::assertStringContainsString("'jaamstore_index_version'", $core);
        self::assertStringContainsString("'jaam_catalog_index'", $core);
        self::assertStringContainsString("'jaam_sessions'", $core);
        // Fix round 5: exact namespace, no LIKE overreach.
        self::assertStringNotContainsString("esc_like( 'jaamstore_' )", $core);
        self::assertStringNotContainsString("esc_like( 'jaam_' )", $core);
        self::assertStringContainsString("'jaamstore_budget_drops'", $core);
        self::assertStringContainsString("'wc_orders_meta'", $core);
        self::assertStringContainsString("'commentmeta'", $core);
        // Dead tools slot gone from the panel.
        $panel = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        self::assertStringNotContainsString('jaam_panel_tools_extra', $panel);
    }

    // ---------- 6. perf guards ----------

    public function testPaidGuardEarlyExitForCustomerCheckout(): void
    {
        // Persisted order is PAID; the in-memory copy a
        // customer checkout saves is unpaid with a lower
        // total. A non-editor actor exits before the fresh
        // load (no throw); a seller with the same shapes is
        // gated (throw), proving the exit is actor-scoped.
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $inMemory = new JaamR4aOrder(55, 100, 'pending', false, [
            'line_item' => [new JaamR4aItem(1, 100, 1)],
        ]);
        $this->setCaps(['read']); // customer
        MetaCapGuard::guardPaidOrderSave($inMemory);
        $this->setCaps(['edit_shop_orders']); // seller
        try {
            MetaCapGuard::guardPaidOrderSave($inMemory);
            self::fail('seller save must still hit the paid gate');
        } catch (Exception $e) {
            self::assertStringContainsString('پرداخت‌شده', $e->getMessage());
        }
    }

    public function testSchemaSelfHealCachedNotEveryAdminInit(): void
    {
        $GLOBALS['jaam_test_options'][SchemaSetup::VERSION_OPTION] =
            SchemaSetup::VERSION;
        if (function_exists('delete_transient')) {
            delete_transient(SchemaSetup::SELF_HEAL_TRANSIENT);
        }
        $queries = 0;
        $wpdb = new class($queries) {
            public string $prefix = 'wp_';
            public function __construct(private int &$queries) {}
            public function prepare(string $sql, ...$args): string { return $sql; }
            public function get_results(string $sql, $format = null): array
            {
                $this->queries++;
                $rows = [];
                foreach (SchemaSetup::expectedColumns() as $suffix => $cols) {
                    foreach (array_keys($cols) as $col) {
                        $rows[] = ['table_name' => 'wp_' . $suffix,
                            'column_name' => $col];
                    }
                }
                return $rows;
            }
        };
        $GLOBALS['wpdb'] = $wpdb;
        self::assertFalse(SchemaSetup::ensureWithSelfHeal());
        self::assertSame(1, $queries, 'first check queries information_schema');
        self::assertFalse(SchemaSetup::ensureWithSelfHeal());
        self::assertSame(1, $queries,
            'second admin_init served from transient cache, no DDL query');
        // Injected wpdb (repair/tests) always really checks.
        self::assertFalse(SchemaSetup::ensureWithSelfHeal($wpdb));
        self::assertSame(2, $queries);
        if (function_exists('delete_transient')) {
            delete_transient(SchemaSetup::SELF_HEAL_TRANSIENT);
        }
    }

    public function testBulkPriceRejectionGracefulNotDie(): void
    {
        $post = (object) ['post_type' => 'product'];
        $_REQUEST = ['change_regular_price' => '1',
            '_regular_price' => '500000', 'change_stock' => '1'];
        // Seller: price keys stripped, other bulk fields stay.
        self::assertFalse(PricingHooks::guardBulkQuickEditPrice(424242, $post));
        self::assertArrayNotHasKey('change_regular_price', $_REQUEST);
        self::assertSame('1', $_REQUEST['change_stock'],
            'unrelated bulk fields still apply');
        self::assertContains('price_single_rejected', $this->auditEvents());
    }
}
