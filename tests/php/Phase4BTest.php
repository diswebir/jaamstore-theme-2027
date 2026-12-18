<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\MegaMenuResolver;
use JaamStoreCore\Support\MegaMenuCache;
use PHPUnit\Framework\TestCase;

/** Phase 4 builder B: desktop megamenu (plan 04/02, DTO 00/04 §4). */
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/MegaMenuResolver.php',
    '/wp-content/plugins/jaamstore-core/src/Support/MegaMenuCache.php',
] as $file) {
    require_once dirname(__DIR__, 2) . $file;
}

final class Phase4BTest extends TestCase
{
    /** Real-shaped source: categories/brands/articles/live urls. */
    private static function source(array $over = []): array
    {
        return array_merge([
            'home_url' => 'https://shop.test',
            'shop_url' => 'https://shop.test/shop/',
            'icons' => ['smartphone', 'laptop', 'menu', 'chevron-left', 'x', 'headset'],
            'extra_attr_slugs' => ['screen'],
            'categories' => [
                ['id' => 1, 'parent' => 0, 'name' => 'موبایل', 'slug' => 'mobile', 'url' => 'https://shop.test/product-category/mobile/', 'term_order' => 1, 'count' => 5],
                ['id' => 2, 'parent' => 1, 'name' => 'اپل', 'slug' => 'apple-cat', 'url' => 'https://shop.test/product-category/mobile/apple-cat/', 'term_order' => 2, 'count' => 3],
                ['id' => 3, 'parent' => 1, 'name' => 'سامسونگ', 'slug' => 'samsung-cat', 'url' => 'https://shop.test/product-category/mobile/samsung-cat/', 'term_order' => 1, 'count' => 0],
                ['id' => 4, 'parent' => 2, 'name' => 'آیفون ۱۷', 'slug' => 'iphone-17', 'url' => 'https://shop.test/product-category/mobile/apple-cat/iphone-17/', 'term_order' => 1, 'count' => 3],
                ['id' => 5, 'parent' => 3, 'name' => 'گلکسی', 'slug' => 'galaxy', 'url' => 'https://shop.test/product-category/mobile/samsung-cat/galaxy/', 'term_order' => 1, 'count' => 0],
            ],
            'brands' => [['key' => 'apple', 'label' => 'اپل'], ['key' => 'samsung', 'label' => 'سامسونگ']],
            'articles' => [
                ['id' => 10, 'title' => 'مقاله تازه', 'url' => 'https://shop.test/mag/new/', 'status' => 'publish', 'category_ids' => [7], 'date' => '2026-12-01'],
                ['id' => 11, 'title' => 'پیش‌نویس', 'url' => 'https://shop.test/mag/draft/', 'status' => 'draft', 'category_ids' => [7], 'date' => '2026-12-10'],
                ['id' => 12, 'title' => 'مقاله قدیمی', 'url' => 'https://shop.test/mag/old/', 'status' => 'publish', 'category_ids' => [7], 'date' => '2026-11-01'],
            ],
            'live_urls' => ['https://shop.test/', 'https://shop.test/shop/', 'https://shop.test/price-list/', 'https://shop.test/mag/new/'],
            'images' => [99 => ['src' => 'https://shop.test/img/promo.jpg', 'srcset' => '', 'alt' => 'پرومو']],
            'presets' => ['promo-phones' => 'https://shop.test/img/preset.jpg'],
        ], $over);
    }

    public function testAutoGroupFromRealCategoriesOrderedWithEmptyBadge(): void
    {
        $r = new MegaMenuResolver([
            ['title' => 'گوشی', 'icon' => 'smartphone', 'mode' => 'auto', 'category_id' => 1,
             'promo_label' => 'ویژه', 'promo_title' => 'آیفون', 'promo_subtitle' => 'زیرعنوان',
             'promo_image' => ['id' => 99, 'alt' => ''], 'promo_url' => '/shop/?brand=apple'],
        ], self::source());
        $dto = $r->resolve();
        self::assertSame(['sections'], array_keys($dto));
        $s = $dto['sections'][0];
        self::assertSame(['key', 'label', 'url', 'icon', 'columns', 'featured'], array_keys($s));
        self::assertSame('smartphone', $s['icon']);
        // term_order: samsung(1) before apple(2)
        self::assertSame(['سامسونگ', 'اپل'], array_column($s['columns'], 'title'));
        self::assertSame('بدون محصول', $s['columns'][0]['links'][0]['badge']);
        self::assertNull($s['columns'][1]['links'][0]['badge']);
        self::assertSame('زیرعنوان', $s['featured']['subtitle']);
        self::assertSame('https://shop.test/shop/?brand=apple', $s['featured']['url']);
        self::assertSame('https://shop.test/img/promo.jpg', $s['featured']['image']['src']);
    }

    public function testAutoReflectsAddedAndRemovedSubcategory(): void
    {
        $cfg = [['title' => 'گوشی', 'mode' => 'auto', 'category_id' => 1]];
        $src = self::source();
        $src['categories'][] = ['id' => 6, 'parent' => 1, 'name' => 'شیائومی', 'slug' => 'xiaomi', 'url' => 'https://shop.test/product-category/mobile/xiaomi/', 'term_order' => 3, 'count' => 2];
        $titles = array_column((new MegaMenuResolver($cfg, $src))->resolve()['sections'][0]['columns'], 'title');
        self::assertContains('شیائومی', $titles);
        $src['categories'] = array_values(array_filter($src['categories'], static fn ($c) => 6 !== $c['id'] && 2 !== $c['id']));
        $dto = (new MegaMenuResolver($cfg, $src))->resolve();
        self::assertNotContains('اپل', array_column($dto['sections'][0]['columns'], 'title'));
    }

    public function testManualCanonicalFilterBrandAndDeadUnsafeDropped(): void
    {
        $r = new MegaMenuResolver([['title' => 'دستی', 'icon' => 'nope-icon', 'mode' => 'manual', 'columns' => [
            ['title' => 'بر اساس قیمت', 'links' => [
                ['label' => 'اپل ۲۵۶', 'url' => '/shop/?view=grid&in_stock=1&attr_storage=262144&brand=apple&utm=x'],
                ['label' => 'برند ناموجود', 'url' => '/shop/?brand=ghost'],
                ['label' => 'خطرناک', 'url' => 'javascript:alert(1)'],
                ['label' => 'مرده', 'url' => '/deleted-page/'],
                ['label' => 'برند تایپی', 'brand_key' => 'samsung'],
                ['label' => 'دسته تایپی', 'category_id' => 2],
                ['label' => 'دسته مرده', 'category_id' => 999],
                ['label' => 'خارجی', 'url' => 'https://example.com/x'],
                ['label' => 'http ناامن', 'url' => 'http://example.com/x'],
            ]],
        ]]], self::source());
        $s = $r->resolve()['sections'][0];
        self::assertNull($s['icon']); // unknown icon => null, never broken/guessed
        $links = $s['columns'][0]['links'];
        self::assertSame('https://shop.test/shop/?brand=apple&attr_storage=262144&in_stock=1', $links[0]['url']);
        self::assertSame(['اپل ۲۵۶', 'برند تایپی', 'دسته تایپی', 'خارجی'], array_column($links, 'label'));
        self::assertSame('https://shop.test/shop/?brand=samsung', $links[1]['url']);
    }

    public function testOverCapGroupWhollyRejectedWithWarningOthersSurvive(): void
    {
        $long = str_repeat('گ', 29); // group title cap 28 graphemes (schema)
        $r = new MegaMenuResolver([
            ['title' => $long, 'mode' => 'auto', 'category_id' => 1],
            ['title' => 'سالم', 'mode' => 'auto', 'category_id' => 1],
        ], self::source());
        $dto = $r->resolve();
        self::assertCount(1, $dto['sections']);
        self::assertSame('سالم', $dto['sections'][0]['label']);
        self::assertNotEmpty($r->warnings());
        self::assertSame(29, $r->warnings()[0]['length']);
    }

    public function testEmptyAndDeadGroupsNotRenderedMagazinePublishedOnly(): void
    {
        $r = new MegaMenuResolver([
            ['title' => 'خالی', 'mode' => 'auto', 'category_id' => 999],
            ['title' => 'مجله', 'mode' => 'manual', 'article_category_ids' => [7], 'columns' => []],
        ], self::source());
        $dto = $r->resolve();
        self::assertCount(1, $dto['sections']);
        $labels = array_column($dto['sections'][0]['columns'][0]['links'], 'label');
        self::assertSame(['مقاله تازه', 'مقاله قدیمی'], $labels); // draft never, newest first
    }

    public function testCacheHitInvalidationAndNoUserData(): void
    {
        $store = new class {
            public array $data = [];
            public function get(string $k): mixed { return $this->data[$k] ?? null; }
            public function set(string $k, mixed $v, int $ttl): bool { $this->data[$k] = $v; return true; }
            public function add(string $k, mixed $v, int $ttl): bool { if (isset($this->data[$k])) return false; $this->data[$k] = $v; return true; }
            public function delete(string $k): bool { unset($this->data[$k]); return true; }
        };
        $builds = 0;
        $cache = new MegaMenuCache($store, static function () use (&$builds) {
            $builds++;
            return ['sections' => [['key' => 'a', 'label' => 'الف', 'url' => 'https://shop.test/', 'icon' => null, 'columns' => [], 'featured' => null]]];
        }, static fn (): string => 'cfg1', 2);
        $a = $cache->dto();
        $b = $cache->dto();
        self::assertSame($a, $b);
        self::assertSame(1, $builds); // warm: no rebuild
        self::assertStringStartsWith('jaam_megamenu_dto_v2_', $cache->key());
        $cache->invalidate('product_cat');
        $cache->dto();
        self::assertSame(2, $builds);
        self::assertStringNotContainsString('cart', json_encode($a));
    }

    public function testTemplateRendersDtoOnlyEscapedWithAria(): void
    {
        $dto = ['sections' => [[
            'key' => 'mobile', 'label' => 'گوشی <script>', 'url' => 'https://shop.test/cat/', 'icon' => 'smartphone',
            'columns' => [['title' => 'اپل', 'url' => 'https://shop.test/cat/apple/', 'links' => [
                ['label' => 'آیفون', 'url' => 'https://shop.test/shop/?brand=apple', 'badge' => 'بدون محصول'],
            ]]],
            'featured' => ['image' => ['src' => 'https://shop.test/i.jpg', 'srcset' => '', 'alt' => 'پ', 'is_fallback' => false],
                'label' => 'ویژه', 'title' => 'عنوان', 'subtitle' => null, 'url' => 'https://shop.test/shop/'],
        ]]];
        $args = ['megamenu' => $dto, 'nav_links' => [['label' => 'فروشگاه', 'url' => 'https://shop.test/shop/']],
            'consult' => ['label' => 'مشاوره خرید', 'phone' => '09120000000'],
            'all_categories_url' => 'https://shop.test/shop/'];
        ob_start();
        include dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/template-parts/navigation/desktop-megamenu.php';
        $html = (string) ob_get_clean();
        self::assertStringContainsString('aria-haspopup="true"', $html);
        self::assertStringContainsString('aria-controls="mega-menu"', $html);
        self::assertStringContainsString('id="mega-menu"', $html);
        self::assertStringContainsString('hidden', $html);
        self::assertStringContainsString('<small>بدون محصول</small>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('09120000000', $html);
    }
}
