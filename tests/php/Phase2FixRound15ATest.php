<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 15, agent A (core):
 * audit-round-15 synthesis A items.
 *
 * - revertPriceMeta sale window (wp-woo §2, seller NO):
 *   the deep-cut backstop wrote _price = sale price
 *   unconditionally, so a padded deep cut against a
 *   future/expired scheduled sale activated that sale
 *   purchasable outside its window (lookup onsale=1)
 *   under a rejection audit. Snapshot now carries the
 *   exact pre-save _price + sale-date meta
 *   (WooPriceRepository::priceSnapshot) and the revert
 *   restores them verbatim; snapshots without exact
 *   meta fall back to Woo is_on_sale('edit') parity.
 *   In-window sale stands active, no-sale reverts to
 *   regular, admin deep edit stands audited.
 * - All-stale grouped/variable (wp-woo §3, security
 *   §3.1, merchant §4): drop the has-current gate;
 *   non-empty validated rows always resync exact
 *   (single-child / all-children / all-variations
 *   repriced routine save, conversion poison beside
 *   legit children), empty validated rows purge.
 *   r14 locks flipped in Phase2FixRound14ATest.
 * - syncLookup (architect): delegate to Woo's
 *   refresh_product_lookup_table() (zero-sale onsale
 *   parity, replace creates a missing lookup row,
 *   cache deleted first so Woo's cache-equality skip
 *   cannot leave a missing row missing); empty rows
 *   and no-Woo fallback hand-write null/parity onsale
 *   with update-or-insert.
 * - QA §4: unit lock on the revert-path lookup write
 *   (mutation disabling syncLookup in revertPriceMeta
 *   stayed green on the whole r14 suite).
 */

use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r15a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r15a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r15a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r15a_src . '/*/*.php') as $jaam_r15a_file) {
    require_once $jaam_r15a_file;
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
if (!function_exists('add_post_meta')) {
    function add_post_meta(int $id, string $key, $value,
        bool $unique = false): bool
    {
        $existing = $GLOBALS['jaam_test_post_meta'][$id][$key]
            ?? null;
        if (null === $existing) {
            $GLOBALS['jaam_test_post_meta'][$id][$key] = [$value];
        } elseif (is_array($existing)) {
            $GLOBALS['jaam_test_post_meta'][$id][$key][] = $value;
        } else {
            $GLOBALS['jaam_test_post_meta'][$id][$key] =
                [$existing, $value];
        }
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
if (!function_exists('metadata_exists')) {
    function metadata_exists(string $type, int $id,
        string $key): bool
    {
        return isset($GLOBALS['jaam_test_post_meta'][$id])
            && array_key_exists($key,
                $GLOBALS['jaam_test_post_meta'][$id]);
    }
}
if (!function_exists('update_postmeta_cache')) {
    function update_postmeta_cache(array $ids): bool
    {
        $GLOBALS['jaam_r14_meta_prime_chunks'][] = count($ids);
        return true;
    }
}
if (!function_exists('_prime_post_caches')) {
    function _prime_post_caches(array $ids,
        bool $terms = true, bool $meta = true): void
    {
        $GLOBALS['jaam_r14_post_prime_chunks'][] = count($ids);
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
/* Object-cache stubs, same store as FixRound3CTest. */
if (!function_exists('wp_cache_get')) {
    function wp_cache_get(string $key, string $group = '')
    {
        return $GLOBALS['jaam_r3c_cache'][$group][$key] ?? false;
    }
    function wp_cache_set(string $key, $value, string $group = ''): bool
    {
        $GLOBALS['jaam_r3c_cache'][$group][$key] = $value;
        return true;
    }
    function wp_cache_delete(string $key, string $group = ''): bool
    {
        unset($GLOBALS['jaam_r3c_cache'][$group][$key]);
        return true;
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

/**
 * Fake Woo product data store: pinned Woo 11.3.2
 * get_data_for_lookup_table + update_lookup_table
 * semantics for the price columns (min = first _price
 * row, max = last, onsale = sale formatted truthy and
 * equal to formatted first price — zero sale '0' is
 * falsy, never onsale; replace skipped when the cached
 * lookup data equals the recomputed data).
 */
final class JaamR15LookupStore
{
    public function has_callable(string $method): bool
    {
        return 'refresh_product_lookup_table' === $method
            && ($GLOBALS['jaam_r15_lookup_callable'] ?? true);
    }

    public function refresh_product_lookup_table(int $id): void
    {
        $GLOBALS['jaam_r15_lookup_refresh_calls'][] = $id;
        if (!empty($GLOBALS['jaam_r15_lookup_throw'])) {
            throw new RuntimeException('lookup store down');
        }
        $meta = $GLOBALS['jaam_test_post_meta'][$id] ?? [];
        $rows = $meta['_price'] ?? [];
        $rows = is_array($rows) ? array_values($rows) : [$rows];
        $format = static fn (mixed $v): string =>
            (string) preg_replace('/[^0-9.\-]/', '',
                (string) $v);
        $price = $format($rows[0] ?? '');
        $sale = $format($meta['_sale_price'] ?? '');
        $data = [
            'product_id' => $id,
            'min_price' => $rows[0] ?? false,
            'max_price' => [] === $rows
                ? false : $rows[count($rows) - 1],
            'onsale' => $sale && $price === $sale ? 1 : 0,
        ];
        $existing = $GLOBALS['jaam_r3c_cache']
            ['object_' . $id]['lookup_table'] ?? false;
        if ($data !== $existing) {
            $GLOBALS['jaam_r15_lookup_replaces'][] = $data;
            $GLOBALS['jaam_r3c_cache']['object_' . $id]
                ['lookup_table'] = $data;
            if (isset($GLOBALS['wpdb']->lookupUpdates)
                && is_array($GLOBALS['wpdb']->lookupUpdates)) {
                $GLOBALS['wpdb']->lookupUpdates[] = [
                    'min_price' => $data['min_price'],
                    'max_price' => $data['max_price'],
                    'onsale' => $data['onsale'],
                    'product_id' => $id,
                ];
            }
        }
    }
}
if (!class_exists('WC_Data_Store')) {
    final class WC_Data_Store
    {
        public static function load(string $type): object
        {
            return $GLOBALS['jaam_r15_lookup_store']
                ??= new JaamR15LookupStore();
        }
    }
}

final class JaamR15aRequest
{
    /** @param array<string,mixed> $params */
    public function __construct(
        private string $route,
        private array $params = [],
        private string $method = 'POST'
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

final class JaamR15aProduct
{
    public string $type = 'simple';
    public string $price = '500000';
    /** @var int[] */
    public array $children = [];
    /** @var int[]|null */
    public ?array $visible = null;
    public ?int $from = null;
    public ?int $to = null;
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

/** Fake $wpdb: price-history + lookup update/insert. */
final class JaamR15aWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $wc_product_meta_lookup =
        'wp_wc_product_meta_lookup';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    /** @var array<int,array<string,mixed>> */
    public array $lookupUpdates = [];
    /** @var array<int,array<string,mixed>> */
    public array $lookupInserts = [];
    /** @var int[] ids whose lookup row is missing */
    public array $lookupMissing = [];

    public function update(string $table, array $data,
        array $where): int
    {
        if (str_contains($table, 'wc_product_meta_lookup')) {
            $this->lookupUpdates[] = $data + $where;
            return in_array((int) ($where['product_id'] ?? 0),
                $this->lookupMissing, true) ? 0 : 1;
        }
        return 1;
    }

    public function insert(string $table, array $data): int
    {
        if (str_contains($table, 'wc_product_meta_lookup')) {
            $this->lookupInserts[] = $data;
            $this->lookupMissing = array_values(array_diff(
                $this->lookupMissing,
                [(int) ($data['product_id'] ?? 0)]));
        } elseif (str_contains($table, 'price_history')) {
            $this->prices[] = $data;
        }
        return 1;
    }
    public function prepare(string $sql, ...$args): array
    {
        return [$sql, $args];
    }
    public function get_var($prepared): mixed
    {
        [$sql, $args] = is_array($prepared)
            ? $prepared : [(string) $prepared, []];
        if (str_contains($sql, 'wc_product_meta_lookup')) {
            $id = (int) ($args[0] ?? 0);
            return in_array($id, $this->lookupMissing, true)
                ? null : $id;
        }
        return null;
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

final class Phase2FixRound15ATest extends TestCase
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
                  'jaam_test_posts', 'jaam_r3c_cache',
                  'jaam_r15_lookup_callable',
                  'jaam_r15_lookup_throw',
                  'jaam_r15_lookup_refresh_calls',
                  'jaam_r15_lookup_replaces', 'wpdb'] as $key) {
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
        $GLOBALS['jaam_r3c_cache'] = [];
        $GLOBALS['jaam_r15_lookup_callable'] = true;
        $GLOBALS['jaam_r15_lookup_throw'] = false;
        $GLOBALS['jaam_r15_lookup_refresh_calls'] = [];
        $GLOBALS['jaam_r15_lookup_replaces'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR15aWpdb();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(1400, 1700) as $id) {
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

    /** Last lookup write (delegate replace or hand update). */
    private function lastLookup(): array
    {
        $updates = $GLOBALS['wpdb']->lookupUpdates;
        self::assertNotSame([], $updates, 'lookup was written');
        return $updates[count($updates) - 1];
    }

    /**
     * Simple product as persisted pre-save: props and
     * meta agree, _price is the Woo active price for the
     * sale window.
     */
    private function seedSimple(int $id, ?string $sale,
        string $price, ?int $from, ?int $to,
        string $regular = '1000000'): JaamR15aProduct
    {
        $product = new JaamR15aProduct(
            $id, $regular, $sale ?? '');
        $product->price = $price;
        $product->from = $from;
        $product->to = $to;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        $meta = ['_regular_price' => $regular,
            '_price' => $price, '_sku' => 'R15-' . $id];
        if (null !== $sale) {
            $meta['_sale_price'] = $sale;
        }
        if (null !== $from) {
            $meta['_sale_price_dates_from'] = (string) $from;
        }
        if (null !== $to) {
            $meta['_sale_price_dates_to'] = (string) $to;
        }
        $GLOBALS['jaam_test_post_meta'][$id] = $meta;
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'post_type' => 'product',
            'post_status' => 'publish', 'post_parent' => 0];
        return $product;
    }

    /**
     * Padded-type REST batch: guard judges/audits a
     * type-clear, props stand, Woo falls back to simple
     * and writes the posted prices/dates, post-save
     * record re-judges. Returns final meta.
     *
     * @param array<string,mixed> $params
     * @param array<string,string> $wooMeta meta Woo wrote
     */
    private function paddedBatch(int $id, array $params,
        array $wooMeta): array
    {
        $product = $GLOBALS['jaam_d_products'][$id];
        $prepared = clone $product;
        $request = new JaamR15aRequest(
            '/wc/v3/products/batch',
            ['id' => $id, 'type' => ' variable'] + $params);
        $result = PricingHooks::guardProductRest(
            $prepared, $request);
        self::assertNotInstanceOf('WP_Error', $result,
            'padded batch judged at guard, not refused');
        // Woo simple save writes posted props to meta and
        // the product object the final row is read from.
        $product->regular = $wooMeta['_regular_price'];
        $product->sale = $wooMeta['_sale_price'] ?? '';
        $product->price = $wooMeta['_price'];
        $product->from = isset($wooMeta['_sale_price_dates_from'])
            ? (int) $wooMeta['_sale_price_dates_from'] : null;
        $product->to = isset($wooMeta['_sale_price_dates_to'])
            ? (int) $wooMeta['_sale_price_dates_to'] : null;
        $GLOBALS['jaam_test_post_meta'][$id] =
            $wooMeta + ['_sku' => 'R15-' . $id];
        PricingHooks::recordProductRest($prepared, $request);
        return $GLOBALS['jaam_test_post_meta'][$id];
    }

    /* ---- 1. sale-window revert, seller + admin ---- */

    public function testPaddedDeepCutRevertsExactSaleWindow(): void
    {
        $now = time();
        $day = 86400;
        // [id, sale, active _price, from, to, lookup onsale]
        $cases = [
            // Future scheduled sale: active is regular;
            // revert must not activate the sale early.
            [1400, '500000', '1000000',
             $now + 30 * $day, $now + 31 * $day, 0],
            // Expired sale: active back to regular.
            [1410, '500000', '1000000',
             $now - 31 * $day, $now - 30 * $day, 0],
            // In-window sale stands as active.
            [1420, '500000', '500000',
             $now - $day, $now + $day, 1],
            // No sale, no dates: revert to regular.
            [1430, null, '1000000', null, null, 0],
            // Zero sale in window: active '0', but Woo
            // lookup onsale is 0 ('0' falsy).
            [1440, '0', '0', $now - $day, $now + $day, 0],
            // Exact _price string preserved verbatim
            // (computed fallback would write '500000').
            [1450, '500000', '500000.00',
             $now - $day, $now + $day, 0],
        ];
        foreach ($cases as [$id, $sale, $price, $from, $to,
                             $onsale]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            $this->seedSimple($id, $sale, $price, $from, $to);
            $changedFrom = $now + 60 * $day;
            $changedTo = $now + 61 * $day;
            $meta = $this->paddedBatch($id, [
                'regular_price' => '100000',
                'sale_price' => '50000',
                'date_on_sale_from' =>
                    gmdate('Y-m-d\TH:i:s', $changedFrom),
                'date_on_sale_to' =>
                    gmdate('Y-m-d\TH:i:s', $changedTo),
            ], [
                '_regular_price' => '100000',
                '_sale_price' => '50000',
                '_price' => '100000',
                '_sale_price_dates_from' =>
                    (string) $changedFrom,
                '_sale_price_dates_to' => (string) $changedTo,
            ]);
            $label = "seller padded deep id=$id";
            self::assertSame(
                null === $sale
                    ? ['rest_type_clear', 'rest_post_save']
                    : ['rest_type_clear',
                       'rest_type_clear_dates',
                       'rest_post_save'],
                $this->surfaces(), "$label audit");
            self::assertSame('price_single_rejected',
                $this->auditRows[count($this->auditRows) - 1]
                    ['event'], $label);
            self::assertSame('1000000',
                $meta['_regular_price'], "$label regular");
            if (null === $sale) {
                self::assertArrayNotHasKey('_sale_price',
                    $meta, "$label sale deleted");
            } else {
                self::assertSame($sale, $meta['_sale_price'],
                    "$label sale");
            }
            self::assertSame($price, $meta['_price'],
                "$label exact pre-save active _price");
            if (null === $from) {
                self::assertArrayNotHasKey(
                    '_sale_price_dates_from', $meta,
                    "$label dates-from deleted");
                self::assertArrayNotHasKey(
                    '_sale_price_dates_to', $meta,
                    "$label dates-to deleted");
            } else {
                self::assertSame((string) $from,
                    $meta['_sale_price_dates_from'],
                    "$label exact dates-from restored");
                self::assertSame((string) $to,
                    $meta['_sale_price_dates_to'],
                    "$label exact dates-to restored");
            }
            // QA §4 lock: revert-path lookup follows the
            // reverted meta (mutation disabling syncLookup
            // in revertPriceMeta turns this red).
            self::assertSame(
                ['min_price' => $price, 'max_price' => $price,
                 'onsale' => $onsale, 'product_id' => $id],
                $this->lastLookup(), "$label lookup exact");
            self::assertContains($id,
                $GLOBALS['jaam_r15_lookup_refresh_calls'],
                "$label lookup delegated to Woo store");
        }

        // Admin padded deep cut against a future sale:
        // trusted actor, edit stands, clear audit only,
        // no backstop revert.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedSimple(1460, '500000', '1000000',
            $now + 30 * $day, $now + 31 * $day);
        $meta = $this->paddedBatch(1460, [
            'regular_price' => '100000',
            'sale_price' => '50000',
        ], [
            '_regular_price' => '100000',
            '_sale_price' => '50000',
            '_price' => '100000',
            '_sale_price_dates_from' =>
                (string) ($now + 30 * $day),
            '_sale_price_dates_to' =>
                (string) ($now + 31 * $day),
        ]);
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates'],
            $this->surfaces(), 'admin audit-only clear');
        self::assertSame('100000', $meta['_regular_price'],
            'admin deep edit stands');
        self::assertSame('100000', $meta['_price']);

        // Seller allowed-band padded edit, future sale:
        // stands exact, no revert (Woo active price is
        // the new regular outside the window).
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedSimple(1470, '500000', '1000000',
            $now + 30 * $day, $now + 31 * $day);
        $meta = $this->paddedBatch(1470, [
            'regular_price' => '950000',
            'sale_price' => '475000',
        ], [
            '_regular_price' => '950000',
            '_sale_price' => '475000',
            '_price' => '950000',
            '_sale_price_dates_from' =>
                (string) ($now + 30 * $day),
            '_sale_price_dates_to' =>
                (string) ($now + 31 * $day),
        ]);
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates'],
            $this->surfaces(), 'allowed seller audit-only');
        self::assertSame('950000', $meta['_regular_price']);
        self::assertSame('950000', $meta['_price'],
            'allowed future-sale active price stands');
    }

    /* ---- 2. revert fallback is_on_sale parity ---- */

    public function testRevertFallbackSaleWindowParity(): void
    {
        $now = time();
        $day = 86400;
        // Snapshot without exact meta keys: active price
        // computed with Woo is_on_sale('edit') parity.
        // [id, regular, sale, from, to, _price or null, onsale]
        $cases = [
            [1480, 1000000, 500000, $now + $day,
             $now + 2 * $day, '1000000', 0],
            [1490, 1000000, 500000, $now - 2 * $day,
             $now - $day, '1000000', 0],
            [1500, 1000000, 500000, $now - $day,
             $now + $day, '500000', 1],
            [1510, 1000000, null, null, null, '1000000', 0],
            [1520, 1000000, 0, $now - $day, $now + $day,
             '0', 0],
            // Sale not below regular: not on sale, active
            // is regular; lookup onsale still 1 because
            // Woo lookup compares price == sale only.
            [1530, 500000, 500000, $now - $day,
             $now + $day, '500000', 1],
            // No regular: Woo writes regular ('') active.
            [1540, null, 500000, $now - $day, $now + $day,
             null, 0],
            // From-boundary: from == now is on sale.
            [1550, 1000000, 500000, $now, $now + $day,
             '500000', 1],
        ];
        foreach ($cases as [$id, $regular, $sale, $from,
                             $to, $price, $onsale]) {
            $this->seedSimple($id, '50000', '50000',
                $now + 60 * $day, $now + 61 * $day, '100000');
            RestDispatchGuard::revertPriceMeta($id, [
                'regular_price' => $regular,
                'sale_price' => $sale,
                'sale_date_from' => $from,
                'sale_date_to' => $to,
            ]);
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            if (null === $price) {
                self::assertArrayNotHasKey('_price', $meta,
                    "fallback id=$id no active price");
            } else {
                self::assertSame($price, $meta['_price'],
                    "fallback id=$id active _price");
            }
            if (null === $from) {
                self::assertArrayNotHasKey(
                    '_sale_price_dates_from', $meta);
            } else {
                self::assertSame((string) $from,
                    $meta['_sale_price_dates_from'],
                    "fallback id=$id dates restored");
            }
            self::assertSame($onsale,
                $this->lastLookup()['onsale'],
                "fallback id=$id lookup onsale");
            self::assertSame($price,
                $this->lastLookup()['min_price'],
                "fallback id=$id lookup min");
        }
    }

    /* ---- 3. all-stale resync, seller + admin ---- */

    /** @param string[]|string|null $rows @param int[] $children */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        ?array $visible = null): void
    {
        $product = new JaamR15aProduct($id);
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R15-TYPE'];
        if (null !== $rows) {
            $meta['_price'] = $rows;
        }
        $GLOBALS['jaam_test_post_meta'][$id] = $meta;
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'post_type' => 'product',
            'post_status' => 'publish', 'post_parent' => 0];
    }

    /** @param string[]|string $price */
    private function seedChild(int $id, string $postType,
        string $status, int $parent, array|string $price): void
    {
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'post_type' => $postType,
            'post_status' => $status, 'post_parent' => $parent];
        $GLOBALS['jaam_test_post_meta'][$id] = ['_price' => $price];
    }

    private function apply(int $id): array
    {
        RestDispatchGuard::bindTypeClear($id, true);
        RestDispatchGuard::applyTypeClear($id);
        $meta = $GLOBALS['jaam_test_post_meta'][$id];
        self::assertArrayNotHasKey('_regular_price', $meta);
        self::assertArrayNotHasKey('_sale_price', $meta);
        return $meta;
    }

    public function testAllStaleResyncSellerAdmin(): void
    {
        // [parent id, admin] — routine save after repricing.
        foreach ([[1560, false], [1570, true]] as
                 [$id, $admin]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $label = $admin ? 'admin' : 'seller';
            // Single-child grouped, only child repriced
            // 900000 -> 1000000: all-stale resync exact.
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '1000000');
            $meta = $this->apply($id);
            self::assertSame(['1000000', '1000000'],
                $meta['_price'],
                "$label single-child all-stale resync");
            self::assertSame([], $this->auditRows,
                "$label routine save zero audit");
            self::assertSame(
                ['min_price' => '1000000',
                 'max_price' => '1000000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$label lookup exact");
            // Both grouped children repriced.
            $this->seedParent($id, 'grouped',
                ['900000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '1000000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '1100000');
            $meta = $this->apply($id);
            self::assertSame(['1000000', '1100000'],
                $meta['_price'],
                "$label both-children all-stale resync");
            // All variations repriced.
            $this->seedParent($id, 'variable',
                ['900000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product_variation',
                'publish', $id, '1000000');
            $this->seedChild($id + 2, 'product_variation',
                'publish', $id, '1100000');
            $meta = $this->apply($id);
            self::assertSame(['1000000', '1100000'],
                $meta['_price'],
                "$label all-variations all-stale resync");
            self::assertSame([], $this->auditRows,
                "$label still zero audit");
        }

        // Conversion poison beside legit children resyncs
        // exact validated (poison never stands).
        $this->seedParent(1580, 'grouped', ['50000'],
            [1581, 1582]);
        $this->seedChild(1581, 'product', 'publish', 0, '900000');
        $this->seedChild(1582, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1580);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'grouped conversion poison resyncs exact');
        $this->seedParent(1590, 'variable', ['50000'],
            [1591, 1592], [1591]);
        $this->seedChild(1591, 'product_variation',
            'publish', 1590, '900000');
        $this->seedChild(1592, 'product_variation',
            'private', 1590, '50000');
        $meta = $this->apply(1590);
        self::assertSame(['900000'], $meta['_price'],
            'variable conversion poison resyncs visible');

        // Empty validated rows purge (no priced validated
        // child), lookup null/null.
        $this->seedParent(1600, 'grouped',
            ['50000', '50000'], [1601]);
        $this->seedChild(1601, 'product', 'draft', 0, '50000');
        $meta = $this->apply(1600);
        self::assertArrayNotHasKey('_price', $meta,
            'draft-only grouped purges');
        self::assertSame(
            ['min_price' => null, 'max_price' => null,
             'onsale' => 0, 'product_id' => 1600],
            $this->lastLookup(), 'purge lookup null');
        $this->seedParent(1610, 'variable', ['50000'],
            [1611], []);
        $this->seedChild(1611, 'product_variation',
            'private', 1610, '50000');
        $meta = $this->apply(1610);
        self::assertArrayNotHasKey('_price', $meta,
            'private-only variable purges');
        self::assertSame(null,
            $this->lastLookup()['min_price']);
    }

    /* ---- 4. syncLookup delegate / fallback ---- */

    public function testSyncLookupZeroSaleMissingRowFallback(): void
    {
        // Delegate: zero sale is never onsale (Woo parity),
        // replace writes the row, no hand update.
        $this->seedSimple(1620, '0', '0', null, null);
        RestDispatchGuard::syncLookup(1620);
        self::assertSame([1620],
            $GLOBALS['jaam_r15_lookup_refresh_calls']);
        self::assertSame(
            ['product_id' => 1620, 'min_price' => '0',
             'max_price' => '0', 'onsale' => 0],
            $GLOBALS['jaam_r15_lookup_replaces'][0],
            'zero-sale lookup onsale=0 via Woo delegate');
        self::assertSame(0,
            $this->lastLookup()['onsale']);

        // Delegate missing row + truthful cache: cache is
        // deleted first, so Woo's cache-equality skip
        // cannot leave the missing DB row missing.
        $this->seedSimple(1630, '500000', '500000',
            null, null);
        $GLOBALS['jaam_r3c_cache']['object_1630']
            ['lookup_table'] = [
                'product_id' => 1630,
                'min_price' => '500000',
                'max_price' => '500000', 'onsale' => 1];
        $before = count($GLOBALS['jaam_r15_lookup_replaces']);
        RestDispatchGuard::syncLookup(1630);
        self::assertSame($before + 1,
            count($GLOBALS['jaam_r15_lookup_replaces']),
            'missing lookup row created via replace');
        self::assertSame(1, $this->lastLookup()['onsale']);

        // Fallback (store not callable): zero-sale parity
        // hand-write, missing row inserted.
        $GLOBALS['jaam_r15_lookup_callable'] = false;
        $this->seedSimple(1640, '0', '0', null, null);
        $GLOBALS['wpdb']->lookupMissing = [1640];
        RestDispatchGuard::syncLookup(1640);
        self::assertSame(
            ['min_price' => '0', 'max_price' => '0',
             'onsale' => 0, 'product_id' => 1640],
            $this->lastLookup(),
            'fallback zero-sale onsale=0');
        self::assertSame(
            [['product_id' => 1640, 'min_price' => '0',
              'max_price' => '0', 'onsale' => 0]],
            $GLOBALS['wpdb']->lookupInserts,
            'fallback missing lookup row inserted');

        // Empty rows: hand-written null/null even when the
        // Woo store is callable (Woo min/max=false is not
        // the proven null filter semantics); missing row
        // inserted with nulls.
        $GLOBALS['jaam_r15_lookup_callable'] = true;
        $this->seedSimple(1650, null, '1000000', null, null);
        unset($GLOBALS['jaam_test_post_meta'][1650]['_price']);
        $GLOBALS['wpdb']->lookupMissing = [1650];
        $calls = count(
            $GLOBALS['jaam_r15_lookup_refresh_calls']);
        RestDispatchGuard::syncLookup(1650);
        self::assertSame($calls, count(
            $GLOBALS['jaam_r15_lookup_refresh_calls']),
            'empty rows do not delegate');
        self::assertSame(
            ['min_price' => null, 'max_price' => null,
             'onsale' => 0, 'product_id' => 1650],
            $this->lastLookup(), 'empty lookup null/null');
        self::assertSame(
            ['product_id' => 1650, 'min_price' => null,
             'max_price' => null, 'onsale' => 0],
            $GLOBALS['wpdb']->lookupInserts[1],
            'empty missing lookup row inserted null');

        // Delegate throws: parity hand-write still lands.
        $GLOBALS['jaam_r15_lookup_throw'] = true;
        $this->seedSimple(1660, '500000', '500000',
            null, null);
        RestDispatchGuard::syncLookup(1660);
        self::assertSame(
            ['min_price' => '500000',
             'max_price' => '500000', 'onsale' => 1,
             'product_id' => 1660],
            $this->lastLookup(),
            'delegate failure falls back exact');
    }
}
