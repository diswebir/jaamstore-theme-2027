<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 8, agent A (core): audit-round-8
 * security/wp-woo/architect/QA proven defects.
 *
 * - Nonce-field fallback bypass: WooRequestParse::nonce
 *   mirrors check_ajax_referer (named field if isset,
 *   else _ajax_nonce, else _wpnonce) for every priority-0
 *   guard; mark_order_status keeps check_admin_referer
 *   semantics (no fallback).
 * - REST body-id override: mismatch + create-with-id
 *   refused for orders/products/variations/coupons.
 * - Scientific-notation price: wc_format_decimal mirror
 *   in every price parse (95e4 judged as stored 954).
 * - Sale-date exotic formats: literal gmdate(strtotime)
 *   truncation mirror (@epoch, named tz, GMT+3, relative).
 * - Rollback stranding: completion with any conflicts
 *   seals rollback_blocked, conflict rows retryable,
 *   non-ok + conflict_count, blocked transition audited.
 * - Draft strict read-back, REST rejection audit
 *   rate-limit pre-auth, enumeration naming, QA locks.
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\SaleDateClock;
use JaamStoreCore\Pricing\VariationBulkGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\DownloadAccessGuard;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Roles\WooRequestParse;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r8a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r8a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r8a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r8a_src . '/*/*.php') as $jaam_r8a_file) {
    require_once $jaam_r8a_file;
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
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        return (object) ['products' => [], 'total' => 0,
            'max_num_pages' => 1];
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
        if (array_key_exists('post_parent', $args)) {
            return (int) $args['post_parent'] > 0 ? [11] : [];
        }
        if (isset($args['post__in'])) {
            return array_map(
                static fn (int $id): object => (object) [
                    'ID' => $id, 'post_title' => 'محصول ' . $id],
                $args['post__in']);
        }
        if ('product_variation' === ($args['post_type'] ?? '')) {
            return [71 => 9, 72 => 11]; // variation SKU id=>parent (T12)
        }
        return isset($args['meta_query']) ? [7, 9] : [5, 7];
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

final class JaamR8aMeta
{
    public function __construct(private int $id, private string $key) {}
    public function get_data(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'value' => 'x'];
    }
}

final class JaamR8aItem
{
    public function __construct(
        private int $id = 1, private float $total = 9500000.0,
        private array $meta = []
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return 'line_item'; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return 0.0; }
    public function get_quantity(): float { return 1.0; }
    public function get_product_id(): int { return 100; }
    public function get_variation_id(): int { return 0; }
    public function get_name(): string { return 'آیفون'; }
    public function get_tax_class(): string { return ''; }
    public function get_meta_data(): array { return $this->meta; }
    public function get_product(): ?object
    {
        return new class {
            public function get_sku(): string { return 'IPHONE-17'; }
        };
    }
}

final class JaamR8aOrder
{
    public function __construct(
        private int $id = 55, private string $status = 'completed',
        private bool $paid = true, private array $items = [],
        private array $meta = []
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return 10000000.0; }
    public function get_total_refunded(): float { return 0.0; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->paid ? new DateTimeImmutable('@1700000000') : null;
    }
    public function get_billing_email(): string
    {
        return 'buyer@example.ir';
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
    public function get_meta_data(): array { return $this->meta; }
}

final class JaamR8aProduct
{
    public function __construct(
        private int $id = 100, private string $regular = '1000000',
        private string $sale = '', private int $parent = 0
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return $this->parent; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_name(): string { return 'محصول'; }
    public function get_sku(): string { return 'SKU-' . $this->id; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_meta(string $k): string { return ''; }
    public function get_category_ids(): array { return []; }
    public function get_status(): string { return 'publish'; }
    public function get_date_on_sale_from(): ?object { return null; }
    public function get_date_on_sale_to(): ?object { return null; }
    public function get_date_modified(): ?object { return null; }
    public function is_downloadable(): bool { return true; }
    public function get_downloads(): array
    {
        return ['f' => ['file' => 'x']];
    }
}

final class JaamR8aRequest
{
    public function __construct(
        private string $route, private string $method,
        private array $params
    ) {}
    public function get_route(): string { return $this->route; }
    public function get_method(): string { return $this->method; }
    public function get_params(): array { return $this->params; }
    public function set_param(string $k, mixed $v): void
    {
        $this->params[$k] = $v;
    }
}

final class Phase2FixRound8ATest extends TestCase
{
    private array $auditRows = [];
    private int $now = 1_800_000_000;
    private array $live = [];
    private array $writes = [];
    private array $batchEvents = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $e, int $a, array $d): bool {
            $this->auditRows[] = ['event' => $e, 'details' => $d];
            return true;
        });
        $this->setCaps(['edit_shop_orders', 'edit_products',
            'edit_product', 'edit_shop_coupons', 'jaam_manage_orders',
            'jaam_edit_prices']);
        $this->setUser(7);
        $_REQUEST = $_POST = $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['jaam_search_test_calls'] = [];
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

    private function paidOrder(int $id = 55): JaamR8aOrder
    {
        return new JaamR8aOrder($id, 'completed', true, [
            'line_item' => [new JaamR8aItem(1, 9500000.0, [
                new JaamR8aMeta(71, '_reduced_stock'),
                new JaamR8aMeta(72, 'gift_note')])],
        ], [new JaamR8aMeta(61, '_jaam_internal'),
            new JaamR8aMeta(62, 'customer_note')]);
    }

    private function expectRefusal(callable $fn, string $what): void
    {
        try {
            $fn();
            self::fail($what . ' must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('403', $e->getMessage(), $what);
        }
    }

    /* ---- 1. nonce-field fallback ---- */

    public function testNonceFallbackChainExact(): void
    {
        $n = static fn (array $r, string $f = 'security',
            bool $fb = true): string =>
            WooRequestParse::nonce($r, $f, $fb);
        self::assertSame('A', $n(['security' => 'A',
            '_ajax_nonce' => 'B', '_wpnonce' => 'C']));
        self::assertSame('B', $n(['_ajax_nonce' => 'B',
            '_wpnonce' => 'C']), 'security absent: _ajax_nonce wins');
        self::assertSame('C', $n(['_wpnonce' => 'C']));
        self::assertSame('', $n(['security' => '',
            '_wpnonce' => 'C']), 'present-empty does NOT fall back');
        self::assertSame('C', $n(['security' => null,
            '_wpnonce' => 'C']), 'present-null isset() falls back');
        self::assertSame('B', $n(['_ajax_nonce' => 'B'],
            '_ajax_nonce-add-meta'));
        self::assertSame('C', $n(['_wpnonce' => 'C'], '_ajax_nonce'),
            'delete-meta pure fallback chain');
        self::assertSame('', $n(['_ajax_nonce' => 'B'],
            '_wpnonce', false), 'check_admin_referer: no fallback');
        self::assertSame('', $n(['security' => ['x'],
            '_wpnonce' => 'C']), 'array nonce never verifies');
    }

    public function testBulkRenamedNonceJudged(): void
    {
        $variation = new JaamR8aProduct(11, '1000000', '', 100);
        $GLOBALS['jaam_search_test_handler'] =
            static fn (array $args): array =>
                100 === (int) ($args['post_parent'] ?? 0) ? [11] : [];
        $GLOBALS['jaam_d_products_handler'] =
            static fn (array $args): array => [$variation];
        $GLOBALS['jaam_d_products'][11] = $variation;
        foreach (['_wpnonce', '_ajax_nonce'] as $field) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $_POST = ['product_id' => '100',
                'bulk_action' => 'variable_sale_price',
                'data' => ['value' => '1']];
            $_REQUEST = [$field => 'nonce-bulk-edit-variations'];
            $this->expectRefusal(
                static fn () => VariationBulkGuard::guard(),
                'bulk cut with nonce renamed to ' . $field);
            self::assertContains('price_single_rejected', $this->events());
            self::assertNotContains('price_single_changed', $this->events());
        }
        // security='' + valid _wpnonce: Woo dies itself,
        // guard returns with no audit (exact isset shape).
        $this->auditRows = [];
        $_REQUEST = ['security' => '',
            '_wpnonce' => 'nonce-bulk-edit-variations'];
        VariationBulkGuard::guard();
        self::assertSame([], $this->events());
        // _ajax_nonce invalid shadows valid _wpnonce in Woo.
        $_REQUEST = ['_ajax_nonce' => 'forged',
            '_wpnonce' => 'nonce-bulk-edit-variations'];
        VariationBulkGuard::guard();
        self::assertSame([], $this->events());
    }

    public function testDownloadRenamedNonceJudged(): void
    {
        $unpaid = new JaamR8aOrder(56, 'pending', false, [
            'line_item' => [new JaamR8aItem(2, 100.0)]]);
        $GLOBALS['jaam_r3a_orders'][56] = $unpaid;
        $GLOBALS['jaam_d_products'][100] = new JaamR8aProduct(100);
        foreach (['_wpnonce', '_ajax_nonce'] as $field) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $_POST = ['loop' => 0, 'order_id' => 56,
                'product_ids' => [100]];
            $_REQUEST = [$field => 'nonce-grant-access'];
            $this->expectRefusal(
                static fn () => DownloadAccessGuard::guardGrant(),
                'unpaid grant renamed ' . $field);
            self::assertNotContains('download_access_granted',
                $this->events());
        }
        // Revoke another order's permission, renamed nonce.
        $GLOBALS['jaam_download_permission'] =
            static fn (int $id): ?array => ['order_id' => 55,
                'product_id' => 100, 'download_id' => 'dl-1'];
        foreach (['_wpnonce', '_ajax_nonce'] as $field) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $_POST = ['order_id' => 56, 'product_id' => 100,
                'permission_id' => 9, 'download_id' => 'dl-1'];
            $_REQUEST = [$field => 'nonce-revoke-access'];
            $this->expectRefusal(
                static fn () => DownloadAccessGuard::guardRevoke(),
                'cross-order revoke renamed ' . $field);
            self::assertNotContains('download_access_revoked',
                $this->events());
        }
    }

    public function testPaidItemAndAjaxGuardsRenamedNonce(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        foreach (['_wpnonce', '_ajax_nonce'] as $field) {
            // Paid-item removal: stock/note side effects must
            // never start; the guard refuses before Woo.
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $_POST = ['order_id' => '55', 'order_item_ids' => ['1']];
            $_REQUEST = ['action' => 'woocommerce_remove_order_item',
                $field => 'nonce-order-item'] + $_POST;
            $this->expectRefusal(
                static fn () => MetaCapGuard::guardOrderItemAjax(),
                'paid removal renamed ' . $field);
            // Refund + delete-refund + negative fee + note.
            $_POST = ['order_id' => '55'];
            $_REQUEST = [$field => 'nonce-order-item'] + $_POST;
            $this->expectRefusal(
                static fn () => MetaCapGuard::guardRefundAjax(),
                'refund renamed ' . $field);
            $_POST = ['refund_id' => '9'];
            $_REQUEST = [$field => 'nonce-order-item'] + $_POST;
            $this->expectRefusal(
                static fn () => MetaCapGuard::guardDeleteRefundAjax(),
                'delete-refund renamed ' . $field);
            $_POST = ['order_id' => '55', 'amount' => '-1000'];
            $_REQUEST = [$field => 'nonce-order-item'] + $_POST;
            $this->expectRefusal(
                static fn () => MetaCapGuard::guardNegativeFeeAjax(),
                'negative fee renamed ' . $field);
            $_POST = ['note_id' => '77'];
            $_REQUEST = [$field => 'nonce-delete-order-note'] + $_POST;
            $this->expectRefusal(
                static fn () => MetaCapGuard::guardDeleteOrderNoteAjax(),
                'delete-note renamed ' . $field);
        }
        // Order-meta delete: named _ajax_nonce absent, valid
        // nonce renamed to _wpnonce (pure fallback chain).
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $_POST = ['order_id' => '55', 'id' => '61'];
        $_REQUEST = ['action' => 'woocommerce_order_delete_meta',
            '_wpnonce' => 'nonce-delete-meta_61'] + $_POST;
        $this->expectRefusal(
            static fn () => MetaCapGuard::guardOrderMetaAjax(),
            'order-meta delete renamed _wpnonce');
        // Add-meta: _ajax_nonce-add-meta absent, _wpnonce.
        $_POST = ['order_id' => '55',
            'metakeyinput' => '_jaam_evil', 'metavalue' => '1'];
        $_REQUEST = ['action' => 'woocommerce_order_add_meta',
            '_wpnonce' => 'nonce-add-meta'] + $_POST;
        $this->expectRefusal(
            static fn () => MetaCapGuard::guardOrderMetaAjax(),
            'order-meta add renamed _wpnonce');
        // mark_order_status: _ajax_nonce alone is NOT a
        // fallback (check_admin_referer); Woo refuses, so
        // the guard returns unaudited. _wpnonce judges.
        $this->auditRows = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['order_id' => '55', 'status' => 'refunded',
            '_ajax_nonce' => 'nonce-woocommerce-mark-order-status'];
        $_REQUEST = ['action' => 'woocommerce_mark_order_status'] + $_GET;
        $_POST = [];
        MetaCapGuard::guardOrderItemAjax();
        self::assertSame([], $this->events(),
            'mark with _ajax_nonce only: Woo dies, no audit');
        $_GET = ['order_id' => '55', 'status' => 'refunded',
            '_wpnonce' => 'nonce-woocommerce-mark-order-status'];
        $_REQUEST = ['action' => 'woocommerce_mark_order_status'] + $_GET;
        try {
            MetaCapGuard::guardOrderItemAjax();
            self::fail('mark refunded with _wpnonce must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('دست نخورد', $e->getMessage());
        }
    }

    /* ---- 2. REST body-id override ---- */

    public function testRestOrderBodyIdOverrideRefused(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder(55);
        $GLOBALS['jaam_r3a_orders'][56] = new JaamR8aOrder(
            56, 'pending', false, [
                'line_item' => [new JaamR8aItem(2, 100.0)]],
            [new JaamR8aMeta(63, 'customer_note')]);
        $shapes = [
            'meta id-form' => ['id' => 55, 'meta_data' => [
                ['id' => 61, 'key' => 'innocent', 'value' => null]]],
            'line _reduced_stock' => ['id' => 55, 'line_items' => [
                ['id' => 1, 'meta_data' => [
                    ['key' => '_reduced_stock', 'value' => '0']]]]],
            'line name' => ['id' => 55, 'line_items' => [
                ['id' => 1, 'name' => 'کالای دیگر']]],
            'line tax_class' => ['id' => 55, 'line_items' => [
                ['id' => 1, 'tax_class' => 'reduced-rate']]],
            'innocent mismatch' => ['id' => 55,
                'billing' => ['first_name' => 'x']],
            'negative body id' => ['id' => -55,
                'billing' => ['first_name' => 'x']],
        ];
        foreach ($shapes as $label => $params) {
            $result = MetaCapGuard::guardRefundRest(null, null,
                new JaamR8aRequest('/wc/v3/orders/56', 'PUT', $params));
            self::assertInstanceOf('WP_Error', $result, $label);
            self::assertSame(403, $result->get_error_data()['status'],
                $label);
        }
        // Matching route/body id with innocent edit passes
        // the id gate (paid identity still judged below).
        $result = MetaCapGuard::guardRefundRest(null, null,
            new JaamR8aRequest('/wc/v3/orders/56', 'PUT',
                ['id' => 56, 'billing' => ['first_name' => 'x']]));
        self::assertNull($result, 'matching id innocent edit');
        // Matching id + guarded paid shape still refused by
        // the paid payload judge, not waved through.
        $result = MetaCapGuard::guardRefundRest(null, null,
            new JaamR8aRequest('/wc/v3/orders/55', 'PUT',
                ['id' => 55, 'meta_data' => [
                    ['id' => 61, 'key' => 'innocent', 'value' => null]]]));
        self::assertInstanceOf('WP_Error', $result,
            'matching id meta id-form on paid order');
    }

    public function testRestOrderCreateWithIdRefused(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder(55);
        $cases = [
            ['/wc/v3/orders', 'POST', ['id' => 55,
                'meta_data' => [['id' => 61, 'key' => 'innocent',
                    'value' => null]]]],
            ['/wc/v3/orders', 'POST', ['id' => -55,
                'status' => 'pending']],
            ['/wc/v3/orders/batch', 'POST', ['create' => [
                ['id' => 55, 'line_items' => [
                    ['id' => 1, 'name' => 'کالای دیگر']]]]]],
            ['/wc/v3/orders/batch', 'POST', ['id' => 55,
                'create' => [['status' => 'pending']]]],
        ];
        foreach ($cases as [$route, $method, $params]) {
            $result = MetaCapGuard::guardRefundRest(null, null,
                new JaamR8aRequest($route, $method, $params));
            self::assertInstanceOf('WP_Error', $result,
                $route . ' create-with-id');
            self::assertSame('rest_create_with_id',
                $result->get_error_data()['details']['reason']);
        }
        // Clean create + clean batch update pass the gate.
        self::assertNull(MetaCapGuard::guardRefundRest(null, null,
            new JaamR8aRequest('/wc/v3/orders', 'POST',
                ['status' => 'pending'])));
        self::assertNull(MetaCapGuard::restOrderIdViolation(
            '/wc/v3/orders/batch', 'POST',
            ['update' => [['id' => 55, 'status' => 'processing']]]));
        // Batch update negative id judged as the paid order.
        $result = MetaCapGuard::guardRefundRest(null, null,
            new JaamR8aRequest('/wc/v3/orders/batch', 'POST',
                ['update' => [['id' => -55, 'meta_data' => [
                    ['id' => 61, 'key' => 'innocent',
                        'value' => null]]]]]));
        self::assertInstanceOf('WP_Error', $result,
            'batch update -paid meta id-form');
    }

    public function testRestProductCouponVariationIdOverride(): void
    {
        $product = new JaamR8aProduct(100);
        // Create with existing id (batch create shape too:
        // Woo calls create_item per item, creating=true).
        foreach ([true, 1] as $creating) {
            $result = PricingHooks::guardProductRest($product,
                new JaamR8aRequest('/wc/v3/products', 'POST',
                    ['id' => 100, 'regular_price' => '1']),
                $creating);
            self::assertInstanceOf('WP_Error', $result,
                'product create-with-id');
        }
        // Update route/body mismatch.
        $result = PricingHooks::guardProductRest($product,
            new JaamR8aRequest('/wc/v3/products/101', 'PUT',
                ['id' => 100, 'regular_price' => '1']), false);
        self::assertInstanceOf('WP_Error', $result,
            'product body-id mismatch');
        // Variation create-with-id + mismatch.
        $variation = new JaamR8aProduct(11, '1000000', '', 100);
        $result = PricingHooks::guardVariationRest($variation,
            new JaamR8aRequest(
                '/wc/v3/products/100/variations', 'POST',
                ['id' => 11, 'regular_price' => '1']), true);
        self::assertInstanceOf('WP_Error', $result,
            'variation create-with-id');
        $result = PricingHooks::guardVariationRest($variation,
            new JaamR8aRequest(
                '/wc/v3/products/100/variations/12', 'PUT',
                ['id' => 11, 'regular_price' => '1']), false);
        self::assertInstanceOf('WP_Error', $result,
            'variation body-id mismatch');
        // Coupon create-with-id + mismatch (seller caps).
        $coupon = new class {
            public function get_id(): int { return 9; }
        };
        $result = PricingHooks::guardCouponRest($coupon,
            new JaamR8aRequest('/wc/v3/coupons', 'POST',
                ['id' => 9, 'amount' => '90']), true);
        self::assertInstanceOf('WP_Error', $result,
            'coupon create-with-id');
        self::assertSame('coupon_cap_exceeded',
            $result->get_error_code());
        $result = PricingHooks::guardCouponRest($coupon,
            new JaamR8aRequest('/wc/v3/coupons/10', 'PUT',
                ['id' => 9, 'amount' => '90']), false);
        self::assertInstanceOf('WP_Error', $result,
            'coupon body-id mismatch');
        // Clean create (no id) is not refused by the id gate:
        // product first-pricing substitute path may still
        // judge price, so assert only no id-mismatch audit.
        $this->auditRows = [];
        PricingHooks::guardProductRest(new JaamR8aProduct(0),
            new JaamR8aRequest('/wc/v3/products', 'POST',
                ['name' => 'تازه', 'regular_price' => '1000000']),
            true);
        foreach ($this->auditRows as $row) {
            self::assertNotSame('rest_id_mismatch',
                $row['details']['surface'] ?? null);
        }
    }

    /* ---- 3. scientific-notation price ---- */

    public function testDecimalMirrorJudgedAsStored(): void
    {
        $cases = [
            '95e4' => 954.0, '1e6' => 16.0, '9.5E5' => 9.55,
            '0xF4240' => 4240.0, '950,000' => 950000.0,
            '950 000' => 950000.0, '1.000.000' => 1000.0,
            '-95e4' => -954.0, '+100' => 100.0, '.5' => 0.5,
        ];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected,
                WooRequestParse::decimal($raw), $raw);
        }
        self::assertNull(WooRequestParse::decimal('abc'));
        self::assertNull(WooRequestParse::decimal('۹۵۰۰۰۰'),
            'Persian digits stripped exactly as Woo stores');
        self::assertSame(954, WooRequestParse::priceInt('95e4'));
        // Order money: positive Persian judged as stored 0/
        // null, negative Persian still refused stricter.
        self::assertNull(MetaCapGuard::normalizeMoneyValue('۹۵۰۰۰۰'));
        self::assertSame(-9000000.0,
            MetaCapGuard::normalizeMoneyValue('-۹۰۰۰۰۰۰'));
        self::assertSame(954.0,
            MetaCapGuard::normalizeMoneyValue('95e4'));
    }

    public function testBulkScientificPriceRefused(): void
    {
        $row = ['id' => 11, 'regular_price' => 1000000,
            'sale_price' => null, 'sale_date_from' => null,
            'sale_date_to' => null, 'stock_status' => 'instock'];
        $baseline = static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
        // Set sale 95e4: judged 954 (deep cut), not 950000.
        $plan = VariationBulkGuard::plan('variable_sale_price',
            ['value' => '95e4'], [$row], [], $baseline);
        self::assertFalse($plan['ok']);
        self::assertSame(954,
            $plan['audits'][0]['details']['new_sale'],
            'audit records the stored value, not 950000');
        foreach (['1e6', '9.5E5', '0xF4240'] as $raw) {
            self::assertFalse(VariationBulkGuard::plan(
                'variable_sale_price', ['value' => $raw],
                [$row], [], $baseline)['ok'], $raw);
        }
        // Comma form stores 950000: 5% sale, allowed.
        $plan = VariationBulkGuard::plan('variable_sale_price',
            ['value' => '950,000'], [$row], [], $baseline);
        self::assertTrue($plan['ok'], 'comma judged as stored');
        self::assertSame(950000,
            $plan['audits'][0]['details']['new_sale']);
        // Adjust percent 9e0%: Woo decimal percent = 90%.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_regular_price_decrease', ['value' => '9e0%'],
            [$row], [], $baseline)['ok'], 'adjust 9e0% = 90%');
        // Sale-from 9e1%: Woo is_numeric float = 90%.
        self::assertFalse(VariationBulkGuard::plan(
            'variable_sale_price_from_regular_price',
            ['value' => '9e1%'], [$row], [], $baseline)['ok']);
        // Fixed decrease 950,000: Woo arithmetic adjusts
        // 950 only, judged as stored (allowed, audit exact).
        $plan = VariationBulkGuard::plan(
            'variable_regular_price_decrease',
            ['value' => '950,000'], [$row], [], $baseline);
        self::assertTrue($plan['ok']);
        self::assertSame(999050,
            $plan['audits'][0]['details']['new_regular']);
    }

    public function testFormQuickRestCouponScientificPrice(): void
    {
        $GLOBALS['jaam_d_products'][100] = new JaamR8aProduct(100);
        // Product form: sale 95e4 judged 954, restored.
        $_POST = ['_regular_price' => '1000000',
            '_sale_price' => '95e4'];
        self::assertFalse(PricingHooks::guardSinglePrice(100));
        self::assertSame('', $_POST['_sale_price'],
            'persisted sale restored');
        $rejected = array_filter($this->auditRows,
            static fn (array $r): bool =>
                'price_single_rejected' === $r['event']);
        self::assertSame(954,
            array_values($rejected)[0]['details']['new_sale']);
        // Quick edit same shape.
        $_REQUEST = ['woocommerce_quick_edit' => '1',
            '_regular_price' => '1000000', '_sale_price' => '95e4'];
        $_POST = $_REQUEST;
        self::assertFalse(PricingHooks::guardBulkQuickEditPrice(
            100, (object) ['post_type' => 'product']));
        // REST product sale 95e4 refused pre-insert.
        $result = PricingHooks::guardProductRest(
            new JaamR8aProduct(100),
            new JaamR8aRequest('/wc/v3/products/100', 'PUT',
                ['id' => 100, 'sale_price' => '95e4']), false);
        self::assertInstanceOf('WP_Error', $result, 'REST 95e4');
        // Coupon percent 3e1: Woo stores 31 > cap 30.
        $decision = CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'percent', 'amount' => '3e1',
            'minimum_amount' => 0, 'free_shipping' => false,
            'expiry_days_from_creation' => 10,
            'usage_limit' => 5, 'usage_limit_per_user' => 1], 30.0);
        self::assertFalse($decision['ok'], 'coupon 3e1 = 31%');
        $decision = CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'percent', 'amount' => '30',
            'minimum_amount' => 0, 'free_shipping' => false,
            'expiry_days_from_creation' => 10,
            'usage_limit' => 5, 'usage_limit_per_user' => 1], 30.0);
        self::assertTrue($decision['ok'], 'coupon 30% at cap');
    }

    /* ---- 4. sale-date exotic formats ---- */

    public function testSaleDateExoticFormatsMirrorWoo(): void
    {
        // Woo stored bound: gmdate('Y-m-d', strtotime(text))
        // read site-local (Tehran). Each exotic form below
        // truncates on the UTC date, one day earlier than
        // the written Tehran date.
        $dec19 = SaleDateClock::parse('2026-12-19');
        $dec20 = SaleDateClock::parse('2026-12-20');
        self::assertSame($dec19, SaleDateClock::parseFormBound(
            '2026-12-20 01:00 Asia/Tehran'));
        self::assertSame($dec19, SaleDateClock::parseFormBound(
            '2026-12-20 01:00 GMT+3'));
        self::assertSame($dec19, SaleDateClock::parseFormBound(
            '2026-12-20T01:00+03:30'));
        self::assertSame($dec19, SaleDateClock::parseFormBound(
            '2026-12-20 01:00+03:30'));
        // @epoch for 2026-12-20 01:00 Tehran.
        $epoch = (new DateTimeImmutable(
            '2026-12-20 01:00', new DateTimeZone('Asia/Tehran')))
            ->getTimestamp();
        self::assertSame($dec19, SaleDateClock::parseFormBound(
            '@' . $epoch));
        // Naive + date-only keep the written date.
        self::assertSame($dec20, SaleDateClock::parseFormBound(
            '2026-12-20 18:00'));
        self::assertSame($dec20, SaleDateClock::parseFormBound(
            '2026-12-20'));
        // To-bound: UTC date (19th) end-of-day Tehran.
        self::assertSame(SaleDateClock::parse('2026-12-19', true),
            SaleDateClock::parseFormBound(
                '2026-12-20 01:00 Asia/Tehran', true));
        // Relative forms judged as Woo stores them: the
        // same gmdate(strtotime()) computation under UTC.
        $prev = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $expected = SaleDateClock::parse(
                gmdate('Y-m-d', strtotime('tomorrow')));
            $expectedPlus = SaleDateClock::parse(
                gmdate('Y-m-d', strtotime('+2 days')));
        } finally {
            date_default_timezone_set($prev);
        }
        self::assertSame($expected,
            SaleDateClock::parseFormBound('tomorrow'));
        self::assertSame($expectedPlus,
            SaleDateClock::parseFormBound('+2 days'));
        // Bulk schedule: exotic from-bound expanding a deep
        // sale one day earlier is refused, not a shrink.
        $row = ['id' => 11, 'regular_price' => 1000000,
            'sale_price' => 500000,
            'sale_date_from' => SaleDateClock::parse('2026-12-20'),
            'sale_date_to' => SaleDateClock::parse('2026-12-30', true),
            'stock_status' => 'instock'];
        $baseline = static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
        foreach (['2026-12-20 01:00 Asia/Tehran',
                  '2026-12-20 01:00 GMT+3', '@' . $epoch] as $raw) {
            self::assertFalse(VariationBulkGuard::plan(
                'variable_sale_schedule',
                ['date_from' => $raw, 'date_to' => 'false'],
                [$row], [], $baseline)['ok'], $raw);
        }
    }

    /* ---- 5. rollback stranding ---- */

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
                'baseline_regular' => 1000000,
                'baseline_sale' => null];
            $this->live[$id] = ['regular_price' => 1000000,
                'sale_price' => null, 'stock_status' => 'instock'];
            $changes[$id] = ['regular_price' => 1100000];
        }
        $store = new InMemoryPriceBatchStore();
        $this->batchEvents = [];
        $batch = new BulkPriceBatch($store,
            fn (): int => $this->now,
            function (string $e, int $a, array $d): bool {
                $this->batchEvents[] = ['event' => $e, 'details' => $d];
                return true;
            });
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, $changes), 7);
        $applied = $batch->apply($issued['batch_id'],
            $issued['token'], 7, $this->currentRow(),
            $this->writer(), false, 1000);
        self::assertTrue($applied['complete']);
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

    private function rollbackUntilComplete(
        BulkPriceBatch $batch, string $batchId
    ): array {
        $result = null;
        for ($i = 0; $i < 10; $i++) {
            $result = $batch->rollback($batchId,
                $this->currentRow(), $this->writer(), 7, false, 25);
            if (!empty($result['complete'])) {
                break;
            }
        }
        return $result;
    }

    public function testRollbackChunkedConflictStrandingFixed(): void
    {
        [$store, $batch, $issued] = $this->batchFixture(30);
        // All 30 diverge after apply.
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 555;
        }
        // Slice 1: 25 conflicts, incomplete.
        $slice1 = $batch->rollback($issued['batch_id'],
            $this->currentRow(), $this->writer(), 7, false, 25);
        self::assertFalse($slice1['complete']);
        self::assertSame(25, $slice1['conflict_count']);
        self::assertSame(25, $slice1['progress']['conflicts']);
        // Merchant fixes prices, presses continue: slice 2
        // restores 5, completion must NOT seal rolled_back.
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 1100000;
        }
        $slice2 = $batch->rollback($issued['batch_id'],
            $this->currentRow(), $this->writer(), 7, false, 25);
        self::assertTrue($slice2['complete']);
        self::assertFalse($slice2['ok'], 'non-ok with conflicts');
        self::assertSame('rollback_conflicts', $slice2['error']);
        self::assertSame(25, $slice2['conflict_count']);
        self::assertCount(5, $slice2['restored']);
        $stored = $store->get($issued['batch_id']);
        self::assertSame('rollback_blocked', $stored['status']);
        self::assertNull($stored['claimed_at']);
        $retryable = array_filter($stored['items'],
            static fn (array $i): bool =>
                'applied' === (string) $i['status']);
        self::assertCount(25, $retryable,
            'conflict items reset to retryable applied');
        // Blocked transition audited with counts.
        $blocked = array_values(array_filter($this->batchEvents,
            static fn (array $e): bool =>
                'price_batch_rollback_blocked' === $e['event']));
        self::assertCount(1, $blocked);
        self::assertSame(25, $blocked[0]['details']['conflicts']);
        self::assertSame(5, $blocked[0]['details']['restored']);
        self::assertContains('price_batch_rollback_blocked',
            AuditLog::EVENTS);
        // Recovery excludes blocked; manual retry restores
        // the remaining 25 (30/30 total).
        $this->now += BulkPriceBatch::CLAIM_LEASE + 100;
        self::assertSame([], $batch->recoverStuck(
            $this->currentRow(), $this->writer()));
        $retry = $this->rollbackUntilComplete(
            $batch, $issued['batch_id']);
        self::assertTrue($retry['ok']);
        self::assertSame(0, $retry['conflict_count']);
        self::assertCount(30, $retry['restored']);
        self::assertSame('rolled_back',
            $store->get($issued['batch_id'])['status']);
        foreach ($this->live as $row) {
            self::assertSame(1000000, $row['regular_price']);
        }
    }

    public function testRollbackSingleSlicePartialConflict(): void
    {
        [$store, $batch, $issued] = $this->batchFixture(10);
        foreach ([1, 2, 3] as $id) {
            $this->live[$id]['regular_price'] = 555;
        }
        $result = $batch->rollback($issued['batch_id'],
            $this->currentRow(), $this->writer(), 7, false, 25);
        self::assertTrue($result['complete']);
        self::assertFalse($result['ok']);
        self::assertSame('rollback_conflicts', $result['error']);
        self::assertSame(3, $result['conflict_count']);
        self::assertCount(7, $result['restored']);
        self::assertSame('rollback_blocked',
            $store->get($issued['batch_id'])['status']);
        // Fix + retry restores the 3.
        foreach ([1, 2, 3] as $id) {
            $this->live[$id]['regular_price'] = 1100000;
        }
        $retry = $this->rollbackUntilComplete(
            $batch, $issued['batch_id']);
        self::assertTrue($retry['ok']);
        self::assertCount(10, $retry['restored']);
    }

    public function testRollbackAllConflictAndCleanUnchanged(): void
    {
        // All-conflict: error name + terminal state as r7.
        [$store, $batch, $issued] = $this->batchFixture(10);
        foreach ($this->live as $id => $row) {
            $this->live[$id]['regular_price'] = 555;
        }
        $result = $this->rollbackUntilComplete(
            $batch, $issued['batch_id']);
        self::assertSame('all_conflicts', $result['error']);
        self::assertFalse($result['ok']);
        self::assertSame(10, $result['conflict_count']);
        self::assertSame('rollback_blocked',
            $store->get($issued['batch_id'])['status']);
        // Retention prunes blocked batches past RETENTION
        // from blocked_at (r9 clock; legacy applied_at
        // fallback is covered in Phase2FixRound9ATest).
        $stored = $store->get($issued['batch_id']);
        $stored['applied_at'] = $this->now
            - BulkPriceBatch::RETENTION - 10;
        $stored['blocked_at'] = $this->now
            - BulkPriceBatch::RETENTION - 10;
        $store->save($stored);
        $pruned = $batch->pruneRetention();
        self::assertGreaterThanOrEqual(1,
            $pruned['batches_deleted']);
        self::assertNull($store->get($issued['batch_id']));
        // Clean rollback: rolled_back, ok, zero conflicts.
        [$store2, $batch2, $issued2] = $this->batchFixture(10);
        $result = $this->rollbackUntilComplete(
            $batch2, $issued2['batch_id']);
        self::assertTrue($result['ok']);
        self::assertSame(0, $result['conflict_count']);
        self::assertSame('rolled_back',
            $store2->get($issued2['batch_id'])['status']);
    }

    /* ---- 6. draft strict + REST audit rate-limit ---- */

    public function testDraftReadBackStrictAndRestAuditRateLimited(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php');
        self::assertStringContainsString(
            "get_user_meta(\$uid, '_jaam_price_draft', true) === \$value",
            $src, 'draft read-back is strict, not loose ==');
        // Unauthenticated REST refund spam coalesces to one
        // audit row per window (pre-auth surface).
        $this->setUser(0);
        $this->setCaps([]);
        for ($i = 0; $i < 5; $i++) {
            $result = MetaCapGuard::guardRefundRest(null, null,
                new JaamR8aRequest('/wc/v3/orders/55/refunds',
                    'POST', []));
            self::assertInstanceOf('WP_Error', $result);
        }
        self::assertSame(['refund_attempt_rejected'], $this->events(),
            'unauthenticated refund spam = one audit row');
        // Paid-reduction REST spam with varying order ids
        // also coalesces (constant object id).
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder(55);
        $GLOBALS['jaam_r3a_orders'][66] = $this->paidOrder(66);
        foreach ([55, 66, 55, 66] as $oid) {
            $result = MetaCapGuard::guardRefundRest(null, null,
                new JaamR8aRequest('/wc/v3/orders/' . $oid, 'PUT',
                    ['id' => $oid, 'meta_data' => [
                        ['id' => 61, 'key' => 'innocent',
                            'value' => null]]]));
            self::assertInstanceOf('WP_Error', $result);
        }
        self::assertSame(['paid_order_reduction_rejected'],
            $this->events(), 'varying ids do not mint audit rows');
        // Id-mismatch spam likewise.
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        for ($i = 0; $i < 4; $i++) {
            MetaCapGuard::guardRefundRest(null, null,
                new JaamR8aRequest('/wc/v3/orders/56', 'PUT',
                    ['id' => 55 + $i]));
        }
        self::assertCount(1, $this->auditRows);
    }

    /* ---- 7. enumeration + QA locks ---- */

    public function testEnumerationNamingAndQaLocks(): void
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 2)
            . '/plan/00-discovery-and-architecture/05-security-threat-model.md');
        foreach (['do_ajax_product_import', 'do_ajax_product_export',
                  'hide_notice', 'check_refund_fix_needed',
                  'add_dismissed_marketplace_suggestion',
                  'dismiss_product_usage_notice',
                  'remind_later_product_usage_notice',
                  'json_inbox_notifications_search',
                  'heartbeat_received'] as $name) {
            self::assertStringContainsString('`' . $name . '`', $doc,
                $name . ' literally named in threat model 2.1');
        }
        // post_parent-sensitive stub + captured-args assert
        // (absint->intval mutation must go red).
        $r7 = (string) file_get_contents(__DIR__
            . '/Phase2FixRound7ATest.php');
        self::assertStringContainsString('post_parent-sensitive', $r7);
        self::assertStringContainsString(
            "'post_parent'] ?? null", $r7);
        // FixRound1CTest locks both user-id globals.
        $c = (string) file_get_contents(__DIR__ . '/FixRound1CTest.php');
        self::assertStringContainsString(
            "\$GLOBALS['jaam_b_user_id'] = 7;", $c);
    }
}
