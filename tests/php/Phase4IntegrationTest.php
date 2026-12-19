<?php
declare(strict_types=1);

/**
 * Phase 4 integration E: A/B/C wiring — megamenu in header, drawer
 * hamburger, get_header/get_footer on every front template,
 * viewport-fit=cover, core jaam_page_url() canonical resolver.
 */

use JaamStoreCore\Migration\PageUrl;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Migration/AliasRedirects.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Migration/PageUrl.php';

final class Phase4IntegrationTest extends TestCase
{
    private string $theme;

    protected function setUp(): void
    {
        $this->theme = __DIR__ . '/../../wp-content/themes/jaamstore';
    }

    public function testPageUrlCanonicalKeysAndUnknown(): void
    {
        self::assertStringEndsWith('/compare/', PageUrl::url('compare'));
        self::assertStringEndsWith('/wishlist/', PageUrl::url('wishlist'));
        self::assertStringEndsWith('/daily-price/', PageUrl::url('daily-price'));
        self::assertStringEndsWith('/tracing/', PageUrl::url('tracing'));
        self::assertSame('', PageUrl::url('no-such-key'));
        self::assertSame('', PageUrl::url(''));
        // Never an alias slug.
        self::assertStringNotContainsString('مقایسه', PageUrl::url('compare'));
    }

    public function testHeaderWiresMegamenuDrawerAndViewportFit(): void
    {
        $header = (string) file_get_contents($this->theme . '/header.php');
        self::assertStringContainsString('viewport-fit=cover', $header);
        self::assertStringContainsString('data-modal-open="jaam-mobile-drawer" data-drawer-opener', $header);
        self::assertStringContainsString("template-parts/navigation/desktop-megamenu", $header);
        self::assertStringContainsString('ShellNav::desktopNavLinks()', $header);
        self::assertStringContainsString('<a class="skip-link" href="#main">', $header);
    }

    public function testEveryFrontTemplateGetsHeaderAndFooterBeforeWpFooter(): void
    {
        $templates = [
            'index.php', 'woo-classic.php',
            'woocommerce/archive-product.php', 'woocommerce/single-product.php',
            'page-templates/template-faq.php', 'page-templates/template-terms.php',
            'page-templates/template-licenses.php', 'page-templates/template-contact.php',
        ];
        foreach ($templates as $tpl) {
            $src = (string) file_get_contents($this->theme . '/' . $tpl);
            self::assertStringContainsString('get_header()', $src, $tpl);
            self::assertStringContainsString('get_footer()', $src, $tpl);
            self::assertLessThan(
                strpos($src, 'wp_footer()'),
                strpos($src, 'get_footer()'),
                $tpl . ': get_footer before wp_footer'
            );
            self::assertLessThan(
                strpos($src, '<main id="main"'),
                strpos($src, 'get_header()'),
                $tpl . ': header before main'
            );
            // Head lives in header.php only now.
            self::assertStringNotContainsString('<!DOCTYPE html>', $src, $tpl);
        }
    }

    public function testMainJsAndPreloadWireDesktopNavigation(): void
    {
        $main = (string) file_get_contents($this->theme . '/assets/js/main.js');
        // Lazy desktop load (fix round 1, SEO audit 2): dynamic
        // import gated on matchMedia, no eager import/preload.
        self::assertStringContainsString("import('./megamenu.js?ver=", $main);
        self::assertStringContainsString('initDesktopNavigation()', $main);
        self::assertStringContainsString("matchMedia('(min-width: 960px)')", $main);
        $enqueue = (string) file_get_contents($this->theme . '/inc/Setup/Enqueue.php');
        self::assertStringNotContainsString("'assets/js/megamenu.js',", $enqueue);
    }
}
