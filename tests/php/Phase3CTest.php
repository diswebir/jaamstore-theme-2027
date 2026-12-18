<?php
declare(strict_types=1);

/**
 * Phase 3 builder C: JS-P3-T33 price-leak guard +
 * JS-P3-T34 hook/field probe (plan 03/01 §3.11).
 * Structured field assertions per surface plus an
 * all-shapes numeric search (raw, minor unit, formatted,
 * Persian/Arabic digits, decimal) over the encoded body.
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

// Guard error_log lines are expected behaviour, not output.
ini_set('error_log', sys_get_temp_dir() . '/jaam-phase3c.log');

if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] =
            [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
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
if (!function_exists('wc_add_notice')) {
    function wc_add_notice(string $message,
        string $type = 'success'): void
    {
        $GLOBALS['jaam_c_notices'][] = [$message, $type];
    }
}
if (!function_exists('get_the_terms')) {
    function get_the_terms(int $id, string $taxonomy)
    {
        $slugs = $GLOBALS['jaam_c_visibility_terms'][$id]
            ?? null;
        return null === $slugs ? false : array_map(
            static fn (string $s): object =>
                (object) ['slug' => $s], $slugs);
    }
}
if (!function_exists('_prime_post_caches')) {
    function _prime_post_caches(array $ids,
        bool $terms = true, bool $meta = true): void
    {
        // Record in BOTH globals: whichever suite's stub wins
        // the load-order race, the chunk record is the same.
        $GLOBALS['jaam_c_prime'][] = count($ids);
        $GLOBALS['jaam_r14_post_prime_chunks'][] = count($ids);
    }
    function update_postmeta_cache(array $ids): bool
    {
        $GLOBALS['jaam_c_prime_meta'][] = count($ids);
        return true;
    }
    function update_object_term_cache(
        array $ids, string $taxonomy): bool
    {
        $GLOBALS['jaam_c_prime_terms'][] = count($ids);
        return true;
    }
}

final class JaamPhase3CResponse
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

final class JaamPhase3CRequest
{
    public function __construct(private string $route)
    {
    }
    public function get_route(): string
    {
        return $this->route;
    }
}

final class JaamPhase3CError
{
    /** @var array<string,string[]> */
    public array $errors = [];
    public function add(string $code, string $message): void
    {
        $this->errors[$code][] = $message;
    }
    /** @return string[] */
    public function get_error_codes(): array
    {
        return array_keys($this->errors);
    }
}

final class JaamPhase3CCart
{
    public int $calculateCalls = 0;
    /** @param array<string,array<string,mixed>> $items */
    public function __construct(private array $items)
    {
    }
    /** @return array<string,array<string,mixed>> */
    public function get_cart(): array
    {
        return $this->items;
    }
    public function remove_cart_item(string $key): bool
    {
        unset($this->items[$key]);
        return true;
    }
    public function calculate_totals(): void
    {
        $this->calculateCalls++;
    }
}

final class JaamPhase3CProduct
{
    public function __construct(
        private int $id,
        private string $status = 'publish',
        private string $visibility = 'visible',
        private string $priceMode = 'auto',
        private int $parentId = 0,
        private string $name = 'محصول نمونه'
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
    public function get_name(): string
    {
        return $this->name;
    }
}

final class JaamPhase3CQuery
{
    /** @var array<string,mixed> */
    public array $vars = [];
    public function __construct(private bool $feed)
    {
    }
    public function is_feed(): bool
    {
        return $this->feed;
    }
    public function get(string $key): mixed
    {
        return $this->vars[$key] ?? '';
    }
    public function set(string $key, mixed $value): void
    {
        $this->vars[$key] = $value;
    }
}

final class Phase3CTest extends TestCase
{
    /** Distinctive inquiry price; every shape must vanish. */
    private const PRICE = '1234567';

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
            101 => $post(101, 'publish'),
            102 => $post(102, 'publish'),
            103 => $post(103, 'publish'),
            104 => $post(104, 'draft'),
            105 => $post(105, 'private'),
            106 => $post(106, 'publish',
                'product_variation', 102),
            107 => $post(107, 'publish',
                'product_variation', 101),
            108 => $post(108, 'publish'),
            109 => $post(109, 'pending'),
            110 => $post(110, 'trash'),
        ];
        $GLOBALS['jaam_test_post_meta'] = [
            101 => ['_jaam_price_mode' => 'auto',
                '_price' => ['500000']],
            102 => ['_jaam_price_mode' => 'inquiry',
                '_price' => [self::PRICE],
                '_regular_price' => [self::PRICE],
                '_sale_price' => ['1000000']],
            103 => ['_jaam_price_mode' => 'auto',
                '_visibility' => 'hidden'],
            108 => ['_jaam_price_mode' => 'auto'],
        ];
        $GLOBALS['jaam_c_visibility_terms'] = [
            103 => ['exclude-from-catalog',
                'exclude-from-search'],
        ];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_c_notices'] = [];
        unset($GLOBALS['post']);
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset(
            $GLOBALS['jaam_test_posts'],
            $GLOBALS['jaam_test_post_meta'],
            $GLOBALS['jaam_c_visibility_terms'],
            $GLOBALS['jaam_a_caps'],
            $GLOBALS['jaam_c_notices'],
            $GLOBALS['post']
        );
    }

    /* ---------------- helpers ------------------------------- */

    /** @return array<string,mixed> */
    private function productNode(int $id): array
    {
        return [
            'id' => $id,
            'name' => 'محصول ' . $id,
            'slug' => 'p' . $id,
            'parent' => 0,
            'type' => 'simple',
            'permalink' => 'https://example.test/p' . $id,
            'sku' => 'SKU-' . $id,
            'on_sale' => true,
            'prices' => (object) [
                'price' => self::PRICE . '00',
                'regular_price' => self::PRICE . '00',
                'sale_price' => '100000000',
                'price_range' => (object) [
                    'min_amount' => self::PRICE . '00',
                    'max_amount' => '200000000',
                ],
                'currency_code' => 'IRT',
            ],
            'price_html' => '<span class="price">'
                . '۱٬۲۳۴٬۵۶۷ تومان</span>',
            'is_purchasable' => true,
            'total_sales' => 7,
            'categories' => [
                ['id' => 55, 'name' => 'دسته',
                    'slug' => 'cat', 'count' => 3],
            ],
            'extensions' => (object) [
                'vendor' => (object) [
                    'vendor_amount' => self::PRICE,
                    'note' => 'ok',
                ],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function cartItemNode(int $id, int $qty = 1): array
    {
        return [
            'key' => 'k' . $id,
            'id' => $id,
            'quantity' => $qty,
            'name' => 'محصول ' . $id,
            'sku' => 'SKU-' . $id,
            'permalink' => 'https://example.test/p' . $id,
            'prices' => (object) [
                'price' => self::PRICE . '00',
                'regular_price' => self::PRICE . '00',
                'sale_price' => null,
                'price_range' => null,
            ],
            'totals' => (object) [
                'line_subtotal' => self::PRICE . '00',
                'line_subtotal_tax' => '0',
                'line_total' => self::PRICE . '00',
                'line_total_tax' => '0',
            ],
            'catalog_visibility' => 'visible',
            'extensions' => (object) [],
        ];
    }

    /** @return array<string,mixed> */
    private function cartNode(array $items): array
    {
        return [
            'items' => $items,
            'coupons' => [[
                'code' => 'OFF10',
                'discount_type' => 'percent',
                'totals' => (object) [
                    'total_discount' => '12345670',
                    'total_discount_tax' => '0',
                ],
            ]],
            'fees' => [[
                'key' => 'fee1', 'name' => 'کارمزد',
                'totals' => (object) [
                    'total' => '5000', 'total_tax' => '0',
                ],
            ]],
            'totals' => (object) [
                'total_items' => '173456700',
                'total_items_tax' => '0',
                'total_fees' => '5000',
                'total_fees_tax' => '0',
                'total_discount' => '12345670',
                'total_discount_tax' => '0',
                'total_shipping' => '30000',
                'total_shipping_tax' => '0',
                'total_price' => '161111030',
                'total_tax' => '0',
                'tax_lines' => [[
                    'name' => 'مالیات', 'price' => '111',
                    'rate' => '10%',
                ]],
            ],
            'needs_payment' => true,
            'has_calculated_shipping' => true,
            'shipping_rates' => [[
                'package_id' => 0,
                'shipping_rates' => [[
                    'rate_id' => 'flat:1', 'name' => 'پست',
                    'price' => '30000', 'taxes' => '0',
                ]],
            ]],
            'items_count' => 3,
            'items_weight' => 900,
            'cross_sells' => [],
            'errors' => [],
            'extensions' => (object) [],
        ];
    }

    /**
     * Batch resolver double: records every call so the
     * no-N+1 contract is asserted, not assumed.
     *
     * @param array<int,array{public:bool,inquiry:bool}> $map
     * @param array<int,int[]> $calls
     */
    private function resolver(array $map, array &$calls): callable
    {
        return static function (array $ids) use ($map, &$calls) {
            $calls[] = $ids;
            $out = [];
            foreach ($ids as $id) {
                $out[$id] = $map[$id]
                    ?? ['public' => false, 'inquiry' => true];
            }
            return $out;
        };
    }

    private function assertNoPriceShapes(mixed $data): void
    {
        $json = (string) json_encode($data,
            JSON_UNESCAPED_UNICODE);
        foreach ([
            self::PRICE, self::PRICE . '00',
            '1,234,567', '1234567.00',
            '۱۲۳۴۵۶۷', '۱٬۲۳۴٬۵۶۷',
            '١٢٣٤٥٦٧', '١٬٢٣٤٬٥٦٧',
        ] as $shape) {
            self::assertStringNotContainsString(
                $shape, $json, 'leaked shape ' . $shape);
        }
    }

    /* ---------------- T34 manifest / register --------------- */

    public function testHookManifestAndRegister(): void
    {
        $manifest = StoreApiPriceGuard::hookManifest();
        $hooks = array_column($manifest, 'hook');
        foreach ([
            'rest_post_dispatch',
            'woocommerce_add_to_cart_validation',
            'woocommerce_store_api_validate_add_to_cart',
            'woocommerce_cart_loaded_from_session',
            'woocommerce_store_api_cart_errors',
            'woocommerce_rest_prepare_product_object',
            'woocommerce_rest_prepare_product_variation_object',
            'woocommerce_rest_product_object_query',
            'woocommerce_rest_product_variation_object_query',
            'oembed_response_data', 'pre_get_posts',
            'the_content_feed', 'the_excerpt_rss',
        ] as $hook) {
            self::assertContains($hook, $hooks, $hook);
        }
        $before = [];
        foreach ($hooks as $hook) {
            $before[$hook] = count(
                $GLOBALS['jaam_a_hooks'][$hook] ?? []);
        }
        StoreApiPriceGuard::register();
        foreach ($manifest as $row) {
            $entries = array_slice(
                $GLOBALS['jaam_a_hooks'][$row['hook']] ?? [],
                $before[$row['hook']]);
            $match = array_filter($entries,
                static fn (array $e): bool =>
                    [StoreApiPriceGuard::class,
                        $row['callback']] === $e[0]
                    && $row['priority'] === $e[1]
                    && $row['args'] === $e[2]);
            self::assertNotEmpty($match,
                'register ' . $row['hook']);
        }
    }

    /* ---------------- Store API product/list ---------------- */

    public function testInquiryProductNodeScrubbed(): void
    {
        $calls = [];
        $result = StoreApiPriceGuard::scrubStoreData(
            $this->productNode(102),
            $this->resolver([102 => [
                'public' => true, 'inquiry' => true]], $calls));
        $node = $result['data'];
        self::assertNull($node['prices']->price);
        self::assertNull($node['prices']->regular_price);
        self::assertNull($node['prices']->sale_price);
        self::assertNull(
            $node['prices']->price_range->min_amount);
        self::assertNull(
            $node['prices']->price_range->max_amount);
        self::assertSame('', $node['price_html']);
        self::assertFalse($node['on_sale']);
        self::assertFalse($node['is_purchasable']);
        self::assertNull(
            $node['extensions']->vendor->vendor_amount);
        self::assertSame(
            'ok', $node['extensions']->vendor->note);
        self::assertContains(
            'vendor_amount', $result['unknown_price_keys']);
        // Term node and safe counter untouched.
        self::assertSame(55, $node['categories'][0]['id']);
        self::assertSame(3, $node['categories'][0]['count']);
        self::assertSame(7, $node['total_sales']);
        $this->assertNoPriceShapes($node);
    }

    public function testPublicProductUntouched(): void
    {
        $calls = [];
        $node = $this->productNode(101);
        $result = StoreApiPriceGuard::scrubStoreData($node,
            $this->resolver([101 => [
                'public' => true, 'inquiry' => false]], $calls));
        self::assertSame(
            self::PRICE . '00', $result['data']['prices']->price);
        self::assertTrue($result['data']['is_purchasable']);
        self::assertSame(0, $result['list_removed']);
    }

    public function testListDropsNonPublicAndBatchesState(): void
    {
        $calls = [];
        $map = [
            101 => ['public' => true, 'inquiry' => false],
            102 => ['public' => true, 'inquiry' => true],
            103 => ['public' => false, 'inquiry' => false],
            104 => ['public' => false, 'inquiry' => false],
            105 => ['public' => false, 'inquiry' => false],
        ];
        $list = array_map(
            fn (int $id): array => $this->productNode($id),
            [101, 102, 103, 104, 105]);
        $result = StoreApiPriceGuard::scrubStoreData(
            $list, $this->resolver($map, $calls));
        self::assertSame([101, 102],
            array_column($result['data'], 'id'));
        self::assertSame(3, $result['list_removed']);
        self::assertNull($result['data'][1]['prices']->price);
        // One batched resolver call with every id (no N+1).
        self::assertCount(1, $calls);
        self::assertSame([101, 102, 103, 104, 105],
            array_values($calls[0]));
        $this->assertNoPriceShapes($result['data'][1]);
    }

    public function testRootNonPublicBecomes404(): void
    {
        $response = new JaamPhase3CResponse(
            $this->productNode(104),
            ['X-WP-Total' => '1']);
        // Default resolver reads the draft fixture.
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            $response, null,
            new JaamPhase3CRequest('/wc/store/v1/products/104'));
        self::assertSame(404, $out->get_status());
        self::assertSame('rest_no_route',
            $out->get_data()['code']);
        $this->assertNoPriceShapes($out->get_data());
    }

    public function testListHeadersStrippedAndScopeHard(): void
    {
        $list = [$this->productNode(101),
            $this->productNode(103)];
        $response = new JaamPhase3CResponse($list, [
            'X-WP-Total' => '2', 'X-WP-TotalPages' => '1',
            'Link' => '<https://example.test/next>; rel="next"',
        ]);
        $out = StoreApiPriceGuard::guardRestPostDispatch(
            $response, null,
            new JaamPhase3CRequest('/wc/store/v1/products'));
        self::assertSame([101],
            array_column($out->get_data(), 'id'));
        self::assertArrayNotHasKey(
            'X-WP-Total', $out->get_headers());
        self::assertArrayNotHasKey(
            'X-WP-TotalPages', $out->get_headers());
        self::assertArrayHasKey('Link', $out->get_headers());

        // Outside wc/store: byte-identical pass-through.
        $other = new JaamPhase3CResponse($list,
            ['X-WP-Total' => '2']);
        $out2 = StoreApiPriceGuard::guardRestPostDispatch(
            $other, null,
            new JaamPhase3CRequest('/wp/v2/product'));
        self::assertSame($list, $out2->get_data());
        self::assertSame(['X-WP-Total' => '2'],
            $out2->get_headers());
    }

    /* ---------------- cart / checkout / batch --------------- */

    public function testCartDefenceNeutralisesEveryTotal(): void
    {
        $calls = [];
        $map = [
            102 => ['public' => true, 'inquiry' => true],
            108 => ['public' => true, 'inquiry' => false],
        ];
        $cart = $this->cartNode([
            $this->cartItemNode(102, 2),
            $this->cartItemNode(108, 1),
        ]);
        $result = StoreApiPriceGuard::scrubStoreData(
            $cart, $this->resolver($map, $calls));
        $node = $result['data'];
        self::assertSame([108],
            array_column($node['items'], 'id'));
        foreach (['total_items', 'total_items_tax',
                  'total_fees', 'total_fees_tax',
                  'total_discount', 'total_discount_tax',
                  'total_shipping', 'total_shipping_tax',
                  'total_price', 'total_tax'] as $key) {
            self::assertNull($node['totals']->$key, $key);
        }
        self::assertNull(
            $node['totals']->tax_lines[0]['price']);
        self::assertSame(
            'مالیات', $node['totals']->tax_lines[0]['name']);
        self::assertSame(
            '10%', $node['totals']->tax_lines[0]['rate']);
        self::assertNull($node['coupons'][0]['totals']
            ->total_discount);
        self::assertNull($node['coupons'][0]['totals']
            ->total_discount_tax);
        self::assertNull($node['fees'][0]['totals']->total);
        self::assertNull(
            $node['fees'][0]['totals']->total_tax);
        $rate = $node['shipping_rates'][0]
            ['shipping_rates'][0];
        self::assertNull($rate['price']);
        self::assertNull($rate['taxes']);
        self::assertSame(1, $node['items_count']);
        self::assertFalse($node['needs_payment']);
        self::assertFalse($node['has_calculated_shipping']);
        self::assertNull($node['items_weight']);
        // Remaining public item keeps its own prices.
        self::assertSame(self::PRICE . '00',
            $node['items'][0]['prices']->price);
    }

    public function testCheckoutErrorAndBatchNodesScrubbed(): void
    {
        $calls = [];
        $map = [
            102 => ['public' => true, 'inquiry' => true],
            103 => ['public' => false, 'inquiry' => false],
            108 => ['public' => true, 'inquiry' => false],
        ];
        $cart = $this->cartNode([
            $this->cartItemNode(102), $this->cartItemNode(108),
        ]);
        $payload = [
            'checkout' => [
                '__experimentalCart' => $cart,
            ],
            'error' => [
                'code' => 'woocommerce_cart_error',
                'message' => 'خطا',
                'data' => ['status' => 409, 'cart' => $cart],
            ],
            'batch' => ['responses' => [
                ['status' => 200, 'body' => [
                    $this->productNode(103),
                    $this->productNode(102),
                ]],
                ['status' => 200, 'body' => [
                    'price_range' => (object) [
                        'min_price' => self::PRICE . '00',
                        'max_price' => self::PRICE . '00',
                    ],
                    'attribute_counts' => [
                        ['term' => 9, 'count' => 1],
                    ],
                    'rating_counts' => [],
                    'stock_status_counts' => [],
                    'taxonomy_counts' => [],
                ]],
            ]],
        ];
        $result = StoreApiPriceGuard::scrubStoreData(
            $payload, $this->resolver($map, $calls));
        $data = $result['data'];
        foreach ([
            $data['checkout']['__experimentalCart'],
            $data['error']['data']['cart'],
        ] as $node) {
            self::assertSame([108],
                array_column($node['items'], 'id'));
            self::assertNull($node['totals']->total_price);
            self::assertFalse($node['needs_payment']);
        }
        $batchList = $data['batch']['responses'][0]['body'];
        self::assertSame([102],
            array_column($batchList, 'id'));
        self::assertNull($batchList[0]['prices']->price);
        $collection = $data['batch']['responses'][1]['body'];
        self::assertNull($collection['price_range']);
        self::assertSame(1,
            $collection['attribute_counts'][0]['count']);
        $this->assertNoPriceShapes($batchList);
        $this->assertNoPriceShapes($collection);
    }

    public function testCollectionDataPriceRangeAlwaysNull(): void
    {
        $calls = [];
        $result = StoreApiPriceGuard::scrubStoreData([
            'price_range' => (object) [
                'min_price' => '50000000',
                'max_price' => '90000000',
                'currency_code' => 'IRT',
            ],
            'attribute_counts' => null,
            'rating_counts' => [['rating' => 5, 'count' => 2]],
            'stock_status_counts' => [],
            'taxonomy_counts' => [],
        ], $this->resolver([], $calls));
        self::assertNull($result['data']['price_range']);
        self::assertSame(2,
            $result['data']['rating_counts'][0]['count']);
    }

    /* ---------------- cart lifecycle ------------------------ */

    public function testCartLoadedRemovalAndAnnouncement(): void
    {
        $item = static fn (int $id, string $name): array => [
            'product_id' => $id, 'variation_id' => 0,
            'quantity' => 1,
            'data' => new JaamPhase3CProduct(
                $id, 'publish', 'visible', 'auto', 0, $name),
        ];
        $cart = new JaamPhase3CCart([
            'a' => $item(102, 'گوشی استعلامی'),
            'b' => $item(108, 'گوشی عادی'),
            'c' => $item(103, 'گوشی پنهان'),
        ]);
        StoreApiPriceGuard::guardCartLoaded($cart);
        self::assertSame(['b'],
            array_keys($cart->get_cart()));
        self::assertSame(1, $cart->calculateCalls);

        $errors = new JaamPhase3CError();
        StoreApiPriceGuard::guardCartErrors($errors, $cart);
        StoreApiPriceGuard::guardCartErrors($errors, $cart);
        self::assertSame(
            [StoreApiPriceGuard::REMOVED_CODE],
            $errors->get_error_codes());
        $message = $errors->errors[
            StoreApiPriceGuard::REMOVED_CODE][0];
        self::assertStringContainsString(
            'گوشی استعلامی', $message);
        self::assertStringContainsString(
            'از سبد حذف شد', $message);
        self::assertCount(1, $errors->errors[
            StoreApiPriceGuard::REMOVED_CODE]);

        // Clean request: no announcement.
        StoreApiPriceGuard::resetRequestState();
        $clean = new JaamPhase3CError();
        StoreApiPriceGuard::guardCartErrors($clean, $cart);
        self::assertSame([], $clean->errors);
    }

    public function testAddToCartValidation(): void
    {
        self::assertFalse(
            StoreApiPriceGuard::guardAddToCart(true, 102, 1));
        self::assertNotEmpty($GLOBALS['jaam_c_notices']);
        self::assertFalse(
            StoreApiPriceGuard::guardAddToCart(true, 103, 1));
        self::assertFalse(StoreApiPriceGuard::guardAddToCart(
            true, 102, 1, 106));
        self::assertTrue(
            StoreApiPriceGuard::guardAddToCart(true, 101, 1));
        self::assertTrue(StoreApiPriceGuard::guardAddToCart(
            true, 101, 1, 107));
        self::assertFalse(
            StoreApiPriceGuard::guardAddToCart(false, 101, 1));

        $threw = false;
        try {
            StoreApiPriceGuard::guardStoreValidateAddToCart(
                new JaamPhase3CProduct(
                    102, 'publish', 'visible', 'inquiry'));
        } catch (Exception $e) {
            $threw = true;
            $this->assertNoPriceShapes($e->getMessage());
        }
        self::assertTrue($threw);
        StoreApiPriceGuard::guardStoreValidateAddToCart(
            new JaamPhase3CProduct(101));
    }

    /* ---------------- wc/v3 --------------------------------- */

    public function testWcPrepareScrubsInquiryForEveryRole(): void
    {
        $meta = [];
        foreach (StoreApiPriceGuard::META_PRICE_KEYS as $key) {
            $meta[] = ['id' => 1, 'key' => $key,
                'value' => self::PRICE];
        }
        $meta[] = ['id' => 2, 'key' => '_vendor_price_extra',
            'value' => self::PRICE];
        $meta[] = ['id' => 3, 'key' => '_jaam_price_mode',
            'value' => 'inquiry'];
        $meta[] = ['id' => 4, 'key' => '_sku',
            'value' => 'SKU-102'];
        $data = [
            'id' => 102,
            'price' => self::PRICE,
            'regular_price' => self::PRICE,
            'sale_price' => '1000000',
            'price_html' => '<span>۱٬۲۳۴٬۵۶۷ تومان</span>',
            'on_sale' => true,
            'purchasable' => true,
            'catalog_visibility' => 'visible',
            'meta_data' => $meta,
            'vendor_total_amount' => self::PRICE,
        ];
        // Even an editor loses the inquiry price in wc/v3.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $response = new JaamPhase3CResponse($data);
        $out = StoreApiPriceGuard::guardWcPrepare(
            $response,
            new JaamPhase3CProduct(
                102, 'publish', 'visible', 'inquiry'));
        $got = $out->get_data();
        foreach (['price', 'regular_price', 'sale_price',
                  'price_html'] as $key) {
            self::assertSame('', $got[$key], $key);
        }
        self::assertFalse($got['on_sale']);
        self::assertFalse($got['purchasable']);
        self::assertNull($got['vendor_total_amount']);
        self::assertSame(['_jaam_price_mode', '_sku'],
            array_column($got['meta_data'], 'key'));
        $this->assertNoPriceShapes($got);

        // Variation inherits inquiry from its parent.
        $varData = $data;
        $varData['id'] = 106;
        $varOut = StoreApiPriceGuard::guardWcPrepare(
            new JaamPhase3CResponse($varData),
            new JaamPhase3CProduct(
                106, 'publish', 'visible', 'auto', 102));
        self::assertSame('', $varOut->get_data()['price']);
        $this->assertNoPriceShapes($varOut->get_data());

        // Public product passes through unchanged.
        $public = new JaamPhase3CResponse($data);
        $same = StoreApiPriceGuard::guardWcPrepare(
            $public, new JaamPhase3CProduct(101));
        self::assertSame($data, $same->get_data());
    }

    public function testWcQueryForcesPublicStatusForGuests(): void
    {
        $args = ['post_status' => ['publish', 'draft']];
        $guest = StoreApiPriceGuard::guardWcQuery($args);
        self::assertSame(['publish'], $guest['post_status']);
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $editor = StoreApiPriceGuard::guardWcQuery($args);
        self::assertSame($args, $editor);
    }

    /* ---------------- oEmbed / RSS -------------------------- */

    public function testOembedScrub(): void
    {
        $post = (object) ['ID' => 102,
            'post_type' => 'product',
            'post_status' => 'publish'];
        $data = [
            'title' => 'گوشی استعلامی',
            'html' => '<blockquote>قیمت ۱٬۲۳۴٬۵۶۷ تومان '
                . 'و 1234567 و 1,234,567.00</blockquote>',
            'price' => self::PRICE,
        ];
        $out = StoreApiPriceGuard::guardOembed(
            $data, $post, 600, 400);
        self::assertSame('گوشی استعلامی', $out['title']);
        self::assertNull($out['price']);
        $this->assertNoPriceShapes($out);

        $private = (object) ['ID' => 105,
            'post_type' => 'product',
            'post_status' => 'private'];
        self::assertSame([], StoreApiPriceGuard::guardOembed(
            $data, $private, 600, 400));

        $article = (object) ['ID' => 7,
            'post_type' => 'post', 'post_status' => 'publish'];
        self::assertSame($data,
            StoreApiPriceGuard::guardOembed(
                $data, $article, 600, 400));
    }

    public function testFeedQueryAndContent(): void
    {
        $query = new JaamPhase3CQuery(true);
        $query->vars['post_type'] = 'product';
        StoreApiPriceGuard::guardFeedQuery($query);
        self::assertSame(['publish'],
            $query->vars['post_status']);
        $clause = $query->vars['tax_query'][0];
        self::assertSame('product_visibility',
            $clause['taxonomy']);
        self::assertSame('NOT IN', $clause['operator']);
        self::assertSame(
            ['exclude-from-catalog', 'exclude-from-search'],
            $clause['terms']);

        // Blog feed untouched; OR tax_query gets wrapped.
        $blog = new JaamPhase3CQuery(true);
        $blog->vars['post_type'] = 'post';
        StoreApiPriceGuard::guardFeedQuery($blog);
        self::assertArrayNotHasKey(
            'post_status', $blog->vars);
        $or = new JaamPhase3CQuery(true);
        $or->vars['post_type'] = ['product'];
        $or->vars['tax_query'] = ['relation' => 'OR',
            ['taxonomy' => 'product_cat', 'terms' => [1]]];
        StoreApiPriceGuard::guardFeedQuery($or);
        self::assertSame('AND',
            $or->vars['tax_query']['relation']);

        $GLOBALS['post'] = (object) ['ID' => 102,
            'post_type' => 'product'];
        $text = 'قیمت: ۱۲۳۴۵۶۷ تومان / 123456700 / '
            . '<span class="woocommerce-Price-amount amount">'
            . '<bdi>۱٬۲۳۴٬۵۶۷</bdi></span> پایان';
        $out = StoreApiPriceGuard::guardFeedContent(
            $text, 'rss2');
        $this->assertNoPriceShapes($out);
        self::assertStringContainsString('پایان', $out);

        $GLOBALS['post'] = (object) ['ID' => 104,
            'post_type' => 'product'];
        self::assertSame('',
            StoreApiPriceGuard::guardFeedContent($text));
        $GLOBALS['post'] = (object) ['ID' => 101,
            'post_type' => 'product'];
        self::assertSame($text,
            StoreApiPriceGuard::guardFeedContent($text));
    }

    /* ---------------- state resolver ------------------------ */

    public function testResolveStatesMatrix(): void
    {
        $states = StoreApiPriceGuard::resolveStates(
            [101, 102, 103, 104, 105, 106, 107, 109, 110,
                999999]);
        self::assertSame(['public' => true,
            'inquiry' => false], $states[101]);
        self::assertSame(['public' => true,
            'inquiry' => true], $states[102]);
        self::assertFalse($states[103]['public']); // hidden
        self::assertFalse($states[104]['public']); // draft
        self::assertFalse($states[105]['public']); // private
        self::assertFalse($states[109]['public']); // pending
        self::assertFalse($states[110]['public']); // trash
        // Variation inherits inquiry from parent 102.
        self::assertSame(['public' => true,
            'inquiry' => true], $states[106]);
        self::assertSame(['public' => true,
            'inquiry' => false], $states[107]);
        // Unknown id fails closed.
        self::assertSame(['public' => false,
            'inquiry' => true], $states[999999]);
        // Regression: parent resolved (memoised) before the
        // variation must not make the variation non-public.
        StoreApiPriceGuard::resetRequestState();
        StoreApiPriceGuard::resolveStates([101]);
        self::assertSame(['public' => true,
            'inquiry' => false],
            StoreApiPriceGuard::resolveStates([107])[107]);
    }

    public function testResolveStatesChunksPriming(): void
    {
        $ids = [];
        for ($i = 1000; $i < 1250; $i++) {
            $GLOBALS['jaam_test_posts'][$i] = (object) [
                'ID' => $i, 'post_status' => 'publish',
                'post_type' => 'product', 'post_parent' => 0,
            ];
            $ids[] = $i;
        }
        // Load-order independent (fix round 2, QA): another
        // suite's _prime_post_caches stub may win and record
        // into jaam_r14_post_prime_chunks instead of
        // jaam_c_prime; reset and read BOTH, assert always —
        // never conditional on which stub loaded first.
        $GLOBALS['jaam_c_prime'] = [];
        $GLOBALS['jaam_r14_post_prime_chunks'] = [];
        $states = StoreApiPriceGuard::resolveStates($ids);
        self::assertCount(250, $states);
        $chunks = [] !== ($GLOBALS['jaam_c_prime'] ?? [])
            ? $GLOBALS['jaam_c_prime']
            : ($GLOBALS['jaam_r14_post_prime_chunks'] ?? []);
        foreach ($chunks as $chunk) {
            self::assertLessThanOrEqual(100, $chunk);
        }
        self::assertSame([100, 100, 50], $chunks);
    }

    /* ---------------- probe + text shapes ------------------- */

    public function testProbeUnknownKeys(): void
    {
        $known = $this->cartNode([$this->cartItemNode(108)]);
        self::assertSame([],
            StoreApiPriceGuard::probeUnknownPriceKeys($known));
        $sample = ['extensions' => (object) [
            'vendor_amount' => '1',
            'grand_total_price' => '2',
            'note' => 'x',
        ]];
        self::assertSame(
            ['grand_total_price', 'vendor_amount'],
            StoreApiPriceGuard::probeUnknownPriceKeys($sample));
        self::assertSame(['_vendor_price_extra'],
            StoreApiPriceGuard::probeUnknownMetaKeys(
                array_merge(
                    StoreApiPriceGuard::META_PRICE_KEYS,
                    ['_jaam_price_mode', '_sku',
                        '_vendor_price_extra'])));
        self::assertSame([],
            StoreApiPriceGuard::probeUnknownMetaKeys(
                StoreApiPriceGuard::META_PRICE_KEYS));
    }

    public function testStripPriceTextAllShapes(): void
    {
        $text = 'a 1234567 b 123456700 c 1,234,567 '
            . 'd ۱۲۳۴۵۶۷ e ۱٬۲۳۴٬۵۶۷ f ١٢٣٤٥٦٧ '
            . 'g 1234567.00 h ۱۲۳۴۵۶۷٫۰۰ '
            . '<span class="woocommerce-Price-amount amount">'
            . '<bdi>۱٬۲۳۴٬۵۶۷&nbsp;<span '
            . 'class="woocommerce-Price-currencySymbol">'
            . 'تومان</span></bdi></span> z';
        $out = StoreApiPriceGuard::stripPriceText(
            $text, [self::PRICE]);
        $this->assertNoPriceShapes($out);
        self::assertStringContainsString('z', $out);
        // Zero/empty price never mangles text.
        self::assertSame('سال 1405',
            StoreApiPriceGuard::stripPriceText(
                'سال 1405', ['0', '']));
    }

    public function testIdempotentCycleAndDepthCap(): void
    {
        $calls = [];
        $map = [102 => ['public' => true, 'inquiry' => true]];
        $node = $this->productNode(102);
        $node['extensions']->self = $node['extensions'];
        $once = StoreApiPriceGuard::scrubStoreData(
            $node, $this->resolver($map, $calls));
        $twice = StoreApiPriceGuard::scrubStoreData(
            $once['data'], $this->resolver($map, $calls));
        self::assertNull($twice['data']['prices']->price);
        $this->assertNoPriceShapes(
            $twice['data']['price_html']);

        $deep = ['leaf_price' => self::PRICE];
        for ($i = 0; $i < 40; $i++) {
            $deep = ['level' => $deep];
        }
        $result = StoreApiPriceGuard::scrubStoreData(
            $deep, $this->resolver([], $calls));
        $json = (string) json_encode($result['data']);
        self::assertStringNotContainsString(
            self::PRICE, $json);
    }
}
