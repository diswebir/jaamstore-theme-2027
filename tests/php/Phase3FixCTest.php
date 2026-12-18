<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 1, builder C (price guard / security):
 * the audit-round-1 hostile probe (security S1–S5, wp-woo
 * #3/#11) as a permanent test. Price under attack:
 * 987654321 in every shape/key/surface the auditors used.
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

ini_set('error_log', sys_get_temp_dir() . '/jaam-fixc.log');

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
        $slugs = $GLOBALS['jaam_fixc_terms'][$id] ?? null;
        return null === $slugs ? false : array_map(
            static fn (string $s): object =>
                (object) ['slug' => $s], $slugs);
    }
}

final class JaamFixCResponse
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

final class JaamFixCRequest
{
    public function __construct(private string $route)
    {
    }
    public function get_route(): string
    {
        return $this->route;
    }
}

final class JaamFixCProduct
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

final class Phase3FixCTest extends TestCase
{
    private const PRICE = '987654321';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $post = static fn (int $id, string $status,
            string $type = 'product', int $parent = 0): object
            => (object) [
                'ID' => $id, 'post_status' => $status,
                'post_type' => $type, 'post_parent' => $parent,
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
        $GLOBALS['jaam_fixc_terms'] = [
            6 => ['exclude-from-catalog',
                'exclude-from-search'],
        ];
        $GLOBALS['jaam_a_caps'] = [];
        unset($GLOBALS['post'], $GLOBALS['comment']);
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset(
            $GLOBALS['jaam_test_posts'],
            $GLOBALS['jaam_test_post_meta'],
            $GLOBALS['jaam_fixc_terms'],
            $GLOBALS['jaam_a_caps'],
            $GLOBALS['post'],
            $GLOBALS['comment']
        );
    }

    private function assertNoPrice(mixed $data): void
    {
        $json = (string) json_encode($data,
            JSON_UNESCAPED_UNICODE);
        foreach ([self::PRICE, self::PRICE . '00',
                  '987,654,321', '۹۸۷۶۵۴۳۲۱',
                  '۹۸۷٬۶۵۴٬۳۲۱'] as $shape) {
            self::assertStringNotContainsString(
                $shape, $json, 'leaked ' . $shape);
        }
    }

    /** @return array<string,mixed> */
    private function inquiryNode(): array
    {
        return [
            'id' => 5,
            'name' => 'گوشی ' . self::PRICE,
            'slug' => 'phone-5',
            'description' => 'قیمت ' . self::PRICE
                . ' تومان و ۹۸۷٬۶۵۴٬۳۲۱',
            'short_description' => 'فقط 987,654,321',
            'prices' => (object) [
                'price' => self::PRICE . '00',
                'regular_price' => self::PRICE . '00',
                'sale_price' => self::PRICE . '00',
                'price_range' => (object) [
                    'min_amount' => self::PRICE . '00',
                    'max_amount' => self::PRICE . '00',
                ],
            ],
            'price_html' => '<span>' . self::PRICE . '</span>',
            'extensions' => (object) ['foo' => (object) [
                'cost' => self::PRICE,
                'msrp' => self::PRICE,
                'value' => self::PRICE,
                'charge' => self::PRICE,
                'discount_percent' => 37,
                'rrp' => self::PRICE,
                'supplierCost' => self::PRICE,
                'note' => 'قیمت ' . self::PRICE,
                'note_num' => (int) self::PRICE,
                'keep' => 'ok',
            ]],
            'total_sales' => 3,
        ];
    }

    /* S2: extensions synonyms + description text (Store). */
    public function testStoreExtensionsSynonymsAndText(): void
    {
        $result = StoreApiPriceGuard::scrubStoreData(
            $this->inquiryNode());
        $node = $result['data'];
        $foo = $node['extensions']->foo;
        foreach (['cost', 'msrp', 'value', 'charge', 'rrp',
                  'supplierCost', 'discount_percent'] as $k) {
            self::assertNull($foo->$k, $k);
        }
        self::assertSame('ok', $foo->keep);
        self::assertNull($foo->note_num);
        self::assertSame(3, $node['total_sales']);
        $this->assertNoPrice($node);
        foreach (['cost', 'msrp', 'value', 'charge',
                  'discount_percent'] as $k) {
            self::assertContains(
                $k, $result['unknown_price_keys'], $k);
        }
    }

    /* S3: string id, no signature keys. */
    public function testStoreStringIdNoSignature(): void
    {
        $node = $this->inquiryNode();
        $node['id'] = '5';
        $result = StoreApiPriceGuard::scrubStoreData($node);
        self::assertNull($result['data']['prices']->price);
        $this->assertNoPrice($result['data']);

        // Non-public via string id drops from a list.
        $hidden = ['id' => '6', 'name' => 'پنهان',
            'prices' => (object) [
                'price' => self::PRICE . '00']];
        $list = StoreApiPriceGuard::scrubStoreData(
            [$hidden, $this->inquiryNode()]);
        self::assertSame([5],
            array_column($list['data'], 'id'));
        self::assertSame(1, $list['list_removed']);
    }

    /* S3: cart without total_price; collection min_amount. */
    public function testCartWithoutTotalPriceAndCollection(): void
    {
        $cart = [
            'items' => [[
                'key' => 'k5', 'id' => '5', 'quantity' => 1,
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
                'total_items' => self::PRICE . '00',
                'total_discount' => '12345',
            ],
            'items_count' => 2,
            'needs_payment' => true,
        ];
        $result = StoreApiPriceGuard::scrubStoreData($cart);
        $node = $result['data'];
        self::assertSame([7],
            array_column($node['items'], 'id'));
        self::assertNull($node['totals']->total_items);
        self::assertNull($node['totals']->total_discount);
        self::assertSame(1, $node['items_count']);
        $this->assertNoPrice($node);

        $collection = StoreApiPriceGuard::scrubStoreData([
            'price_range' => (object) [
                'min_amount' => self::PRICE,
                'max_amount' => self::PRICE,
            ],
        ]);
        self::assertNull($collection['data']['price_range']);
        $this->assertNoPrice($collection['data']);
    }

    /* S1+S2: wc/v3 meta synonyms, extensions, description. */
    public function testWcPrepareMetaSynonymsAndText(): void
    {
        $meta = [];
        foreach (['supplier_price', '_SUPPLIER_PRICE',
                  '_supplier_cost', 'cost', '_msrp',
                  'discount_percent', '_jaam_price_mode',
                  '_sku', 'costume_size'] as $key) {
            $meta[] = ['id' => 1, 'key' => $key,
                'value' => '_jaam_price_mode' === $key
                    ? 'inquiry'
                    : ('_sku' === $key ? 'SKU-5'
                        : ('costume_size' === $key
                            ? 'XL' : self::PRICE))];
        }
        $data = [
            'id' => 5,
            'name' => 'گوشی ' . self::PRICE,
            'description' => 'قیمت ' . self::PRICE,
            'short_description' => '۹۸۷٬۶۵۴٬۳۲۱ تومان',
            'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => self::PRICE,
            'price_html' => self::PRICE,
            'on_sale' => true,
            'purchasable' => true,
            'meta_data' => $meta,
            'extensions' => ['foo' => [
                'cost' => self::PRICE,
                'discount_percent' => 37,
            ]],
            'price_range' => ['min_price' => self::PRICE],
            'discount_percent' => 37,
        ];
        $out = StoreApiPriceGuard::guardWcPrepare(
            new JaamFixCResponse($data),
            new JaamFixCProduct(5));
        $got = $out->get_data();
        self::assertSame(
            ['_jaam_price_mode', '_sku', 'costume_size'],
            array_column($got['meta_data'], 'key'));
        self::assertNull($got['extensions']['foo']['cost']);
        self::assertNull(
            $got['extensions']['foo']['discount_percent']);
        self::assertNull($got['price_range']);
        self::assertNull($got['discount_percent']);
        $this->assertNoPrice($got);
    }

    /* S5: hidden published product, guest wc/v3. */
    public function testWcHiddenGuestQueryAndPrepare(): void
    {
        $guest = StoreApiPriceGuard::guardWcQuery(
            ['post_status' => ['publish', 'draft']]);
        self::assertSame(['publish'], $guest['post_status']);
        $taxJson = (string) json_encode($guest['tax_query']);
        self::assertStringContainsString(
            'exclude-from-catalog', $taxJson);
        self::assertStringContainsString(
            'exclude-from-search', $taxJson);
        self::assertStringContainsString(
            'NOT IN', $taxJson);
        $metaJson = (string) json_encode($guest['meta_query']);
        self::assertStringContainsString(
            '_visibility', $metaJson);
        self::assertStringContainsString('hidden', $metaJson);

        // Existing queries are wrapped, not replaced.
        $wrapped = StoreApiPriceGuard::guardWcQuery([
            'tax_query' => ['relation' => 'OR',
                ['taxonomy' => 'product_cat', 'terms' => [1]]],
            'meta_query' => [['key' => '_stock_status',
                'value' => 'instock']],
        ]);
        self::assertSame('AND',
            $wrapped['tax_query']['relation']);
        self::assertSame('AND',
            $wrapped['meta_query']['relation']);

        // Editor query untouched.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $args = ['post_status' => ['publish', 'draft']];
        self::assertSame($args,
            StoreApiPriceGuard::guardWcQuery($args));
        $GLOBALS['jaam_a_caps'] = [];

        // Guest single-read of hidden product: no price.
        $data = ['id' => 6, 'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => '', 'price_html' => self::PRICE,
            'description' => self::PRICE,
            'meta_data' => [['id' => 1,
                'key' => 'supplier_price',
                'value' => self::PRICE]]];
        $out = StoreApiPriceGuard::guardWcPrepare(
            new JaamFixCResponse($data),
            new JaamFixCProduct(
                6, 'publish', 'hidden', 'auto'));
        $this->assertNoPrice($out->get_data());
        self::assertSame([], $out->get_data()['meta_data']);

        // Editor still sees the hidden product price.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $editor = StoreApiPriceGuard::guardWcPrepare(
            new JaamFixCResponse($data),
            new JaamFixCProduct(
                6, 'publish', 'hidden', 'auto'));
        self::assertSame(self::PRICE,
            $editor->get_data()['price']);
    }

    /* S2: own catalog REST egress (guardPrice defence). */
    public function testCatalogEgressExtraFields(): void
    {
        $body = ['data' => ['items' => [[
            'id' => 5,
            'name' => 'گوشی ' . self::PRICE,
            'price' => [
                'price_toman' => null,
                'regular_price_toman' => null,
                'on_sale' => true,
                'is_inquiry' => true,
                'discount_percent' => 37,
                'price_range' => [self::PRICE, self::PRICE],
                'min_price_toman' => (int) self::PRICE,
                'cost' => (int) self::PRICE,
            ],
            'discount_percent' => 37,
            'min_price_toman' => (int) self::PRICE,
            'extensions' => ['value' => (int) self::PRICE],
        ], [
            'id' => 7,
            'name' => 'عادی',
            'price' => [
                'price_toman' => 500000,
                'regular_price_toman' => 600000,
                'on_sale' => true,
                'is_inquiry' => false,
            ],
            'discount_percent' => 16,
        ]]], 'meta' => ['total' => 2]];
        $response = new JaamFixCResponse(
            $body, ['ETag' => '"abc"']);
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            $response, null,
            new JaamFixCRequest('/jaamstore/v1/catalog'));
        $items = $out->get_data()['data']['items'];
        self::assertNull(
            $items[0]['price']['discount_percent']);
        self::assertNull($items[0]['price']['price_range']);
        self::assertNull(
            $items[0]['price']['min_price_toman']);
        self::assertNull($items[0]['price']['cost']);
        self::assertFalse($items[0]['price']['on_sale']);
        self::assertNull($items[0]['discount_percent']);
        self::assertNull($items[0]['min_price_toman']);
        self::assertNull($items[0]['extensions']['value']);
        $this->assertNoPrice($items[0]);
        // Public item byte-identical, total untouched.
        self::assertSame($body['data']['items'][1], $items[1]);
        self::assertSame(2, $out->get_data()['meta']['total']);
        self::assertArrayNotHasKey(
            'ETag', $out->get_headers());
    }

    /* S4: comment feed + RSS title under the guard. */
    public function testCommentFeedAndTitleRss(): void
    {
        $manifest = StoreApiPriceGuard::hookManifest();
        $byHook = [];
        foreach ($manifest as $row) {
            $byHook[$row['hook']] = $row;
        }
        self::assertArrayHasKey('comment_text_rss', $byHook);
        self::assertArrayHasKey('the_title_rss', $byHook);
        // S3: every rewrite runs last.
        foreach (['rest_post_dispatch',
                  'woocommerce_rest_prepare_product_object',
                  'woocommerce_rest_product_object_query',
                  'oembed_response_data', 'the_content_feed',
                  'the_title_rss', 'comment_text_rss'] as $h) {
            self::assertSame(PHP_INT_MAX,
                $byHook[$h]['priority'], $h);
        }

        $comment = (object) ['comment_post_ID' => 5];
        $out = StoreApiPriceGuard::guardCommentFeedContent(
            'قیمتش ' . self::PRICE . ' بود', $comment);
        $this->assertNoPrice($out);
        self::assertStringContainsString('بود', $out);

        // Comment on hidden product: no text feeds.
        self::assertSame('',
            StoreApiPriceGuard::guardCommentFeedContent(
                'متن', (object) ['comment_post_ID' => 6]));
        // Comment on a blog post: untouched.
        self::assertSame('متن ' . self::PRICE,
            StoreApiPriceGuard::guardCommentFeedContent(
                'متن ' . self::PRICE,
                (object) ['comment_post_ID' => 8]));

        // RSS title of inquiry product loses the price;
        // hidden product title does not feed.
        $GLOBALS['post'] = (object) ['ID' => 5,
            'post_type' => 'product'];
        $title = StoreApiPriceGuard::guardFeedContent(
            'گوشی ' . self::PRICE);
        $this->assertNoPrice($title);
        $GLOBALS['post'] = (object) ['ID' => 6,
            'post_type' => 'product'];
        self::assertSame('',
            StoreApiPriceGuard::guardFeedContent('پنهان'));
    }

    /* Degrade registration + state hardening (wp-woo #3/#11). */
    public function testDegradeRegistrationAndState(): void
    {
        $core = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core'
            . '/jaamstore-core.php');
        $svg = strpos($core,
            'jaamstore_core_register_svg_deny_gate();');
        $price = strpos($core,
            'jaamstore_core_register_price_guard();');
        $multisite = strpos($core, 'is_multisite()', $price);
        $theme = strpos($core,
            'jaamstore_core_theme_compatible', $price);
        self::assertNotFalse($price);
        self::assertGreaterThan($svg, $price);
        self::assertLessThan($multisite, $price,
            'price guard before multisite guard');
        self::assertLessThan($theme, $price,
            'price guard before theme guard');
        self::assertStringContainsString(
            "version_compare( PHP_VERSION, '8.1', '<' )",
            $core);

        // Non-product post id fails closed.
        $states = StoreApiPriceGuard::resolveStates([8]);
        self::assertSame(['public' => false,
            'inquiry' => true], $states[8]);

        // Memo invalidation: mode flip mid-request re-reads.
        self::assertTrue(
            StoreApiPriceGuard::resolveStates([7])[7]
                ['public']);
        $GLOBALS['jaam_test_post_meta'][7]
            ['_jaam_price_mode'] = 'inquiry';
        StoreApiPriceGuard::invalidateStateCacheOnMeta(
            1, 7, '_jaam_price_mode', 'inquiry');
        self::assertTrue(
            StoreApiPriceGuard::resolveStates([7])[7]
                ['inquiry']);
        // Unrelated meta does not clear (no crash, state kept).
        StoreApiPriceGuard::invalidateStateCacheOnMeta(
            1, 7, '_sku', 'x');
        StoreApiPriceGuard::invalidateStateCacheOnTerms(
            7, [], [], 'product_cat', false, []);
        self::assertTrue(
            StoreApiPriceGuard::resolveStates([7])[7]
                ['inquiry']);
    }

    /* T34 probe sees the synonym family now. */
    public function testProbeSeesSynonyms(): void
    {
        self::assertSame(
            ['_SUPPLIER_PRICE', '_supplier_cost', 'cost',
                'supplier_price'],
            StoreApiPriceGuard::probeUnknownMetaKeys([
                'supplier_price', '_SUPPLIER_PRICE',
                '_supplier_cost', 'cost', '_jaam_price_mode',
                '_sku', 'costume_size',
                ...StoreApiPriceGuard::META_PRICE_KEYS,
            ]));
        self::assertSame(
            ['charge', 'cost', 'discount_percent', 'msrp',
                'value'],
            StoreApiPriceGuard::probeUnknownPriceKeys([
                'extensions' => ['foo' => [
                    'cost' => 1, 'msrp' => 1, 'value' => 1,
                    'charge' => 1, 'discount_percent' => 37,
                    'discount_type' => 'percent',
                    'total_sales' => 3,
                ]],
            ]));
    }
}
