<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 10 (audit round 10 security 8.5, no):
 * core `rest_filter_response_fields` runs on
 * `rest_post_dispatch` at priority 10, the guard only at
 * PHP_INT_MAX — `_fields=prices` (no id) reached the guard
 * as an id-less node and the inquiry price leaked on every
 * surface. Fix: same scrub once before the fields filter
 * (priority <10, full id-bearing node), PHP_INT_MAX pass
 * stays; scrub is idempotent and `_fields` only removes
 * keys, so a subset of scrubbed data is safe.
 *
 * Pipeline here is driven by hookManifest() priorities with
 * a core-fields simulation inserted at 10, so this test is
 * red while the manifest has no pre-fields pass.
 */

use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';

ini_set('error_log', sys_get_temp_dir() . '/jaam-phase3fix10.log');

final class JaamFix10Response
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

final class JaamFix10Request
{
    public function __construct(private string $route)
    {
    }
    public function get_route(): string
    {
        return $this->route;
    }
}

final class Phase3Fix10Test extends TestCase
{
    private const PRICE = '765432100';

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $post = static fn (int $id): object => (object) [
            'ID' => $id, 'post_status' => 'publish',
            'post_type' => 'product', 'post_parent' => 0,
        ];
        $GLOBALS['jaam_test_posts'] = [
            10 => $post(10), 11 => $post(11), 12 => $post(12),
        ];
        $GLOBALS['jaam_test_post_meta'] = [
            10 => ['_children' => [11]],
            11 => ['_jaam_price_mode' => 'inquiry'],
            12 => ['_jaam_price_mode' => 'auto'],
        ];
        $GLOBALS['jaam_c_visibility_terms'] = [];
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
    }

    /** Full Store product node (id 11 inquiry, 12 normal). */
    private function productNode(int $id): array
    {
        return [
            'id' => $id, 'name' => 'p' . $id, 'type' => 'simple',
            'prices' => [
                'price' => self::PRICE,
                'regular_price' => self::PRICE,
                'sale_price' => self::PRICE,
                'price_range' => [
                    'min_amount' => self::PRICE,
                    'max_amount' => self::PRICE,
                ],
            ],
            'price_html' => '<span>' . self::PRICE . '</span>',
            'is_purchasable' => true,
        ];
    }

    /**
     * rest_post_dispatch pipeline: manifest rows for the hook
     * in priority order + core fields filter at priority 10.
     * @param string[] $fields
     */
    private function dispatch(
        mixed $data, string $route, array $fields
    ): mixed {
        $response = new JaamFix10Response($data);
        $request = new JaamFix10Request($route);
        $steps = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            if ('rest_post_dispatch' === $row['hook']) {
                $steps[] = [$row['priority'], $row['callback']];
            }
        }
        $steps[] = [10, null]; // core rest_filter_response_fields
        usort($steps, static fn (array $a, array $b): int
            => $a[0] <=> $b[0]);
        foreach ($steps as [, $callback]) {
            if (null === $callback) {
                $response->set_data(
                    self::filterFields($response->get_data(), $fields));
            } else {
                StoreApiPriceGuard::$callback(
                    $response, null, $request);
            }
        }
        return $response->get_data();
    }

    /**
     * WP `_fields` subset simulation (dot paths, lists map).
     * @param string[] $fields
     */
    private static function filterFields(mixed $data, array $fields): mixed
    {
        $tree = [];
        foreach ($fields as $field) {
            $node = &$tree;
            foreach (explode('.', $field) as $part) {
                $node[$part] ??= [];
                $node = &$node[$part];
            }
            unset($node);
        }
        return self::applyFields($data, $tree);
    }

    /** @param array<string,array> $tree */
    private static function applyFields(mixed $data, array $tree): mixed
    {
        if ([] === $tree || !is_array($data)) {
            return $data;
        }
        if (array_is_list($data)) {
            return array_map(
                static fn (mixed $item): mixed
                    => self::applyFields($item, $tree),
                $data);
        }
        $out = [];
        foreach ($tree as $key => $sub) {
            if (array_key_exists($key, $data)) {
                $out[$key] = self::applyFields($data[$key], $sub);
            }
        }
        return $out;
    }

    private function assertNoMarker(mixed $data, string $shape): void
    {
        self::assertStringNotContainsString(
            self::PRICE, (string) json_encode($data),
            $shape . ' leaked the inquiry price');
    }

    public function testManifestHasPreFieldsAndFinalPass(): void
    {
        $priorities = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            if ('rest_post_dispatch' === $row['hook']
                && 'guardRestPostDispatch' === $row['callback']) {
                $priorities[] = $row['priority'];
            }
        }
        self::assertContains(PHP_INT_MAX, $priorities,
            'final PHP_INT_MAX pass stays');
        self::assertNotEmpty(array_filter(
            $priorities,
            static fn (int $p): bool => $p < 10),
            'one pass before core fields filter (priority 10)');
    }

    public function testStoreIdLessFieldsShapesNeutralised(): void
    {
        // 1: list `_fields=prices`
        $list = $this->dispatch(
            [$this->productNode(11)],
            '/wc/store/v1/products', ['prices']);
        $this->assertNoMarker($list, 'list _fields=prices');
        self::assertNull($list[0]['prices']['price']);
        self::assertNull(
            $list[0]['prices']['price_range']['min_amount']);

        // 2: single `_fields=prices`
        $single = $this->dispatch(
            $this->productNode(11),
            '/wc/store/v1/products/11', ['prices']);
        $this->assertNoMarker($single, 'single _fields=prices');
        self::assertNull($single['prices']['price']);

        // 3: `_fields=prices.price`
        $nested = $this->dispatch(
            $this->productNode(11),
            '/wc/store/v1/products/11', ['prices.price']);
        $this->assertNoMarker($nested, '_fields=prices.price');
        self::assertNull($nested['prices']['price']);

        // 4: `_fields=price_html`
        $html = $this->dispatch(
            $this->productNode(11),
            '/wc/store/v1/products/11', ['price_html']);
        $this->assertNoMarker($html, '_fields=price_html');
    }

    public function testCartIdLessFieldsNeutralised(): void
    {
        // 5: cart `_fields=items.prices,items.totals,totals`
        $cart = [
            'items' => [[
                'key' => 'abc', 'id' => 11, 'quantity' => 1,
                'name' => 'p11',
                'prices' => ['price' => self::PRICE],
                'totals' => ['line_total' => self::PRICE],
            ]],
            'items_count' => 1,
            'totals' => ['total_price' => self::PRICE],
        ];
        $out = $this->dispatch($cart, '/wc/store/v1/cart',
            ['items.prices', 'items.totals', 'totals']);
        $this->assertNoMarker($out, 'cart id-less _fields');
        self::assertSame([], $out['items']);
        self::assertNull($out['totals']['total_price']);
    }

    public function testCatalogIdLessFieldsNeutralised(): void
    {
        // 6: catalog `_fields=price.price_toman` (grouped
        // parent 10 aggregating inquiry child 11)
        $dto = [
            'id' => 10, 'type' => 'grouped', 'name' => 'گروه',
            'price' => [
                'price_toman' => (int) self::PRICE,
                'regular_price_toman' => (int) self::PRICE,
                'on_sale' => true, 'is_inquiry' => false,
            ],
            'purchasable' => true,
        ];
        $out = $this->dispatch(
            $dto, '/jaamstore/v1/catalog', ['price.price_toman']);
        $this->assertNoMarker($out, 'catalog _fields=price.price_toman');
        self::assertNull($out['price']['price_toman']);
    }

    public function testNormalPriceStandsAndIdempotent(): void
    {
        // Control: normal product `_fields=prices` untouched
        // (fail-closed on id-less nodes would kill this).
        $ok = $this->dispatch(
            $this->productNode(12),
            '/wc/store/v1/products/12', ['prices']);
        self::assertSame(self::PRICE, $ok['prices']['price']);

        // Idempotent: pipeline over its own output is a no-op
        // for the inquiry single and the cart.
        $once = $this->dispatch(
            $this->productNode(11),
            '/wc/store/v1/products/11', ['prices']);
        $twice = $this->dispatch(
            $once, '/wc/store/v1/products/11', ['prices']);
        self::assertSame($once, $twice);

        $cart = [
            'items' => [[
                'key' => 'abc', 'id' => 11, 'quantity' => 1,
                'name' => 'p11',
                'prices' => ['price' => self::PRICE],
                'totals' => ['line_total' => self::PRICE],
            ]],
            'items_count' => 1,
            'totals' => ['total_price' => self::PRICE],
        ];
        $fields = ['items.prices', 'items.totals', 'totals'];
        $cartOnce = $this->dispatch($cart, '/wc/store/v1/cart', $fields);
        $cartTwice = $this->dispatch(
            $cartOnce, '/wc/store/v1/cart', $fields);
        self::assertSame($cartOnce, $cartTwice);
    }
}
