<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 13, agent A (core):
 * audit-round-13 synthesis A items.
 *
 * - Form type-clear combined-field price poisoning
 *   (security §3.1 / wp-woo §2): product-type=variable
 *   with a changed _regular_price/_sale_price in the same
 *   save was judged/audited as a clear to null, Woo wrote
 *   the posted price, the per-key purge kept the changed
 *   key, and convert-back (no price keys, or the same
 *   poisoned price) resurfaced a purchasable deep cut
 *   unjudged/unaudited with a falsified audit. The guard
 *   now blanks the posted prices beside the sale dates
 *   on an allowed type-clear (same line, no growth), so
 *   storage matches the judged clear and convert-back
 *   meets a null row judged against the baseline lock.
 * - REST residue (wp-woo §2.2): an allowed-band price
 *   and/or changed sale dates beside a REST type-clear
 *   were kept by the per-key purge under a clear audit.
 *   Price/date props are now cleared on the REST product
 *   object for spellings Woo REST converts; over-judged
 *   spellings ("variable.") stay audit-only and the
 *   post-save deep-cut backstop still reverts them.
 * - Dead code (seo-perf): PriceBatchStore::recent()
 *   (always-zero counters via undefined $counts in the
 *   $wpdb store) and stuckBatches() had zero production
 *   callers; both removed from interface + stores, the
 *   in-memory stuck logic inlined into stuckBatchIds().
 */

use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\WpdbPriceBatchStore;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r13a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r13a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r13a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r13a_src . '/*/*.php') as $jaam_r13a_file) {
    require_once $jaam_r13a_file;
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
if (!function_exists('update_post_meta')) {
    function update_post_meta(int $id, string $key, $value): bool
    {
        $GLOBALS['jaam_test_post_meta'][$id][$key] =
            is_array($value) ? $value : (string) $value;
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
if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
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

final class JaamR13aRequest
{
    /** @param array<string,mixed> $params */
    public function __construct(
        private string $route,
        private array $params = [],
        private string $method = 'PUT'
    ) {
    }
    public function get_route(): string { return $this->route; }
    public function get_params(): array { return $this->params; }
    public function get_method(): string { return $this->method; }
    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }
}

final class JaamR13aProduct
{
    public string $type = 'simple';
    public string $price = '500000';
    /** @var int[] */
    public array $children = [];
    /** @var int[]|null visible variations (r14) */
    public ?array $visible = null;
    /** @return int[] */
    public function get_children($context = 'view'): array
    {
        return $this->children;
    }
    /** @return int[] */
    public function get_visible_children(): array
    {
        return $this->visible ?? $this->children;
    }
    public ?int $from = 1799569800;
    public ?int $to = 1800433800;
    public function __construct(
        private int $id,
        public string $regular = '1000000',
        public string $sale = '500000'
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int { return 0; }
    public function get_type(): string { return $this->type; }
    public function is_type(string $type): bool
    {
        return $type === $this->type;
    }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return $this->sale; }
    public function get_price(): string { return $this->price; }
    public function set_regular_price($v): void
    {
        $this->regular = (string) $v;
    }
    public function set_sale_price($v): void
    {
        $this->sale = (string) $v;
    }
    public function set_price($v): void { $this->price = (string) $v; }
    public function set_date_on_sale_from($v): void
    {
        $this->from = null === $v ? null
            : (is_numeric($v) ? (int) $v : strtotime((string) $v));
    }
    public function set_date_on_sale_to($v): void
    {
        $this->to = null === $v ? null
            : (is_numeric($v) ? (int) $v : strtotime((string) $v));
    }
    public function get_name(): string { return 'محصول آزمایشی'; }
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

/** Fake $wpdb: price-history seam, filtered per product. */
final class JaamR13aWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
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
        [$sql, $args] = is_array($prepared)
            ? $prepared : [(string) $prepared, []];
        if (str_contains($sql, 'name_history')) {
            return [];
        }
        if (str_contains($sql, 'price_history')) {
            $id = (int) ($args[0] ?? 0);
            return array_values(array_filter(
                $this->prices,
                static fn (array $r): bool =>
                    $id === (int) $r['product_id']));
        }
        return [];
    }
}

final class Phase2FixRound13ATest extends TestCase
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
                  'jaam_test_posts',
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
        $this->setSellerCaps();
        $GLOBALS['jaam_b_user_id'] = 7;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        $GLOBALS['jaam_r8b_user_id'] = 7;
        $_REQUEST = $_POST = $_GET = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR13aWpdb();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(800, 880) as $id) {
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

    private function setSellerCaps(): void
    {
        $caps = ['edit_products', 'edit_product', 'edit_shop_coupons',
            'edit_shop_orders', 'jaam_edit_prices', 'jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
    }

    private function makeAdmin(): void
    {
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps'] as $key) {
            $GLOBALS[$key][] = 'manage_options';
        }
    }

    /** @return string[] */
    private function surfaces(): array
    {
        return array_map(
            static fn ($r) => $r['details']['surface'] ?? '',
            $this->auditRows);
    }

    /** @return string[] */
    private function events(): array
    {
        return array_map(
            static fn ($r) => $r['event'], $this->auditRows);
    }

    private function seedPriced(int $id): JaamR13aProduct
    {
        $product = new JaamR13aProduct($id);
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_post_meta'][$id] = [
            '_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_price' => '500000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R13-TYPE',
        ];
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        return $product;
    }

    /**
     * Woo conversion save half, faithful to the audits:
     * posted (blanked) price/date fields delete their meta,
     * _price retention stands until the purge, type flips.
     */
    private function wooConverted(
        JaamR13aProduct $product, string $type
    ): void {
        $id = $product->get_id();
        $product->type = $type;
        $product->regular = '';
        $product->sale = '';
        $product->price = '';
        $product->from = null;
        $product->to = null;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        foreach (['_regular_price', '_sale_price',
                  '_sale_price_dates_from',
                  '_sale_price_dates_to'] as $key) {
            unset($GLOBALS['jaam_test_post_meta'][$id][$key]);
        }
        // _price stays at the snapshot until applyTypeClear.
    }

    /* ---- 1. form type-clear + changed posted prices ---- */

    public function testFormTypeClearChangedPricesBlankedPurgedConvertBackJudged(): void
    {
        // [id, admin, posted type, converted, posted regular, posted sale]
        $cases = [
            [800, false, 'variable', 'variable', '100000', '500000'],
            [801, false, 'grouped', 'grouped', '1000000', '50000'],
            [802, false, 'VARIABLE', 'variable', '100000', '50000'],
            [803, false, 'GROUPED.', 'grouped', '100000', '50000'],
            [804, true, 'variable.', 'variable', '100000', '500000'],
            [805, true, 'Grouped', 'grouped', '1000000', '50000'],
            [806, true, 'VARIABLE', 'variable', '100000', '50000'],
            [807, true, 'grouped', 'grouped', '100000', '50000'],
        ];
        foreach ($cases as [$id, $admin, $posted, $converted,
                             $reg, $sale]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $label = ($admin ? 'admin' : 'seller')
                . " form $posted reg=$reg sale=$sale";
            $product = $this->seedPriced($id);
            $_POST = ['product-type' => $posted,
                '_regular_price' => $reg,
                '_sale_price' => $sale,
                '_sale_price_dates_from' => '2027-02-01',
                '_sale_price_dates_to' => '2027-02-10'];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id), $label);
            // The poison never reaches Woo's save.
            self::assertSame('', $_POST['_regular_price'],
                "$label posted regular blanked");
            self::assertSame('', $_POST['_sale_price'],
                "$label posted sale blanked");
            self::assertSame('', $_POST['_sale_price_dates_from'],
                "$label posted date-from blanked");
            self::assertSame('', $_POST['_sale_price_dates_to'],
                "$label posted date-to blanked");
            // Audit exact: the clear only, to null, baseline
            // locked at the pre-clear prices.
            self::assertSame(
                ['product_meta_type_clear',
                 'product_meta_type_clear_dates'],
                $this->surfaces(), "$label audit surfaces exact");
            self::assertSame(
                ['price_single_changed', 'price_single_changed'],
                $this->events(), "$label audit events exact");
            $d = $this->auditRows[0]['details'];
            self::assertSame(1000000, $d['old_regular'], $label);
            self::assertNull($d['new_regular'], $label);
            self::assertSame(500000, $d['old_sale'], $label);
            self::assertNull($d['new_sale'], $label);
            self::assertSame(1000000, $d['baseline_regular'], $label);
            self::assertSame(500000, $d['baseline_sale'], $label);
            self::assertContains($id,
                RestDispatchGuard::pendingTypeClearIds(), $label);

            $this->wooConverted($product, $converted);
            PricingHooks::recordSinglePrice($id);
            self::assertSame(['_sku' => 'R13-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                "$label retained meta fully purged, "
                . 'parent not purchasable');
            self::assertCount(2, $this->auditRows,
                "$label no extra audit from purge/record");

            // Convert-back, no price keys: nothing resurfaces.
            $_POST = ['product-type' => 'simple'];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id),
                "$label convert-back no price keys");
            self::assertCount(2, $this->auditRows,
                "$label convert-back no keys unaudited "
                . '(nothing to judge)');
            self::assertSame(['_sku' => 'R13-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                "$label convert-back resurfaces nothing");

            // Convert-back, same poisoned price spelling:
            // judged against the baseline lock.
            $_POST = ['product-type' => 'simple',
                '_regular_price' => '100000',
                '_sale_price' => '50000',
                '_sale_price_dates_from' => '',
                '_sale_price_dates_to' => ''];
            $ok = PricingHooks::guardSinglePrice($id);
            self::assertCount(3, $this->auditRows,
                "$label convert-back same price audited once");
            $d = $this->auditRows[2]['details'];
            self::assertSame(100000, $d['new_regular'], $label);
            self::assertSame(50000, $d['new_sale'], $label);
            self::assertSame(1000000, $d['baseline_regular'],
                "$label baseline lock engaged");
            self::assertSame(500000, $d['baseline_sale'], $label);
            if ($admin) {
                self::assertTrue($ok,
                    "$label admin convert-back allowed, audited");
                self::assertSame('price_single_changed',
                    $this->auditRows[2]['event'], $label);
            } else {
                self::assertFalse($ok,
                    "$label seller deep cut rejected");
                self::assertSame('price_single_rejected',
                    $this->auditRows[2]['event'], $label);
                self::assertSame('', $_POST['_regular_price'],
                    "$label rejected posted regular restored");
                self::assertSame('', $_POST['_sale_price'],
                    "$label rejected posted sale restored");
                self::assertSame('simple', $_POST['product-type'],
                    "$label convert-back type stands, price restored");
            }
            self::assertSame(['_sku' => 'R13-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                "$label meta still clean after convert-back guard");
            $_POST = [];
        }
    }

    /* ---- 2. REST residue beside type-clear ---- */

    public function testRestTypeClearResidueClearedConvertBackJudged(): void
    {
        // [id, admin, posted type, converted, params prices/dates]
        $cases = [
            // Allowed-band regular + changed dates (residue a+b).
            [820, false, 'variable', 'variable',
             ['regular_price' => '950000']],
            // Allowed-band sale-only, grouped.
            [821, false, 'grouped', 'grouped',
             ['sale_price' => '475000']],
            // Deep-cut both, cased: clear, never kept.
            [822, false, 'VARIABLE', 'variable',
             ['regular_price' => '100000',
              'sale_price' => '50000']],
            // Allowed-band both, cased grouped.
            [823, false, 'Grouped', 'grouped',
             ['regular_price' => '950000',
              'sale_price' => '475000']],
            [824, true, 'variable', 'variable',
             ['regular_price' => '100000',
              'sale_price' => '50000']],
            [825, true, 'GROUPED', 'grouped',
             ['regular_price' => '950000']],
            [826, true, 'Variable', 'variable',
             ['sale_price' => '50000']],
            // r14: padded REST type no longer clears props
            // (Woo does not trim); padded matrix is in
            // Phase2FixRound14ATest. Converting spelling here.
            [827, true, 'grouped', 'grouped',
             ['regular_price' => '950000',
              'sale_price' => '475000']],
        ];
        foreach ($cases as [$id, $admin, $posted, $converted,
                             $prices]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $label = ($admin ? 'admin' : 'seller')
                . " REST $posted " . json_encode($prices);
            $product = $this->seedPriced($id);
            // Prepare already ran on a distinct object:
            // posted values sit on it, dates changed beside
            // the type; currentRow reads the persisted one.
            $prepared = clone $product;
            $prepared->regular = $prices['regular_price'] ?? '1000000';
            $prepared->sale = $prices['sale_price'] ?? '500000';
            $prepared->price = $prepared->sale;
            $prepared->from = 1802000000;
            $prepared->to = 1803000000;
            $params = ['id' => $id, 'type' => $posted,
                'date_on_sale_from' => '2027-02-01T00:00:00',
                'date_on_sale_to' => '2027-02-10T00:00:00']
                + $prices;
            $request = new JaamR13aRequest(
                '/wc/v3/products/' . $id, $params);
            $result = PricingHooks::guardProductRest(
                $prepared, $request);
            self::assertNotInstanceOf('WP_Error', $result, $label);
            // Residue cleared on the object before Woo saves.
            self::assertSame('', $prepared->regular,
                "$label regular prop cleared");
            self::assertSame('', $prepared->sale,
                "$label sale prop cleared");
            self::assertSame('', $prepared->price,
                "$label price prop cleared");
            self::assertNull($prepared->from,
                "$label date-from prop cleared");
            self::assertNull($prepared->to,
                "$label date-to prop cleared");
            self::assertSame(
                ['rest_type_clear', 'rest_type_clear_dates'],
                $this->surfaces(), "$label audit surfaces exact");
            $d = $this->auditRows[0]['details'];
            self::assertNull($d['new_regular'], $label);
            self::assertNull($d['new_sale'], $label);
            self::assertSame(1000000, $d['baseline_regular'], $label);
            self::assertSame(500000, $d['baseline_sale'], $label);

            $this->wooConverted($product, $converted);
            PricingHooks::recordProductRest($prepared, $request);
            self::assertSame(['_sku' => 'R13-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                "$label meta purged, not purchasable");
            self::assertCount(2, $this->auditRows,
                "$label backstop adds no row for a true clear");

            // Convert-back, no price keys.
            $request = new JaamR13aRequest(
                '/wc/v3/products/' . $id,
                ['id' => $id, 'type' => 'simple']);
            $result = PricingHooks::guardProductRest(
                clone $product, $request);
            self::assertNotInstanceOf('WP_Error', $result,
                "$label convert-back no price keys");
            self::assertCount(2, $this->auditRows, $label);
            self::assertSame(['_sku' => 'R13-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id], $label);

            // Convert-back, same poisoned price: baseline lock.
            $request = new JaamR13aRequest(
                '/wc/v3/products/' . $id,
                ['id' => $id, 'type' => 'simple',
                 'regular_price' => '100000',
                 'sale_price' => '50000']);
            $prepared = clone $product;
            $prepared->regular = '100000';
            $prepared->sale = '50000';
            $result = PricingHooks::guardProductRest(
                $prepared, $request);
            self::assertCount(3, $this->auditRows,
                "$label convert-back same price audited once");
            $d = $this->auditRows[2]['details'];
            self::assertSame(100000, $d['new_regular'], $label);
            self::assertSame(50000, $d['new_sale'], $label);
            self::assertSame(1000000, $d['baseline_regular'],
                "$label baseline lock engaged");
            self::assertSame(500000, $d['baseline_sale'], $label);
            if ($admin) {
                self::assertNotInstanceOf('WP_Error', $result,
                    "$label admin convert-back allowed, audited");
                self::assertSame('price_single_changed',
                    $this->auditRows[2]['event'], $label);
            } else {
                self::assertInstanceOf('WP_Error', $result,
                    "$label seller deep cut refused");
                self::assertSame(403,
                    $result->get_error_data()['status'], $label);
                self::assertSame('price_single_rejected',
                    $this->auditRows[2]['event'], $label);
            }
        }
    }

    public function testRestOverJudgedSpellingAuditOnlyBackstopIntact(): void
    {
        // "variable." Woo falls back to simple (r12 lock):
        // props must NOT be cleared by the r13 helper, the
        // purge drops by type proof, and a deep posted cut
        // is still reverted by the post-save backstop.
        $product = $this->seedPriced(840);
        $prepared = clone $product;
        $prepared->regular = '100000';
        $prepared->price = '500000';
        $request = new JaamR13aRequest('/wc/v3/products/840',
            ['id' => 840, 'type' => 'variable.',
             'regular_price' => '100000']);
        $result = PricingHooks::guardProductRest($prepared, $request);
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertSame('100000', $prepared->regular,
            'over-judged spelling: props untouched');
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates'],
            $this->surfaces());
        // Woo simple save writes the posted deep cut.
        $product->regular = '100000';
        $GLOBALS['jaam_test_post_meta'][840]['_regular_price']
            = '100000';
        PricingHooks::recordProductRest($prepared, $request);
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates',
             'rest_post_save'],
            $this->surfaces(),
            'deep-cut backstop still fires, exact audit');
        self::assertSame('price_single_rejected',
            $this->auditRows[2]['event']);
        $meta = $GLOBALS['jaam_test_post_meta'][840];
        self::assertSame('1000000', $meta['_regular_price'],
            'backstop reverted to snapshot');
        self::assertSame('500000', $meta['_sale_price']);
        self::assertSame('500000', $meta['_price']);
        self::assertSame('simple',
            $GLOBALS['jaam_test_product_types'][840]);
    }

    /* ---- 2b. E live: synced _price of priced children ---- */

    public function testSyncedChildPriceStandsPoisonPurges(): void
    {
        // Already-variable parent, _price synced from
        // priced children (900000/950000) beside retained
        // regular/sale/dates: purge removes the residue,
        // the synced _price stands. A poisoned _price
        // outside the child set resyncs to the exact
        // validated rows (r15 flip; poison never stands,
        // purge only when validated rows are empty).
        foreach ([[870, ['900000', '950000'], true],
                  [873, '50000', false]] as [$id, $price, $stands]) {
            $product = $this->seedPriced($id);
            $product->type = 'variable';
            $product->children = [$id + 1, $id + 2];
            $GLOBALS['jaam_test_product_types'][$id] = 'variable';
            $GLOBALS['jaam_test_post_meta'][$id]['_price'] = $price;
            $GLOBALS['jaam_test_post_meta'][$id + 1] =
                ['_price' => '900000'];
            $GLOBALS['jaam_test_post_meta'][$id + 2] =
                ['_price' => '950000'];
            foreach ([$id + 1, $id + 2] as $childId) {
                $GLOBALS['jaam_test_posts'][$childId] =
                    (object) ['post_type' => 'product_variation',
                        'post_status' => 'publish',
                        'post_parent' => $id];
            }
            RestDispatchGuard::bindTypeClear($id, true);
            RestDispatchGuard::applyTypeClear($id);
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertArrayNotHasKey('_regular_price', $meta);
            self::assertArrayNotHasKey('_sale_price', $meta);
            self::assertArrayNotHasKey(
                '_sale_price_dates_from', $meta);
            self::assertArrayNotHasKey(
                '_sale_price_dates_to', $meta);
            if ($stands) {
                self::assertSame(['900000', '950000'],
                    $meta['_price'],
                    'synced child _price stands per-key');
            } else {
                self::assertSame(['900000', '950000'],
                    $meta['_price'],
                    'poisoned _price resyncs exact (r15)');
            }
        }
        // REST props: synced price prop kept, residue
        // props cleared; poisoned price prop cleared.
        foreach ([['900000', '900000'], ['50000', '']]
                 as [$price, $kept]) {
            $product = new JaamR13aProduct(876);
            $product->type = 'variable';
            $product->price = $price;
            $product->children = [877, 878];
            $GLOBALS['jaam_test_post_meta'][877] =
                ['_price' => '900000'];
            $GLOBALS['jaam_test_post_meta'][878] =
                ['_price' => '950000'];
            foreach ([877, 878] as $childId) {
                $GLOBALS['jaam_test_posts'][$childId] =
                    (object) ['post_type' => 'product_variation',
                        'post_status' => 'publish',
                        'post_parent' => 876];
            }
            RestDispatchGuard::clearTypeClearProps(
                $product, 'variable');
            self::assertSame($kept, $product->price);
            self::assertSame('', $product->regular);
            self::assertSame('', $product->sale);
            self::assertNull($product->from);
            self::assertNull($product->to);
        }
    }

    /* ---- 3. dead recent()/stuckBatches() removal ---- */

    public function testDeadRecentAndStuckBatchesRemoved(): void
    {
        foreach ([PriceBatchStore::class,
                  InMemoryPriceBatchStore::class,
                  WpdbPriceBatchStore::class] as $class) {
            self::assertFalse(method_exists($class, 'recent'),
                "$class::recent removed (zero callers)");
            self::assertFalse(
                method_exists($class, 'stuckBatches'),
                "$class::stuckBatches removed (zero callers)");
            self::assertTrue(
                method_exists($class, 'stuckBatchIds'),
                "$class::stuckBatchIds kept (recovery path)");
        }
        // In-memory stuck-id semantics preserved after the
        // inline: status gate, lease gate, order, limit.
        $store = new InMemoryPriceBatchStore();
        $now = 1800000000;
        foreach ([
            ['batch_id' => 'a', 'status' => 'applying',
             'claimed_at' => $now - 2000],
            ['batch_id' => 'b', 'status' => 'rolling_back',
             'claimed_at' => -($now - 2000)],
            ['batch_id' => 'c', 'status' => 'applied',
             'claimed_at' => $now - 2000],
            ['batch_id' => 'd', 'status' => 'applying',
             'claimed_at' => $now],
            ['batch_id' => 'e', 'status' => 'applying',
             'claimed_at' => null, 'created_at' => $now - 2000],
        ] as $batch) {
            $store->save($batch);
        }
        self::assertSame(['a', 'b', 'e'],
            $store->stuckBatchIds($now - 900, 50));
        self::assertSame(['a', 'b'],
            $store->stuckBatchIds($now - 900, 2),
            'limit slices after the stuck filter');
        self::assertSame([],
            $store->stuckBatchIds($now - 900, 0));
    }
}
