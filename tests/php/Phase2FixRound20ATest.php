<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 20, agent A (core):
 * audit-round-20 wp-woo S2 + merchant S3.
 *
 * - Non-canonical _children: meta_data scalar /
 *   float / leading-zero / padded spellings plant
 *   verbatim, display+sync exact (Woo absints),
 *   but missed the r19 reverse lookup, so a later
 *   child trash/restore/delete/status left the
 *   grouped parent stale seller+admin zero audit.
 *   The unified sync now rewrites persisted
 *   _children to the canonical int array of the
 *   displayed children (order/dedupe/keys Woo
 *   parity, membership unjudged, empty stays
 *   empty, simple/missing untouched), and the
 *   reverse query+verification recognize every
 *   absint spelling for legacy/raw-planted rows.
 * - Batch-delete refusal message states the whole
 *   batch (create/update/delete) was not processed.
 */


use JaamStoreCore\Pricing\GroupedChildSync;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r20a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r20a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r20a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r20a_src . '/*/*.php') as $jaam_r20a_file) {
    require_once $jaam_r20a_file;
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
final class JaamR20LookupStore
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
                ??= new JaamR20LookupStore();
        }
    }
}

final class JaamR20aRequest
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

final class JaamR20aProduct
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
 * Fake $wpdb: price-history + lookup + the r20 reverse
 * _children lookup. get_col simulates the production
 * query over the seeded meta/posts fixtures: serialized
 * _children LIKE either pattern, joined to non-trashed
 * product posts, LIMIT honoured; every query recorded
 * so tests can assert the bounded shape.
 */
final class JaamR20aWpdb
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
    /** @var array<int,string[]> LIKE patterns per query */
    public array $reversePatterns = [];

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
        $this->reversePatterns[] = $args;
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
            $stored = self::storedMetaValue(
                $meta['_children']);
            foreach ($args as $pattern) {
                if (self::likeMatch(
                        (string) $pattern, $stored)) {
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

    /** meta_value column string WP would store. */
    private static function storedMetaValue(
        mixed $value
    ): string {
        if (is_array($value) || is_object($value)) {
            return serialize($value);
        }
        if (is_bool($value)) {
            return $value ? '1' : '';
        }
        return null === $value ? '' : (string) $value;
    }

    /** SQL LIKE: % any run, _ one char, \ escapes. */
    private static function likeMatch(
        string $pattern, string $subject
    ): bool {
        $regex = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            if ('\\' === $char && $i + 1 < $length) {
                $regex .= preg_quote($pattern[++$i], '/');
            } elseif ('%' === $char) {
                $regex .= '.*';
            } elseif ('_' === $char) {
                $regex .= '.';
            } else {
                $regex .= preg_quote($char, '/');
            }
        }
        return 1 === preg_match(
            '/\A' . $regex . '\z/s', $subject);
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



final class Phase2FixRound20ATest extends TestCase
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
        $this->resetFixtures();
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_r3c_cache'] = [];
        $GLOBALS['jaam_r15_lookup_callable'] = true;
        $GLOBALS['jaam_r15_lookup_refresh_calls'] = [];
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $GLOBALS['jaam_r17_term_reads'] = 0;
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR20aWpdb();
        $this->resetRequestStatics();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(4600, 4999) as $id) {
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
        $GLOBALS['jaam_d_products_handler'] = null;
    }

    private function resetFixtures(): void
    {
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_products_handler'] = null;
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_test_posts'] = [];
        $this->auditRows = [];
        $this->resetRequestStatics();
    }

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

    private function actor(bool $admin): string
    {
        $this->setSellerCaps();
        if ($admin) {
            $this->makeAdmin();
        }
        return $admin ? 'admin' : 'seller';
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

    /**
     * Parent with canonical children prop (what Woo's
     * object shows after absint) and $raw persisted
     * _children verbatim (the meta_data plant).
     *
     * @param string[]|string|null $rows
     * @param int[] $children
     */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        mixed $raw = '__canonical__',
        ?array $visible = null): JaamR20aProduct
    {
        $product = new JaamR20aProduct($id, '', '');
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $product->price = is_array($rows)
            ? ($rows[0] ?? '') : (string) ($rows ?? '');
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = ['_sku' => 'R20-' . $id,
            '_children' => '__canonical__' === $raw
                ? $children : $raw];
        if (null !== $rows) {
            $meta['_price'] = $rows;
        }
        $GLOBALS['jaam_test_post_meta'][$id] = $meta;
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'ID' => $id, 'post_type' => 'product',
            'post_status' => 'publish', 'post_parent' => 0];
        return $product;
    }

    /** @param string[]|string $price */
    private function seedChild(int $id, string $postType,
        string $status, int $parent, array|string $price): void
    {
        $GLOBALS['jaam_test_posts'][$id] = (object) [
            'ID' => $id, 'post_type' => $postType,
            'post_status' => $status, 'post_parent' => $parent];
        $GLOBALS['jaam_test_post_meta'][$id] = ['_price' => $price];
    }

    /** Grouped parent + 900k/950k published children. */
    private function seedGrouped(int $id, mixed $raw,
        array $canonical, array $rows): JaamR20aProduct
    {
        $product = $this->seedParent($id, 'grouped',
            $rows, $canonical, $raw);
        $this->seedChild($id + 1, 'product', 'publish', 0,
            '900000');
        $this->seedChild($id + 2, 'product', 'publish', 0,
            '950000');
        return $product;
    }

    private function meta(int $id, string $key): mixed
    {
        return $GLOBALS['jaam_test_post_meta'][$id][$key]
            ?? null;
    }

    private function applySync(int $id): void
    {
        RestDispatchGuard::bindSyncHeal($id, true);
        RestDispatchGuard::applySyncHeal($id);
    }

    /**
     * REST update plant: guard judges the routine
     * meta_data save, Woo persists _children verbatim
     * + its raw rows, record applies the unified sync.
     *
     * @param string[] $wooRows
     */
    private function restUpdatePlant(int $id, mixed $raw,
        array $wooRows): void
    {
        $product = $GLOBALS['jaam_d_products'][$id];
        $product->price = '50000';
        $request = new JaamR20aRequest(
            '/wc/v3/products/' . $id,
            ['id' => $id, 'meta_data' => [[
                'key' => '_children', 'value' => $raw]]],
            'PUT');
        $result = PricingHooks::guardProductRest(
            clone $product, $request);
        self::assertNotInstanceOf('WP_Error', $result,
            'routine meta_data update is allowed');
        $GLOBALS['jaam_test_post_meta'][$id]['_children']
            = $raw;
        $GLOBALS['jaam_test_post_meta'][$id]['_price']
            = $wooRows;
        PricingHooks::recordProductRest($product, $request);
    }

    /** Child trash event + shutdown-11 apply. */
    private function trashChild(int $childId): array
    {
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][$childId]->post_status
            = 'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            $childId, 'publish');
        $pending = RestDispatchGuard::pendingSyncHealIds();
        $this->fireShutdown($snap);
        return $pending;
    }

    private function dispatch(string $route, string $method,
        array $params = []): mixed
    {
        return RestDispatchGuard::guard(null, null,
            new JaamR20aRequest($route, $params, $method));
    }

    /* ---- 1. normalize on REST update, seller+admin ---- */

    public function testNormalizeOnRestUpdateSellerAdmin(): void
    {
        $id = 4600;
        foreach ([false, true] as $admin) {
            $who = $this->actor($admin);
            // [raw spelling, canonical, exact rows,
            //  rows after trashing the 900k child]
            $shapes = static fn (int $a, int $b): array => [
                [$a, [$a], ['900000', '900000'], []],
                [(string) $a, [$a],
                    ['900000', '900000'], []],
                ['0' . $a, [$a],
                    ['900000', '900000'], []],
                [' ' . $a . ' ', [$a],
                    ['900000', '900000'], []],
                [[(float) $a, $b], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
                [[$a + 0.5, $b + 0.9], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
                [['0' . $a, ' ' . $b], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
                [['+' . $a, $b . '.0'], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
                [[-$a, $b], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
                [['-' . $a . '.5', $b . ' '], [$a, $b],
                    ['900000', '950000'],
                    ['950000', '950000']],
            ];
            foreach ($shapes($id + 1, $id + 2) as $i =>
                     [$raw, $canonical, $rows, $after]) {
                // Rebuild spellings per parent id.
                $a = $id + 1;
                $b = $id + 2;
                [$raw, $canonical, $rows, $after] =
                    $shapes($a, $b)[$i];
                $this->auditRows = [];
                $this->seedGrouped($id, $raw, $canonical,
                    $rows);
                $this->restUpdatePlant($id, $raw, $rows);
                self::assertSame($canonical,
                    $this->meta($id, '_children'),
                    "$who update shape $i: _children "
                    . 'persisted canonical int array');
                self::assertSame($rows,
                    $this->meta($id, '_price'),
                    "$who update shape $i: rows exact");
                self::assertSame('900000',
                    $GLOBALS['jaam_d_products'][$id]
                        ->get_price(),
                    "$who update shape $i: response "
                    . 'price exact');
                self::assertSame([], $this->auditRows,
                    "$who update shape $i: zero audit");
                // Later child trash: parent exact, the
                // audit sequence that stood stale.
                $pending = $this->trashChild($a);
                self::assertContains($id, $pending,
                    "$who shape $i: child trash queues "
                    . 'normalized parent');
                self::assertSame($after,
                    $this->meta($id, '_price') ?? [],
                    "$who shape $i: rows exact after "
                    . 'child trash');
                if ([] !== $after) {
                    self::assertSame('950000',
                        $this->lastLookup()['min_price'],
                        "$who shape $i: lookup exact");
                }
                self::assertSame([], $this->auditRows,
                    "$who shape $i: trash zero audit");
                $id += 10;
            }
        }
    }

    /* ---- 2. create / form / conversion / empty ---- */

    public function testNormalizeOnCreateFormAndControls(): void
    {
        // REST create (insert hook binds the sync):
        // draft 50k child listed non-canonically, Woo
        // raw rows poisoned, seller+admin.
        foreach ([[4800, false], [4810, true]] as
                 [$id, $admin]) {
            $who = $this->actor($admin);
            $this->auditRows = [];
            $raw = [(float) ($id + 1), '0' . ($id + 2),
                $id + 3];
            $product = $this->seedGrouped($id, $raw,
                [$id + 1, $id + 2, $id + 3],
                ['50000', '950000']);
            $this->seedChild($id + 3, 'product', 'draft',
                0, '50000');
            $product->price = '50000';
            PricingHooks::recordProductRest($product,
                new JaamR20aRequest('/wc/v3/products',
                    ['type' => 'grouped', 'meta_data' => [[
                        'key' => '_children',
                        'value' => $raw]]], 'POST'),
                true);
            self::assertSame(
                [$id + 1, $id + 2, $id + 3],
                $this->meta($id, '_children'),
                "$who create: _children canonical, "
                . 'draft membership preserved');
            self::assertSame(['900000', '950000'],
                $this->meta($id, '_price'),
                "$who create: rows exact validated");
            self::assertSame('900000', $product->get_price(),
                "$who create: response price exact");
            self::assertSame([], $this->auditRows,
                "$who create: zero audit");
        }

        // Classic form save, seller scalar + admin float.
        foreach ([[4820, false], [4830, true]] as
                 [$id, $admin]) {
            $who = $this->actor($admin);
            $this->auditRows = [];
            $raw = $admin
                ? [(float) ($id + 1), $id + 2] : $id + 1;
            $canonical = $admin
                ? [$id + 1, $id + 2] : [$id + 1];
            $rows = $admin ? ['900000', '950000']
                : ['900000', '900000'];
            $this->seedGrouped($id, $raw, $canonical, $rows);
            $_POST = ['product-type' => 'grouped'];
            self::assertTrue(
                PricingHooks::guardSinglePrice($id),
                "$who form routine save allowed");
            $GLOBALS['jaam_test_post_meta'][$id]
                ['_children'] = $raw;
            $GLOBALS['jaam_test_post_meta'][$id]['_price']
                = $rows;
            PricingHooks::recordSinglePrice($id);
            $_POST = [];
            self::assertSame($canonical,
                $this->meta($id, '_children'),
                "$who form: _children canonical");
            self::assertSame($rows, $this->meta($id, '_price'),
                "$who form: rows exact");
            self::assertSame([], $this->auditRows,
                "$who form: zero audit");
        }

        // Products-batch update item: same guard +
        // insert-hook record seam per item.
        $this->actor(false);
        $this->auditRows = [];
        $this->seedGrouped(4960, '04961', [4961],
            ['900000', '900000']);
        $product = $GLOBALS['jaam_d_products'][4960];
        $request = new JaamR20aRequest(
            '/wc/v3/products/batch',
            ['id' => 4960, 'meta_data' => [[
                'key' => '_children', 'value' => '04961']]],
            'POST');
        self::assertNotInstanceOf('WP_Error',
            PricingHooks::guardProductRest(
                clone $product, $request),
            'batch update item allowed');
        $GLOBALS['jaam_test_post_meta'][4960]
            ['_children'] = '04961';
        PricingHooks::recordProductRest($product, $request);
        self::assertSame([4961],
            $this->meta(4960, '_children'),
            'batch update item: _children canonical');
        self::assertSame([], $this->auditRows);

        // Quick-edit (seller) and bulk-edit (admin)
        // title saves on a legacy non-canonical row:
        // the shutdown-11 sync normalizes it.
        foreach ([[4970, false, true],
                  [4980, true, false]] as
                 [$id, $admin, $quick]) {
            $who = $this->actor($admin);
            $this->auditRows = [];
            $this->seedGrouped($id, $id + 1, [$id + 1],
                ['900000', '900000']);
            $_REQUEST = $quick
                ? ['woocommerce_quick_edit' => '1'] : [];
            $snap = $this->shutdownSnapshot();
            self::assertTrue(
                PricingHooks::guardBulkQuickEditPrice(
                    $id, $GLOBALS['jaam_test_posts'][$id]),
                "$who quick/bulk routine save allowed");
            $this->fireShutdown($snap);
            $_REQUEST = [];
            self::assertSame([$id + 1],
                $this->meta($id, '_children'),
                "$who quick/bulk: _children canonical "
                . 'at shutdown 11');
            self::assertSame(['900000', '900000'],
                $this->meta($id, '_price'));
            self::assertSame([], $this->auditRows);
        }

        // Priced REST update beside meta_data (admin):
        // the priced branch binds the same sync.
        $this->actor(true);
        $this->auditRows = [];
        $this->seedGrouped(4995, '04996', [4996],
            ['900000', '900000']);
        $product = $GLOBALS['jaam_d_products'][4995];
        $request = new JaamR20aRequest(
            '/wc/v3/products/4995',
            ['id' => 4995, 'regular_price' => '900000',
             'meta_data' => [[
                 'key' => '_children', 'value' => '04996']]],
            'PUT');
        self::assertNotInstanceOf('WP_Error',
            PricingHooks::guardProductRest(
                clone $product, $request),
            'admin priced update allowed');
        $GLOBALS['jaam_test_post_meta'][4995]
            ['_children'] = '04996';
        PricingHooks::recordProductRest($product, $request);
        self::assertSame([4996],
            $this->meta(4995, '_children'),
            'admin priced update: _children canonical');
        self::assertSame(['900000', '900000'],
            $this->meta(4995, '_price'));

        // Variation save under a grouped parent with a
        // legacy row: shutdown-11 sync normalizes.
        $this->actor(false);
        $this->auditRows = [];
        $this->seedGrouped(4985, 4986, [4986],
            ['900000', '900000']);
        $variation = new JaamR20aProduct(4987, '50000', '');
        $variation->type = 'variation';
        $variation->parentId = 4985;
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueGroupedParentSync($variation);
        self::assertContains(4985,
            RestDispatchGuard::pendingSyncHealIds(),
            'variation save queues grouped parent');
        $this->fireShutdown($snap);
        self::assertSame([4986],
            $this->meta(4985, '_children'),
            'variation save: legacy row canonical');
        self::assertSame([], $this->auditRows);

        // Variable parent, stale _children from a
        // grouped conversion: sync normalizes the
        // stale list, variable rows stand exact.
        $this->actor(false);
        $this->auditRows = [];
        $this->seedParent(4840, 'variable',
            ['900000', '950000'], [4841, 4842],
            ['04841'], [4841, 4842]);
        $this->seedChild(4841, 'product_variation',
            'publish', 4840, '900000');
        $this->seedChild(4842, 'product_variation',
            'publish', 4840, '950000');
        $this->applySync(4840);
        self::assertSame([4841],
            $this->meta(4840, '_children'),
            'variable stale _children canonical');
        self::assertSame(['900000', '950000'],
            $this->meta(4840, '_price'),
            'variable rows exact');
        self::assertSame([], $this->auditRows);

        // Simple product crafted _children: sync drops
        // on final type, meta untouched inert.
        $this->seedParent(4850, 'simple', '900000',
            [4851], 4851);
        $this->seedChild(4851, 'product', 'publish', 0,
            '900000');
        $this->applySync(4850);
        self::assertSame(4851, $this->meta(4850, '_children'),
            'simple crafted _children untouched');
        self::assertSame('900000', $this->meta(4850, '_price'),
            'simple price untouched');

        // Unknown final type on the type-clear path:
        // normalization gate holds, meta untouched
        // (only a proven grouped/variable parent is
        // rewritten).
        $this->seedParent(4990, 'grouped', ['900000'],
            [4991], 4991);
        $this->seedChild(4991, 'product', 'publish', 0,
            '900000');
        unset($GLOBALS['jaam_test_product_types'][4990],
            $GLOBALS['jaam_d_products'][4990]);
        RestDispatchGuard::queueTypeClear(4990);
        RestDispatchGuard::applyTypeClear(4990);
        self::assertSame(4991, $this->meta(4990, '_children'),
            'unknown type: _children not normalized');
        self::assertSame([], $this->auditRows);

        // Missing _children row: never created, the
        // product-object fallback still proves rows.
        $this->seedGrouped(4860, [4861, 4862],
            [4861, 4862], ['900000', '950000']);
        unset($GLOBALS['jaam_test_post_meta'][4860]
            ['_children']);
        $this->applySync(4860);
        self::assertArrayNotHasKey('_children',
            $GLOBALS['jaam_test_post_meta'][4860],
            'missing _children row not created');
        self::assertSame(['900000', '950000'],
            $this->meta(4860, '_price'),
            'fallback rows exact');

        // Empty spellings: canonical empty array,
        // poison rows purge, no invented price.
        $id = 4870;
        foreach (['', 0, 'abc',
                  [0, '', false, null, [4871]], []] as
                 $raw) {
            $this->auditRows = [];
            $this->seedParent($id, 'grouped',
                ['50000', '50000'], [], $raw);
            $this->seedChild($id + 1, 'product', 'publish',
                0, '900000');
            $this->applySync($id);
            self::assertSame([], $this->meta($id, '_children'),
                "empty shape $id: _children canonical []");
            self::assertSame([], $this->meta($id, '_price')
                ?? [], "empty shape $id: rows purge");
            self::assertSame([], $this->auditRows);
            $id += 10;
        }
    }

    /* ---- 3. order / dedupe / keys / membership ---- */

    public function testCanonicalParityOrderDedupeKeys(): void
    {
        $this->actor(false);

        // Order + first-occurrence keys preserved,
        // duplicates/zero/nested/null dropped exactly
        // as array_filter(wp_parse_id_list(...)).
        $this->seedGrouped(4900,
            [5 => 4902, 2 => '04901', 9 => 4902,
             12 => 0, 13 => [4901], 14 => null],
            [4902, 4901], ['900000', '950000']);
        $this->applySync(4900);
        self::assertSame([5 => 4902, 2 => 4901],
            $this->meta(4900, '_children'),
            'order/keys/dedupe Woo parity');
        self::assertSame(['900000', '950000'],
            $this->meta(4900, '_price'));

        // Duplicate spellings dedupe to first key.
        $this->seedGrouped(4910,
            ['04911', 4911, (float) 4911],
            [4911], ['900000', '900000']);
        $this->applySync(4910);
        self::assertSame([4911],
            $this->meta(4910, '_children'),
            'duplicate spellings dedupe');

        // Membership unjudged: draft, dead, variation
        // and self ids stand; rows count only the
        // validated published child.
        $this->seedGrouped(4920,
            ['04923', 999997, 4924, 4920, 4921],
            [4923, 999997, 4924, 4920, 4921],
            ['900000', '900000']);
        $this->seedChild(4923, 'product', 'draft', 0,
            '50000');
        $this->seedChild(4924, 'product_variation',
            'publish', 0, '50000');
        $this->applySync(4920);
        self::assertSame(
            [4923, 999997, 4924, 4920, 4921],
            $this->meta(4920, '_children'),
            'membership preserved, spelling canonical');
        self::assertSame(['900000', '900000'],
            $this->meta(4920, '_price'),
            'rows validated only');

        // Scalar comma string is ONE child ((array)
        // cast before wp_parse_id_list, no splitting).
        $this->seedGrouped(4930, '4931,4932', [4931],
            ['900000', '900000']);
        $this->applySync(4930);
        self::assertSame([4931],
            $this->meta(4930, '_children'),
            'scalar comma string: first id only');
        self::assertSame(['900000', '900000'],
            $this->meta(4930, '_price'));

        // Bool scalar: true is child 1, false empty.
        $this->seedParent(4940, 'grouped',
            ['50000', '50000'], [1], true);
        $this->applySync(4940);
        self::assertSame([1], $this->meta(4940, '_children'),
            'bool true canonicalizes to [1]');
        self::assertSame([], $this->meta(4940, '_price')
            ?? [], 'child 1 unvalidated: rows purge');
        $this->seedParent(4950, 'grouped',
            ['50000', '50000'], [], false);
        $this->applySync(4950);
        self::assertSame([], $this->meta(4950, '_children'),
            'bool false canonicalizes to []');
        self::assertSame([], $this->auditRows);
    }

    /* ---- 4. legacy/raw reverse lookup ---- */

    public function testLegacyReverseLookupChildEvents(): void
    {
        // Planted WITHOUT the unified sync (legacy row
        // or raw surface): the broadened reverse query
        // + canonical verification must still queue
        // the parent on child trash, and the sync then
        // normalizes the row.
        $id = 4600;
        $shapes = static fn (int $a, int $b): array => [
            [$a, [$a], ['900000', '900000'], []],
            ['0' . $a, [$a], ['900000', '900000'], []],
            [' ' . $a, [$a], ['900000', '900000'], []],
            [$a . '.5', [$a], ['900000', '900000'], []],
            [[(float) $a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[$a + 0.5, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[-$a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[-$a - 0.5, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [['0' . $a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[' ' . $a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [['+' . $a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[$a . '.0', $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [[$a . ' ', $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
            [['-' . $a, $b], [$a, $b],
                ['900000', '950000'], ['950000', '950000']],
        ];
        foreach (range(0, 13) as $i) {
            $this->actor(false);
            $this->resetFixtures();
            $a = $id + 1;
            $b = $id + 2;
            [$raw, $canonical, $rows, $after] =
                $shapes($a, $b)[$i];
            $this->seedGrouped($id, $raw, $canonical, $rows);
            $pending = $this->trashChild($a);
            self::assertContains($id, $pending,
                "legacy shape $i: child trash queues "
                . 'non-canonical parent');
            self::assertSame($after,
                $this->meta($id, '_price') ?? [],
                "legacy shape $i: rows exact after trash");
            self::assertSame($canonical,
                $this->meta($id, '_children'),
                "legacy shape $i: sync normalized row");
            self::assertSame([], $this->auditRows,
                "legacy shape $i: zero audit");
            $sql = $GLOBALS['wpdb']->reverseQueries[
                count($GLOBALS['wpdb']->reverseQueries) - 1];
            self::assertStringContainsString(
                "meta_key = '_children'", $sql);
            self::assertStringContainsString('LIMIT 250',
                $sql, 'reverse lookup bounded');
            $patterns = $GLOBALS['wpdb']->reversePatterns[
                count($GLOBALS['wpdb']->reversePatterns) - 1];
            self::assertCount(10, $patterns,
                'ten absint-spelling patterns');
            self::assertContains('%i:' . $a . ';%',
                $patterns);
            self::assertContains('%d:' . $a . '.%',
                $patterns);
            $id += 10;
        }

        // Restore / status / delete mirrors, admin too.
        // Admin scalar parent, child REST restore
        // (trash -> publish transition).
        $this->actor(true);
        $this->resetFixtures();
        $this->seedGrouped(4800, 4801, [4801],
            ['950000', '950000']);
        $GLOBALS['jaam_test_posts'][4801]->post_status
            = 'publish';
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnStatusTransition(
            'publish', 'trash',
            $GLOBALS['jaam_test_posts'][4801]);
        self::assertContains(4800,
            RestDispatchGuard::pendingSyncHealIds(),
            'admin scalar: restore queues parent');
        $this->fireShutdown($snap);
        self::assertSame(['900000', '900000'],
            $this->meta(4800, '_price'),
            'admin scalar: rows exact after restore');
        self::assertSame([4801],
            $this->meta(4800, '_children'));
        self::assertSame([], $this->auditRows);

        // Seller leading-zero parent, publish -> draft.
        $this->actor(false);
        $this->resetFixtures();
        $this->seedGrouped(4810, ['04811', 4812],
            [4811, 4812], ['900000', '950000']);
        $GLOBALS['jaam_test_posts'][4811]->post_status
            = 'draft';
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnStatusTransition(
            'draft', 'publish',
            $GLOBALS['jaam_test_posts'][4811]);
        self::assertContains(4810,
            RestDispatchGuard::pendingSyncHealIds(),
            'seller leading-zero: unpublish queues');
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $this->meta(4810, '_price'));
        self::assertSame([4811, 4812],
            $this->meta(4810, '_children'));
        self::assertSame([], $this->auditRows);

        // Admin float parent, permanent child delete.
        $this->actor(true);
        $this->resetFixtures();
        $this->seedGrouped(4820, [(float) 4821, 4822],
            [4821, 4822], ['900000', '950000']);
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4821, $GLOBALS['jaam_test_posts'][4821]);
        self::assertContains(4820,
            RestDispatchGuard::pendingSyncHealIds(),
            'admin float: delete queues parent');
        unset($GLOBALS['jaam_test_posts'][4821],
            $GLOBALS['jaam_test_post_meta'][4821]);
        $this->fireShutdown($snap);
        self::assertSame(['950000', '950000'],
            $this->meta(4820, '_price'),
            'admin float: rows exact after delete');
        self::assertSame([4821, 4822],
            $this->meta(4820, '_children'),
            'dead id membership stands canonical');
        self::assertSame([], $this->auditRows);

        // Seller padded parent, untrash restore; and
        // the same child in two legacy parents.
        $this->actor(false);
        $this->resetFixtures();
        $this->seedGrouped(4830, [' 4831', 4832],
            [4831, 4832], ['950000', '950000']);
        $this->seedParent(4840, 'grouped',
            ['950000', '950000'], [4831], 4831);
        $GLOBALS['jaam_test_posts'][4831]->post_status
            = 'publish';
        $snap = $this->shutdownSnapshot();
        RestDispatchGuard::queueParentSyncOnUntrash(
            4831, 'publish');
        $pending = RestDispatchGuard::pendingSyncHealIds();
        self::assertContains(4830, $pending,
            'padded parent queued on restore');
        self::assertContains(4840, $pending,
            'scalar second parent queued on restore');
        $this->fireShutdown($snap);
        self::assertSame(['900000', '950000'],
            $this->meta(4830, '_price'));
        self::assertSame(['900000', '900000'],
            $this->meta(4840, '_price'));
        self::assertSame([4831, 4832],
            $this->meta(4830, '_children'));
        self::assertSame([4831],
            $this->meta(4840, '_children'));
        self::assertSame([], $this->auditRows);
    }

    /* ---- 5. crafted false positives ---- */

    public function testReverseFalsePositivesNoQueue(): void
    {
        $this->actor(false);
        // Each crafted parent nominates (or not) but
        // canonical verification / type / trash /
        // self checks must queue nothing for child
        // 4901, rows and meta untouched.
        $cases = [
            // [parent id, type, raw, status]
            [4900, 'grouped', [49010, 4902], 'publish'],
            [4900, 'grouped', ['49010'], 'publish'],
            [4900, 'grouped', ['14901'], 'publish'],
            [4900, 'grouped', 14901, 'publish'],
            [4900, 'grouped', 49010, 'publish'],
            [4900, 'grouped', [4901 => 9999], 'publish'],
            [4900, 'grouped', [[4901]], 'publish'],
            [4900, 'grouped', ['x4901'], 'publish'],
            [4900, 'simple', [4901], 'publish'],
            [4900, 'grouped', [4901, 4902], 'trash'],
        ];
        foreach ($cases as $i =>
                 [$id, $type, $raw, $status]) {
            $this->resetFixtures();
            $this->seedParent($id, $type,
                ['950000', '950000'], [4902], $raw);
            $GLOBALS['jaam_test_posts'][$id]->post_status
                = $status;
            $this->seedChild(4901, 'product', 'publish',
                0, '900000');
            $this->seedChild(4902, 'product', 'publish',
                0, '950000');
            $snap = $this->shutdownSnapshot();
            $GLOBALS['jaam_test_posts'][4901]->post_status
                = 'trash';
            RestDispatchGuard::queueParentSyncOnChildEvent(
                4901, 'publish');
            self::assertNotContains($id,
                RestDispatchGuard::pendingSyncHealIds(),
                "false positive $i: no queue");
            self::assertSame([], $this->shutdownEntries($snap),
                "false positive $i: no registration");
            self::assertSame($raw,
                $this->meta($id, '_children'),
                "false positive $i: meta untouched");
            self::assertSame(['950000', '950000'],
                $this->meta($id, '_price'),
                "false positive $i: rows untouched");
            self::assertSame([], $this->auditRows);
        }

        // Self-listing parent trashing: no own sync.
        $this->resetFixtures();
        $this->seedParent(4910, 'grouped',
            ['900000', '950000'], [4910, 4912],
            [4910, 4912]);
        $this->seedChild(4912, 'product', 'publish', 0,
            '950000');
        $snap = $this->shutdownSnapshot();
        $GLOBALS['jaam_test_posts'][4910]->post_status
            = 'trash';
        RestDispatchGuard::queueParentSyncOnChildEvent(
            4910, 'publish');
        self::assertNotContains(4910,
            RestDispatchGuard::pendingSyncHealIds(),
            'self-listing parent: no own queue');
        self::assertSame([], $this->shutdownEntries($snap));
        self::assertSame([], $this->auditRows);
    }

    /* ---- 6. batch-delete whole-batch message ---- */

    public function testBatchDeleteMessageWholeBatch(): void
    {
        $this->actor(false);
        $batches = [
            ['/wc/v3/products/batch',
             ['create' => [['name' => 'x']],
              'update' => [['id' => 4601,
                  'name' => 'y']],
              'delete' => [4602]],
             'product_batch_delete_forbidden'],
            ['/wc/v3/coupons/batch',
             ['create' => [['code' => 'x']],
              'delete' => [4602]],
             'coupon_batch_delete_forbidden'],
            ['/wc/v3/products/4600/variations/batch',
             ['create' => [['regular_price' => '1']],
              'delete' => [4601]],
             'product_batch_delete_forbidden'],
            ['/wc-analytics/products/batch',
             ['delete' => [4601]],
             'product_batch_delete_forbidden'],
        ];
        foreach ($batches as [$route, $params, $reason]) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $result = $this->dispatch($route, 'POST', $params);
            self::assertInstanceOf('WP_Error', $result,
                "$route batch delete refused");
            self::assertSame(403,
                $result->get_error_data()['status']);
            self::assertSame($reason,
                $result->get_error_data()['details']['reason']);
            $message = $result->get_error_message();
            self::assertStringContainsString(
                'هیچ‌کدام از آیتم‌های این دسته', $message,
                "$route message: whole batch not done");
            self::assertStringContainsString('ساخت', $message,
                "$route message names creates");
            self::assertStringContainsString(
                'به‌روزرسانی', $message,
                "$route message names updates");
            self::assertStringContainsString(
                'انجام نشد', $message);
            self::assertStringContainsString(
                'زباله‌دان', $message,
                "$route message points at trash");
            self::assertCount(1, $this->auditRows,
                "$route one audit");
            self::assertContains($reason, $this->reasons());
        }

        // Single force-delete message unchanged: only
        // the one item was refused there.
        $this->auditRows = [];
        $result = $this->dispatch('/wc/v3/products/4601',
            'DELETE', ['force' => true]);
        self::assertInstanceOf('WP_Error', $result);
        self::assertStringContainsString('چیزی حذف نشد',
            $result->get_error_message());
        self::assertStringNotContainsString(
            'آیتم‌های این دسته', $result->get_error_message(),
            'single delete: no whole-batch claim');

        // Batch without delete and admin batch pass.
        $this->auditRows = [];
        self::assertNull($this->dispatch(
            '/wc/v3/products/batch', 'POST',
            ['create' => [['name' => 'x']]]),
            'create-only batch passes');
        self::assertSame([], $this->auditRows);
        $this->actor(true);
        $this->auditRows = [];
        self::assertNull($this->dispatch(
            '/wc/v3/products/batch', 'POST',
            ['create' => [['name' => 'x']],
             'delete' => [4601]]),
            'admin batch delete unaffected');
        self::assertSame([], $this->auditRows);
    }
}
