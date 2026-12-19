<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\HomepageQueryService;
use JaamStoreCore\Options\HomepageSettings;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Options/HomepageSettings.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Catalog/HomepageQueryService.php';

/** JS-P5-T01..T04 (doc 01): dynamic homepage, no hard-coded content. */
final class Phase5HomepageTest extends TestCase
{
    public function testSettingsCapsAndInvalidDroppedWithWarnings(): void
    {
        $slides = [];
        for ($i = 0; $i < 9; $i++) {
            $slides[] = ['title' => "s$i", 'url' => 'https://example.test/' . $i, 'image' => ['id' => $i, 'url' => 'https://example.test/i.png']];
        }
        $slides[1]['url'] = 'javascript:alert(1)';
        $out = HomepageSettings::fromOptions([
            'home_sections' => [['key' => 'brands', 'enabled' => true], ['key' => 'hero', 'enabled' => false], ['key' => 'bogus', 'enabled' => true], ['key' => 'brands', 'enabled' => true]],
            'hero_slides' => $slides,
            'hero_side_banners' => [['title' => 'a'], ['title' => 'b'], ['title' => 'c']],
            'dual_banners' => [['title' => 'only-one']],
            'benefits' => [['title' => 'x', 'icon' => 'nope-icon']],
            'brand_items' => [['name' => 'Apple', 'url' => 'https://example.test/cat/apple']],
        ]);
        self::assertSame(['brands'], array_column($out['sections'], 'key'), 'disabled/unknown/duplicate sections dropped, panel order kept');
        self::assertCount(6, $out['hero_slides']);
        self::assertSame('', $out['hero_slides'][1]['url'], 'non-http(s) link becomes non-clickable, never #');
        self::assertCount(2, $out['side_banners']);
        self::assertSame([], $out['dual_banners'], 'dual banners need exactly 2 or section omitted');
        self::assertSame([], $out['benefits'], 'fewer than 2 benefits omits section');
        self::assertSame([], $out['brand_keys'], 'panel brand without canonical brand_key is not a brand tile (category is never a brand)');
        self::assertNotSame([], $out['warnings']);
    }

    public function testEmptyOptionsYieldNoSectionsContent(): void
    {
        $out = HomepageSettings::fromOptions([]);
        self::assertSame([], $out['hero_slides']);
        self::assertSame([], $out['dual_banners']);
        self::assertCount(8, $out['sections'], 'default order from schema, all enabled');
    }

    private function row(int $id, array $over = []): array
    {
        return $over + ['id' => $id, 'status' => 'publish', 'visibility' => 'visible',
            'password' => '', 'featured' => false, 'on_sale' => false, 'in_stock' => true,
            'date' => 1000 + $id, 'category_ids' => [7]];
    }

    public function testRailManualOrderPreservedInvalidDroppedNoBackfill(): void
    {
        $rows = [$this->row(3), $this->row(1, ['status' => 'draft']), $this->row(2, ['password' => 'x']), $this->row(4, ['visibility' => 'hidden'])];
        $ids = HomepageQueryService::railIds(['mode' => 'manual', 'product_ids' => [3, 1, 99, 2, 4]], $rows);
        self::assertSame([3], $ids);
    }

    public function testRailSourcesAndCap(): void
    {
        $rows = [];
        for ($i = 1; $i <= 20; $i++) {
            $rows[] = $this->row($i, ['featured' => $i % 2 === 0, 'on_sale' => $i % 3 === 0, 'in_stock' => $i !== 20]);
        }
        self::assertCount(10, HomepageQueryService::railIds(['mode' => 'featured'], $rows));
        self::assertSame([18, 15, 12, 9, 6, 3], HomepageQueryService::railIds(['mode' => 'sale'], $rows));
        $newest = HomepageQueryService::railIds(['mode' => 'newest_category', 'category_id' => 7], $rows);
        self::assertCount(12, $newest);
        self::assertSame(19, $newest[0], 'newest in-stock first');
        self::assertSame([], HomepageQueryService::railIds(['mode' => 'newest_category', 'category_id' => 8], $rows));
    }

    public function testBrandTilesOnlyFacetBrandKeyWithVisibleCatalogCount(): void
    {
        $tiles = HomepageQueryService::brandTiles([
            ['key' => 'apple', 'label' => 'اپل', 'source' => 'taxonomy', 'count' => 5],
            ['key' => 'samsung', 'label' => 'سامسونگ', 'source' => 'attribute', 'count' => 0],
            ['key' => 'Bad Key!', 'label' => 'x', 'source' => 'manual', 'count' => 3],
            ['key' => 'xiaomi', 'label' => 'شیائومی', 'source' => 'category', 'count' => 2],
        ], 'https://example.test/shop/');
        self::assertCount(1, $tiles);
        self::assertSame('https://example.test/shop/?brand=apple', $tiles[0]['url']);
    }

    public function testTemplatesExistAndNoHardcodedContent(): void
    {
        $theme = __DIR__ . '/../../wp-content/themes/jaamstore/';
        foreach (['front-page.php', 'template-parts/home/store-hero.php', 'template-parts/home/category-row.php',
                     'template-parts/home/product-rails.php', 'template-parts/home/brand-tiles.php',
                     'template-parts/home/magazine-strip.php', 'template-parts/home/benefits.php',
                     'assets/js/hero-slider.js'] as $f) {
            self::assertFileExists($theme . $f, $f);
            $src = (string) file_get_contents($theme . $f);
            self::assertDoesNotMatchRegularExpression('/href\s*=\s*["\']#["\']/', $src, $f);
            self::assertDoesNotMatchRegularExpression('/\b\d{2,3}(,\d{3})+\s*(تومان|Toman)/u', $src, $f . ' hard-coded price');
        }
        $front = (string) file_get_contents($theme . 'front-page.php');
        self::assertStringContainsString("current_user_can('edit_products')", $front, 'admin hint gated');
        $hero = (string) file_get_contents($theme . 'template-parts/home/store-hero.php');
        self::assertStringContainsString('fetchpriority="high"', $hero);
    }
}
