<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 4 (audit round 4, lean): U1 HEAD Store API
 * price oracle (X-WP-Total), U2 classic archive price oracle
 * ($_GET min/max_price + orderby=price* on the main query),
 * distinct fallback chip labels (UX). Theme-guard log throttle
 * is a shell-file change, covered live / by inspection.
 */

use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Security\StoreApiPriceGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src/Security'
    . '/StoreApiPriceGuard.php';
foreach (['NormalizeAliases', 'Normalizer', 'SearchScoring',
          'QueryParams', 'QueryIndexReader', 'QueryInMemoryIndex',
          'QueryCollection', 'CacheStore', 'CacheFreshStore',
          'CacheInMemoryStore', 'CacheGenerations',
          'CacheInMemoryGenerations', 'CacheDegraded',
          'CacheCatalog', 'BrandAliases'] as $class) {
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

final class JaamFix4Request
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

final class JaamFix4Query
{
    /** @param array<string,mixed> $vars */
    public function __construct(
        private array $vars = ['post_type' => 'product'],
        private bool $main = true
    ) {
    }
    public function get(string $key): mixed
    {
        return $this->vars[$key] ?? null;
    }
    public function is_main_query(): bool
    {
        return $this->main;
    }
}

final class Phase3Fix4Test extends TestCase
{
    /** @var array<string,mixed> */
    private array $savedGet = [];

    protected function setUp(): void
    {
        StoreApiPriceGuard::resetRequestState();
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['wpdb'] = (object) [
            'posts' => 'wp_posts',
            'postmeta' => 'wp_postmeta',
        ];
        $this->savedGet = $_GET;
        $_GET = [];
    }

    protected function tearDown(): void
    {
        StoreApiPriceGuard::resetRequestState();
        unset($GLOBALS['wpdb']);
        $_GET = $this->savedGet;
    }

    private function where(mixed $query = null): string
    {
        $out = StoreApiPriceGuard::guardStorePriceOracleClauses(
            ['where' => ' AND 1=1'],
            $query ?? new JaamFix4Query());
        return (string) $out['where'];
    }

    /* ---- U1: HEAD arms like GET ---- */

    /** @return iterable<string,array{0:string,1:array<string,mixed>}> */
    public static function headOracle(): iterable
    {
        yield 'min_price' => ['/wc/store/v1/products',
            ['min_price' => '987654321']];
        yield 'max_price' => ['/wc/store/v1/products',
            ['max_price' => '1']];
        yield 'orderby price' => ['/wc/store/v1/products',
            ['orderby' => 'price']];
        yield 'on_sale' => ['/wc/store/v1/products',
            ['on_sale' => true]];
        yield 'collection-data' =>
            ['/wc/store/v1/products/collection-data',
             ['min_price' => '5']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('headOracle')]
    public function testHeadArmsExclusion(
        string $route, array $params
    ): void {
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix4Request($route, $params, 'HEAD'));
        self::assertStringContainsString('NOT EXISTS', $this->where());
        self::assertStringContainsString(
            "'_jaam_price_mode'", $this->where());
    }

    public function testHeadPlainAndPostDoNotArm(): void
    {
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix4Request('/wc/store/v1/products', [], 'HEAD'));
        self::assertSame(' AND 1=1', $this->where());
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix4Request('/wc/store/v1/products',
                ['min_price' => '1'], 'POST'));
        self::assertSame(' AND 1=1', $this->where());
        // Editor HEAD stays exempt.
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        StoreApiPriceGuard::guardRestPreDispatch(null, null,
            new JaamFix4Request('/wc/store/v1/products',
                ['min_price' => '1'], 'HEAD'));
        self::assertSame(' AND 1=1', $this->where());
    }

    /* ---- U2: classic archive main query ---- */

    /** @return iterable<string,array{0:array<string,mixed>,1:array<string,mixed>}> */
    public static function classicOracle(): iterable
    {
        yield 'min_price' => [['min_price' => '987654321'], []];
        yield 'max_price zero still filters in Woo' =>
            [['max_price' => '0'], []];
        yield 'orderby price' => [['orderby' => 'price'], []];
        yield 'orderby price-desc' =>
            [['orderby' => 'price-desc'], []];
        yield 'orderby array form' =>
            [['orderby' => ['price-desc']], []];
        yield 'effective orderby price (default catalog)' =>
            [[], ['orderby' => 'price']];
        yield 'category archive wc_query marker' =>
            [['min_price' => '5'],
             ['post_type' => '', 'wc_query' => 'product_query']];
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $vars
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('classicOracle')]
    public function testClassicMainQueryArms(
        array $get, array $vars
    ): void {
        $_GET = $get;
        $query = new JaamFix4Query(
            array_merge(['post_type' => 'product'], $vars));
        StoreApiPriceGuard::guardClassicPriceOracle($query);
        self::assertStringContainsString(
            'NOT EXISTS', $this->where($query));
        // Scoped to that query object: a secondary query in the
        // same request is untouched.
        self::assertSame(' AND 1=1', $this->where(new JaamFix4Query()));
    }

    /** @return iterable<string,array{0:array<string,mixed>,1:JaamFix4Query,2:list<string>}> */
    public static function classicNonOracle(): iterable
    {
        yield 'plain archive' => [[], new JaamFix4Query(), []];
        yield 'orderby date' =>
            [['orderby' => 'date'], new JaamFix4Query(), []];
        yield 'non-main query' => [['min_price' => '5'],
            new JaamFix4Query(['post_type' => 'product'], false), []];
        yield 'non-product main query' => [['min_price' => '5'],
            new JaamFix4Query(['post_type' => 'post']), []];
        yield 'editor exempt' => [['min_price' => '5'],
            new JaamFix4Query(), ['edit_products']];
    }

    /** @param array<string,mixed> $get @param list<string> $caps */
    #[\PHPUnit\Framework\Attributes\DataProvider('classicNonOracle')]
    public function testClassicDoesNotArm(
        array $get, JaamFix4Query $query, array $caps
    ): void {
        $_GET = $get;
        $GLOBALS['jaam_a_caps'] = $caps;
        StoreApiPriceGuard::guardClassicPriceOracle($query);
        self::assertSame(' AND 1=1', $this->where($query));
    }

    public function testManifestHasClassicHook(): void
    {
        $callbacks = [];
        foreach (StoreApiPriceGuard::hookManifest() as $row) {
            if ('pre_get_posts' === $row['hook']) {
                $callbacks[] = $row['callback'];
                self::assertSame(PHP_INT_MAX, $row['priority']);
            }
        }
        self::assertContains('guardClassicPriceOracle', $callbacks);
        self::assertContains('guardFeedQuery', $callbacks);
    }

    /* ---- Chip fallback labels are distinct ---- */

    public function testFallbackChipsDistinct(): void
    {
        $index = Normalizer::indexTokens('گوشی تست');
        $catalog = [[
            'product_id' => 1, 'brand_key' => null,
            'brand_source' => null, 'price_min' => 1000,
            'can_order' => 1, 'has_image' => 1, 'total_sales' => 0,
            'date_created_gmt' => '2026-01-01 00:00:00',
            'visibility' => 'visible', 'sku_norm' => null,
            'title_norm' => Normalizer::normalize('گوشی تست'),
            'tokens' => ['title' => $index['canonical'],
                'alias' => $index['alias'], 'brand' => []],
            'facets' => [],
        ]];
        $engine = new QueryCollection(
            new QueryInMemoryIndex($catalog));
        $params = new QueryParams([], []);
        $parsed = $params->parseRest(['context' => 'catalog',
            'attr_color' => 'midnight-blue,crimson-red']);
        self::assertTrue($parsed['ok'],
            json_encode($parsed['fields']));
        $result = $engine->catalog($parsed['query']);
        $chips = array_values(array_filter($result['chips'],
            static fn (array $c): bool => 'color' === $c['facet_key']));
        self::assertCount(2, $chips);
        self::assertNotSame($chips[0]['label'], $chips[1]['label']);
        foreach ($chips as $chip) {
            self::assertMatchesRegularExpression(
                '/\p{Arabic}/u', $chip['label']);
            self::assertStringNotContainsString(
                $chip['value'], $chip['label']);
        }
        // Facet option labels match the chip labels per value.
        $facet = null;
        foreach ($result['facets'] as $group) {
            if ('color' === $group['key']) {
                $facet = $group;
            }
        }
        self::assertNotNull($facet);
        $optionLabels = [];
        foreach ($facet['options'] as $option) {
            $optionLabels[$option['value']] = $option['label'];
        }
        foreach ($chips as $chip) {
            self::assertSame($chip['label'],
                $optionLabels[$chip['value']] ?? null);
        }
    }
}
