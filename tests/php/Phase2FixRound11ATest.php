<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 11, agent A (core): audit-round-11
 * wp-woo/security/architect/seo-perf proven defects.
 *
 * - Woo Abilities API: every woocommerce/* write ability
 *   (known + unknown/future) refused fail-closed for
 *   non-admins at rest_pre_dispatch, audited; the three
 *   readonly abilities and admins pass; casing variants.
 * - Route casing: WordPress dispatches routes
 *   case-insensitively, so every dispatch regex
 *   (RestDispatchGuard, RestSaleDates, WooRequestParse,
 *   MetaCapGuard incl. coupon-echo) matches @i —
 *   namespace-cased and base-cased regressions per family.
 * - wc-analytics batch: crafted-type and create-id
 *   refusals are suffix-anchored, not wc/v\d+-bound.
 * - VariationBulkGuard reason_text via reasonText.
 * - Type-clear purge queue bound to its save: failed save
 *   leaks nothing onto the next item for the same id;
 *   admin type-clear purges retained meta too.
 * - wc/v1 pattern narrowed: categories/attributes/terms/
 *   tags/shipping_classes/reviews seller-allowed as
 *   enumerated, product/coupon writes still refused.
 * - RestDispatchGuard reads get_params only after the
 *   route/method gate that needs it.
 */

use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\RestSaleDates;
use JaamStoreCore\Pricing\VariationBulkGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Roles\WooRequestParse;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r11a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r11a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r11a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r11a_src . '/*/*.php') as $jaam_r11a_file) {
    require_once $jaam_r11a_file;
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
if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $id, string $key): bool
    {
        unset($GLOBALS['jaam_test_post_meta'][$id][$key]);
        return true;
    }
}
if (!function_exists('get_the_terms')) {
    function get_the_terms(int $id, string $taxonomy)
    {
        $GLOBALS['jaam_r17_term_reads'] =
            ($GLOBALS['jaam_r17_term_reads'] ?? 0) + 1;
        $slug = $GLOBALS['jaam_test_product_types'][$id] ?? null;
        return null === $slug ? false
            : [(object) ['slug' => $slug]];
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

final class JaamR11aRequest implements ArrayAccess
{
    public int $paramsReads = 0;
    /** @var array<string,mixed> */
    public array $params;
    public function __construct(
        private string $route,
        array $params = [],
        private string $method = 'PUT'
    ) {
        $this->params = $params;
    }
    public function get_route(): string { return $this->route; }
    public function get_params(): array
    {
        $this->paramsReads++;
        return $this->params;
    }
    public function get_method(): string { return $this->method; }
    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }
    public function set_param(string $key, mixed $value): void
    {
        $this->params[$key] = $value;
    }
    public function offsetExists(mixed $o): bool
    {
        return isset($this->params[$o]);
    }
    public function offsetGet(mixed $o): mixed
    {
        return $this->params[$o] ?? null;
    }
    public function offsetSet(mixed $o, mixed $v): void
    {
        $this->params[$o] = $v;
    }
    public function offsetUnset(mixed $o): void
    {
        unset($this->params[$o]);
    }
}

final class JaamR11aProduct
{
    public string $type = 'simple';
    public function __construct(
        private int $id,
        public string $regular = '1000000',
        public string $sale = '500000'
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return 0; }
    public function get_type(): string { return $this->type; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_name(): string { return 'محصول آزمایشی'; }
    public function get_sku(): string { return 'SKU-' . $this->id; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_meta(string $k): string { return ''; }
    public function get_category_ids(): array { return []; }
    public function get_status(): string { return 'publish'; }
    public function get_date_on_sale_from(): ?object { return null; }
    public function get_date_on_sale_to(): ?object { return null; }
    public function get_date_modified(): ?object { return null; }
}

/** Minimal $wpdb for the price-history seam. */
final class JaamR11aWpdb
{
    public string $prefix = 'wp_';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    public function insert(string $table, array $data): int
    {
        if (str_contains($table, 'price_history')) {
            $this->prices[] = $data;
        }
        return 1;
    }
    public function prepare(string $sql, ...$args): array
    {
        return [$sql, $args];
    }
    public function query($prepared): int { return 1; }
    public function get_results($prepared, $format = null): array
    {
        return $this->prices;
    }
}

final class Phase2FixRound11ATest extends TestCase
{
    private array $auditRows = [];
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        $this->savedGlobals = [];
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps', 'jaam_b_user_id',
                  'jaam_c_test_user_id', 'jaam_r8b_user_id',
                  'jaam_test_timezone', 'jaam_d_products',
                  'jaam_test_transients', 'jaam_test_options',
                  'jaam_test_post_meta', 'jaam_test_product_types',
                  'wpdb'] as $key) {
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
            'edit_shop_orders', 'jaam_edit_prices', 'jaam_manage_orders'];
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
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR11aWpdb();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach ([700, 701, 702, 703, 704] as $id) {
            RestDispatchGuard::clearTypeClear($id);
        }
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

    private function makeAdmin(): void
    {
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps'] as $key) {
            $GLOBALS[$key][] = 'manage_options';
        }
    }

    private function dispatch(
        string $route, string $method, array $params = []
    ): mixed {
        // Coalesce window must not hide each refusal's audit.
        $GLOBALS['jaam_test_transients'] = [];
        return RestDispatchGuard::guard(
            null, null, new JaamR11aRequest($route, $params, $method));
    }

    private function assertRefused(mixed $result, string $what): void
    {
        self::assertInstanceOf('WP_Error', $result, "$what must refuse");
        self::assertSame(403, $result->get_error_data()['status'], $what);
    }

    private function surfaces(): array
    {
        return array_map(
            static fn ($r) => $r['details']['surface'] ?? '',
            $this->auditRows);
    }

    /* ---- 1. Abilities API fail-closed ---- */

    public function testWooWriteAbilitiesRefusedSellerReadsAdminOk(): void
    {
        // Enumeration is complete for Woo 11.3.2: 8 abilities,
        // 3 readonly + 5 writes, all show_in_rest.
        self::assertSame([
            'woocommerce/products-query',
            'woocommerce/orders-query',
            'woocommerce/order-notes-query',
        ], RestDispatchGuard::ABILITIES_READONLY);
        self::assertSame([
            'woocommerce/product-create',
            'woocommerce/product-update',
            'woocommerce/product-delete',
            'woocommerce/order-update-status',
            'woocommerce/order-add-note',
        ], RestDispatchGuard::ABILITIES_WRITE_KNOWN);

        $writes = [
            ['woocommerce/product-update', 'POST',
                ['input' => ['id' => 100, 'regular_price' => '10000']]],
            ['woocommerce/product-create', 'POST',
                ['input' => ['name' => 'x', 'regular_price' => '10000']]],
            ['woocommerce/product-delete', 'DELETE',
                ['input' => ['id' => 100]]],
            ['woocommerce/order-update-status', 'POST',
                ['input' => ['id' => 55, 'status' => 'refunded']]],
            ['woocommerce/order-add-note', 'POST',
                ['input' => ['id' => 55, 'note' => 'x']]],
            // Unknown/future write surface (coupon etc.):
            // closed by default until enumerated readonly.
            ['woocommerce/coupon-create', 'POST',
                ['input' => ['code' => 'x', 'amount' => '90']]],
            ['woocommerce/coupon-update', 'POST',
                ['input' => ['id' => 5, 'amount' => '90']]],
            ['woocommerce/product-update', 'GET', []],
        ];
        foreach ($writes as [$ability, $method, $params]) {
            $result = $this->dispatch(
                '/wp-abilities/v1/abilities/' . $ability . '/run',
                $method, $params);
            $this->assertRefused($result, "$method $ability");
            $last = end($this->auditRows);
            self::assertSame('rest_ability_write_forbidden',
                $last['details']['surface'], $ability);
            self::assertSame($ability,
                $last['details']['ability'], $ability);
        }
        // Casing variants: namespace, base, ability name, run.
        foreach ([
            '/wp-abilities/V1/abilities/woocommerce/product-update/run',
            '/WP-ABILITIES/v1/ABILITIES/woocommerce/product-update/run',
            '/wp-abilities/v1/abilities/WooCommerce/Product-Update/RUN',
            '/wp-abilities/v1/abilities/WOOCOMMERCE/ORDER-UPDATE-STATUS/run',
            '/wp-abilities/v1/abilities/woocommerce/product.update/run',
        ] as $route) {
            $this->assertRefused(
                $this->dispatch($route, 'POST', []), $route);
        }
        // Readonly abilities pass (WP enforces GET itself).
        foreach (RestDispatchGuard::ABILITIES_READONLY as $ability) {
            self::assertNull($this->dispatch(
                '/wp-abilities/v1/abilities/' . $ability . '/run',
                'GET', []), $ability);
        }
        self::assertNull($this->dispatch(
            '/wp-abilities/v1/abilities/WooCommerce/Products-Query/run',
            'GET', []));
        // Non-Woo abilities are not this guard's surface;
        // HEAD/OPTIONS cannot execute an ability.
        self::assertNull($this->dispatch(
            '/wp-abilities/v1/abilities/core/get-site-info/run',
            'GET', []));
        self::assertNull($this->dispatch(
            '/wp-abilities/v1/abilities/woocommerce/product-update/run',
            'OPTIONS', []));
        // Admin unaffected.
        $this->makeAdmin();
        self::assertNull($this->dispatch(
            '/wp-abilities/v1/abilities/woocommerce/product-update/run',
            'POST', ['input' => ['id' => 100]]));
    }

    /* ---- 2+6. Route casing + wc/v1 narrowing ---- */

    public function testWcV1CasingRefusedSiblingsAllowed(): void
    {
        foreach ([
            '/wc/V1/products/100', '/WC/v1/PRODUCTS/100',
            '/wc/v1/Products/100', '/wc/V1/coupons',
            '/wc/v1/PRODUCTS/batch', '/WC/V1/Coupons/5',
            '/wc/v1/products', '/wc/v1/products/100/variations',
            '/wc/v1/products/100/variations/101',
            '/wc/v1/products/100/variations/batch',
            '/wc/v1/coupons/batch',
        ] as $route) {
            $method = str_ends_with($route, 'batch') ? 'POST' : 'PUT';
            $this->assertRefused(
                $this->dispatch($route, $method,
                    ['regular_price' => '10000']), $route);
        }
        self::assertContains('rest_v1_write_forbidden',
            $this->surfaces());
        // Narrowed: enumerated sibling families stay allowed
        // for the seller (their own caps still apply in Woo).
        foreach ([
            '/wc/v1/products/categories',
            '/wc/v1/products/categories/3',
            '/wc/v1/products/categories/batch',
            '/wc/v1/products/attributes',
            '/wc/v1/products/attributes/3',
            '/wc/v1/products/attributes/3/terms',
            '/wc/v1/products/attributes/3/terms/9',
            '/wc/v1/products/attributes/3/terms/batch',
            '/wc/v1/products/tags',
            '/wc/v1/products/tags/4',
            '/wc/v1/products/shipping_classes',
            '/wc/v1/products/shipping_classes/2',
            '/wc/v1/products/100/reviews',
            '/wc/v1/products/100/reviews/8',
            '/wc/V1/PRODUCTS/CATEGORIES',
        ] as $route) {
            self::assertNull($this->dispatch($route, 'PUT',
                ['name' => 'x']), "$route seller-allowed");
        }
        // Reads + admin unaffected in any casing.
        self::assertNull($this->dispatch('/wc/V1/PRODUCTS/100', 'GET'));
        $this->makeAdmin();
        self::assertNull($this->dispatch('/wc/V1/PRODUCTS/100', 'PUT',
            ['regular_price' => '10000']));
    }

    public function testCraftedAndCreateIdCasingAndAnalytics(): void
    {
        // Crafted batch: namespace/base casing + wc-analytics.
        foreach ([
            '/wc/V3/products/batch', '/wc/v3/PRODUCTS/batch',
            '/WC-ANALYTICS/products/batch',
            '/wc-analytics/products/batch',
            '/wc-analytics/coupons/batch',
            '/wc-analytics/products/100/variations/batch',
            '/wc-analytics/PRODUCTS/100/VARIATIONS/BATCH',
        ] as $route) {
            $params = str_contains(strtolower($route), 'coupons')
                ? ['create' => [['code' => 'x', 'amount' => []]]]
                : ['update' => [['id' => 100,
                    'date_on_sale_from_gmt' => []]]];
            $result = $this->dispatch($route, 'POST', $params);
            $this->assertRefused($result, $route);
            $last = end($this->auditRows);
            self::assertSame('rest_batch_crafted_type',
                $last['details']['surface'], $route);
        }
        // Clean wc-analytics batch passes dispatch.
        self::assertNull($this->dispatch(
            '/wc-analytics/products/batch', 'POST',
            ['update' => [['id' => 100,
                'regular_price' => '900000']]]));

        // Create-id: casing + wc-analytics single/batch.
        foreach ([
            ['/wc/V3/products', ['id' => [9], 'name' => 'x']],
            ['/wc/v3/PRODUCTS', ['id' => 9, 'name' => 'x']],
            ['/wc-analytics/products', ['id' => [9]]],
            ['/wc-analytics/products/batch',
                ['create' => [['id' => [9], 'name' => 'x']]]],
            ['/wc-analytics/COUPONS/batch',
                ['create' => [['id' => 9, 'code' => 'x']]]],
            ['/WC-ANALYTICS/products/100/variations',
                ['id' => [9]]],
            ['/wc/v3/products/BATCH',
                ['create' => [['id' => [9]]]]],
        ] as [$route, $params]) {
            $this->assertRefused(
                $this->dispatch($route, 'POST', $params), $route);
        }
        // Create without id on wc-analytics passes; sibling
        // bases are not create-id surfaces.
        self::assertNull($this->dispatch(
            '/wc-analytics/products', 'POST', ['name' => 'x']));
        self::assertNull($this->dispatch(
            '/wc/v3/products/categories', 'POST',
            ['id' => 9, 'name' => 'x']));
        // RestSaleDates entry point directly, cased.
        $this->assertRefused(RestSaleDates::guardRestCreateIds(
            null, null, new JaamR11aRequest(
                '/wc-analytics/PRODUCTS/batch',
                ['create' => [['id' => [9]]]], 'POST')),
            'guardRestCreateIds analytics casing');
    }

    public function testOrdersCasingFamilies(): void
    {
        // Effective-id violations, base + namespace casing.
        foreach ([
            '/wc/v3/ORDERS/batch', '/wc/V3/orders/batch',
            '/WC/V3/ORDERS/BATCH',
        ] as $route) {
            $v = WooRequestParse::restOrderIdViolation($route, 'POST',
                ['create' => [['id' => [9]]]]);
            self::assertNotNull($v, $route);
            self::assertSame('rest_create_with_id', $v['reason']);
        }
        foreach (['/wc/v3/ORDERS/55', '/WC/v3/Orders/55'] as $route) {
            $v = WooRequestParse::restOrderIdViolation($route, 'PUT',
                ['id' => 1]);
            self::assertNotNull($v, $route);
            self::assertSame('rest_id_mismatch', $v['reason']);
        }
        self::assertNotNull(WooRequestParse::restOrderIdViolation(
            '/wc/v3/ORDERS', 'POST', ['id' => 9]));
        self::assertNull(WooRequestParse::restOrderIdViolation(
            '/wc/v3/ORDERS/55', 'PUT', ['id' => 55]));

        // Refund detector: every family, cased.
        foreach ([
            ['/wc/v3/REFUNDS', 'POST', []],
            ['/wc/v3/refunds/9', 'DELETE', []],
            ['/wc/v3/ORDERS/55/REFUNDS', 'POST', []],
            ['/wc/v3/orders/55/Refunds/9', 'DELETE', []],
            ['/wc/v3/ORDERS/55/REFUNDS/PREVIEW', 'POST', []],
            ['/wc/v3/ORDERS/BATCH', 'POST',
                ['update' => [['id' => 55, 'status' => 'refunded']]]],
            ['/wc/v3/ORDERS/55', 'PUT', ['status' => 'refunded']],
            ['/wc/V1/ORDERS', 'POST', ['status' => 'wc-refunded']],
        ] as [$route, $method, $params]) {
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                $route, $method, $params), "$method $route");
        }
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/ORDERS/55', 'PUT', ['status' => 'completed']));

        // Dispatch guard itself refuses cased refund shapes
        // for a seller without the refund cap.
        $GLOBALS['jaam_test_transients'] = [];
        $result = MetaCapGuard::guardRefundRest(null, null,
            new JaamR11aRequest('/wc/v3/ORDERS/55/REFUNDS',
                [], 'POST'));
        $this->assertRefused($result, 'cased refunds dispatch');
        $GLOBALS['jaam_test_transients'] = [];
        $result = MetaCapGuard::guardRefundRest(null, null,
            new JaamR11aRequest('/wc/v3/ORDERS/batch',
                ['create' => [['id' => [9]]]], 'POST'));
        $this->assertRefused($result, 'cased orders batch create-id');

        // Coupon-echo strip + order payloads, cased routes.
        $strips = new ReflectionProperty(
            MetaCapGuard::class, 'couponEchoStrips');
        $strips->setAccessible(true);
        $request = new JaamR11aRequest('/wc/v3/ORDERS/55',
            ['coupon_lines' => [['code' => 'x']]], 'PUT');
        $strips->setValue(null,
            ['order:55' => spl_object_id($request)]);
        MetaCapGuard::stripCouponEcho(null, $request);
        self::assertArrayNotHasKey('coupon_lines', $request->params,
            'cased single-order coupon echo stripped');
        $batch = new JaamR11aRequest('/wc/v3/ORDERS/BATCH',
            ['update' => [['id' => 55,
                'coupon_lines' => [['code' => 'x']]]]], 'POST');
        $strips->setValue(null,
            ['batch:0' => spl_object_id($batch)]);
        MetaCapGuard::stripCouponEcho(null, $batch);
        self::assertArrayNotHasKey('coupon_lines',
            $batch->params['update'][0],
            'cased batch coupon echo stripped');
        $strips->setValue(null, []);

        $payloads = new ReflectionMethod(
            MetaCapGuard::class, 'restOrderPayloads');
        $payloads->setAccessible(true);
        self::assertSame([[55, ['status' => 'completed']]],
            $payloads->invoke(null, '/wc/v3/ORDERS/55',
                ['status' => 'completed']));
        self::assertSame(
            [0 => [55, ['id' => 55, 'status' => 'completed']]],
            $payloads->invoke(null, '/wc/v3/ORDERS/BATCH',
                ['update' => [['id' => 55,
                    'status' => 'completed']]]));
    }

    /* ---- 4. VariationBulkGuard reason ---- */

    public function testVariationBulkReasonNonScalarEmpty(): void
    {
        $rows = [['id' => 11, 'regular_price' => 1000000,
            'sale_price' => 900000, 'sale_date_from' => null,
            'sale_date_to' => null, 'stock_status' => 'instock']];
        $baseline = static fn (int $id, ?int $r, ?int $s): array =>
            ['regular' => $r, 'sale' => $s];
        // Allowed <10% change carrying an array reason:
        // audit reason_text is '', never "Array", no warning.
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '950000'], $rows,
            ['jaam_price_change_reason' => ['x']], $baseline);
        self::assertTrue($plan['ok']);
        self::assertSame('', $plan['audits'][0]['details']['reason_text']);
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '950000'], $rows,
            ['jaam_price_change_reason' => true], $baseline);
        self::assertSame('', $plan['audits'][0]['details']['reason_text']);
        $plan = VariationBulkGuard::plan('variable_regular_price',
            ['value' => '950000'], $rows,
            ['jaam_price_change_reason' => ' دلیل واقعی '], $baseline);
        self::assertSame('دلیل واقعی',
            $plan['audits'][0]['details']['reason_text']);
    }

    /* ---- 5. Type-clear purge binding + admin ---- */

    private function seedTypeClearMeta(int $id): void
    {
        $GLOBALS['jaam_test_post_meta'][$id] = [
            '_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_price' => '500000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R11-TYPE',
        ];
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
    }

    public function testTypeClearPurgeBoundToItsSave(): void
    {
        // Successful type-clear: type now variable, sale
        // bounds cleared by Woo, price meta retained equal
        // to the snapshot -> purge lands.
        $this->seedTypeClearMeta(700);
        RestDispatchGuard::bindTypeClear(700, true);
        $GLOBALS['jaam_test_product_types'][700] = 'variable';
        unset($GLOBALS['jaam_test_post_meta'][700]
            ['_sale_price_dates_from'],
            $GLOBALS['jaam_test_post_meta'][700]
            ['_sale_price_dates_to']);
        RestDispatchGuard::applyTypeClear(700);
        self::assertSame(['_sku' => 'R11-TYPE'],
            $GLOBALS['jaam_test_post_meta'][700]);
        self::assertNotContains(700,
            RestDispatchGuard::pendingTypeClearIds());

        // Failed save, next batch item same id sets a judged
        // price: stale purge must not delete it, and the
        // entry is consumed by the attempt.
        $this->seedTypeClearMeta(701);
        RestDispatchGuard::bindTypeClear(701, true);
        // Save failed: type stays simple; next item prices.
        $GLOBALS['jaam_test_post_meta'][701]['_regular_price'] = '950000';
        $GLOBALS['jaam_test_post_meta'][701]['_price'] = '950000';
        RestDispatchGuard::applyTypeClear(701);
        self::assertSame('950000',
            $GLOBALS['jaam_test_post_meta'][701]['_regular_price']);
        self::assertSame('500000',
            $GLOBALS['jaam_test_post_meta'][701]['_sale_price']);
        self::assertNotContains(701,
            RestDispatchGuard::pendingTypeClearIds(),
            'stale entry cleared on apply attempt');

        // Failed save, next item changes only sale dates:
        // type gate (still simple) drops the stale purge.
        $this->seedTypeClearMeta(702);
        RestDispatchGuard::bindTypeClear(702, true);
        $GLOBALS['jaam_test_post_meta'][702]
            ['_sale_price_dates_to'] = '1890000000';
        RestDispatchGuard::applyTypeClear(702);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][702]['_regular_price']);
        self::assertSame('1890000000',
            $GLOBALS['jaam_test_post_meta'][702]
                ['_sale_price_dates_to']);

        // A later judged non-clear save binds the queue
        // away before its record hook runs.
        $this->seedTypeClearMeta(703);
        RestDispatchGuard::bindTypeClear(703, true);
        RestDispatchGuard::bindTypeClear(703, false);
        $GLOBALS['jaam_test_product_types'][703] = 'variable';
        RestDispatchGuard::applyTypeClear(703);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][703]['_regular_price'],
            'bind(false) cleared the stale queue');

        // Explicit clear (save-failure seam) likewise.
        $this->seedTypeClearMeta(704);
        RestDispatchGuard::queueTypeClear(704);
        RestDispatchGuard::clearTypeClear(704);
        $GLOBALS['jaam_test_product_types'][704] = 'grouped';
        RestDispatchGuard::applyTypeClear(704);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][704]['_regular_price']);
    }

    public function testAdminTypeClearPurgesRetainedMeta(): void
    {
        foreach ([700 => false, 701 => true] as $id => $admin) {
            $this->seedTypeClearMeta($id);
            $product = new JaamR11aProduct($id);
            $GLOBALS['jaam_d_products'][$id] = $product;
            if ($admin) {
                $this->makeAdmin();
            }
            $request = new JaamR11aRequest(
                '/wc/v3/products/' . $id, ['type' => 'variable']);
            $result = PricingHooks::guardProductRest($product, $request);
            self::assertNotInstanceOf('WP_Error', $result);
            self::assertContains($id,
                RestDispatchGuard::pendingTypeClearIds(),
                ($admin ? 'admin' : 'seller')
                . ' type-clear queues the purge');
            // Woo save: type variable, bounds cleared,
            // price meta retained.
            $product->type = 'variable';
            $product->regular = '';
            $product->sale = '';
            $GLOBALS['jaam_test_product_types'][$id] = 'variable';
            unset($GLOBALS['jaam_test_post_meta'][$id]
                ['_sale_price_dates_from'],
                $GLOBALS['jaam_test_post_meta'][$id]
                ['_sale_price_dates_to']);
            PricingHooks::recordProductRest($product, $request);
            self::assertSame(['_sku' => 'R11-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                ($admin ? 'admin' : 'seller')
                . ' retained meta purged');
        }
    }

    public function testRejectedNextSaveClearsStalePurge(): void
    {
        // Batch item 1 type-clear queued, save failed;
        // item 2 same id is a rejected deep cut: entering
        // its guard supersedes the stale purge, so no
        // later record hook can land it.
        $this->seedTypeClearMeta(702);
        $product = new JaamR11aProduct(702);
        $GLOBALS['jaam_d_products'][702] = $product;
        RestDispatchGuard::bindTypeClear(702, true);
        $result = PricingHooks::guardProductRest($product,
            new JaamR11aRequest('/wc/v3/products/702',
                ['regular_price' => '10000', 'sale_price' => '']));
        self::assertInstanceOf('WP_Error', $result);
        self::assertNotContains(702,
            RestDispatchGuard::pendingTypeClearIds());
        RestDispatchGuard::applyTypeClear(702);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][702]['_regular_price']);
    }

    /* ---- 7. get_params only after route/method gate ---- */

    public function testGetParamsOnlyAfterRouteMethodGate(): void
    {
        foreach ([
            ['/wc/store/v1/cart', 'GET'],
            ['/wp/v2/posts', 'POST'],
            ['/wc/v3/products/100', 'PUT'],
            ['/wc/v3/orders/55', 'PUT'],
            ['/wp-abilities/v1/abilities/woocommerce/products-query/run',
                'GET'],
            ['/wc/v1/products/categories', 'PUT'],
            ['/wc/v3/products/batch', 'GET'],
        ] as [$route, $method]) {
            $request = new JaamR11aRequest($route,
                ['regular_price' => '1'], $method);
            self::assertNull(RestDispatchGuard::guard(
                null, null, $request), "$method $route");
            self::assertSame(0, $request->paramsReads,
                "$method $route must not read get_params");
        }
        // Refusals that need no params also read none.
        $request = new JaamR11aRequest('/wc/V1/PRODUCTS/100',
            ['regular_price' => '1'], 'PUT');
        $GLOBALS['jaam_test_transients'] = [];
        $this->assertRefused(RestDispatchGuard::guard(
            null, null, $request), 'v1 refusal');
        self::assertSame(0, $request->paramsReads);
        $request = new JaamR11aRequest(
            '/wp-abilities/v1/abilities/woocommerce/product-update/run',
            ['input' => ['id' => 100]], 'POST');
        $GLOBALS['jaam_test_transients'] = [];
        $this->assertRefused(RestDispatchGuard::guard(
            null, null, $request), 'ability refusal');
        self::assertSame(0, $request->paramsReads);
        // The batch gate that needs params reads them once.
        $request = new JaamR11aRequest('/wc-analytics/products/batch',
            ['update' => [['id' => 100,
                'regular_price' => '900000']]], 'POST');
        self::assertNull(RestDispatchGuard::guard(
            null, null, $request));
        self::assertGreaterThanOrEqual(1, $request->paramsReads);
    }
}
