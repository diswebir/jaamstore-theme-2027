<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 19, agent A (core):
 * audit-round-19 synthesis A items.
 *
 * - Queue-consume leak (architect S2 / QA S4): the
 *   shutdown-11 grouped-parent resync depended on a
 *   pending entry a later same-request parent save
 *   consumes (routine/priced record apply) or
 *   stale-clears (refused priced guard), so Woo's
 *   deferred raw sync at shutdown 10 re-poisoned
 *   ["50000","950000"] with zero audit. The closure
 *   now re-binds before apply (final-type re-proof
 *   drops converted/deleted parents); quick/bulk
 *   shutdown closures move from default 10 (after
 *   Woo only by registration order) to explicit 11
 *   through the same queue; conversion saves to
 *   grouped/variable register the resync too.
 * - Grouped child trash/restore/delete (wp-woo S2.1):
 *   post events reverse-lookup _children parents
 *   (bounded, verified) and queue shutdown-11 sync,
 *   seller+admin, REST-delete bypass included.
 * - Seller force/batch delete (wp-woo S2.2): dispatch
 *   refusal audited 403 Persian, trash/restore pass,
 *   admin unaffected; analytics/v1/abilities shapes.
 * - QA witnesses: create-bind unknown-type fallback,
 *   refreshRestPrice type check, creating check.
 * - Test isolation: handler cleared in setUp (the
 *   FixRound4C leak + 16A save/clear fix itself is
 *   in those suites; seed 42424242 rerun in report).
 */


use JaamStoreCore\Pricing\GroupedChildSync;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r19a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r19a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r19a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r19a_src . '/*/*.php') as $jaam_r19a_file) {
    require_once $jaam_r19a_file;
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
    }
}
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

/** Fake Woo lookup store (r18 shape, price columns). */
final class JaamR19LookupStore
{
    public function has_callable(string $method): bool
    {
        return 'refresh_product_lookup_table' === $method
            && ($GLOBALS['jaam_r15_lookup_callable'] ?? true);
    }

    public function refresh_product_lookup_table(int $id): void
    {
        $GLOBALS['jaam_r15_lookup_refresh_calls'][] = $id;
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
                ??= new JaamR19LookupStore();
        }
    }
}

final class JaamR19aRequest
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

final class JaamR19aProduct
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

/**
 * Fake $wpdb: price-history + lookup + the r19 reverse
 * _children lookup. get_col simulates the production
 * query over the seeded meta/posts fixtures: serialized
 * _children LIKE either pattern, joined to non-trashed
 * product posts, LIMIT honoured; every query recorded
 * so tests can assert the bounded shape.
 */
final class JaamR19aWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $wc_product_meta_lookup =
        'wp_wc_product_meta_lookup';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    /** @var array<int,array<string,mixed>> */
    public array $lookupUpdates = [];
    /** @var array<int,array<string,mixed>> */
    public array $lookupInserts = [];
    /** @var int[] */
    public array $lookupMissing = [];
    /** @var string[] reverse-lookup SQL, in order */
    public array $reverseQueries = [];

    public function esc_like(string $text): string
    {
        return addcslashes($text, '%_\\');
    }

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
    public function get_col($prepared): array
    {
        [$sql, $args] = is_array($prepared)
            ? $prepared : [(string) $prepared, []];
        $this->reverseQueries[] = $sql;
        $limit = preg_match('/LIMIT (\d+)/', $sql, $m)
            ? (int) $m[1] : PHP_INT_MAX;
        $out = [];
        foreach (($GLOBALS['jaam_test_post_meta'] ?? [])
                 as $postId => $meta) {
            if (!is_array($meta)
                || !array_key_exists('_children', $meta)) {
                continue;
            }
            $post = $GLOBALS['jaam_test_posts'][$postId]
                ?? null;
            if (!is_object($post)
                || 'product' !== (string) (
                    $post->post_type ?? '')
                || 'trash' === (string) (
                    $post->post_status ?? '')) {
                continue;
            }
            $serialized = serialize($meta['_children']);
            foreach ($args as $pattern) {
                $inner = trim((string) $pattern, '%');
                $inner = str_replace(
                    ['\\%', '\\_', '\\\\'],
                    ['%', '_', '\\'], $inner);
                if (str_contains($serialized, $inner)) {
                    $out[] = (int) $postId;
                    break;
                }
            }
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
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


final class Phase2FixRound19ATest extends TestCase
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
                  'jaam_r15_lookup_refresh_calls',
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
        // r19 QA isolation: never inherit a leaked
        // wc_get_products handler (seed 42424242).
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_r3c_cache'] = [];
        $GLOBALS['jaam_r15_lookup_callable'] = true;
        $GLOBALS['jaam_r15_lookup_refresh_calls'] = [];
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR19aWpdb();
        $this->resetRequestStatics();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(4000, 4999) as $id) {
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
        // Never restore a leaked handler (r19 QA).
        $GLOBALS['jaam_d_products_handler'] = null;
    }

    /** Fresh-request statics: snapshots, bulk, registry. */
    private function resetRequestStatics(): void
    {
        foreach ([[PricingHooks::class, 'restPriceSnapshots'],
                  [PricingHooks::class, 'bulkPriceDecided'],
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

    /** @return string[] */
    private function reasons(): array
    {
        return array_map(
            static fn ($r) => $r['details']['reason'] ?? '',
            $this->auditRows);
    }

    private function lastLookup(): array
    {
        $updates = $GLOBALS['wpdb']->lookupUpdates;
        self::assertNotSame([], $updates, 'lookup was written');
        return $updates[count($updates) - 1];
    }

    /** @return array<string,int> */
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
        usort($entries,
            static fn (array $a, array $b): int =>
                $a[1] <=> $b[1]);
        foreach ($entries as [$callback]) {
            $callback();
        }
        return count($entries);
    }

    /** @param string[]|string|null $rows @param int[] $children */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        ?array $visible = null, bool $retained = false): JaamR19aProduct
    {
        $product = new JaamR19aProduct($id, '', '');
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $product->price = is_array($rows)
            ? ($rows[0] ?? '') : (string) ($rows ?? '');
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_sku' => 'R19-' . $id,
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

    private function seedVariation(int $id, int $parentId,
        string $price): JaamR19aProduct
    {
        $variation = new JaamR19aProduct($id, $price, '');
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

    /**
     * Grouped parent 900k/950k published + draft 50k
     * listed, exact rows — the r19 poison shape.
     */
    private function seedGroupedPoisonShape(int $id): JaamR19aProduct
    {
        $parent = $this->seedParent($id, 'grouped',
            ['900000', '950000'], [$id + 1, $id + 2, $id + 3]);
        $this->seedChild($id + 1, 'product', 'publish', 0,
            '900000');
        $this->seedChild($id + 2, 'product', 'publish', 0,
            '950000');
        $this->seedChild($id + 3, 'product', 'draft', 0,
            '50000');
        return $parent;
    }

    /** Woo deferred raw grouped sync at shutdown 10. */
    private function wooRawSync(int $parentId, array $rows): void
    {
        $GLOBALS['jaam_test_post_meta'][$parentId]
            ['_price'] = $rows;
    }

    /**
     * REST parent save: guard judges, $woo applies Woo's
     * writes, record applies queues. Returns guard result.
     *
     * @param array<string,mixed> $params
     */
    private function restParentSave(int $id, array $params,
        string $route, ?callable $woo = null): mixed
    {
        $product = $GLOBALS['jaam_d_products'][$id];
        $request = new JaamR19aRequest($route,
            ['id' => $id] + $params, 'PUT');
        $result = PricingHooks::guardProductRest(
            clone $product, $request);
        if ($result instanceof WP_Error) {
            return $result;
        }
        if (null !== $woo) {
            $woo();
        }
        PricingHooks::recordProductRest($product, $request);
        return $result;
    }

    /** Dispatch guard shape (rest_pre_dispatch). */
    private function dispatch(string $route, string $method,
        array $params = []): mixed
    {
        return RestDispatchGuard::guard(null, null,
            new JaamR19aRequest($route, $params, $method));
    }

    /* ---- 1. queue-consume leak (architect S2/QA S4) ---- */

    public function testQueueConsumeLeakBatchBulkShapes(): void
    {
        // Generic batch, seller: variation create under
        // grouped queues shutdown-11, then a routine
        // title-only parent PUT in the SAME request
        // consumes the pending entry in its record hook.
        // Woo deferred raw sync (10) re-poisons; the
        // closure must re-bind and re-prove exact.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedGroupedPoisonShape(4000);
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync(
            $this->seedVariation(4004, 4000, '50000'));
        self::assertContains(4000,
            RestDispatchGuard::pendingSyncHealIds(),
            'variation save queues grouped parent');
        $result = $this->restParentSave(4000,
            ['name' => 'عنوان تازه'], '/wc/v3/products/4000');
        self::assertNotInstanceOf('WP_Error', $result,
            'generic batch parent PUT judged');
        self::assertNotContains(4000,
            RestDispatchGuard::pendingSyncHealIds(),
            'parent record apply consumed the entry (leak shape)');
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4000]['_price'],
            'rows exact in-request');
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries,
            'one shutdown registration survives consumption');
        self::assertSame(11, $entries[0][1],
            'shutdown priority 11, after Woo deferred 10');
        $this->wooRawSync(4000, ['50000', '950000']);
        self::assertSame(1, $this->fireShutdown($snap));
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4000]['_price'],
            'generic batch consume: exact rows after shutdown');
        self::assertSame('900000',
            $this->lastLookup()['min_price'],
            'lookup min exact, not poisoned 50000');
        self::assertSame([], $this->auditRows,
            'zero audit (heal semantics)');
        self::assertNotContains(4000,
            RestDispatchGuard::pendingSyncHealIds(),
            'queue consumed at shutdown');

        // Products batch, seller stale-clear: variation
        // item queues, then a refused priced parent item
        // stale-clears the entry at guard entry and binds
        // nothing. Same shutdown outcome must hold.
        $this->auditRows = [];
        $this->setSellerCaps();
        $parent = $this->seedParent(4010, 'grouped',
            ['900000', '950000'], [4011, 4012, 4013],
            null, true);
        $this->seedChild(4011, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4012, 'product', 'publish', 0,
            '950000');
        $this->seedChild(4013, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync(
            $this->seedVariation(4014, 4010, '50000'));
        $result = $this->restParentSave(4010,
            ['regular_price' => '500000'],
            '/wc/v3/products/batch');
        self::assertInstanceOf('WP_Error', $result,
            'products batch deep-cut parent item refused');
        self::assertNotContains(4010,
            RestDispatchGuard::pendingSyncHealIds(),
            'refused save stale-cleared the entry (leak shape)');
        $this->wooRawSync(4010, ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4010]['_price'],
            'products batch stale-clear: exact after shutdown');
        self::assertSame('900000',
            $this->lastLookup()['min_price']);
        self::assertSame(['rest'], $this->surfaces(),
            'refusal is the only audit');

        // Bulk consume, admin: bulk non-price edit of the
        // grouped parent registers shutdown-11 (was
        // default 10), a later same-request routine
        // parent save consumes the entry, Woo raw sync
        // poisons, closure re-binds exact.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedGroupedPoisonShape(4020);
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = ['post_title' => 'ویرایش گروهی'];
        self::assertTrue(PricingHooks::guardBulkQuickEditPrice(
            4020, (object) ['post_type' => 'product']),
            'bulk grouped parent guard allows');
        $_REQUEST = $_POST = [];
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries,
            'bulk registers one shutdown resync');
        self::assertSame(11, $entries[0][1],
            'bulk shutdown explicit 11, not Woo 10 FIFO');
        $result = $this->restParentSave(4020,
            ['name' => 'عنوان'], '/wc/v3/products/4020');
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertNotContains(4020,
            RestDispatchGuard::pendingSyncHealIds(),
            'later save consumed the bulk entry');
        $this->wooRawSync(4020, ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4020]['_price'],
            'bulk consume: exact rows after shutdown');
        self::assertSame([], $this->auditRows);

        // Bulk stale-clear, seller: quick title registers
        // shutdown-11, refused priced save clears, raw
        // sync poisons, closure re-binds exact.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(4030, 'grouped',
            ['900000', '950000'], [4031, 4032, 4033],
            null, true);
        $this->seedChild(4031, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4032, 'product', 'publish', 0,
            '950000');
        $this->seedChild(4033, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        $_REQUEST = $_POST = [
            'woocommerce_quick_edit' => '1',
            'post_title' => 'ویرایش سریع'];
        self::assertTrue(PricingHooks::guardBulkQuickEditPrice(
            4030, (object) ['post_type' => 'product']),
            'quick grouped parent guard allows');
        $_REQUEST = $_POST = [];
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries);
        self::assertSame(11, $entries[0][1],
            'quick shutdown explicit 11');
        $result = $this->restParentSave(4030,
            ['regular_price' => '500000'],
            '/wc/v3/products/4030');
        self::assertInstanceOf('WP_Error', $result,
            'refused priced save after quick edit');
        self::assertNotContains(4030,
            RestDispatchGuard::pendingSyncHealIds(),
            'stale-clear emptied the queue');
        $this->wooRawSync(4030, ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4030]['_price'],
            'quick stale-clear: exact rows after shutdown');
        self::assertSame(['rest'], $this->surfaces(),
            'refusal only audit');
    }

    public function testQueueConsumeConversionAndFinalType(): void
    {
        // Variable -> grouped conversion, seller generic
        // batch: variation save under the variable parent
        // queues nothing, conversion PUT to grouped with
        // a draft child listed proves exact in record,
        // Woo deferred sync (now grouped, raw) poisons
        // at shutdown 10 — conversion registration must
        // re-prove at 11.
        $this->auditRows = [];
        $this->setSellerCaps();
        $parent = $this->seedParent(4040, 'variable',
            ['900000', '950000'], [4044, 4045],
            [4044, 4045], true);
        $this->seedVariation(4044, 4040, '900000');
        $this->seedVariation(4045, 4040, '950000');
        $this->seedChild(4041, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4042, 'product', 'publish', 0,
            '950000');
        $this->seedChild(4043, 'product', 'draft', 0,
            '50000');
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync(
            $GLOBALS['jaam_d_products'][4044]);
        self::assertSame([], $this->shutdownEntries($snap),
            'variation under variable queues nothing');
        $result = $this->restParentSave(4040, [
            'type' => 'grouped',
            'grouped_products' => [4041, 4042, 4043],
        ], '/wc/v3/products/4040', function (): void {
            // Woo conversion save: type term grouped,
            // _children written, raw sync poison rows.
            $GLOBALS['jaam_test_product_types'][4040] =
                'grouped';
            $GLOBALS['jaam_d_products'][4040]->type =
                'grouped';
            $GLOBALS['jaam_d_products'][4040]->children =
                [4041, 4042, 4043];
            $GLOBALS['jaam_test_post_meta'][4040]
                ['_children'] = [4041, 4042, 4043];
            $GLOBALS['jaam_test_post_meta'][4040]
                ['_price'] = ['50000', '950000'];
        });
        self::assertNotInstanceOf('WP_Error', $result,
            'conversion PUT judged');
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4040]['_price'],
            'conversion record exact in-request');
        $entries = $this->shutdownEntries($snap);
        self::assertCount(1, $entries,
            'conversion registers shutdown resync');
        self::assertSame(11, $entries[0][1]);
        $this->wooRawSync(4040, ['50000', '950000']);
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4040]['_price'],
            'variable->grouped: exact after deferred raw');

        // Grouped -> simple, admin: variation queues,
        // conversion away consumes/clears, final type
        // simple — shutdown re-bind must DROP on the
        // final-type re-proof, judged price stands.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedGroupedPoisonShape(4050);
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync(
            $this->seedVariation(4054, 4050, '50000'));
        $result = $this->restParentSave(4050, [
            'type' => 'simple',
            'regular_price' => '1000000',
        ], '/wc/v3/products/4050', function (): void {
            $GLOBALS['jaam_test_product_types'][4050] =
                'simple';
            $GLOBALS['jaam_d_products'][4050]->type =
                'simple';
            $GLOBALS['jaam_test_post_meta'][4050]
                ['_regular_price'] = '1000000';
            $GLOBALS['jaam_test_post_meta'][4050]
                ['_price'] = '1000000';
        });
        self::assertNotInstanceOf('WP_Error', $result,
            'admin conversion away judged');
        $this->fireShutdown($snap);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][4050]['_price'],
            'converted to simple: judged price stands, '
            . 'shutdown resync dropped');
        self::assertNotContains(4050,
            RestDispatchGuard::pendingSyncHealIds());

        // Parent deleted after variation save: re-bind
        // drops on type re-proof, nothing resurrects.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedGroupedPoisonShape(4060);
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync(
            $this->seedVariation(4064, 4060, '50000'));
        unset($GLOBALS['jaam_test_posts'][4060],
            $GLOBALS['jaam_test_product_types'][4060],
            $GLOBALS['jaam_d_products'][4060]);
        $GLOBALS['jaam_test_post_meta'][4060]['_price'] =
            ['50000', '950000'];
        $this->fireShutdown($snap);
        self::assertSame(['50000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4060]['_price'],
            'deleted parent: rows untouched, no resurrection');
        self::assertSame([], $this->auditRows);
        self::assertNotContains(4060,
            RestDispatchGuard::pendingSyncHealIds());
    }

    /* ---- 2. grouped child trash/restore/delete ---- */

    public function testGroupedChildTrashRestoreDelete(): void
    {
        foreach ([[4100, false], [4110, true]] as
                 [$id, $admin]) {
            $who = $admin ? 'admin' : 'seller';

            // Trash the published 900k child (REST DELETE
            // bypass shape: wp_trash_post, no WC object):
            // parent must resync to the 950k child only.
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $this->seedParent($id, 'grouped',
                ['900000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                'publish', 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $snap = $this->shutdownSnapshot();
            $GLOBALS['jaam_test_posts'][$id + 1]
                ->post_status = 'trash';
            RestDispatchGuard::queueParentSyncOnChildEvent(
                $id + 1, 'publish');
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who child trash queues grouped parent");
            $entries = $this->shutdownEntries($snap);
            self::assertCount(1, $entries,
                "$who one shutdown registration");
            self::assertSame(11, $entries[0][1],
                "$who child-event sync at shutdown 11");
            $this->fireShutdown($snap);
            self::assertSame(['950000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]['_price'],
                "$who child trash: parent rows exact");
            self::assertSame('950000',
                $this->lastLookup()['min_price'],
                "$who child trash: lookup exact");
            self::assertSame([], $this->auditRows,
                "$who child trash zero audit");
            $sql = $GLOBALS['wpdb']->reverseQueries[
                count($GLOBALS['wpdb']->reverseQueries) - 1];
            self::assertStringContainsString(
                "meta_key = '_children'", $sql,
                "$who reverse lookup is _children-scoped");
            self::assertStringContainsString('LIMIT 250',
                $sql, "$who reverse lookup bounded");
            self::assertStringContainsString(
                "p.post_status <> 'trash'", $sql,
                "$who reverse lookup skips trashed parents");

            // Restore the child to publish: parent rows
            // must include it again (stale-high mirror).
            $this->auditRows = [];
            $snap = $this->shutdownSnapshot();
            $GLOBALS['jaam_test_posts'][$id + 1]
                ->post_status = 'publish';
            RestDispatchGuard::queueParentSyncOnUntrash(
                $id + 1, 'publish');
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who child restore queues grouped parent");
            $this->fireShutdown($snap);
            self::assertSame(['900000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]['_price'],
                "$who child restore: parent rows exact");
            self::assertSame('900000',
                $this->lastLookup()['min_price']);
            self::assertSame([], $this->auditRows);

            // Permanent delete the child (before_delete
            // event, then the post is gone): dead id
            // stays in _children, price leaves the rows.
            $this->auditRows = [];
            $snap = $this->shutdownSnapshot();
            RestDispatchGuard::queueParentSyncOnChildEvent(
                $id + 1,
                $GLOBALS['jaam_test_posts'][$id + 1]);
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$who child delete queues grouped parent");
            unset($GLOBALS['jaam_test_posts'][$id + 1],
                $GLOBALS['jaam_test_post_meta'][$id + 1]);
            $this->fireShutdown($snap);
            self::assertSame(['950000', '950000'],
                $GLOBALS['jaam_test_post_meta'][$id]['_price'],
                "$who child delete: parent rows exact");
            self::assertSame([], $this->auditRows);
        }

        // REST delete bypass, seller: dispatch passes a
        // no-force DELETE (trash preserved), the post
        // event alone resyncs the parent.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(4120, 'grouped',
            ['900000', '950000'], [4121, 4122]);
        $this->seedChild(4121, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4122, 'product', 'publish', 0,
            '950000');
        self::assertNull($this->dispatch(
            '/wc/v3/products/4121', 'DELETE', []),
            'seller trash DELETE passes dispatch');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4121]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4121, 'publish');
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4120]['_price'],
            'REST trash bypass: parent exact');
        self::assertSame([], $this->auditRows);

        // Admin batch delete shape: dispatch passes,
        // before_delete event resyncs. Seller batch
        // delete is refused at dispatch (test 3) and
        // never reaches the event.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->makeAdmin();
        $this->seedParent(4130, 'grouped',
            ['900000', '950000'], [4131, 4132]);
        $this->seedChild(4131, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4132, 'product', 'publish', 0,
            '950000');
        self::assertNull($this->dispatch(
            '/wc/v3/products/batch', 'POST',
            ['delete' => [4131]]),
            'admin batch delete passes dispatch');
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4131, $GLOBALS['jaam_test_posts'][4131]);
        unset($GLOBALS['jaam_test_posts'][4131],
            $GLOBALS['jaam_test_post_meta'][4131]);
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4130]['_price'],
            'admin batch delete: parent exact');

        // Child listed in two grouped parents: both
        // queue and resync; string-spelled _children
        // ids reverse-lookup too.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(4140, 'grouped',
            ['900000', '950000'], [4141, 4142]);
        $this->seedParent(4150, 'grouped',
            ['900000', '900000'], ['4141']);
        $GLOBALS['jaam_test_post_meta'][4150]['_children'] =
            ['4141'];
        $this->seedChild(4141, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4142, 'product', 'publish', 0,
            '950000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4141]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4141, 'publish');
        self::assertContains(4140,
            RestDispatchGuard::pendingSyncHealIds(),
            'first listing parent queued');
        self::assertContains(4150,
            RestDispatchGuard::pendingSyncHealIds(),
            'string _children parent queued');
        self::assertCount(2, $this->shutdownEntries($snap),
            'one registration per parent');
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4140]['_price']);
        self::assertSame([],
            $GLOBALS['jaam_test_post_meta'][4150]['_price']
                ?? [],
            'only child trashed: rows purge to empty');
        self::assertSame([], $this->auditRows);

        // REST restore shape (r19 E live defect): a
        // status PUT trash -> publish fires no
        // untrashed_post; the transition hook queues
        // the parent. Publish -> draft mirror too.
        foreach ([[4160, 'trash', 'publish',
                    ['900000', '950000']],
                  [4170, 'publish', 'draft',
                    ['950000', '950000']]] as
                 [$id, $old, $new, $rows]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            $this->seedParent($id, 'grouped',
                ['950000', '950000'], [$id + 1, $id + 2]);
            $this->seedChild($id + 1, 'product',
                $new, 0, '900000');
            $this->seedChild($id + 2, 'product',
                'publish', 0, '950000');
            $post = $GLOBALS['jaam_test_posts'][$id + 1];
            $post->ID = $id + 1;
            $snap = $this->shutdownSnapshot();
            RestDispatchGuard::
                queueParentSyncOnStatusTransition(
                    $new, $old, $post);
            self::assertContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "$old->$new queues grouped parent");
            $this->fireShutdown($snap);
            self::assertSame($rows,
                $GLOBALS['jaam_test_post_meta'][$id]
                    ['_price'],
                "$old->$new parent rows exact");
            self::assertSame([], $this->auditRows);
        }
        // Controls: creation and trash entry queue
        // nothing through the transition hook.
        $snap = $this->shutdownSnapshot();
        $post = $GLOBALS['jaam_test_posts'][4161];
        RestDispatchGuard::queueParentSyncOnStatusTransition(
            'publish', 'new', $post);
        RestDispatchGuard::queueParentSyncOnStatusTransition(
            'trash', 'publish', $post);
        RestDispatchGuard::queueParentSyncOnStatusTransition(
            'draft', 'pending', $post);
        self::assertSame([], $this->shutdownEntries($snap),
            'creation/trash/no-publish-change: no queue');
    }

    public function testChildEventControlsNoSpurious(): void
    {
        // Parent trash: no own sync queued, rows stand.
        $this->auditRows = [];
        $this->setSellerCaps();
        $this->seedParent(4200, 'grouped',
            ['900000', '950000'], [4201, 4202]);
        $this->seedChild(4201, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4202, 'product', 'publish', 0,
            '950000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4200]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4200, 'publish');
        self::assertNotContains(4200,
            RestDispatchGuard::pendingSyncHealIds(),
            'parent trash queues no own sync');
        self::assertSame([], $this->shutdownEntries($snap),
            'parent trash registers no shutdown');
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4200]['_price'],
            'parent trash rows stand');

        // Child trashed while parent in trash: skipped;
        // parent restore re-queues its OWN sync exact.
        $GLOBALS['jaam_test_posts'][4201]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4201, 'publish');
        self::assertNotContains(4200,
            RestDispatchGuard::pendingSyncHealIds(),
            'trashed parent not queued by child event');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4200]->post_status =
            'publish';
        RestDispatchGuard::queueParentSyncOnUntrash(
            4200, 'publish');
        self::assertContains(4200,
            RestDispatchGuard::pendingSyncHealIds(),
            'parent restore queues own sync');
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4200]['_price'],
            'restored parent exact excluding trashed child');
        self::assertSame([], $this->auditRows);

        // Grandparent: grouped parent listed in another
        // grouped parent, trashing it resyncs the
        // grandparent (and only the grandparent).
        $this->auditRows = [];
        $this->seedParent(4210, 'grouped',
            ['900000', '950000'], [4211, 4212]);
        $this->seedChild(4211, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4212, 'product', 'publish', 0,
            '950000');
        $this->seedParent(4220, 'grouped',
            ['900000', '980000'], [4210, 4221]);
        $GLOBALS['jaam_test_post_meta'][4210]['_price'] =
            ['900000', '950000'];
        $this->seedChild(4221, 'product', 'publish', 0,
            '980000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4210]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4210, 'publish');
        self::assertContains(4220,
            RestDispatchGuard::pendingSyncHealIds(),
            'grandparent queued on parent trash');
        self::assertNotContains(4210,
            RestDispatchGuard::pendingSyncHealIds(),
            'trashed parent itself not queued');
        $this->fireShutdown($snap);
        self::assertSame(['980000', '980000'],
            $GLOBALS['jaam_test_post_meta'][4220]['_price'],
            'grandparent exact excluding trashed parent');
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4210]['_price'],
            'trashed parent rows untouched');

        // Variable parent + variation trash/restore:
        // variable parents persist no _children, the
        // reverse lookup finds nothing, no spurious
        // queue (Woo object delete defers its own
        // validated sync on that surface).
        $this->auditRows = [];
        $this->seedParent(4230, 'variable',
            ['900000', '950000'], [4231, 4232],
            [4231, 4232]);
        unset($GLOBALS['jaam_test_post_meta'][4230]
            ['_children']);
        $this->seedVariation(4231, 4230, '900000');
        $this->seedVariation(4232, 4230, '950000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4231]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4231, 'publish');
        self::assertNotContains(4230,
            RestDispatchGuard::pendingSyncHealIds(),
            'variation trash: variable parent not queued');
        $GLOBALS['jaam_test_posts'][4231]->post_status =
            'publish';
        RestDispatchGuard::queueParentSyncOnUntrash(
            4231, 'publish');
        self::assertNotContains(4230,
            RestDispatchGuard::pendingSyncHealIds(),
            'variation restore: no spurious queue');
        self::assertSame([], $this->shutdownEntries($snap));
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4230]['_price'],
            'variable rows stand');

        // Variable product as grouped child: trashing it
        // resyncs the grouped parent.
        $this->auditRows = [];
        $this->seedParent(4240, 'grouped',
            ['900000', '950000'], [4241, 4242]);
        $this->seedChild(4241, 'product', 'publish', 0,
            '900000');
        $GLOBALS['jaam_test_product_types'][4241] =
            'variable';
        $this->seedChild(4242, 'product', 'publish', 0,
            '950000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4241]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4241, 'publish');
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4240]['_price'],
            'variable child trash: grouped parent exact');

        // Non-product post event: fast reject, no query.
        $queries = count($GLOBALS['wpdb']->reverseQueries);
        $GLOBALS['jaam_test_posts'][4250] = (object) [
            'post_type' => 'page',
            'post_status' => 'trash', 'post_parent' => 0];
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4250, 'publish');
        self::assertSame($queries,
            count($GLOBALS['wpdb']->reverseQueries),
            'non-product trash pays no reverse query');

        // Index-position LIKE false positive: child id 2
        // matches i:2; (the third index) in a parent
        // listing other children — verification drops it.
        $this->seedParent(4260, 'grouped',
            ['900000', '950000'], [4261, 4262, 4263]);
        $this->seedChild(4261, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4262, 'product', 'publish', 0,
            '950000');
        $this->seedChild(4263, 'product', 'publish', 0,
            '960000');
        $GLOBALS['jaam_test_posts'][2] = (object) [
            'post_type' => 'product',
            'post_status' => 'trash', 'post_parent' => 0];
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnChildEvent(
            2, 'publish');
        self::assertNotContains(4260,
            RestDispatchGuard::pendingSyncHealIds(),
            'index false positive verified away');
        self::assertSame([], $this->shutdownEntries($snap));

        // Crafted _children on a simple product queues
        // nothing (final-type verification).
        $this->seedParent(4270, 'simple',
            '900000', [4271]);
        $this->seedChild(4271, 'product', 'publish', 0,
            '900000');
        $GLOBALS['jaam_test_posts'][4271]->post_status =
            'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4271, 'publish');
        self::assertNotContains(4270,
            RestDispatchGuard::pendingSyncHealIds(),
            'simple parent with crafted _children: no queue');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 3. seller force/batch delete refusal ---- */

    public function testSellerForceBatchDeleteRefused(): void
    {
        $this->setSellerCaps();
        // Single force delete, every reachable spelling:
        // wc/v3, wc/v2, wc-analytics, variations nested,
        // coupons, case-variant route, force spellings
        // WP sanitizes to true.
        $refused = [
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => true], 'product_force_delete_forbidden'],
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => 'true'], 'product_force_delete_forbidden'],
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => 1], 'product_force_delete_forbidden'],
            ['/wc/v2/products/4301', 'DELETE',
             ['force' => 'yes'], 'product_force_delete_forbidden'],
            ['/wc-analytics/products/4301', 'DELETE',
             ['force' => true], 'product_force_delete_forbidden'],
            ['/WC/V3/PRODUCTS/4301', 'DELETE',
             ['force' => true], 'product_force_delete_forbidden'],
            ['/wc/v3/products/4300/variations/4301', 'DELETE',
             ['force' => true], 'product_force_delete_forbidden'],
            ['/wc/v3/coupons/4302', 'DELETE',
             ['force' => true], 'coupon_force_delete_forbidden'],
            // Batch delete always forces in Woo.
            ['/wc/v3/products/batch', 'POST',
             ['delete' => [4301]],
             'product_batch_delete_forbidden'],
            ['/wc/v3/products/batch', 'POST',
             ['create' => [['name' => 'x']],
              'delete' => [['id' => 4301]]],
             'product_batch_delete_forbidden'],
            ['/wc-analytics/products/batch', 'POST',
             ['delete' => [4301]],
             'product_batch_delete_forbidden'],
            ['/wc/v3/products/4300/variations/batch', 'POST',
             ['delete' => [4301]],
             'product_batch_delete_forbidden'],
            ['/wc/v3/coupons/batch', 'POST',
             ['delete' => [4302]],
             'coupon_batch_delete_forbidden'],
        ];
        foreach ($refused as [$route, $method, $params,
                              $reason]) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $result = $this->dispatch($route, $method, $params);
            self::assertInstanceOf('WP_Error', $result,
                "$method $route force/batch delete refused");
            self::assertSame('price_guard_rejected',
                $result->get_error_code(), $route);
            self::assertSame(403,
                $result->get_error_data()['status'], $route);
            self::assertSame($reason,
                $result->get_error_data()['details']['reason'],
                $route);
            self::assertStringContainsString('حذف',
                $result->get_error_message(),
                "$route Persian refusal message");
            self::assertStringContainsString('زباله‌دان',
                $result->get_error_message(),
                "$route message points at trash");
            self::assertCount(1, $this->auditRows,
                "$route refusal audited once");
            self::assertSame('price_single_rejected',
                $this->auditRows[0]['event'], $route);
            self::assertContains($reason, $this->reasons(),
                "$route audit reason");
        }

        // Already-refused variants stay refused: wc/v1
        // delete and the abilities product-delete.
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $result = $this->dispatch('/wc/v1/products/4301',
            'DELETE', ['force' => true]);
        self::assertInstanceOf('WP_Error', $result,
            'wc/v1 force delete refused');
        self::assertContains('rest_v1_write_forbidden',
            $this->surfaces());
        $this->auditRows = [];
        $GLOBALS['jaam_test_transients'] = [];
        $result = $this->dispatch(
            '/wp-abilities/v1/abilities/'
            . 'woocommerce/product-delete/run', 'POST',
            ['id' => 4301]);
        self::assertInstanceOf('WP_Error', $result,
            'abilities product-delete refused');
        self::assertContains('rest_ability_write_forbidden',
            $this->surfaces());

        // Trash/restore preserved: no force, force=false
        // spellings WP sanitizes to false, batch without
        // delete items, batch delete no-ops.
        $allowed = [
            ['/wc/v3/products/4301', 'DELETE', []],
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => false]],
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => 'false']],
            ['/wc/v3/products/4301', 'DELETE',
             ['force' => '0']],
            ['/wc/v3/products/4300/variations/4301',
             'DELETE', []],
            ['/wc/v3/coupons/4302', 'DELETE', []],
            ['/wc/v3/products/batch', 'POST',
             ['update' => [['id' => 4301,
                 'name' => 'عنوان']]]],
            ['/wc/v3/products/batch', 'POST',
             ['delete' => []]],
            ['/wc/v3/products/batch', 'POST',
             ['delete' => [0]]],
            ['/wc/v3/products/4301', 'PUT',
             ['status' => 'publish']],
        ];
        foreach ($allowed as [$route, $method, $params]) {
            $this->auditRows = [];
            self::assertNull(
                $this->dispatch($route, $method, $params),
                "$method $route trash/restore shape passes");
            self::assertSame([], $this->auditRows,
                "$method $route pass is unaudited");
        }

        // Admin force/batch unaffected.
        $this->makeAdmin();
        foreach ($refused as [$route, $method, $params]) {
            $this->auditRows = [];
            self::assertNull(
                $this->dispatch($route, $method, $params),
                "admin $method $route unaffected");
            self::assertSame([], $this->auditRows,
                "admin $method $route unaudited");
        }
    }

    /* ---- 4. QA witnesses (r19 mutations 13/14/17) ---- */

    public function testQaWitnessCreateBindUnknownType(): void
    {
        // Unknown object type '' on create: the persisted
        // type fallback must bind a grouped parent (and
        // only a grouped/variable one). Removing the
        // fallback turns the pending assertion red.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->seedParent(4400, 'grouped',
            ['50000', '950000'], [4401, 4402, 4403]);
        $this->seedChild(4401, 'product', 'publish', 0,
            '900000');
        $this->seedChild(4402, 'product', 'publish', 0,
            '950000');
        $this->seedChild(4403, 'product', 'draft', 0,
            '50000');
        $product->type = '';
        RestDispatchGuard::bindRestCreateSync($product, true);
        self::assertContains(4400,
            RestDispatchGuard::pendingSyncHealIds(),
            'unknown-type create binds via persisted type');
        RestDispatchGuard::applySyncHeal(4400);
        self::assertSame(['900000', '950000'],
            $GLOBALS['jaam_test_post_meta'][4400]['_price'],
            'unknown-type create resyncs exact');
        self::assertSame([], $this->auditRows);

        // Unknown type + persisted simple: no bind.
        $simple = $this->seedParent(4410, 'simple',
            '900000', []);
        $simple->type = '';
        RestDispatchGuard::bindRestCreateSync($simple, true);
        self::assertNotContains(4410,
            RestDispatchGuard::pendingSyncHealIds(),
            'unknown-type simple create binds nothing');

        // Creating check: an update (creating=false) of
        // a grouped parent binds nothing here — the
        // guard branch owns update binds. Removing the
        // creating check turns this red.
        $grouped = $this->seedParent(4420, 'grouped',
            ['900000', '950000'], [4421]);
        RestDispatchGuard::bindRestCreateSync($grouped, false);
        self::assertNotContains(4420,
            RestDispatchGuard::pendingSyncHealIds(),
            'creating=false binds nothing in create seam');
        RestDispatchGuard::bindRestCreateSync($grouped, true);
        self::assertContains(4420,
            RestDispatchGuard::pendingSyncHealIds(),
            'creating=true binds grouped create');
        RestDispatchGuard::bindSyncHeal(4420, false);
    }

    public function testQaWitnessRefreshRestPriceTypeCheck(): void
    {
        // Simple/variation objects are untouched by the
        // response refresh even when stored rows differ
        // or are empty — removing the type check would
        // rewrite the judged price prop from rows/''
        // and turn these red.
        $this->setSellerCaps();
        $simple = $this->seedParent(4430, 'simple',
            ['50000'], []);
        $simple->price = '900000';
        RestDispatchGuard::refreshRestPrice($simple);
        self::assertSame('900000', $simple->get_price(),
            'simple response price is its judged price');
        $empty = $this->seedParent(4440, 'simple', [], []);
        $empty->price = '900000';
        RestDispatchGuard::refreshRestPrice($empty);
        self::assertSame('900000', $empty->get_price(),
            'simple empty rows never blank the price');
        $variation = $this->seedVariation(4450, 4430,
            '900000');
        $GLOBALS['jaam_test_post_meta'][4450]['_price'] =
            ['50000'];
        RestDispatchGuard::refreshRestPrice($variation);
        self::assertSame('900000', $variation->get_price(),
            'variation response price untouched');
        // Grouped control still refreshes from rows.
        $grouped = $this->seedParent(4460, 'grouped',
            ['900000', '950000'], [4461]);
        $grouped->price = '50000';
        RestDispatchGuard::refreshRestPrice($grouped);
        self::assertSame('900000', $grouped->get_price(),
            'grouped response price refreshes exact');
    }

    /* ---- 5. wiring + isolation ---- */

    public function testRegisterWiresChildEventHooks(): void
    {
        $tags = ['woocommerce_after_product_object_save',
            'woocommerce_pre_delete_product',
            'wp_trash_post', 'before_delete_post',
            'untrashed_post', 'transition_post_status'];
        $before = [];
        foreach ($tags as $tag) {
            $before[$tag] = count(
                $GLOBALS['jaam_a_hooks'][$tag] ?? []);
        }
        PricingHooks::register();
        $expect = [
            'woocommerce_after_product_object_save' =>
                'queueGroupedParentSync',
            'woocommerce_pre_delete_product' =>
                'queueGroupedParentSyncOnDelete',
            'wp_trash_post' => 'queueParentSyncOnChildEvent',
            'before_delete_post' =>
                'queueParentSyncOnChildEvent',
            'untrashed_post' => 'queueParentSyncOnUntrash',
            'transition_post_status' =>
                'queueParentSyncOnStatusTransition',
        ];
        foreach ($expect as $tag => $method) {
            $entries = array_slice(
                $GLOBALS['jaam_a_hooks'][$tag] ?? [],
                $before[$tag]);
            self::assertCount(1, $entries,
                "$tag registered once");
            self::assertSame(
                [GroupedChildSync::class, $method],
                $entries[0][0], "$tag callback wired");
            if ('woocommerce_after_product_object_save'
                    !== $tag) {
                self::assertSame(
                    'transition_post_status' === $tag
                        ? 3 : 2, $entries[0][2],
                    "$tag receives id + post/status");
            }
        }
        // Isolation witness: no leaked products handler
        // is inherited by this suite (r19 QA seed fix).
        self::assertNull(
            $GLOBALS['jaam_d_products_handler'] ?? null,
            'products handler cleared in setUp');
    }
}
