<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';

/*
 * Minimal WP stubs for the fix-round-1 agent-A contracts. Guarded so a
 * real WP bootstrap wins; add_filter/add_action also populate the
 * jaam_test_hooks registry other suites use, and apply_filters honours
 * the jaam_test_filter_override other suites set, so load order does
 * not matter.
 */
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] = [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
    function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return add_filter($tag, $callback, $priority, $args);
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters(string $tag, $value, ...$args)
    {
        if (isset($GLOBALS['jaam_a_filters']) && array_key_exists($tag, $GLOBALS['jaam_a_filters'])) {
            $override = $GLOBALS['jaam_a_filters'][$tag];
            return is_callable($override) ? $override($value, ...$args) : $override;
        }
        if (!empty($GLOBALS['jaam_test_filter_override'])) {
            return $GLOBALS['jaam_test_filter_override'];
        }
        return $value;
    }
}
if (!function_exists('__return_true')) {
    function __return_true(): bool
    {
        return true;
    }
    function __return_false(): bool
    {
        return false;
    }
}
if (!function_exists('remove_action')) {
    function remove_action(string $tag, $callback, int $priority = 10): bool
    {
        $GLOBALS['jaam_a_removed'][] = [$tag, $callback, $priority];
        return true;
    }
    function remove_filter(string $tag, $callback, int $priority = 10): bool
    {
        return remove_action($tag, $callback, $priority);
    }
    function remove_menu_page(string $slug): bool
    {
        $GLOBALS['jaam_a_removed_menus'][] = $slug;
        return true;
    }
    function remove_submenu_page(string $parent, string $slug): bool
    {
        $GLOBALS['jaam_a_removed_menus'][] = $parent . ':' . $slug;
        return true;
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $key) ?? '');
    }
    function wp_unslash($value)
    {
        return is_string($value) ? stripslashes($value) : $value;
    }
    function absint($value): int
    {
        return abs((int) $value);
    }
    function get_post_type(int $id): string|false
    {
        return $GLOBALS['jaam_a_post_types'][$id] ?? false;
    }
    function current_user_can(string $capability): bool
    {
        return in_array($capability, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
    function is_admin(): bool
    {
        return false;
    }
    function home_url(string $path = '/'): string
    {
        return 'https://example.test' . $path;
    }
    function has_action(string $tag): bool
    {
        return !empty($GLOBALS['jaam_a_hooks'][$tag]);
    }
    function do_action(string $tag, ...$args): void
    {
        $GLOBALS['jaam_a_did_action'][] = $tag;
    }
    function do_shortcode(string $content): string
    {
        return '<!--shortcode:' . $content . '-->';
    }
}
if (!function_exists('get_template_directory')) {
    function get_template_directory(): string
    {
        return dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
    }
    function get_template_directory_uri(): string
    {
        return 'https://example.test/wp-content/themes/jaamstore';
    }
    function get_file_data(string $file, array $headers, string $context = ''): array
    {
        $data = (string) @file_get_contents($file);
        $out = [];
        foreach ($headers as $field => $header) {
            $out[$field] = preg_match(
                '/^[ \t\/*#@]*' . preg_quote($header, '/') . ':(.*)$/mi',
                $data,
                $m
            ) ? trim($m[1]) : '';
        }
        return $out;
    }
}
foreach (['is_front_page', 'is_shop', 'is_product_category', 'is_product_tag',
          'is_product', 'is_search', 'is_cart', 'is_checkout', 'is_account_page',
          'is_home', 'is_category', 'is_tag', 'is_author', 'is_date',
          'is_archive', 'is_page', 'is_404'] as $jaam_a_conditional) {
    if (!function_exists($jaam_a_conditional)) {
        eval("function {$jaam_a_conditional}(): bool { return !empty(\$GLOBALS['jaam_a_route']['{$jaam_a_conditional}']); }");
    }
}
unset($jaam_a_conditional);
if (!function_exists('is_singular')) {
    function is_singular($type = ''): bool
    {
        return !empty($GLOBALS['jaam_a_route']['is_singular']);
    }
    function is_page_template($template = ''): bool
    {
        // Fixture: $GLOBALS['jaam_test_page_template'] is the active
        // page-template file name (fix round 3 route-name tests).
        $active = $GLOBALS['jaam_test_page_template'] ?? '';
        if ('' === $active) {
            return false;
        }
        return is_array($template)
            ? in_array($active, $template, true)
            : $active === $template;
    }
    function is_wc_endpoint_url(string $endpoint): bool
    {
        return !empty($GLOBALS['jaam_a_route']['endpoint_' . $endpoint]);
    }
    function load_theme_textdomain(string $domain, string $path): bool
    {
        return true;
    }
    function add_theme_support(string $feature, ...$args): void
    {
        $GLOBALS['jaam_a_supports'][$feature] = $args;
    }
    function remove_theme_support(string $feature): void
    {
        $GLOBALS['jaam_a_removed_supports'][] = $feature;
    }
    function register_nav_menus(array $menus): void
    {
        $GLOBALS['jaam_a_menus'] = $menus;
    }
    function add_image_size(string $name, int $width, int $height, $crop = false): void
    {
        $GLOBALS['jaam_a_image_sizes'][$name] = [$width, $height, $crop];
    }
    function add_editor_style(string $style): void
    {
        $GLOBALS['jaam_a_editor_style'] = $style;
    }
}

/**
 * Fix round 1, agent A (WP/core/Enqueue/classic): classic cart/checkout
 * enforcement, separate-block-assets semantics, core guard order,
 * theme degrade contract, Enqueue module/handle contract, JS-P1-T09
 * order-access lint and the JS-P1-T13 matrix automation share.
 */
final class FixRound1ATest extends TestCase
{
    private string $root;
    private string $theme;
    private string $coreMain;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
        $this->theme = $this->root . '/wp-content/themes/jaamstore';
        $this->coreMain = $this->root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php';
        $GLOBALS['jaam_a_hooks'] = [];
        $GLOBALS['jaam_a_filters'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_a_route'] = [];
        $GLOBALS['jaam_a_removed'] = [];
        $GLOBALS['jaam_a_removed_menus'] = [];
        $GLOBALS['jaam_test_filter_override'] = null;
        require_once $this->theme . '/inc/Setup/Enqueue.php';
        require_once $this->theme . '/inc/Setup/ClassicMode.php';
        require_once $this->theme . '/inc/Setup/ThemeSetup.php';
        require_once $this->theme . '/inc/Bootstrap.php';
        require_once $this->theme . '/inc/Setup/WooCompat.php';
    }

    protected function tearDown(): void
    {
        $GLOBALS['jaam_a_filters'] = [];
        $GLOBALS['jaam_a_route'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_test_filter_override'] = null;
    }

    // --- (1) Classic cart/checkout enforcement -------------------------

    public function testClassicTemplateCallsRenderAndNeverContent(): void
    {
        $template = (string) file_get_contents($this->theme . '/woo-classic.php');
        self::assertStringContainsString('WooCompat::render_cart()', $template);
        self::assertStringContainsString('WooCompat::render_checkout()', $template);
        self::assertStringNotContainsString('the_content()', $template);

        \JaamStore\Setup\WooCompat::register();
        self::assertArrayHasKey('template_include', $GLOBALS['jaam_a_hooks']);
        // Without WooCommerce the route is not claimed (degrade).
        self::assertFalse(\JaamStore\Setup\WooCompat::is_classic_route());
        self::assertSame('/x.php', \JaamStore\Setup\WooCompat::template_include('/x.php'));
    }

    public function testWooCompatEmptyStateHasWayBack(): void
    {
        ob_start();
        \JaamStore\Setup\WooCompat::render_cart();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('empty-state', $html);
        self::assertStringContainsString('https://example.test/', $html);
        // Fix round 3 (merchant N2): the button goes home here, so
        // the label names home, not the shop.
        self::assertStringContainsString('بازگشت به صفحه اصلی', $html);
    }

    public function testBlockResourceHintsAreStrippedOthersKept(): void
    {
        $urls = [
            'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/wc-blocks-data.js',
            'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/wc-blocks-registry.js',
            'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/wc-blocks-middleware.js',
            'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/shared-hocs.js',
            ['href' => 'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/shared-context.js'],
            'https://example.test/wp-includes/js/dist/data.min.js',
            'https://example.test/wp-includes/js/dist/vendor/react.min.js',
            'https://example.test/wp-content/plugins/woocommerce/assets/client/admin/sanitize/index.js',
            'https://example.test/wp-content/themes/jaamstore/assets/js/main.js',
            'https://fonts.example.test/x.css',
        ];
        $kept = \JaamStore\Setup\Enqueue::strip_block_resource_hints($urls, 'prefetch');
        self::assertSame([$urls[8], $urls[9]], $kept);
        // Non-hint relations pass through.
        self::assertSame($urls, \JaamStore\Setup\Enqueue::strip_block_resource_hints($urls, 'dns-prefetch'));

        \JaamStore\Setup\Enqueue::register();
        self::assertArrayHasKey('wp_resource_hints', $GLOBALS['jaam_a_hooks']);
        self::assertArrayHasKey('wp_print_scripts', $GLOBALS['jaam_a_hooks']);
        self::assertArrayHasKey('wp_print_styles', $GLOBALS['jaam_a_hooks']);
    }

    // --- (2) Separate core block assets + deregister sweep -------------

    public function testSeparateCoreBlockAssetsIsTrueForWp72(): void
    {
        \JaamStore\Setup\ClassicMode::register();
        foreach (['should_load_separate_core_block_assets', 'should_load_block_assets_on_demand'] as $filter) {
            self::assertArrayHasKey($filter, $GLOBALS['jaam_a_hooks'], $filter);
            [$callback] = $GLOBALS['jaam_a_hooks'][$filter][0];
            self::assertTrue($callback(), $filter . ' must be true (on-demand) in WP 7.2');
        }
        foreach (['use_block_editor_for_post_type', 'use_block_editor_for_post',
                  'gutenberg_can_edit_post', 'gutenberg_can_edit_post_type',
                  'use_widgets_block_editor'] as $filter) {
            [$callback] = $GLOBALS['jaam_a_hooks'][$filter][0];
            self::assertFalse($callback(), $filter);
        }
    }

    public function testBlockAssetDecisionExplicitProvenanceGatewaySafe(): void
    {
        $e = \JaamStore\Setup\Enqueue::class;
        // Explicit lists.
        self::assertTrue($e::isBlockAsset('wp-block-library', null));
        self::assertTrue($e::isBlockAsset('wc-blocks-checkout', null));
        self::assertTrue($e::isBlockAsset('global-styles', null));
        // Per-block handles by provenance (core + Woo blocks dirs).
        self::assertTrue($e::isBlockAsset(
            'wp-block-paragraph',
            'https://example.test/wp-includes/blocks/paragraph/style.css'
        ));
        self::assertTrue($e::isBlockAsset(
            'wc-blocks-style-cart',
            'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/cart-style.css'
        ));
        // Gateway script sharing the prefix survives (no prefix sweep).
        self::assertFalse($e::isBlockAsset(
            'wc-blocks-gateway-pay',
            'https://example.test/wp-content/plugins/my-gateway/assets/wc-blocks-gateway-pay.js'
        ));
        self::assertFalse($e::isBlockAsset('wc-blocks-gateway-pay', null));
        // Protected handles always win.
        foreach ($e::NEVER_DEQUEUE as $handle) {
            self::assertFalse($e::isBlockAsset(
                $handle,
                'https://example.test/wp-content/plugins/woocommerce/assets/client/blocks/x.js'
            ), $handle);
        }
        // Sweep deregisters, not dequeue-only.
        $code = (string) file_get_contents($this->theme . '/inc/Setup/Enqueue.php');
        self::assertStringContainsString('wp_deregister_style', $code);
        self::assertStringContainsString('wp_deregister_script', $code);
        self::assertStringNotContainsString('DEQUEUE_SCRIPT_FAMILIES', $code);
        self::assertStringNotContainsString('DEQUEUE_STYLE_FAMILIES', $code);
    }

    // --- (3) Core guard order ------------------------------------------

    public function testCoreGuardsRunBeforeAutoloaderHposAndVersionConstant(): void
    {
        $core = (string) file_get_contents($this->coreMain);
        $guard = strpos($core, "'plugins_loaded'");
        self::assertNotFalse($guard);
        foreach (['spl_autoload_register', "'before_woocommerce_init'",
                  "define( 'JAAMSTORE_CORE_VERSION'"] as $needle) {
            $pos = strpos($core, $needle);
            self::assertNotFalse($pos, $needle);
            self::assertGreaterThan($guard, $pos, $needle . ' must register after guards');
        }
        // Guard order inside the callback: multisite, version, Woo, theme.
        $positions = [];
        foreach (['is_multisite()', "version_compare( PHP_VERSION, '8.4'",
                  "class_exists( 'WooCommerce' )", 'jaamstore_core_theme_compatible'] as $needle) {
            $positions[] = strpos($core, $needle, (int) $guard);
        }
        $sorted = $positions;
        sort($sorted);
        self::assertSame($sorted, $positions, 'guard order multisite<version<Woo<theme');
        // Self-deactivate is capability-gated and scope-aware.
        self::assertStringContainsString("current_user_can( 'activate_plugins' )", $core);
        self::assertStringContainsString('is_plugin_active_for_network', $core);
        // Extra header registered; PHP 7.4 syntax markers absent.
        self::assertStringContainsString("'extra_plugin_headers'", $core);
        foreach (['?->', 'match (', 'enum ', 'readonly ', 'fn (', 'fn('] as $token) {
            self::assertStringNotContainsString($token, $core, $token);
        }
        // Autoloader class-name containment in both bootstraps.
        $functions = (string) file_get_contents($this->theme . '/functions.php');
        self::assertStringContainsString("'extra_theme_headers'", $functions);
        foreach ([$core, $functions] as $code) {
            self::assertStringContainsString('[A-Za-z_][A-Za-z0-9_]*', $code);
            self::assertStringContainsString('realpath', $code);
        }
    }

    // --- (4) Theme degrade / setup contract ----------------------------

    public function testDegradeGateWithholdsCoreDependentServices(): void
    {
        // Core version constant is not defined in unit context.
        self::assertFalse(\JaamStore\Bootstrap::core_available());
        $ran = false;
        $result = \JaamStore\Bootstrap::register_core_dependent_service(
            'unit-probe',
            static function () use (&$ran): void {
                $ran = true;
            }
        );
        self::assertFalse($result);
        self::assertFalse($ran, 'registrar must not run in degrade mode');
        self::assertContains('unit-probe', \JaamStore\Bootstrap::gated_services());
        // Header constraint evaluation (extra-header value).
        self::assertTrue(\JaamStore\Bootstrap::core_version_compatible('1.0.0'));
        self::assertFalse(\JaamStore\Bootstrap::core_version_compatible('2.0.0'));
        self::assertFalse(\JaamStore\Bootstrap::core_version_compatible('0.9.0'));
    }

    public function testDegradeNoticeVisibilityConsistentCapabilities(): void
    {
        $GLOBALS['jaam_a_caps'] = ['read'];
        self::assertFalse(\JaamStore\Bootstrap::can_see_degrade_notices());
        foreach (['activate_plugins', 'manage_woocommerce', 'jaam_manage_storefront'] as $cap) {
            $GLOBALS['jaam_a_caps'] = [$cap];
            self::assertTrue(\JaamStore\Bootstrap::can_see_degrade_notices(), $cap);
        }
        // Core uses the same capability list.
        $core = (string) file_get_contents($this->coreMain);
        foreach (\JaamStore\Bootstrap::NOTICE_CAPABILITIES as $cap) {
            self::assertStringContainsString("current_user_can( '{$cap}' )", $core, $cap);
        }
    }

    public function testLanguagesDirsAndArticleCrop169(): void
    {
        self::assertDirectoryExists($this->theme . '/languages');
        self::assertDirectoryExists($this->root . '/wp-content/plugins/jaamstore-core/languages');
        $sizes = \JaamStore\Setup\ThemeSetup::IMAGE_SIZES;
        self::assertSame([460, 260, true], $sizes['jaam-article-card']);
        self::assertSame([820, 461, true], $sizes['jaam-article-cover']);
        self::assertFalse($sizes['jaam-product-card'][2], 'product proportions kept');
    }

    public function testAuthorDateArchiveRouteIsContentAndRouteFilterValidated(): void
    {
        foreach (['is_author', 'is_date', 'is_archive'] as $flag) {
            $GLOBALS['jaam_a_route'] = [$flag => true];
            self::assertSame('content', \JaamStore\Setup\Enqueue::detectRoute(), $flag);
        }
        $GLOBALS['jaam_a_route'] = ['is_author' => true];
        $GLOBALS['jaam_a_filters'] = ['jaamstore_css_route' => 'not-a-route'];
        self::assertSame('content', \JaamStore\Setup\Enqueue::detectRoute(), 'invalid route falls back');
        $GLOBALS['jaam_a_filters'] = ['jaamstore_css_route' => 'orders'];
        self::assertSame('orders', \JaamStore\Setup\Enqueue::detectRoute(), 'valid route honoured');
    }

    public function testWpBlockEditBlockedAndSiteEditorMessageHasNoPanelPromise(): void
    {
        $c = \JaamStore\Setup\ClassicMode::class;
        self::assertTrue($c::is_blocked_admin_screen('site-editor.php', '', ''));
        self::assertTrue($c::is_blocked_admin_screen('edit.php', 'wp_block', ''));
        self::assertTrue($c::is_blocked_admin_screen('post-new.php', 'wp_template', ''));
        self::assertTrue($c::is_blocked_admin_screen('post.php', '', 'wp_block'));
        self::assertTrue($c::is_blocked_admin_screen('post.php', '', 'wp_template_part'));
        self::assertFalse($c::is_blocked_admin_screen('post.php', '', 'post'));
        self::assertFalse($c::is_blocked_admin_screen('edit.php', 'product', ''));
        $code = (string) file_get_contents($this->theme . '/inc/Setup/ClassicMode.php');
        self::assertStringNotContainsString('پنل جم استور انجام می‌شود', $code);
    }

    public function testTinyMceTableButtonAndPlugin(): void
    {
        $buttons = \JaamStore\Setup\ClassicMode::toolbar_row_two(['formatselect']);
        foreach (['table', 'bullist', 'numlist', 'formatselect', 'forecolor', 'pastetext'] as $button) {
            self::assertContains($button, $buttons, $button);
        }
        $plugins = \JaamStore\Setup\ClassicMode::tinymce_external_plugins([]);
        self::assertArrayHasKey('jaamtable', $plugins);
        // Fix round 3 (WP-woo #10): cache-busted with ?ver=filemtime.
        self::assertMatchesRegularExpression(
            '#/assets/js/tinymce-table\.js\?ver=\d+$#',
            $plugins['jaamtable']
        );
        $js = (string) file_get_contents($this->theme . '/assets/js/tinymce-table.js');
        self::assertStringContainsString("PluginManager.add('jaamtable'", $js);
        self::assertStringContainsString("addButton('table'", $js);
        $init = \JaamStore\Setup\ClassicMode::tinymce_init([]);
        self::assertFalse($init['wordpress_adv_hidden']);
        self::assertSame('rtl', $init['directionality']);
    }

    // --- (5) Enqueue contract ------------------------------------------

    public function testModuleRegistryAndTagReplacement(): void
    {
        $e = \JaamStore\Setup\Enqueue::class;
        // Phase 5 E: main + route entries registered.
        self::assertSame('assets/js/main.js', $e::moduleEntries()['jaamstore-main']);
        self::assertSame('assets/js/product-card.js',
            $e::moduleEntries()['jaamstore-product-card']);
        self::assertCount(14, $e::moduleEntries()); // +compare/tray/picker/orders (phase 6)
        self::assertSame('assets/js/compare.js',
            $e::moduleEntries()['jaamstore-compare']);
        self::assertSame('assets/js/orders.js',
            $e::moduleEntries()['jaamstore-orders']);
        $tag = '<script src="https://example.test/main.js" defer></script>';
        $out = $e::module_tag($tag, 'jaamstore-main', 'x');
        self::assertSame(1, substr_count($out, 'type="module"'));
        // Existing type is replaced, never duplicated.
        $typed = '<script type="text/javascript" src="https://example.test/main.js"></script>';
        $out2 = $e::module_tag($typed, 'jaamstore-main', 'x');
        self::assertSame(1, substr_count($out2, 'type='));
        self::assertStringContainsString('type="module"', $out2);
        self::assertStringNotContainsString('text/javascript', $out2);
        // Non-module handles untouched; runtime module entries tagged.
        self::assertSame($tag, $e::module_tag($tag, 'jquery', 'x'));
        $e::registerModuleHandle('jaamstore-route-entry');
        self::assertStringContainsString(
            'type="module"',
            $e::module_tag($tag, 'jaamstore-route-entry', 'x')
        );
        // Invalid registry entries are dropped.
        $GLOBALS['jaam_a_filters'] = ['jaamstore_module_entries' => [
            'ok-entry' => 'assets/js/ok.js',
            'Bad Handle' => 'assets/js/bad.js',
            'escape' => '../outside.js',
            'wrong-ext' => 'assets/css/x.css',
        ]];
        self::assertSame(['ok-entry' => 'assets/js/ok.js'], $e::moduleEntries());
    }

    public function testAssetEntryValidationHandlesAndContainment(): void
    {
        $e = \JaamStore\Setup\Enqueue::class;
        // Same filename in two folders: no handle collision.
        $a = $e::validateAssetEntry('assets/js/ui/modal.js', 'js');
        $b = $e::validateAssetEntry('assets/js/modal.js', 'js');
        self::assertNotSame($a['handle'], $b['handle']);
        // Registry path keeps the registry handle and module flag.
        $main = $e::validateAssetEntry('assets/js/main.js', 'js');
        self::assertSame('jaamstore-main', $main['handle']);
        self::assertTrue($main['module']);
        // Explicit handle/module/deps honoured.
        $explicit = $e::validateAssetEntry(
            ['handle' => 'route-shop', 'path' => 'assets/js/shop.js',
             'module' => true, 'deps' => ['jquery', 'Bad Dep']],
            'js'
        );
        self::assertSame('route-shop', $explicit['handle']);
        self::assertTrue($explicit['module']);
        self::assertSame(['jquery'], $explicit['deps']);
        // Traversal / URL / wrong extension / bad handle rejected.
        foreach (['../secret.js', 'assets/../../secret.js',
                  'https://evil.test/x.js', '//evil.test/x.js',
                  'assets/js/x.css', ''] as $bad) {
            self::assertNull($e::validateAssetEntry($bad, 'js'), $bad);
        }
        self::assertNull($e::validateAssetEntry(
            ['handle' => 'Bad Handle', 'path' => 'assets/js/x.js'],
            'js'
        ));
        self::assertNull($e::containedRelativePath('assets\\..\\secret.css', 'css'));
        self::assertSame(
            'assets/css/tokens.css',
            $e::containedRelativePath('/assets/css/tokens.css', 'css')
        );
    }

    // --- (6) T09 lint + T13 matrix automation share --------------------

    public function testOrderAccessLintT09(): void
    {
        // Theme: no order access, no compatibility declaration, no
        // direct DB access at all (presentation only).
        $themeForbidden = ['wc_get_order', 'WC_Order', 'declare_compatibility',
                           'register_rest_route', '$wpdb'];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->theme, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach ($themeForbidden as $needle) {
                self::assertStringNotContainsString($needle, $code, $file->getPathname());
            }
        }
        // Core src/: order data only through the WooCommerce API —
        // no direct order-table / posts-table order queries.
        $coreSrc = $this->root . '/wp-content/plugins/jaamstore-core/src';
        $coreForbidden = ['wc_orders', 'wc_order_addresses', 'wc_order_operational_data',
                          "post_type = 'shop_order'", 'post_type="shop_order"',
                          "post_type = \"shop_order\""];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($coreSrc, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach ($coreForbidden as $needle) {
                self::assertStringNotContainsString($needle, $code, $file->getPathname());
            }
        }
    }

    public function testZeroGutenbergMatrixAutomationShareT13(): void
    {
        // Rows 1-3,5: filters (asserted in detail above).
        \JaamStore\Setup\ClassicMode::register();
        \JaamStore\Setup\ClassicMode::register_admin();
        // Row 4/5: menus hidden + direct access blocked.
        \JaamStore\Setup\ClassicMode::hide_block_menus();
        self::assertContains('themes.php:site-editor.php', $GLOBALS['jaam_a_removed_menus']);
        self::assertContains('edit.php?post_type=wp_block', $GLOBALS['jaam_a_removed_menus']);
        self::assertContains('edit.php?post_type=wp_template', $GLOBALS['jaam_a_removed_menus']);
        // Row 6: block-directory suggestions removed.
        $removedTags = array_column($GLOBALS['jaam_a_removed'], 0);
        self::assertContains('enqueue_block_editor_assets', $removedTags);
        // Row 7/8: dequeue lists + classic template enforcement.
        self::assertContains('wp-block-library', \JaamStore\Setup\Enqueue::DEQUEUE_STYLES);
        self::assertFileExists($this->theme . '/woo-classic.php');
        // Row 9: legacy block content still renders via the_content in
        // the fallback template (readable, no block assets).
        $index = (string) file_get_contents($this->theme . '/index.php');
        self::assertStringContainsString('the_content()', $index);
        // Theme shape: no block theme files, no block supports.
        self::assertFileDoesNotExist($this->theme . '/theme.json');
        \JaamStore\Setup\ThemeSetup::setup();
        foreach (['block-templates', 'block-template-parts', 'wp-block-styles',
                  'editor-styles', 'responsive-embeds',
                  'customize-selective-refresh-widgets'] as $support) {
            self::assertArrayNotHasKey($support, $GLOBALS['jaam_a_supports'] ?? [], $support);
        }
        self::assertSame(
            ['desktop_bar', 'footer_quick', 'footer_service', 'mobile_shortcuts'],
            array_keys($GLOBALS['jaam_a_menus'] ?? [])
        );
    }
}
