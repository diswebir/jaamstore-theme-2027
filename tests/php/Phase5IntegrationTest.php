<?php
declare(strict_types=1);

/** Phase 5 integration (E): A/B/C/D seams wired, no second card. */

use JaamStore\Setup\Enqueue;
use JaamStoreCore\Catalog\HomepageQueryService;
use JaamStoreCore\Options\OptionsSchema;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Catalog/BrandAliases.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Catalog/HomepageQueryService.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Setup/Enqueue.php';

final class Phase5IntegrationTest extends TestCase
{
    private function src(string $rel): string
    {
        return (string) file_get_contents(__DIR__ . '/../../' . $rel);
    }

    public function testBrandItemsSchemaCarriesCanonicalBrandKey(): void
    {
        $fields = OptionsSchema::fields();
        self::assertArrayHasKey(
            'brand_key', $fields['brand_items']['item'],
            'panel brand row must carry canonical brand_key (05/01)');
    }

    public function testBrandFacetDtosAggregateIndexRows(): void
    {
        $dtos = HomepageQueryService::brandFacetDtos([
            ['brand_key' => 'apple', 'brand_source' => 'taxonomy', 'cnt' => 3],
            ['brand_key' => 'apple', 'brand_source' => 'title', 'cnt' => 1],
            ['brand_key' => 'samsung', 'brand_source' => 'attribute', 'cnt' => 2],
            ['brand_key' => 'unknownbrand', 'brand_source' => 'manual', 'cnt' => 9],
            ['brand_key' => 'xiaomi', 'brand_source' => 'ambiguous', 'cnt' => 4],
            ['brand_key' => '', 'brand_source' => 'manual', 'cnt' => 4],
        ]);
        // Unknown-label and ambiguous-source brands never become a
        // tile with an invented label; counts sum per key, dominant
        // source wins.
        self::assertSame([
            ['key' => 'apple', 'label' => 'اپل', 'source' => 'taxonomy', 'count' => 4],
            ['key' => 'samsung', 'label' => 'سامسونگ', 'source' => 'attribute', 'count' => 2],
        ], $dtos);
    }

    public function testCoreRegistersCardAndBrandFilters(): void
    {
        $wiring = $this->src(
            'wp-content/plugins/jaamstore-core/src/Catalog/CatalogWiring.php');
        foreach (['jaamstore_homepage_cards', 'jaamstore_product_cards',
                  'jaamstore_homepage_brands'] as $filter) {
            self::assertStringContainsString(
                "add_filter('$filter'", $wiring, $filter);
        }
    }

    public function testOneCardEverywhereNoFallbackCard(): void
    {
        $rails = $this->src(
            'wp-content/themes/jaamstore/template-parts/home/product-rails.php');
        self::assertStringContainsString(
            'template-parts/catalog/product-rail', $rails);
        self::assertStringNotContainsString('template-parts/product/card', $rails);
        $related = $this->src(
            'wp-content/themes/jaamstore/template-parts/product/related.php');
        self::assertStringContainsString(
            'template-parts/catalog/product-card', $related);
        self::assertStringNotContainsString('single-product__card', $related);
        $archive = $this->src(
            'wp-content/themes/jaamstore/woocommerce/archive-product.php');
        self::assertStringContainsString(
            'template-parts/catalog/product-card', $archive);
        // Templates never enqueue route assets themselves: Enqueue
        // owns the budget pool (CSS+JS) for every route.
        foreach (['wp-content/themes/jaamstore/woocommerce/archive-product.php',
                  'wp-content/themes/jaamstore/woocommerce/single-product.php',
                  'wp-content/themes/jaamstore/page-templates/template-daily-price.php',
                  'wp-content/themes/jaamstore/front-page.php'] as $tpl) {
            $code = $this->src($tpl);
            self::assertStringNotContainsString('wp_enqueue_script', $code, $tpl);
            self::assertStringNotContainsString('wp_enqueue_style', $code, $tpl);
            self::assertStringNotContainsString('<script type="module" src=', $code, $tpl);
        }
    }

    public function testRouteScriptsAndCssModules(): void
    {
        self::assertSame(
            ['assets/js/main.js', 'assets/js/hero-slider.js',
             'assets/js/product-card.js', 'assets/js/sliders.js'],
            Enqueue::routeScripts('home', 'home'));
        self::assertContains('assets/js/archive-filters.js',
            Enqueue::routeScripts('shop', 'archive'));
        self::assertContains('assets/js/product-card.js',
            Enqueue::routeScripts('shop', 'archive'));
        self::assertNotContains('assets/js/sliders.js',
            Enqueue::routeScripts('shop', 'archive'),
            'shop JS cap: no rail slider on archive');
        foreach (['variation-picker', 'gallery', 'sticky-buy', 'reviews',
                  'product-card'] as $js) {
            self::assertContains("assets/js/$js.js",
                Enqueue::routeScripts('shop', 'single'), $js);
        }
        self::assertContains('assets/js/daily-price.js',
            Enqueue::routeScripts('shop', 'daily'));
        // Phase 6 entries: compare board (picker is lazy on
        // add intent, fix round 1 item 1), orders
        // (cart/checkout/wishlist/tracing share the context).
        self::assertSame(['assets/js/main.js', 'assets/js/compare.js'],
            Enqueue::routeScripts('compare', 'compare'));
        self::assertSame(['assets/js/main.js', 'assets/js/orders.js'],
            Enqueue::routeScripts('orders', 'orders'));
        self::assertSame(['assets/js/main.js'],
            Enqueue::routeScripts('shop', 'categories'));
        self::assertContains('product-card',
            Enqueue::cssModulesForRoute('home', true));
        self::assertContains('product-card',
            Enqueue::cssModulesForRoute('shop', true));
        self::assertSame(['assets/css/single-product.css'],
            Enqueue::routeStyles('shop', 'single'));
        self::assertSame(['assets/css/daily-price.css'],
            Enqueue::routeStyles('shop', 'daily'));
        self::assertSame([], Enqueue::routeStyles('shop', 'archive'));
    }

    public function testDailyPriceIsSystemPage(): void
    {
        $tools = $this->src(
            'wp-content/plugins/jaamstore-core/src/Support/SystemTools.php');
        self::assertStringContainsString("'daily-price'", $tools);
        self::assertStringContainsString(
            'page-templates/template-daily-price.php', $tools);
    }
}
