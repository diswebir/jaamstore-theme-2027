<?php
declare(strict_types=1);

/** Phase 4 fix round 1: audit-round-1 proven defects. */
use JaamStore\Navigation\ShellNav;
use JaamStoreCore\Catalog\MegaMenuResolver;
use JaamStoreCore\Migration\PageUrl;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Support\MegaMenuCache;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('get_permalink')) {
    function get_permalink($post = 0): string|false
    {
        $GLOBALS['jaam_test_permalink_calls'] =
            ($GLOBALS['jaam_test_permalink_calls'] ?? 0) + 1;
        if (is_int($post)) {
            $post = $GLOBALS['jaam_test_posts'][$post] ?? null;
        }
        return is_object($post) && '' !== (string) ($post->post_name ?? '')
            ? 'https://shop.test/' . (string) $post->post_name . '/' : false;
    }
}
if (!function_exists('home_url')) {
    function home_url(string $path = '/'): string
    {
        return 'https://shop.test' . ('/' === $path ? '/' : '/' . ltrim($path, '/'));
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg(string $key, string $value, string $url): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?')
            . $key . '=' . rawurlencode($value);
    }
}
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/AliasRedirects.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/CatalogCanonicalUrl.php',
    '/wp-content/plugins/jaamstore-core/src/Migration/PageUrl.php',
    '/wp-content/plugins/jaamstore-core/src/Catalog/MegaMenuResolver.php',
    '/wp-content/plugins/jaamstore-core/src/Support/MegaMenuCache.php',
    '/wp-content/themes/jaamstore/inc/UI/Icons.php',
    '/wp-content/themes/jaamstore/inc/Navigation/ShellNav.php',
] as $file) {
    require_once dirname(__DIR__, 2) . $file;
}

final class Phase4Fix1Test extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_test_posts'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_permalink_calls'] = 0;
        $GLOBALS['jaam_a_filters'] = [];
        PageUrl::resetMemo();
        ShellNav::resetMemo();
    }

    private static function source(array $over = []): array
    {
        return array_merge([
            'home_url' => 'https://shop.test',
            'shop_url' => 'https://shop.test/shop/',
            'icons' => ['smartphone', 'x'],
            'categories' => [
                ['id' => 1, 'parent' => 0, 'name' => 'موبایل', 'slug' => 'mobile', 'url' => 'https://shop.test/c/mobile/', 'term_order' => 1, 'count' => 5],
                ['id' => 2, 'parent' => 1, 'name' => 'خالی', 'slug' => 'empty', 'url' => 'https://shop.test/c/empty/', 'term_order' => 1, 'count' => 0],
            ],
            'brands' => [],
            'articles' => [
                ['id' => 10, 'title' => 'مقاله', 'url' => 'https://shop.test/mag/a/', 'status' => 'publish', 'category_ids' => [7], 'date' => '2026-12-01'],
            ],
            'live_urls' => ['https://shop.test/', 'https://shop.test/shop/'],
            'images' => [], 'presets' => [],
        ], $over);
    }

    public function testSchemaTab3ToggleMagazineCategoryAndHonestHints(): void
    {
        $fields = OptionsSchema::fields();
        self::assertSame('header', $fields['megamenu_empty_badge_enabled']['tab']);
        self::assertSame('bool', $fields['megamenu_empty_badge_enabled']['type']);
        self::assertTrue($fields['megamenu_empty_badge_enabled']['default']);
        $item = $fields['megamenu_groups']['item'];
        self::assertSame('int', $item['magazine_category_id']['type']);
        self::assertSame(0, $item['magazine_category_id']['default']);
        self::assertStringContainsString('فهرست کلاسیک', $fields['desktop_nav']['description']);
        self::assertStringContainsString('دراور', $fields['mobile_shortcuts']['description']);
        self::assertStringNotContainsString('نوار پایین', $fields['mobile_shortcuts']['description']);
        $defaults = OptionsSchema::defaults();
        self::assertSame(0, $defaults['megamenu_groups'][0]['magazine_category_id']);
    }

    public function testToggleOffHidesEmptyBadgeAndMagazineCategoryIdWires(): void
    {
        $groups = [
            ['title' => 'گوشی', 'mode' => 'auto', 'category_id' => 1],
            ['title' => 'مجله', 'mode' => 'manual', 'columns' => [], 'magazine_category_id' => 7],
        ];
        $on = (new MegaMenuResolver($groups, self::source()))->resolve();
        self::assertSame('بدون محصول', $on['sections'][0]['columns'][0]['links'][0]['badge']);
        self::assertSame('مقاله', $on['sections'][1]['columns'][0]['links'][0]['label']);
        $off = (new MegaMenuResolver($groups, self::source(
            ['empty_badge_enabled' => false])))->resolve();
        self::assertNull($off['sections'][0]['columns'][0]['links'][0]['badge']);
    }

    public function testConfigWarningsNameUnconfiguredGroups(): void
    {
        $warnings = MegaMenuResolver::configWarnings([
            ['title' => 'گوشی', 'mode' => 'auto', 'category_id' => 0],
            ['title' => 'مجله', 'mode' => 'manual', 'columns' => [], 'magazine_category_id' => 0],
            ['title' => 'سالم', 'mode' => 'auto', 'category_id' => 1],
        ]);
        self::assertCount(2, $warnings);
        self::assertStringContainsString('گوشی', $warnings[0]);
        self::assertStringContainsString('مجله', $warnings[1]);
    }

    public function testDegradeSlotsAreTheCheckedKeysAndCapTrips(): void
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
        $builds = 0;
        $cache = new MegaMenuCache($store, static function () use (&$builds) {
            $builds++;
            return ['sections' => [['key' => 'x']]];
        }, static fn (): string => 'cfg', 2, static fn (int $ms) => null);
        // Lock held by another builder: degrade path.
        $store->data['jaam_lock_' . hash('sha256', $cache->key())] = 'other';
        $dto = $cache->dto();
        self::assertSame(1, $builds);
        self::assertSame('x', $dto['sections'][0]['key']);
        // Slot released after degrade build; no pid key left behind.
        foreach (array_keys($store->data) as $k) {
            self::assertStringNotContainsString('_degrade_' . getmypid(), $k);
            self::assertStringNotContainsString('_degrade_slot_', $k);
        }
        // All 4 slots held => cap trips, empty DTO, no build.
        for ($i = 0; $i < 4; $i++) {
            $store->data['jaam_deg_' . hash('sha256', $cache->key()) . '_' . $i] = 'held';
        }
        self::assertSame(['sections' => []], $cache->dto());
        self::assertSame(1, $builds);
    }

    public function testPageUrlDraftPrivateAttachmentNeverLinkedAndMemoised(): void
    {
        $GLOBALS['jaam_test_posts'] = [
            1 => (object) ['ID' => 1, 'post_name' => 'compare', 'post_status' => 'draft', 'post_type' => 'page'],
            2 => (object) ['ID' => 2, 'post_name' => 'wishlist', 'post_status' => 'private', 'post_type' => 'page'],
            3 => (object) ['ID' => 3, 'post_name' => 'contact', 'post_status' => 'publish', 'post_type' => 'attachment'],
            4 => (object) ['ID' => 4, 'post_name' => 'blog', 'post_status' => 'draft', 'post_type' => 'page'],
        ];
        $GLOBALS['jaam_test_options']['page_for_posts'] = 4;
        // Draft/private/attachment: canonical home+slug fallback, never permalink.
        self::assertStringEndsWith('/compare/', PageUrl::url('compare'));
        self::assertStringEndsWith('/wishlist/', PageUrl::url('wishlist'));
        self::assertStringEndsWith('/contact/', PageUrl::url('contact'));
        self::assertStringEndsWith('/blog/', PageUrl::url('blog'));
        self::assertSame(0, $GLOBALS['jaam_test_permalink_calls']);
        // Published page: permalink once, memoised after.
        $GLOBALS['jaam_test_posts'][1]->post_status = 'publish';
        PageUrl::resetMemo();
        self::assertStringEndsWith('/compare/', PageUrl::url('compare'));
        self::assertStringEndsWith('/compare/', PageUrl::url('compare'));
        self::assertSame(1, $GLOBALS['jaam_test_permalink_calls']);
    }

    public function testDrawerBadgeFromDtoAndCappedRawFallback(): void
    {
        $dto = [[
            'key' => 'mobile', 'label' => 'گوشی', 'url' => 'https://shop.test/c/', 'icon' => 'smartphone',
            'columns' => [['title' => 'برند', 'url' => 'https://shop.test/c/', 'links' => [
                ['label' => 'خالی', 'url' => 'https://shop.test/c/e/', 'badge' => 'بدون محصول'],
            ]]],
            'featured' => ['image' => ['src' => 'https://shop.test/i.jpg'], 'title' => 'پرومو', 'url' => 'https://shop.test/shop/'],
        ]];
        $groups = ShellNav::normalizeGroups($dto, [], 'shop.test');
        self::assertSame('بدون محصول', $groups[0]['columns'][0]['links'][0]['badge']);
        self::assertSame('پرومو', $groups[0]['featured']['title']);
        // Raw panel fallback is capped + validated (icon allowlist is
        // the template registry; here: caps + unsafe URL dropped).
        $raw = [];
        for ($i = 0; $i < 12; $i++) {
            $raw[] = ['title' => 'گروه' . $i, 'icon' => 'x', 'mode' => 'manual',
                'view_all_url' => 'javascript:alert(1)',
                'columns' => array_fill(0, 9, ['title' => 'ستون', 'links' => [
                    ['label' => 'بد', 'url' => 'javascript:alert(1)'],
                    ['label' => 'خوب', 'url' => '/shop/'],
                ]])];
        }
        $capped = ShellNav::normalizeGroups($raw, [], 'shop.test', true);
        self::assertLessThanOrEqual(8, count($capped));
        foreach ($capped as $g) {
            self::assertLessThanOrEqual(6, count($g['columns']));
            self::assertSame('', $g['url']);
            foreach ($g['columns'] as $col) {
                self::assertSame(['خوب'], array_column($col['links'], 'label'));
            }
        }
    }

    public function testMenuLinksKeepTargetAndClass(): void
    {
        $links = ShellNav::menuLinks([
            (object) ['title' => 'خارجی', 'url' => 'https://example.com/', 'target' => '_blank', 'classes' => ['promo', 'x y']],
        ], [], 'shop.test');
        self::assertSame('_blank', $links[0]['target']);
        self::assertSame('promo', $links[0]['class']);
    }

    public function testTemplatesCloseBadgeSeoAndLogo(): void
    {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
        $dto = ['sections' => [
            ['key' => 'a', 'label' => 'الف', 'url' => 'https://shop.test/a/', 'icon' => null,
             'columns' => [['title' => 'ستون', 'url' => 'https://shop.test/a/', 'links' => [
                 ['label' => 'لینک', 'url' => 'https://shop.test/a/1/', 'badge' => null]]]], 'featured' => null],
            ['key' => 'b', 'label' => 'ب', 'url' => 'https://shop.test/b/', 'icon' => null,
             'columns' => [['title' => 'ستون۲', 'url' => 'https://shop.test/b/', 'links' => [
                 ['label' => 'لینک۲', 'url' => 'https://shop.test/b/1/', 'badge' => null]]]], 'featured' => null],
        ]];
        $args = ['megamenu' => $dto, 'nav_links' => [], 'consult' => [],
            'compare' => ['label' => 'مقایسه', 'url' => 'https://shop.test/compare/', 'count' => 0],
            'all_categories_url' => 'https://shop.test/shop/'];
        ob_start();
        include $theme . '/template-parts/navigation/desktop-megamenu.php';
        $html = (string) ob_get_clean();
        self::assertSame(2, substr_count($html, 'data-mega-close'), 'close in every section');
        self::assertStringNotContainsString('<h3>', $html);
        self::assertStringNotContainsString('data-jaam-compare-count', $html, 'zero badge hidden');
        $search = (string) file_get_contents($theme . '/template-parts/navigation/search-bar.php');
        self::assertStringContainsString('rel="nofollow"', $search);
        self::assertStringNotContainsString('<h3>', $search);
        $brand = (string) file_get_contents($theme . '/template-parts/navigation/brand.php');
        self::assertStringContainsString('srcset', $brand);
        self::assertStringNotContainsString("'medium'", $brand);
        $css = (string) file_get_contents($theme . '/assets/css/navigation.css');
        self::assertDoesNotMatchRegularExpression('/\.category-trigger\s*\{[^}]*height:\s*42px/', $css);
        self::assertMatchesRegularExpression('/\.support\s*\{[^}]*min-height:\s*44px/', $css);
    }
}
