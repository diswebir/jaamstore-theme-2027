<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\NotificationsTab;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStore\Setup\PreviewDocument;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 panel (builder B): schema-driven tab rendering, escaping,
 * capability matrix, nonce guard, degrade without core, tab5/tab6
 * slots for agent D, tools + onboarding rendering. Core domain is
 * replaced through CoreOptions' test seam — no fake core classes, so
 * this suite stays valid when agent A's core lands.
 */

require_once __DIR__ . '/wp-stubs.php';

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        $caps = array_merge($GLOBALS['jaam_a_caps'] ?? [], $GLOBALS['jaam_panel_test_caps'] ?? []);
        return in_array($capability, $caps, true);
    }
}
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_panel_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_panel_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('do_action')) {
    function do_action(string $tag, ...$args): void
    {
        $GLOBALS['jaam_a_did_action'][] = $tag;
        $GLOBALS['jaam_panel_test_actions'][] = $tag;
        if ('jaam_panel_tab5_extra' === $tag) {
            echo '<div data-test-tab5-slot></div>';
        }
    }
}
if (!function_exists('add_menu_page')) {
    function add_menu_page(...$args): string
    {
        $GLOBALS['jaam_panel_test_menu'] = $args;
        return 'toplevel_page_jaamstore-panel';
    }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce(string $action): string
    {
        return 'nonce-' . $action;
    }
}
if (!function_exists('check_ajax_referer')) {
    function check_ajax_referer(string $action, $queryArg = false, bool $die = true)
    {
        $given = $_REQUEST['_wpnonce'] ?? '';
        return 'nonce-' . $action === $given ? 1 : false;
    }
}
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('home_url')) {
    function home_url(string $path = ''): string
    {
        return 'https://example.test' . $path;
    }
}
if (!function_exists('get_template_directory')) {
    function get_template_directory(): string
    {
        return dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
    }
}
if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri(): string
    {
        return 'https://example.test/wp-content/themes/jaamstore';
    }
}
if (!function_exists('wp_enqueue_media')) {
    function wp_enqueue_media(): void
    {
        $GLOBALS['jaam_panel_test_media'] = true;
    }
}
if (!function_exists('wp_localize_script')) {
    function wp_localize_script(string $handle, string $name, array $data): bool
    {
        $GLOBALS['jaam_panel_test_localized'][$handle] = [$name, $data];
        return true;
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $text): string
    {
        return trim(strip_tags($text));
    }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return is_array($value) ? array_map('wp_unslash', $value) : stripslashes((string) $value);
    }
}
if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(['success' => true, 'status' => $status, 'data' => $data]));
    }
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(['success' => false, 'status' => $status, 'data' => $data]));
    }
}

require_once dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/src/Support/ProductSearch.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/Panel.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/NotificationsTab.php';
require_once dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Setup/PreviewDocument.php';

final class Phase2PanelTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_panel_test_actions'] = [];
        $GLOBALS['jaam_a_did_action'] = [];
        $_POST = [];
        $_REQUEST = [];
        CoreOptions::setDoubleForTests($this->coreDouble());
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        $_POST = [];
        $_REQUEST = [];
    }

    /** @return array<string,callable> */
    private function coreDouble(): array
    {
        return [
            'tabs' => static fn () => [
                'identity' => ['label' => 'هویت'],
                'shop' => ['label' => 'قیمت'],
                'orders' => ['label' => 'اعلان'],
            ],
            'fields' => static fn () => [
                ['key' => 'brand_name', 'type' => 'string', 'label' => 'نام برند', 'tab' => 'identity', 'max_length' => 40],
                ['key' => 'logo', 'type' => 'image', 'label' => 'لوگو', 'tab' => 'identity'],
                ['key' => 'capsules', 'type' => 'repeater', 'label' => 'کپسول جستجو', 'tab' => 'header', 'max_items' => 8,
                    'item' => ['label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 32, 'default' => '']]],
                ['key' => 'order_mode', 'type' => 'enum', 'label' => 'حالت سفارش', 'tab' => 'orders',
                    'choices' => ['inquiry', 'online'], 'sensitive' => true],
                ['key' => 'price_note', 'type' => 'string', 'label' => 'یادداشت قیمت', 'tab' => 'shop'],
            ],
            'values' => static fn () => [
                'values' => ['brand_name' => '<script>alert(1)</script>',
                    'capsules' => [['label' => 'آیفون']]],
                'corrupted' => true,
                'warnings' => [['field' => 'brand_name', 'reason' => 'invalid_type_default_used']],
                'revision_token' => 'token-1',
            ],
            'revision_token' => static fn () => 'token-1',
            'save_tab' => static fn (string $tab, array $fields, string $token) => [
                'ok' => 'token-1' === $token,
                'status' => 'token-1' === $token ? 200 : 409,
                'message' => 'token-1' === $token ? 'ذخیره شد.' : 'تعارض',
                'revision_token' => 'token-2',
                'warnings' => ['order_mode'],
            ],
            'revisions' => static fn () => [
                ['id' => 3, 'tab' => 'identity', 'user' => 'مدیر', 'created_at' => '1405-09-26', 'summary' => 'نام برند'],
            ],
            'rollback' => static fn ($id) => ['ok' => true, 'message' => 'بازگردانی شد.'],
            'export' => static fn () => ['schema_version' => 1, 'options' => []],
            'dry_run' => static fn (string $json) => [
                'ok' => true, 'apply_token' => 'apply-1',
                'diff' => ['brand_name' => ['change' => 'changed', 'before' => 'الف', 'after' => 'ب']],
            ],
            'apply' => static fn (string $token, string $json) => ['ok' => 'apply-1' === $token, 'message' => 'اعمال شد.'],
        ];
    }

    private function render(array $caps = ['manage_options']): string
    {
        $values = CoreOptions::values();
        return Panel::renderHtml([
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => $values['values'],
            'corrupt' => $values['corrupt'],
            'revision_token' => 'token-1',
            'nonce' => 'nonce-jaam_panel',
            'preview_nonce' => 'nonce-jaam_panel_preview',
            'preview_url' => 'https://example.test/?jaam_preview=1',
            'site_url' => 'https://example.test/',
            'caps' => $caps,
            'revisions' => CoreOptions::revisions(),
            'onboarding' => Panel::onboardingItems(['core_active' => true, 'brand' => false]),
        ]);
    }

    public function testAllSevenTabsRenderFromSchemaPlusFallback(): void
    {
        $html = $this->render();
        foreach (['identity', 'contact', 'header', 'home', 'shop', 'orders', 'tools'] as $slug) {
            self::assertStringContainsString('id="jaam-tab-' . $slug . '"', $html, "tab $slug");
            self::assertStringContainsString('data-jaam-tab-link="' . $slug . '"', $html);
        }
        // Panel order is schema order 1..7, not insertion order.
        self::assertLessThan(
            strpos($html, 'id="jaam-tab-contact"'),
            strpos($html, 'id="jaam-tab-identity"')
        );
        self::assertLessThan(
            strpos($html, 'id="jaam-tab-tools"'),
            strpos($html, 'id="jaam-tab-orders"')
        );
        self::assertStringContainsString('داشبورد جم استور', $html);
        self::assertStringContainsString('role="tablist"', $html);
    }

    public function testSchemaFieldsRenderAndValuesAreEscaped(): void
    {
        $html = $this->render();
        self::assertStringContainsString('name="fields[brand_name]"', $html);
        self::assertStringContainsString('data-jaam-max-length="40"', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        // Image field: wp.media picker + alt + focal point.
        self::assertStringContainsString('data-jaam-media-pick', $html);
        self::assertStringContainsString('fields[logo][alt]', $html);
        self::assertStringContainsString('fields[logo][focal_x]', $html);
        // Repeater: keyboard up/down, template, cap counter.
        self::assertStringContainsString('data-jaam-repeater-up', $html);
        self::assertStringContainsString('data-jaam-repeater-template', $html);
        self::assertStringContainsString('data-jaam-max-items="8"', $html);
    }

    public function testCorruptBannerAndOnboardingRender(): void
    {
        $html = $this->render();
        self::assertStringContainsString('بخشی از تنظیمات خوانا نبود و پیش‌فرض نشان داده شد', $html);
        self::assertStringContainsString('چک‌لیست راه‌اندازی', $html);
        self::assertStringContainsString('بررسی نشده', $html);
    }

    public function testTab5AndTab6SlotsFire(): void
    {
        $this->render();
        $actions = array_merge($GLOBALS['jaam_panel_test_actions'], $GLOBALS['jaam_a_did_action']);
        self::assertContains('jaam_panel_tab5_extra', $actions);
        self::assertContains('jaam_panel_tab6_extra', $actions);
        // Slot HTML echo depends on which do_action stub loaded first;
        // the fired-action assertions above are the contract.
    }

    public function testToolsTabHasRevisionsExportWarningAndImport(): void
    {
        $html = $this->render();
        self::assertStringContainsString('data-jaam-rollback="3"', $html);
        self::assertStringContainsString('value="jaam_panel_export"', $html);
        self::assertStringContainsString('مثل سند داخلی نگه دارید', $html);
        self::assertStringContainsString('data-jaam-import-dry-run', $html);
        self::assertStringContainsString('data-jaam-import-apply', $html);
    }

    public function testPreviewIframeContract(): void
    {
        $html = $this->render();
        self::assertStringContainsString('data-jaam-preview-frame', $html);
        self::assertStringContainsString('width="390" height="844"', $html);
        self::assertStringContainsString('data-jaam-preview-viewport="1440x900"', $html);
        self::assertStringContainsString('پیش‌نمایش', $html);
        self::assertStringContainsString('بازگشت به فرم', $html);
    }

    public function testCapabilityMatrix(): void
    {
        self::assertTrue(Panel::canView(['jaam_manage_storefront']));
        self::assertTrue(Panel::canView(['jaam_edit_prices']));
        self::assertFalse(Panel::canView(['edit_posts']));
        self::assertFalse(Panel::canView([]));
        // Seller: storefront tabs yes, tab 6 view-only, tab 7 no.
        self::assertTrue(Panel::canSaveTab('identity', ['jaam_manage_storefront']));
        self::assertFalse(Panel::canSaveTab('orders', ['jaam_manage_orders']));
        self::assertFalse(Panel::canSaveTab('tools', ['jaam_manage_storefront']));
        // Tab 5 schema = attribute mapping (storefront cap); the
        // price editor form is separately gated by jaam_edit_prices.
        self::assertTrue(Panel::canSaveTab('shop', ['jaam_manage_storefront']));
        self::assertFalse(Panel::canSaveTab('shop', ['jaam_edit_prices']));
        self::assertFalse(Panel::canSaveTab('shop', ['edit_products']));
        // Reset is admin-only even for tab savers.
        self::assertFalse(Panel::canReset(['jaam_manage_storefront', 'jaam_edit_prices']));
        self::assertTrue(Panel::canReset(['manage_options']));
        self::assertTrue(Panel::canSaveTab('orders', ['manage_options']));
    }

    public function testSensitiveFieldReadonlyAndHiddenFromSearchForSeller(): void
    {
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = ['jaam_manage_orders'];
        $field = CoreOptions::normalizeField([
            'key' => 'order_mode', 'type' => 'enum', 'label' => 'حالت سفارش', 'tab' => 'orders',
            'choices' => ['inquiry' => 'ثبت درخواست استعلامی (تماس و تأیید فروشگاه)'], 'sensitive' => true,
        ]);
        $html = FieldRenderer::render($field, 'inquiry');
        self::assertStringContainsString('disabled', $html);
        self::assertStringContainsString('data-jaam-search-hidden="1"', $html);
        self::assertStringContainsString('فقط توسط مدیر کل', $html);
        // Persian enum label, never the raw English value as label.
        self::assertStringContainsString('ثبت درخواست استعلامی', $html);
        self::assertStringNotContainsString('>inquiry<', $html);
    }

    public function testDegradeWhenCoreMissing(): void
    {
        CoreOptions::setDoubleForTests(null);
        if (!class_exists(CoreOptions::SCHEMA_CLASS) || !class_exists(CoreOptions::STORE_CLASS)) {
            self::assertFalse(CoreOptions::available());
            self::assertSame([], CoreOptions::fields());
            $result = CoreOptions::saveTab('identity', [], 'x');
            self::assertFalse($result['ok']);
            self::assertSame(503, $result['status']);
            self::assertStringContainsString('جم استور کور', $result['message']);
        }
        $html = Panel::renderHtml([
            'available' => false, 'tabs' => CoreOptions::tabs(), 'fields' => [],
            'values' => [], 'corrupt' => [], 'caps' => ['manage_options'],
            'onboarding' => Panel::onboardingItems(['core_active' => false]),
        ]);
        self::assertStringContainsString('jaam-degrade', $html);
        self::assertStringContainsString('id="jaam-tab-tools"', $html);
    }

    public function testAjaxSaveRequiresNonceAndCapability(): void
    {
        // No nonce -> nonce_expired 403.
        $_POST = ['tab' => 'identity', 'fields' => [], 'revision_token' => 'token-1'];
        try {
            Panel::ajaxSaveTab();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertFalse($payload['success']);
            self::assertSame(403, $payload['status']);
            self::assertSame('nonce_expired', $payload['data']['code']);
        }
        // Valid nonce but seller cannot save tab 6.
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = ['jaam_manage_orders'];
        $_REQUEST['_wpnonce'] = 'nonce-jaam_panel';
        $_POST = ['tab' => 'orders', 'fields' => [], 'revision_token' => 'token-1'];
        try {
            Panel::ajaxSaveTab();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame(403, $payload['status']);
            self::assertSame('forbidden', $payload['data']['code']);
        }
        // Valid nonce + admin + stale token -> CAS 409 passthrough.
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $_POST = ['tab' => 'identity', 'fields' => ['brand_name' => 'x'], 'revision_token' => 'stale'];
        try {
            Panel::ajaxSaveTab();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame(409, $payload['status']);
        }
        // Happy path returns the fresh revision token + warnings.
        $_POST = ['tab' => 'identity', 'fields' => ['brand_name' => 'x'], 'revision_token' => 'token-1'];
        try {
            Panel::ajaxSaveTab();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertTrue($payload['success']);
            self::assertSame('token-2', $payload['data']['revision_token']);
            self::assertSame(['order_mode'], $payload['data']['warnings']);
        }
    }

    public function testImportDryRunAndApplyFlow(): void
    {
        $_REQUEST['_wpnonce'] = 'nonce-jaam_panel';
        $_POST = ['import_json' => '{"brand_name":"ب"}'];
        try {
            Panel::ajaxImportDryRun();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertTrue($payload['success']);
            self::assertSame('apply-1', $payload['data']['apply_token']);
            self::assertCount(1, $payload['data']['diff']);
        }
        $_POST = ['apply_token' => '', 'import_json' => '{}'];
        try {
            Panel::ajaxImportApply();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame(409, $payload['status']);
        }
    }

    public function testMenuAndEnqueueOnlyOnOwnScreen(): void
    {
        Panel::menu();
        $menu = $GLOBALS['jaam_panel_test_menu'];
        self::assertSame('جم استور', $menu[1]);
        // 'read' menu cap + server-side view check: a manage_options
        // admin is never locked out by missing jaam_* caps.
        self::assertSame('read', $menu[2]);
        self::assertSame('jaamstore-panel', $menu[3]);
        self::assertStringStartsWith('data:image/svg+xml;base64,', $menu[5]);

        $GLOBALS['jaam_test_enqueued_scripts'] = [];
        Panel::enqueue('edit.php');
        self::assertSame([], $GLOBALS['jaam_test_enqueued_scripts']);
        Panel::enqueue('toplevel_page_jaamstore-panel');
        self::assertArrayHasKey('jaamstore-admin-panel', $GLOBALS['jaam_test_enqueued_scripts']);
        self::assertTrue($GLOBALS['jaam_panel_test_media'] ?? false);
        $config = $GLOBALS['jaam_panel_test_localized']['jaamstore-admin-panel'][1];
        self::assertSame('token-1', $config['revisionToken']);
        self::assertNotSame('', $config['nonce']);
        self::assertNotSame('', $config['previewNonce']);
    }

    public function testBootstrapRegistersPanelThroughCoreGate(): void
    {
        $bootstrap = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Bootstrap.php'
        );
        self::assertStringContainsString(
            "register_core_dependent_service('panel', [\\JaamStore\\Admin\\Panel::class, 'register'])",
            $bootstrap
        );
    }

    public function testOnboardingHas13ItemsWithLinks(): void
    {
        $items = Panel::onboardingItems([]);
        self::assertCount(13, $items);
        foreach ($items as $item) {
            self::assertNotSame('', $item['label']);
            // r4: seller item links to WP user creation with
            // Persian steps; the rest stay in-panel tab links.
            if ('seller' === $item['id']) {
                self::assertStringContainsString('user-new.php', $item['link']);
                self::assertStringContainsString('فروشنده جم استور', $item['help']);
            } else {
                self::assertStringStartsWith('#jaam-tab-', $item['link']);
            }
        }
    }

    public function testNormalizeResultShapes(): void
    {
        $bool = CoreOptions::normalizeResult(true);
        self::assertTrue($bool['ok']);
        $errors = CoreOptions::normalizeResult([
            'ok' => false, 'errors' => ['brand_name' => ['message' => 'طولانی است']],
        ]);
        self::assertSame('طولانی است', $errors['errors']['brand_name']);
        self::assertSame(422, $errors['status']);
        // Integration E: T57 428 payload survives normalisation.
        $confirm = CoreOptions::normalizeResult([
            'ok' => false, 'status' => 428,
            'code' => 'contact_confirmation_required',
            'changes' => [['field' => 'consult_mobile', 'label' => 'موبایل',
                'before' => '0912***0000', 'after' => '0913***1111', 'domain' => '']],
            'confirmation_token' => 'tok428',
        ]);
        self::assertSame(428, $confirm['status']);
        self::assertSame('tok428', $confirm['confirmation_token']);
        self::assertSame('consult_mobile', $confirm['changes'][0]['field']);
    }
    /** Phase-2 integration: T12 picker hook + search normalisation. */
    public function testItemSearchHookAndNormalize(): void
    {
        $html = FieldRenderer::render([
            'key' => 'category_id', 'type' => 'int', 'label' => 'دسته',
        ], 5);
        self::assertStringContainsString('data-jaam-item-search="category"', $html);
        $html = FieldRenderer::render([
            'key' => 'product_id', 'type' => 'int', 'label' => 'محصول',
        ], 5);
        self::assertStringContainsString('data-jaam-item-search="product"', $html);
        self::assertSame('می شود 17', Panel::normalizeFaQuery('مي‌شود ۱۷'));
        self::assertSame([], Panel::searchItems('', 'product'));
    }

    /** Phase-2 integration: T13 preview document contract. */
    public function testPreviewDocumentContract(): void
    {
        self::assertTrue(PreviewDocument::isPreviewRequest(['jaam_preview' => '1']));
        self::assertFalse(PreviewDocument::isPreviewRequest([]));
        self::assertTrue(PreviewDocument::canPreview(['jaam_manage_storefront']));
        self::assertFalse(PreviewDocument::canPreview(['read']));
        $html = PreviewDocument::renderHtml([
            'brand_name' => 'جم <b>استور</b>',
            'search_placeholder' => 'جستجو…',
            'megamenu_groups' => [['title' => 'گوشی موبایل']],
            'hero_slides' => [['title' => 'هیرو', 'subtitle' => 'زیر', 'button_text' => 'خرید']],
            'home_sections' => [['key' => 'hero', 'enabled' => true],
                ['key' => 'brands', 'enabled' => false]],
        ], 'nonce123', 'https://example.test/bundle-home.css');
        self::assertStringContainsString('tabindex="-1"', $html);
        self::assertStringNotContainsString('<b>استور</b>', $html);
        self::assertStringContainsString('nonce123', $html);
        self::assertStringContainsString('event.origin!==window.location.origin', $html);
        self::assertStringContainsString('data.nonce!==nonce', $html);
        self::assertStringContainsString('noindex', $html);
        self::assertStringNotContainsString('<li>brands</li>', $html);
    }

    /** Fix round 1: no nested forms anywhere in the panel HTML. */
    public function testNoNestedFormsAndSlotsOutsideSchemaForm(): void
    {
        $html = $this->render();
        $depth = 0;
        $maxDepth = 0;
        foreach (preg_split('/(<\/?form\b[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if (preg_match('/^<form\b/', $part)) {
                $depth++;
                $maxDepth = max($maxDepth, $depth);
            } elseif (str_starts_with($part, '</form')) {
                $depth--;
            }
        }
        self::assertSame(1, $maxDepth, 'nested <form> breaks tabs 5/6 in a real browser');
        self::assertSame(0, $depth);
        // Tab-5 slot output sits after the shop schema form closes.
        $shopForm = strpos($html, 'data-jaam-tab-form="shop"');
        $slot = strpos($html, 'data-test-tab5-slot');
        self::assertNotFalse($shopForm);
        if (false !== $slot) {
            self::assertGreaterThan(strpos($html, '</form>', $shopForm), $slot);
        }
        // Save starts dirty-gated (disabled) with capability marker.
        self::assertStringContainsString('data-jaam-save disabled', $html);
        self::assertStringContainsString('data-jaam-can-save="1"', $html);
        // Active tab state is aria-selected only (fix round 2:
        // aria-current on a tab was wrong semantics) + roving tabindex.
        self::assertStringNotContainsString('aria-current="page"', $html);
        self::assertStringContainsString('aria-selected="true"', $html);
        self::assertStringContainsString('tabindex="0"', $html);
        self::assertStringContainsString('tabindex="-1"', $html);
    }

    /** Fix round 1: one price input set, labels, pagination, empty. */
    public function testPriceEditorSingleMarkupLabelsPaginationEmpty(): void
    {
        $row = ['id' => 7, 'title' => 'گوشی تست', 'sku' => 'SKU-7', 'type' => 'simple',
            'regular_price' => 1000, 'sale_price' => null, 'stock_status' => 'instock',
            'inquiry' => false];
        $html = PriceEditor::html(
            ['rows' => [$row], 'total' => 120, 'page' => 2, 'pages' => 3],
            ['search' => 'گوشی', 'category_id' => 5, 'stock_status' => ''],
            null,
            [['id' => 5, 'name' => 'موبایل']],
            true
        );
        self::assertSame(1, substr_count($html, 'name="jaam_regular[7]"'), 'duplicate price input');
        self::assertSame(1, substr_count($html, 'name="jaam_selected[]"'));
        self::assertStringNotContainsString('jaam-price-card', $html);
        self::assertStringNotContainsString('<style>', $html);
        self::assertStringContainsString('aria-label="قیمت عادی گوشی تست"', $html);
        self::assertStringContainsString('aria-label="انتخاب گوشی تست"', $html);
        self::assertStringContainsString('scope="col"', $html);
        self::assertStringContainsString('data-jaam-price-select-all', $html);
        self::assertStringContainsString('موبایل', $html); // category select, not raw id
        self::assertStringNotContainsString('شناسه دسته', $html);
        // Pagination links preserve filter + tab hash, Persian digits.
        self::assertStringContainsString('jaam_page=3', $html);
        self::assertStringContainsString('#jaam-tab-shop', $html);
        self::assertStringContainsString('صفحه ۲ از ۳', $html);
        self::assertStringContainsString('صفحه قبل', $html);
        self::assertStringContainsString('صفحه بعد', $html);
        // Empty state, no apply form.
        $empty = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1], [], null
        );
        self::assertStringContainsString('محصولی با این فیلتر پیدا نشد', $empty);
        self::assertStringNotContainsString('jaam_price_preview', $empty);
        // Diff apply asks confirm; admin sees held override.
        $preview = ['counts' => ['changed' => 1, 'held' => 1, 'unchanged' => 0, 'invalid' => 0],
            'rows' => [['title' => 'گوشی تست', 'expected_regular' => 1000,
                'new_regular' => 2000, 'percent_regular' => 100.0, 'status' => 'held']]];
        $diff = PriceEditor::html(
            ['rows' => [$row], 'total' => 1, 'page' => 1, 'pages' => 1], [],
            ['preview' => $preview, 'batch_id' => 'pb_1', 'token' => 'tok'], [], true
        );
        self::assertStringContainsString('data-jaam-confirm-submit', $diff);
        self::assertStringContainsString('name="jaam_apply_held"', $diff);
        self::assertStringContainsString('۱ ردیف اعمال می‌شود', $diff);
        $diffSeller = PriceEditor::html(
            ['rows' => [$row], 'total' => 1, 'page' => 1, 'pages' => 1], [],
            ['preview' => $preview, 'batch_id' => 'pb_1', 'token' => 'tok'], [], false
        );
        self::assertStringNotContainsString('name="jaam_apply_held"', $diffSeller);
    }

    /** Fix round 1: single notification UI (schema form only). */
    public function testNotificationsTabHasNoSecondSettingsForm(): void
    {
        $html = NotificationsTab::html(true);
        self::assertStringNotContainsString('jaam_notifications_save', $html);
        self::assertStringNotContainsString('name="jaam_recipients"', $html);
        self::assertStringNotContainsString('name="jaam_subject"', $html);
        self::assertStringNotContainsString('name="jaam_body"', $html);
        self::assertStringContainsString('jaam_notifications_test', $html);
        self::assertStringContainsString('{tracking_last4}', $html);
        self::assertStringContainsString('data-jaam-confirm-submit', $html);
        $seller = NotificationsTab::html(false);
        self::assertStringContainsString('disabled', $seller);
        self::assertStringContainsString('فقط با مدیر کل', $seller);
    }

    /** Fix round 1: fa enum labels, hints, textarea, readonly, aria. */
    public function testFieldPresentationFaLabelsHintsTextarea(): void
    {
        $template = CoreOptions::normalizeField([
            'key' => 'notification_template', 'type' => 'string', 'tab' => 'orders',
            'label' => 'متن ایمیل اعلان', 'max' => 2000, 'sensitive' => true,
            'description' => 'فقط جای‌نگهدار {tracking_last4} مجاز است.',
        ]);
        $html = FieldRenderer::render($template, 'سلام {name}');
        self::assertStringContainsString('<textarea', $html);
        self::assertStringContainsString('tracking_last4', $html); // hint
        self::assertStringContainsString('id="jaam-field-notification_template-hint"', $html);

        $promo = CoreOptions::normalizeField([
            'key' => 'promo_style', 'type' => 'enum', 'label' => 'استایل پرومو',
            'choices' => ['promo-phones' => 'گوشی‌ها', 'promo-mac' => 'مک و لپ‌تاپ'],
        ], null, 'megamenu_groups');
        $html = FieldRenderer::render($promo, 'promo-phones');
        self::assertStringContainsString('>گوشی‌ها<', $html);
        self::assertStringNotContainsString('>promo-phones<', $html);

        // Unknown field: no dangling hint reference.
        $plain = CoreOptions::normalizeField([
            'key' => 'mystery_field', 'type' => 'string', 'label' => 'فیلد', 'tab' => 'identity',
        ]);
        $html = FieldRenderer::render($plain, 'x');
        self::assertStringNotContainsString('-hint', $html);
        self::assertStringContainsString('aria-describedby="jaam-field-mystery_field-error"', $html);

        // Read-only text stays focusable (readonly, not disabled).
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_manage_orders'];
        $GLOBALS['jaam_a_caps'] = ['jaam_manage_orders'];
        $subject = CoreOptions::normalizeField([
            'key' => 'notification_subject', 'type' => 'string', 'tab' => 'orders',
            'label' => 'موضوع', 'max' => 120, 'sensitive' => true,
        ]);
        $html = FieldRenderer::render($subject, 'موضوع');
        self::assertStringContainsString('readonly', $html);
        self::assertStringNotContainsString(' disabled', $html);

        // Radio/repeater groups are fieldset+legend, no label-to-div.
        $radio = CoreOptions::normalizeField([
            'key' => 'mode', 'type' => 'radio', 'label' => 'حالت',
            'choices' => ['auto' => 'خودکار (از زیردسته‌های دسته مادر)', 'manual' => 'دستی'],
        ], null, 'megamenu_groups');
        $html = FieldRenderer::render($radio, 'auto');
        self::assertStringContainsString('<fieldset', $html);
        self::assertStringContainsString('<legend>حالت</legend>', $html);
        self::assertStringContainsString('خودکار (از زیردسته‌های دسته مادر)', $html);
    }

    /** Fix round 3 integration: core schema owns hints/labels. */
    public function testCoreSchemaDescriptionsAndEnumLabelsAreSourceOfTruth(): void
    {
        $schema = 'JaamStoreCore\\Options\\OptionsSchema';
        self::assertTrue(class_exists($schema), 'core schema must load');
        $fields = $schema::fields();
        self::assertCount(61, $fields); // +order caps (phase 6 C) +spec alias/priority (phase 6 E) +order_note_enabled (phase 6 fix1)
        foreach ($fields as $field) {
            self::assertNotSame('', trim((string) ($field['description'] ?? '')), $field['key']);
            foreach (array_merge([$field], $field['subfields'] ?? []) as $node) {
                if (isset($node['subfields'])) {
                    foreach ($node['subfields'] as $sub) {
                        self::assertNotSame('', trim((string) ($sub['description'] ?? '')), $field['key']);
                    }
                }
                foreach (($node['options'] ?? $node['choices'] ?? []) as $value => $label) {
                    self::assertIsString($value, 'plain choice list in ' . $field['key']);
                    self::assertNotSame('', trim((string) $label));
                }
            }
        }
        // Theme fallback maps removed: a plain-choice fixture no
        // longer invents a Persian label in the theme.
        $plain = CoreOptions::normalizeField([
            'key' => 'order_mode', 'type' => 'enum', 'label' => 'x',
            'choices' => ['inquiry'],
        ]);
        self::assertSame(['inquiry' => 'inquiry'], $plain['options']);
        $src = (string) file_get_contents(__DIR__ . '/../../wp-content/themes/jaamstore/inc/Admin/CoreOptions.php');
        self::assertStringNotContainsString('function enumLabels', $src);
    }

    /** Fix round 1: onboarding never ticks on schema defaults. */
    public function testOnboardingTruthfulContext(): void
    {
        $defaults = [
            'brand_name' => 'جم استور', 'logo_image' => ['id' => 0],
            'order_mode' => 'inquiry', 'notification_recipients' => [],
            'megamenu_groups' => [['title' => 'گوشی موبایل']],
            'consult_mobile' => '', 'attr_brand' => '',
        ];
        $ctx = Panel::onboardingContext($defaults);
        self::assertFalse($ctx['brand']);
        self::assertFalse($ctx['contact']);
        self::assertFalse($ctx['megamenu']);
        self::assertFalse($ctx['order_mode']);
        // Fix round 3: all-empty attr_* is NOT a review until
        // the shop tab is saved (stamp); unchecked, not ticked.
        delete_option('jaam_attr_map_reviewed_at');
        $ctx = Panel::onboardingContext($defaults);
        self::assertNull($ctx['attribute_map']);

        $complete = [
            'brand_name' => 'جم استور', 'logo_image' => ['id' => 42],
            'consult_mobile' => '09120000000', 'contact_email' => 'a@b.ir',
            'store_address' => 'اصفهان',
            'attr_brand' => 'pa_brand', 'attr_storage' => 'pa_storage',
            'attr_ram' => 'pa_ram', 'attr_color' => 'pa_color',
            'megamenu_groups' => [['title' => 'گوشی', 'category_id' => 9]],
            'order_mode' => 'inquiry',
            'notification_recipients' => [['email' => 'shop@example.com']],
        ];
        update_option('jaam_attr_map_reviewed_at', time(), false);
        $ctx = Panel::onboardingContext($complete);
        delete_option('jaam_attr_map_reviewed_at');
        self::assertTrue($ctx['brand']);
        self::assertTrue($ctx['contact']);
        self::assertTrue($ctx['megamenu']);
        self::assertTrue($ctx['order_mode']);
        self::assertTrue($ctx['attribute_map']);
    }

    /** Fix round 1: tools admin-only, reset-all + system wired. */
    public function testToolsTabAdminOnlyAndWired(): void
    {
        $admin = $this->render(['manage_options']);
        self::assertStringContainsString('data-jaam-reset-all', $admin);
        self::assertStringContainsString('data-jaam-flush-rewrite', $admin);
        self::assertStringContainsString('ابزارهای سیستم', $admin);
        $seller = $this->render(['jaam_manage_storefront', 'jaam_edit_prices']);
        self::assertStringNotContainsString('data-jaam-rollback', $seller);
        self::assertStringNotContainsString('jaam_panel_export', $seller);
        self::assertStringNotContainsString('data-jaam-reset-all', $seller);
        self::assertStringContainsString('فقط با مدیر کل است', $seller);
        // Seller tab forms have no reset button at all.
        self::assertStringNotContainsString('data-jaam-reset-tab', $seller);
        self::assertStringContainsString('data-jaam-reset-tab', $admin);
    }

    /** Fix round 1: reset endpoints are manage_options-only. */
    public function testResetEndpointsRequireAdmin(): void
    {
        $_REQUEST['_wpnonce'] = 'nonce-jaam_panel';
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_manage_storefront'];
        $GLOBALS['jaam_a_caps'] = ['jaam_manage_storefront'];
        $_POST = ['tab' => 'identity', 'revision_token' => 'token-1'];
        try {
            Panel::ajaxResetTab();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame(403, $payload['status']);
            self::assertSame('forbidden', $payload['data']['code']);
        }
        try {
            Panel::ajaxResetAll();
            self::fail('expected json response');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame(403, $payload['status']);
        }
    }
}
