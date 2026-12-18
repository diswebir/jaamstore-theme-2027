<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 18, agent A (core):
 * audit-round-18 synthesis A items.
 *
 * - REST create grouped parent sync: pre-insert id 0
 *   queued nothing, Woo raw create sync planted a
 *   draft/private child's price (security S3.1, wp-woo
 *   S2.1). Bind+apply validated sync for the final id
 *   in recordProductRest: single / batch-create /
 *   wc-analytics create, routine + priced branches,
 *   seller+admin; variable + form create no-regress,
 *   empty-validated stays empty, zero audit heal.
 * - Variation save/delete under a grouped parent: Woo
 *   deferred raw parent sync at shutdown (priority 10)
 *   re-poisoned exact rows (wp-woo S2.2). Queue the
 *   unified sync on after-save / pre-delete, applied
 *   shutdown priority 11; variable parent queues
 *   nothing (deferred sync is validated parity).
 * - PUT/batch/analytics response body pre-sync price
 *   (wp-woo S3): refresh the insert-hook object's
 *   price prop from final stored rows, the same object
 *   Woo prepares the response from.
 * - QA r18 witness gaps: REST priced-branch sync bind,
 *   bindSyncQueue stale-clear, no sync bind on refused
 *   REST priced save, form priced bind on rejected
 *   save (resync) — distinct assertions, mutations red.
 */


use JaamStoreCore\Pricing\GroupedChildSync;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\RestSaleDates;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r18a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r18a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r18a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r18a_src . '/*/*.php') as $jaam_r18a_file) {
    require_once $jaam_r18a_file;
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
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] =
            [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('do_action')) {
    function do_action(string $tag, ...$args): void
    {
        $GLOBALS['jaam_r17_did_action'][] = $tag;
        $GLOBALS['jaam_r18_did_action'][] = $tag;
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
final class JaamR18LookupStore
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
                ??= new JaamR18LookupStore();
        }
    }
}

final class JaamR18aRequest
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

final class JaamR18aProduct
{
    public string $type = 'simple';
    public string $price = '500000';
    /** @var int[] */
    public array $children = [];
    /** @var int[]|null */
    public ?array $visible = null;
    public ?int $from = null;
    public ?int $to = null;
    public int $parentId = 0;
    public function __construct(
        private int $id,
        public string $regular = '1000000',
        public string $sale = '500000'
    ) {}
    public function get_id(): int { return $this->id; }
    public function get_parent_id(): int
    {
        return $this->parentId;
    }
    public function set_parent_id(int $v): void
    {
        $this->parentId = $v;
    }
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
final class JaamR18aWpdb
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


final class Phase2FixRound18ATest extends TestCase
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
                  'jaam_r17_term_reads', 'jaam_a_hooks',
                  'jaam_test_hooks', 'wpdb'] as $key) {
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
        $GLOBALS['wpdb'] = new JaamR18aWpdb();
        $this->resetBulkState();
        $this->resetRequestStatics();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(3000, 3999) as $id) {
            RestDispatchGuard::clearTypeClear($id);
            RestDispatchGuard::bindSyncHeal($id, false);
        }
        $this->resetRequestStatics();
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

    /** Fresh-request statics: REST snapshots + the r18
     * grouped-parent shutdown registry. */
    private function resetRequestStatics(): void
    {
        foreach ([[PricingHooks::class, 'restPriceSnapshots'],
                  [GroupedChildSync::class,
                   'pendingParentSyncShutdown']] as
                 [$class, $name]) {
            $prop = new ReflectionProperty($class, $name);
            $prop->setAccessible(true);
            $prop->setValue(null, []);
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

    /**
     * New shutdown entries since $snap as
     * [callback, priority] pairs from the ONE registry
     * that captured them (jaam_a_hooks carries priority;
     * bare-callback registries assume Woo's default 10).
     *
     * @param array<string,int> $snap
     * @return array<int,array{0:callable,1:int}>
     */
    private function shutdownEntries(array $snap): array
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
            return array_map(
                static fn ($entry): array => is_array($entry)
                    ? [$entry[0], (int) ($entry[1] ?? 10)]
                    : [$entry, 10],
                $entries);
        }
        return [];
    }

    /** @param array<string,int> $snap */
    private function fireShutdown(array $snap): int
    {
        $entries = $this->shutdownEntries($snap);
        // WP fires shutdown by priority, registration
        // order inside one priority (stable sort).
        usort($entries,
            static fn (array $a, array $b): int =>
                $a[1] <=> $b[1]);
        foreach ($entries as [$callback]) {
            $callback();
        }
        return count($entries);
    }

    private function seedSimple(int $id, ?string $sale,
        string $price, ?int $from, ?int $to,
        string $regular = '1000000'): JaamR18aProduct
    {
        $product = new JaamR18aProduct($id, $regular, $sale ?? '');
        $product->price = $price;
        $product->from = $from;
        $product->to = $to;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = 'simple';
        $meta = ['_regular_price' => $regular,
            '_price' => $price, '_sku' => 'R18-' . $id];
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
        ?array $visible = null, bool $retained = false): JaamR18aProduct
    {
        $product = new JaamR18aProduct($id, '', '');
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $product->price = is_array($rows)
            ? ($rows[0] ?? '') : (string) ($rows ?? '');
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_sku' => 'R18-' . $id,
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
        return $product;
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
        $request = new JaamR18aRequest(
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

    /**
     * REST create: guard judges the pre-insert id-0
     * object (queues nothing — the r18 defect shape),
     * $wooSave seeds the final product exactly as Woo's
     * create + raw grouped sync leave it, record binds +
     * applies the sync for the final id and refreshes
     * the response object's price prop. Batch-create and
     * wc-analytics create items reach the same guard /
     * insert hooks per item (pinned batch_items calls
     * create_item per item; analytics re-registers the
     * v3 controllers), so $route only labels the shape.
     *
     * @param array<string,mixed> $params
     */
    private function restCreate(int $newId, string $type,
        array $params, callable $wooSave,
        string $route = '/wc/v3/products'): JaamR18aProduct
    {
        $pre = new JaamR18aProduct(0,
            (string) ($params['regular_price'] ?? ''),
            (string) ($params['sale_price'] ?? ''));
        $pre->type = $type;
        $pre->price = '';
        $request = new JaamR18aRequest($route, $params);
        $result = PricingHooks::guardProductRest(
            $pre, $request, true);
        self::assertNotInstanceOf('WP_Error', $result,
            "REST create guard judged, not refused id=$newId");
        self::assertNotContains($newId,
            RestDispatchGuard::pendingSyncHealIds(),
            'pre-insert id 0 queues nothing (r18 shape)');
        $wooSave();
        $product = $GLOBALS['jaam_d_products'][$newId];
        PricingHooks::recordProductRest(
            $product, $request, true);
        return $product;
    }

    /** Seed a variation object + post + price meta. */
    private function seedVariation(int $id, int $parentId,
        string $price): JaamR18aProduct
    {
        $variation = new JaamR18aProduct($id, $price, '');
        $variation->type = 'variation';
        $variation->parentId = $parentId;
        $variation->price = $price;
        $GLOBALS['jaam_d_products'][$id] = $variation;
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'post_type' => 'product_variation',
            'post_status' => 'publish',
            'post_parent' => $parentId];
        $GLOBALS['jaam_test_post_meta'][$id] = [
            '_regular_price' => $price, '_price' => $price];
        return $variation;
    }

    /** Woo deferred raw grouped sync at shutdown 10. */
    private function wooDeferredRawGroupedSync(
        int $parentId, array $rows): void
    {
        $GLOBALS['jaam_test_post_meta'][$parentId]
            ['_price'] = $rows;
    }

    /* ---- 1. REST create grouped sync (security S3.1) ---- */

    public function testRestCreateGroupedSyncSellerAdmin(): void
    {
        // Single create routine, batch-create item and
        // wc-analytics create, seller + admin, draft and
        // private cheap child: Woo raw create sync plants
        // ["50000","900000"] + lookup min 50000; record
        // must bind+apply exact validated rows, zero audit.
        $shapes = [
            // id, admin, cheap status, route, label
            [3100, false, 'draft', '/wc/v3/products',
             'seller single create routine'],
            [3110, true, 'private', '/wc/v3/products',
             'admin single create routine'],
            [3120, false, 'draft', '/wc/v3/products/batch',
             'seller batch-create item'],
            [3130, true, 'private',
             '/wc-analytics/products/batch',
             'admin wc-analytics create item'],
        ];
        foreach ($shapes as [$id, $admin, $cheapStatus,
                             $route, $label]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                $cheapStatus, 0, '50000');
            $product = $this->restCreate($id, 'grouped', [
                'type' => 'grouped', 'status' => 'publish',
                'name' => 'گروهی تازه ' . $id,
                'grouped_products' => [$id + 1, $id + 2],
            ], function () use ($id): void {
                // Woo create: _children force-written, raw
                // sync over both ids, no status check.
                $this->seedParent($id, 'grouped',
                    ['50000', '900000'], [$id + 1, $id + 2]);
            }, $route);
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertSame(['900000', '900000'],
                $meta['_price'],
                "$label: exact validated rows, cheap "
                . "$cheapStatus child never stands");
            self::assertSame(
                ['min_price' => '900000',
                 'max_price' => '900000', 'onsale' => 0,
                 'product_id' => $id],
                $this->lastLookup(), "$label: lookup exact");
            self::assertSame([], $this->auditRows,
                "$label: zero audit (heal semantics)");
            self::assertSame('900000', $product->get_price(),
                "$label: create response price exact");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$label: sync queue consumed");
        }

        // Priced branch create (regular_price posted,
        // first-pricing substitute judged), seller+admin:
        // the guard priced bind queues against id 0, the
        // record create bind must still land exact rows.
        foreach ([[3140, false], [3150, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 3, 'product',
                'draft', 0, '50000');
            $product = $this->restCreate($id, 'grouped', [
                'type' => 'grouped', 'status' => 'publish',
                'name' => 'گروهی قیمت‌دار ' . $id,
                'regular_price' => '900000',
                'grouped_products' =>
                    [$id + 1, $id + 2, $id + 3],
            ], function () use ($id): void {
                $this->seedParent($id, 'grouped',
                    ['50000', '950000'],
                    [$id + 1, $id + 2, $id + 3]);
            });
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertSame(['900000', '950000'],
                $meta['_price'],
                "$who priced create: exact rows");
            self::assertSame('900000',
                $this->lastLookup()['min_price'],
                "$who priced create: lookup min exact");
            self::assertSame([], $this->auditRows,
                "$who priced create: zero audit");
            self::assertSame('900000', $product->get_price(),
                "$who priced create: response price exact");
        }

        // Create via meta_data _children (no
        // grouped_products): Woo may never raw-sync, rows
        // empty at record; create bind heals exact from
        // the persisted _children, draft excluded.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedChild(3161, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3162, 'product', 'draft', 0,
            '50000');
        $product = $this->restCreate(3160, 'grouped', [
            'type' => 'grouped', 'status' => 'publish',
            'name' => 'گروهی متا',
            'meta_data' => [[
                'key' => '_children',
                'value' => [3161, 3162],
            ]],
        ], function (): void {
            $this->seedParent(3160, 'grouped', null,
                [3161, 3162]);
        });
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][3160]['_price'],
            'meta_data _children create heals exact');
        self::assertSame('900000', $product->get_price(),
            'meta_data create response price exact');
        self::assertSame([], $this->auditRows);

        // Dispatch: batch + wc-analytics batch routes pass
        // the dispatch guard to the same v3 item guard /
        // insert hooks (no bypass, no refusal) for seller.
        $this->setSellerCaps();
        foreach (['/wc/v3/products/batch',
                  '/wc-analytics/products/batch'] as $route) {
            $request = new JaamR18aRequest($route, [
                'create' => [[
                    'type' => 'grouped',
                    'grouped_products' => [3101, 3102],
                ]],
            ]);
            self::assertNull(RestDispatchGuard::guard(
                null, null, $request),
                "$route create reaches item guard+record");
        }
    }

    /* ---- 2. empty-validated / variable / form create ---- */

    public function testRestCreateEmptyVariableFormCreate(): void
    {
        // Empty-validated grouped create (draft child
        // only): Woo plants ["50000","50000"], sync purges
        // to empty + lookup null, response price ''.
        foreach ([[3200, false], [3210, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedChild($id + 1, 'product',
                'draft', 0, '50000');
            $product = $this->restCreate($id, 'grouped', [
                'type' => 'grouped', 'status' => 'publish',
                'name' => 'گروهی خالی ' . $id,
                'grouped_products' => [$id + 1],
            ], function () use ($id): void {
                $this->seedParent($id, 'grouped',
                    ['50000', '50000'], [$id + 1]);
            });
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            self::assertArrayNotHasKey('_price', $meta,
                "$who empty-validated create stays empty");
            self::assertSame(
                ['min_price' => null, 'max_price' => null,
                 'onsale' => 0, 'product_id' => $id],
                $this->lastLookup(),
                "$who empty-validated lookup null");
            self::assertSame('', $product->get_price(),
                "$who empty-validated response price ''");
            self::assertSame([], $this->auditRows,
                "$who empty-validated zero audit");
        }

        // Truly empty grouped create: no rows, no lookup
        // write, no invented price.
        $this->auditRows = [];
        $this->setSellerCaps();
        $lookups = count($GLOBALS['wpdb']->lookupUpdates);
        $product = $this->restCreate(3220, 'grouped', [
            'type' => 'grouped', 'status' => 'publish',
            'name' => 'گروهی بی‌فرزند',
            'grouped_products' => [],
        ], function (): void {
            $this->seedParent(3220, 'grouped', null, []);
        });
        self::assertArrayNotHasKey('_price',
            $GLOBALS['jaam_test_post_meta'][3220],
            'no-children create: rows stay empty');
        self::assertSame($lookups,
            count($GLOBALS['wpdb']->lookupUpdates),
            'no-children create: no lookup write');
        self::assertSame('', $product->get_price());
        self::assertSame([], $this->auditRows);

        // Variable create must not regress: no variations
        // yet, rows empty, response '', zero audit;
        // priced variable create purges the planted
        // single row to empty-validated truth.
        foreach ([[3230, false, []],
                  [3240, true, []],
                  [3250, false,
                   ['regular_price' => '900000']]] as
                 [$id, $admin, $extra]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $product = $this->restCreate($id, 'variable',
                ['type' => 'variable',
                 'status' => 'publish',
                 'name' => 'متغیر تازه ' . $id] + $extra,
                function () use ($id, $extra): void {
                    $this->seedParent($id, 'variable',
                        [] === $extra ? null : ['900000'],
                        [], []);
                });
            self::assertArrayNotHasKey('_price',
                $GLOBALS['jaam_test_post_meta'][$id],
                "$who variable create: empty rows stand");
            self::assertSame('', $product->get_price(),
                "$who variable create: response ''");
            self::assertSame([], $this->auditRows,
                "$who variable create: zero audit");
        }

        // Simple create: no sync queue, judged price and
        // response price stand untouched.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->restCreate(3260, 'simple', [
            'type' => 'simple', 'status' => 'publish',
            'name' => 'ساده تازه',
            'regular_price' => '900000',
        ], function (): void {
            $this->seedSimple(3260, null, '900000',
                null, null, '900000');
        });
        self::assertSame('900000',
            $GLOBALS['jaam_test_post_meta'][3260]['_price'],
            'simple create price stands');
        self::assertSame('900000', $product->get_price(),
            'simple create response price stands');
        self::assertSame([], $this->auditRows);
        self::assertNotContains(3260,
            RestDispatchGuard::pendingSyncHealIds(),
            'simple create queues no sync');

        // Form create must not regress: auto-draft id
        // exists at guard time, queue binds, Woo raw sync
        // in the form save, record heals exact.
        foreach ([[3270, false], [3280, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped', null,
                [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'draft', 0, '50000');
            $_POST = ['product-type' => 'grouped',
                      'post_title' => 'گروهی فرم ' . $id];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id),
                "$who form create guard allows");
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who form create binds sync (auto-draft id)");
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_price'] = ['50000', '900000'];
            PricingHooks::recordSinglePrice($id);
            $_POST = [];
            self::assertSame(['900000', '900000'],
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'],
                "$who form create exact rows");
            self::assertSame([], $this->auditRows,
                "$who form create zero audit");
        }
    }

    /* ---- 3. variation under grouped parent (wp-woo S2.2) ---- */

    public function testVariationUnderGroupedShutdownResync(): void
    {
        // REST variation CREATE under grouped, seller:
        // exact parent rows, draft 50k child still listed
        // in _children. Woo defers raw parent sync to
        // shutdown 10; our priority-11 resync re-proves.
        $this->auditRows = [];
        $this->setSellerCaps();
        $parent = $this->seedParent(3300, 'grouped',
            ['900000', '950000'], [3301, 3302, 3303]);
        $this->seedChild(3301, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3302, 'product', 'publish', 0,
            '950000');
        $this->seedChild(3303, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $preVar = new JaamR18aProduct(0, '50000', '');
        $preVar->type = 'variation';
        $preVar->parentId = 3300;
        $request = new JaamR18aRequest(
            '/wc/v3/products/3300/variations',
            ['regular_price' => '50000', 'sku' => 'VAR-3304']);
        $result = PricingHooks::guardVariationRest(
            $preVar, $request, true);
        self::assertNotInstanceOf('WP_Error', $result,
            'seller variation create under grouped judged');
        // Woo save: variation persists, after-save hook
        // queues grouped parent, insert hook records.
        $variation = $this->seedVariation(3304, 3300,
            '50000');
        RestDispatchGuard::queueGroupedParentSync($variation);
        PricingHooks::recordProductRest(
            $variation, $request, true);
        self::assertContains(3300,
            RestDispatchGuard::pendingSyncHealIds(),
            'grouped parent sync queued on variation save');
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries,
            'one shutdown resync registered');
        self::assertSame(11, $entries[0][1],
            'shutdown priority 11, after Woo deferred 10');
        // Shutdown: Woo deferred raw sync (10) re-poisons,
        // then priority-11 resync exact.
        $this->wooDeferredRawGroupedSync(3300,
            ['50000', '950000']);
        self::assertSame(1, $this->fireShutdown($snap));
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3300]['_price'],
            'seller variation-under-grouped: exact rows '
            . 'after shutdown');
        self::assertSame('900000',
            $this->lastLookup()['min_price'],
            'lookup min exact after shutdown resync');
        self::assertSame([], $this->auditRows,
            'zero audit (heal semantics)');
        self::assertNotContains(3300,
            RestDispatchGuard::pendingSyncHealIds(),
            'parent sync queue consumed at shutdown');

        // REST variation UPDATE under grouped, admin,
        // private cheap child listed.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedParent(3310, 'grouped',
            ['900000', '900000'], [3311, 3312]);
        $this->seedChild(3311, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3312, 'product', 'private', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $variation = $this->seedVariation(3313, 3310,
            '60000');
        $request = new JaamR18aRequest(
            '/wc/v3/products/3310/variations/3313',
            ['id' => 3313, 'regular_price' => '60000']);
        $result = PricingHooks::guardVariationRest(
            clone $variation, $request);
        self::assertNotInstanceOf('WP_Error', $result,
            'admin variation update judged');
        RestDispatchGuard::queueGroupedParentSync($variation);
        PricingHooks::recordProductRest($variation, $request);
        $this->wooDeferredRawGroupedSync(3310,
            ['50000', '900000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][3310]['_price'],
            'admin variation-under-grouped: exact rows');
        self::assertSame('900000',
            $this->lastLookup()['min_price']);
        self::assertSame([], $this->auditRows,
            'admin variation-under-grouped zero audit');

        // Form variation save under grouped, seller:
        // object guard judges the variation price (audit
        // for the price change only), after-save queues
        // the grouped parent, shutdown resync exact.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(3320, 'grouped',
            ['900000', '950000'], [3321, 3322, 3323]);
        $this->seedChild(3321, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3322, 'product', 'publish', 0,
            '950000');
        $this->seedChild(3323, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $variation = $this->seedVariation(3324, 3320,
            '50000');
        $posted = clone $variation;
        $posted->regular = '47500';
        $posted->price = '47500';
        self::assertTrue(PricingHooks::guardVariationPriceObject(
            $posted, 0), 'form variation guard allows');
        $GLOBALS['jaam_test_post_meta'][3324] = [
            '_regular_price' => '47500', '_price' => '47500'];
        RestDispatchGuard::queueGroupedParentSync($variation);
        PricingHooks::recordVariationPrice(3324, 0);
        $this->wooDeferredRawGroupedSync(3320,
            ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3320]['_price'],
            'form variation-under-grouped: exact rows');
        self::assertSame(['variation'], $this->surfaces(),
            'only the variation price change audits; '
            . 'parent resync zero audit');

        // Variation DELETE under grouped (REST single/
        // batch/analytics + form remove ajax all delete
        // through the Woo object): pre-delete queues the
        // same priority-11 resync, check untouched.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(3330, 'grouped',
            ['900000', '900000'], [3331, 3332]);
        $this->seedChild(3331, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3332, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $variation = $this->seedVariation(3333, 3330,
            '50000');
        self::assertNull(
            RestDispatchGuard::queueGroupedParentSyncOnDelete(
                null, $variation),
            'pre-delete check returned untouched');
        self::assertContains(3330,
            RestDispatchGuard::pendingSyncHealIds(),
            'delete queues grouped parent sync');
        $this->wooDeferredRawGroupedSync(3330,
            ['50000', '900000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][3330]['_price'],
            'variation delete: exact rows after shutdown');
        self::assertSame([], $this->auditRows);

        // Aborted delete (non-null check): nothing queues,
        // no shutdown registration.
        $snap = $this->shutdownSnapshot();
        self::assertFalse(
            RestDispatchGuard::queueGroupedParentSyncOnDelete(
                false, $variation),
            'aborted delete check stands');
        self::assertNotContains(3330,
            RestDispatchGuard::pendingSyncHealIds(),
            'aborted delete queues nothing');
        self::assertSame([], $this->shutdownEntries($snap),
            'aborted delete registers no shutdown');

        // Simple product reparented under grouped: Woo
        // defers parent sync for any parent_id object, so
        // the same queue must land (child type unchecked).
        $this->auditRows = [];
        $this->seedParent(3340, 'grouped',
            ['900000', '900000'], [3341, 3342]);
        $this->seedChild(3341, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3342, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $child = $this->seedSimple(3343, null, '70000',
            null, null, '70000');
        $child->parentId = 3340;
        RestDispatchGuard::queueGroupedParentSync($child);
        self::assertContains(3340,
            RestDispatchGuard::pendingSyncHealIds(),
            'simple child under grouped queues parent sync');
        $this->wooDeferredRawGroupedSync(3340,
            ['50000', '900000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '900000'],
            $GLOBALS['jaam_test_post_meta'][3340]['_price'],
            'simple child: exact rows after shutdown');
        self::assertSame([], $this->auditRows);

        // Many variation saves, one parent: one shutdown
        // registration, one child scan at apply.
        $this->auditRows = [];
        $this->seedParent(3350, 'grouped',
            ['900000', '950000'], [3351, 3352, 3353]);
        $this->seedChild(3351, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3352, 'product', 'publish', 0,
            '950000');
        $this->seedChild(3353, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        foreach ([3354, 3355, 3356] as $varId) {
            RestDispatchGuard::queueGroupedParentSync(
                $this->seedVariation($varId, 3350, '50000'));
        }
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries,
            'three variation saves: one shutdown entry');
        self::assertSame(11, $entries[0][1]);
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $this->wooDeferredRawGroupedSync(3350,
            ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3350]['_price']);
        self::assertSame([3],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'one bounded child scan for three saves');
        self::assertSame([2],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'meta prime only validated children');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 4. variable parent: no queue, no double work ---- */

    public function testVariationUnderVariableNoQueue(): void
    {
        foreach ([[3400, false], [3410, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'variable',
                ['900000', '950000'], [$id + 1, $id + 2],
                [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product_variation',
                'publish', $id, '900000');
            $this->seedChild($id + 2, 'product_variation',
                'publish', $id, '950000');
            $snap = $this->shutdownSnapshot();
            $GLOBALS['jaam_r17_term_reads'] = 0;
            $variation = $this->seedVariation($id + 1, $id,
                '900000');
            RestDispatchGuard::queueGroupedParentSync(
                $variation);
            self::assertSame(1,
                $GLOBALS['jaam_r17_term_reads'],
                "$who variable parent: one term read only");
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who variable parent queues nothing");
            self::assertSame([],
                $this->shutdownEntries($snap),
                "$who variable parent: no shutdown entry");
            // Woo deferred variable sync is validated
            // parity: exact rows stand, no guard scan.
            $GLOBALS['jaam_r14_post_prime_chunks'] = [];
            self::assertSame(['900000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'],
                "$who variable rows exact");
            self::assertSame([],
                $GLOBALS['jaam_r14_post_prime_chunks'],
                "$who no double child scan");
            self::assertSame([], $this->auditRows);
            // Delete under variable likewise queues nothing.
            self::assertNull(RestDispatchGuard::
                queueGroupedParentSyncOnDelete(
                    null, $variation));
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds());
            self::assertSame([],
                $this->shutdownEntries($snap));
        }

        // Parentless catalogue save fast-rejects: no term
        // read, no queue, no shutdown.
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $simple = $this->seedSimple(3420, null, '900000',
            null, null, '900000');
        RestDispatchGuard::queueGroupedParentSync($simple);
        self::assertSame(0, $GLOBALS['jaam_r17_term_reads'],
            'parentless save: zero taxonomy reads');
        self::assertSame([], $this->shutdownEntries($snap));
    }

    /* ---- 5. response body price (wp-woo S3) ---- */

    public function testRestResponseBodyPriceExact(): void
    {
        // PUT grouped_products incl. draft child, seller +
        // admin: Woo re-read object price prop is the raw
        // 50000, stored rows/lookup sync exact in record,
        // response object must report 900000 (the same
        // object Woo prepares the PUT body from).
        foreach ([[3500, false, '/wc/v3/products/3500'],
                  [3510, true, '/wc/v3/products/3510'],
                  [3520, false, '/wc/v3/products/batch'],
                  [3530, true,
                   '/wc-analytics/products/batch']] as
                 [$id, $admin, $route]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $product = $this->seedParent($id, 'grouped',
                ['900000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 3, 'product',
                'draft', 0, '50000');
            $request = new JaamR18aRequest($route, [
                'id' => $id,
                'grouped_products' =>
                    [$id + 1, $id + 2, $id + 3],
            ], 'PUT');
            $result = PricingHooks::guardProductRest(
                clone $product, $request);
            self::assertNotInstanceOf('WP_Error', $result,
                "$who $route guard judged");
            // Woo save + re-read: raw rows, price prop 50000.
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_children'] = [$id + 1, $id + 2, $id + 3];
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_price'] = ['50000', '950000'];
            $product->children = [$id + 1, $id + 2, $id + 3];
            $product->price = '50000';
            PricingHooks::recordProductRest(
                $product, $request);
            self::assertSame(['900000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'],
                "$who $route stored rows exact");
            self::assertSame('900000', $product->get_price(),
                "$who $route response body price exact, "
                . 'not pre-sync 50000');
            self::assertSame('900000',
                $this->lastLookup()['min_price']);
            self::assertSame([], $this->auditRows,
                "$who $route zero audit");
        }

        // Variable stale title-only PUT: response price
        // refreshes from exact rows too.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->seedParent(3540, 'variable',
            ['50000', '950000'], [3541, 3542],
            [3541, 3542]);
        $this->seedChild(3541, 'product_variation',
            'publish', 3540, '900000');
        $this->seedChild(3542, 'product_variation',
            'publish', 3540, '950000');
        $product->price = '50000';
        $meta = $this->restSave(3540,
            ['name' => 'عنوان تازه']);
        self::assertSame(['900000', '950000'],
            $meta['_price'], 'variable PUT rows exact');
        self::assertSame('900000', $product->get_price(),
            'variable PUT response price exact');
        self::assertSame([], $this->auditRows);

        // Empty-validated PUT: response price '' against
        // planted rows, never the draft price.
        $this->auditRows = [];
        $product = $this->seedParent(3550, 'grouped',
            ['50000', '50000'], [3551]);
        $this->seedChild(3551, 'product', 'draft', 0,
            '50000');
        $product->price = '50000';
        $meta = $this->restSave(3550,
            ['name' => 'عنوان تازه']);
        self::assertArrayNotHasKey('_price', $meta,
            'empty-validated PUT rows purge to empty');
        self::assertSame('', $product->get_price(),
            'empty-validated PUT response price empty');
        self::assertSame([], $this->auditRows);

        // Simple PUT: judged price response untouched by
        // the parent refresh (seller allowed-band cut).
        $this->auditRows = [];
        $product = $this->seedSimple(3560, null, '1000000',
            null, null, '1000000');
        $meta = $this->restSave(3560,
            ['regular_price' => '950000'],
            function () use ($product): void {
                $GLOBALS['jaam_test_post_meta'][3560]
                    ['_regular_price'] = '950000';
                $GLOBALS['jaam_test_post_meta'][3560]
                    ['_price'] = '950000';
                $product->regular = '950000';
                $product->price = '950000';
            });
        self::assertSame('950000', $meta['_price']);
        self::assertSame('950000', $product->get_price(),
            'simple PUT response price is judged price');
        self::assertSame(['rest'], $this->surfaces(),
            'simple cut audits once, refresh adds none');
    }

    /* ---- 6. QA: REST priced bind / refused no-bind ---- */

    public function testQaWitnessRestPricedBindRefusedNoBind(): void
    {
        // Priced-branch sync bind (QA r18 M8 green):
        // retained grouped parent, stale rows, NO type
        // key, regular_price posted unchanged — only the
        // priced-branch bindSyncQueue can queue the sync
        // (no type-clear: no posted type). Pending-queue
        // assertion right after the guard is the distinct
        // witness; removing the priced bind turns it red.
        foreach ([[3600, false], [3610, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $product = $this->seedParent($id, 'grouped',
                ['50000', '950000'], [$id + 1, $id + 2],
                null, true);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $this->seedChild($id + 3, 'product',
                'draft', 0, '50000');
            $request = new JaamR18aRequest(
                '/wc/v3/products/' . $id, [
                    'id' => $id,
                    'regular_price' => '1000000',
                    'grouped_products' =>
                        [$id + 1, $id + 2, $id + 3],
                ], 'PUT');
            $result = PricingHooks::guardProductRest(
                clone $product, $request);
            self::assertNotInstanceOf('WP_Error', $result,
                "$who priced REST guard allows");
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who REST priced branch binds sync queue");
            self::assertNotContains($id,
                RestDispatchGuard::pendingTypeClearIds(),
                "$who no type-clear masks the priced bind");
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_children'] = [$id + 1, $id + 2, $id + 3];
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_price'] = ['50000', '950000'];
            $product->children = [$id + 1, $id + 2, $id + 3];
            $product->price = '50000';
            PricingHooks::recordProductRest(
                $product, $request);
            self::assertSame(['900000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'],
                "$who priced REST exact rows");
            self::assertSame('900000', $product->get_price(),
                "$who priced REST response price exact");
            self::assertSame([], $this->auditRows,
                "$who unchanged price: zero audit");
        }

        // No sync bind on a REFUSED REST priced save
        // (QA r18 M17 green): seller deep cut refused,
        // a stale queue entry is cleared at guard entry
        // and the refused priced branch must not re-bind.
        // Binding even when refused turns pending red.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->seedParent(3620, 'grouped',
            ['50000', '950000'], [3621, 3622], null, true);
        $this->seedChild(3621, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3622, 'product', 'publish', 0,
            '950000');
        RestDispatchGuard::bindSyncHeal(3620, true);
        $request = new JaamR18aRequest(
            '/wc/v3/products/3620', [
                'id' => 3620,
                'regular_price' => '500000',
            ], 'PUT');
        $result = PricingHooks::guardProductRest(
            clone $product, $request);
        self::assertInstanceOf('WP_Error', $result,
            'seller deep cut refused');
        self::assertNotContains(3620,
            RestDispatchGuard::pendingSyncHealIds(),
            'refused REST priced save binds no sync');
        self::assertSame(['50000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3620]
                ['_price'],
            'refused save: stored rows untouched');
        self::assertSame(['rest'], $this->surfaces(),
            'refusal is the only audit');
    }

    /* ---- 7. QA: bindSyncQueue stale-clear ---- */

    public function testQaWitnessBindSyncQueueStaleClear(): void
    {
        // Stale-clear (QA r18 M13 green): a sync entry
        // left by a failed save, then a quick-edit title
        // save of the now-simple product — bindSyncQueue
        // needed=false must CLEAR the stale entry (quick/
        // bulk have no entry pre-clear masking it).
        // Binding only-when-needed turns pending red.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedSimple(3700, null, '900000', null,
            null, '900000');
        RestDispatchGuard::bindSyncHeal(3700, true);
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = [
            'woocommerce_quick_edit' => '1',
            'post_title' => 'عنوان سریع'];
        self::assertTrue(PricingHooks::guardBulkQuickEditPrice(
            3700, (object) ['post_type' => 'product']));
        $_REQUEST = $_POST = [];
        self::assertNotContains(3700,
            RestDispatchGuard::pendingSyncHealIds(),
            'quick bindSyncQueue clears stale sync entry');
        self::assertSame([], $this->shutdownEntries($snap),
            'simple quick edit registers no shutdown');
        self::assertSame('900000',
            $GLOBALS['jaam_test_post_meta'][3700]['_price'],
            'simple rows untouched');
        self::assertSame([], $this->auditRows);

        // Bulk-edit non-price, admin: same stale-clear.
        $this->auditRows = [];
        $this->makeAdmin();
        $this->seedSimple(3710, null, '900000', null,
            null, '900000');
        RestDispatchGuard::bindSyncHeal(3710, true);
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = ['post_title' => 'عنوان گروهی'];
        self::assertTrue(PricingHooks::guardBulkQuickEditPrice(
            3710, (object) ['post_type' => 'product']));
        $_REQUEST = $_POST = [];
        self::assertNotContains(3710,
            RestDispatchGuard::pendingSyncHealIds(),
            'bulk bindSyncQueue clears stale sync entry');
        self::assertSame([], $this->shutdownEntries($snap),
            'simple bulk edit registers no shutdown');
        self::assertSame([], $this->auditRows);

        // Grouped control: quick title still binds +
        // registers the shutdown resync (priority 11,
        // after Woo deferred raw sync 10 — r19).
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(3720, 'grouped',
            ['900000', '900000'], [3721]);
        $this->seedChild(3721, 'product', 'publish', 0,
            '900000');
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = [
            'woocommerce_quick_edit' => '1',
            'post_title' => 'عنوان گروهی'];
        self::assertTrue(PricingHooks::guardBulkQuickEditPrice(
            3720, (object) ['post_type' => 'product']));
        $_REQUEST = $_POST = [];
        self::assertContains(3720,
            RestDispatchGuard::pendingSyncHealIds(),
            'grouped quick title binds sync');
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries);
        self::assertSame(11, $entries[0][1],
            'quick/bulk shutdown sync at 11, after Woo 10');
        $this->fireShutdown($snap);
        self::assertSame([], $this->auditRows);
    }

    /* ---- 8. QA: form priced bind on rejected save ---- */

    public function testQaWitnessFormPricedRejectedResync(): void
    {
        // Form priced bind only-when-ok (QA r18 M18
        // green): seller deep cut on a retained grouped
        // parent is rejected (prices restored, other
        // fields save) and the sync must STILL bind so
        // record resyncs exact rows — quick/bulk parity.
        // Binding only on ok turns pending + rows red.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(3800, 'grouped',
            ['50000', '950000'], [3801, 3802], null, true);
        $this->seedChild(3801, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3802, 'product', 'publish', 0,
            '950000');
        $_POST = [
            'post_title' => 'گروهی فرم',
            '_regular_price' => '500000',
            '_sale_price' => '500000',
        ];
        self::assertFalse(
            PricingHooks::guardSinglePrice(3800),
            'seller form deep cut rejected');
        self::assertContains(3800,
            RestDispatchGuard::pendingSyncHealIds(),
            'rejected form priced save still binds sync');
        self::assertSame('1000000',
            $_POST['_regular_price'],
            'rejected form restores persisted regular');
        // Woo saves other fields; raw rows stand poisoned
        // until record resyncs from validated children.
        PricingHooks::recordSinglePrice(3800);
        RestSaleDates::flushExactRestore();
        $_POST = [];
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3800]
                ['_price'],
            'rejected form resyncs exact rows');
        self::assertSame('900000',
            $this->lastLookup()['min_price'],
            'rejected form lookup exact');
        self::assertSame(['product_meta'],
            $this->surfaces(),
            'form refusal is the only audit');

        // Admin priced form control: allowed, binds,
        // exact rows, price-change audit only.
        $this->auditRows = [];
        $this->makeAdmin();
        $this->seedParent(3810, 'grouped',
            ['50000', '950000'], [3811, 3812], null, true);
        $this->seedChild(3811, 'product', 'publish', 0,
            '900000');
        $this->seedChild(3812, 'product', 'publish', 0,
            '950000');
        $_POST = [
            'post_title' => 'گروهی فرم مدیر',
            '_regular_price' => '500000',
            '_sale_price' => '500000',
        ];
        self::assertTrue(
            PricingHooks::guardSinglePrice(3810),
            'admin form priced save allowed');
        self::assertContains(3810,
            RestDispatchGuard::pendingSyncHealIds(),
            'admin form priced save binds sync');
        PricingHooks::recordSinglePrice(3810);
        $_POST = [];
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][3810]
                ['_price'],
            'admin form exact rows');
        self::assertSame(['product_meta'],
            $this->surfaces(),
            'admin price change audits once');
    }

    /* ---- 9. hook wiring ---- */

    public function testRegisterWiresVariationParentSyncHooks(): void
    {
        $before = [];
        foreach (['woocommerce_after_product_object_save',
                  'woocommerce_pre_delete_product',
                  'woocommerce_rest_insert_product_object']
                 as $tag) {
            $before[$tag] = count(
                $GLOBALS['jaam_a_hooks'][$tag] ?? []);
        }
        PricingHooks::register();
        $save = array_slice($GLOBALS['jaam_a_hooks']
            ['woocommerce_after_product_object_save'],
            $before['woocommerce_after_product_object_save']);
        self::assertCount(1, $save,
            'after-save hook registered once');
        self::assertSame(
            [GroupedChildSync::class,
             'queueGroupedParentSync'],
            $save[0][0], 'after-save callback wired');
        $delete = array_slice($GLOBALS['jaam_a_hooks']
            ['woocommerce_pre_delete_product'],
            $before['woocommerce_pre_delete_product']);
        self::assertCount(1, $delete,
            'pre-delete filter registered once');
        self::assertSame(
            [GroupedChildSync::class,
             'queueGroupedParentSyncOnDelete'],
            $delete[0][0], 'pre-delete callback wired');
        self::assertSame(2, $delete[0][2],
            'pre-delete receives check + object');
    }
}
