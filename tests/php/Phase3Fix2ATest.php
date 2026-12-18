<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 2, builder A (security): audit-round-2
 * security R1-R6 + R9 as permanent hostile tests. Stored
 * inquiry price 987654321; different supplier value
 * 800000000 (the R4 scenario: equal-value stripping must
 * not be what saves us).
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

ini_set('error_log', sys_get_temp_dir() . '/jaam-fix2a.log');

if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] =
            [$callback, $priority, $args];
        return true;
    }
    function add_action(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $args);
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('get_the_terms')) {
    function get_the_terms(int $id, string $taxonomy)
    {
        $slugs = $GLOBALS['jaam_fix2a_terms'][$id]
            ?? $GLOBALS['jaam_fixc_terms'][$id]
            ?? $GLOBALS['jaam_c_visibility_terms'][$id]
            ?? null;
        return null === $slugs ? false : array_map(
            static fn (string $s): object =>
                (object) ['slug' => $s], $slugs);
    }
}

final class JaamFix2AResponse
{
    /** @param array<string,string> $headers */
    public function __construct(
        private mixed $data,
        private array $headers = [],
        private int $status = 200
    ) {
    }
    public function get_data(): mixed
    {
        return $this->data;
    }
    public function set_data(mixed $data): void
    {
        $this->data = $data;
    }
    /** @return array<string,string> */
    public function get_headers(): array
    {
        return $this->headers;
    }
    /** @param array<string,string> $headers */
    public function set_headers(array $headers): void
    {
        $this->headers = $headers;
    }
    public function get_status(): int
    {
        return $this->status;
    }
    public function set_status(int $status): void
    {
        $this->status = $status;
    }
}

final class JaamFix2ARequest
{
    public function __construct(private string $route)
    {
    }
    public function get_route(): string
    {
        return $this->route;
    }
}

final class JaamFix2AProduct
{
    public function __construct(
        private int $id,
        private string $status = 'publish',
        private string $visibility = 'visible',
        private string $priceMode = 'inquiry',
        private int $parentId = 0
    ) {
    }
    public function get_id(): int
    {
        return $this->id;
    }
    public function get_status(): string
    {
        return $this->status;
    }
    public function get_catalog_visibility(): string
    {
        return $this->visibility;
    }
    public function get_meta(string $key): string
    {
        return '_jaam_price_mode' === $key
            ? $this->priceMode : '';
    }
    public function get_parent_id(): int
    {
        return $this->parentId;
    }
}

final class Phase3Fix2ATest extends TestCase
{
    private const PRICE = '987654321';
    private const SUPPLIER = '800000000';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $post = static fn (int $id, string $status,
            string $type = 'product'): object => (object) [
                'ID' => $id, 'post_status' => $status,
                'post_type' => $type, 'post_parent' => 0,
            ];
        $GLOBALS['jaam_test_posts'] = [
            5 => $post(5, 'publish'),
            6 => $post(6, 'publish'),
            7 => $post(7, 'publish'),
            8 => $post(8, 'publish', 'post'),
        ];
        $GLOBALS['jaam_test_post_meta'] = [
            5 => ['_jaam_price_mode' => 'inquiry',
                '_price' => [self::PRICE],
                '_regular_price' => [self::PRICE]],
            6 => ['_jaam_price_mode' => 'auto',
                '_visibility' => 'hidden',
                '_price' => [self::PRICE]],
            7 => ['_jaam_price_mode' => 'auto',
                '_price' => ['500000']],
        ];
        $terms = [6 => ['exclude-from-catalog',
            'exclude-from-search']];
        $GLOBALS['jaam_fix2a_terms'] = $terms;
        $GLOBALS['jaam_fixc_terms'] = $terms;
        $GLOBALS['jaam_c_visibility_terms'] = $terms;
        $GLOBALS['jaam_a_caps'] = [];
        unset($GLOBALS['post'], $GLOBALS['comment']);
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset(
            $GLOBALS['jaam_test_posts'],
            $GLOBALS['jaam_test_post_meta'],
            $GLOBALS['jaam_fix2a_terms'],
            $GLOBALS['jaam_fixc_terms'],
            $GLOBALS['jaam_c_visibility_terms'],
            $GLOBALS['jaam_a_caps'],
            $GLOBALS['post'],
            $GLOBALS['comment']
        );
    }

    private function assertNoLeak(mixed $data): void
    {
        $json = (string) json_encode($data,
            JSON_UNESCAPED_UNICODE);
        foreach ([self::PRICE, self::SUPPLIER,
                  '987,654,321', '800,000,000',
                  '987 654 321', '987-654-321',
                  '۹۸۷۶۵۴۳۲۱', '۸۰۰۰۰۰۰۰۰'] as $shape) {
            self::assertStringNotContainsString(
                $shape, $json, 'leaked ' . $shape);
        }
    }

    /** @return array<string,mixed> */
    private function inquiryStoreNode(): array
    {
        return [
            'id' => 5,
            'name' => 'گوشی ' . self::PRICE,
            'description' => 'قیمت 987 654 321 و '
                . '987-654-321 و &#57;87654321 تومان',
            'prices' => (object) [
                'price' => self::PRICE . '00',
                'regular_price' => self::PRICE . '00',
                'sale_price' => self::PRICE . '00',
                'price_range' => (object) [
                    'min_amount' => self::PRICE . '00',
                    'max_amount' => self::PRICE . '00',
                ],
            ],
            'price_html' => self::PRICE,
            'extensions' => (object) ['foo' => (object) [
                'wholesale' => self::SUPPLIER,
                'quote' => self::SUPPLIER,
                'unit_rate' => self::SUPPLIER,
                'margin' => self::SUPPLIER,
                'cogs' => self::SUPPLIER,
                'net' => self::SUPPLIER,
                'retail' => self::SUPPLIER,
                'purchase' => self::SUPPLIER,
                'supplier' => (object) [
                    'wholesale' => self::SUPPLIER],
                'mystery_number' => (int) self::SUPPLIER,
                'keep' => 'ok',
                'rating_count' => 12,
            ]],
            'supplier' => ['wholesale' => self::SUPPLIER],
            'mystery_top' => (int) self::SUPPLIER,
            'total_sales' => 3,
        ];
    }

    /* R1: route casing must not disable the guard. */
    public function testRouteCasingStoreCatalogBatch(): void
    {
        foreach (['/WC/STORE/V1/products/5',
                  '/Wc/Store/v1/products/5',
                  '/wc/store/V1/cart'] as $route) {
            $out = StoreApiPriceGuard::guardRestPostDispatch(
                new JaamFix2AResponse(
                    $this->inquiryStoreNode()),
                null, new JaamFix2ARequest($route));
            self::assertNull(
                $out->get_data()['prices']->price, $route);
            $this->assertNoLeak($out->get_data());
        }
        // Hidden root via uppercase route: 404, no price.
        $hidden = ['id' => 6, 'prices' => (object) [
            'price' => self::PRICE . '00']];
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            new JaamFix2AResponse($hidden), null,
            new JaamFix2ARequest('/WC/STORE/V1/products/6'));
        self::assertSame(404, $out->get_status());
        $this->assertNoLeak($out->get_data());
        // Own catalog route, uppercase.
        $dto = ['data' => ['items' => [[
            'id' => 5,
            'price' => ['price_toman' => null,
                'is_inquiry' => true],
            'wholesale' => (int) self::SUPPLIER,
        ]]]];
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            new JaamFix2AResponse($dto), null,
            new JaamFix2ARequest('/JAAMSTORE/V1/CATALOG'));
        self::assertNull(
            $out->get_data()['data']['items'][0]['wholesale']);
        $this->assertNoLeak($out->get_data());
    }

    /* R2: wp/v2/product + search, guest and editor. */
    public function testCorePrepareQueryAndSearch(): void
    {
        $manifest = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            $manifest[$row['hook']] = $row;
        }
        foreach (['rest_prepare_product',
                  'rest_prepare_product_variation',
                  'rest_prepare_search_result',
                  'rest_product_query',
                  'rest_product_variation_query',
                  'rest_post_search_query'] as $hook) {
            self::assertArrayHasKey($hook, $manifest, $hook);
            self::assertSame(PHP_INT_MAX,
                $manifest[$hook]['priority'], $hook);
        }
        $coreNode = static fn (int $id): array => [
            'id' => $id, 'type' => 'product',
            'slug' => 'p' . $id,
            'link' => 'https://example.test/p' . $id,
            'title' => ['rendered' => 'گوشی ' . self::PRICE],
            'content' => ['rendered' =>
                'قیمت ' . self::PRICE . ' تومان'],
            'excerpt' => ['rendered' => '987,654,321'],
            'meta' => ['wholesale' => self::SUPPLIER,
                '_sku' => 'SKU-' . $id,
                'mystery' => (int) self::SUPPLIER],
            'wholesale' => self::SUPPLIER,
        ];
        // Inquiry: guest and editor both lose the price text.
        foreach ([[], ['edit_products']] as $caps) {
            $GLOBALS['jaam_a_caps'] = $caps;
            $out = StoreApiPriceGuard::guardCorePrepare(
                new JaamFix2AResponse($coreNode(5)),
                (object) ['ID' => 5,
                    'post_type' => 'product']);
            $this->assertNoLeak($out->get_data());
            self::assertSame('SKU-5',
                $out->get_data()['meta']['_sku']);
        }
        // Hidden, guest: blank shell, no title/content/meta.
        $GLOBALS['jaam_a_caps'] = [];
        $out = StoreApiPriceGuard::guardCorePrepare(
            new JaamFix2AResponse($coreNode(6)),
            (object) ['ID' => 6, 'post_type' => 'product']);
        $this->assertNoLeak($out->get_data());
        self::assertSame('',
            $out->get_data()['title']['rendered']);
        self::assertSame('',
            $out->get_data()['content']['rendered']);
        self::assertSame([], $out->get_data()['meta']);
        // Hidden, editor: untouched (classic admin parity).
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $out = StoreApiPriceGuard::guardCorePrepare(
            new JaamFix2AResponse($coreNode(6)),
            (object) ['ID' => 6, 'post_type' => 'product']);
        self::assertStringContainsString(self::PRICE,
            $out->get_data()['title']['rendered']);
        $GLOBALS['jaam_a_caps'] = [];
        // List/search query: publish + hidden excluded.
        foreach (['guardWcQuery'] as $method) {
            $args = StoreApiPriceGuard::$method(
                ['post_status' => ['publish', 'draft']]);
            self::assertSame(['publish'], $args['post_status']);
            self::assertStringContainsString(
                'exclude-from-catalog',
                (string) json_encode($args['tax_query']));
        }
        // Search result: inquiry title stripped, hidden
        // blanked, blog post untouched.
        $search = static fn (int $id, string $sub): array => [
            'id' => $id, 'title' => 'گوشی ' . self::PRICE,
            'url' => 'https://example.test/p' . $id,
            'type' => 'post', 'subtype' => $sub,
        ];
        $out = StoreApiPriceGuard::guardSearchPrepare(
            new JaamFix2AResponse($search(5, 'product')),
            (object) ['ID' => 5, 'post_type' => 'product']);
        $this->assertNoLeak($out->get_data());
        $out = StoreApiPriceGuard::guardSearchPrepare(
            new JaamFix2AResponse($search(6, 'product')),
            (object) ['ID' => 6, 'post_type' => 'product']);
        self::assertSame('', $out->get_data()['title']);
        self::assertSame('', $out->get_data()['url']);
        $out = StoreApiPriceGuard::guardSearchPrepare(
            new JaamFix2AResponse($search(8, 'post')),
            (object) ['ID' => 8, 'post_type' => 'post']);
        self::assertStringContainsString(self::PRICE,
            $out->get_data()['title']);
    }

    /* R3: comment feed content:encoded + every feed text. */
    public function testCommentTextFeedSurfaces(): void
    {
        $manifest = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            $manifest[$row['hook']] = $row;
        }
        foreach (['comment_text', 'get_comment_text',
                  'comment_text_rss', 'the_content_feed',
                  'the_excerpt_rss', 'the_title_rss'] as $hook) {
            self::assertArrayHasKey($hook, $manifest, $hook);
            self::assertSame(PHP_INT_MAX,
                $manifest[$hook]['priority'], $hook);
        }
        // The exact content:encoded call shape: comment_text
        // with the comment object (RSS2 + Atom templates).
        $comment = (object) ['comment_post_ID' => 5];
        $out = StoreApiPriceGuard::guardCommentFeedContent(
            'قیمتش 987 654 321 بود', $comment);
        $this->assertNoLeak($out);
        self::assertStringContainsString('بود', $out);
        self::assertSame('',
            StoreApiPriceGuard::guardCommentFeedContent(
                'متن ' . self::PRICE,
                (object) ['comment_post_ID' => 6]));
        self::assertSame('متن ' . self::PRICE,
            StoreApiPriceGuard::guardCommentFeedContent(
                'متن ' . self::PRICE,
                (object) ['comment_post_ID' => 8]));
    }

    /* R4: synonym family, different supplier value, all
       surfaces; probe must go red for every one. */
    public function testSynonymFamilyEverySurface(): void
    {
        $result = StoreApiPriceGuard::scrubStoreData(
            $this->inquiryStoreNode());
        $foo = $result['data']['extensions']->foo;
        foreach (['wholesale', 'quote', 'unit_rate',
                  'margin', 'cogs', 'net', 'retail',
                  'purchase', 'mystery_number'] as $key) {
            self::assertNull($foo->$key, $key);
        }
        self::assertNull($foo->supplier->wholesale);
        self::assertNull(
            $result['data']['supplier']['wholesale']);
        self::assertNull($result['data']['mystery_top']);
        self::assertSame('ok', $foo->keep);
        self::assertSame(12, $foo->rating_count);
        $this->assertNoLeak($result['data']);

        // wc/v3 meta_data: synonyms + unknown numeric +
        // monetary string go; safe rows stay.
        $meta = [];
        foreach (['supplier_quote', '_wholesale', 'purchase',
                  'unit_rate', 'margin', 'cogs', 'net',
                  'retail', 'mystery_number',
                  'formatted_note'] as $key) {
            $meta[] = ['id' => 1, 'key' => $key,
                'value' => 'formatted_note' === $key
                    ? '800,000,000 تومان'
                    : ('mystery_number' === $key
                        ? (int) self::SUPPLIER
                        : self::SUPPLIER)];
        }
        foreach (['_jaam_price_mode' => 'inquiry',
                  '_sku' => 'SKU-5', 'costume_size' => 'XL',
                  '_stock' => '4'] as $key => $value) {
            $meta[] = ['id' => 2, 'key' => $key,
                'value' => $value];
        }
        $data = ['id' => 5, 'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => '', 'price_html' => self::PRICE,
            'description' => 'عمده 800,000,000',
            'meta_data' => $meta,
            'extensions' => ['foo' => [
                'wholesale' => self::SUPPLIER,
                'quote' => self::SUPPLIER,
                'mystery' => (int) self::SUPPLIER,
                'keep' => 'ok']]];
        $out = StoreApiPriceGuard::guardWcPrepare(
            new JaamFix2AResponse($data),
            new JaamFix2AProduct(5));
        $got = $out->get_data();
        self::assertSame(
            ['_jaam_price_mode', '_sku', 'costume_size',
                '_stock'],
            array_column($got['meta_data'], 'key'));
        self::assertNull($got['extensions']['foo']['wholesale']);
        self::assertNull($got['extensions']['foo']['quote']);
        self::assertNull($got['extensions']['foo']['mystery']);
        self::assertSame('ok', $got['extensions']['foo']['keep']);
        $this->assertNoLeak($got);

        // Catalog DTO wholesale with different value.
        [$dto] = StoreApiPriceGuard::scrubCatalogData([
            'id' => 5, 'name' => 'گوشی',
            'price' => ['price_toman' => null,
                'is_inquiry' => true],
            'wholesale' => (int) self::SUPPLIER,
            'extensions' => ['mystery' =>
                (int) self::SUPPLIER, 'keep' => 'ok'],
        ]);
        self::assertNull($dto['wholesale']);
        self::assertNull($dto['extensions']['mystery']);
        self::assertSame('ok', $dto['extensions']['keep']);
        $this->assertNoLeak($dto);

        // T34 probe: red for the whole family (no false
        // green), green for named safe keys.
        self::assertSame(
            ['_wholesale', 'cogs', 'margin', 'net',
                'purchase', 'retail', 'supplier_quote',
                'unit_rate'],
            StoreApiPriceGuard::probeUnknownMetaKeys([
                'supplier_quote', '_wholesale', 'purchase',
                'unit_rate', 'margin', 'cogs', 'net',
                'retail', '_jaam_price_mode', '_sku',
                'costume_size', 'net_weight',
                ...StoreApiPriceGuard::META_PRICE_KEYS]));
        $probe = StoreApiPriceGuard::probeUnknownPriceKeys([
            'extensions' => ['foo' => [
                'wholesale' => 1, 'quote' => 1,
                'unit_rate' => 1, 'mystery_number' => 1,
                'supplier' => ['wholesale' => 1],
                'keep' => 'ok', 'rating_count' => 3]],
            'rate' => '10%', 'tax_rate' => '9',
            'purchase_note' => 'متن', 'total_sales' => 3,
            'discount_type' => 'percent',
            'net_weight' => '1.2',
        ]);
        foreach (['wholesale', 'quote', 'unit_rate',
                  'mystery_number'] as $key) {
            self::assertContains($key, $probe, $key);
        }
        foreach (['rate', 'tax_rate', 'purchase_note',
                  'total_sales', 'discount_type',
                  'net_weight', 'rating_count'] as $key) {
            self::assertNotContains($key, $probe, $key);
        }
    }

    /* R5: fail-closed node signatures. */
    public function testFailClosedNodeShapes(): void
    {
        foreach ([['id' => 5, 'price' => self::PRICE],
                  ['id' => 5, 'amount' => self::PRICE],
                  ['id' => 5,
                      'wholesale' => self::SUPPLIER]] as $node) {
            $result = StoreApiPriceGuard::scrubStoreData($node);
            $this->assertNoLeak($result['data']);
        }
        // Collection with id / with price sibling.
        foreach ([['id' => 77, 'price_range' => (object) [
                        'min_amount' => self::PRICE]],
                  ['price' => self::PRICE,
                      'price_range' => (object) [
                          'min_amount' => self::PRICE]],
                  ['price_range' => (object) [
                      'min_amount' => self::PRICE]]] as $node) {
            $result = StoreApiPriceGuard::scrubStoreData($node);
            $this->assertNoLeak($result['data']);
        }
        // Cart: bad item removed -> extensions totals too.
        $cart = [
            'items' => [[
                'key' => 'k5', 'id' => 5, 'quantity' => 1,
                'name' => 'گوشی',
                'prices' => (object) [
                    'price' => self::PRICE . '00'],
                'totals' => (object) [
                    'line_total' => self::PRICE . '00'],
            ], [
                'key' => 'k7', 'id' => 7, 'quantity' => 1,
                'name' => 'عادی',
                'prices' => (object) ['price' => '50000000'],
                'totals' => (object) [
                    'line_total' => '50000000'],
            ]],
            'totals' => (object) [
                'total_price' => self::PRICE . '00',
                'tax_lines' => [['name' => 'مالیات',
                    'price' => '111', 'rate' => '10%']],
            ],
            'extensions' => ['foo' => [
                'cart_wholesale' => self::SUPPLIER,
                'grand' => self::PRICE,
                'mystery' => (int) self::SUPPLIER,
                'keep' => 'ok']],
            'items_count' => 2, 'needs_payment' => true,
        ];
        $result = StoreApiPriceGuard::scrubStoreData($cart);
        $node = $result['data'];
        self::assertSame([7], array_column($node['items'], 'id'));
        self::assertNull($node['totals']->total_price);
        self::assertSame('10%',
            $node['totals']->tax_lines[0]['rate']);
        self::assertNull(
            $node['extensions']['foo']['cart_wholesale']);
        self::assertNull($node['extensions']['foo']['grand']);
        self::assertNull($node['extensions']['foo']['mystery']);
        self::assertSame('ok',
            $node['extensions']['foo']['keep']);
        // Totals-only checkout-like node: neutralised.
        $checkout = [
            'order_id' => 99, 'needs_payment' => true,
            'totals' => (object) [
                'total_price' => self::PRICE . '00'],
            'extensions' => ['foo' => [
                'wholesale' => self::SUPPLIER]],
        ];
        $result = StoreApiPriceGuard::scrubStoreData($checkout);
        self::assertNull($result['data']['totals']->total_price);
        $this->assertNoLeak($result['data']);
        // Public cart coupon totals stay (regression).
        $publicCart = [
            'items' => [[
                'key' => 'k7', 'id' => 7, 'quantity' => 1,
                'name' => 'عادی',
                'prices' => (object) ['price' => '50000000'],
                'totals' => (object) [
                    'line_total' => '50000000'],
            ]],
            'coupons' => [['code' => 'OFF',
                'discount_type' => 'percent',
                'totals' => (object) [
                    'total_discount' => '5000']]],
            'totals' => (object) ['total_price' => '45000000'],
            'items_count' => 1, 'needs_payment' => true,
        ];
        $result = StoreApiPriceGuard::scrubStoreData($publicCart);
        self::assertSame('5000',
            $result['data']['coupons'][0]['totals']
                ->total_discount);
        self::assertSame('45000000',
            $result['data']['totals']->total_price);
        // Past depth: text + wholesale fail closed.
        $deep = ['note' => 'قیمت ' . self::PRICE,
            'wholesale' => self::SUPPLIER];
        for ($i = 0; $i < 40; $i++) {
            $deep = ['level' => $deep];
        }
        $result = StoreApiPriceGuard::scrubStoreData($deep);
        $this->assertNoLeak($result['data']);
        self::assertContains('wholesale',
            StoreApiPriceGuard::probeUnknownPriceKeys($deep));
    }

    /* R6: spaced/dashed/entity text shapes. */
    public function testStripPriceTextHostileShapes(): void
    {
        $text = 'a 987 654 321 b 987-654-321 c &#57;87654321 '
            . 'd &#x39;87654321 e ۹۸۷ ۶۵۴ ۳۲۱ '
            . 'f 987.654.321 g &#57;&#56;&#55;654321 پایان';
        $out = StoreApiPriceGuard::stripPriceText(
            $text, [self::PRICE]);
        $this->assertNoLeak($out);
        self::assertStringNotContainsString('&#57;', $out);
        self::assertStringContainsString('پایان', $out);
        self::assertSame('سال 1405',
            StoreApiPriceGuard::stripPriceText(
                'سال 1405', ['0', '']));
    }

    /* R9: wc/v1 prepare + abilities products-query. */
    public function testWcV1AndAbilities(): void
    {
        $manifest = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            $manifest[$row['hook']] = $row;
        }
        self::assertArrayHasKey(
            'woocommerce_rest_prepare_product', $manifest);
        self::assertSame(PHP_INT_MAX, $manifest[
            'woocommerce_rest_prepare_product']['priority']);
        // wc/v1 shape: WP_Post object, inquiry price fields.
        $data = ['id' => 5, 'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => '', 'price_html' => self::PRICE,
            'description' => self::PRICE,
            'meta_data' => [['id' => 1, 'key' => 'wholesale',
                'value' => self::SUPPLIER]]];
        $out = StoreApiPriceGuard::guardWcPrepare(
            new JaamFix2AResponse($data),
            (object) ['ID' => 5, 'post_type' => 'product',
                'post_status' => 'publish']);
        $this->assertNoLeak($out->get_data());
        self::assertSame('', $out->get_data()['price']);
        // Abilities output, uppercase route too.
        $ability = ['products' => [
            ['id' => 5, 'name' => 'گوشی ' . self::PRICE,
                'price' => self::PRICE,
                'regular_price' => self::PRICE,
                'sale_price' => '',
                'wholesale' => self::SUPPLIER],
            ['id' => 6, 'name' => 'پنهان',
                'price' => self::PRICE],
            ['id' => 7, 'name' => 'عادی',
                'price' => '500000',
                'wholesale' => self::SUPPLIER],
        ]];
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            new JaamFix2AResponse($ability), null,
            new JaamFix2ARequest(
                '/WP-ABILITIES/V1/ABILITIES/WOOCOMMERCE'
                . '/PRODUCTS-QUERY/RUN'));
        $products = $out->get_data()['products'];
        $this->assertNoLeak([$products[0], $products[1]]);
        self::assertSame('', $products[0]['price']);
        self::assertSame('500000', $products[2]['price']);
        self::assertNull($products[2]['wholesale']);
    }

    /* Regression: public product price_range stays. */
    public function testPublicProductUntouched(): void
    {
        $node = [
            'id' => 7, 'name' => 'عادی',
            'prices' => (object) [
                'price' => '50000000',
                'regular_price' => '60000000',
                'sale_price' => '50000000',
                'price_range' => (object) [
                    'min_amount' => '50000000',
                    'max_amount' => '60000000'],
            ],
            'price_html' => '500000',
            'categories' => [['id' => 55, 'name' => 'دسته',
                'count' => 3]],
        ];
        $result = StoreApiPriceGuard::scrubStoreData($node);
        self::assertSame('50000000',
            $result['data']['prices']->price);
        self::assertSame('50000000',
            $result['data']['prices']->price_range->min_amount);
        self::assertSame(3,
            $result['data']['categories'][0]['count']);
    }
}
