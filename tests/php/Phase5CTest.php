<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\ArchiveQueryService;
use JaamStoreCore\Catalog\FacetLanding;
use JaamStoreCore\Catalog\Normalizer;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Catalog\QueryInMemoryIndex;
use JaamStoreCore\Catalog\QueryParams;
use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Catalog\RestCatalogEndpoint;
use JaamStoreCore\Catalog\RestDtoProvider;
use JaamStoreCore\Migration\CatalogCanonicalUrl;
use PHPUnit\Framework\TestCase;

/**
 * Phase 5 builder C (doc 03 shop archive/categories/filters):
 * server render and AJAX share the phase-3 catalog engine, so
 * parity is asserted id/order/total/chips/facets across the four
 * governing states; canonical/robots matrix; facet-landing 301;
 * all-categories family assembly.
 */

foreach ([
    'NormalizeAliases', 'Normalizer', 'SearchScoring', 'QueryParams',
    'QueryIndexReader', 'QueryInMemoryIndex', 'QueryCollection',
    'RateLimitStore', 'RateLimitInMemoryStore', 'RateLimit',
    'RestDtoProvider', 'RestCatalogEndpoint', 'ArchiveQueryService',
    'FacetLanding',
] as $class) {
    require_once dirname(__DIR__, 2)
        . '/wp-content/plugins/jaamstore-core/src/Catalog/' . $class . '.php';
}
require_once dirname(__DIR__, 2)
    . '/wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php';

final class Phase5CTest extends TestCase
{
    private static function product(int $id, string $title, string $brand,
        string $label, array $opts = []): array
    {
        $index = Normalizer::indexTokens($title);
        $facets = $opts['facets'] ?? [];
        $facets[] = ['key' => 'brand', 'value' => $brand,
                     'label' => $label, 'numeric' => null];
        if (array_key_exists('price_min', $opts) && null === $opts['price_min']) {
            $facets[] = ['key' => 'inquiry', 'value' => '1',
                         'label' => 'استعلام قیمت', 'numeric' => null];
        }
        return [
            'product_id' => $id, 'brand_key' => $brand,
            'price_min' => $opts['price_min'] ?? 1000,
            'can_order' => 1, 'has_image' => 1,
            'total_sales' => $opts['total_sales'] ?? 0,
            'date_created_gmt' => '2026-01-01 00:00:00',
            'visibility' => $opts['visibility'] ?? 'visible',
            'sku_norm' => null,
            'title_norm' => Normalizer::normalize($title),
            'tokens' => ['title' => $index['canonical'],
                         'alias' => $index['alias'], 'brand' => [$brand]],
            'facets' => $facets,
        ];
    }

    private static function catalog(): array
    {
        $storage = static fn (int $mb): array => [
            'key' => 'storage', 'value' => (string) $mb,
            'label' => QueryCollection::capacityLabel($mb), 'numeric' => $mb];
        $cat = static fn (int $id, string $label): array => [
            'key' => 'category', 'value' => (string) $id,
            'label' => $label, 'numeric' => null];
        $sim = static fn (string $v): array => [
            'key' => 'attr:sim', 'value' => $v,
            'label' => 'dual' === $v ? 'دو سیم' : 'تک سیم',
            'numeric' => null];
        return [
            self::product(1, 'گوشی آیفون ۱۷', 'apple', 'اپل', [
                'price_min' => 90000000, 'total_sales' => 50,
                'facets' => [$storage(262144), $cat(10, 'موبایل'), $sim('dual')]]),
            self::product(2, 'گوشی گلکسی سامسونگ', 'samsung', 'سامسونگ', [
                'price_min' => 60000000, 'total_sales' => 40,
                'facets' => [$storage(262144), $cat(10, 'موبایل'), $sim('dual')]]),
            self::product(3, 'گوشی پوکو شیائومی', 'xiaomi', 'شیائومی', [
                'price_min' => null, 'total_sales' => 30,
                'facets' => [$storage(131072), $cat(10, 'موبایل'), $sim('single')]]),
            // catalog-only: in archive, never in header search.
            self::product(4, 'گوشی آنر مجیک', 'honor', 'آنر', [
                'visibility' => 'catalog', 'total_sales' => 20,
                'facets' => [$cat(10, 'موبایل')]]),
            // search-only: never in archive counts/results.
            self::product(5, 'گوشی هواوی نوا', 'huawei', 'هواوی', [
                'visibility' => 'search', 'total_sales' => 99,
                'facets' => [$cat(10, 'موبایل')]]),
            self::product(6, 'لپ‌تاپ مک بوک اپل', 'apple', 'اپل', [
                'price_min' => 80000000, 'total_sales' => 10,
                'facets' => [$storage(524288), $cat(20, 'لپ‌تاپ')]]),
        ];
    }

    private static function dtoProvider(): RestDtoProvider
    {
        return new class implements RestDtoProvider {
            public function summaries(array $ids): array
            {
                return $this->cards($ids);
            }
            public function cards(array $ids): array
            {
                $out = [];
                foreach ($ids as $id) {
                    $out[$id] = ['id' => $id, 'title' => 'p' . $id,
                        'price' => ['price_toman' => 1000,
                            'regular_price_toman' => null,
                            'on_sale' => false, 'is_inquiry' => false]];
                }
                return $out;
            }
            public function categorySuggestions(array $matched): array
            {
                return [];
            }
            public function brandSuggestions(array $matched): array
            {
                return [];
            }
        };
    }

    private static function params(): QueryParams
    {
        return new QueryParams(['sim' => ['dual', 'single']],
            ['mobile' => 10, 'laptop' => 20]);
    }

    private static function service(): ArchiveQueryService
    {
        return new ArchiveQueryService(self::params(),
            new QueryCollection(new QueryInMemoryIndex(self::catalog()),
                null, ['sim' => 'سیم‌کارت']),
            self::dtoProvider());
    }

    private static function rest(array $params): array
    {
        $endpoint = new RestCatalogEndpoint(self::params(),
            new QueryCollection(new QueryInMemoryIndex(self::catalog()),
                null, ['sim' => 'سیم‌کارت']),
            self::dtoProvider(),
            new RateLimit(new RateLimitInMemoryStore()));
        $result = $endpoint->handle(
            ['context' => 'catalog'] + $params,
            ['REMOTE_ADDR' => '127.0.0.1'], null);
        self::assertSame(200, $result['status'],
            json_encode($result['body'], JSON_UNESCAPED_UNICODE));
        return $result['body']['data'];
    }

    /** Parity: ids/order/total/chips/facets server == AJAX. */
    private function assertParity(array $pageParams, array $restParams,
        ?string $categorySlug = null): array
    {
        $server = self::service()->archive($pageParams, $categorySlug);
        $ajax = self::rest($restParams);
        self::assertSame(array_column($ajax['items'], 'id'),
            array_column($server['items'], 'id'));
        self::assertSame($ajax['meta']['total'], $server['meta']['total']);
        self::assertSame($ajax['chips'], $server['chips']);
        self::assertSame($ajax['facets'], $server['facets']);
        return $server;
    }

    public function testParityNoQueryIncludesCatalogOnlyExcludesSearchOnly(): void
    {
        $server = $this->assertParity([], []);
        $ids = array_column($server['items'], 'id');
        self::assertContains(4, $ids);      // catalog-only present
        self::assertNotContains(5, $ids);   // search-only absent
        self::assertSame(5, $server['meta']['total']);
    }

    public function testParitySearchPlusFilter(): void
    {
        $this->assertParity(
            ['s' => 'گوشی', 'brand' => 'apple,samsung'],
            ['q' => 'گوشی', 'brand' => 'apple,samsung']);
    }

    public function testParityCategoryArchive(): void
    {
        $server = $this->assertParity([], ['category' => 'mobile'], 'mobile');
        self::assertSame(4, $server['meta']['total']);
    }

    public function testParityInquiryAndExtraAttr(): void
    {
        $server = $this->assertParity(['inquiry' => '1'], ['inquiry' => '1']);
        self::assertSame([3], array_column($server['items'], 'id'));
        self::assertContains('فقط استعلامی',
            array_column($server['chips'], 'label'));
        $this->assertParity(['attr_sim' => 'dual'], ['attr_sim' => 'dual']);
    }

    public function testPageUrlLenientDropsUnknownAndBadValues(): void
    {
        $server = self::service()->archive([
            'attr_unregistered' => 'x', 'per_page' => '999',
            'view' => 'bogus', 'min_price' => '-5', 'utm_source' => 'ig',
            'orderby' => 'price-asc',
        ]);
        self::assertSame(24, $server['meta']['per_page']);
        self::assertSame('grid', $server['view']);
        self::assertSame(5, $server['meta']['total']);
    }

    public function testRobotsMatrixPresentationOnlyIsIndex(): void
    {
        foreach ([[], ['orderby' => 'price'], ['view' => 'list'],
                  ['per_page' => '60'],
                  ['orderby' => 'date', 'view' => 'list', 'per_page' => '60']]
                 as $params) {
            self::assertSame(['index' => true, 'follow' => true],
                CatalogCanonicalUrl::robots($params), json_encode($params));
        }
        foreach ([['brand' => 'apple'], ['s' => 'ایفون'],
                  ['inquiry' => '1'], ['attr_sim' => 'dual'],
                  ['brand' => 'apple', 'orderby' => 'price']] as $params) {
            self::assertFalse(
                CatalogCanonicalUrl::robots($params, ['sim'])['index'],
                json_encode($params));
        }
        // Canonical: presentation drops to base; filter keeps itself.
        self::assertSame('/shop/', CatalogCanonicalUrl::canonicalTag(
            '/shop/', ['orderby' => 'price', 'view' => 'list']));
        self::assertSame('/shop/page/2/?brand=apple',
            CatalogCanonicalUrl::canonicalTag('/shop/',
                ['brand' => 'apple', 'orderby' => 'price'], 2));
        self::assertSame('/shop/', CatalogCanonicalUrl::canonicalTag(
            '/shop/', ['s' => 'ایفون']));
    }

    public function testFacetLanding301ExactMatchOnly(): void
    {
        $records = [[
            'slug' => 'apple-256', 'base_path' => '/shop/',
            'is_active' => 1,
            'facet_definition' => '{"brand":["apple"],"attr_storage":["262144"]}',
        ], [
            'slug' => 'mobile-dual', 'base_path' => '/product-category/mobile/',
            'is_active' => 1,
            'facet_definition' => ['attr_sim' => ['dual']],
        ]];
        // Exact combo + exact base + page 1 -> 301 (presentation ignored).
        self::assertSame('/shop/landing/apple-256/',
            FacetLanding::redirectTarget(
                ['attr_storage' => '262144', 'brand' => 'apple',
                 'orderby' => 'price', 'utm_source' => 'x'],
                '/shop/', 1, $records, ['sim'])['url']);
        // Same combo, other base -> no 301.
        self::assertNull(FacetLanding::redirectTarget(
            ['brand' => 'apple', 'attr_storage' => '262144'],
            '/product-category/mobile/', 1, $records, ['sim']));
        // Near miss (extra facet) -> no 301.
        self::assertNull(FacetLanding::redirectTarget(
            ['brand' => 'apple', 'attr_storage' => '262144',
             'in_stock' => '1'],
            '/shop/', 1, $records, ['sim']));
        // Paginated combo -> no 301.
        self::assertNull(FacetLanding::redirectTarget(
            ['brand' => 'apple', 'attr_storage' => '262144'],
            '/shop/', 2, $records, ['sim']));
        // Brand-only never facet-301s; category-base landing works.
        self::assertNull(FacetLanding::redirectTarget(
            ['brand' => 'apple'], '/shop/', 1, $records, ['sim']));
        self::assertSame('/shop/landing/mobile-dual/',
            FacetLanding::redirectTarget(['attr_sim' => 'dual'],
                '/product-category/mobile', 1, $records, ['sim'])['url']);
        self::assertSame('mobile',
            FacetLanding::baseCategorySlug('/product-category/mobile/'));
        self::assertNull(FacetLanding::baseCategorySlug('/shop/'));
    }

    public function testFacetLandingHashSeparatesBasePaths(): void
    {
        $definition = ['brand' => ['apple'], 'attr_storage' => ['262144']];
        self::assertNotSame(
            FacetLanding::hash($definition, '/shop/'),
            FacetLanding::hash($definition, '/product-category/mobile/'));
        self::assertSame(
            '{"brand":["apple"],"attr_storage":["262144"]}',
            FacetLanding::canonicalJson(
                ['attr_storage' => ['262144'], 'brand' => ['apple']]));
    }

    public function testFacetLandingSeo(): void
    {
        $record = ['slug' => 'apple-256', 'base_path' => '/shop/',
            'is_active' => 1,
            'facet_definition' => ['brand' => ['apple'],
                'attr_storage' => ['262144']]];
        $seo = FacetLanding::landingSeo($record, ['orderby' => 'price']);
        self::assertTrue($seo['index']);
        self::assertSame('/shop/landing/apple-256/', $seo['canonical']);
        $seo = FacetLanding::landingSeo($record, [], 2);
        self::assertTrue($seo['index']);
        self::assertSame('/shop/landing/apple-256/page/2/', $seo['canonical']);
        $seo = FacetLanding::landingSeo($record, ['in_stock' => '1']);
        self::assertFalse($seo['index']);
        self::assertStringContainsString('in_stock=1', $seo['canonical']);
    }

    public function testCategoryFamiliesAssembly(): void
    {
        $terms = [
            ['id' => 10, 'slug' => 'mobile', 'name' => 'موبایل', 'parent' => 0,
             'url' => '/product-category/mobile/', 'image' => null],
            ['id' => 11, 'slug' => 'iphone', 'name' => 'آیفون', 'parent' => 10,
             'url' => '/product-category/mobile/iphone/', 'image' => null],
            ['id' => 12, 'slug' => 'empty-sub', 'name' => 'خالی', 'parent' => 10,
             'url' => '/x/', 'image' => null],
            ['id' => 99, 'slug' => 'uncategorized', 'name' => 'دسته‌بندی نشده',
             'parent' => 0, 'url' => '/u/', 'image' => null],
            ['id' => 30, 'slug' => 'empty-parent', 'name' => 'والد خالی',
             'parent' => 0, 'url' => '/e/', 'image' => null],
        ];
        $families = ArchiveQueryService::categoryFamilies(
            $terms, [10 => 4, 11 => 1, 12 => 0], 99);
        self::assertCount(1, $families);
        self::assertSame(4, $families[0]['count']);
        self::assertSame([1, 0],
            array_column($families[0]['children'], 'count'));
    }
}
