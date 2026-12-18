<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metaboxes;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStore\Setup\PreviewDocument;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 2 (B): panel/JS wiring — held queue, SKU and
 * draft UI, logo upload form, tools buttons, onboarding dedupe,
 * attribute/icon pickers, preview live sections, single-price
 * confirm fields, read-once result transients.
 */

require_once __DIR__ . '/wp-stubs.php';

final class Phase2FixRound2BTest extends TestCase
{
    protected function setUp(): void
    {
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
    }

    private function renderPanel(array $caps = ['manage_options'], array $extra = []): string
    {
        $values = CoreOptions::values();
        return Panel::renderHtml(array_merge([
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
            'onboarding' => Panel::onboardingItems(['core_active' => true]),
        ], $extra));
    }

    public function testLogoUploadFormAndToolsButtonsRender(): void
    {
        $html = $this->renderPanel(['manage_options', 'jaam_upload_logo_svg']);
        self::assertStringContainsString('name="action" value="jaam_logo_upload"', $html);
        self::assertStringContainsString('name="jaam_logo"', $html);
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
        self::assertStringContainsString('name="revision_token"', $html);
        foreach (['system_pages', 'clear_cache', 'rebuild_index'] as $tool) {
            self::assertStringContainsString('data-jaam-tool="' . $tool . '"', $html);
        }
        // Result notice from the read-once transient.
        $withResult = $this->renderPanel(['manage_options'], ['logo_result' => ['ok' => true]]);
        self::assertStringContainsString('لوگوی SVG بارگذاری و ذخیره شد', $withResult);
    }

    public function testOnboardingChecklistRendersOnce(): void
    {
        $html = $this->renderPanel();
        self::assertSame(count(Panel::onboardingItems(['core_active' => true])),
            substr_count($html, 'jaam-onboarding-item'));
        self::assertStringContainsString('دیدن چک‌لیست در تب ابزارها', $html);
    }

    public function testOnboardingAttrEmptyAutoPartialOpen(): void
    {
        // Fix round 3: no early tick — all-empty/all-set counts
        // only after a shop-tab save stamp; partial is open.
        delete_option('jaam_attr_map_reviewed_at');
        $empty = Panel::onboardingContext([]);
        self::assertNull($empty['attribute_map']);
        $partial = Panel::onboardingContext(['attr_brand' => 'pa_brand']);
        self::assertFalse($partial['attribute_map']);
        $full = Panel::onboardingContext([
            'attr_brand' => 'pa_brand', 'attr_storage' => 'pa_storage',
            'attr_ram' => 'pa_ram', 'attr_color' => 'pa_color',
        ]);
        self::assertNull($full['attribute_map']);
        update_option('jaam_attr_map_reviewed_at', time(), false);
        self::assertTrue(Panel::onboardingContext([])['attribute_map']);
        self::assertTrue(Panel::onboardingContext([
            'attr_brand' => 'pa_brand', 'attr_storage' => 'pa_storage',
            'attr_ram' => 'pa_ram', 'attr_color' => 'pa_color',
        ])['attribute_map']);
        // Partial stays open even with the stamp.
        self::assertFalse(Panel::onboardingContext(
            ['attr_brand' => 'pa_brand'])['attribute_map']);
        delete_option('jaam_attr_map_reviewed_at');
    }

    public function testAttributeAndIconPickersAreSelects(): void
    {
        $attr = FieldRenderer::render([
            'key' => 'attr_brand', 'type' => 'string', 'label' => 'ویژگی برند',
            'format' => 'attr_slug', 'name' => 'fields[attr_brand]',
        ], 'pa_custom');
        self::assertStringContainsString('<select', $attr);
        self::assertStringContainsString('تشخیص خودکار (خالی)', $attr);
        self::assertStringContainsString('value="pa_custom" selected', $attr);

        $icon = FieldRenderer::render([
            'key' => 'icon', 'type' => 'string', 'label' => 'آیکون',
            'name' => 'fields[icon]',
        ], 'smartphone');
        self::assertStringContainsString('<select', $icon);
        self::assertStringContainsString('بدون آیکون (خالی)', $icon);
        self::assertStringContainsString('value="smartphone" selected', $icon);
    }

    public function testHeldQueueSkuDraftAndPercentUi(): void
    {
        $page = ['rows' => [[
            'id' => 7, 'title' => 'گوشی تست', 'sku' => 'SKU-7', 'type' => 'simple',
            'regular_price' => 1000, 'sale_price' => null,
            'stock_status' => 'instock', 'inquiry' => false,
        ]], 'total' => 1, 'page' => 1, 'pages' => 1];
        $held = [[
            'id' => 7, 'title' => 'گوشی تست', 'batch_id' => 'batch-1',
            'expected_regular' => 1000, 'new_regular' => 2000,
            'percent_regular' => 100.0, 'age_seconds' => 90000, 'overdue' => true,
        ]];
        $html = PriceEditor::html($page, [], null, [], true, $held);
        self::assertStringContainsString('قیمت در انتظار تصمیم', $html);
        self::assertStringContainsString('سن انتظار', $html);
        self::assertStringContainsString('از مهلت تصمیم گذشته است', $html);
        self::assertStringContainsString('value="jaam_price_held_child"', $html);
        self::assertStringContainsString('value="jaam_price_sku_report"', $html);
        self::assertStringContainsString('value="jaam_price_draft_recover"', $html);
        self::assertStringContainsString('data-jaam-draft-nonce=', $html);
        self::assertStringContainsString('data-jaam-price-draft-status', $html);
        self::assertStringContainsString('placeholder="مثلاً ۵ یا ۵-"', $html); // r4 Persian placeholder
        self::assertStringNotContainsString('e.g.', $html);
        self::assertStringContainsString('<summary class="jaam-touch">', $html);

        // Seller sees the queue but no decision form.
        $seller = PriceEditor::html($page, [], null, [], false, $held);
        self::assertStringContainsString('تصمیم این ردیف‌ها با مدیر کل است', $seller);
        self::assertStringNotContainsString('value="jaam_price_held_child"', $seller);
    }

    public function testSkuAndDraftResultRendering(): void
    {
        $page = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        $sku = PriceEditor::html($page, [], [
            'kind' => 'sku_report',
            'report' => ['total' => 3, 'missing' => [['id' => 1]],
                'duplicates' => [], 'invalid' => [],
                'fix_list' => [['title' => 'الف', 'issue' => 'missing_sku', 'sku' => '']]],
        ]);
        self::assertStringContainsString('گزارش سلامت SKU', $sku);
        self::assertStringContainsString('SKU ندارد', $sku);
        self::assertStringContainsString('data-jaam-price-result', $sku);

        $draft = PriceEditor::html($page, [], [
            'kind' => 'draft_recover',
            'draft' => ['saved_at' => time() - 3600,
                'changes' => [7 => ['regular_price' => 1100]]],
        ]);
        self::assertStringContainsString('data-jaam-price-draft-apply', $draft);
        self::assertStringContainsString('data-jaam-price-draft=', $draft);

        $none = PriceEditor::html($page, [], ['kind' => 'draft_recover', 'draft' => null]);
        self::assertStringContainsString('منقضی شده است', $none);
    }

    public function testResultTransientsAreReadOnce(): void
    {
        $price = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php');
        self::assertStringContainsString("delete_transient('jaam_price_result_' . \$userId)", $price);
        $panel = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        self::assertStringContainsString("delete_transient('jaam_logo_result_' . \$userId)", $panel);
    }

    public function testSinglePriceConfirmFieldsRender(): void
    {
        ob_start();
        Metaboxes::renderPriceConfirm();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('name="jaam_price_second_confirm"', $html);
        self::assertStringContainsString('name="jaam_price_change_reason"', $html);
        $source = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/Metaboxes.php');
        foreach (['woocommerce_product_options_pricing',
            'woocommerce_product_after_variable_attributes',
            'woocommerce_product_quick_edit_end',
            'woocommerce_product_bulk_edit_end'] as $hook) {
            self::assertStringContainsString($hook, $source);
        }
        self::assertStringContainsString('admin-metabox.js', $source);
    }

    public function testPreviewPersianSectionsAndLiveHooks(): void
    {
        $html = PreviewDocument::renderHtml([
            'brand_name' => 'جم استور',
            'megamenu_groups' => [['title' => 'گوشی', 'columns' => [[
                'title' => 'برندها',
                'links' => [['label' => 'آیفون', 'url' => '/iphone']],
            ]]]],
            'hero_slides' => [
                ['title' => 'اسلاید یک', 'subtitle' => 'زیر', 'button_text' => 'بخر'],
                ['title' => 'اسلاید دو', 'subtitle' => '', 'button_text' => ''],
            ],
            'home_sections' => [
                ['key' => 'hero', 'enabled' => true],
                ['key' => 'rail_1', 'enabled' => false],
                ['key' => 'brands', 'enabled' => true],
            ],
        ], 'nonce-x', '');
        self::assertStringContainsString('اسلایدر هیرو', $html);
        self::assertStringContainsString('خرید بر اساس برند', $html);
        self::assertStringNotContainsString('<li>hero</li>', $html);
        self::assertStringNotContainsString('<li>ریل اول محصولات</li>', $html);
        self::assertStringContainsString('data-preview-megamenu', $html);
        self::assertStringContainsString('برندها', $html);
        self::assertStringContainsString('آیفون', $html);
        self::assertStringContainsString('اسلاید دو', $html);
        self::assertStringContainsString('fields.home_sections', $html);
        self::assertStringContainsString('fields.megamenu_groups', $html);
        self::assertStringContainsString('fields.hero_slides', $html);
    }
}
