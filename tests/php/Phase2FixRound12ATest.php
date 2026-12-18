<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 12, agent A (core):
 * audit-round-12 synthesis A items.
 *
 * - SECURITY: product type VALUE casing/punctuation
 *   (REST batch VARIABLE, form VARIABLE/variable.)
 *   bypassed typeClears' strict compare — unjudged,
 *   unaudited conversion, sale bounds cleared, no purge,
 *   purchasable retained-price parent, seller + admin.
 *   Normalized inside typeClears with sanitize_title
 *   parity; batch + form regressions, seller + admin,
 *   grouped + variable, casing/space/punctuation.
 * - Architect: type-purge snapshot was all-or-nothing —
 *   a _price sync during the type-clear save defeated
 *   purging regular/sale/dates. Per-key purge gated on
 *   the type check (classic-editor form included);
 *   failed-save leak + next-priced-item protections and
 *   the QA snapshot/type gates locked separately.
 * - SEO: MetaCapGuard::guardRefundRest read get_params()
 *   on every REST before the route/method gate. Params
 *   now read only for orders/refunds writes without the
 *   refund cap; counting test locks zero reads on
 *   unrelated/anonymous/admin routes. Non-scalar order
 *   status no longer casts to "Array" (security §3.2).
 * - SEO queue core: blocked-queue item query was
 *   SELECT * IN (5 batches) no LIMIT (worst 5000 rows)
 *   and titles came via rowsByIds + unfiltered history
 *   scan. Aggregate counts + bounded shown-conflict
 *   query + title-only lookup; payload seam to the
 *   theme identical (conflict_count,
 *   conflicts_truncated, per-conflict title/sku/
 *   new_regular/new_sale/new_stock_status, 5 x 100 cap,
 *   >100 iterative semantics), title+sku keys always
 *   core-supplied (QA coreSupplied lock, core half).
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\WooPriceRepository;
use JaamStoreCore\Pricing\WpdbPriceBatchStore;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r12a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r12a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r12a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r12a_src . '/*/*.php') as $jaam_r12a_file) {
    require_once $jaam_r12a_file;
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

final class JaamR12aRequest implements ArrayAccess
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

final class JaamR12aProduct
{
    public string $type = 'simple';
    public string $price = '500000';
    /** @var int[] */
    public array $children = [];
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
    /** @return int[] */
    public function get_children($context = 'view'): array
    {
        return $this->children;
    }
    /** @return int[] */
    public function get_visible_children(): array
    {
        return $this->children;
    }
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
        $this->from = null === $v ? null : (int) $v;
    }
    public function set_date_on_sale_to($v): void
    {
        $this->to = null === $v ? null : (int) $v;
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

/**
 * Fake $wpdb: price-history seam + recording query log
 * for the queue aggregate/title shapes. Batch/item/post
 * rows are supplied by the queue test.
 */
final class JaamR12aWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    /** @var array<int,array{sql:string,args:array}> */
    public array $queries = [];
    /** @var array<int,array<string,mixed>> */
    public array $batchRows = [];
    /** @var array<string,array{restored_count:int,conflict_count:int}> */
    public array $counts = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $shownItems = [];
    /** @var array<int,string> */
    public array $titles = [];
    public int $itemRowsReturned = 0;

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
    public function get_var($prepared = null)
    {
        [$sql, $args] = is_array($prepared)
            ? $prepared : [(string) $prepared, []];
        $this->queries[] = ['sql' => $sql, 'args' => $args];
        return count($this->batchRows);
    }
    public function get_results($prepared, $format = null): array
    {
        [$sql, $args] = is_array($prepared)
            ? $prepared : [(string) $prepared, []];
        $this->queries[] = ['sql' => $sql, 'args' => $args];
        if (str_contains($sql, 'price_history')
            || str_contains($sql, 'name_history')) {
            return str_contains($sql, 'name_history')
                ? [] : $this->prices;
        }
        if (str_contains($sql, 'post_title')) {
            $limit = (int) end($args);
            $ids = array_slice(array_map('intval', $args), 0, -1);
            $out = [];
            foreach ($ids as $id) {
                if (isset($this->titles[$id])
                    && count($out) < $limit) {
                    $out[] = ['ID' => $id,
                        'post_title' => $this->titles[$id]];
                }
            }
            return $out;
        }
        if (str_contains($sql, 'GROUP BY batch_id')) {
            $out = [];
            foreach ($this->counts as $batchId => $count) {
                $out[] = ['batch_id' => $batchId] + $count;
            }
            $this->itemRowsReturned += count($out);
            return $out;
        }
        if (str_contains($sql, 'jaam_price_batch_items')) {
            $rows = array_slice(
                $this->shownItems[(string) ($args[0] ?? '')] ?? [],
                0, (int) ($args[1] ?? 100));
            $this->itemRowsReturned += count($rows);
            return $rows;
        }
        if (str_contains($sql, 'jaam_price_batches')) {
            return array_slice($this->batchRows, 0,
                (int) end($args));
        }
        return [];
    }
}

final class Phase2FixRound12ATest extends TestCase
{
    private array $auditRows = [];
    private array $savedGlobals = [];
    private JaamR12aWpdb $wpdb;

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
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $this->wpdb = new JaamR12aWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(700, 760) as $id) {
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
            $GLOBALS[$key][] = 'jaam_refund_orders';
        }
    }

    private function surfaces(): array
    {
        return array_map(
            static fn ($r) => $r['details']['surface'] ?? '',
            $this->auditRows);
    }

    private function seedPriced(int $id): JaamR12aProduct
    {
        $product = new JaamR12aProduct($id);
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_post_meta'][$id] = [
            '_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_price' => '500000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R12-TYPE',
        ];
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        return $product;
    }

    /** Woo save half of a conversion: bounds cleared, price meta retained. */
    private function wooConverted(
        JaamR12aProduct $product, string $type
    ): void {
        $id = $product->get_id();
        $product->type = $type;
        $product->regular = '';
        $product->sale = '';
        $product->from = null;
        $product->to = null;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        unset($GLOBALS['jaam_test_post_meta'][$id]
            ['_sale_price_dates_from'],
            $GLOBALS['jaam_test_post_meta'][$id]
            ['_sale_price_dates_to']);
    }

    /* ---- 1. type VALUE normalization ---- */

    public function testTypeClearsValueNormalizationParity(): void
    {
        $row = ['id' => 700, 'regular_price' => 1000000,
            'sale_price' => 500000,
            'sale_date_from' => 1799569800,
            'sale_date_to' => 1800433800];
        foreach (['variable', 'VARIABLE', 'Variable', 'vArIaBlE',
                  ' variable', 'variable ', " variable\t",
                  'variable.', 'variable!', '-variable-',
                  'VARIABLE.', 'grouped', 'GROUPED', 'Grouped',
                  ' grouped ', 'grouped.', 'GROUPED!'] as $type) {
            self::assertTrue(
                RestDispatchGuard::typeClears($type, $row),
                var_export($type, true) . ' converts in Woo');
        }
        foreach (['simple', 'SIMPLE', 'external', 'var iable',
                  'variable_', 'variable-foo', 'variables',
                  'grouped2', '', '   ', null, [], true, 123]
                as $type) {
            self::assertFalse(
                RestDispatchGuard::typeClears($type, $row),
                var_export($type, true) . ' does not convert');
        }
        // Nothing priced/dated: nothing to clear, any casing.
        $empty = ['id' => 700, 'regular_price' => null,
            'sale_price' => null, 'sale_date_from' => null,
            'sale_date_to' => null];
        self::assertFalse(
            RestDispatchGuard::typeClears('VARIABLE', $empty));
        self::assertFalse(
            RestDispatchGuard::typeClears('VARIABLE', null));
        // Dated-only row still clears.
        $dated = $empty;
        $dated['sale_date_to'] = 1800433800;
        self::assertTrue(
            RestDispatchGuard::typeClears('Grouped.', $dated));
    }

    public function testRestBatchCasedTypeJudgedAuditedPurged(): void
    {
        // Dispatch guard passes the clean batch (the batch
        // subrequest then hits guardProductRest per item).
        self::assertNull(RestDispatchGuard::guard(null, null,
            new JaamR12aRequest('/wc/v3/products/batch',
                ['update' => [['id' => 700,
                    'type' => 'VARIABLE']]], 'POST')));
        $cases = [
            // [id, admin, posted type, converted type]
            [700, false, 'VARIABLE', 'variable'],
            [701, false, 'GROUPED', 'grouped'],
            [702, false, 'Variable', 'variable'],
            [703, true, 'VARIABLE', 'variable'],
            [704, true, 'Grouped', 'grouped'],
            [705, true, ' variable ', 'variable'],
        ];
        foreach ($cases as [$id, $admin, $posted, $converted]) {
            $this->auditRows = [];
            if ($admin) {
                $this->makeAdmin();
            }
            $product = $this->seedPriced($id);
            $request = new JaamR12aRequest(
                '/wc/v3/products/batch',
                ['id' => $id, 'type' => $posted], 'POST');
            $result = PricingHooks::guardProductRest(
                $product, $request);
            self::assertNotInstanceOf('WP_Error', $result, $posted);
            self::assertContains('rest_type_clear',
                $this->surfaces(), "$posted judged/audited");
            self::assertContains('rest_type_clear_dates',
                $this->surfaces(), "$posted dates audited");
            self::assertContains($id,
                RestDispatchGuard::pendingTypeClearIds(),
                "$posted purge queued");
            $this->wooConverted($product, $converted);
            PricingHooks::recordProductRest($product, $request);
            self::assertSame(['_sku' => 'R12-TYPE'],
                $GLOBALS['jaam_test_post_meta'][$id],
                "$posted retained price meta purged, "
                . 'parent not purchasable at retained price');
            // Reset caps for the next case.
            $this->setUpCapsOnly();
        }
        // REST "variable." Woo classname-falls-back to
        // simple: over-judged/audited, purge dropped by
        // the type proof, retained meta untouched.
        $this->auditRows = [];
        $product = $this->seedPriced(706);
        $request = new JaamR12aRequest('/wc/v3/products/batch',
            ['id' => 706, 'type' => 'variable.'], 'POST');
        PricingHooks::guardProductRest($product, $request);
        self::assertContains('rest_type_clear', $this->surfaces());
        PricingHooks::recordProductRest($product, $request);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][706]['_regular_price'],
            'type proof drops purge when type stayed simple');
    }

    private function setUpCapsOnly(): void
    {
        $caps = ['edit_products', 'edit_product', 'edit_shop_coupons',
            'edit_shop_orders', 'jaam_edit_prices', 'jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
    }

    public function testFormCasedTypeJudgedAuditedPurgedPerKey(): void
    {
        $cases = [
            [710, false, 'VARIABLE', 'variable'],
            [711, false, 'variable.', 'variable'],
            [712, false, ' grouped ', 'grouped'],
            [713, true, 'Variable', 'variable'],
            [714, true, 'GROUPED.', 'grouped'],
        ];
        foreach ($cases as [$id, $admin, $posted, $converted]) {
            $this->auditRows = [];
            if ($admin) {
                $this->makeAdmin();
            }
            $product = $this->seedPriced($id);
            $_POST = ['product-type' => $posted,
                '_regular_price' => '1000000',
                '_sale_price' => '500000',
                '_sale_price_dates_from' => '2027-01-10',
                '_sale_price_dates_to' => '2027-01-20'];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id), $posted);
            // E live r12: Woo re-writes posted sale dates
            // re-parsed on conversion, so the guard blanks
            // them; otherwise retained dates defeat purge.
            self::assertSame('', $_POST['_sale_price_dates_from'],
                "$posted posted sale-from blanked on type-clear");
            self::assertSame('', $_POST['_sale_price_dates_to'],
                "$posted posted sale-to blanked on type-clear");
            self::assertContains('product_meta_type_clear',
                $this->surfaces(), "$posted form judged/audited");
            self::assertContains('product_meta_type_clear_dates',
                $this->surfaces(), "$posted form dates audited");
            self::assertContains($id,
                RestDispatchGuard::pendingTypeClearIds());
            // Classic-editor save: priced variations added
            // in the same save, Woo syncs parent _price to
            // the variation price; bounds cleared, regular/
            // sale retained (architect r12 shape).
            $this->wooConverted($product, $converted);
            // r14: the synced row stands only when a real
            // validated child carries it — seed that child
            // (visible variation / published grouped product).
            $childId = 1700 + $id;
            $product->children = [$childId];
            $GLOBALS['jaam_test_post_meta'][$childId] =
                ['_price' => '900000'];
            $GLOBALS['jaam_test_posts'][$childId] = (object) [
                'post_type' => 'variable' === $converted
                    ? 'product_variation' : 'product',
                'post_status' => 'publish',
                'post_parent' => 'variable' === $converted
                    ? $id : 0];
            $GLOBALS['jaam_test_post_meta'][$id]['_price'] =
                'grouped' === $converted
                    ? ['900000', '900000'] : '900000';
            PricingHooks::recordSinglePrice($id);
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertArrayNotHasKey('_regular_price', $meta,
                "$posted regular purged despite _price sync");
            self::assertArrayNotHasKey('_sale_price', $meta);
            self::assertArrayNotHasKey(
                '_sale_price_dates_from', $meta);
            self::assertArrayNotHasKey(
                '_sale_price_dates_to', $meta);
            self::assertSame(
                'grouped' === $converted
                    ? ['900000', '900000'] : '900000',
                $meta['_price'],
                'synced _price stands (per-key purge)');
            self::assertSame('R12-TYPE', $meta['_sku']);
            $this->setUpCapsOnly();
            $_POST = [];
        }
    }

    /* ---- 2. per-key purge + QA gate locks ---- */

    public function testPerKeyPurgeAndGateLocks(): void
    {
        // Snapshot gate separately locked (QA M6): type
        // really variable, ONE key changed after queue —
        // that key stands, the rest purge. Removing the
        // snapshot compare turns this red.
        $this->seedPriced(720);
        RestDispatchGuard::bindTypeClear(720, true);
        $GLOBALS['jaam_test_product_types'][720] = 'variable';
        $GLOBALS['jaam_test_post_meta'][720]
            ['_regular_price'] = '950000';
        RestDispatchGuard::applyTypeClear(720);
        $meta = $GLOBALS['jaam_test_post_meta'][720];
        self::assertSame('950000', $meta['_regular_price'],
            'changed key kept by snapshot gate');
        self::assertArrayNotHasKey('_sale_price', $meta);
        self::assertArrayNotHasKey('_price', $meta);
        self::assertArrayNotHasKey('_sale_price_dates_from', $meta);
        self::assertArrayNotHasKey('_sale_price_dates_to', $meta);
        self::assertNotContains(720,
            RestDispatchGuard::pendingTypeClearIds(),
            'consumed on attempt');

        // Type gate separately locked: snapshot untouched
        // but type stayed simple — nothing purges.
        $this->seedPriced(721);
        RestDispatchGuard::bindTypeClear(721, true);
        RestDispatchGuard::applyTypeClear(721);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][721]['_regular_price']);
        self::assertSame('500000',
            $GLOBALS['jaam_test_post_meta'][721]['_price']);
        self::assertNotContains(721,
            RestDispatchGuard::pendingTypeClearIds());

        // _price sync alone (grouped): other keys purge.
        // r14: Woo grouped sync writes [min, max] from a
        // real published child — seed it, rows stand exact.
        $product722 = $this->seedPriced(722);
        $product722->type = 'grouped';
        $product722->children = [2422];
        $GLOBALS['jaam_test_post_meta'][2422] =
            ['_price' => '800000'];
        $GLOBALS['jaam_test_posts'][2422] = (object) [
            'post_type' => 'product',
            'post_status' => 'publish', 'post_parent' => 0];
        RestDispatchGuard::bindTypeClear(722, true);
        $GLOBALS['jaam_test_product_types'][722] = 'grouped';
        $GLOBALS['jaam_test_post_meta'][722]['_price'] =
            ['800000', '800000'];
        RestDispatchGuard::applyTypeClear(722);
        $meta = $GLOBALS['jaam_test_post_meta'][722];
        self::assertSame(['800000', '800000'], $meta['_price']);
        self::assertArrayNotHasKey('_regular_price', $meta);
        self::assertArrayNotHasKey('_sale_price', $meta);
        self::assertArrayNotHasKey('_sale_price_dates_to', $meta);

        // Failed-save leak (r11 protection, cased queue):
        // type-clear queued, save failed, next item sets a
        // judged price — stale purge never lands on it.
        $this->seedPriced(723);
        $product = $GLOBALS['jaam_d_products'][723];
        PricingHooks::guardProductRest($product,
            new JaamR12aRequest('/wc/v3/products/batch',
                ['id' => 723, 'type' => 'VARIABLE'], 'POST'));
        self::assertContains(723,
            RestDispatchGuard::pendingTypeClearIds());
        // Next batch item same id: judged 950000 stands;
        // entering its guard supersedes the stale purge.
        $result = PricingHooks::guardProductRest($product,
            new JaamR12aRequest('/wc/v3/products/batch',
                ['id' => 723, 'regular_price' => '950000',
                 'sale_price' => ''], 'POST'));
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertNotContains(723,
            RestDispatchGuard::pendingTypeClearIds());
        $GLOBALS['jaam_test_post_meta'][723]
            ['_regular_price'] = '950000';
        $GLOBALS['jaam_test_post_meta'][723]['_price'] = '950000';
        RestDispatchGuard::applyTypeClear(723);
        self::assertSame('950000',
            $GLOBALS['jaam_test_post_meta'][723]['_regular_price'],
            'next priced item never purged by stale queue');
    }

    /* ---- 3. MetaCapGuard get_params gate ---- */

    public function testGuardRefundRestParamsOnlyOrdersRefunds(): void
    {
        // Seller: unrelated + read routes, zero reads.
        foreach ([
            ['/wc/store/v1/cart', 'GET'],
            ['/wc/store/v1/products', 'GET'],
            ['/wp/v2/posts', 'POST'],
            ['/wc/v3/products/100', 'PUT'],
            ['/wc/v3/PRODUCTS/batch', 'POST'],
            ['/wc/v3/orders/55', 'GET'],
            ['/wc/v3/orders/55/refunds', 'GET'],
            ['/wc/v3/refunds', 'GET'],
            ['/wp-abilities/v1/abilities/woocommerce/products-query/run',
                'GET'],
        ] as [$route, $method]) {
            $request = new JaamR12aRequest($route,
                ['status' => 'refunded'], $method);
            self::assertNull(MetaCapGuard::guardRefundRest(
                null, null, $request), "$method $route");
            self::assertSame(0, $request->paramsReads,
                "$method $route must not read get_params");
        }
        // Anonymous: same zero reads on unrelated traffic.
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        $GLOBALS['jaam_panel_test_caps'] = [];
        foreach ([['/wc/store/v1/cart', 'GET'],
                  ['/wc/v3/products', 'GET']] as [$route, $method]) {
            $request = new JaamR12aRequest($route, [], $method);
            self::assertNull(MetaCapGuard::guardRefundRest(
                null, null, $request), "anon $method $route");
            self::assertSame(0, $request->paramsReads);
        }
        $this->setUpCapsOnly();
        // Seller orders/refunds writes: params read,
        // refusals preserved (incl. casing).
        foreach ([
            ['/wc/v3/orders/55/refunds', 'POST', []],
            ['/wc/v3/ORDERS/55/REFUNDS', 'POST', []],
            ['/wc/v3/refunds/9', 'DELETE', []],
            ['/wc/v3/orders/55', 'PUT', ['status' => 'refunded']],
            ['/wc/v3/orders/batch', 'POST',
                ['create' => [['id' => [9]]]]],
            ['/wc-analytics/ORDERS/55', 'PUT',
                ['status' => 'wc-refunded']],
        ] as [$route, $method, $params]) {
            $GLOBALS['jaam_test_transients'] = [];
            $request = new JaamR12aRequest($route, $params, $method);
            $result = MetaCapGuard::guardRefundRest(
                null, null, $request);
            self::assertInstanceOf('WP_Error', $result,
                "$method $route still refused");
            self::assertSame(403,
                $result->get_error_data()['status']);
            self::assertGreaterThanOrEqual(1, $request->paramsReads,
                "$method $route reads params inside the gate");
        }
        // Clean seller order edit passes (params read once
        // inside the gate is the documented cost).
        $request = new JaamR12aRequest('/wc/v3/orders/55',
            ['status' => 'completed'], 'PUT');
        self::assertNull(MetaCapGuard::guardRefundRest(
            null, null, $request));
        self::assertGreaterThanOrEqual(1, $request->paramsReads);
        // Non-scalar status: no Array cast warning, not a
        // refund detector hit (security §3.2).
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55', 'PUT',
            ['status' => ['refunded']]));
        self::assertFalse(
            MetaCapGuard::orderPayloadReducesMoney(
                ['status' => ['refunded']]));
        $request = new JaamR12aRequest('/wc/v3/orders/55',
            ['status' => ['refunded']], 'PUT');
        self::assertNull(MetaCapGuard::guardRefundRest(
            null, null, $request));
        // Admin: zero reads even on orders/refunds writes.
        $this->makeAdmin();
        foreach ([
            ['/wc/v3/orders/55', 'PUT', ['status' => 'refunded']],
            ['/wc/v3/orders/55/refunds', 'POST', []],
            ['/wc/v3/orders/batch', 'POST',
                ['create' => [['id' => [9]]]]],
            ['/wc/store/v1/cart', 'GET', []],
        ] as [$route, $method, $params]) {
            $request = new JaamR12aRequest($route, $params, $method);
            self::assertNull(MetaCapGuard::guardRefundRest(
                null, null, $request), "admin $method $route");
            self::assertSame(0, $request->paramsReads,
                "admin $method $route zero get_params reads");
        }
    }

    /* ---- 4. blocked queue aggregate + title-only ---- */

    private function queueItem(
        int $id, string $status, string $sku = ''
    ): array {
        return ['id' => $id, 'status' => $status,
            'sku' => '' === $sku ? 'SKU-' . $id : $sku,
            'expected_regular' => 1000000,
            'expected_sale' => 500000,
            'new_regular' => 1050000, 'new_sale' => null,
            'expected_stock_status' => 'instock',
            'new_stock_status' => 'outofstock'];
    }

    private function queueBatch(
        string $id, array $items, int $blockedAt
    ): array {
        return ['batch_id' => $id, 'status' => 'rollback_blocked',
            'actor_id' => 7, 'source' => 'grid',
            'created_at' => $blockedAt - 90000,
            'applied_at' => $blockedAt - 86400,
            'blocked_at' => $blockedAt, 'claimed_at' => null,
            'items' => $items];
    }

    public function testBlockedQueueCountsTruncationPayloadExact(): void
    {
        $store = new InMemoryPriceBatchStore();
        $now = 1800000000;
        // A: 125 conflicts + 10 restored + never-applied.
        $items = [];
        for ($i = 1; $i <= 125; $i++) {
            $items[] = $this->queueItem($i, 'applied');
        }
        for ($i = 201; $i <= 210; $i++) {
            $items[] = $this->queueItem($i, 'rolled_back');
        }
        $items[] = $this->queueItem(301, 'held');
        $items[] = $this->queueItem(302, 'unchanged');
        $store->save($this->queueBatch('pb_a', $items, $now - 5000));
        // B: exactly 100 conflicts (not truncated).
        $items = [];
        for ($i = 401; $i <= 500; $i++) {
            $items[] = $this->queueItem($i, 'rollback_conflict');
        }
        $store->save($this->queueBatch('pb_b', $items, $now - 4000));
        // C: 101 conflicts (truncated by one).
        $items = [];
        for ($i = 601; $i <= 701; $i++) {
            $items[] = $this->queueItem($i, 'applied');
        }
        $store->save($this->queueBatch('pb_c', $items, $now - 3000));
        // D: no conflicts, 3 restored. E: one conflict,
        // empty sku, deleted product (no title row).
        $store->save($this->queueBatch('pb_d', [
            $this->queueItem(801, 'rolled_back'),
            $this->queueItem(802, 'rolled_back'),
            $this->queueItem(803, 'rolled_back'),
        ], $now - 2000));
        $emptySku = $this->queueItem(901, 'applied');
        $emptySku['sku'] = '';
        $store->save($this->queueBatch('pb_e', [$emptySku],
            $now - 1000));
        $this->wpdb->titles = [1 => 'گوشی یک', 125 => 'گوشی صدوبیست‌وپنج'];
        $view = (new BulkPriceBatch($store,
            static fn (): int => $now))
            ->blockedQueueView(7, false, 5);
        self::assertSame(5, $view['total']);
        self::assertFalse($view['truncated']);
        self::assertCount(5, $view['rows']);
        [$a, $b, $c, $d, $e] = $view['rows'];
        // Exact counts + truncation, >100 iterative shape.
        self::assertSame(125, $a['conflict_count']);
        self::assertTrue($a['conflicts_truncated']);
        self::assertCount(100, $a['conflicts']);
        self::assertSame(1, $a['conflicts'][0]['id']);
        self::assertSame(100, $a['conflicts'][99]['id']);
        self::assertSame(10, $a['restored_count']);
        self::assertSame(135, $a['total_rows']);
        self::assertSame(['total' => 135, 'restored' => 10,
            'conflicts' => 125, 'remaining' => 0], $a['progress']);
        self::assertSame(100, $b['conflict_count']);
        self::assertFalse($b['conflicts_truncated']);
        self::assertCount(100, $b['conflicts']);
        self::assertSame(101, $c['conflict_count']);
        self::assertTrue($c['conflicts_truncated']);
        self::assertCount(100, $c['conflicts']);
        self::assertSame(0, $d['conflict_count']);
        self::assertFalse($d['conflicts_truncated']);
        self::assertSame([], $d['conflicts']);
        self::assertSame(3, $d['restored_count']);
        self::assertSame(1, $e['conflict_count']);
        // Payload seam keys identical, title+sku always
        // core-supplied (coreSupplied lock, core half):
        // empty sku / deleted title still carry both keys.
        foreach ($view['rows'] as $row) {
            foreach ($row['conflicts'] as $conflict) {
                self::assertSame(
                    ['id', 'title', 'sku', 'expected_regular',
                     'expected_sale', 'new_regular', 'new_sale',
                     'new_stock_status', 'expected_stock_status'],
                    array_keys($conflict));
            }
        }
        self::assertSame('گوشی یک', $a['conflicts'][0]['title']);
        self::assertSame('SKU-1', $a['conflicts'][0]['sku']);
        self::assertSame(1050000, $a['conflicts'][0]['new_regular']);
        self::assertNull($a['conflicts'][0]['new_sale']);
        self::assertSame('outofstock',
            $a['conflicts'][0]['new_stock_status']);
        self::assertSame('', $e['conflicts'][0]['sku']);
        self::assertSame('', $e['conflicts'][0]['title'],
            'deleted product: empty title, key present');
        // Title lookup was title-only + bounded: one query
        // (<=250 shown ids here), no history/baselines.
        $titleQueries = array_filter($this->wpdb->queries,
            static fn (array $q): bool =>
                str_contains($q['sql'], 'post_title'));
        self::assertCount(2, $titleQueries,
            '301 shown ids chunk at 250');
        foreach ($this->wpdb->queries as $q) {
            self::assertStringNotContainsString(
                'price_history', $q['sql']);
        }
        // Source lock: queue view never calls rowsByIds.
        $src = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core/src'
            . '/Pricing/BulkPriceBatch.php');
        $start = strpos($src, 'function blockedQueueView');
        $end = strpos($src, 'function abandonBlocked');
        $queueSrc = substr($src, (int) $start,
            (int) $end - (int) $start);
        self::assertStringContainsString('titlesByIds', $queueSrc);
        self::assertStringNotContainsString(
            'WooPriceRepository::rowsByIds', $queueSrc);
    }

    public function testWpdbBlockedQueueAggregateBoundedQueries(): void
    {
        $now = 1800000000;
        // 5 batches x 1000 items in the real table would
        // be 5000 rows; the fake only ever hands back the
        // aggregate + 100 shown per batch, and the query
        // log proves no unbounded item SELECT is issued.
        for ($b = 1; $b <= 5; $b++) {
            $batchId = 'pb_w' . $b;
            $this->wpdb->batchRows[] = [
                'batch_id' => $batchId, 'actor_id' => 7,
                'source' => 'grid', 'status' => 'rollback_blocked',
                'created_at' => $now - 90000,
                'applied_at' => $now - 86400,
                'blocked_at' => $now - 5000 + $b,
                'claimed_at' => null, 'report' => null,
                'token_expires_at' => null,
            ];
            $this->wpdb->counts[$batchId] = [
                'restored_count' => 100, 'conflict_count' => 900];
            $shown = [];
            for ($i = 1; $i <= 100; $i++) {
                $pid = $b * 1000 + $i;
                $shown[] = [
                    'batch_id' => $batchId, 'product_id' => $pid,
                    'sku' => 'SKU-' . $pid,
                    'regular_before' => 1000000,
                    'sale_before' => 500000,
                    'regular_after' => 1050000,
                    'sale_after' => null,
                    'stock_status_before' => 'instock',
                    'stock_status_after' => 'outofstock',
                    'status' => 'applied',
                ];
                $this->wpdb->titles[$pid] = 'محصول ' . $pid;
            }
            $this->wpdb->shownItems[$batchId] = $shown;
        }
        $service = new BulkPriceBatch(
            new WpdbPriceBatchStore($this->wpdb),
            static fn (): int => $now);
        $view = $service->blockedQueueView(7, false, 5);
        self::assertSame(5, $view['total']);
        foreach ($view['rows'] as $row) {
            self::assertSame(900, $row['conflict_count'],
                'aggregate count exact beyond shown cap');
            self::assertTrue($row['conflicts_truncated']);
            self::assertCount(100, $row['conflicts']);
            self::assertSame(100, $row['restored_count']);
            self::assertSame(1000, $row['total_rows']);
            self::assertSame('محصول '
                . $row['conflicts'][0]['id'],
                $row['conflicts'][0]['title']);
        }
        // Bounded: 5 aggregate rows + 500 shown rows ever
        // returned for items, never 5000.
        self::assertSame(505, $this->wpdb->itemRowsReturned);
        $itemQueries = array_values(array_filter(
            $this->wpdb->queries,
            static fn (array $q): bool => str_contains(
                $q['sql'], 'jaam_price_batch_items')));
        self::assertCount(6, $itemQueries,
            '1 aggregate + 5 shown-conflict queries');
        $aggregate = $itemQueries[0];
        self::assertStringContainsString('GROUP BY batch_id',
            $aggregate['sql']);
        self::assertStringContainsString('SUM(', $aggregate['sql']);
        self::assertStringContainsString('LIMIT %d',
            $aggregate['sql']);
        foreach (array_slice($itemQueries, 1) as $q) {
            self::assertStringNotContainsString('SELECT *', $q['sql']);
            self::assertStringContainsString('LIMIT %d', $q['sql']);
            self::assertSame(100, end($q['args']));
            self::assertStringContainsString(
                "status IN ('applied', 'rollback_conflict')",
                $q['sql']);
        }
        $titleQueries = array_values(array_filter(
            $this->wpdb->queries,
            static fn (array $q): bool =>
                str_contains($q['sql'], 'post_title')));
        self::assertCount(2, $titleQueries,
            '500 shown ids chunk at 250');
        foreach ($titleQueries as $q) {
            self::assertStringContainsString(
                'SELECT ID, post_title', $q['sql']);
            self::assertStringNotContainsString('SELECT *', $q['sql']);
            self::assertSame(250, end($q['args']));
        }
        foreach ($this->wpdb->queries as $q) {
            self::assertStringNotContainsString(
                'price_history', $q['sql'],
                'no history scan on queue render');
        }
    }

    public function testTitlesByIdsBoundedAndExact(): void
    {
        for ($i = 1; $i <= 600; $i++) {
            $this->wpdb->titles[$i] = 'عنوان ' . $i;
        }
        $titles = WooPriceRepository::titlesByIds(
            [...range(1, 600), 1, 0, -5]);
        self::assertCount(500, $titles, 'hard cap 500 ids');
        self::assertSame('عنوان 1', $titles[1]);
        self::assertSame('عنوان 500', $titles[500]);
        self::assertArrayNotHasKey(501, $titles);
        $queries = array_filter($this->wpdb->queries,
            static fn (array $q): bool =>
                str_contains($q['sql'], 'post_title'));
        self::assertCount(2, $queries);
        self::assertSame([], WooPriceRepository::titlesByIds([]));
        self::assertSame([], WooPriceRepository::titlesByIds([9999]),
            'deleted id absent, caller keeps empty title');
    }
}
