<?php
declare(strict_types=1);

/**
 * Phase 4 step 3 (builder C): mobile drawer/bottom-nav + dynamic footer
 * (JS-P4-T23..T30, shell side of T31). Pure logic in ShellNav, thin
 * templates fed by an explicit context array (no WP query in templates).
 */

use JaamStore\Navigation\ShellNav;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('esc_html_e')) {
    function esc_html_e(string $text, string $domain = 'default'): void
    {
        echo esc_html($text);
    }
}
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/UI/Icons.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Navigation/ShellNav.php';

final class Phase4ShellNavTest extends TestCase
{
    private const ALIASES = [
        'وبلاگ' => 'blog', 'مقایسه' => 'compare', 'my-account' => 'my_account',
        'ارتباط-با-ما' => 'contact',
    ];

    public function testFaDigitsAndTelHref(): void
    {
        self::assertSame('۰۹۱۲۳۴۵۶۷۸۹', ShellNav::faDigits('09123456789'));
        self::assertSame('tel:+989123456789', ShellNav::telHref('۰۹۱۲ ۳۴۵ ۶۷۸۹'));
        self::assertSame('tel:02112345678', ShellNav::telHref('021-1234 5678'));
        self::assertSame('', ShellNav::telHref('بدون شماره'));
    }

    public function testCanonicalizeRewritesAliasKeepsExternalAndQuery(): void
    {
        self::assertSame(
            'https://shop.test/compare/?a=1',
            ShellNav::canonicalize('https://shop.test/مقایسه/?a=1', self::ALIASES, 'shop.test')
        );
        self::assertSame(
            '/my_account/',
            ShellNav::canonicalize('/my-account', self::ALIASES, 'shop.test')
        );
        self::assertSame(
            'https://example.com/مقایسه/',
            ShellNav::canonicalize('https://example.com/مقایسه/', self::ALIASES, 'shop.test')
        );
        self::assertSame('#top', ShellNav::canonicalize('#top', self::ALIASES, 'shop.test'));
    }

    public function testMenuLinksDropEmptyAndCanonicalize(): void
    {
        $items = [
            (object) ['title' => 'تماس', 'url' => 'https://shop.test/ارتباط-با-ما/'],
            (object) ['title' => '', 'url' => 'https://shop.test/blog/'],
            (object) ['title' => 'خارجی', 'url' => 'https://example.com/x'],
            ['label' => 'مجله', 'url' => '/وبلاگ/'],
        ];
        self::assertSame([
            ['label' => 'تماس', 'url' => 'https://shop.test/contact/', 'icon' => ''],
            ['label' => 'خارجی', 'url' => 'https://example.com/x', 'icon' => ''],
            ['label' => 'مجله', 'url' => '/blog/', 'icon' => ''],
        ], ShellNav::menuLinks($items, self::ALIASES, 'shop.test'));
    }

    public function testActiveTabExactCanonicalOnly(): void
    {
        $urls = ['home' => 'https://s.test/', 'compare' => 'https://s.test/compare/',
            'cart' => 'https://s.test/cart/', 'account' => 'https://s.test/my_account/'];
        self::assertSame('home', ShellNav::activeTab('/', $urls));
        self::assertSame('cart', ShellNav::activeTab('/cart/', $urls));
        self::assertSame('account', ShellNav::activeTab('/my_account/orders/', $urls));
        self::assertNull(ShellNav::activeTab('/product/iphone/', $urls));
        self::assertNull(ShellNav::activeTab('/shop/', $urls));
    }

    public function testNormalizeGroupsFromDtoAndPanelShapes(): void
    {
        $groups = ShellNav::normalizeGroups([
            ['title' => 'گوشی', 'icon' => 'smartphone', 'url' => '/shop/phone/',
                'count' => 12, 'children' => [
                    ['label' => 'آیفون', 'url' => '/shop/iphone/', 'count' => 0],
                    ['label' => '', 'url' => '/x/'],
                ],
                'columns' => [['title' => 'برند', 'links' => [
                    ['label' => 'اپل', 'url' => '/brand/apple/'],
                ]]]],
            // Panel megamenu_groups row (manual columns, view_all_url).
            ['title' => 'مجله', 'icon' => '', 'view_all_url' => '/blog/',
                'columns' => [['title' => '', 'links' => [
                    ['label' => 'اخبار', 'url' => '/blog/news/'],
                ]]]],
            ['title' => '', 'url' => '/x/'],
        ], self::ALIASES, 's.test');
        self::assertCount(2, $groups);
        self::assertSame('smartphone', $groups[0]['icon']);
        self::assertSame(12, $groups[0]['count']);
        self::assertCount(1, $groups[0]['children']);
        self::assertSame('اپل', $groups[0]['columns'][0]['links'][0]['label']);
        self::assertNull($groups[1]['icon']);
        self::assertSame('/blog/', $groups[1]['url']);
    }

    public function testCopyrightYearPlaceholder(): void
    {
        self::assertSame('© ۱۴۰۵ جم استور', ShellNav::copyright('© {year} جم استور', '۱۴۰۵'));
        self::assertSame('', ShellNav::copyright('  ', '۱۴۰۵'));
    }

    /** @return array<string,mixed> */
    private function context(): array
    {
        return [
            'brand_name' => 'فروشگاه آزمون',
            'logo_url' => 'https://s.test/logo.svg',
            'logo_alt' => 'لوگو',
            'home_url' => 'https://s.test/',
            'about_text' => 'درباره ما متن پنل',
            'address' => 'اصفهان، خیابان آزمون',
            'contact_url' => 'https://s.test/contact/',
            'quick_links' => [['label' => 'فروشگاه', 'url' => 'https://s.test/shop/']],
            'service_links' => [['label' => 'سوالات متداول', 'url' => 'https://s.test/faq/']],
            'consult_mobile' => '09123456789',
            'landline_phone' => '02112345678',
            'contact_email' => 'hi@s.test',
            'socials' => [['label' => 'اینستاگرام', 'url' => 'https://instagram.com/x', 'icon' => '']],
            'copyright' => '© ۱۴۰۵ فروشگاه آزمون',
            'back_to_top' => true,
            'shortcuts' => [['label' => 'فروشگاه', 'url' => 'https://s.test/shop/', 'icon' => 'shopping-bag']],
            'groups' => ShellNav::normalizeGroups([
                ['title' => 'گوشی موبایل', 'icon' => 'smartphone', 'url' => '/shop/phone/',
                    'children' => [['label' => 'آیفون', 'url' => '/shop/iphone/', 'count' => 0]]],
            ], [], 's.test'),
            'tabs' => [
                ['key' => 'home', 'label' => 'خانه', 'url' => 'https://s.test/', 'icon' => 'home', 'active' => false, 'badge' => 0],
                ['key' => 'categories', 'label' => 'دسته‌بندی', 'url' => '', 'icon' => 'layout-grid', 'active' => false, 'badge' => 0],
                ['key' => 'compare', 'label' => 'مقایسه', 'url' => 'https://s.test/compare/', 'icon' => 'arrow-right-left', 'active' => false, 'badge' => 2],
                ['key' => 'cart', 'label' => 'سبد خرید', 'url' => 'https://s.test/cart/', 'icon' => 'shopping-cart', 'active' => true, 'badge' => 3],
                ['key' => 'account', 'label' => 'حساب من', 'url' => 'https://s.test/my_account/', 'icon' => 'user-round', 'active' => false, 'badge' => 0],
            ],
        ];
    }

    private function render(string $file, array $args): string
    {
        ob_start();
        include dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/' . $file;
        return (string) ob_get_clean();
    }

    public function testFooterRendersPanelDataNoDemoDownload(): void
    {
        $html = $this->render('footer.php', ['context' => $this->context()]);
        foreach (['فروشگاه آزمون', 'درباره ما متن پنل', 'اصفهان، خیابان آزمون',
            'tel:+989123456789', '۰۹۱۲۳۴۵۶۷۸۹', 'mailto:hi@s.test',
            'https://instagram.com/x', '© ۱۴۰۵ فروشگاه آزمون',
            'class="footer-head"', 'class="back-top"', 'data-back-top',
            'footer-grid', 'phone-drawer', 'mobile-bottom'] as $needle) {
            self::assertStringContainsString($needle, $html, $needle);
        }
        self::assertStringNotContainsStringIgnoringCase('download', $html);
        self::assertStringNotContainsString('دانلود اپلیکیشن', $html);
    }

    public function testFooterEmptyColumnsSkipped(): void
    {
        $ctx = $this->context();
        $ctx['about_text'] = '';
        $ctx['address'] = '';
        $ctx['quick_links'] = [];
        $ctx['service_links'] = [];
        $ctx['consult_mobile'] = $ctx['landline_phone'] = $ctx['contact_email'] = '';
        $ctx['socials'] = [];
        $ctx['copyright'] = '';
        $ctx['back_to_top'] = false;
        $html = $this->render('footer.php', ['context' => $ctx]);
        self::assertStringNotContainsString('footer-grid', $html);
        self::assertStringNotContainsString('footer-end', $html);
        self::assertStringNotContainsString('back-top', $html);
    }

    public function testDrawerDialogAccordionAndCall(): void
    {
        $html = $this->render('template-parts/navigation/mobile-drawer.php', ['context' => $this->context()]);
        foreach (['<dialog class="modal phone-drawer"', 'aria-labelledby="jaam-drawer-title"',
            'منوی فروشگاه آزمون', 'drawer-shortcuts', 'aria-expanded="false"',
            'aria-controls="jaam-drawer-group-0"', 'همه محصولات این دسته',
            'drawer-info', 'drawer-call', 'tel:+989123456789', 'data-modal-close'] as $needle) {
            self::assertStringContainsString($needle, $html, $needle);
        }
    }

    public function testBottomNavFiveTabsBadgesActive(): void
    {
        $html = $this->render('template-parts/navigation/mobile-bottom.php', ['context' => $this->context()]);
        self::assertSame(1, substr_count($html, 'aria-current="page"'));
        self::assertStringContainsString('data-modal-open="jaam-mobile-drawer"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('data-jaam-badge="cart"', $html);
        self::assertStringContainsString('>۳<', $html);
        self::assertStringContainsString('>۲<', $html);
        self::assertStringContainsString('data-jaam-bar="nav"', $html);
    }

    public function testCssSafeAreaTokensNoRawZ(): void
    {
        $root = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/assets/css/';
        $nav = (string) file_get_contents($root . 'navigation.css');
        $tokens = (string) file_get_contents($root . 'tokens.css');
        self::assertStringContainsString('--jaam-safe-bottom: env(safe-area-inset-bottom, 0px)', $tokens);
        self::assertStringNotContainsString('env(safe-area', $nav);
        self::assertDoesNotMatchRegularExpression('/z-index:\s*-?\d/', $nav);
        self::assertStringContainsString('var(--jaam-safe-bottom)', $nav);
    }
}
