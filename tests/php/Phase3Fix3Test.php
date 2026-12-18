<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 3 (audit round 3, lean): Store API price
 * oracle pre-query exclusion (security T1) + stampede degrade
 * deadline reserve / bounded slot attempts (seo/qa). Live
 * binary-search + 100-process evidence runs in the probe /
 * stampede tool; these lock the mechanism negatively.
 */

use JaamStoreCore\Catalog\CacheCatalog;
use JaamStoreCore\Catalog\CacheDegraded;
use JaamStoreCore\Catalog\CacheInMemoryGenerations;
use JaamStoreCore\Catalog\CacheInMemoryStore;
use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';
foreach (['CacheStore', 'CacheFreshStore', 'CacheGenerations',
          'CacheInMemoryGenerations', 'CacheInMemoryStore',
          'CacheDegraded', 'CacheCatalog'] as $class) {
    require_once __DIR__
        . '/../../wp-content/plugins/jaamstore-core/src/Catalog/'
        . $class . '.php';
}

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}

final class JaamFix3Request
{
    /** @param array<string,mixed> $params */
    public function __construct(
        private string $route,
        private array $params = [],
        private string $method = 'GET'
    ) {
    }
    public function get_route(): string
    {
        return $this->route;
    }
    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return $this->params;
    }
    public function get_method(): string
    {
        return $this->method;
    }
}

final class Phase3Fix3Test extends TestCase
{
    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['wpdb'] = (object) [
            'posts' => 'wp_posts',
            'postmeta' => 'wp_postmeta',
        ];
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset($GLOBALS['wpdb']);
    }

    private function clauses(string $postType = 'product'): string
    {
        $query = new class($postType) {
            public function __construct(private string $type)
            {
            }
            public function get(string $key): mixed
            {
                return 'post_type' === $key ? $this->type : null;
            }
        };
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            ['where' => ' AND 1=1'], $query);
        return (string) $out['where'];
    }

    /** @return iterable<string,array{0:array<string,mixed>}> */
    public static function oracleParams(): iterable
    {
        yield 'min_price' => [['min_price' => '987654321']];
        yield 'max_price' => [['max_price' => '1']];
        yield 'orderby price' => [['orderby' => 'price']];
        yield 'on_sale true' => [['on_sale' => true]];
        yield 'on_sale false' => [['on_sale' => false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('oracleParams')]
    public function testOracleParamsArmExclusion(array $params): void
    {
        $request = new JaamFix3Request(
            '/wc/store/v1/products', $params);
        self::assertNull(StoreApiPriceGuard::guardRestPreDispatch(
            null, null, $request));
        $where = $this->clauses();
        self::assertStringContainsString('NOT EXISTS', $where);
        self::assertStringContainsString(
            "'_jaam_price_mode'", $where);
        self::assertStringContainsString("'inquiry'", $where);
        self::assertStringContainsString("'_visibility'", $where);
        self::assertStringContainsString(
            'wp_posts.post_parent', $where);
        // Non-product queries in the same dispatch untouched.
        self::assertSame(' AND 1=1', $this->clauses('post'));
        // Post-dispatch disarms exactly this request.
        $response = new class {
            public function get_data(): array
            {
                return [];
            }
            public function set_data(mixed $data): void
            {
            }
        };
        StoreApiPriceGuard::guardRestPostDispatch(
            $response, null, $request);
        self::assertSame(' AND 1=1', $this->clauses());
    }

    /** @return iterable<string,array{0:string,1:array<string,mixed>,2:string}> */
    public static function nonOracle(): iterable
    {
        yield 'plain list' => ['/wc/store/v1/products', [], 'GET'];
        yield 'orderby date' => ['/wc/store/v1/products',
            ['orderby' => 'date'], 'GET'];
        yield 'min_price zero is no Woo filter' =>
            ['/wc/store/v1/products', ['min_price' => '0'], 'GET'];
        yield 'single product' => ['/wc/store/v1/products/9',
            ['min_price' => '1'], 'GET'];
        yield 'cart route' => ['/wc/store/v1/cart',
            ['min_price' => '1'], 'GET'];
        yield 'POST list' => ['/wc/store/v1/products',
            ['min_price' => '1'], 'POST'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonOracle')]
    public function testNonOracleDoesNotArm(
        string $route, array $params, string $method
    ): void {
        StoreApiPriceGuard::guardRestPreDispatch(
            null, null, new JaamFix3Request($route, $params, $method));
        self::assertSame(' AND 1=1', $this->clauses());
    }

    public function testCollectionDataArmsAndEditorDoesNot(): void
    {
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix3Request(
                '/WC/STORE/V1/products/collection-data',
                ['min_price' => '5']));
        self::assertStringContainsString('NOT EXISTS',
            $this->clauses());
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix3Request('/wc/store/v1/products',
                ['min_price' => '5']));
        self::assertSame(' AND 1=1', $this->clauses());
    }

    public function testManifestHasPreQueryHooks(): void
    {
        $byHook = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            $byHook[$row['hook']] = $row;
        }
        self::assertSame('guardRestPreDispatch',
            $byHook['rest_pre_dispatch']['callback']);
        self::assertSame('guardStorePriceOracleClauses',
            $byHook['posts_clauses']['callback']);
        self::assertSame(PHP_INT_MAX,
            $byHook['posts_clauses']['priority']);
    }

    public function testDegradeDeadlineReservesReturnPath(): void
    {
        $store = new CacheInMemoryStore();
        $store->add(
            'jaam_lock_' . hash('sha256', 'cap3'), 'dead', 300);
        $now = 2000.0;
        $cache = new CacheCatalog(
            $store, new CacheInMemoryGenerations(),
            static function () use (&$now): float {
                return $now;
            },
            static function (int $us) use (&$now): void {
                $now += $us / 1000000;
            });
        try {
            $cache->remember('cap3', 'catalog',
                static function () use ($cache, &$now): array {
                    for ($i = 0; $i < 20; $i++) {
                        $now += 0.05;
                        $cache->assertWithinDegradeDeadline();
                    }
                    return ['late' => true];
                });
            self::fail('late degrade payload returned');
        } catch (CacheDegraded $e) {
            self::assertStringContainsString(
                'p95 budget', $e->getMessage());
        }
        // Entry 2000 + 350ms budget: throw lands inside it
        // even with a 50ms cooperative step (reserve).
        self::assertLessThanOrEqual(2000.35, $now);
    }
}
