<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 17, agent A (core):
 * audit-round-17 synthesis A items.
 *
 * - Unified grouped/variable sync queue on EVERY named
 *   surface (form, REST, quick-edit, bulk-edit) whenever
 *   posted-or-persisted type is grouped/variable, applied
 *   via validated applySyncedPrice; retained-meta purge
 *   stays on the type-clear queue. Quick/bulk bind +
 *   shutdown record in all branches (title/status, bulk
 *   non-price, bulk/quick price-refused); no-type REST
 *   routine save of a persisted parent resyncs (wp-woo
 *   P1 grouped_products draft child, P4 variable stale).
 * - SEO perf guards: explicit-simple fast reject (zero
 *   productType taxonomy read), sync queue consumed when
 *   same-save type-clear applied (no double child scan),
 *   child meta prime only for validated children.
 * - QA witness gaps: form no-price-surface bind,
 *   persisted-type check, heal final-type re-proof,
 *   post-save price-decision second-confirm — each with
 *   a distinct assertion a mutation turns red.
 */

use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\RestSaleDates;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r17a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r17a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r17a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r17a_src . '/*/*.php') as $jaam_r17a_file) {
    require_once $jaam_r17a_file;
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
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_r17_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('do_action')) {
    function do_action(string $tag, ...$args): void
    {
        $GLOBALS['jaam_r17_did_action'][] = $tag;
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
final class JaamR17LookupStore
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
                ??= new JaamR17LookupStore();
        }
    }
}

final class JaamR17aRequest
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

final class JaamR17aProduct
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
final class JaamR17aWpdb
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


final class Phase2FixRound17ATest extends TestCase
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
                  'jaam_r15_lookup_replaces',
                  'jaam_r14_meta_prime_chunks',
                  'jaam_r14_post_prime_chunks',
                  'jaam_r17_term_reads', 'wpdb'] as $key) {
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
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR17aWpdb();
        $this->resetBulkState();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(2000, 2999) as $id) {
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
    }

    /** Fresh-request simulation for per-request statics. */
    private function resetBulkState(): void
    {
        $prop = new ReflectionProperty(
            PricingHooks::class, 'bulkPriceDecided');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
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

    /**
     * Shutdown registry snapshot across the stub shapes
     * other suites may have defined first (jaam_a_hooks
     * entries are [callback, priority, args]; the rest are
     * bare callbacks). Firing uses ONE registry — the
     * first with new entries — so a callback mirrored
     * into two registries never fires twice.
     *
     * @return array<string,int>
     */
    private function shutdownSnapshot(): array
    {
        $snap = [];
        foreach (['jaam_a_hooks', 'jaam_r17_hooks',
                  'jaam_panel_test_hooks', 'jaam_test_hooks']
                 as $key) {
            $snap[$key] = count(
                $GLOBALS[$key]['shutdown'] ?? []);
        }
        return $snap;
    }

    /** @param array<string,int> $snap */
    private function fireShutdown(array $snap): int
    {
        foreach (['jaam_a_hooks', 'jaam_r17_hooks',
                  'jaam_panel_test_hooks', 'jaam_test_hooks']
                 as $key) {
            $entries = array_slice(
                $GLOBALS[$key]['shutdown'] ?? [],
                $snap[$key] ?? 0);
            if ([] === $entries) {
                continue;
            }
            foreach ($entries as $entry) {
                $callback = is_array($entry)
                    ? $entry[0] : $entry;
                $callback();
            }
            return count($entries);
        }
        return 0;
    }

    private function seedSimple(int $id, ?string $sale,
        string $price, ?int $from, ?int $to,
        string $regular = '1000000'): JaamR17aProduct
    {
        $product = new JaamR17aProduct($id, $regular, $sale ?? '');
        $product->price = $price;
        $product->from = $from;
        $product->to = $to;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        $meta = ['_regular_price' => $regular,
            '_price' => $price, '_sku' => 'R17-' . $id];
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

    /** @param string[]|string|null $rows @param int[] $children */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        ?array $visible = null, bool $retained = false): void
    {
        $product = new JaamR17aProduct($id, '', '');
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $product->price = is_array($rows)
            ? ($rows[0] ?? '') : (string) ($rows ?? '');
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_sku' => 'R17-' . $id,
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
     * REST save: guard judges, $woo applies Woo's writes,
     * record reviews/applies queues. Returns final meta.
     *
     * @param array<string,mixed> $params
     */
    private function restSave(int $id, array $params,
        ?callable $woo = null): array
    {
        $product = $GLOBALS['jaam_d_products'][$id];
        $request = new JaamR17aRequest(
            '/wc/v3/products/' . $id, ['id' => $id] + $params);
        $result = PricingHooks::guardProductRest(
            clone $product, $request);
        self::assertNotInstanceOf('WP_Error', $result,
            "REST guard judged, not refused id=$id");
        if (null !== $woo) {
            $woo();
        }
        PricingHooks::recordProductRest($product, $request);
        return $GLOBALS['jaam_test_post_meta'][$id];
    }

    /**
     * Quick/bulk guard + simulated Woo save (no price meta
     * change unless $woo mutates it) + shutdown record.
     *
     * @param array<string,mixed> $request
     * @return array{0:bool,1:int} guard result, shutdown fired
     */
    private function quickBulkSave(int $id, array $request,
        ?callable $woo = null): array
    {
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $request;
        $_POST = $request;
        $ok = PricingHooks::guardBulkQuickEditPrice($id,
            (object) ['post_type' => 'product']);
        if (null !== $woo) {
            $woo();
        }
        $fired = $this->fireShutdown($snap);
        $_REQUEST = $_POST = [];
        return [$ok, $fired];
    }

    /* ---- 1. wp-woo P1: no-type grouped_products ---- */

    public function testRestNoTypeGroupedProductsDraftChildP1(): void
    {
        foreach ([[2100, false], [2110, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            // Grouped parent, published 900k/950k, exact rows.
            $this->seedParent($id, 'grouped',
                ['900000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 3, 'product',
                'draft', 0, '50000');
            // Seller/admin PUT grouped_products incl. draft
            // 50k, NO type key: Woo raw grouped sync writes
            // ["50000","950000"] + lookup min 50000.
            $meta = $this->restSave($id, [
                'grouped_products' =>
                    [$id + 1, $id + 2, $id + 3],
            ], function () use ($id): void {
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_children'] = [$id + 1, $id + 2, $id + 3];
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'] = ['50000', '950000'];
                $GLOBALS['jaam_d_products'][$id]->children =
                    [$id + 1, $id + 2, $id + 3];
            });
            self::assertSame(['900000', '950000'],
                $meta['_price'],
                "$who P1 draft price never stands");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '950000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who P1 lookup exact");
            self::assertSame([], $this->auditRows,
                "$who P1 zero audit (heal semantics)");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who P1 sync queue consumed");
        }

        // Type-posted control (wp-woo P2) unchanged: exact
        // rows/lookup, zero audit on null bounds, sync
        // entry is consumed by the type-clear apply — one
        // child scan, not two (prime chunks single).
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2120, 'grouped',
            ['900000', '950000'], [2121, 2122]);
        $this->seedChild(2121, 'product', 'publish', 0, '900000');
        $this->seedChild(2122, 'product', 'publish', 0, '950000');
        $this->seedChild(2123, 'product', 'draft', 0, '50000');
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $meta = $this->restSave(2120, [
            'type' => 'grouped',
            'grouped_products' => [2121, 2122, 2123],
        ], function (): void {
            $GLOBALS['jaam_test_post_meta'][2120]
                ['_children'] = [2121, 2122, 2123];
            $GLOBALS['jaam_test_post_meta'][2120]
                ['_price'] = ['50000', '950000'];
            $GLOBALS['jaam_d_products'][2120]->children =
                [2121, 2122, 2123];
        });
        self::assertSame(['900000', '950000'], $meta['_price'],
            'P2 control exact rows');
        self::assertSame('900000',
            $this->lastLookup()['min_price'], 'P2 lookup min');
        self::assertSame([], $this->auditRows,
            'P2 already-grouped null bounds: zero audit');
        // [2] = clearTypeClearProps guard scan (pre-save
        // children), [3] = the single apply scan; an
        // unconsumed sync queue would add a second [3].
        self::assertSame([2, 3],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'combined type-clear+sync: one apply scan');
        self::assertSame([2, 2],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'meta prime only validated children');
    }

    /* ---- 2. wp-woo P4 + stale/poison/empty no-type REST ---- */

    public function testRestNoTypeStaleResyncTitleOnly(): void
    {
        // P4: variable stale rows, title-only, no type.
        foreach ([[2130, false], [2140, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'variable',
                ['50000', '950000'], [$id + 1, $id + 2],
                [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product_variation',
                'publish', $id, '900000');
            $this->seedChild($id + 2, 'product_variation',
                'publish', $id, '950000');
            $meta = $this->restSave($id,
                ['name' => 'عنوان تازه']);
            self::assertSame(['900000', '950000'],
                $meta['_price'], "$who P4 exact rows");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '950000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who P4 lookup exact");
            self::assertSame([], $this->auditRows,
                "$who P4 zero audit");
        }

        // Architect shape: grouped child repriced 900k->1M,
        // REST title-only parent resyncs (was stuck 900k).
        foreach ([[2150, false], [2160, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '1000000');
            $meta = $this->restSave($id,
                ['name' => 'عنوان تازه']);
            self::assertSame(['950000', '1000000'],
                $meta['_price'], "$who grouped stale exact");
            self::assertSame('950000',
                $this->lastLookup()['min_price'],
                "$who grouped stale lookup min");
            self::assertSame([], $this->auditRows,
                "$who grouped stale zero audit");
        }

        // Poison rows, no-type title-only: resync exact,
        // poison never stands.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2170, 'grouped', ['50000'],
            [2171, 2172]);
        $this->seedChild(2171, 'product', 'publish', 0, '900000');
        $this->seedChild(2172, 'product', 'publish', 0, '950000');
        $meta = $this->restSave(2170, ['name' => 'عنوان']);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'poison resyncs exact on no-type REST');
        self::assertSame([], $this->auditRows);

        // Empty-validated stays empty on no-type REST: no
        // invented price, no lookup write, zero audit.
        $this->auditRows = [];
        $this->seedParent(2180, 'grouped', null, [2181]);
        $this->seedChild(2181, 'product', 'draft', 0, '900000');
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        $meta = $this->restSave(2180, ['name' => 'عنوان']);
        self::assertArrayNotHasKey('_price', $meta,
            'empty-validated stays empty (no-type REST)');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'empty-validated: no lookup write');
        self::assertSame([], $this->auditRows);

        // Exact rows stand with no row/lookup write.
        $this->auditRows = [];
        $this->seedParent(2190, 'grouped',
            ['900000', '950000'], [2191, 2192]);
        $this->seedChild(2191, 'product', 'publish', 0, '900000');
        $this->seedChild(2192, 'product', 'publish', 0, '950000');
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        $meta = $this->restSave(2190, ['name' => 'عنوان']);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'exact rows stand');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'exact rows: no lookup rewrite');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 3. quick/bulk every branch ---- */

    public function testQuickBulkHealResyncAllBranches(): void
    {
        // Draft-purge -> publish child -> quick-edit parent
        // title heals exact rows/lookup, seller + admin.
        foreach ([[2200, false], [2210, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1]);
            $this->seedChild($id + 1, 'product',
                'draft', 0, '900000');
            $this->auditRows = [];
            [$ok, $fired] = $this->quickBulkSave($id, [
                'woocommerce_quick_edit' => '1',
                'post_title' => 'عنوان تازه',
                'post_status' => 'publish']);
            self::assertTrue($ok, "$who quick title guard");
            self::assertGreaterThanOrEqual(1, $fired,
                "$who quick title shutdown record registered");
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertArrayNotHasKey('_price', $meta,
                "$who draft-only quick purge truthful");
            self::assertSame(
                ['min_price' => null, 'max_price' => null,
                 'onsale' => 0, 'product_id' => $id],
                $this->lastLookup(), "$who purge lookup null");
            $GLOBALS['jaam_test_posts'][$id + 1]
                ->post_status = 'publish';
            $this->auditRows = [];
            [$ok, $fired] = $this->quickBulkSave($id, [
                'woocommerce_quick_edit' => '1',
                'post_title' => 'عنوان تازه‌تر']);
            self::assertTrue($ok, "$who quick heal guard");
            self::assertGreaterThanOrEqual(1, $fired,
                "$who quick heal shutdown registered");
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertSame(['900000', '900000'],
                $meta['_price'], "$who quick heal exact rows");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '900000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who quick heal lookup");
            self::assertSame([], $this->auditRows,
                "$who quick heal zero audit");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds());
        }

        // Bulk non-price stale resync, seller + admin.
        foreach ([[2220, false], [2230, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '1000000');
            [$ok, $fired] = $this->quickBulkSave($id,
                ['change_stock' => '1']);
            self::assertTrue($ok, "$who bulk non-price guard");
            self::assertGreaterThanOrEqual(1, $fired,
                "$who bulk non-price shutdown registered");
            self::assertSame(['950000', '1000000'],
                $GLOBALS['jaam_test_post_meta'][$id]['_price'],
                "$who bulk stale resync exact");
            self::assertSame('950000',
                $this->lastLookup()['min_price'],
                "$who bulk lookup exact");
            self::assertSame([], $this->auditRows,
                "$who bulk non-price zero audit");
        }

        // Bulk non-price empty variable heal (seller).
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2240, 'variable', null,
            [2241, 2242], [2241, 2242]);
        $this->seedChild(2241, 'product_variation',
            'publish', 2240, '900000');
        $this->seedChild(2242, 'product_variation',
            'publish', 2240, '950000');
        [$ok, $fired] = $this->quickBulkSave(2240,
            ['product_cat' => ['1']]);
        self::assertTrue($ok);
        self::assertGreaterThanOrEqual(1, $fired);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2240]['_price'],
            'bulk variable empty heal exact');
        self::assertSame([], $this->auditRows);

        // Bulk price-refused seller: keys stripped, other
        // fields apply, sync still heals at shutdown; the
        // only audit is the price refusal itself.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2250, 'grouped', null, [2251]);
        $this->seedChild(2251, 'product', 'publish', 0, '900000');
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = [
            'change_regular_price' => '1',
            '_regular_price' => '500000',
            'change_stock' => '1'];
        $ok = PricingHooks::guardBulkQuickEditPrice(2250,
            (object) ['post_type' => 'product']);
        self::assertFalse($ok, 'bulk price refused seller');
        self::assertArrayNotHasKey(
            'change_regular_price', $_REQUEST,
            'bulk price keys stripped');
        self::assertSame('1', $_REQUEST['change_stock'],
            'other bulk fields still apply');
        self::assertContains(2250,
            RestDispatchGuard::pendingSyncHealIds(),
            'bulk price-refused still binds sync queue');
        $fired = $this->fireShutdown($snap);
        $_REQUEST = $_POST = [];
        self::assertGreaterThanOrEqual(1, $fired,
            'bulk price-refused shutdown registered');
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][2250]['_price'],
            'bulk price-refused heal exact rows');
        self::assertSame('900000',
            $this->lastLookup()['min_price']);
        self::assertSame(['bulk_edit'], $this->surfaces(),
            'only audit is the bulk price refusal');

        // Bulk price admin: audited change + resync exact.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedParent(2260, 'grouped',
            ['900000', '900000'], [2261, 2262]);
        $this->seedChild(2261, 'product', 'publish', 0, '950000');
        $this->seedChild(2262, 'product', 'publish', 0, '1000000');
        [$ok, $fired] = $this->quickBulkSave(2260,
            ['change_regular_price' => '1']);
        self::assertTrue($ok, 'bulk price admin guard');
        self::assertGreaterThanOrEqual(1, $fired);
        self::assertSame(['950000', '1000000'],
            $GLOBALS['jaam_test_post_meta'][2260]['_price'],
            'bulk admin stale resync exact');
        self::assertSame(['bulk_edit'], $this->surfaces(),
            'bulk admin audit unchanged');

        // Quick price-keys present, grouped stale (seller):
        // empty posted prices judge allow, sync resyncs.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2270, 'variable',
            ['50000', '950000'], [2271, 2272], [2271, 2272]);
        $this->seedChild(2271, 'product_variation',
            'publish', 2270, '900000');
        $this->seedChild(2272, 'product_variation',
            'publish', 2270, '950000');
        [$ok, $fired] = $this->quickBulkSave(2270, [
            'woocommerce_quick_edit' => '1',
            '_regular_price' => '', '_sale_price' => '']);
        self::assertTrue($ok, 'quick price-keys guard');
        self::assertGreaterThanOrEqual(1, $fired);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2270]['_price'],
            'quick stale resync exact');
        self::assertSame([], $this->auditRows,
            'quick stale zero audit');

        // Quick price-refused: retained-meta parent, deep
        // cut refused + prices restored, other fields save,
        // shutdown resyncs validated rows exact.
        $this->auditRows = [];
        $this->seedParent(2280, 'grouped',
            ['50000', '950000'], [2281, 2282], null, true);
        $this->seedChild(2281, 'product', 'publish', 0, '900000');
        $this->seedChild(2282, 'product', 'publish', 0, '950000');
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = [
            'woocommerce_quick_edit' => '1',
            '_regular_price' => '500000',
            '_sale_price' => '', 'post_title' => 'عنوان'];
        $ok = PricingHooks::guardBulkQuickEditPrice(2280,
            (object) ['post_type' => 'product']);
        self::assertFalse($ok, 'quick deep cut refused');
        self::assertSame('1000000',
            $_REQUEST['_regular_price'],
            'quick refused price restored');
        self::assertContains(2280,
            RestDispatchGuard::pendingSyncHealIds(),
            'quick price-refused binds sync queue');
        $fired = $this->fireShutdown($snap);
        $_REQUEST = $_POST = [];
        self::assertGreaterThanOrEqual(1, $fired,
            'quick price-refused shutdown registered');
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2280]['_price'],
            'quick price-refused resync exact');
        self::assertSame(['quick_edit'], $this->surfaces(),
            'only audit is the quick price refusal');
        // Exact-restore flush (priority 999, after sync)
        // restores dates but must not clobber synced rows
        // with the captured first row (r17 ordering).
        RestSaleDates::flushExactRestore();
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2280]['_price'],
            'exact-restore flush leaves synced rows exact');

        // Simple quick title / bulk non-price: no sync
        // queue, no shutdown record, zero audit. Fresh
        // request (bulk stripped state is per-request).
        $this->resetBulkState();
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedSimple(2290, null, '1000000', null, null);
        [$ok, $fired] = $this->quickBulkSave(2290, [
            'woocommerce_quick_edit' => '1',
            'post_title' => 'عنوان']);
        self::assertTrue($ok);
        self::assertSame(0, $fired,
            'simple quick: no shutdown sync record');
        self::assertNotContains(2290,
            RestDispatchGuard::pendingSyncHealIds());
        [$ok, $fired] = $this->quickBulkSave(2290,
            ['change_stock' => '1']);
        self::assertTrue($ok);
        self::assertSame(0, $fired,
            'simple bulk: no shutdown sync record');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 4. QA witness gaps ---- */

    public function testQaWitnessFormPersistedFinalType(): void
    {
        // (a) Form no-price-surface bind: NO price/date
        // keys at all (real Woo form always sends them;
        // the early-return bind had no distinct lock).
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2300, 'grouped', null, [2301]);
        $this->seedChild(2301, 'product', 'publish', 0, '900000');
        $_POST = ['product-type' => 'grouped',
            'post_title' => 'عنوان'];
        self::assertArrayNotHasKey('_regular_price', $_POST);
        self::assertTrue(PricingHooks::guardSinglePrice(2300),
            'form no-price-surface guard');
        self::assertContains(2300,
            RestDispatchGuard::pendingSyncHealIds(),
            'form no-price-surface binds sync queue');
        PricingHooks::recordSinglePrice(2300);
        $_POST = [];
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][2300]['_price'],
            'form no-price-surface heal exact');
        self::assertSame('900000',
            $this->lastLookup()['min_price']);
        self::assertSame([], $this->auditRows);

        // Admin stale variant, same surface.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedParent(2310, 'variable',
            ['50000', '950000'], [2311, 2312], [2311, 2312]);
        $this->seedChild(2311, 'product_variation',
            'publish', 2310, '900000');
        $this->seedChild(2312, 'product_variation',
            'publish', 2310, '950000');
        $_POST = ['product-type' => 'variable',
            'post_title' => 'عنوان'];
        self::assertTrue(PricingHooks::guardSinglePrice(2310));
        self::assertContains(2310,
            RestDispatchGuard::pendingSyncHealIds(),
            'admin form no-price-surface binds sync');
        PricingHooks::recordSinglePrice(2310);
        $_POST = [];
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2310]['_price'],
            'admin form stale resync exact');
        self::assertSame([], $this->auditRows);

        // (b) Persisted-type check: no posted type at all
        // queues from the persisted grouped/variable type
        // (stale rows included); explicit simple does not.
        $this->setSellerCaps();
        $this->seedParent(2320, 'grouped',
            ['50000', '950000'], [2321]);
        $this->seedChild(2321, 'product', 'publish', 0, '900000');
        self::assertTrue(
            RestDispatchGuard::syncNeeded(2320, null),
            'persisted grouped + no posted type queues');
        self::assertTrue(
            RestDispatchGuard::syncNeeded(2320, ''),
            'persisted grouped + empty posted type queues');
        self::assertFalse(
            RestDispatchGuard::syncNeeded(2320, 'simple'),
            'explicit simple never queues');
        $this->seedSimple(2330, null, '1000000', null, null);
        self::assertFalse(
            RestDispatchGuard::syncNeeded(2330, null),
            'persisted simple + no posted type: no queue');
        self::assertTrue(
            RestDispatchGuard::syncNeeded(2330, 'grouped'),
            'posted grouped queues (conversion)');
        // Form with no product-type key and no price keys
        // on a persisted grouped parent heals via the
        // persisted-type check alone.
        $this->auditRows = [];
        $this->seedParent(2340, 'grouped', null, [2341]);
        $this->seedChild(2341, 'product', 'publish', 0, '900000');
        $_POST = ['post_title' => 'عنوان'];
        self::assertTrue(PricingHooks::guardSinglePrice(2340));
        self::assertContains(2340,
            RestDispatchGuard::pendingSyncHealIds(),
            'persisted-type form bind (no type key)');
        PricingHooks::recordSinglePrice(2340);
        $_POST = [];
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][2340]['_price'],
            'persisted-type heal exact');
        self::assertSame([], $this->auditRows);

        // (c) Heal final-type re-proof: queued sync whose
        // final type stayed simple (padded spelling Woo
        // fell back from) drops WITHOUT touching stored
        // rows — children/_children are legit, so without
        // the re-proof applySyncedPrice(simple) would
        // purge the exact rows to empty.
        $this->auditRows = [];
        $this->seedParent(2350, 'grouped',
            ['900000', '950000'], [2351, 2352]);
        $this->seedChild(2351, 'product', 'publish', 0, '900000');
        $this->seedChild(2352, 'product', 'publish', 0, '950000');
        $GLOBALS['jaam_test_product_types'][2350] = 'simple';
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        RestDispatchGuard::bindSyncHeal(2350, true);
        RestDispatchGuard::applySyncHeal(2350);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2350]['_price'],
            'final simple type: rows untouched, not purged');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'final simple type: no lookup write');
        self::assertNotContains(2350,
            RestDispatchGuard::pendingSyncHealIds(),
            'dropped sync entry consumed');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 5. QA witness: post-save price second-confirm ---- */

    public function testPostSavePriceDecisionSecondConfirm(): void
    {
        // Confirm-band price (15% cut) beside a padded
        // type: pre-insert type-clear judging uses null
        // bounds and allows; only the post-save price
        // decision can demand the second confirm.
        foreach ([[2360, false, false], [2370, true, false],
                  [2380, false, true]] as
                 [$id, $confirmed, $admin]) {
            $who = $admin ? 'admin'
                : ($confirmed ? 'seller confirmed'
                    : 'seller unconfirmed');
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedSimple($id, null, '1000000', null, null);
            $params = ['type' => ' variable',
                'regular_price' => '850000'];
            if ($confirmed) {
                $params['jaam_price_second_confirm'] = '1';
                $params['jaam_price_change_reason'] =
                    'کاهش قیمت با تأیید دوم';
            }
            $meta = $this->restSave($id, $params,
                function () use ($id): void {
                    // Woo simple fallback writes the price.
                    $GLOBALS['jaam_test_post_meta'][$id] = [
                        '_regular_price' => '850000',
                        '_price' => '850000',
                        '_sku' => 'R17-' . $id];
                    $GLOBALS['jaam_d_products'][$id]
                        ->regular = '850000';
                    $GLOBALS['jaam_d_products'][$id]
                        ->price = '850000';
                });
            if ($confirmed || $admin) {
                self::assertSame(['rest_type_clear'],
                    $this->surfaces(), "$who stands audit-only");
                self::assertSame('850000',
                    $meta['_regular_price'], "$who price stands");
                self::assertSame('850000', $meta['_price']);
                continue;
            }
            self::assertSame(
                ['rest_type_clear', 'rest_post_save'],
                $this->surfaces(), "$who exact revert audit");
            self::assertContains('second_confirm_required',
                $this->auditRows[1]['details']['reasons'],
                "$who post-save price decision confirms");
            self::assertSame('1000000',
                $meta['_regular_price'], "$who regular reverted");
            self::assertSame('1000000', $meta['_price'],
                "$who active price reverted");
            self::assertSame(
                ['min_price' => '1000000',
                 'max_price' => '1000000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$who lookup exact");
        }
    }

    /* ---- 6. SEO perf guards ---- */

    public function testPerfGuardsFastRejectConsumeMetaPrime(): void
    {
        $this->setSellerCaps();
        $this->seedParent(2400, 'grouped',
            ['900000', '950000'], [2401]);
        $this->seedChild(2401, 'product', 'publish', 0, '900000');
        $this->seedSimple(2410, null, '1000000', null, null);

        // Explicit-simple fast reject: zero taxonomy reads,
        // even on a persisted grouped parent (conversion
        // away needs no resync).
        $GLOBALS['jaam_r17_term_reads'] = 0;
        self::assertFalse(
            RestDispatchGuard::syncNeeded(2400, 'simple'));
        self::assertFalse(
            RestDispatchGuard::syncNeeded(2410, 'simple'));
        self::assertFalse(
            RestDispatchGuard::syncNeeded(2410, 'external'));
        self::assertSame(0, $GLOBALS['jaam_r17_term_reads'],
            'explicit non-parent type: no productType read');
        // Posted grouped queues with no taxonomy read either.
        self::assertTrue(
            RestDispatchGuard::syncNeeded(2410, 'grouped'));
        self::assertSame(0, $GLOBALS['jaam_r17_term_reads'],
            'posted grouped: no productType read');
        // No posted type pays exactly the persisted read.
        self::assertTrue(
            RestDispatchGuard::syncNeeded(2400, null));
        self::assertGreaterThanOrEqual(1,
            $GLOBALS['jaam_r17_term_reads'],
            'no-type save reads persisted type (P1/P4)');

        // Form explicit-simple routine: zero taxonomy reads
        // through the whole guard.
        $this->auditRows = [];
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $_POST = ['product-type' => 'simple',
            'post_title' => 'عنوان'];
        self::assertTrue(PricingHooks::guardSinglePrice(2410));
        $_POST = [];
        self::assertSame(0, $GLOBALS['jaam_r17_term_reads'],
            'form simple routine: no taxonomy read');
        self::assertNotContains(2410,
            RestDispatchGuard::pendingSyncHealIds());

        // REST explicit-simple routine: same.
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $meta = $this->restSave(2410,
            ['type' => 'simple', 'name' => 'عنوان']);
        self::assertSame(0, $GLOBALS['jaam_r17_term_reads'],
            'REST explicit simple: no taxonomy read');
        self::assertSame('1000000', $meta['_price']);

        // Consume/skip: same-save type-clear already ran
        // the validated scan — sync entry consumed, second
        // apply scans nothing.
        $this->auditRows = [];
        $this->seedParent(2420, 'grouped', ['50000'],
            [2421, 2422], null, true);
        $this->seedChild(2421, 'product', 'publish', 0, '900000');
        $this->seedChild(2422, 'product', 'publish', 0, '950000');
        RestDispatchGuard::bindTypeClear(2420, true);
        RestDispatchGuard::bindSyncHeal(2420, true);
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        RestDispatchGuard::applyTypeClear(2420);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2420]['_price'],
            'type-clear resync exact');
        self::assertNotContains(2420,
            RestDispatchGuard::pendingSyncHealIds(),
            'sync entry consumed by type-clear apply');
        self::assertSame([2],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'one post prime scan for combined save');
        self::assertSame([2],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'one meta prime scan for combined save');
        RestDispatchGuard::applySyncHeal(2420);
        self::assertSame([2],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'consumed sync apply rescans nothing');

        // Meta prime only for validated children: 300
        // draft + 2 published grouped children.
        $this->seedParent(2430, 'grouped', null, []);
        $children = [];
        for ($i = 0; $i < 300; $i++) {
            $childId = 2600 + $i;
            $children[] = $childId;
            $this->seedChild($childId, 'product',
                'draft', 0, '50000');
        }
        $children[] = 2431;
        $children[] = 2432;
        $this->seedChild(2431, 'product', 'publish', 0, '900000');
        $this->seedChild(2432, 'product', 'publish', 0, '950000');
        $GLOBALS['jaam_test_post_meta'][2430]['_children'] =
            $children;
        $GLOBALS['jaam_d_products'][2430]->children = $children;
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        RestDispatchGuard::bindSyncHeal(2430, true);
        RestDispatchGuard::applySyncHeal(2430);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][2430]['_price'],
            'mixed children heal exact validated rows');
        self::assertSame([250, 52],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'post prime chunked 250 over all children');
        self::assertSame([2],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'meta prime only the 2 validated children');

        // Legitimately-empty: 300 draft-only children pay
        // post prime chunks but zero meta prime, rows stay
        // empty, no lookup write.
        $this->seedParent(2440, 'grouped', null, []);
        $children = [];
        for ($i = 0; $i < 300; $i++) {
            $childId = 2700 + $i;
            $children[] = $childId;
            $this->seedChild($childId, 'product',
                'draft', 0, '900000');
        }
        $GLOBALS['jaam_test_post_meta'][2440]['_children'] =
            $children;
        $GLOBALS['jaam_d_products'][2440]->children = $children;
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        RestDispatchGuard::bindSyncHeal(2440, true);
        RestDispatchGuard::applySyncHeal(2440);
        self::assertArrayNotHasKey('_price',
            $GLOBALS['jaam_test_post_meta'][2440],
            'draft-only stays empty, no invented price');
        self::assertSame([250, 50],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'draft-only post prime chunked 250');
        self::assertSame([],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'draft-only: zero meta prime');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'draft-only: no lookup write');
    }

    /* ---- 7. form stale/type-clear no-regress ---- */

    public function testFormStaleGroupedResyncNoRegress(): void
    {
        // Routine form save (price fields present, empty)
        // on a stale grouped parent: type-clear queue
        // resyncs exact, sync consumed, single scan.
        foreach ([[2450, false], [2460, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped',
                ['900000', '900000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '1000000');
            $GLOBALS['jaam_r14_post_prime_chunks'] = [];
            $_POST = ['product-type' => 'grouped',
                'post_title' => 'عنوان',
                '_regular_price' => '', '_sale_price' => '',
                '_sale_price_dates_from' => '',
                '_sale_price_dates_to' => '',
                '_sku' => 'R17-' . $id];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id),
                "$who form stale guard");
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who form binds sync queue");
            PricingHooks::recordSinglePrice($id);
            $_POST = [];
            self::assertSame(['950000', '1000000'],
                $GLOBALS['jaam_test_post_meta'][$id]['_price'],
                "$who form stale resync exact");
            self::assertSame('950000',
                $this->lastLookup()['min_price'],
                "$who form lookup exact");
            self::assertSame([], $this->auditRows,
                "$who form null-bound type-clear zero audit");
            self::assertSame([2],
                $GLOBALS['jaam_r14_post_prime_chunks'],
                "$who form combined save single scan");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds());
        }

        // Form price-refused conversion away from grouped:
        // deep cut refused, prices/dates restored, Woo
        // converts to simple with restored regular; the
        // late exact-restore flush (999) must not clobber
        // the simple _price with the grouped parent's
        // captured first row.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(2470, 'grouped',
            ['50000', '950000'], [2471, 2472], null, true);
        $this->seedChild(2471, 'product', 'publish', 0, '900000');
        $this->seedChild(2472, 'product', 'publish', 0, '950000');
        $_POST = ['product-type' => 'simple',
            'post_title' => 'عنوان',
            '_regular_price' => '500000', '_sale_price' => '',
            '_sale_price_dates_from' => '',
            '_sale_price_dates_to' => '',
            '_sku' => 'R17-2470'];
        self::assertFalse(PricingHooks::guardSinglePrice(2470),
            'form deep cut refused');
        self::assertNotContains(2470,
            RestDispatchGuard::pendingSyncHealIds(),
            'explicit simple conversion: no sync queue');
        // Woo save: type simple, restored prices written.
        $GLOBALS['jaam_test_product_types'][2470] = 'simple';
        $GLOBALS['jaam_d_products'][2470]->type = 'simple';
        $GLOBALS['jaam_test_post_meta'][2470]['_price'] =
            '1000000';
        PricingHooks::recordSinglePrice(2470);
        RestSaleDates::flushExactRestore();
        $_POST = [];
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][2470]['_price'],
            'exact-restore flush no first-row clobber');
        self::assertSame('1799569800',
            $GLOBALS['jaam_test_post_meta'][2470]
                ['_sale_price_dates_from'],
            'exact sale dates still restored');
        self::assertSame(['product_meta'],
            $this->surfaces(),
            'only audit is the form price refusal');
    }
}
