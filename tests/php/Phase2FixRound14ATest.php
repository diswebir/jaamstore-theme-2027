<?php
declare(strict_types=1);

/**
 * Phase 2 micro-fix round 14, agent A (core):
 * audit-round-14 synthesis A items.
 *
 * - pricedChildPrices validation (security §3.1,
 *   architect): the r13 E synced-child stand collected
 *   the first _price of every get_children() id with no
 *   type/status/visibility/parent/self check, so a
 *   private variation or a fake/draft/private/self/
 *   variation grouped child legitimised a cheap parent
 *   _price row under a clear-to-null audit, and
 *   duplicate rows stood unchecked. The stand now
 *   proves the exact rows Woo's sync writes from
 *   validated children: variable = DISTINCT _price
 *   values of get_visible_children() re-validated as
 *   published variations of this parent (pinned
 *   sync_price); grouped = exactly [min, max] of
 *   published, parentless `product` children.
 *   Draft/private grouped decision, locked here: Woo's
 *   grouped sync (update_prices_from_children) reads
 *   raw _children ids with no status check and would
 *   sync a draft/private child's price, but the
 *   grouped storefront display only shows viewable
 *   (published) children, so a draft/private row is a
 *   display/filter price for a child nobody can view
 *   or buy — excluded, cheap rows purge/resync away.
 *   Legit published children keep exact synced rows.
 * - Stale grouped purge (security §3.2): a child
 *   reprice plus a routine parent save deleted ALL
 *   _price rows when one was stale. Rows resync to the
 *   exact validated rows. (r15 flip: the r14
 *   has-current gate purged all-stale / poison-only
 *   rows beside legit children; non-empty validated
 *   rows now always resync exact, purge only when the
 *   validated rows are empty — locks below flipped.)
 * - N+1 (seo-perf): child post/meta caches primed in
 *   chunks of 250, array_flip membership, early exit
 *   on empty price prop, large-N counter lock, children
 *   never sliced. (r16 flip: empty stored rows no
 *   longer early-exit — they heal from validated
 *   children, chunk-primed scan, empty validated stays
 *   empty; lock below flipped.)
 * - REST padded type (wp-woo §2): clearTypeClearProps
 *   trimmed the posted type, so " variable" wiped
 *   price/date props on a product Woo keeps simple.
 *   Gate is strtolower only (Woo factory classname
 *   set); padded batch seller+admin props stand, purge
 *   dropped audit-only, deep padded cut reverted by
 *   the post-save backstop.
 */

use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r14a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r14a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r14a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r14a_src . '/*/*.php') as $jaam_r14a_file) {
    require_once $jaam_r14a_file;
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

final class JaamR14aRequest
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

final class JaamR14aProduct
{
    public string $type = 'simple';
    public string $price = '500000';
    /** @var int[] */
    public array $children = [];
    /** @var int[]|null */
    public ?array $visible = null;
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

/** Fake $wpdb: price-history seam, filtered per product. */
final class JaamR14aWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $wc_product_meta_lookup =
        'wp_wc_product_meta_lookup';
    /** @var array<int,array<string,mixed>> */
    public array $prices = [];
    /** @var array<int,array<string,mixed>> */
    public array $lookupUpdates = [];

    public function update(string $table, array $data,
        array $where): int
    {
        if (str_contains($table, 'wc_product_meta_lookup')) {
            $this->lookupUpdates[] = $data + $where;
        }
        return 1;
    }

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

final class Phase2FixRound14ATest extends TestCase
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
                  'jaam_test_posts', 'jaam_r14_meta_prime_chunks',
                  'jaam_r14_post_prime_chunks', 'wpdb'] as $key) {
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
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $GLOBALS['wpdb'] = new JaamR14aWpdb();
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $_REQUEST = $_POST = $_GET = [];
        foreach (range(900, 1100) as $id) {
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

    /**
     * Parent with retained regular/sale/dates beside the
     * given _price rows, as at applyTypeClear time.
     *
     * @param string[]|string|null $rows
     * @param int[] $children
     * @param int[]|null $visible
     */
    private function seedParent(int $id, string $type,
        array|string|null $rows, array $children,
        ?array $visible = null): JaamR14aProduct
    {
        $product = new JaamR14aProduct($id);
        $product->type = $type;
        $product->children = $children;
        $product->visible = $visible;
        $GLOBALS['jaam_d_products'][$id] = $product;
        $GLOBALS['jaam_test_product_types'][$id] = $type;
        $meta = [
            '_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R14-TYPE',
        ];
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

    /** Queue + apply; returns parent meta, residue checked. */
    private function apply(int $id): array
    {
        RestDispatchGuard::bindTypeClear($id, true);
        RestDispatchGuard::applyTypeClear($id);
        $meta = $GLOBALS['jaam_test_post_meta'][$id];
        self::assertArrayNotHasKey('_regular_price', $meta,
            'retained regular purged per-key');
        self::assertArrayNotHasKey('_sale_price', $meta);
        self::assertArrayNotHasKey(
            '_sale_price_dates_from', $meta);
        self::assertArrayNotHasKey('_sale_price_dates_to', $meta);
        self::assertSame('R14-TYPE', $meta['_sku']);
        return $meta;
    }

    /* ---- 1. variable: visible variations only ---- */

    public function testVariableVisibleOnlyValidation(): void
    {
        // Legit exact synced rows stand; a private
        // variation outside the visible set is ignored.
        $this->seedParent(900, 'variable',
            ['900000', '950000'], [901, 902, 903], [901, 902]);
        $this->seedChild(901, 'product_variation',
            'publish', 900, '900000');
        $this->seedChild(902, 'product_variation',
            'publish', 900, '950000');
        $this->seedChild(903, 'product_variation',
            'private', 900, '50000');
        $meta = $this->apply(900);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'legit visible synced rows stand exact');

        // Private variation price legitimising the retained
        // row (not visible): resync to visible rows only
        // (r15 flip; cheap row never stands).
        $this->seedParent(910, 'variable', '50000',
            [911, 912], [911]);
        $this->seedChild(911, 'product_variation',
            'publish', 910, '900000');
        $this->seedChild(912, 'product_variation',
            'private', 910, '50000');
        $meta = $this->apply(910);
        self::assertSame(['900000'], $meta['_price'],
            'private variation row resyncs to visible only');

        // Published but hidden (hide-out-of-stock) variation:
        // in get_children(), not in get_visible_children(),
        // status publish — only the visible set excludes it.
        $this->seedParent(915, 'variable', '50000',
            [916, 917], [916]);
        $this->seedChild(916, 'product_variation',
            'publish', 915, '900000');
        $this->seedChild(917, 'product_variation',
            'publish', 915, '50000');
        $meta = $this->apply(915);
        self::assertSame(['900000'], $meta['_price'],
            'hidden publish variation row resyncs visible');

        // Private id injected into the visible list
        // (children filter): status re-validation resyncs
        // to the legit visible row only (r15 flip).
        $this->seedParent(920, 'variable', '50000',
            [921, 922], [921, 922]);
        $this->seedChild(921, 'product_variation',
            'publish', 920, '900000');
        $this->seedChild(922, 'product_variation',
            'private', 920, '50000');
        $meta = $this->apply(920);
        self::assertSame(['900000'], $meta['_price'],
            'injected private visible id resyncs legit');

        // Wrong-parent, non-variation, fake and self ids
        // in the visible list never legitimise a row.
        foreach ([930 => ['product_variation', 'publish', 999],
                  940 => ['product', 'publish', 0],
                  950 => ['page', 'publish', 0]] as
                 $id => [$postType, $status, $parent]) {
            $this->seedParent($id, 'variable', '50000',
                [$id + 1], [$id + 1]);
            $this->seedChild($id + 1, $postType, $status,
                $parent, '50000');
            $meta = $this->apply($id);
            self::assertArrayNotHasKey('_price', $meta,
                "$postType wrong-parent/non-variation purges");
        }
        $this->seedParent(960, 'variable', '50000',
            [999999, 960], [999999, 960]);
        $meta = $this->apply(960);
        self::assertArrayNotHasKey('_price', $meta,
            'fake/self visible ids purge');

        // Duplicate parent rows resync to the distinct set.
        $this->seedParent(970, 'variable',
            ['900000', '900000', '900000'], [971, 972]);
        $this->seedChild(971, 'product_variation',
            'publish', 970, '900000');
        $this->seedChild(972, 'product_variation',
            'publish', 970, '950000');
        $meta = $this->apply(970);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'duplicate rows resynced distinct');

        // Stale remainder + wrong order resync sorted exact.
        $this->seedParent(980, 'variable',
            ['950000', '800000'], [981, 982]);
        $this->seedChild(981, 'product_variation',
            'publish', 980, '900000');
        $this->seedChild(982, 'product_variation',
            'publish', 980, '950000');
        $meta = $this->apply(980);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'stale variable rows resynced sorted');

        // Woo variable sync keeps "0" and DISTINCT values
        // across multi-row children.
        $this->seedParent(990, 'variable',
            ['0', '850000', '900000', '950000'], [991, 992]);
        $this->seedChild(991, 'product_variation',
            'publish', 990, ['900000', '850000', '0']);
        $this->seedChild(992, 'product_variation',
            'publish', 990, ['950000', '900000']);
        $meta = $this->apply(990);
        self::assertSame(['0', '850000', '900000', '950000'],
            $meta['_price'], 'distinct multi-row sync stands');

        // REST price prop: private price cleared, visible kept.
        foreach ([['50000', ''], ['900000', '900000']]
                 as [$price, $kept]) {
            $product = $this->seedParent(995, 'variable',
                $price, [996, 997], [996]);
            $product->price = $price;
            $this->seedChild(996, 'product_variation',
                'publish', 995, '900000');
            $this->seedChild(997, 'product_variation',
                'private', 995, '50000');
            RestDispatchGuard::clearTypeClearProps(
                $product, 'variable');
            self::assertSame($kept, $product->price,
                "REST prop $price");
            self::assertSame('', $product->regular);
            self::assertNull($product->from);
        }
    }

    /* ---- 2. grouped: exact [min, max], validated ---- */

    public function testGroupedValidationExactMinMax(): void
    {
        // Legit published children: exact [min, max] stands,
        // middle child price is not a synced row.
        $this->seedParent(1000, 'grouped',
            ['900000', '950000'], [1001, 1002, 1003]);
        $this->seedChild(1001, 'product', 'publish', 0, '950000');
        $this->seedChild(1002, 'product', 'publish', 0, '900000');
        $this->seedChild(1003, 'product', 'publish', 0, '920000');
        $meta = $this->apply(1000);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'legit grouped min/max stands');
        $this->seedParent(1000, 'grouped', ['920000'],
            [1001, 1002, 1003]);
        $meta = $this->apply(1000);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'middle-only row resyncs exact min/max (r15)');

        // Fake / self / variation / wrong-parent /
        // non-product cheap child only: rows purge.
        $shapes = [
            // [parent, children, child seed or null]
            [1010, [999998], null],
            [1020, [1020], null],
            [1030, [1031], ['product_variation', 'publish', 999]],
            [1040, [1041], ['product_variation', 'publish', 1040]],
            [1050, [1051], ['product', 'publish', 999]],
            [1060, [1061], ['page', 'publish', 0]],
        ];
        foreach ($shapes as [$id, $children, $seed]) {
            $this->seedParent($id, 'grouped',
                ['50000', '50000'], $children);
            if (null !== $seed) {
                $this->seedChild($children[0], $seed[0],
                    $seed[1], $seed[2], '50000');
            }
            $meta = $this->apply($id);
            self::assertArrayNotHasKey('_price', $meta,
                "grouped cheap child shape $id purges");
        }

        // Draft/private/trash/pending cheap child only:
        // excluded by the locked decision (see header),
        // cheap rows purge.
        foreach (['draft', 'private', 'trash', 'pending']
                 as $i => $status) {
            $id = 1070 + $i * 10;
            $this->seedParent($id, 'grouped',
                ['50000', '50000'], [$id + 1]);
            $this->seedChild($id + 1, 'product', $status,
                0, '50000');
            $meta = $this->apply($id);
            self::assertArrayNotHasKey('_price', $meta,
                "grouped $status cheap child purges");
        }

        // Draft cheap + real children, rows Woo synced
        // during conversion [50000, 950000]: resync to
        // the real [min, max], cheap row gone.
        $this->seedParent(1110, 'grouped',
            ['50000', '950000'], [1111, 1112, 1113]);
        $this->seedChild(1111, 'product', 'draft', 0, '50000');
        $this->seedChild(1112, 'product', 'publish', 0, '900000');
        $this->seedChild(1113, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1110);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'draft-cheap grouped resynced to real min/max');

        // Duplicate rows / single-child shape resync exact.
        $this->seedParent(1120, 'grouped',
            ['900000', '900000', '900000'], [1121, 1122]);
        $this->seedChild(1121, 'product', 'publish', 0, '900000');
        $this->seedChild(1122, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1120);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'duplicate grouped rows resynced');
        $this->seedParent(1130, 'grouped', ['900000'], [1131]);
        $this->seedChild(1131, 'product', 'publish', 0, '900000');
        $meta = $this->apply(1130);
        self::assertSame(['900000', '900000'], $meta['_price'],
            'single grouped child syncs price twice');

        // Grouped sync array_filter drops "0".
        $this->seedParent(1140, 'grouped',
            ['0', '900000'], [1141, 1142]);
        $this->seedChild(1141, 'product', 'publish', 0, '0');
        $this->seedChild(1142, 'product', 'publish', 0, '900000');
        $meta = $this->apply(1140);
        self::assertSame(['900000', '900000'], $meta['_price'],
            'grouped zero child filtered from min/max');

        // Persisted _children meta wins over a stale
        // cached children prop; removed children purge.
        $product = $this->seedParent(1150, 'grouped',
            ['900000', '950000'], [999997]);
        $GLOBALS['jaam_test_post_meta'][1150]['_children'] =
            [1151, 1152];
        $this->seedChild(1151, 'product', 'publish', 0, '900000');
        $this->seedChild(1152, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1150);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'persisted _children meta is post-save truth');
        $product = $this->seedParent(1150, 'grouped',
            ['900000', '950000'], [1151, 1152]);
        $GLOBALS['jaam_test_post_meta'][1150]['_children'] = [];
        $meta = $this->apply(1150);
        self::assertArrayNotHasKey('_price', $meta,
            'children removed in save: rows purge');

        // REST price prop: draft/middle cleared, min kept.
        foreach ([['50000', ''], ['920000', ''],
                  ['900000', '900000']] as [$price, $kept]) {
            $product = $this->seedParent(1160, 'grouped',
                $price, [1161, 1162, 1163, 1164]);
            $product->price = $price;
            $this->seedChild(1161, 'product', 'draft', 0, '50000');
            $this->seedChild(1162, 'product', 'publish', 0, '900000');
            $this->seedChild(1163, 'product', 'publish', 0, '920000');
            $this->seedChild(1164, 'product', 'publish', 0, '950000');
            RestDispatchGuard::clearTypeClearProps(
                $product, 'GROUPED');
            self::assertSame($kept, $product->price,
                "grouped REST prop $price");
        }
    }

    /* ---- 3. stale grouped routine save resyncs ---- */

    public function testStaleGroupedRoutineSaveResyncs(): void
    {
        // Child repriced 900000 -> 1000000 since sync;
        // routine parent save queues the purge with zero
        // audit rows. One stale row must not delete all:
        // resync exact current [min, max], display truthful.
        $this->seedParent(1170, 'grouped',
            ['900000', '950000'], [1171, 1172]);
        $this->seedChild(1171, 'product', 'publish', 0, '1000000');
        $this->seedChild(1172, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1170);
        self::assertSame(['950000', '1000000'], $meta['_price'],
            'stale grouped rows resynced, price preserved');
        self::assertSame([], $this->auditRows,
            'routine save purge/resync adds no audit row');
        // E live r14: lookup min/max follow the resynced
        // rows, not Woo's pre-purge lookup write.
        self::assertSame(
            ['min_price' => '950000',
             'max_price' => '1000000', 'onsale' => 0,
             'product_id' => 1170],
            $GLOBALS['wpdb']->lookupUpdates[
                count($GLOBALS['wpdb']->lookupUpdates) - 1],
            'lookup resynced with the exact rows');

        // Child repriced down (judged on the child save):
        // resync carries the truthful new min.
        $this->seedParent(1180, 'grouped',
            ['900000', '950000'], [1181, 1182]);
        $this->seedChild(1181, 'product', 'publish', 0, '100000');
        $this->seedChild(1182, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1180);
        self::assertSame(['100000', '950000'], $meta['_price']);

        // r15 flip: poison-only rows beside legit children
        // resync to the exact validated rows (poison never
        // stands, lookup truthful); all-stale rows (every
        // child repriced) resync exact instead of purging.
        $this->seedParent(1190, 'grouped', ['50000'],
            [1191, 1192]);
        $this->seedChild(1191, 'product', 'publish', 0, '900000');
        $this->seedChild(1192, 'product', 'publish', 0, '950000');
        $meta = $this->apply(1190);
        self::assertSame(['900000', '950000'], $meta['_price'],
            'poison-only grouped row resyncs exact');
        self::assertSame(
            ['min_price' => '900000',
             'max_price' => '950000', 'onsale' => 0,
             'product_id' => 1190],
            $GLOBALS['wpdb']->lookupUpdates[
                count($GLOBALS['wpdb']->lookupUpdates) - 1],
            'lookup resynced exact, cheap min gone');
        $this->seedParent(1200, 'grouped',
            ['900000', '950000'], [1201, 1202]);
        $this->seedChild(1201, 'product', 'publish', 0, '1000000');
        $this->seedChild(1202, 'product', 'publish', 0, '1100000');
        $meta = $this->apply(1200);
        self::assertSame(['1000000', '1100000'],
            $meta['_price'],
            'all children repriced: resync exact (r15)');
        self::assertSame(
            ['min_price' => '1000000',
             'max_price' => '1100000', 'onsale' => 0,
             'product_id' => 1200],
            $GLOBALS['wpdb']->lookupUpdates[
                count($GLOBALS['wpdb']->lookupUpdates) - 1],
            'all-stale lookup resynced exact');
    }

    /* ---- 4. N+1: chunked prime, early exits ---- */

    public function testLargeNChunkedPrimeEarlyExits(): void
    {
        // Grouped, 1001 children, max on the LAST child:
        // exact rows stand only if every child is read
        // (never sliced); primes chunk at 250.
        $children = [];
        for ($i = 0; $i < 1001; $i++) {
            $childId = 10000 + $i;
            $children[] = $childId;
            $this->seedChild($childId, 'product', 'publish', 0,
                1000 === $i ? '2000000' : '900000');
        }
        $this->seedParent(1210, 'grouped',
            ['900000', '2000000'], $children);
        $meta = $this->apply(1210);
        self::assertSame(['900000', '2000000'], $meta['_price'],
            'large-N grouped exact rows stand');
        self::assertSame([250, 250, 250, 250, 1],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'update_postmeta_cache chunked 250');
        self::assertSame([250, 250, 250, 250, 1],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            '_prime_post_caches chunked 250');

        // Variable, 601 visible variations, distinct max
        // last: exact distinct rows stand, chunks 250.
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $children = [];
        $expected = [];
        for ($i = 0; $i < 601; $i++) {
            $childId = 20000 + $i;
            $children[] = $childId;
            $price = (string) (900000 + $i * 1000);
            $expected[] = $price;
            $this->seedChild($childId, 'product_variation',
                'publish', 1220, $price);
        }
        $this->seedParent(1220, 'variable', $expected, $children);
        $meta = $this->apply(1220);
        self::assertSame($expected, $meta['_price'],
            'large-N variable exact rows stand');
        self::assertSame([250, 250, 101],
            $GLOBALS['jaam_r14_meta_prime_chunks']);

        // Duplicate child ids dedupe before priming.
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $this->seedParent(1230, 'grouped',
            ['900000', '900000'], array_fill(0, 300, 1231));
        $this->seedChild(1231, 'product', 'publish', 0, '900000');
        $meta = $this->apply(1230);
        self::assertSame(['900000', '900000'], $meta['_price']);
        self::assertSame([1],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'duplicate child ids primed once');

        // Early exit: empty price prop scans no children.
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $product = $this->seedParent(1240, 'grouped',
            null, range(30000, 31000));
        $product->price = '';
        RestDispatchGuard::clearTypeClearProps(
            $product, 'grouped');
        self::assertSame('', $product->regular);
        self::assertSame([],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'empty price: zero child prime');
        self::assertSame([],
            $GLOBALS['jaam_r14_post_prime_chunks']);

        // r16 flip: empty stored rows heal from validated
        // children (merchant §4 draft-purge-publish), so
        // the apply scans children chunk-primed; with no
        // validated child (ids unseeded here) rows stay
        // empty and no price is invented. r17 seo-perf:
        // post prime stays chunked 250, meta primes only
        // for validated children — here none, so [].
        $GLOBALS['jaam_r14_meta_prime_chunks'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $this->seedParent(1250, 'grouped', null,
            range(30000, 31000));
        $meta = $this->apply(1250);
        self::assertArrayNotHasKey('_price', $meta,
            'empty validated rows stay empty');
        self::assertSame([250, 250, 250, 250, 1],
            $GLOBALS['jaam_r14_post_prime_chunks'],
            'empty rows: post scan chunk-primed 250');
        self::assertSame([],
            $GLOBALS['jaam_r14_meta_prime_chunks'],
            'no validated child: zero meta prime (r17)');
    }

    /* ---- 5. REST padded type: props stand ---- */

    public function testPaddedRestTypePropsStandPurgeDropped(): void
    {
        // Direct gate: converting cased spelling clears,
        // every padded spelling stands.
        foreach (['VARIABLE', 'Grouped'] as $type) {
            $product = new JaamR14aProduct(1300);
            RestDispatchGuard::clearTypeClearProps(
                $product, $type);
            self::assertSame('', $product->regular, $type);
            self::assertNull($product->from, $type);
        }
        foreach ([' variable', 'variable ', "\tgrouped",
                  "grouped\n", ' VARIABLE ', 'variable.']
                 as $type) {
            $product = new JaamR14aProduct(1300);
            RestDispatchGuard::clearTypeClearProps(
                $product, $type);
            self::assertSame('1000000', $product->regular,
                json_encode($type) . ' props stand');
            self::assertSame('500000', $product->price);
            self::assertNotNull($product->from);
        }

        // Batch seller+admin, padded type beside an
        // allowed-band price + changed dates: judged/
        // audited as a type-clear (normalizeType), Woo
        // falls back to simple, props stand, purge dropped
        // by the type proof. r16 flip (security §3.1): the
        // to-bound extends the window at a 50% final gap,
        // so the seller edit now exact-reverts in the
        // post-save date-diff review with one rejection;
        // the admin edit stands audit-only.
        $cases = [
            [1310, false, ' variable'],
            [1320, false, "grouped\t"],
            [1330, true, 'variable '],
            [1340, true, "\ngrouped"],
        ];
        foreach ($cases as [$id, $admin, $posted]) {
            $this->auditRows = [];
            $this->setSellerCaps();
            if ($admin) {
                $this->makeAdmin();
            }
            $label = ($admin ? 'admin' : 'seller')
                . ' padded ' . json_encode($posted);
            $product = $this->seedParent($id, 'simple',
                '500000', []);
            $prepared = clone $product;
            $prepared->regular = '950000';
            $prepared->sale = '475000';
            $prepared->price = '475000';
            $prepared->from = 1802000000;
            $prepared->to = 1803000000;
            $request = new JaamR14aRequest(
                '/wc/v3/products/batch',
                ['id' => $id, 'type' => $posted,
                 'regular_price' => '950000',
                 'sale_price' => '475000',
                 'date_on_sale_from' => '2027-02-01T00:00:00',
                 'date_on_sale_to' => '2027-02-10T00:00:00']);
            $result = PricingHooks::guardProductRest(
                $prepared, $request);
            self::assertNotInstanceOf('WP_Error', $result,
                $label);
            self::assertSame('950000', $prepared->regular,
                "$label regular prop stands");
            self::assertSame('475000', $prepared->sale,
                "$label sale prop stands");
            self::assertSame('475000', $prepared->price,
                "$label price prop stands");
            self::assertSame(1802000000, $prepared->from,
                "$label date-from prop stands");
            self::assertSame(1803000000, $prepared->to,
                "$label date-to prop stands");
            self::assertSame(
                ['rest_type_clear', 'rest_type_clear_dates'],
                $this->surfaces(), "$label audit-only clear");
            // Woo simple save writes the allowed edit.
            $product->regular = '950000';
            $product->sale = '475000';
            $product->price = '475000';
            $product->from = 1802000000;
            $product->to = 1803000000;
            $GLOBALS['jaam_test_post_meta'][$id] = [
                '_regular_price' => '950000',
                '_sale_price' => '475000',
                '_price' => '475000',
                '_sale_price_dates_from' => '1802000000',
                '_sale_price_dates_to' => '1803000000',
                '_sku' => 'R14-TYPE',
            ];
            PricingHooks::recordProductRest($prepared, $request);
            $meta = $GLOBALS['jaam_test_post_meta'][$id];
            if ($admin) {
                self::assertSame('950000',
                    $meta['_regular_price'],
                    "$label purge dropped, allowed price stands");
                self::assertSame('475000', $meta['_sale_price']);
                self::assertSame('475000', $meta['_price']);
                self::assertSame('1802000000',
                    $meta['_sale_price_dates_from']);
                self::assertSame(
                    ['rest_type_clear', 'rest_type_clear_dates'],
                    $this->surfaces(),
                    "$label no extra audit row");
            } else {
                // r16: exact snapshot revert (seedParent
                // regular/sale/dates, _price '500000').
                self::assertSame('1000000',
                    $meta['_regular_price'],
                    "$label allowed+extended exact revert");
                self::assertSame('500000', $meta['_sale_price']);
                self::assertSame('500000', $meta['_price']);
                self::assertSame('1799569800',
                    $meta['_sale_price_dates_from']);
                self::assertSame('1800433800',
                    $meta['_sale_price_dates_to']);
                self::assertSame(
                    ['rest_type_clear', 'rest_type_clear_dates',
                     'rest_post_save'],
                    $this->surfaces(),
                    "$label one post-save rejection");
                self::assertSame('price_single_rejected',
                    $this->auditRows[2]['event'], $label);
                self::assertContains(
                    'sale_date_effective_price_cut',
                    $this->auditRows[2]['details']['reasons'],
                    $label);
            }
            self::assertSame('simple',
                $GLOBALS['jaam_test_product_types'][$id]);
        }

        // Deep padded cut, seller: props stand through the
        // guard, Woo writes it, post-save backstop reverts
        // to the snapshot with one rejection row.
        $this->auditRows = [];
        $this->setSellerCaps();
        $product = $this->seedParent(1350, 'simple',
            '500000', []);
        $prepared = clone $product;
        $prepared->regular = '100000';
        $prepared->sale = '50000';
        $prepared->price = '50000';
        $request = new JaamR14aRequest(
            '/wc/v3/products/batch',
            ['id' => 1350, 'type' => ' variable',
             'regular_price' => '100000',
             'sale_price' => '50000']);
        $result = PricingHooks::guardProductRest(
            $prepared, $request);
        self::assertNotInstanceOf('WP_Error', $result);
        self::assertSame('100000', $prepared->regular,
            'deep padded props stand at guard');
        $product->regular = '100000';
        $product->sale = '50000';
        $product->price = '50000';
        $GLOBALS['jaam_test_post_meta'][1350]
            ['_regular_price'] = '100000';
        $GLOBALS['jaam_test_post_meta'][1350]
            ['_sale_price'] = '50000';
        $GLOBALS['jaam_test_post_meta'][1350]
            ['_price'] = '50000';
        PricingHooks::recordProductRest($prepared, $request);
        self::assertSame(
            ['rest_type_clear', 'rest_type_clear_dates',
             'rest_post_save'],
            $this->surfaces(), 'deep padded backstop audit');
        self::assertSame('price_single_rejected',
            $this->auditRows[2]['event']);
        $meta = $GLOBALS['jaam_test_post_meta'][1350];
        self::assertSame('1000000', $meta['_regular_price'],
            'backstop reverted regular');
        self::assertSame('500000', $meta['_sale_price']);
        self::assertSame('500000', $meta['_price']);
        self::assertSame('simple',
            $GLOBALS['jaam_test_product_types'][1350]);
    }
}
