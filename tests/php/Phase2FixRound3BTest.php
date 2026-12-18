<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metaboxes;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStore\Setup\PreviewDocument;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceDraft;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\ShopManagerRole;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 3 (B): theme panel/JS — capability truth
 * from CapabilityMatrix (fail-closed unknown tab), read-only
 * repeater markup, draft honesty shapes, preview hero
 * image+link, icon visual preview, onboarding early ticks,
 * held single-row reject, lazy tabs/gallery, per-variation
 * confirm reasons.
 */

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/ShopManagerRole.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceDraft.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/BulkPriceEditor.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceBatchStore.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/InMemoryPriceBatchStore.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/HeldPriceEscalation.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/BulkPriceBatch.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php',
    '/wp-content/themes/jaamstore/inc/UI/Icons.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metaboxes.php',
    '/wp-content/themes/jaamstore/inc/Setup/PreviewDocument.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound3BTest extends TestCase
{
    /** @var array<string,mixed> globals saved for tearDown */
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        // Save + pin every leaked-state global (r10 QA seeds
        // 555/99: a leaked current-user id made the price
        // result transient read another user's key).
        $this->savedGlobals = [];
        foreach (['jaam_panel_test_caps', 'jaam_c_test_caps',
                  'jaam_a_caps', 'jaam_b_user_id',
                  'jaam_c_test_user_id', 'jaam_r8b_user_id',
                  'jaam_test_transients', 'jaam_test_options'] as $key) {
            $this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
            $this->savedGlobals['__has_' . $key] =
                array_key_exists($key, $GLOBALS);
        }
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_c_test_user_id'] = 0;
        $GLOBALS['jaam_r8b_user_id'] = 0;
        foreach (array_keys((array) ($GLOBALS['jaam_test_transients'] ?? [])) as $key) {
            if (str_starts_with((string) $key, 'jaam_price_result_')
                || str_starts_with((string) $key, 'jaam_audit_rl_')) {
                unset($GLOBALS['jaam_test_transients'][$key]);
            }
        }
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        // Lock every cap global whichever current_user_can stub
        // loaded first reads (r8 E, seed 123: a leaked
        // jaam_a_caps manage_options made the readonly repeater
        // render editable).
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        delete_option('jaam_attr_map_reviewed_at');
        delete_option('jaam_sku_health_ok');
        foreach ($this->savedGlobals as $key => $value) {
            if (str_starts_with($key, '__has_')) {
                continue;
            }
            if (empty($this->savedGlobals['__has_' . $key])) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
    }

    private function renderPanel(array $extra = []): string
    {
        return Panel::renderHtml(array_merge([
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [],
            'corrupt' => [],
            'revision_token' => 'token-1',
            'nonce' => 'nonce',
            'preview_nonce' => 'pnonce',
            'preview_url' => 'https://example.test/?jaam_preview=1',
            'site_url' => 'https://example.test/',
            'caps' => ['manage_options'],
            'revisions' => [],
            'onboarding' => Panel::onboardingItems(['core_active' => true]),
        ], $extra));
    }

    public function testThemeDerivesTabCapsFromCapabilityMatrix(): void
    {
        foreach (CapabilityMatrix::tabActions() as $tab => $action) {
            self::assertSame(
                CapabilityMatrix::tabSaveCapability($tab),
                Panel::tabSaveCapability($tab),
                $tab
            );
        }
        // Shop schema save is storefront, not the old fallback
        // jaam_edit_prices; orders save is admin-only.
        self::assertSame('jaam_manage_storefront', Panel::tabSaveCapability('shop'));
        self::assertSame('manage_options', Panel::tabSaveCapability('orders'));
        // Unknown tab fails closed for everyone, admin included.
        self::assertSame('manage_options', Panel::tabSaveCapability('nope'));
        self::assertFalse(Panel::canSaveTab('nope', ['manage_options']));
        self::assertFalse(Panel::canSaveTab('6', ['manage_options']));
        self::assertTrue(Panel::canSaveTab('shop', ['jaam_manage_storefront']));
        self::assertFalse(Panel::canSaveTab('shop', ['jaam_edit_prices']));
        // Fallback tabs carry no capability truth; tabs() derives.
        foreach (CoreOptions::fallbackTabs() as $tab) {
            self::assertNull($tab['capability'], $tab['id']);
        }
        foreach (CoreOptions::tabs() as $tab) {
            self::assertSame(
                CapabilityMatrix::tabSaveCapability($tab['id']),
                $tab['capability'],
                $tab['id']
            );
        }
        // View caps derive from matrix rows.
        self::assertSame(
            ['manage_options', 'jaam_manage_storefront',
             'jaam_edit_prices', 'jaam_manage_orders'],
            Panel::viewCapabilities()
        );
    }

    public function testReadonlyRepeaterMarkupCarriesGuard(): void
    {
        $GLOBALS['jaam_panel_test_caps'] = ['jaam_manage_storefront'];
        $GLOBALS['jaam_c_test_caps'] = ['jaam_manage_storefront'];
        $GLOBALS['jaam_a_caps'] = ['jaam_manage_storefront'];
        $html = FieldRenderer::render([
            'key' => 'notification_recipients', 'type' => 'repeater',
            'label' => 'گیرنده‌های اعلان', 'tab' => 'orders',
            'capability' => 'manage_options', 'max_items' => 5,
            'subfields' => [['key' => 'email', 'type' => 'email', 'label' => 'ایمیل']],
        ], [['email' => 'a@example.com'], ['email' => 'b@example.com']]);
        self::assertStringContainsString('data-jaam-repeater data-jaam-readonly="1"', $html);
        self::assertMatchesRegularExpression(
            '/data-jaam-repeater-add data-jaam-error-target data-jaam-readonly="1" disabled/',
            $html
        );
        foreach (['drag', 'up', 'down', 'remove'] as $tool) {
            self::assertStringContainsString(
                'data-jaam-repeater-' . $tool . ' data-jaam-readonly="1" disabled',
                $html,
                $tool
            );
        }
        // Editable repeater has no readonly guard.
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $editable = FieldRenderer::render([
            'key' => 'hero_slides', 'type' => 'repeater', 'label' => 'اسلاید',
            'tab' => 'home', 'max_items' => 6,
            'subfields' => [['key' => 'title', 'type' => 'string', 'label' => 'عنوان']],
        ], [['title' => 'x']]);
        self::assertStringNotContainsString('data-jaam-readonly', $editable);
    }

    public function testDraftAutosaveResponseHonestAndEmptyNeverOverwrites(): void
    {
        $ok = PricingHooks::draftAutosaveResponse(true, 3);
        self::assertTrue($ok['ok']);
        self::assertSame(200, $ok['status']);
        self::assertSame(3, $ok['body']['rows']);
        $empty = PricingHooks::draftAutosaveResponse(false, 0);
        self::assertFalse($empty['ok']);
        self::assertSame(422, $empty['status']);
        self::assertSame('draft_empty', $empty['body']['code']);
        $failed = PricingHooks::draftAutosaveResponse(false, 2);
        self::assertSame('draft_save_failed', $failed['body']['code']);

        $stored = ['changes' => [1 => ['regular_price' => 5]], 'saved_at' => 100];
        $draft = new PriceDraft(
            static fn () => $stored,
            static function ($uid, $value) use (&$stored): bool {
                $stored = $value;
                return true;
            },
            static fn () => 200
        );
        self::assertFalse($draft->autosave(1, []));
        self::assertSame(5, $stored['changes'][1]['regular_price']);
    }

    public function testPreviewHeroImageAndLinkDestination(): void
    {
        $html = PreviewDocument::renderHtml([
            'brand_name' => 'جم استور',
            'megamenu_groups' => [[
                'title' => 'گوشی', 'view_all_url' => 'https://example.test/cat/phones',
                'columns' => [['title' => 'برند', 'links' => [
                    ['label' => 'آیفون', 'url' => 'https://example.test/iphone'],
                ]]],
            ]],
            'hero_slides' => [[
                'title' => 'فروش ویژه', 'subtitle' => 'امروز',
                'button_text' => 'خرید', 'url' => 'https://example.test/sale',
                'image' => ['id' => 0, 'preset' => 'store/orange.webp', 'alt' => 'گوشی نارنجی'],
            ], [
                'title' => 'بدون تصویر', 'subtitle' => '', 'button_text' => '',
                'url' => '', 'image' => ['id' => 0, 'preset' => '', 'alt' => ''],
            ]],
            'home_sections' => [['key' => 'hero', 'enabled' => true]],
        ], 'nonce-1', '');
        self::assertStringContainsString('jaam-preview-hero-image', $html);
        self::assertStringContainsString('/assets/images/store/orange.webp', $html);
        self::assertStringContainsString('alt="گوشی نارنجی"', $html);
        self::assertStringContainsString('https://example.test/sale', $html);
        self::assertStringContainsString('https://example.test/iphone', $html);
        self::assertStringContainsString('https://example.test/cat/phones', $html);
        self::assertStringContainsString('مقصد لینک: تنظیم نشده', $html);
        self::assertStringContainsString('تصویر هیرو انتخاب نشده است', $html);
        // Live script renders image + destination too.
        self::assertStringContainsString('jaam-preview-hero-image', $html);
        self::assertStringContainsString('function dest(url)', $html);
        self::assertStringContainsString('img.preset', $html);
    }

    public function testIconVisualPreviewAndSharedTemplate(): void
    {
        $html = FieldRenderer::render([
            'key' => 'icon', 'type' => 'string', 'label' => 'آیکون', 'tab' => 'home',
        ], 'truck');
        self::assertStringContainsString('data-jaam-icon-select', $html);
        self::assertStringContainsString('data-jaam-icon-preview', $html);
        self::assertStringContainsString('<svg', $html);
        $template = FieldRenderer::iconTemplate();
        self::assertStringContainsString('data-jaam-icon-template', $template);
        self::assertStringContainsString('data-jaam-icon-svg="truck"', $template);
        // Panel ships both shared templates exactly once.
        $panel = $this->renderPanel();
        self::assertSame(1, substr_count($panel, 'data-jaam-icon-template'));
        self::assertSame(1, substr_count($panel, 'data-jaam-studio-template'));
    }

    public function testOnboardingNoEarlyTicksAttrAndSku(): void
    {
        delete_option('jaam_attr_map_reviewed_at');
        delete_option('jaam_sku_health_ok');
        $ctx = Panel::onboardingContext([]);
        self::assertNull($ctx['attribute_map']);
        self::assertNull($ctx['sku_health']);
        // Core filler must not live-scan a tick either.
        $filled = ShopManagerRole::fillOnboardingContext($ctx, []);
        self::assertNull($filled['sku_health']);
        update_option('jaam_sku_health_ok', 1, false);
        $filled = ShopManagerRole::fillOnboardingContext($ctx, []);
        self::assertTrue($filled['sku_health']);
        update_option('jaam_attr_map_reviewed_at', time(), false);
        self::assertTrue(Panel::onboardingContext([])['attribute_map']);
    }

    public function testHeldSingleRowReject(): void
    {
        $store = new InMemoryPriceBatchStore();
        $audits = [];
        $batch = new BulkPriceBatch($store, static fn () => 1000,
            static function ($event) use (&$audits): bool {
                $audits[] = $event;
                return true;
            });
        $issued = $batch->createPreview(['rows' => [
            ['id' => 11, 'status' => 'changed', 'expected_regular' => 100,
             'new_regular' => 99, 'expected_sale' => null, 'new_sale' => null,
             'expected_stock_status' => 'instock', 'new_stock_status' => 'instock'],
            ['id' => 12, 'status' => 'held', 'expected_regular' => 100,
             'new_regular' => 50, 'expected_sale' => null, 'new_sale' => null,
             'expected_stock_status' => 'instock', 'new_stock_status' => 'instock'],
            ['id' => 13, 'status' => 'held', 'expected_regular' => 200,
             'new_regular' => 90, 'expected_sale' => null, 'new_sale' => null,
             'expected_stock_status' => 'instock', 'new_stock_status' => 'instock'],
        ], 'counts' => []], 7);
        $current = static fn (int $id): array => [
            'regular_price' => 11 === $id ? 100 : (12 === $id ? 100 : 200),
            'sale_price' => null, 'stock_status' => 'instock',
        ];
        $applied = $batch->apply($issued['batch_id'], $issued['token'], 7,
            $current, static fn () => true);
        self::assertTrue($applied['ok']);
        self::assertSame([12, 13], $applied['held']);

        $rejected = $batch->rejectHeldRow($issued['batch_id'], 12, 1);
        self::assertTrue($rejected['ok']);
        self::assertSame(1, $rejected['held_remaining']);
        self::assertContains('price_held_rejected', $audits);
        // Queue now holds only the other row; re-reject fails.
        $queue = $batch->heldRows();
        self::assertCount(1, $queue);
        self::assertSame(13, (int) $queue[0]['id']);
        self::assertFalse($batch->rejectHeldRow($issued['batch_id'], 12, 1)['ok']);
        self::assertFalse($batch->rejectHeldRow('nope', 13, 1)['ok']);

        // Panel queue renders a per-row reject form for admins only.
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true,
            [['id' => 13, 'batch_id' => $issued['batch_id'], 'title' => 'گوشی',
              'expected_regular' => 200, 'new_regular' => 90,
              'percent_regular' => -55.0, 'age_seconds' => 3600, 'overdue' => false]]
        );
        self::assertStringContainsString('value="jaam_price_held_reject"', $html);
        self::assertStringContainsString('name="product_id" value="13"', $html);
        self::assertStringContainsString('رد این ردیف', $html);
        $seller = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], false,
            [['id' => 13, 'batch_id' => 'b', 'title' => 'گوشی',
              'expected_regular' => 200, 'new_regular' => 90,
              'percent_regular' => -55.0, 'age_seconds' => 3600, 'overdue' => false]]
        );
        self::assertStringNotContainsString('jaam_price_held_reject', $seller);
    }

    public function testLazyTabsAndGalleryReducePanelWeight(): void
    {
        $eager = $this->renderPanel();
        $lazy = $this->renderPanel(['lazy_tabs' => true]);
        // Only the first tab ships its form; others are placeholders.
        self::assertSame(1, substr_count($lazy, 'data-jaam-tab-form='));
        self::assertGreaterThan(1, substr_count($eager, 'data-jaam-tab-form='));
        foreach (['contact', 'header', 'home', 'shop', 'orders', 'tools'] as $tab) {
            self::assertStringContainsString('data-jaam-lazy-tab="' . $tab . '"', $lazy);
            self::assertStringContainsString('data-jaam-lazy-tab-load="' . $tab . '"', $lazy);
        }
        self::assertLessThan(strlen($eager), strlen($lazy));
        // Search index still covers lazy-tab fields.
        self::assertStringContainsString('data-jaam-search-index', $lazy);
        self::assertStringContainsString('"tab":"home"', $lazy);
        // Gallery: no per-field thumb DOM in either render.
        // Fix round 4 E: shared templates defer off the lazy
        // initial HTML into the lazy tab payload that needs
        // them (eager identity has no studio/icon field), so
        // the lazy render carries zero template items and the
        // eager render carries the shared template once.
        self::assertSame(0, substr_count($lazy, 'jaam-studio-item'),
            'templates deferred to lazy tab payload');
        self::assertSame(34, substr_count($eager, 'jaam-studio-item'),
            'shared template only, no per-field gallery DOM');
        self::assertSame(34, substr_count($eager, 'data-jaam-preset>'));
    }

    public function testVariationConfirmPerVariationReasons(): void
    {
        ob_start();
        Metaboxes::renderVariationPriceConfirm(0, null, (object) ['ID' => 42]);
        Metaboxes::renderVariationPriceConfirm(1, null, (object) ['ID' => 43]);
        Metaboxes::renderVariationPriceConfirm(2, null, (object) ['ID' => 0]);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('name="jaam_price_second_confirm_variation[42]"', $html);
        self::assertStringContainsString('name="jaam_price_change_reason_variation[43]"', $html);
        self::assertStringContainsString('name="jaam_price_second_confirm_variation[new_2]"', $html);
        self::assertStringNotContainsString('name="jaam_price_second_confirm"', $html);

        $post = [
            'jaam_price_second_confirm_variation' => [42 => '1'],
            'jaam_price_change_reason_variation' => [
                42 => 'دلیل چهل‌ودو', 43 => 'دلیل چهل‌وسه',
            ],
            'jaam_price_second_confirm' => '1',
            'jaam_price_change_reason' => 'دلیل کلی',
        ];
        $a = PricingHooks::variationConfirmSource($post, 42, 0);
        self::assertSame('1', $a['jaam_price_second_confirm']);
        self::assertSame('دلیل چهل‌ودو', $a['jaam_price_change_reason']);
        // Variation 43 has a reason but NO confirm of its own:
        // the top-level/other variation confirm must not leak.
        $b = PricingHooks::variationConfirmSource($post, 43, 1);
        self::assertSame('', $b['jaam_price_second_confirm']);
        self::assertSame('دلیل چهل‌وسه', $b['jaam_price_change_reason']);
        // Unknown variation falls back to the top-level pair.
        $c = PricingHooks::variationConfirmSource($post, 99, 5);
        self::assertSame('دلیل کلی', $c['jaam_price_change_reason']);
    }

    public function testPriceResultKindAndDraftSavedNotEager(): void
    {
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], ['kind' => 'draft_saved', 'ok' => true]
        );
        self::assertStringContainsString(
            'data-jaam-price-result-kind="draft_saved"', $html);
        if (function_exists('set_transient')) {
            set_transient('jaam_price_result_0',
                ['kind' => 'draft_saved', 'ok' => true], 600);
            self::assertFalse(PriceEditor::shouldRenderEagerly());
            set_transient('jaam_price_result_0',
                ['kind' => 'preview', 'preview' => []], 600);
            self::assertTrue(PriceEditor::shouldRenderEagerly());
            delete_transient('jaam_price_result_0');
        }
    }
}
