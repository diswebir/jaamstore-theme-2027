<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metabox\Fields;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 5 (B): held/diff sale-price honesty +
 * deep-discount reason + SKU identity + Persian decimal,
 * per-batch distinct buttons, apply-wait text from the core
 * chunk constant, migration banner plain Persian / capped
 * ltr keys / export only for exporters, attribute direct
 * link, focal controls hidden without image + RTL anchor.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . $path;
    }
}
if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri(): string
    {
        return 'https://example.test/wp-content/themes/jaamstore';
    }
}
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/BulkPriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound5BTest extends TestCase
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

    private function heldRow(array $over = []): array
    {
        return array_merge([
            'id' => 7, 'batch_id' => 'b1', 'title' => 'گوشی تست',
            'sku' => 'SKU-7', 'expected_regular' => 1000000,
            'new_regular' => 1000000, 'percent_regular' => 0.0,
            'expected_sale' => null, 'new_sale' => 100000,
            'percent_sale' => -90.0,
            'reasons' => ['new_sale_deep_discount'],
            'age_seconds' => 3600, 'overdue' => false,
        ], $over);
    }

    public function testHeldQueueShowsSaleReasonSkuAndPersianDecimal(): void
    {
        $rows = [
            $this->heldRow(),
            $this->heldRow(['id' => 8, 'batch_id' => 'b2', 'sku' => 'SKU-8',
                'percent_regular' => 12.5, 'age_seconds' => 7200]),
        ];
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, $rows,
            ['total' => 2, 'shown' => 2, 'limit' => 500, 'truncated' => false]
        );
        // Sale price current/proposed + deep-discount reason.
        self::assertStringContainsString('فروش ویژه: ندارد', $html);
        self::assertStringContainsString('فروش ویژه: ۱۰۰٬۰۰۰', $html);
        self::assertStringContainsString('تخفیف قیمت فروش ویژه خیلی عمیق است', $html);
        self::assertStringNotContainsString('new_sale_deep_discount', $html);
        // SKU visible + in approve/reject aria-labels.
        self::assertStringContainsString('SKU: SKU-7', $html);
        self::assertStringContainsString('aria-label="قبول ردیف نگه‌داشته گوشی تست (SKU: SKU-7)"', $html);
        self::assertStringContainsString('aria-label="رد ردیف نگه‌داشته گوشی تست (SKU: SKU-8)"', $html);
        // Approve confirm names the sale price customer will see.
        self::assertStringContainsString('قیمت فروش ویژه تازه ۱۰۰٬۰۰۰ تومان می‌شود', $html);
        // Persian decimal separator, never Latin dot percent.
        self::assertStringContainsString('۱۲٫۵٪', $html);
        self::assertStringNotContainsString('۱۲.۵٪', $html);
        // Per-batch buttons distinct: ordinal + count + age.
        self::assertStringContainsString('بررسی دسته ۱ (کد b1، ۱ ردیف، قدیمی‌ترین انتظار ۱ ساعت)', $html);
        self::assertStringContainsString('بررسی دسته ۲ (کد b2، ۱ ردیف، قدیمی‌ترین انتظار ۲ ساعت)', $html);
    }

    public function testDiffPreviewShowsSaleAndApplyWait(): void
    {
        $result = [
            'kind' => 'preview', 'batch_id' => 'b1', 'token' => 't',
            'preview' => [
                'counts' => ['changed' => 50, 'held' => 1,
                    'unchanged' => 0, 'invalid' => 0],
                'rows' => [[
                    'id' => 7, 'title' => 'گوشی تست', 'sku' => 'SKU-7',
                    'status' => 'held', 'expected_regular' => 1000000,
                    'new_regular' => 900000, 'percent_regular' => -10.0,
                    'expected_sale' => 800000, 'new_sale' => 700000,
                    'percent_sale' => -12.5,
                    'reasons' => ['new_sale_deep_discount'],
                ]],
            ],
        ];
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], $result, [], true, [], null
        );
        self::assertStringContainsString('فروش ویژه: ۸۰۰٬۰۰۰', $html);
        self::assertStringContainsString('فروش ویژه: ۷۰۰٬۰۰۰', $html);
        self::assertStringContainsString('فروش ویژه: −۱۲٫۵٪', $html);
        self::assertStringContainsString('تخفیف قیمت فروش ویژه خیلی عمیق است', $html);
        // Apply wait: 50 rows ≈ 20s + chunk bound from core
        // constant (25), in both visible note and confirm.
        $wait = PriceEditor::applyWaitText(50);
        self::assertStringContainsString('اعمال ۵۰ ردیف حدود ۲۰ ثانیه', $wait);
        self::assertStringContainsString('دسته‌های ۲۵ ردیفی', $wait);
        self::assertStringContainsString('پنجره را نبندید', $wait);
        self::assertSame(2, substr_count($html, 'حدود ۲۰ ثانیه'));
        self::assertSame('۱۲٫۵٪', PriceEditor::faPercent(12.5));
        self::assertSame('—', PriceEditor::faPercent(null));
    }

    private function renderPanel(array $caps, array $migration): string
    {
        return Panel::renderHtml([
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [], 'corrupt' => [],
            'revision_token' => 'token-1', 'nonce' => 'nonce',
            'preview_nonce' => 'pnonce',
            'preview_url' => 'https://example.test/?jaam_preview=1',
            'site_url' => 'https://example.test/',
            'caps' => $caps, 'revisions' => [],
            'onboarding' => Panel::onboardingItems([]),
            'migration' => $migration,
        ]);
    }

    public function testMigrationBannerPlainCappedLtrAndExportRole(): void
    {
        $keys = array_map(static fn (int $i): string => 'old_key_' . $i,
            range(1, 13));
        $migration = ['from' => 1, 'to' => 2, 'unknown_keys' => $keys];

        $admin = $this->renderPanel(['manage_options'], $migration);
        self::assertStringContainsString('بعضی تنظیم‌های نسخه قبلی دیگر استفاده نمی‌شوند', $admin);
        self::assertStringContainsString('برای همیشه پاک می‌شوند', $admin);
        self::assertStringNotContainsString('کلیدهای ناشناخته', $admin);
        self::assertStringContainsString('<code dir="ltr">old_key_1</code>', $admin);
        self::assertStringContainsString('و ۳ مورد دیگر', $admin);
        self::assertStringNotContainsString('old_key_11', $admin);
        self::assertStringContainsString('نسخه پشتیبان بگیرید', $admin);
        self::assertStringContainsString('data-jaam-migration-confirm=', $admin);
        self::assertTrue(Panel::canExport(['manage_options']));

        $seller = $this->renderPanel(['jaam_manage_storefront'], $migration);
        self::assertFalse(Panel::canExport(['jaam_manage_storefront']));
        self::assertStringContainsString('با مدیر کل هماهنگ کنید', $seller);
        self::assertStringNotContainsString('گرفتن نسخه پشتیبان در تب ابزارها', $seller);
    }

    public function testAttributeDirectLinkAndFocalControls(): void
    {
        $attr = FieldRenderer::render([
            'key' => 'attr_color', 'label' => 'ویژگی رنگ', 'type' => 'string',
            'format' => 'attr_slug', 'description' => '',
        ], '');
        // wc_get_attribute_taxonomies absent in unit env: the
        // empty state must carry the direct creation link.
        if (!function_exists('wc_get_attribute_taxonomies')) {
            self::assertStringContainsString('ساخت ویژگی در ووکامرس', $attr);
            self::assertStringContainsString('page=product_attributes', $attr);
        }

        $noImage = FieldRenderer::render([
            'key' => 'hero_image', 'label' => 'تصویر', 'type' => 'image',
            'description' => '',
        ], ['id' => 0, 'preset' => '', 'alt' => '']);
        self::assertStringContainsString('data-jaam-focal-controls hidden', $noImage);

        $preset = FieldRenderer::render([
            'key' => 'hero_image', 'label' => 'تصویر', 'type' => 'image',
            'description' => '',
        ], ['id' => 0, 'preset' => 'store/orange.webp', 'alt' => '',
            'focal_x' => 30, 'focal_y' => 70]);
        // Preset preview + marker + visible controls + RTL anchor.
        self::assertStringContainsString('store/orange.webp', $preset);
        self::assertStringContainsString('left:30%;top:70%', $preset);
        self::assertStringNotContainsString('data-jaam-focal-controls hidden', $preset);
        self::assertStringContainsString('۰ یعنی لبه چپ تصویر و ۱۰۰ یعنی لبه راست', $preset);

        $metaNoImage = Fields::image('_jaam_x', 'تصویر', null, []);
        self::assertStringContainsString('data-jaam-focal-controls hidden', $metaNoImage);
        $metaPreset = Fields::image('_jaam_x', 'تصویر', [
            'id' => 0, 'preset' => 'gear.webp', 'alt' => '',
            'focal_x' => 10, 'focal_y' => 90,
        ], ['presets' => ['gear.webp']]);
        self::assertStringContainsString('left:10%;top:90%', $metaPreset);
        self::assertStringNotContainsString('data-jaam-focal-controls hidden', $metaPreset);
        self::assertStringContainsString('لبه چپ', $metaPreset);
    }
}
