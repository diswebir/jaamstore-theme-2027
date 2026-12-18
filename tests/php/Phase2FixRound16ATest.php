<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 16, agent A (core):
 * audit-round-16 synthesis A items.
 *
 * - Padded dates-only sale activation (security §3.1,
 *   seller NO): a padded/over-judged REST type is judged
 *   pre-insert as a type-clear with null bounds, Woo does
 *   not convert it and writes the posted sale dates, and
 *   the post-save backstop re-judged only on a price
 *   diff. recordProductRest now triggers on a sale-date
 *   diff too (RestDispatchGuard::reviewPostSaveRest):
 *   saleDateDecision(final prices, snapshot bounds, final
 *   bounds) with exact revert + one rejection. Future->
 *   past, expired->extend, null-clear and allowed-
 *   regular+dates seller shapes revert exact; admin
 *   stands; no-type/Tehran controls still refuse
 *   pre-insert; confirm-band/shrink stand.
 * - Empty-row grouped heal (merchant §4): draft-only
 *   child purge -> publish child -> routine parent save
 *   queues the empty-row sync heal (form + REST) and
 *   apply writes exact validated rows + lookup, zero
 *   audit; variable empty heals the same; empty
 *   validated rows stay empty (no invented price);
 *   conversion poison resync unchanged.
 * - Exact sale-date string restore lock (QA §4 M7):
 *   non-canonical persisted date meta restores verbatim,
 *   so ignoring/removing the exact snapshot turns red.
 */

use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r16a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r16a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r16a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r16a_src . '/*/*.php') as $jaam_r16a_file) {
    require_once $jaam_r16a_file;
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
final class JaamR16LookupStore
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
                ??= new JaamR16LookupStore();
        }
    }
}

final class JaamR16aRequest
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

final class JaamR16aProduct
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
final class JaamR16aWpdb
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


final class Phase2FixRound16ATest extends TestCase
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
                  'jaam_d_products_handler',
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
        // r19 QA isolation: never inherit a leaked
        // wc_get_products handler from an earlier suite
        // (seed 42424242: FixRound4C handler vs heal).
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_r3c_cache'] = [];
        // Shared lookup-store globals (r15 harness defines
        // WC_Data_Store first in a full-suite load).
        $GLOBALS['jaam_r15_lookup_callable'] = true;
        $GLOBALS['jaam_r15_lookup_throw'] = false;
        $GLOBALS['jaam_r15_lookup_refresh_calls'] = [];
        $GLOBALS['jaam_r15_lookup_replaces'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR16aWpdb();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(1700, 1999) as $id) {
            RestDispatchGuard::clearTypeClear($id);
            RestDispatchGuard::bindSyncHeal($id, false);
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
        // Never restore a leaked handler (r19 QA).
        $GLOBALS['jaam_d_products_handler'] = null;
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

    private function lastLookup(): array
    {
        $updates = $GLOBALS['wpdb']->lookupUpdates;
        self::assertNotSame([], $updates, 'lookup was written');
        return $updates[count($updates) - 1];
    }

    private function seedSimple(int $id, ?string $sale,
        string $price, ?int $from, ?int $to,
        string $regular = '1000000'): JaamR16aProduct
    {
        $product = new JaamR16aProduct($id, $regular, $sale ?? '');
        $product->price = $price;
        $product->from = $from;
        $product->to = $to;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        $meta = ['_regular_price' => $regular,
            '_price' => $price, '_sku' => 'R16-' . $id];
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
     * REST batch save: guard judges, Woo simple fallback
     * writes $wooMeta (padded type does not convert),
     * post-save record reviews. Returns final meta.
     *
     * @param array<string,mixed> $params
     * @param array<string,string> $wooMeta
     */
    private function restSave(int $id, array $params,
        array $wooMeta): array
    {
        $product = $GLOBALS['jaam_d_products'][$id];
        $prepared = clone $product;
        $request = new JaamR16aRequest(
            '/wc/v3/products/batch', ['id' => $id] + $params);
        $result = PricingHooks::guardProductRest(
            $prepared, $request);
        self::assertNotInstanceOf('WP_Error', $result,
            'guard judged, not refused');
        $product->regular = $wooMeta['_regular_price'] ?? '';
        $product->sale = $wooMeta['_sale_price'] ?? '';
        $product->price = $wooMeta['_price'] ?? '';
        $product->from = isset($wooMeta['_sale_price_dates_from'])
            ? (int) $wooMeta['_sale_price_dates_from'] : null;
        $product->to = isset($wooMeta['_sale_price_dates_to'])
            ? (int) $wooMeta['_sale_price_dates_to'] : null;
        $GLOBALS['jaam_test_post_meta'][$id] =
            $wooMeta + ['_sku' => 'R16-' . $id];
        PricingHooks::recordProductRest($prepared, $request);
        return $GLOBALS['jaam_test_post_meta'][$id];
    }

    /* ---- 1. padded dates-only activation ---- */

    public function testPaddedDatesOnlyActivationRevertsExact(): void
    {
        $now = time();
        $day = 86400;
        // [label, type, seed from, seed to, params, woo meta]
        // Seed regular 1000000 / sale 500000 (50% gap),
        // active _price regular outside the window.
        $shapes = [
            ['future->past', ' variable',
             $now + 30 * $day, $now + 31 * $day,
             ['date_on_sale_from_gmt' =>
                 gmdate('Y-m-d\TH:i:s', $now - $day)],
             ['_regular_price' => '1000000',
              '_sale_price' => '500000', '_price' => '500000',
              '_sale_price_dates_from' => (string) ($now - $day),
              '_sale_price_dates_to' =>
                  (string) ($now + 31 * $day)]],
            ['expired->extend', 'variable.',
             $now - 31 * $day, $now - 30 * $day,
             ['date_on_sale_to_gmt' =>
                 gmdate('Y-m-d\TH:i:s', $now + 30 * $day)],
             ['_regular_price' => '1000000',
              '_sale_price' => '500000', '_price' => '500000',
              '_sale_price_dates_from' =>
                  (string) ($now - 31 * $day),
              '_sale_price_dates_to' =>
                  (string) ($now + 30 * $day)]],
            ['null-clear', ' grouped',
             $now + 30 * $day, $now + 31 * $day,
             ['date_on_sale_from' => '', 'date_on_sale_to' => ''],
             ['_regular_price' => '1000000',
              '_sale_price' => '500000', '_price' => '500000']],
            ['allowed-regular+dates', ' variable',
             $now + 30 * $day, $now + 31 * $day,
             ['regular_price' => '950000',
              'date_on_sale_from_gmt' =>
                  gmdate('Y-m-d\TH:i:s', $now - $day)],
             ['_regular_price' => '950000',
              '_sale_price' => '500000', '_price' => '500000',
              '_sale_price_dates_from' => (string) ($now - $day),
              '_sale_price_dates_to' =>
                  (string) ($now + 31 * $day)]],
        ];
        $id = 1700;
        foreach ($shapes as [$label, $type, $from, $to,
                             $params, $wooMeta]) {
            foreach ([false, true] as $admin) {
                $id += 10;
                $this->auditRows = [];
                $this->setSellerCaps();
                if ($admin) {
                    $this->makeAdmin();
                }
                $who = ($admin ? 'admin' : 'seller')
                    . " padded $label";
                $this->seedSimple($id, '500000', '1000000',
                    $from, $to);
                $meta = $this->restSave($id,
                    ['type' => $type] + $params, $wooMeta);
                if ($admin) {
                    // Trusted actor: activation stands,
                    // type-clear audit pair, no rejection.
                    self::assertSame(
                        ['rest_type_clear',
                         'rest_type_clear_dates'],
                        $this->surfaces(), "$who audit-only");
                    foreach ($wooMeta as $key => $value) {
                        self::assertSame($value, $meta[$key],
                            "$who $key stands");
                    }
                    if ('null-clear' === $label) {
                        self::assertArrayNotHasKey(
                            '_sale_price_dates_from', $meta,
                            "$who window cleared stands");
                    }
                    continue;
                }
                // Seller: exact snapshot revert, one
                // rejection, lookup back to regular.
                self::assertSame(
                    ['rest_type_clear', 'rest_type_clear_dates',
                     'rest_post_save'],
                    $this->surfaces(), "$who audit");
                $rejection = $this->auditRows[2];
                self::assertSame('price_single_rejected',
                    $rejection['event'], $who);
                self::assertContains(
                    'sale_date_effective_price_cut',
                    $rejection['details']['reasons'], $who);
                self::assertSame('1000000',
                    $meta['_regular_price'], "$who regular");
                self::assertSame('500000', $meta['_sale_price'],
                    "$who sale");
                self::assertSame('1000000', $meta['_price'],
                    "$who sale not activated");
                self::assertSame((string) $from,
                    $meta['_sale_price_dates_from'],
                    "$who dates-from exact");
                self::assertSame((string) $to,
                    $meta['_sale_price_dates_to'],
                    "$who dates-to exact");
                self::assertSame(
                    ['min_price' => '1000000',
                     'max_price' => '1000000', 'onsale' => 0,
                     'product_id' => $id],
                    $this->lastLookup(), "$who lookup exact");
            }
        }
    }

    public function testDatesOnlyControlsNoTypeTehranConfirmShrink(): void
    {
        $now = time();
        $day = 86400;
        $from = $now + 30 * $day;
        $to = $now + 31 * $day;

        // No-type control: identical future->past move
        // refuses pre-insert, meta untouched.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->seedSimple(1800, '500000',
            '1000000', $from, $to);
        $result = PricingHooks::guardProductRest($product,
            new JaamR16aRequest('/wc/v3/products/batch', [
                'id' => 1800,
                'date_on_sale_from_gmt' =>
                    gmdate('Y-m-d\TH:i:s', $now - $day)]));
        self::assertInstanceOf('WP_Error', $result,
            'no-type dates-only refused pre-insert');
        self::assertSame(['rest_sale_dates'],
            $this->surfaces());
        self::assertContains('sale_date_effective_price_cut',
            $this->auditRows[0]['details']['reasons']);
        self::assertSame((string) $from,
            $GLOBALS['jaam_test_post_meta'][1800]
                ['_sale_price_dates_from']);

        // Tehran local-bound control: wall-clock bound in
        // Asia/Tehran activating the future sale refuses
        // pre-insert (site-tz judging where consulted).
        $this->auditRows = [];
        $product = $this->seedSimple(1810, '500000',
            '1000000', $from, $to);
        $tehran = new DateTimeImmutable('@' . ($now - $day));
        $local = $tehran->setTimezone(
            new DateTimeZone('Asia/Tehran'))
            ->format('Y-m-d\TH:i:s');
        $result = PricingHooks::guardProductRest($product,
            new JaamR16aRequest('/wc/v3/products/batch', [
                'id' => 1810, 'date_on_sale_from' => $local]));
        self::assertInstanceOf('WP_Error', $result,
            'Tehran local dates-only refused pre-insert');
        self::assertSame(['rest_sale_dates'],
            $this->surfaces());
        self::assertSame((string) $from,
            $GLOBALS['jaam_test_post_meta'][1810]
                ['_sale_price_dates_from']);

        // Confirm band (15% gap): padded dates-only
        // without second confirm reverts; with confirm +
        // reason it stands. No blanket date-diff revert.
        foreach ([[1820, false], [1830, true]] as
                 [$id, $confirmed]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            $this->seedSimple($id, '850000', '1000000',
                $from, $to);
            $params = ['type' => ' variable',
                'date_on_sale_from_gmt' =>
                    gmdate('Y-m-d\TH:i:s', $now - $day)];
            if ($confirmed) {
                $params['jaam_price_second_confirm'] = '1';
                $params['jaam_price_change_reason'] =
                    'فروش مناسبتی با تأیید دوم';
            }
            $meta = $this->restSave($id, $params, [
                '_regular_price' => '1000000',
                '_sale_price' => '850000', '_price' => '850000',
                '_sale_price_dates_from' =>
                    (string) ($now - $day),
                '_sale_price_dates_to' => (string) $to]);
            if ($confirmed) {
                self::assertSame(
                    ['rest_type_clear', 'rest_type_clear_dates'],
                    $this->surfaces(), 'confirmed band stands');
                self::assertSame('850000', $meta['_price']);
                self::assertSame((string) ($now - $day),
                    $meta['_sale_price_dates_from']);
            } else {
                self::assertSame(
                    ['rest_type_clear', 'rest_type_clear_dates',
                     'rest_post_save'],
                    $this->surfaces(), 'unconfirmed band reverts');
                self::assertContains('second_confirm_required',
                    $this->auditRows[2]['details']['reasons']);
                self::assertSame('1000000', $meta['_price']);
                self::assertSame((string) $from,
                    $meta['_sale_price_dates_from']);
            }
        }

        // Shrink/delay: padded dates-only delaying the
        // from-bound (to-bound unchanged) stands, no
        // rejection. (Delaying both bounds extends the
        // to-bound, which is an expansion by policy.)
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedSimple(1840, '500000', '1000000',
            $from, $to);
        $meta = $this->restSave(1840, [
            'type' => ' variable',
            'date_on_sale_from_gmt' =>
                gmdate('Y-m-d\TH:i:s', $from + 3600),
        ], [
            '_regular_price' => '1000000',
            '_sale_price' => '500000', '_price' => '1000000',
            '_sale_price_dates_from' => (string) ($from + 3600),
            '_sale_price_dates_to' => (string) $to]);
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates'],
            $this->surfaces(), 'delayed window stands');
        self::assertSame((string) ($from + 3600),
            $meta['_sale_price_dates_from']);
        self::assertSame('1000000', $meta['_price']);
    }

    /* ---- 3. exact sale-date string restore (QA M7) ---- */

    public function testExactSaleDateStringRestoreNonCanonical(): void
    {
        $now = time();
        $day = 86400;
        $from = $now + 30 * $day;
        $to = $now + 31 * $day;
        $this->auditRows = [];
        $this->setSellerCaps();
        // Non-canonical persisted strings: leading-zero
        // from, decimal to, decimal active _price. The
        // numeric fallback would write canonical epoch
        // strings, so ignoring/removing the exact snapshot
        // meta (QA mutation M7) turns this red.
        $this->seedSimple(1850, '500000', '1000000.00',
            $from, $to);
        $GLOBALS['jaam_test_post_meta'][1850]
            ['_sale_price_dates_from'] = '0' . $from;
        $GLOBALS['jaam_test_post_meta'][1850]
            ['_sale_price_dates_to'] = $to . '.00';
        $meta = $this->restSave(1850, [
            'type' => ' variable',
            'date_on_sale_from_gmt' =>
                gmdate('Y-m-d\TH:i:s', $now - $day),
        ], [
            '_regular_price' => '1000000',
            '_sale_price' => '500000', '_price' => '500000',
            '_sale_price_dates_from' => (string) ($now - $day),
            '_sale_price_dates_to' => (string) $to]);
        self::assertSame('0' . $from,
            $meta['_sale_price_dates_from'],
            'exact non-canonical from string restored');
        self::assertSame($to . '.00',
            $meta['_sale_price_dates_to'],
            'exact non-canonical to string restored');
        self::assertSame('1000000.00', $meta['_price'],
            'exact active _price string restored');
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates',
             'rest_post_save'],
            $this->surfaces());
    }

    /* ---- 2. empty-row grouped/variable heal ---- */

    /** @param string[]|string|null $rows @param int[] $children */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        ?array $visible = null, bool $retained = false): void
    {
        $product = new JaamR16aProduct($id, '', '');
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $product->price = is_array($rows)
            ? ($rows[0] ?? '') : (string) ($rows ?? '');
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_sku' => 'R16-' . $id,
            '_children' => $children];
        if ($retained) {
            $meta['_regular_price'] = '1000000';
            $meta['_sale_price'] = '500000';
            $meta['_sale_price_dates_from'] = '1799569800';
            $meta['_sale_price_dates_to'] = '1800433800';
            $product->regular = '1000000';
            $product->sale = '500000';
            $product->from = 1799569800;
            $product->to = 1800433800;
        }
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

    /**
     * Routine classic-form parent save (title edit):
     * guard queues, Woo save changes no price meta,
     * record applies. Returns final meta.
     */
    private function routineFormSave(int $id, string $type): array
    {
        $_POST = ['product-type' => $type,
            'post_title' => 'محصول آزمایشی',
            '_regular_price' => '', '_sale_price' => '',
            '_sale_price_dates_from' => '',
            '_sale_price_dates_to' => '',
            '_sku' => 'R16-' . $id];
        self::assertTrue(
            PricingHooks::guardSinglePrice($id),
            "routine form guard id=$id");
        PricingHooks::recordSinglePrice($id);
        $_POST = [];
        return $GLOBALS['jaam_test_post_meta'][$id];
    }

    public function testEmptyRowGroupedHealDraftPublishRoutine(): void
    {
        foreach ([[1860, false], [1870, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            // Grouped parent, only child draft: Woo wrote
            // rows [900000,900000] on children save.
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1]);
            $this->seedChild($id + 1, 'product',
                'draft', 0, '900000');
            // Routine save purges truthfully (draft child
            // not viewable/buyable), lookup null.
            $this->auditRows = [];
            $meta = $this->routineFormSave($id, 'grouped');
            self::assertArrayNotHasKey('_price', $meta,
                "$who draft-only grouped purges");
            self::assertSame(
                ['min_price' => null, 'max_price' => null,
                 'onsale' => 0, 'product_id' => $id],
                $this->lastLookup(), "$who purge lookup null");
            // Publish the child; publishing does not sync
            // the grouped parent in Woo.
            $GLOBALS['jaam_test_posts'][$id + 1]
                ->post_status = 'publish';
            // Routine parent save heals exact rows/lookup,
            // zero audit.
            $this->auditRows = [];
            $meta = $this->routineFormSave($id, 'grouped');
            self::assertSame(['900000', '900000'],
                $meta['_price'],
                "$who publish+routine heal exact rows");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '900000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who heal lookup exact");
            self::assertSame([], $this->auditRows,
                "$who routine heal zero audit");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who heal queue consumed");
        }

        // REST routine save (title only, no type/price/
        // date keys) on a persisted grouped empty-row
        // parent queues and heals the same way.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(1880, 'grouped', null, [1881, 1882]);
        $this->seedChild(1881, 'product', 'publish', 0, '900000');
        $this->seedChild(1882, 'product', 'publish', 0, '950000');
        $product = $GLOBALS['jaam_d_products'][1880];
        $request = new JaamR16aRequest(
            '/wc/v3/products/batch',
            ['id' => 1880, 'name' => 'عنوان تازه']);
        $result = PricingHooks::guardProductRest(
            clone $product, $request);
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertContains(1880,
            RestDispatchGuard::pendingSyncHealIds(),
            'REST routine queues heal');
        PricingHooks::recordProductRest($product, $request);
        $meta = $GLOBALS['jaam_test_post_meta'][1880];
        self::assertSame(['900000', '950000'], $meta['_price'],
            'REST routine heal exact rows');
        self::assertSame(
            ['min_price' => '900000', 'max_price' => '950000',
             'onsale' => 0, 'product_id' => 1880],
            $this->lastLookup(), 'REST heal lookup exact');
        self::assertSame([], $this->auditRows,
            'REST routine heal zero audit');
    }

    public function testEmptyRowVariableHealAndEmptyValidated(): void
    {
        // Variable empty rows beside published variations
        // heal distinct visible rows, seller + admin.
        foreach ([[1890, false], [1900, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'variable', null,
                [$id + 1, $id + 2], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product_variation',
                'publish', $id, '900000');
            $this->seedChild($id + 2, 'product_variation',
                'publish', $id, '950000');
            $meta = $this->routineFormSave($id, 'variable');
            self::assertSame(['900000', '950000'],
                $meta['_price'],
                "$who variable empty heal exact rows");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '950000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who variable lookup");
            self::assertSame([], $this->auditRows,
                "$who variable heal zero audit");
        }

        // Empty validated stays empty, no invented price,
        // no lookup write, zero audit: grouped draft-only
        // and variable private-only empty-row parents.
        $this->setSellerCaps();
        $this->seedParent(1910, 'grouped', null, [1911]);
        $this->seedChild(1911, 'product', 'draft', 0, '900000');
        $this->auditRows = [];
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        $meta = $this->routineFormSave(1910, 'grouped');
        self::assertArrayNotHasKey('_price', $meta,
            'draft-only empty validated stays empty');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'empty validated: no lookup write');
        self::assertSame([], $this->auditRows);

        $this->seedParent(1920, 'variable', null, [1921], []);
        $this->seedChild(1921, 'product_variation',
            'private', 1920, '900000');
        $this->auditRows = [];
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        $meta = $this->routineFormSave(1920, 'variable');
        self::assertArrayNotHasKey('_price', $meta,
            'private-only empty validated stays empty');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates));
        self::assertSame([], $this->auditRows);

        // Children-change in the same routine save: Woo's
        // raw grouped sync writes the draft child's row
        // into the empty parent; the heal re-proves rows
        // and purges to empty validated + lookup null.
        $this->seedParent(1925, 'grouped', null, [1926]);
        $this->seedChild(1926, 'product', 'draft', 0, '900000');
        $this->auditRows = [];
        $_POST = ['product-type' => 'grouped',
            'post_title' => 'محصول آزمایشی',
            '_regular_price' => '', '_sale_price' => '',
            '_sale_price_dates_from' => '',
            '_sale_price_dates_to' => '', '_sku' => 'R16-1925'];
        self::assertTrue(PricingHooks::guardSinglePrice(1925));
        self::assertContains(1925,
            RestDispatchGuard::pendingSyncHealIds());
        $GLOBALS['jaam_test_post_meta'][1925]['_price'] =
            ['900000', '900000']; // Woo raw grouped sync
        PricingHooks::recordSinglePrice(1925);
        $_POST = [];
        self::assertArrayNotHasKey('_price',
            $GLOBALS['jaam_test_post_meta'][1925],
            'draft row written by Woo sync purged by heal');
        self::assertSame(
            ['min_price' => null, 'max_price' => null,
             'onsale' => 0, 'product_id' => 1925],
            $this->lastLookup(), 'draft-row purge lookup null');
        self::assertSame([], $this->auditRows);

        // Heal drops when the final type stayed simple
        // (padded REST spelling Woo fell back from):
        // queued heal consumed, no rows invented.
        $this->seedSimple(1930, null, '', null, null, '');
        unset($GLOBALS['jaam_test_post_meta'][1930]['_price'],
            $GLOBALS['jaam_test_post_meta'][1930]['_regular_price']);
        RestDispatchGuard::bindSyncHeal(1930, true);
        RestDispatchGuard::applySyncHeal(1930);
        self::assertArrayNotHasKey('_price',
            $GLOBALS['jaam_test_post_meta'][1930],
            'simple final type: heal dropped');
        self::assertNotContains(1930,
            RestDispatchGuard::pendingSyncHealIds());
    }

    public function testConversionPoisonAndRetainedEmptyHeal(): void
    {
        $this->setSellerCaps();
        // Conversion poison unchanged: stored poison row
        // beside legit grouped children resyncs exact
        // validated, retained meta purged.
        $this->seedParent(1940, 'grouped', ['50000'],
            [1941, 1942], null, true);
        $this->seedChild(1941, 'product', 'publish', 0, '900000');
        $this->seedChild(1942, 'product', 'publish', 0, '950000');
        RestDispatchGuard::bindTypeClear(1940, true);
        RestDispatchGuard::applyTypeClear(1940);
        $meta = $GLOBALS['jaam_test_post_meta'][1940];
        self::assertSame(['900000', '950000'], $meta['_price'],
            'conversion poison resyncs exact, never stands');
        self::assertArrayNotHasKey('_regular_price', $meta);
        self::assertArrayNotHasKey('_sale_price', $meta);
        self::assertSame(
            ['min_price' => '900000', 'max_price' => '950000',
             'onsale' => 0, 'product_id' => 1940],
            $this->lastLookup(), 'poison resync lookup exact');

        // Empty stored rows + retained meta (type-clear
        // queue): purge retained, heal validated rows.
        $this->seedParent(1950, 'variable', null,
            [1951], [1951], true);
        $this->seedChild(1951, 'product_variation',
            'publish', 1950, '900000');
        RestDispatchGuard::bindTypeClear(1950, true);
        RestDispatchGuard::applyTypeClear(1950);
        $meta = $GLOBALS['jaam_test_post_meta'][1950];
        self::assertSame(['900000'], $meta['_price'],
            'retained empty-row parent heals validated');
        self::assertArrayNotHasKey('_regular_price', $meta);
        self::assertArrayNotHasKey(
            '_sale_price_dates_from', $meta);
        self::assertSame('900000',
            $this->lastLookup()['min_price']);
    }
}
