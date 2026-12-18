<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 7, agent A (core): audit-round-7
 * security/wp-woo/architect/seo-perf proven defects.
 *
 * - Parse exactly as Woo in priority-0 guards (absint /
 *   wc_clean(wp_unslash)): bulk negative product_id,
 *   order-item/status negative order_id, refund/download
 *   ids; nonce proof before refund audit + rate-limit.
 * - Bulk schedule + timed form sale-date day-truncation.
 * - REST meta id-form resolution, line-item internal meta,
 *   sku/name/tax_class paid identity (clean 403 shapes).
 * - Download grant proof loop/email/file + refunded ruling.
 * - Lease heartbeat >900s exactly-one, rollback
 *   all-conflict terminal state, recovery examined-work
 *   budget + preload bound + exact-exhaust rearm flag.
 * - Enumeration: refunds/preview, products/coupons batch,
 *   wp/v2/product, importer, order actions.
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\SaleDateClock;
use JaamStoreCore\Pricing\VariationBulkGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\DownloadAccessGuard;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Roles\OrderIdentityGuard;
use JaamStoreCore\Roles\WooRequestParse;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r7a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r7a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r7a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r7a_src . '/*/*.php') as $jaam_r7a_file) {
    require_once $jaam_r7a_file;
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action): bool
    {
        return 'nonce-' . $action === $nonce;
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
if (!function_exists('get_posts')) {
    function get_posts(array $args = []): mixed
    {
        $GLOBALS['jaam_search_test_calls'][] = $args;
        $handler = $GLOBALS['jaam_search_test_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        if (isset($args['post__in'])) {
            return array_map(
                static fn (int $id): object => (object) [
                    'ID' => $id, 'post_title' => 'محصول ' . $id,
                ], $args['post__in']);
        }
        if (array_key_exists('post_parent', $args)) {
            // post_parent-sensitive (r8 QA mutation lock):
            // a negative parent has no children in WP, so
            // absint->intval in VariationBulkGuard goes red.
            return (int) $args['post_parent'] > 0 ? [11] : [];
        }
        if ('product_variation' === ($args['post_type'] ?? '')) {
            return [71 => 9, 72 => 11]; // variation SKU id=>parent (T12)
        }
        if (isset($args['meta_query'])) {
            return [7, 9];
        }
        return [5, 7];
    }
}
if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => false, 'status' => $status, 'data' => $data]));
    }
}
if (!function_exists('wp_die')) {
    function wp_die(string $message = ''): void
    {
        throw new RuntimeException('die:' . $message);
    }
}

final class JaamR7aItem
{
    public function __construct(
        private int $id, private float $total,
        private string $type = 'line_item',
        private array $identity = [],
        private array $meta = [],
        private ?object $product = null,
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return $this->type; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return 0.0; }
    public function get_quantity(): float { return 1.0; }
    public function get_product_id(): int { return (int) ($this->identity['product_id'] ?? 100); }
    public function get_variation_id(): int { return (int) ($this->identity['variation_id'] ?? 0); }
    public function get_method_id(): string { return (string) ($this->identity['method_id'] ?? ''); }
    public function get_method_title(): string { return (string) ($this->identity['method_title'] ?? ''); }
    public function get_rate_id(): int { return (int) ($this->identity['rate_id'] ?? 0); }
    public function get_name(): string { return (string) ($this->identity['name'] ?? 'آیفون'); }
    public function get_tax_class(): string { return (string) ($this->identity['tax_class'] ?? ''); }
    public function get_meta_data(): array { return $this->meta; }
    public function get_product(): ?object { return $this->product; }
}

final class JaamR7aOrder
{
    public function __construct(
        private int $id = 55, private string $status = 'completed',
        private bool $paid = true, private array $items = [],
        private array $meta = [], private string $email = 'buyer@example.ir',
        private float $refunded = 0.0,
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return 10000000.0; }
    public function get_total_refunded(): float { return $this->refunded; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->paid ? new DateTimeImmutable('@1700000000') : null;
    }
    public function get_billing_email(): string { return $this->email; }
    public function get_items($types = 'line_item'): array
    {
        if (is_string($types)) {
            return $this->items[$types] ?? [];
        }
        $out = [];
        foreach ((array) $types as $t) {
            $out = array_merge($out, $this->items[$t] ?? []);
        }
        return $out;
    }
    public function get_discount_total(): float { return 0.0; }
    public function get_discount_tax(): float { return 0.0; }
    public function get_shipping_total(): float { return 500000.0; }
    public function get_shipping_tax(): float { return 0.0; }
    public function get_cart_tax(): float { return 900000.0; }
    public function get_total_tax(): float { return 900000.0; }
    public function get_customer_id(): int { return 42; }
    public function get_transaction_id(): string { return 'TXN-1'; }
    public function get_payment_method(): string { return 'zarinpal'; }
    public function get_payment_method_title(): string { return 'زرین‌پال'; }
    public function get_parent_id(): int { return 0; }
    public function get_date_completed(): ?object
    {
        return new DateTimeImmutable('@1700003600');
    }
    public function get_currency(): string { return 'IRT'; }
    public function get_meta_data(): array { return $this->meta; }
}

final class JaamR7aMeta
{
    public function __construct(private int $id, private string $key) {}
    public function get_data(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'value' => 'x'];
    }
}

final class Phase2FixRound7ATest extends TestCase
{
    private array $auditRows = [];
    private int $now = 1_800_000_000;
    private array $live = [];
    private array $writes = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $e, int $a, array $d): bool {
            $this->auditRows[] = ['event' => $e, 'details' => $d];
            return true;
        });
        $this->setCaps(['edit_shop_orders', 'edit_products',
            'jaam_manage_orders', 'jaam_edit_prices']);
        $this->setUser(7);
        $_REQUEST = $_POST = $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_download_permission'],
            $GLOBALS['jaam_search_test_handler'],
            $GLOBALS['jaam_d_products_handler']);
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $this->setUser(0);
        $_REQUEST = $_POST = $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['jaam_test_timezone'] = 'UTC';
        unset($GLOBALS['jaam_download_permission'],
            $GLOBALS['jaam_search_test_handler'],
            $GLOBALS['jaam_d_products_handler']);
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

    private function events(): array
    {
        return array_column($this->auditRows, 'event');
    }

    private function paidOrder(): JaamR7aOrder
    {
        $product = new class {
            public function get_sku(): string { return 'IPHONE-17'; }
        };
        return new JaamR7aOrder(55, 'completed', true, [
            'line_item' => [new JaamR7aItem(1, 9500000, 'line_item',
                ['product_id' => 100, 'name' => 'آیفون', 'tax_class' => ''],
                [new JaamR7aMeta(71, '_reduced_stock'),
                 new JaamR7aMeta(72, 'gift_note')], $product)],
        ], [new JaamR7aMeta(61, '_jaam_internal'),
            new JaamR7aMeta(62, 'customer_note')]);
    }

    /* ---- 1. exact Woo parsing ---- */

    public function testWooRequestParseMirrorsWoo(): void
    {
        self::assertSame(55, WooRequestParse::absint('-55'));
        self::assertSame(-55, WooRequestParse::intval('-55'));
        self::assertSame("a'b", WooRequestParse::text(" a\\'b\n"));
        self::assertSame([5, 7], WooRequestParse::absintList(['-5', '0', '7']));
        self::assertSame(['x' => 'y'], WooRequestParse::clean(['x' => ' y ']));
    }

    public function testBulkNegativeProductIdJudgedNotWavedThrough(): void
    {
        $this->setCaps(['edit_shop_orders', 'edit_products',
            'edit_product', 'jaam_edit_prices']);
        $variation = new class {
            public function get_id(): int { return 11; }
            public function get_parent_id(): int { return 100; }
            public function get_regular_price(): string { return '1000000'; }
            public function get_sale_price(): string { return ''; }
            public function get_name(): string { return 'تنوع'; }
            public function get_sku(): string { return 'V-11'; }
            public function get_stock_status(): string { return 'instock'; }
            public function get_meta(string $k): string { return ''; }
            public function get_category_ids(): array { return []; }
            public function get_status(): string { return 'publish'; }
        };
        // post_parent-sensitive handler (r8 QA): children
        // exist only for the absint parent 100; the
        // captured args assert post_parent=100 below, so
        // an absint->intval mutation cannot stay green.
        $GLOBALS['jaam_search_test_calls'] = [];
        $GLOBALS['jaam_search_test_handler'] =
            static fn (array $args): array =>
                100 === (int) ($args['post_parent'] ?? 0) ? [11] : [];
        $GLOBALS['jaam_d_products_handler'] =
            static fn (array $args): array => [$variation];
        // product_id=-100: Woo absints to 100 and executes;
        // the guard must judge (and refuse) the 99.9999% cut.
        $_POST = ['product_id' => '-100',
            'bulk_action' => 'variable_regular_price',
            'data' => ['value' => '1']];
        $_REQUEST = ['security' => 'nonce-bulk-edit-variations'];
        try {
            VariationBulkGuard::guard();
            self::fail('negative product_id bulk cut must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertNotContains('price_single_changed', $this->events());
        self::assertSame(100,
            $GLOBALS['jaam_search_test_calls'][0]['post_parent'] ?? null,
            'guard queries children of absint(product_id)');
        // Sale-from-regular 90% via negative id: refused too.
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $_POST = ['product_id' => '-100',
            'bulk_action' => 'variable_sale_price_from_regular_price',
            'data' => ['value' => '90%']];
        try {
            VariationBulkGuard::guard();
            self::fail('negative product_id 90% sale must refuse');
        } catch (RuntimeException) {
        }
        // Bad nonce: no audit, Woo refuses itself.
        $this->auditRows = [];
        $_REQUEST = ['security' => 'forged'];
        VariationBulkGuard::guard();
        self::assertSame([], $this->events());
        // Source: bounded children, no posts_per_page=-1.
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/VariationBulkGuard.php');
        self::assertStringNotContainsString("'posts_per_page' => -1", $src);
        self::assertStringContainsString('rowsByIds', $src);
    }

    public function testOrderItemNegativeOrderIdJudged(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $db = ['items' => [1 => 9500000], 'stock' => 3, 'notes' => 0];
        $_POST = ['order_id' => '-55', 'order_item_ids' => ['-1']];
        $_REQUEST = ['action' => 'woocommerce_remove_order_item',
            'security' => 'nonce-order-item'] + $_POST;
        try {
            MetaCapGuard::guardOrderItemAjax();
            unset($db['items'][1]); $db['stock']++; $db['notes']++;
            self::fail('negative order_id removal must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertSame([1 => 9500000], $db['items']);
        self::assertSame(3, $db['stock']);
        self::assertSame(0, $db['notes']);
        // mark_order_status negative + refunded: 403 page.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['order_id' => '-55', 'status' => 'refunded',
            '_wpnonce' => 'nonce-woocommerce-mark-order-status'];
        $_REQUEST = ['action' => 'woocommerce_mark_order_status'] + $_GET;
        $_POST = [];
        try {
            MetaCapGuard::guardOrderItemAjax();
            self::fail('negative order_id refunded status must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('دست نخورد', $e->getMessage());
        }
        // Bad nonce: no audit row (Woo dies itself).
        $this->auditRows = [];
        $_GET['_wpnonce'] = 'forged';
        $_REQUEST = ['action' => 'woocommerce_mark_order_status'] + $_GET;
        MetaCapGuard::guardOrderItemAjax();
        self::assertSame([], $this->events());
        // calc_line_taxes nonce is calc-totals in Woo, not
        // order-item: the guard must prove that one.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['order_id' => '-55',
            'items' => 'order_item_id[]=1&order_item_qty[1]=1&line_total[1]=100&line_subtotal[1]=100'];
        $_REQUEST = ['action' => 'woocommerce_calc_line_taxes',
            'security' => 'nonce-calc-totals'] + $_POST;
        try {
            MetaCapGuard::guardOrderItemAjax();
            self::fail('calc_line_taxes cut must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        // Pure reduction: negative item/rate ids absint-judged.
        $shape = MetaCapGuard::existingOrderShape(
            $this->paidOrder(), MetaCapGuard::orderSnapshot($this->paidOrder()));
        self::assertSame('paid_item_deleted',
            MetaCapGuard::orderItemAjaxReduction('remove_order_item',
                ['order_item_ids' => ['-1']], $shape));
        self::assertSame('cross_order_item',
            MetaCapGuard::orderItemAjaxReduction('remove_order_tax',
                ['rate_id' => '-99'], $shape));
    }

    public function testRefundAuditAfterNonceRateLimited(): void
    {
        // Bad nonce: no audit, no refusal (Woo dies -1).
        $_POST = ['refund_id' => '-9'];
        $_REQUEST = ['security' => 'forged'] + $_POST;
        MetaCapGuard::guardDeleteRefundAjax();
        MetaCapGuard::guardRefundAjax();
        self::assertSame([], $this->events());
        // Valid nonce seller: refused; varying refund ids
        // coalesce into one audit row per window.
        foreach (['-9', '10', '11'] as $id) {
            $_POST = ['refund_id' => $id];
            $_REQUEST = ['security' => 'nonce-order-item'] + $_POST;
            try {
                MetaCapGuard::guardDeleteRefundAjax();
                self::fail('seller delete_refund must refuse');
            } catch (RuntimeException) {
            }
        }
        self::assertSame(['refund_attempt_rejected'], $this->events());
        self::assertSame([9], $this->auditRows[0]['details']['refund_ids'],
            'negative refund_id absint-parsed as Woo does');
        // refund_line_items same gate.
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $_POST = ['order_id' => '-55'];
        $_REQUEST = ['security' => 'nonce-order-item'] + $_POST;
        try {
            MetaCapGuard::guardRefundAjax();
            self::fail('seller refund must refuse');
        } catch (RuntimeException) {
        }
        self::assertSame(['refund_attempt_rejected'], $this->events());
        // Cap holder passes both.
        $this->setCaps(['jaam_refund_orders', 'edit_shop_orders']);
        MetaCapGuard::guardDeleteRefundAjax();
        MetaCapGuard::guardRefundAjax();
    }

    /* ---- 2. sale-date day truncation ---- */

    public function testBulkScheduleAndFormBoundsTruncated(): void
    {
        // Manager bound: from 2027-01-10 12:00 Tehran.
        $from = SaleDateClock::parse('2027-01-10 12:00');
        $to = SaleDateClock::parse('2027-01-20', true);
        $row = ['id' => 11, 'regular_price' => 1000000,
            'sale_price' => 500000, 'sale_date_from' => $from,
            'sale_date_to' => $to, 'stock_status' => 'instock'];
        $baseline = static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
        // Posted 2027-01-10 18:00 looks like a shrink, Woo
        // stores 2027-01-10 00:00 = expansion of deep sale.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_schedule',
            ['date_from' => '2027-01-10 18:00', 'date_to' => 'false'],
            [$row], [], $baseline)['ok']);
        // Offset form crossing UTC date: Woo truncates on
        // the UTC date, setter reads it site-local.
        self::assertSame(SaleDateClock::parse('2027-01-09'),
            SaleDateClock::parseFormBound('2027-01-10T01:00+03:30'));
        self::assertSame(SaleDateClock::parse('2027-01-10'),
            SaleDateClock::parseFormBound('2027-01-10 18:00'));
        self::assertSame(SaleDateClock::parse('2027-01-20', true),
            SaleDateClock::parseFormBound('2027-01-20 01:00', true));
        // Array-shaped date: clean refusal, no warnings.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_schedule',
            ['date_from' => ['2027-01-10'], 'date_to' => 'false'],
            [$row], [], $baseline)['ok']);
        // Form helpers: timed truncates, quick-edit timed
        // leaves persisted bound (Woo ignores it), REST
        // parse keeps the instant.
        self::assertSame(SaleDateClock::parse('2027-01-10'),
            PricingHooks::parseFormSaleDate('2027-01-10 18:00'));
        self::assertSame($from, PricingHooks::parseQuickEditSaleDate(
            '2027-01-10 18:00', false, $from));
        self::assertSame(SaleDateClock::parse('2027-01-11'),
            PricingHooks::parseQuickEditSaleDate('2027-01-11', false, $from));
        self::assertSame($from, PricingHooks::parseSaleDate('2027-01-10 12:00'));
    }

    /* ---- 3. REST meta / identity ---- */

    public function testRestMetaIdFormAndLineMetaAndIdentity(): void
    {
        $order = $this->paidOrder();
        $shape = MetaCapGuard::existingOrderShape(
            $order, MetaCapGuard::orderSnapshot($order));
        // Id-form rename/delete of guarded rows.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['meta_data' => [['id' => 61, 'key' => 'innocent', 'value' => null]]],
            $shape), '_jaam_ row renamed by id');
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['meta_data' => [['id' => 62, 'key' => 'customer_note', 'value' => 'ok']]],
            $shape), 'ordinary row update by id passes');
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['meta_data' => [['id' => 999, 'key' => 'new_note', 'value' => 'x']]],
            $shape), 'unknown mid adds new ordinary row');
        // Nested line meta: internal key + id-form.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'meta_data' => [
                ['key' => '_reduced_stock', 'value' => '0']]]]], $shape));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'meta_data' => [
                ['id' => 71, 'key' => 'innocent', 'value' => null]]]]], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'meta_data' => [
                ['id' => 72, 'key' => 'gift_note', 'value' => 'ok']]]]], $shape));
        // Create payload nested internal meta (detector).
        self::assertTrue(MetaCapGuard::orderPayloadReducesMoney(
            ['line_items' => [['meta_data' => [
                ['key' => '_line_total', 'value' => '0']]]]]));
        self::assertTrue(MetaCapGuard::orderPayloadReducesMoney(
            ['coupon_lines' => [['meta_data' => [
                ['key' => 'discount_amount', 'value' => '0']]]]]));
        // sku identity: swap refused, echo + empty pass.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'sku' => 'OTHER-SKU']]], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'sku' => 'IPHONE-17']]], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'sku' => '']]], $shape));
        // name / tax_class identity on paid line.
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'name' => 'کالای دیگر']]], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'name' => 'آیفون']]], $shape));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'tax_class' => 'reduced-rate']]], $shape));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'tax_class' => 'standard']]], $shape),
            "'' persisted tax_class echoes as standard");
        // Product/coupon sensitive meta id-form.
        self::assertSame(['_regular_price'], PricingHooks::sensitiveMetaKeys(
            ['meta_data' => [['id' => 5, 'key' => 'innocent', 'value' => null]]],
            PricingHooks::PRODUCT_SENSITIVE_META, [5 => '_regular_price']));
        self::assertSame([], PricingHooks::sensitiveMetaKeys(
            ['meta_data' => [['id' => 6, 'key' => 'innocent', 'value' => 'x']]],
            PricingHooks::PRODUCT_SENSITIVE_META, [6 => 'innocent']));
    }

    /* ---- 4. download proof + refunded ruling ---- */

    public function testDownloadGrantProofAndRefundedRuling(): void
    {
        $order = new JaamR7aOrder(55, 'completed', true, [
            'line_item' => [new JaamR7aItem(1, 100, 'line_item',
                ['product_id' => 100])],
        ]);
        $GLOBALS['jaam_r3a_orders'][55] = $order;
        $withFile = new class {
            public function is_downloadable(): bool { return true; }
            public function get_downloads(): array { return ['f' => ['file' => 'x']]; }
        };
        $noFile = new class {
            public function is_downloadable(): bool { return true; }
            public function get_downloads(): array { return []; }
        };
        $GLOBALS['jaam_d_products'][100] = $withFile;
        $_REQUEST = ['security' => 'nonce-grant-access'];
        // Missing loop: Woo dies, no success audit.
        $_POST = ['order_id' => 55, 'product_ids' => [100]];
        DownloadAccessGuard::guardGrant();
        self::assertSame([], $this->events());
        // Negative product id absint-parsed: owned grant ok.
        $_POST = ['loop' => 0, 'order_id' => 55, 'product_ids' => ['-100']];
        DownloadAccessGuard::guardGrant();
        self::assertContains('download_access_granted', $this->events());
        // No files: rejection, never false success.
        $this->auditRows = [];
        $GLOBALS['jaam_d_products'][100] = $noFile;
        try {
            DownloadAccessGuard::guardGrant();
            self::fail('no-file grant must refuse');
        } catch (RuntimeException) {
        }
        self::assertNotContains('download_access_granted', $this->events());
        // Empty billing email: Woo dies before granting.
        $this->auditRows = [];
        $GLOBALS['jaam_d_products'][100] = $withFile;
        $GLOBALS['jaam_r3a_orders'][55] = new JaamR7aOrder(
            55, 'completed', true, ['line_item' => [
                new JaamR7aItem(1, 100, 'line_item', ['product_id' => 100])]],
            [], '');
        try {
            DownloadAccessGuard::guardGrant();
            self::fail('empty-email grant must refuse');
        } catch (RuntimeException) {
        }
        self::assertNotContains('download_access_granted', $this->events());
        // Refunded order: seller grant + regenerate refused,
        // admin goodwill grant audited.
        $refunded = new JaamR7aOrder(56, 'refunded', true, [
            'line_item' => [new JaamR7aItem(2, 100, 'line_item',
                ['product_id' => 100])],
        ], [], 'buyer@example.ir', 10000000.0);
        $GLOBALS['jaam_r3a_orders'][56] = $refunded;
        self::assertTrue(DownloadAccessGuard::orderIsRefunded($refunded));
        self::assertFalse(DownloadAccessGuard::orderIsPaid($refunded));
        $_POST = ['loop' => 0, 'order_id' => 56, 'product_ids' => [100]];
        try {
            DownloadAccessGuard::guardGrant();
            self::fail('refunded grant must refuse for seller');
        } catch (RuntimeException) {
        }
        $_POST = ['wc_order_action' => 'regenerate_download_permissions'];
        DownloadAccessGuard::guardRegenerate(56);
        self::assertArrayNotHasKey('wc_order_action', $_POST);
        $this->setCaps(['manage_options', 'edit_shop_orders']);
        $_POST = ['loop' => 0, 'order_id' => 56, 'product_ids' => [100]];
        DownloadAccessGuard::guardGrant();
        self::assertContains('download_access_granted', $this->events());
        // Revoke negative permission id: ownership judged.
        $this->setCaps(['edit_shop_orders']);
        $GLOBALS['jaam_download_permission'] =
            static fn (int $id): ?array => 9 === $id
                ? ['order_id' => 55, 'product_id' => 100,
                   'download_id' => 'dl-1'] : null;
        $_REQUEST = ['security' => 'nonce-revoke-access'];
        $_POST = ['order_id' => 55, 'product_id' => 100,
            'permission_id' => '-9', 'download_id' => 'dl-1'];
        DownloadAccessGuard::guardRevoke();
        self::assertContains('download_access_revoked', $this->events());
        $_POST['order_id'] = 66;
        try {
            DownloadAccessGuard::guardRevoke();
            self::fail('cross-order negative permission must refuse');
        } catch (RuntimeException) {
        }
    }

    /* ---- 5. enumeration ---- */

    public function testEnumerationCoverage(): void
    {
        // Refunds preview is a refund-cap surface.
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55/refunds/preview', 'POST', []));
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55/refunds/preview', 'GET', []));
        // Products/coupons batch: Woo batch_items calls
        // create_item/update_item per item, so the per-item
        // pre-insert guards are the batch guard (partial
        // success per item, documented). Sensitive meta in
        // a batch item is caught by the same scan.
        self::assertNotSame([], PricingHooks::sensitiveMetaKeys(
            ['meta_data' => [['key' => '_regular_price', 'value' => '1']]],
            PricingHooks::PRODUCT_SENSITIVE_META, []));
        self::assertNotSame([], PricingHooks::sensitiveMetaKeys(
            ['meta_data' => [['key' => 'free_shipping', 'value' => 'yes']]],
            PricingHooks::COUPON_SENSITIVE_META, []));
        // Importer + wp/v2/product: seller caps carry no
        // import/export/manage_woocommerce/delete_*; price
        // meta is not REST-registered, product edit/trash
        // is the operational edit_products surface.
        $caps = CapabilityMatrix::seller_caps();
        foreach (['import', 'export', 'manage_woocommerce',
                  'delete_products', 'delete_product',
                  'delete_shop_coupons', 'manage_options'] as $cap) {
            self::assertNotContains($cap, $caps, $cap);
        }
        self::assertContains('edit_products', $caps);
        // Order actions: operational mail stands, unknown
        // extension action stripped for seller, admin free.
        $_POST = ['wc_order_action' => 'send_order_details'];
        DownloadAccessGuard::guardRegenerate(55);
        self::assertSame('send_order_details', $_POST['wc_order_action']);
        $_POST = ['wc_order_action' => 'extension_evil_action'];
        DownloadAccessGuard::guardRegenerate(55);
        self::assertArrayNotHasKey('wc_order_action', $_POST);
        self::assertContains('order_action_rejected', $this->events());
        $this->setCaps(['manage_options', 'edit_shop_orders']);
        $_POST = ['wc_order_action' => 'extension_evil_action'];
        DownloadAccessGuard::guardRegenerate(55);
        self::assertSame('extension_evil_action', $_POST['wc_order_action']);
    }

    /* ---- 6. batch lease / rollback / recovery ---- */

    private function batchFixture(int $n, bool $conflict = false): array
    {
        $this->live = [];
        $rows = $changes = [];
        for ($id = 1; $id <= $n; $id++) {
            $rows[] = ['id' => $id, 'parent_id' => 0,
                'type' => 'simple', 'title' => 'p' . $id,
                'sku' => 'S-' . $id, 'category_ids' => [],
                'regular_price' => 1000000, 'sale_price' => null,
                'stock_status' => 'instock', 'inquiry' => false,
                'baseline_regular' => 1000000, 'baseline_sale' => null];
            $this->live[$id] = ['regular_price' => $conflict ? 777 : 1000000,
                'sale_price' => null, 'stock_status' => 'instock'];
            $changes[$id] = ['regular_price' => 1100000];
        }
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            fn (): int => $this->now,
            static fn (string $e): bool => true);
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, $changes), 7);
        return [$store, $batch, $issued];
    }

    private function currentRow(): callable
    {
        return fn (int $id): ?array => $this->live[$id] ?? null;
    }

    private function writer(): callable
    {
        return function (array $item): bool {
            $this->writes[] = (int) $item['id'];
            $this->live[(int) $item['id']] = [
                'regular_price' => $item['new_regular'] ?? null,
                'sale_price' => $item['new_sale'] ?? null,
                'stock_status' => (string) ($item['new_stock_status'] ?? 'instock')];
            return true;
        };
    }

    public function testLeaseHeartbeatLongSliceExactlyOne(): void
    {
        [, $batch, $issued] = $this->batchFixture(3);
        $this->writes = [];
        // Writer hangs past the 900s lease on row 1, then
        // recovery races inside it: recovery wins the claim,
        // finishes rows 2-3, original aborts claim_lost
        // before row 2 — each row written exactly once.
        $raced = false;
        $writer = function (array $item) use ($batch, &$raced): bool {
            $ok = ($this->writer())($item);
            if (!$raced) {
                $raced = true;
                $this->now += BulkPriceBatch::CLAIM_LEASE + 100;
                $batch->recoverStuck($this->currentRow(), $this->writer());
            }
            return $ok;
        };
        $result = $batch->apply($issued['batch_id'], $issued['token'],
            7, $this->currentRow(), $writer, false, 25);
        self::assertSame('claim_lost', $result['error']);
        sort($this->writes);
        self::assertSame([1, 2, 3], $this->writes,
            'exactly one executor writes each row');
        // Heartbeat renews a live slice: clock jumps past
        // lease between rows, no racer — slice completes.
        [, $batch2, $issued2] = $this->batchFixture(3);
        $this->writes = [];
        $slow = function (array $item): bool {
            $ok = ($this->writer())($item);
            $this->now += BulkPriceBatch::CLAIM_LEASE + 100;
            return $ok;
        };
        $result = $batch2->apply($issued2['batch_id'], $issued2['token'],
            7, $this->currentRow(), $slow, false, 25);
        self::assertTrue($result['ok']);
        self::assertTrue($result['complete']);
        self::assertSame(3, $result['examined']);
    }

    public function testRollbackAllConflictTerminalNoLoop(): void
    {
        [$store, $batch, $issued] = $this->batchFixture(60);
        $this->writes = [];
        $applied = $batch->apply($issued['batch_id'], $issued['token'],
            7, $this->currentRow(), $this->writer(), false, 100);
        self::assertTrue($applied['complete']);
        // Every row diverges after apply.
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 555;
        }
        $result = null;
        for ($i = 0; $i < 5; $i++) {
            $result = $batch->rollback($issued['batch_id'],
                $this->currentRow(), $this->writer(), 7, false, 25);
            if (!empty($result['complete'])) {
                break;
            }
        }
        self::assertSame('all_conflicts', $result['error']);
        self::assertTrue($result['complete']);
        $stored = $store->get($issued['batch_id']);
        self::assertSame('rollback_blocked', $stored['status'],
            'terminal state, not rolling_back loop');
        self::assertNull($stored['claimed_at']);
        // Recovery does not pick it up again.
        $this->now += BulkPriceBatch::CLAIM_LEASE + 100;
        self::assertSame([], $batch->recoverStuck(
            $this->currentRow(), $this->writer()));
        // Manual retry after fixing prices succeeds.
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 1100000;
        }
        $result = null;
        for ($i = 0; $i < 5; $i++) {
            $result = $batch->rollback($issued['batch_id'],
                $this->currentRow(), $this->writer(), 7, false, 25);
            if (!empty($result['complete'])) {
                break;
            }
        }
        self::assertTrue($result['ok']);
        self::assertSame('rolled_back',
            $store->get($issued['batch_id'])['status']);
    }

    public function testRecoveryExaminedBudgetPreloadAndRearm(): void
    {
        // 4 conflict batches x 100 rows, stuck applying:
        // one recovery call examines at most 25 rows total.
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            fn (): int => $this->now,
            static fn (string $e): bool => true);
        for ($b = 0; $b < 4; $b++) {
            $rows = $changes = [];
            for ($id = 1; $id <= 100; $id++) {
                $pid = $b * 1000 + $id;
                $rows[] = ['id' => $pid, 'parent_id' => 0,
                    'type' => 'simple', 'title' => 'p' . $pid,
                    'sku' => 'S-' . $pid, 'category_ids' => [],
                    'regular_price' => 1000000, 'sale_price' => null,
                    'stock_status' => 'instock', 'inquiry' => false,
                    'baseline_regular' => 1000000, 'baseline_sale' => null];
                $this->live[$pid] = ['regular_price' => 777,
                    'sale_price' => null, 'stock_status' => 'instock'];
                $changes[$pid] = ['regular_price' => 1100000];
            }
            $issued = $batch->createPreview(
                BulkPriceEditor::preview($rows, $changes), 7);
            $stored = $store->get($issued['batch_id']);
            $stored['status'] = 'applying';
            $stored['claimed_at'] = $this->now - 2000;
            $stored['token_expires_at'] = $this->now + 900;
            $store->save($stored);
        }
        $outcomes = $batch->recoverStuck(
            $this->currentRow(), $this->writer());
        $examined = array_sum(array_column($outcomes, 'examined'));
        self::assertLessThanOrEqual(25, $examined,
            'examined-work budget, not writes');
        self::assertSame(0, array_sum(array_column($outcomes, 'writes')));
        self::assertTrue(
            $outcomes[count($outcomes) - 1]['recovery_remaining'] ?? false,
            'exact exhaust with stuck batches left re-arms');
        // Preload bound: ids query is capped, one batch at
        // a time (attempt cap), source-level contract.
        self::assertSame(5, BulkPriceBatch::MAX_RECOVERY_BATCHES);
        self::assertCount(3, $store->stuckBatchIds($this->now - 900, 3));
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php');
        self::assertStringContainsString('recovery_remaining', $src);
        self::assertStringContainsString(
            "BulkPriceEditor::APPLY_CHUNK_ROWS,\n            static fn (array \$ids): array => WooPriceRepository::rowsByIds(\$ids)",
            $src, 'rollback handler prefetches rowsByIds');
    }
}
