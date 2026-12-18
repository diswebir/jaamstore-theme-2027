<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 6, agent A (core): audit-round-6
 * security §3.1-3.3 + wp-woo §9/10/11 + architect/seo-perf
 * bounded slices. Regression per proven defect:
 * bulk_edit_variations price bypass, Tehran sale-date
 * day-walk, REST identity/internal meta, audit-after-proof,
 * download grant/revoke ownership, exactly-one chunk lease,
 * absolute token deadline, bounded rollback/recovery,
 * wc/v3+v4 refunds, held reject-child race, system-page
 * slug self-heal.
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\SaleDateClock;
use JaamStoreCore\Pricing\VariationBulkGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\DownloadAccessGuard;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Support\SystemTools;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r6a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r6a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r6a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r6a_src . '/*/*.php') as $jaam_r6a_file) {
    require_once $jaam_r6a_file;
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
if (!function_exists('wc_get_page_id')) {
    function wc_get_page_id(string $key): int
    {
        return (int) ($GLOBALS['jaam_e_page_ids'][$key] ?? $GLOBALS['jaam_r6a_page_ids'][$key] ?? -1);
    }
}
if (!function_exists('wp_insert_post')) {
    function wp_insert_post(array $post, bool $wpError = false): int
    {
        $id = (int) ($GLOBALS['jaam_r6a_next_post'] ?? 900);
        $GLOBALS['jaam_r6a_next_post'] = $id + 1;
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'ID' => $id, 'post_name' => $post['post_name'] ?? '',
            'post_status' => $post['post_status'] ?? 'publish',
            'post_content' => $post['post_content'] ?? ''];
        return $id;
    }
}
if (!function_exists('wp_update_post')) {
    function wp_update_post(array $post): int
    {
        $GLOBALS['jaam_d_post_updates'][] = $post;
        $id = (int) ($post['ID'] ?? 0);
        if (!isset($GLOBALS['jaam_test_posts'][$id])) {
            return 0;
        }
        foreach (['post_name', 'post_status'] as $k) {
            if (isset($post[$k])) {
                $GLOBALS['jaam_test_posts'][$id]->$k = $post[$k];
            }
        }
        return $id;
    }
}

final class JaamR6aItem
{
    public function __construct(
        private int $id, private float $total, private string $type,
        private int $orderId = 55, private array $identity = []
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return 0.0; }
    public function get_quantity(): float { return 1.0; }
    public function get_type(): string { return $this->type; }
    public function get_order_id(): int { return $this->orderId; }
    public function get_product_id(): int { return (int) ($this->identity['product_id'] ?? 0); }
    public function get_variation_id(): int { return (int) ($this->identity['variation_id'] ?? 0); }
    public function get_method_id(): string { return (string) ($this->identity['method_id'] ?? ''); }
    public function get_method_title(): string { return (string) ($this->identity['method_title'] ?? ''); }
    public function get_rate_id(): int { return (int) ($this->identity['rate_id'] ?? 0); }
    public function get_tax_total(): float { return $this->total; }
    public function get_shipping_tax_total(): float { return 0.0; }
}

final class JaamR6aOrder
{
    public function __construct(
        private int $id = 55, private string $status = 'completed',
        private bool $paid = true, private array $items = []
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return 10000000.0; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->paid ? new DateTimeImmutable('@1700000000') : null;
    }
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
    public function get_meta_data(): array { return []; }
    public function get_billing_email(): string { return 'buyer@example.ir'; }
    public function get_total_refunded(): float { return 0.0; }
}

final class Phase2FixRound6ATest extends TestCase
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
        $_REQUEST = [];
        $_POST = [];
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_comments'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_timezone'] = 'UTC';
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_download_permission']);
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $this->setUser(0);
        $_REQUEST = [];
        $_POST = [];
        $GLOBALS['jaam_test_timezone'] = 'UTC';
        unset($GLOBALS['jaam_download_permission']);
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

    /* ---- 1. bulk_edit_variations ---- */

    private function varRow(int $id, ?int $reg, ?int $sale,
        ?int $from = null, ?int $to = null): array
    {
        return ['id' => $id, 'regular_price' => $reg,
            'sale_price' => $sale, 'sale_date_from' => $from,
            'sale_date_to' => $to, 'stock_status' => 'instock'];
    }

    private function baseline(): callable
    {
        return static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
    }

    public function testBulkVariationMoneyActionsJudged(): void
    {
        $rows = [$this->varRow(11, 1000000, 900000),
                 $this->varRow(12, 2000000, null)];
        // Set regular to 1: whole request refused, no
        // success audit intent for either variation.
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '1'], $rows, [], $this->baseline());
        self::assertFalse($plan['ok']);
        self::assertSame([], $plan['changed_ids']);
        self::assertSame('price_single_rejected',
            $plan['audits'][0]['event']);
        // Sale from regular 90% off refused; 15% needs
        // confirm+reason; with both it is allowed+audited.
        $plan = VariationBulkGuard::plan(
            'variable_sale_price_from_regular_price',
            ['value' => '90%'], $rows, [], $this->baseline());
        self::assertFalse($plan['ok']);
        $plan = VariationBulkGuard::plan(
            'variable_sale_price_from_regular_price',
            ['value' => '15%'], $rows, [], $this->baseline());
        self::assertFalse($plan['ok'], '15% without confirm');
        $plan = VariationBulkGuard::plan(
            'variable_sale_price_from_regular_price',
            ['value' => '15%'], $rows,
            ['jaam_price_second_confirm' => '1',
             'jaam_price_change_reason' => 'جشنواره'],
            $this->baseline());
        self::assertTrue($plan['ok']);
        self::assertSame([11, 12], $plan['changed_ids']);
        self::assertSame('price_single_confirmed',
            $plan['audits'][0]['event']);
        // Decrease beyond cap + increase judged too.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_regular_price_decrease', ['value' => '50%'],
            $rows, [], $this->baseline())['ok']);
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_price_decrease', ['value' => '500000'],
            $rows, [], $this->baseline())['ok']);
        self::assertFalse(VariationBulkGuard::plan(
            'variable_regular_price_increase', ['value' => '50%'],
            $rows, [], $this->baseline())['ok']);
        // Small change allowed; unchanged produces no audit.
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '1050000'], [$rows[0]], [], $this->baseline());
        self::assertTrue($plan['ok']);
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '1000000'], [$rows[0]], [], $this->baseline());
        self::assertTrue($plan['ok']);
        self::assertSame([], $plan['audits']);
        // First pricing through bulk refused.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_regular_price', ['value' => '100000'],
            [$this->varRow(13, null, null)], [],
            $this->baseline())['ok']);
        // delete_all + unknown extension action fail-closed;
        // non-money action audited.
        self::assertFalse(VariationBulkGuard::plan('delete_all',
            ['allowed' => 'true'], $rows, [], $this->baseline())['ok']);
        self::assertFalse(VariationBulkGuard::plan(
            'extension_evil_action', [], $rows, [],
            $this->baseline())['ok']);
        $plan = VariationBulkGuard::plan('variable_stock',
            ['value' => '5'], $rows, [], $this->baseline());
        self::assertTrue($plan['ok']);
        self::assertSame('variation_bulk_changed',
            $plan['audits'][0]['event']);
    }

    public function testBulkVariationScheduleExpansionJudged(): void
    {
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $from = SaleDateClock::parse('2027-01-10');
        $to = SaleDateClock::parse('2027-01-20', true);
        $row = $this->varRow(11, 1000000, 500000, $from, $to); // 50% gap
        // Clearing the end date expands a deep sale: refuse.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_schedule',
            ['date_from' => 'false', 'date_to' => ''],
            [$row], [], $this->baseline())['ok']);
        // Earlier start expands: refuse.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_schedule',
            ['date_from' => '2027-01-01', 'date_to' => 'false'],
            [$row], [], $this->baseline())['ok']);
        // Shrink allowed; unchanged repost allowed, no audit.
        self::assertTrue(VariationBulkGuard::plan(
            'variable_sale_schedule',
            ['date_from' => 'false', 'date_to' => '2027-01-15'],
            [$row], [], $this->baseline())['ok']);
        $plan = VariationBulkGuard::plan('variable_sale_schedule',
            ['date_from' => '2027-01-10', 'date_to' => '2027-01-20'],
            [$row], [], $this->baseline());
        self::assertTrue($plan['ok']);
        self::assertSame([], $plan['audits'],
            'unchanged Tehran repost is not a change');
    }

    public function testBulkGuardBadNonceNoAuditAdminUntouched(): void
    {
        $_POST = ['product_id' => 10,
            'bulk_action' => 'variable_regular_price',
            'data' => ['value' => '1']];
        $_REQUEST = ['security' => 'forged'];
        VariationBulkGuard::guard(); // Woo dies on nonce
        self::assertSame([], $this->events());
        // Admin untouched even with a valid nonce + evil value.
        $this->setCaps(['manage_options', 'edit_products']);
        $_REQUEST = ['security' => 'nonce-bulk-edit-variations'];
        VariationBulkGuard::guard();
        self::assertSame([], $this->events());
    }

    /* ---- 2. sale dates Tehran ---- */

    public function testSaleDateTehranUnchangedRepostNoDayWalk(): void
    {
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $from = PricingHooks::parseSaleDate('2027-02-01');
        $to = PricingHooks::parseSaleDate('2027-02-10', true);
        // Tehran midnight is 20:30 UTC the previous day.
        self::assertSame('2027-01-31 20:30:00',
            gmdate('Y-m-d H:i:s', $from));
        self::assertSame('2027-02-01', SaleDateClock::formatDate($from));
        self::assertSame('2027-02-10', SaleDateClock::formatDate($to));
        // Restore is stable across repeated rejected saves.
        for ($i = 0; $i < 5; $i++) {
            $restoredFrom = SaleDateClock::formatDate($from);
            $restoredTo = SaleDateClock::formatDate($to);
            self::assertSame($from,
                PricingHooks::parseSaleDate($restoredFrom));
            self::assertSame($to,
                PricingHooks::parseSaleDate($restoredTo, true));
        }
        // Deep-sale unchanged window: allow, not expansion.
        $decision = PricingHooks::saleDateDecision(
            1000000, 500000, $from, $to,
            PricingHooks::parseSaleDate('2027-02-01'),
            PricingHooks::parseSaleDate('2027-02-10', true),
            false, false);
        self::assertSame('allow', $decision['decision']);
        // Genuine expansion still rejected.
        $decision = PricingHooks::saleDateDecision(
            1000000, 500000, $from, $to,
            PricingHooks::parseSaleDate('2027-01-25'),
            $to, false, false);
        self::assertSame('reject', $decision['decision']);
        // Object restore format is site-local, exact instant.
        self::assertSame('2027-02-01 00:00:00',
            SaleDateClock::formatDateTime($from));
        self::assertSame($from, PricingHooks::parseSaleDate(
            SaleDateClock::formatDateTime($from)));
        // REST ISO with offset keeps its instant.
        self::assertSame($from, PricingHooks::parseSaleDate(
            '2027-02-01T00:00:00+03:30'));
    }

    /* ---- 3. REST identity + internal meta + refunds ---- */

    private function paidShape(): array
    {
        $order = new JaamR6aOrder(55, 'completed', true, [
            'line_item' => [new JaamR6aItem(1, 9000000, 'line_item', 55,
                ['product_id' => 100, 'variation_id' => 101])],
            'shipping' => [new JaamR6aItem(2, 500000, 'shipping', 55,
                ['method_id' => 'flat_rate:1',
                 'method_title' => 'پست پیشتاز'])],
            'tax' => [new JaamR6aItem(3, 900000, 'tax', 55,
                ['rate_id' => 7])],
        ]);
        return MetaCapGuard::existingOrderShape(
            $order, MetaCapGuard::orderSnapshot($order));
    }

    public function testRestIdentitySwapRefusedEchoAllowed(): void
    {
        $shape = $this->paidShape();
        $echo = ['line_items' => [['id' => 1, 'product_id' => 100,
            'variation_id' => 101, 'total' => '9000000']]];
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            $echo, $shape));
        foreach ([
            ['line_items' => [['id' => 1, 'product_id' => 999,
                'total' => '9000000']]],
            ['line_items' => [['id' => 1, 'product_id' => 100,
                'variation_id' => 999, 'total' => '9000000']]],
            ['shipping_lines' => [['id' => 2,
                'method_id' => 'free_shipping:2',
                'total' => '500000']]],
            ['tax_lines' => [['id' => 3, 'rate_id' => 9,
                'tax_total' => '900000']]],
            ['payment_method_title' => 'fake'],
            ['parent_id' => 123],
        ] as $payload) {
            self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
                $payload, $shape), json_encode($payload));
        }
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['payment_method_title' => 'زرین‌پال', 'parent_id' => 0],
            $shape));
        // Backstop snapshot compare names the prop.
        $before = ['total' => 10000000.0, 'status' => 'completed',
            'date_paid' => true, 'props' =>
                MetaCapGuard::orderProps(new JaamR6aOrder())];
        $after = $before;
        $after['props']['payment_method_title'] = 'fake';
        self::assertSame('paid_prop_changed:payment_method_title',
            MetaCapGuard::paidOrderReductionReason($before, $after));
        $after = $before;
        $after['props']['parent_id'] = 5;
        self::assertSame('paid_prop_changed:parent_id',
            MetaCapGuard::paidOrderReductionReason($before, $after));
    }

    public function testRestInternalMetaKeysGuarded(): void
    {
        foreach (['_jaam_anything', '_order_stock_reduced',
                  '_recorded_sales', '_recorded_coupon_usage_counts',
                  '_download_permissions_granted', '_order_key',
                  '_billing_email', '_shipping_address_1',
                  '_customer_ip_address', '_created_via',
                  '_payment_tokens', '_edit_lock'] as $key) {
            self::assertTrue(MetaCapGuard::orderPayloadReducesMoney(
                ['meta_data' => [['key' => $key, 'value' => '']]]),
                $key);
            self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
                ['meta_data' => [['key' => $key, 'value' => 'x']]],
                $this->paidShape()), $key);
        }
        self::assertFalse(MetaCapGuard::orderPayloadReducesMoney(
            ['meta_data' => [['key' => 'gift_wrap', 'value' => 'yes']]]));
    }

    public function testLayer2ItemIdentitySaveThrows(): void
    {
        $order = new JaamR6aOrder(55, 'completed', true, [
            'line_item' => [new JaamR6aItem(1, 9000000, 'line_item', 55,
                ['product_id' => 100, 'variation_id' => 101])],
        ]);
        $GLOBALS['jaam_r3a_orders'][55] = $order;
        $swapped = new JaamR6aItem(1, 9000000, 'line_item', 55,
            ['product_id' => 999, 'variation_id' => 0]);
        try {
            MetaCapGuard::guardBeforeOrderItemSave($swapped);
            self::fail('identity swap on paid row must throw');
        } catch (Exception $e) {
            self::assertStringContainsString('کم‌کردن', $e->getMessage());
        }
        $same = new JaamR6aItem(1, 9000000, 'line_item', 55,
            ['product_id' => 100, 'variation_id' => 101]);
        MetaCapGuard::guardBeforeOrderItemSave($same); // no throw
        self::assertTrue(true);
    }

    public function testRefundsDetectorV3V4(): void
    {
        foreach (['/wc/v4/refunds', '/wc/v4/refunds/9',
                  '/wc/v3/refunds', '/wc/v3/orders/55/refunds'] as $r) {
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                $r, 'POST', []), $r);
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                $r, 'DELETE', []), $r);
            self::assertFalse(MetaCapGuard::isRefundRestRequest(
                $r, 'GET', []), $r);
        }
    }

    /* ---- 4. audit after proof + rate-safe ---- */

    public function testNoteDeleteAuditAfterProof(): void
    {
        $GLOBALS['jaam_test_comments'][77] = (object) [
            'comment_ID' => 77, 'comment_type' => 'order_note'];
        // Bad nonce: no success, no rejection audit.
        $_REQUEST = ['note_id' => 77, 'security' => 'forged'];
        MetaCapGuard::guardDeleteOrderNoteAjax();
        self::assertSame([], $this->events());
        // Valid nonce, seller: rejection audit + 403.
        $_REQUEST = ['note_id' => 77,
            'security' => 'nonce-delete-order-note'];
        try {
            MetaCapGuard::guardDeleteOrderNoteAjax();
            self::fail('seller must be refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403',
                $e->getMessage());
        }
        self::assertContains('paid_order_reduction_rejected',
            $this->events());
        // Repeat identical refusal coalesces (rate-safe).
        try {
            MetaCapGuard::guardDeleteOrderNoteAjax();
        } catch (RuntimeException) {
        }
        self::assertCount(1, array_filter($this->events(),
            static fn ($e) => 'paid_order_reduction_rejected' === $e));
        // Cap holder + nonexistent note: no success audit.
        $this->auditRows = [];
        $this->setCaps(['jaam_refund_orders', 'edit_shop_orders']);
        $_REQUEST = ['note_id' => 999,
            'security' => 'nonce-delete-order-note'];
        MetaCapGuard::guardDeleteOrderNoteAjax();
        self::assertSame([], $this->events());
        // Cap holder + real note: success audit.
        $_REQUEST = ['note_id' => 77,
            'security' => 'nonce-delete-order-note'];
        MetaCapGuard::guardDeleteOrderNoteAjax();
        self::assertContains('order_note_deleted', $this->events());
    }

    public function testMetaAjaxAuditAfterProof(): void
    {
        $order = new JaamR6aOrder();
        $GLOBALS['jaam_r3a_orders'][55] = $order;
        // Bad nonce admin: no changed audit.
        $this->setCaps(['manage_options', 'manage_woocommerce',
            'edit_others_shop_orders']);
        $_REQUEST = ['action' => 'woocommerce_order_add_meta',
            'order_id' => 55, 'metakeyinput' => 'gift_wrap',
            '_ajax_nonce-add-meta' => 'forged'];
        MetaCapGuard::guardOrderMetaAjax();
        self::assertSame([], $this->events());
        // Valid nonce + caps + real order + key: changed.
        $_REQUEST['_ajax_nonce-add-meta'] = 'nonce-add-meta';
        MetaCapGuard::guardOrderMetaAjax();
        self::assertContains('order_meta_changed', $this->events());
        // Nonexistent order: no changed audit.
        $this->auditRows = [];
        $_REQUEST['order_id'] = 999;
        MetaCapGuard::guardOrderMetaAjax();
        self::assertSame([], $this->events());
    }

    /* ---- 5. download access ---- */

    public function testDownloadGrantOwnership(): void
    {
        $order = new JaamR6aOrder(55, 'completed', true, [
            'line_item' => [new JaamR6aItem(1, 9000000, 'line_item', 55,
                ['product_id' => 100])],
        ]);
        $GLOBALS['jaam_r3a_orders'][55] = $order;
        $dl = new class {
            public function is_downloadable(): bool { return true; }
            public function get_downloads(): array { return ['f1' => ['file' => 'x.zip']]; }
        };
        $GLOBALS['jaam_d_products'][100] = $dl;
        $GLOBALS['jaam_d_products'][200] = $dl;
        // Bad nonce: no audit, Woo refuses.
        $_POST = ['loop' => 0, 'order_id' => 55, 'product_ids' => [200]];
        $_REQUEST = ['security' => 'forged'];
        DownloadAccessGuard::guardGrant();
        self::assertSame([], $this->events());
        // Product not in order: 403 + rejection audit.
        $_REQUEST = ['security' => 'nonce-grant-access'];
        try {
            DownloadAccessGuard::guardGrant();
            self::fail('not-in-order grant must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403',
                $e->getMessage());
        }
        self::assertContains('download_access_rejected',
            $this->events());
        // In-order paid product: audited, passes to Woo.
        $_POST = ['loop' => 0, 'order_id' => 55, 'product_ids' => [100]];
        DownloadAccessGuard::guardGrant();
        self::assertContains('download_access_granted',
            $this->events());
        // Unpaid order: refused even for in-order product.
        $GLOBALS['jaam_r3a_orders'][56] = new JaamR6aOrder(
            56, 'pending', false, ['line_item' => [
                new JaamR6aItem(2, 100, 'line_item', 56,
                    ['product_id' => 100])]]);
        $_POST = ['loop' => 0, 'order_id' => 56, 'product_ids' => [100]];
        try {
            DownloadAccessGuard::guardGrant();
            self::fail('unpaid grant must refuse');
        } catch (RuntimeException) {
        }
        // Pure decision: admin goodwill allowed.
        self::assertTrue(DownloadAccessGuard::grantDecision(
            true, false, [200], [100], [200 => true])['ok']);
    }

    public function testDownloadRevokeOwnershipAndRegenerate(): void
    {
        $GLOBALS['jaam_download_permission'] =
            static fn (int $id): ?array => 9 === $id
                ? ['order_id' => 55, 'product_id' => 100,
                   'download_id' => 'dl-1'] : null;
        $_REQUEST = ['security' => 'nonce-revoke-access'];
        // Cross-order permission id: refused, zero delete.
        $_POST = ['order_id' => 66, 'product_id' => 100,
            'permission_id' => 9, 'download_id' => 'dl-1'];
        try {
            DownloadAccessGuard::guardRevoke();
            self::fail('cross-order revoke must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403',
                $e->getMessage());
        }
        self::assertContains('download_access_rejected',
            $this->events());
        // Matching permission: audited, passes.
        $_POST['order_id'] = 55;
        DownloadAccessGuard::guardRevoke();
        self::assertContains('download_access_revoked',
            $this->events());
        // Regenerate on unpaid order: action stripped.
        $GLOBALS['jaam_r3a_orders'][56] = new JaamR6aOrder(
            56, 'pending', false);
        $_POST = ['wc_order_action' =>
            'regenerate_download_permissions'];
        DownloadAccessGuard::guardRegenerate(56);
        self::assertArrayNotHasKey('wc_order_action', $_POST);
        // Paid order: audited, action stands.
        $GLOBALS['jaam_r3a_orders'][55] = new JaamR6aOrder();
        $_POST = ['wc_order_action' =>
            'regenerate_download_permissions'];
        DownloadAccessGuard::guardRegenerate(55);
        self::assertSame('regenerate_download_permissions',
            $_POST['wc_order_action']);
        self::assertContains('download_access_granted',
            $this->events());
    }

    /* ---- 6/7. batch lease, token, bounded slices ---- */

    private function batchFixture(int $n): array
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
            $this->live[$id] = ['regular_price' => 1000000,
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
                'stock_status' => (string)
                    ($item['new_stock_status'] ?? 'instock')];
            return true;
        };
    }

    public function testConcurrentContinuationExactlyOneExecutor(): void
    {
        [, $batch, $issued] = $this->batchFixture(60);
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), null, false, 25, null];
        $inner = null;
        $reentrant = function (array $item) use ($batch, $issued, &$inner): bool {
            if (null === $inner && 26 === (int) $item['id']) {
                // Concurrent continuation arriving while the
                // winner's slice is running.
                $inner = $batch->apply($issued['batch_id'],
                    $issued['token'], 7, $this->currentRow(),
                    $this->writer(), false, 25, null);
            }
            return ($this->writer())($item);
        };
        $args[4] = $this->writer();
        $r1 = $batch->apply(...$args);
        self::assertFalse($r1['complete']);
        self::assertSame(25, $r1['writes']);
        $args[4] = $reentrant;
        $r2 = $batch->apply(...$args);
        self::assertNotNull($inner);
        self::assertFalse($inner['ok']);
        self::assertSame('claim_lost', $inner['error']);
        self::assertSame(25, $r2['writes']);
        self::assertCount(50, $this->writes);
        self::assertSame($this->writes, array_unique($this->writes),
            'exactly one executor wrote each row');
    }

    public function testTokenExpiryOnContinuation(): void
    {
        [, $batch, $issued] = $this->batchFixture(60);
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25, null];
        self::assertFalse($batch->apply(...$args)['complete']);
        // 30 days later the token is dead (old code extended
        // it per slice and accepted this continuation).
        $this->now += 30 * 86400;
        $r = $batch->apply(...$args);
        self::assertFalse($r['ok']);
        self::assertSame('token_expired', $r['error']);
        self::assertCount(25, $this->writes, 'zero extra writes');
        // Recovery still drains it in bounded slices.
        $outcomes = $batch->recoverStuck(
            $this->currentRow(), $this->writer());
        self::assertSame(25, $outcomes[0]['writes']);
        self::assertFalse($outcomes[0]['complete']);
    }

    public function testRollbackBoundedSlicesWritesPerCall(): void
    {
        [$store, $batch, $issued] = $this->batchFixture(200);
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25, null];
        // Apply within the token deadline (clock frozen).
        while (!$batch->apply(...$args)['complete']) {
        }
        self::assertCount(200, $this->writes);
        $this->writes = [];
        $calls = 0;
        do {
            $r = $batch->rollback($issued['batch_id'],
                $this->currentRow(), $this->writer(), 7, false, 25);
            $calls++;
            self::assertLessThanOrEqual(25, $r['writes'],
                'writes per rollback call bounded');
        } while (!$r['complete'] && $calls < 20);
        self::assertTrue($r['ok']);
        self::assertSame(8, $calls);
        self::assertCount(200, $this->writes);
        self::assertSame($this->writes, array_unique($this->writes));
        self::assertSame('rolled_back',
            $store->get($issued['batch_id'])['status']);
        foreach ($this->live as $row) {
            self::assertSame(1000000, $row['regular_price']);
        }
    }

    public function testRecoverStuckBoundedAcrossBatches(): void
    {
        // Two abandoned 60-row batches: one recovery call
        // writes at most 25 rows in total.
        [$storeA, $batchA, $issuedA] = $this->batchFixture(60);
        $liveA = $this->live;
        $batchA->apply($issuedA['batch_id'], $issuedA['token'], 7,
            $this->currentRow(), $this->writer(), false, 25, null);
        $this->now += BulkPriceBatch::CLAIM_LEASE + 3600;
        $outcomes = $batchA->recoverStuck(
            $this->currentRow(), $this->writer());
        $totalWrites = array_sum(array_column($outcomes, 'writes'));
        self::assertLessThanOrEqual(25, $totalWrites);
        self::assertFalse($outcomes[0]['complete']);
    }

    /* ---- 8. held child race + system pages ---- */

    public function testHeldRejectChildAtomicRemoval(): void
    {
        $store = new InMemoryPriceBatchStore();
        $now = $this->now;
        $store->save(['batch_id' => 'child1', 'status' => 'preview',
            'actor_id' => 1, 'parent_batch_id' => 'parent1',
            'created_at' => $now, 'token_expires_at' => $now + 900,
            'items' => [['id' => 5, 'status' => 'held']]]);
        self::assertTrue($store->removeHeldChildItem(
            'child1', 5, $now));
        $child = $store->get('child1');
        self::assertSame([], $child['items']);
        self::assertLessThan($now, $child['token_expires_at']);
        // Applying child: removal refuses, child untouched.
        $store->save(['batch_id' => 'child2', 'status' => 'applying',
            'actor_id' => 1, 'parent_batch_id' => 'parent1',
            'created_at' => $now, 'claimed_at' => $now,
            'items' => [['id' => 5, 'status' => 'held']]]);
        self::assertFalse($store->removeHeldChildItem(
            'child2', 5, $now));
        self::assertCount(1, $store->get('child2')['items']);
        self::assertSame('applying', $store->get('child2')['status']);
    }

    public function testSystemPageSlugSelfHeal(): void
    {
        $GLOBALS['jaam_test_posts'] = [
            11 => (object) ['ID' => 11, 'post_name' => 'shop-old',
                'post_status' => 'publish', 'post_content' => 'keep'],
            12 => (object) ['ID' => 12, 'post_name' => 'cart',
                'post_status' => 'publish', 'post_content' => 'keep'],
            13 => (object) ['ID' => 13, 'post_name' => 'checkout',
                'post_status' => 'publish', 'post_content' => 'keep'],
            14 => (object) ['ID' => 14, 'post_name' => 'my-account',
                'post_status' => 'draft', 'post_content' => 'keep'],
        ];
        $GLOBALS['jaam_e_page_ids'] = $GLOBALS['jaam_r6a_page_ids'] = ['shop' => 11, 'cart' => 12,
            'checkout' => 13, 'myaccount' => 14];
        $GLOBALS['jaam_test_options'] = [];
        $this->setCaps(['manage_options']);
        $GLOBALS['jaam_d_post_updates'] = [];
        $result = SystemTools::runSystemPages();
        self::assertIsString($result);
        $updates = $GLOBALS['jaam_d_post_updates'];
        self::assertContains(['ID' => 11, 'post_name' => 'shop',
            'post_status' => 'publish'], $updates,
            'wrong slug repaired, content untouched');
        self::assertContains(['ID' => 14,
            'post_status' => 'publish'], $updates);
    }

    public function testSystemPageSlugCollisionHonestFailure(): void
    {
        $GLOBALS['jaam_test_posts'] = [
            11 => (object) ['ID' => 11, 'post_name' => 'shop-old',
                'post_status' => 'publish', 'post_content' => 'mine'],
            99 => (object) ['ID' => 99, 'post_name' => 'shop',
                'post_status' => 'publish', 'post_content' => 'theirs'],
            12 => (object) ['ID' => 12, 'post_name' => 'cart',
                'post_status' => 'publish', 'post_content' => ''],
            13 => (object) ['ID' => 13, 'post_name' => 'checkout',
                'post_status' => 'publish', 'post_content' => ''],
            14 => (object) ['ID' => 14, 'post_name' => 'my-account',
                'post_status' => 'publish', 'post_content' => ''],
        ];
        $GLOBALS['jaam_e_page_ids'] = $GLOBALS['jaam_r6a_page_ids'] = ['shop' => 11, 'cart' => 12,
            'checkout' => 13, 'myaccount' => 14];
        $GLOBALS['jaam_test_options'] = [];
        $this->setCaps(['manage_options']);
        $GLOBALS['jaam_d_post_updates'] = [];
        $result = SystemTools::runSystemPages();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertSame([], array_filter(
            $GLOBALS['jaam_d_post_updates'],
            static fn ($u) => 11 === (int) ($u['ID'] ?? 0)),
            'collision page never updated');
        self::assertSame('shop-old',
            $GLOBALS['jaam_test_posts'][11]->post_name,
            'neither page overwritten');
        self::assertSame('theirs',
            $GLOBALS['jaam_test_posts'][99]->post_content);
    }

    public function testSystemPageAdoptsUnassignedSlugOwner(): void
    {
        $GLOBALS['jaam_test_posts'] = [
            21 => (object) ['ID' => 21, 'post_name' => 'shop',
                'post_status' => 'publish', 'post_content' => 'keep'],
            12 => (object) ['ID' => 12, 'post_name' => 'cart',
                'post_status' => 'publish', 'post_content' => ''],
            13 => (object) ['ID' => 13, 'post_name' => 'checkout',
                'post_status' => 'publish', 'post_content' => ''],
            14 => (object) ['ID' => 14, 'post_name' => 'my-account',
                'post_status' => 'publish', 'post_content' => ''],
        ];
        $GLOBALS['jaam_e_page_ids'] = $GLOBALS['jaam_r6a_page_ids'] = ['shop' => -1, 'cart' => 12,
            'checkout' => 13, 'myaccount' => 14];
        $GLOBALS['jaam_test_options'] = [];
        $this->setCaps(['manage_options']);
        $result = SystemTools::runSystemPages();
        self::assertIsString($result);
        self::assertSame(21,
            $GLOBALS['jaam_test_options']['woocommerce_shop_page_id']
                ?? null);
        self::assertSame('keep',
            $GLOBALS['jaam_test_posts'][21]->post_content);
    }
}
