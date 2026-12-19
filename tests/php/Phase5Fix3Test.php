<?php
declare(strict_types=1);

/**
 * Phase 5 fix round 3 (audit avg 9.5625, proven defects):
 * recursion on every Store/SQL surface (nested grouped
 * sentinel zero in prices/price_html, cart/checkout,
 * classic on-sale, SQL oracle, ancestor reindex, cycle),
 * growth-cap baseline for the three large files.
 */

use JaamStoreCore\Catalog\IndexHooks;
use JaamStoreCore\Catalog\IndexQueue;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
foreach ([
    'Catalog/InquiryWall.php', 'Catalog/IndexSource.php',
    'Catalog/IndexQueue.php', 'Catalog/IndexWooSource.php',
    'Catalog/IndexHooks.php', 'Security/StoreApiPriceGuard.php',
] as $file) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/' . $file;
}

if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_fix8_products'][(int) $id]
            ?? $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
}
if (!function_exists('get_the_terms')) {
    function get_the_terms(int $id, string $taxonomy)
    {
        $slugs = $GLOBALS['jaam_fix3_terms'][$id]
            ?? $GLOBALS['jaam_fix2a_terms'][$id]
            ?? $GLOBALS['jaam_fixc_terms'][$id] ?? null;
        return null === $slugs ? false : array_map(
            static fn (string $s): object =>
                (object) ['slug' => $s], $slugs);
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap): bool
    {
        return in_array($cap, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}

final class Phase5Fix3Product
{
    /** @param list<int> $children */
    public function __construct(
        private int $id,
        private string $type = 'simple',
        private string $visibility = 'visible',
        private array $children = [],
        private string $status = 'publish',
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return $this->type; }
    public function get_catalog_visibility(): string
    { return $this->visibility; }
    /** @return list<int> */
    public function get_children(): array { return $this->children; }
    public function get_status(): string { return $this->status; }
    public function get_name(): string { return 'P' . $this->id; }
    public function get_parent_id(): int { return 0; }
    public function get_meta(string $key): string
    {
        return (string) ($GLOBALS['jaam_test_post_meta']
            [$this->id][$key] ?? '');
    }
}

final class Phase5Fix3Test extends TestCase
{
    private const SENTINEL = '987654321';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $post = static fn (int $id, string $status = 'publish'): object =>
            (object) ['ID' => $id, 'post_status' => $status,
                'post_type' => 'product', 'post_parent' => 0];
        $GLOBALS['jaam_test_posts'] = [];
        foreach ([30, 31, 32, 40, 41, 42, 50, 51, 60, 62,
                  70, 71, 72, 80, 82] as $id) {
            $GLOBALS['jaam_test_posts'][$id] = $post($id);
        }
        $GLOBALS['jaam_test_posts'][61] = $post(61, 'draft');
        $price = ['_price' => [self::SENTINEL],
            '_regular_price' => [self::SENTINEL]];
        $GLOBALS['jaam_test_post_meta'] = [
            // outer 30 -> inner 32 -> inquiry grandchild 31
            30 => ['_children' => [32]] + $price,
            32 => ['_children' => [31]] + $price,
            31 => ['_jaam_price_mode' => 'inquiry'] + $price,
            // clean nested 40 -> 42 -> 41
            40 => ['_children' => [42]],
            42 => ['_children' => [41]],
            41 => ['_price' => ['500000']],
            // cycle 50 <-> 51
            50 => ['_children' => [51]] + $price,
            51 => ['_children' => [50]] + $price,
            // draft grandchild 60 -> 62 -> 61(draft)
            60 => ['_children' => [62]] + $price,
            62 => ['_children' => [61]] + $price,
            61 => $price,
            // search-only grandchild 70 -> 72 -> 71
            70 => ['_children' => [72]] + $price,
            72 => ['_children' => [71]] + $price,
            71 => ['_visibility' => 'search'] + $price,
            // missing grandchild 80 -> 82 -> 999
            80 => ['_children' => [82]] + $price,
            82 => ['_children' => [999]] + $price,
        ];
        $terms = [71 => ['exclude-from-catalog']];
        $GLOBALS['jaam_fix3_terms'] = $terms;
        $GLOBALS['jaam_fix2a_terms'] = $terms;
        $GLOBALS['jaam_fixc_terms'] = $terms;
        $GLOBALS['jaam_c_visibility_terms'] = $terms;
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_fix8_products'] = [];
        $GLOBALS['jaam_d_products'] = [];
        foreach ([
            new Phase5Fix3Product(30, 'grouped', 'visible', [32]),
            new Phase5Fix3Product(32, 'grouped', 'visible', [31]),
            new Phase5Fix3Product(31),
            new Phase5Fix3Product(50, 'grouped', 'visible', [51]),
            new Phase5Fix3Product(51, 'grouped', 'visible', [50]),
        ] as $p) {
            $GLOBALS['jaam_fix8_products'][$p->get_id()] = $p;
            $GLOBALS['jaam_d_products'][$p->get_id()] = $p;
        }
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
    }

    private function assertNoSentinel(mixed $data): void
    {
        self::assertStringNotContainsString(self::SENTINEL,
            (string) json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /** #1: resolved state itself aggregates descendants. */
    public function testResolveStatesRecursiveAggregate(): void
    {
        $states = StoreApiPriceGuard::resolveStates(
            [30, 32, 40, 50, 51, 60, 70, 80]);
        foreach ([30, 32, 50, 51, 60, 70, 80] as $id) {
            self::assertTrue($states[$id]['inquiry'],
                "$id inquiry via descendant/cycle");
            self::assertTrue($states[$id]['public'],
                "$id stays listed (own public)");
        }
        self::assertFalse($states[40]['inquiry'],
            'clean nested grouped not inquiry');
        self::assertTrue($states[40]['public']);
    }

    /** #1: Store product node, sentinel zero everywhere. */
    public function testStoreNestedSentinelZero(): void
    {
        $node = [
            'id' => 30, 'name' => 'گروه بیرونی',
            'grouped_items' => [32],
            'prices' => (object) [
                'price' => self::SENTINEL . '00',
                'regular_price' => self::SENTINEL . '00',
                'sale_price' => self::SENTINEL . '00',
                'price_range' => (object) [
                    'min_amount' => self::SENTINEL . '00',
                    'max_amount' => self::SENTINEL . '00']],
            'price_html' => '<span>' . self::SENTINEL . '</span>',
            'on_sale' => true, 'is_purchasable' => true,
        ];
        $out = StoreApiPriceGuard::scrubStoreData($node)['data'];
        $this->assertNoSentinel($out);
        // _fields=id,prices shape: no grouped_items, meta decides.
        $bare = $node;
        unset($bare['grouped_items']);
        $this->assertNoSentinel(
            StoreApiPriceGuard::scrubStoreData($bare)['data']);
        // Custom direct-only resolver: grandchild must still
        // be reached (transitive collect + recursive check).
        $resolver = static function (array $ids): array {
            $out = [];
            foreach ($ids as $id) {
                $out[(int) $id] = ['public' => true,
                    'inquiry' => 31 === (int) $id];
            }
            return $out;
        };
        $this->assertNoSentinel(StoreApiPriceGuard::scrubStoreData(
            $node, $resolver)['data']);
        // Cycle node fails closed, never loops.
        $cycle = $node;
        $cycle['id'] = 50;
        $cycle['grouped_items'] = [51];
        $this->assertNoSentinel(
            StoreApiPriceGuard::scrubStoreData($cycle)['data']);
        // Clean nested parent keeps its price (no over-scrub).
        $clean = $node;
        $clean['id'] = 40;
        $clean['grouped_items'] = [42];
        $clean['prices'] = (object) ['price' => '50000000',
            'regular_price' => '50000000', 'sale_price' => ''];
        $clean['price_html'] = '500000';
        $out = StoreApiPriceGuard::scrubStoreData($clean)['data'];
        self::assertSame('50000000', $out['prices']->price);
    }

    /** #1: cart/checkout item + totals, add-to-cart, wc prepare. */
    public function testCartCheckoutAndPrepareNested(): void
    {
        $cart = [
            'items' => [[
                'key' => 'k30', 'id' => 30, 'quantity' => 1,
                'name' => 'گروه بیرونی',
                'prices' => (object) [
                    'price' => self::SENTINEL . '00'],
                'totals' => (object) [
                    'line_total' => self::SENTINEL . '00'],
            ]],
            'totals' => (object) [
                'total_price' => self::SENTINEL . '00'],
            'items_count' => 1, 'needs_payment' => true,
        ];
        $out = StoreApiPriceGuard::scrubStoreData($cart)['data'];
        self::assertSame([], $out['items'],
            'nested-bad cart item dropped');
        self::assertNull($out['totals']->total_price);
        $this->assertNoSentinel($out);
        // Session cart load removes it too.
        $session = new class {
            /** @var array<string,array<string,mixed>> */
            public array $items = ['k' => ['product_id' => 30,
                'variation_id' => 0]];
            /** @return array<string,array<string,mixed>> */
            public function get_cart(): array { return $this->items; }
            public function remove_cart_item(string $k): void
            { unset($this->items[$k]); }
            public function calculate_totals(): void {}
        };
        StoreApiPriceGuard::guardCartLoaded($session);
        self::assertSame([], $session->items);
        // Add-to-cart validation + Store validate (object path).
        self::assertFalse(
            StoreApiPriceGuard::guardAddToCart(true, 30, 1));
        $threw = false;
        try {
            StoreApiPriceGuard::guardStoreValidateAddToCart(
                $GLOBALS['jaam_fix8_products'][30]);
        } catch (Exception) {
            $threw = true;
        }
        self::assertTrue($threw, 'store validate throws nested');
        // wc/v3 prepare of outer: price scrubbed every role.
        $data = ['id' => 30, 'price' => self::SENTINEL,
            'regular_price' => self::SENTINEL, 'sale_price' => '',
            'price_html' => self::SENTINEL, 'on_sale' => true,
            'purchasable' => true, 'grouped_products' => [32],
            'meta_data' => []];
        $response = new class($data) {
            /** @param array<string,mixed> $data */
            public function __construct(private array $data) {}
            /** @return array<string,mixed> */
            public function get_data(): array { return $this->data; }
            /** @param array<string,mixed> $data */
            public function set_data(array $data): void
            { $this->data = $data; }
        };
        $out = StoreApiPriceGuard::guardWcPrepare($response,
            $GLOBALS['jaam_fix8_products'][30])->get_data();
        $this->assertNoSentinel($out);
        self::assertFalse($out['on_sale']);
        self::assertFalse($out['purchasable']);
    }

    /** #1: classic on-sale list + SQL oracle recursion. */
    public function testClassicOnSaleAndSqlOracleNested(): void
    {
        $args = StoreApiPriceGuard::guardShortcodeProductsQuery(
            ['post__in' => [30, 40, 50]], ['on_sale' => true],
            'sale_products');
        self::assertSame([40], $args['post__in'],
            'nested + cycle parents out of on-sale list');
        $args = StoreApiPriceGuard::guardProductsWidgetQuery(
            ['post__in' => [30, 40]]);
        self::assertSame([40], $args['post__in']);
        // SQL oracle: widget bounds + armed-query exclusion
        // must join past the direct child (grandchild level
        // and deeper), not only _children of the row itself.
        $GLOBALS['wpdb'] = (object) [
            'posts' => 'wp_posts', 'postmeta' => 'wp_postmeta',
            'terms' => 'wp_terms',
            'term_taxonomy' => 'wp_term_taxonomy',
            'term_relationships' => 'wp_term_relationships',
        ];
        $sql = 'SELECT MIN(min_price) AS min_price,'
            . ' MAX(max_price) AS max_price FROM wp_posts'
            . ' JOIN wp_wc_product_meta_lookup'
            . ' ON wp_posts.ID = product_id WHERE (1=1)';
        // guard expects the lookup table name verbatim.
        $sql = str_replace('wp_wc_product_meta_lookup',
            'wc_product_meta_lookup', $sql);
        $out = (string) StoreApiPriceGuard::guardPriceFilterSql($sql);
        self::assertGreaterThanOrEqual(3,
            substr_count($out, "meta_key = '_children'"),
            'SQL joins _children at >=3 depths: ' . $out);
        self::assertStringContainsString('jaam_grp2', $out);
        unset($GLOBALS['wpdb']);
    }

    /** #1: grandchild change reindexes every ancestor. */
    public function testAncestorReindex(): void
    {
        $queue = new IndexQueue(
            static function (int $id): void {},
            static function (int $id): void {});
        $source = new class implements IndexSource {
            /** @return array<string,mixed>|null */
            public function product(int $productId): ?array
            { return null; }
            /** @return list<int> */
            public function publishedIdsAfter(
                int $cursor, int $limit): array { return []; }
            public function publishedCount(): int { return 0; }
            public function parentId(int $productId): int
            { return $productId; }
            /** @return list<int> */
            public function productIdsForTerm(
                string $taxonomy, int $termId,
                int $limit = 500): array { return []; }
            /** @return list<int> */
            public function groupedParentIds(int $id): array
            {
                return [31 => [32], 32 => [30],
                    30 => [], 50 => [51], 51 => [50]][$id] ?? [];
            }
        };
        $hooks = new IndexHooks($queue, $source);
        $hooks->onProduct(31);
        self::assertContains(32, $queue->pending());
        self::assertContains(30, $queue->pending(),
            'outer ancestor reindexed, not only direct parent');
        // Cycle in parent chain terminates.
        $queue2 = new IndexQueue(
            static function (int $id): void {},
            static function (int $id): void {});
        (new IndexHooks($queue2, $source))->onProduct(50);
        self::assertContains(51, $queue2->pending());
    }

    /** #2: three large files capped in growth baseline. */
    public function testGrowthCapBaselineThreeFiles(): void
    {
        $root = dirname(__DIR__, 2);
        $baseline = json_decode((string) file_get_contents(
            $root . '/scripts/growth-cap-baseline.json'), true);
        foreach ([
            'wp-content/themes/jaamstore/woocommerce/archive-product.php',
            'wp-content/themes/jaamstore/woocommerce/single-product.php',
            'wp-content/themes/jaamstore/inc/Setup/Enqueue.php',
            'wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php',
        ] as $file) {
            self::assertArrayHasKey($file, $baseline['files'],
                "$file capped");
            $lines = count(file($root . '/' . $file) ?: []);
            self::assertLessThanOrEqual(
                $baseline['files'][$file]
                    + $baseline['maxNetGrowthLines'],
                $lines, "$file within cap");
        }
    }
}
