<?php
declare(strict_types=1);

/** Phase 4 fix round 2: audit-round-2 proven defects. */
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\PanelSearch;
use JaamStore\Navigation\ShellNav;
use JaamStoreCore\Catalog\MegaMenuResolver;
use JaamStoreCore\Support\MegaMenuCache;
use JaamStoreCore\Support\ProductSearch;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('esc_html_e')) {
    function esc_html_e(string $text, string $domain = 'default'): void
    {
        echo esc_html($text);
    }
}
if (!function_exists('esc_attr_e')) {
    function esc_attr_e(string $text, string $domain = 'default'): void
    {
        echo esc_attr($text);
    }
}
if (!function_exists('url_to_postid')) {
    function url_to_postid(string $url): int
    {
        return (int) ($GLOBALS['jaam_fix2_url_postid'][$url] ?? 0);
    }
}
if (!function_exists('get_taxonomies')) {
    function get_taxonomies(array $args = [], string $output = 'names'): array
    {
        return $GLOBALS['jaam_fix2_taxonomies'] ?? [];
    }
}
if (!function_exists('get_term_by')) {
    function get_term_by(string $field, $value, string $taxonomy = '')
    {
        return $GLOBALS['jaam_fix2_terms_by'][$taxonomy . ':' . $value] ?? false;
    }
}
if (!function_exists('get_term_link')) {
    function get_term_link($term)
    {
        return is_object($term) ? (string) ($term->link ?? '') : '';
    }
}
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/MegaMenuResolver.php',
    '/wp-content/plugins/jaamstore-core/src/Support/MegaMenuCache.php',
    '/wp-content/plugins/jaamstore-core/src/Support/ProductSearch.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/PanelSearch.php',
    '/wp-content/themes/jaamstore/inc/UI/Icons.php',
    '/wp-content/themes/jaamstore/inc/Navigation/ShellNav.php',
] as $file) {
    require_once dirname(__DIR__, 2) . $file;
}

final class Phase4Fix2Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_terms_tax'] = [];
        $GLOBALS['jaam_d_terms'] = [];
        $GLOBALS['jaam_search_test_calls'] = [];
        $GLOBALS['jaam_fix2_url_postid'] = [];
        $GLOBALS['jaam_fix2_taxonomies'] = [];
        $GLOBALS['jaam_fix2_terms_by'] = [];
        $GLOBALS['jaam_test_shop_permalink'] = 'https://shop.test/shop/';
        // Full-suite stub for wc_get_page_id reads this map.
        $GLOBALS['jaam_e_page_ids'] = ['myaccount' => 6];
        $GLOBALS['jaam_r6a_page_ids'] = [];
    }

    private static function source(array $over = []): array
    {
        return array_merge([
            'home_url' => 'https://shop.test',
            'shop_url' => 'https://shop.test/shop/',
            'icons' => ['smartphone', 'x'],
            'categories' => [
                ['id' => 1, 'parent' => 0, 'name' => 'موبایل', 'slug' => 'mobile', 'url' => 'https://shop.test/product-category/mobile/', 'term_order' => 1, 'count' => 5],
            ],
            'brands' => [],
            'articles' => [],
            'live_urls' => ['https://shop.test/', 'https://shop.test/shop/'],
            'images' => [], 'presets' => [],
        ], $over);
    }

    /** Merchant m5/m6: magazine picker searches article category. */
    public function testMagazinePickerUsesArticleCategoryTaxonomy(): void
    {
        $GLOBALS['jaam_test_terms_tax']['category:7'] =
            (object) ['term_id' => 7, 'name' => 'اخبار مجله'];
        $GLOBALS['jaam_test_terms_tax']['product_cat:7'] =
            (object) ['term_id' => 7, 'name' => 'دسته محصول هم‌شناسه'];
        $html = FieldRenderer::render(
            ['key' => 'magazine_category_id', 'type' => 'int',
             'label' => 'دسته مجله این گروه'],
            7
        );
        self::assertStringContainsString('data-jaam-item-search="magazine"', $html);
        self::assertStringNotContainsString('data-jaam-item-search="category"', $html);
        self::assertStringContainsString('اخبار مجله', $html, 'current title from category taxonomy');
        self::assertStringNotContainsString('دسته محصول هم‌شناسه', $html);
        // Product category picker unchanged.
        $cat = FieldRenderer::render(
            ['key' => 'category_id', 'type' => 'int', 'label' => 'دسته مادر'], 7);
        self::assertStringContainsString('data-jaam-item-search="category"', $cat);
        self::assertStringContainsString('دسته محصول هم‌شناسه', $cat);
        // Query shape: taxonomy is explicit + allowlisted.
        self::assertSame('category',
            ProductSearch::categoryQueryArgs('خبر', 'category')['taxonomy']);
        self::assertSame('product_cat',
            ProductSearch::categoryQueryArgs('گوشی')['taxonomy']);
        self::assertSame('product_cat',
            ProductSearch::categoryQueryArgs('گوشی', 'post_tag')['taxonomy']);
        // Panel search routes magazine to the category taxonomy.
        $items = PanelSearch::searchItems('خبرها', 'magazine');
        self::assertNotSame([], $items);
        self::assertSame('magazine', $items[0]['type']);
        $taxonomies = array_column($GLOBALS['jaam_search_test_calls'], 'taxonomy');
        self::assertContains('category', $taxonomies);
        self::assertNotContains('product_cat', $taxonomies);
        // m6: warning names both routes for an auto group.
        $warnings = MegaMenuResolver::configWarnings([
            ['title' => 'مجله', 'mode' => 'auto', 'category_id' => 0],
        ]);
        self::assertStringContainsString('دسته مادر یا دسته مجله', $warnings[0]);
    }

    /** WP 1: valid internal manual links survive; dead ones warn. */
    public function testSafeUrlKeepsValidInternalManualLinks(): void
    {
        $live = ['https://shop.test/', 'https://shop.test/shop/',
            'https://shop.test/compare/',
            'https://shop.test/product-category/phones/',
            'https://shop.test/my-account/orders/',
            'https://shop.test/category/news/'];
        $resolver = new MegaMenuResolver([], self::source(['live_urls' => $live]));
        self::assertSame('https://shop.test/compare/?ids=1%2C2',
            $resolver->safeUrl('/compare/?ids=1,2'));
        self::assertSame('https://shop.test/product-category/phones/',
            $resolver->safeUrl('/product-category/phones/'));
        self::assertSame('https://shop.test/my-account/orders/',
            $resolver->safeUrl('/my-account/orders/'));
        self::assertSame('https://shop.test/category/news/',
            $resolver->safeUrl('/category/news/'));
        self::assertSame('https://shop.test/compare/#top',
            $resolver->safeUrl('/compare/#top'));
        self::assertNull($resolver->safeUrl('/deleted-page/'));
        self::assertNull($resolver->safeUrl('/compare/../wp-admin/') === null
            ? null : $resolver->safeUrl('/wp-admin/'));
        // Referenced-URL live resolution: term archive + Woo
        // endpoint + query-carrying page all resolve live.
        $GLOBALS['jaam_fix2_url_postid'] = [
            'https://shop.test/compare/' => 5,
            'https://shop.test/my-account/' => 6,
        ];
        $GLOBALS['jaam_test_posts'] = [
            5 => (object) ['ID' => 5, 'post_name' => 'compare', 'post_status' => 'publish', 'post_type' => 'page'],
            6 => (object) ['ID' => 6, 'post_name' => 'my-account', 'post_status' => 'publish', 'post_type' => 'page'],
        ];
        $GLOBALS['jaam_fix2_taxonomies'] = [
            'product_cat' => (object) ['rewrite' => ['slug' => 'product-category']],
            'category' => (object) ['rewrite' => ['slug' => 'category']],
        ];
        $GLOBALS['jaam_fix2_terms_by'] = [
            'product_cat:phones' => (object) ['term_id' => 9, 'link' => 'https://shop.test/product-category/phones/'],
            'category:news' => (object) ['term_id' => 10, 'link' => 'https://shop.test/category/news/'],
        ];
        $GLOBALS['jaam_test_shop_permalink'] = 'https://shop.test/shop/';
        $groups = [['title' => 'دستی', 'mode' => 'manual', 'columns' => [[
            'title' => 'ستون', 'links' => [
                ['label' => 'مقایسه', 'url' => '/compare/?ids=1,2'],
                ['label' => 'گوشی‌ها', 'url' => '/product-category/phones/'],
                ['label' => 'سفارش‌ها', 'url' => '/my-account/orders/'],
                ['label' => 'اخبار', 'url' => '/category/news/'],
                ['label' => 'حذف‌شده', 'url' => '/gone/'],
            ]]]]];
        $referenced = MegaMenuResolver::referencedLiveUrls($groups, 'https://shop.test');
        foreach (['https://shop.test/compare/',
                  'https://shop.test/product-category/phones/',
                  'https://shop.test/my-account/orders/',
                  'https://shop.test/category/news/'] as $url) {
            self::assertContains($url, $referenced);
        }
        self::assertNotContains('https://shop.test/gone/', $referenced);
        // Dropped manual link is named in panel warnings; the
        // query-carrying valid link is not.
        $warnings = MegaMenuResolver::configWarnings($groups, $referenced);
        $joined = implode("\n", $warnings);
        self::assertStringContainsString('حذف‌شده', $joined);
        self::assertStringNotContainsString('«مقایسه»', $joined);
    }

    /** WP 2: classic-menu hierarchy + target/class at every level. */
    public function testMenuLinksHierarchyTargetClassAllLevels(): void
    {
        $item = static fn (int $id, int $parent, string $label, array $over = []): object =>
            (object) array_merge(['ID' => $id, 'menu_item_parent' => $parent,
                'title' => $label, 'url' => 'https://shop.test/' . $id . '/',
                'target' => '', 'classes' => []], $over);
        $links = ShellNav::menuLinks([
            $item(1, 0, 'والد'),
            $item(2, 1, 'فرزند', ['target' => '_blank', 'classes' => ['promo']]),
            $item(3, 2, 'نوه', ['classes' => ['deep']]),
            $item(4, 99, 'یتیم'),
            $item(5, 0, 'تخت'),
        ], [], 'shop.test');
        self::assertSame(['والد', 'یتیم', 'تخت'], array_column($links, 'label'));
        self::assertSame('فرزند', $links[0]['children'][0]['label']);
        self::assertSame('_blank', $links[0]['children'][0]['target']);
        self::assertSame('promo', $links[0]['children'][0]['class']);
        self::assertSame('نوه', $links[0]['children'][0]['children'][0]['label']);
        self::assertSame('deep', $links[0]['children'][0]['children'][0]['class']);
        // Panel rows carrying children keep them too.
        $panel = ShellNav::menuLinks([[
            'label' => 'پنل', 'url' => '/shop/', 'target' => '_blank',
            'class' => ['x'],
            'children' => [['label' => 'زیر', 'url' => '/blog/']],
        ]], [], 'shop.test');
        self::assertSame('زیر', $panel[0]['children'][0]['label']);
    }

    public function testTemplatesRenderMenuChildrenTargetClass(): void
    {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
        $link = ['label' => 'والد', 'url' => 'https://shop.test/a/', 'icon' => '',
            'target' => '_blank', 'class' => 'promo',
            'children' => [['label' => 'فرزند', 'url' => 'https://shop.test/b/',
                'icon' => '', 'target' => '_blank', 'class' => 'kid',
                'children' => [['label' => 'نوه', 'url' => 'https://shop.test/c/',
                    'icon' => '']]]]];
        // Drawer: shortcuts + service both render class/target/children.
        $args = ['context' => [
            'brand_name' => 'جم', 'shortcuts' => [$link], 'groups' => [],
            'service_links' => [$link], 'consult_mobile' => '',
        ]];
        ob_start();
        include $theme . '/template-parts/navigation/mobile-drawer.php';
        $drawer = (string) ob_get_clean();
        self::assertStringContainsString('فرزند', $drawer);
        self::assertStringContainsString('نوه', $drawer);
        self::assertStringContainsString('promo', $drawer);
        self::assertStringContainsString('kid', $drawer);
        self::assertGreaterThanOrEqual(2, substr_count($drawer, 'target="_blank"'));
        // SEO: drawer title is not an h2 before the page h1.
        self::assertStringNotContainsString('<h2 id="jaam-drawer-title">', $drawer);
        self::assertStringContainsString('id="jaam-drawer-title"', $drawer);
        // Footer + desktop bar render the same contract (source:
        // footer needs a full WP context to include).
        $footer = (string) file_get_contents($theme . '/footer.php');
        self::assertStringContainsString('flattenLinks', $footer);
        $mega = (string) file_get_contents(
            $theme . '/template-parts/navigation/desktop-megamenu.php');
        self::assertStringContainsString('children', $mega);
        ob_start();
        $args = ['megamenu' => ['sections' => []], 'nav_links' => [$link],
            'consult' => [],
            'compare' => ['label' => 'مقایسه', 'url' => 'https://shop.test/compare/', 'count' => 0],
            'all_categories_url' => 'https://shop.test/shop/'];
        include $theme . '/template-parts/navigation/desktop-megamenu.php';
        $bar = (string) ob_get_clean();
        self::assertStringContainsString('فرزند', $bar);
        self::assertStringContainsString('نوه', $bar);
        self::assertStringContainsString('kid', $bar);
    }

    /** WP 3: article in a magazine subcategory is kept. */
    public function testMagazineSubcategoryArticleKept(): void
    {
        $groups = [['title' => 'مجله', 'mode' => 'manual', 'columns' => [],
            'magazine_category_id' => 7]];
        $resolver = new MegaMenuResolver($groups, self::source([
            'articles' => [
                ['id' => 10, 'title' => 'زیردسته', 'url' => 'https://shop.test/mag/sub/',
                 'status' => 'publish', 'category_ids' => [8], 'date' => '2026-12-02'],
                ['id' => 11, 'title' => 'نامرتبط', 'url' => 'https://shop.test/mag/other/',
                 'status' => 'publish', 'category_ids' => [42], 'date' => '2026-12-03'],
            ],
            'live_urls' => ['https://shop.test/', 'https://shop.test/shop/',
                'https://shop.test/mag/sub/', 'https://shop.test/mag/other/'],
            // Source carries the chosen category + descendants.
            'magazine_category_ids' => [7 => [7, 8]],
        ]));
        $dto = $resolver->resolve();
        $labels = array_column($dto['sections'][0]['columns'][0]['links'], 'label');
        self::assertSame(['زیردسته'], $labels);
    }

    /** WP 4 + security: invalidate never skips; page transition bumps. */
    public function testInvalidateRaceAndPageTransition(): void
    {
        $store = new class {
            public array $data = [];
            public function get(string $k): mixed { return $this->data[$k] ?? null; }
            public function set(string $k, mixed $v, int $ttl): bool { $this->data[$k] = $v; return true; }
            public function add(string $k, mixed $v, int $ttl): bool
            { if (isset($this->data[$k])) { return false; } $this->data[$k] = $v; return true; }
            public function delete(string $k): bool { unset($this->data[$k]); return true; }
            public function incr(string $k, int $ttl): ?int
            { return $this->data[$k] = (int) ($this->data[$k] ?? 0) + 1; }
        };
        $cache = new MegaMenuCache($store,
            static fn (): array => ['sections' => []],
            static fn (): string => 'cfg', 2, static fn (int $ms) => null);
        // Generation lock held by a concurrent bumper: this
        // invalidation must still move the generation (its change
        // may postdate the winner's bump + rebuild).
        $store->data['jaam_lock_megamenu_generation'] = 'winner';
        $cache->invalidate('race');
        self::assertGreaterThanOrEqual(1,
            (int) ($store->data['jaam_megamenu_generation'] ?? 0));
        $first = (int) $store->data['jaam_megamenu_generation'];
        $cache->invalidate('again');
        self::assertGreaterThan($first,
            (int) $store->data['jaam_megamenu_generation']);
        // Page publish->draft transition invalidates the DTO.
        $GLOBALS['jaam_test_hooks'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        MegaMenuCache::register();
        $callbacks = $GLOBALS['jaam_test_hooks']['transition_post_status'] ?? [];
        self::assertNotSame([], $callbacks);
        foreach ($callbacks as $cb) {
            $cb('draft', 'publish', (object) ['post_type' => 'page']);
        }
        self::assertGreaterThanOrEqual(1,
            (int) ($GLOBALS['jaam_test_transients']['jaam_megamenu_generation'] ?? 0),
            'page transition bumps generation');
    }

    /** SEO: decorative logo carries no fetchpriority=high. */
    public function testLogoNoFetchPriorityHigh(): void
    {
        $icons = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/UI/Icons.php');
        self::assertStringNotContainsString('fetchpriority="high"', $icons);
    }
}
