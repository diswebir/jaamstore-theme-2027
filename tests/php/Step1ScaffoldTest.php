<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Phase 1 step 1 scaffold contracts (JS-P1-T01..T14 static share).
 * Live behaviour is proven separately on the pinned WordPress; these
 * tests pin the file/header/grep contracts so CI catches regressions:
 * classic theme shape, HPOS declaration only in core main file, the
 * explicit dequeue list never touching protected handles, checkout
 * mode whitelist, and no hard-coded demo identifiers.
 */
final class Step1ScaffoldTest extends TestCase
{
    private string $root;
    private string $theme;
    private string $coreMain;

    protected function setUp(): void
    {
        $this->root     = dirname(__DIR__, 2);
        $this->theme    = $this->root . '/wp-content/themes/jaamstore';
        $this->coreMain = $this->root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php';
    }

    public function testThemeIdentityFilesExist(): void
    {
        foreach (['style.css', 'screenshot.png', 'functions.php', 'index.php',
                  'assets/images/favicon.svg', 'inc/Bootstrap.php',
                  'inc/Setup/ThemeSetup.php', 'inc/Setup/ClassicMode.php',
                  'inc/Setup/Enqueue.php', 'inc/Setup/WooCompat.php'] as $file) {
            self::assertFileExists($this->theme . '/' . $file, $file);
        }
        self::assertFileExists($this->coreMain);
    }

    public function testThemeHeaderContract(): void
    {
        $css = (string) file_get_contents($this->theme . '/style.css');
        foreach (['Theme Name: جم استور', 'Version: 1.0.0', 'Text Domain: jaamstore',
                  'Requires at least: 7.2', 'Requires PHP: 8.4',
                  'Requires JaamStore Core: >=1.0 <2.0',
                  'WC requires at least: 11.3.2', 'WC tested up to: 11.3.2'] as $line) {
            self::assertStringContainsString($line, $css);
        }
    }

    public function testCoreHeaderContractAndNoRequiresPlugins(): void
    {
        $php = (string) file_get_contents($this->coreMain);
        foreach (['Plugin Name: جم استور کور', 'Version: 1.0.0',
                  'Requires at least: 7.2', 'Requires PHP: 8.4',
                  'Requires JaamStore Theme: >=1.0 <2.0',
                  'Text Domain: jaamstore-core', 'Network: false'] as $line) {
            self::assertStringContainsString($line, $php);
        }
        // Step 1 §3.2: degrade without WooCommerce must stay possible.
        self::assertDoesNotMatchRegularExpression('/^\s*\*\s*Requires Plugins:/m', $php);
    }

    public function testClassicThemeShapeNoBlockFiles(): void
    {
        self::assertFileDoesNotExist($this->theme . '/theme.json');
        self::assertDirectoryDoesNotExist($this->theme . '/templates');
        self::assertDirectoryDoesNotExist($this->theme . '/parts');
    }

    public function testHposDeclarationOnlyInCoreMainFileExactlyTwice(): void
    {
        $themeHits = 0;
        $iterator  = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->theme, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && 'php' === $file->getExtension()) {
                $themeHits += substr_count((string) file_get_contents($file->getPathname()), 'declare_compatibility');
            }
        }
        self::assertSame(0, $themeHits, 'theme must never declare compatibility');

        $core = (string) file_get_contents($this->coreMain);
        self::assertSame(2, substr_count($core, 'declare_compatibility'));
        self::assertStringContainsString("declare_compatibility( 'custom_order_tables', __FILE__, true )", $core);
        self::assertStringContainsString("declare_compatibility( 'cart_checkout_blocks', __FILE__, false )", $core);
        self::assertStringContainsString("'before_woocommerce_init'", $core);
    }

    public function testFaviconIsHashIdenticalToReference(): void
    {
        self::assertSame(
            hash_file('sha256', $this->root . '/refrence/src/app/icon.svg'),
            hash_file('sha256', $this->theme . '/assets/images/favicon.svg')
        );
    }

    public function testDequeueListNeverTouchesProtectedHandles(): void
    {
        require_once $this->theme . '/inc/Setup/Enqueue.php';
        $dequeued = array_merge(
            \JaamStore\Setup\Enqueue::DEQUEUE_STYLES,
            \JaamStore\Setup\Enqueue::DEQUEUE_SCRIPTS
        );
        self::assertSame([], array_intersect($dequeued, \JaamStore\Setup\Enqueue::NEVER_DEQUEUE));
        foreach (['wp-block-library', 'wp-block-library-theme', 'wc-blocks-style',
                  'global-styles', 'classic-theme-styles'] as $handle) {
            self::assertContains($handle, \JaamStore\Setup\Enqueue::DEQUEUE_STYLES);
        }
        foreach (['jquery', 'woocommerce', 'wc-cart', 'wc-cart-fragments', 'wc-checkout',
                  'wc-add-to-cart', 'wc-add-to-cart-variation', 'wc-single-product',
                  'wc-credit-card-form'] as $handle) {
            self::assertContains($handle, \JaamStore\Setup\Enqueue::NEVER_DEQUEUE);
        }
    }

    public function testMenusAndImageSizesContract(): void
    {
        require_once $this->theme . '/inc/Setup/ThemeSetup.php';
        self::assertSame(
            ['desktop_bar', 'footer_quick', 'footer_service', 'mobile_shortcuts'],
            array_keys(\JaamStore\Setup\ThemeSetup::MENUS)
        );
        $sizes = \JaamStore\Setup\ThemeSetup::IMAGE_SIZES;
        self::assertSame([300, 300, false], $sizes['jaam-product-card']);
        self::assertSame([460, 260, true], $sizes['jaam-article-card']);
        self::assertSame([820, 461, true], $sizes['jaam-article-cover']);
    }

    public function testCheckoutModeWhitelistFallsBackToInquiry(): void
    {
        if (!function_exists('apply_filters')) {
            // Minimal stub: returns the value, or the test override.
            $GLOBALS['jaam_test_filter_override'] = null;
            eval('function apply_filters($tag, $value) { return $GLOBALS["jaam_test_filter_override"] ?? $value; }');
        }
        require_once $this->theme . '/inc/Setup/WooCompat.php';

        $GLOBALS['jaam_test_filter_override'] = null;
        self::assertSame('inquiry', \JaamStore\Setup\WooCompat::checkout_mode());
        $GLOBALS['jaam_test_filter_override'] = 'gateway';
        self::assertSame('gateway', \JaamStore\Setup\WooCompat::checkout_mode());
        $GLOBALS['jaam_test_filter_override'] = 'cart_checkout_blocks';
        self::assertSame('inquiry', \JaamStore\Setup\WooCompat::checkout_mode());
        $GLOBALS['jaam_test_filter_override'] = null;
    }

    public function testNoOrderAccessOrDemoIdentifiersInTheme(): void
    {
        $forbidden = ['wc_get_order', 'WC_Order_Query', 'ProjectDownloadBar',
                      'FooterDownloadButton', 'declare_compatibility'];
        $iterator  = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->theme, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach ($forbidden as $needle) {
                self::assertStringNotContainsString($needle, $code, $file->getPathname());
            }
        }
    }

    public function testBootstrapFilesUsePhp74CompatibleSyntaxMarkers(): void
    {
        // No PHP 8-only syntax tokens in the two bootstrap files, so the
        // version guard is reachable on older PHP (step 1 §3.2).
        foreach ([$this->theme . '/functions.php', $this->coreMain] as $file) {
            $code = (string) file_get_contents($file);
            foreach (['?->', 'match (', 'enum ', 'readonly ', 'fn (', 'fn('] as $token) {
                self::assertStringNotContainsString($token, $code, $file . ' contains ' . $token);
            }
        }
    }
}
