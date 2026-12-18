<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\PricingHooks;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 6 (B): Persian money separator, percent
 * format/minus, تومان in diff/queue headers, stable batch
 * code, applyWaitText(0), migration banner role, picker
 * readonly + current title, T56 coupon rejection names the
 * cap number in Persian (derived from the guard constants).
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
if (!function_exists('get_the_title')) {
    function get_the_title($id = 0): string
    {
        return 7 === (int) $id ? 'گوشی تست' : '';
    }
}
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/AuditLog.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceMath.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/CouponCapGuard.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/BulkPriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound6BTest extends TestCase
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
            'id' => 7, 'batch_id' => 'batch-xyz123', 'title' => 'گوشی تست',
            'sku' => 'SKU-7', 'expected_regular' => 1000000,
            'new_regular' => 1000000, 'percent_regular' => 20.0,
            'expected_sale' => null, 'new_sale' => 100000,
            'percent_sale' => -90.0,
            'reasons' => ['new_sale_deep_discount'],
            'age_seconds' => 3600, 'overdue' => false,
        ], $over);
    }

    private function queueHtml(array $rows): string
    {
        return PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, $rows,
            ['total' => count($rows), 'shown' => count($rows),
             'limit' => 500, 'truncated' => false]
        );
    }

    public function testMoneyPercentTomanAndStableBatchCode(): void
    {
        $html = $this->queueHtml([
            $this->heldRow(),
            $this->heldRow(['id' => 8, 'batch_id' => 'batch-abc999',
                'sku' => 'SKU-8', 'age_seconds' => 7200]),
        ]);
        // Persian thousands separator, never Latin comma.
        self::assertStringContainsString('عادی: ۱٬۰۰۰٬۰۰۰', $html);
        self::assertStringContainsString('فروش ویژه: ۱۰۰٬۰۰۰', $html);
        self::assertStringNotContainsString('۱,۰۰۰,۰۰۰', $html);
        // Percent: no trailing ٫۰, U+2212 minus.
        self::assertStringContainsString('عادی: ۲۰٪', $html);
        self::assertStringNotContainsString('۲۰٫۰٪', $html);
        self::assertStringContainsString('فروش ویژه: −۹۰٪', $html);
        self::assertStringNotContainsString('-۹۰٪', $html);
        // Unit in queue headers + data-labels.
        self::assertStringContainsString('قیمت فعلی (تومان)', $html);
        self::assertStringContainsString('قیمت پیشنهادی (تومان)', $html);
        // Stable short batch codes beside the ordinals.
        self::assertStringContainsString('بررسی دسته ۱ (کد xyz123،', $html);
        self::assertStringContainsString('بررسی دسته ۲ (کد abc999،', $html);
        self::assertStringContainsString('دسته با کد xyz123', $html);

        // Same batch alone (after the other settles) keeps its
        // code even though its ordinal becomes ۱.
        $alone = $this->queueHtml([
            $this->heldRow(['id' => 8, 'batch_id' => 'batch-abc999',
                'sku' => 'SKU-8']),
        ]);
        self::assertStringContainsString('بررسی دسته ۱ (کد abc999،', $alone);

        self::assertSame('۲۰٪', PriceEditor::faPercent(20.0));
        self::assertSame('۱۲٫۵٪', PriceEditor::faPercent(12.5));
        self::assertSame('−۱۲٫۵٪', PriceEditor::faPercent(-12.5));
        self::assertSame('۰٪', PriceEditor::faPercent(0.0));
        self::assertSame('۰٪', PriceEditor::faPercent(-0.04));
        self::assertSame('—', PriceEditor::faPercent(null));
        self::assertSame('—', PriceEditor::faPercent(NAN));
        self::assertSame('—', PriceEditor::faPercent(INF));
    }

    public function testApplyWaitTextZeroIsSane(): void
    {
        $zero = PriceEditor::applyWaitText(0);
        self::assertStringContainsString('ردیفی برای اعمال نیست', $zero);
        self::assertStringNotContainsString('۰ ردیف', $zero);
        self::assertStringNotContainsString('ثانیه', $zero);
        self::assertStringContainsString(
            'اعمال ۵۰ ردیف حدود ۲۰ ثانیه', PriceEditor::applyWaitText(50));
    }

    public function testMigrationBannerHasNoLiveRegionRole(): void
    {
        $html = Panel::renderHtml([
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [], 'corrupt' => [],
            'revision_token' => 'token-1', 'nonce' => 'nonce',
            'preview_nonce' => 'pnonce',
            'preview_url' => 'https://example.test/?jaam_preview=1',
            'site_url' => 'https://example.test/',
            'caps' => ['manage_options'], 'revisions' => [],
            'onboarding' => Panel::onboardingItems([]),
            'migration' => ['from' => 1, 'to' => 2,
                'unknown_keys' => ['old_key']],
        ]);
        self::assertStringContainsString('data-jaam-migration-banner', $html);
        self::assertStringNotContainsString(
            'jaam-migration" role="status"', $html);
    }

    public function testPickerReadonlyAndCurrentTitle(): void
    {
        $field = ['key' => 'hero_product_id', 'label' => 'محصول قهرمان',
            'type' => 'int', 'description' => ''];
        $editable = FieldRenderer::render($field, 7);
        self::assertStringContainsString('data-jaam-item-search="product"', $editable);
        self::assertStringContainsString(
            'data-jaam-current-title="گوشی تست"', $editable);

        $readonly = FieldRenderer::render(
            $field + ['readonly' => true], 7);
        self::assertStringNotContainsString('data-jaam-item-search', $readonly);
        self::assertStringContainsString('readonly', $readonly);

        $empty = FieldRenderer::render($field, 0);
        self::assertStringContainsString('data-jaam-item-search="product"', $empty);
        self::assertStringNotContainsString('data-jaam-current-title', $empty);
    }

    public function testCouponRejectionNamesCapInPersian(): void
    {
        // Isolate: no admin percent coupon in this world (other
        // suites seed one in globals; clear + reset the cache).
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_post_fields'] = [];
        $GLOBALS['jaam_test_user_caps'] = [];
        CouponCapGuard::resetCapCache();
        $method = new ReflectionMethod(PricingHooks::class, 'couponCapMessage');
        $method->setAccessible(true);
        $message = (string) $method->invoke(null, true);
        // T56 closure: no fixed percent constant remains; with
        // no admin percent coupon in this unit world the message
        // is the honest fail-closed one, never an invented cap.
        self::assertFalse(defined(CouponCapGuard::class . '::MAX_PERCENT'));
        self::assertStringContainsString('هنوز هیچ کوپن درصدی نساخته است', $message);
        self::assertStringContainsString('از مدیر فروشگاه بخواهید', $message);
        self::assertStringNotContainsString('30%', $message);

        // Every seller rejection surface uses the named-cap
        // message; the old numberless text is gone.
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php');
        self::assertGreaterThanOrEqual(4, substr_count($src, 'couponCapMessage('));
        self::assertStringNotContainsString(
            'سقف درصدی/مبلغ ثابت، تاریخ انقضا و سقف مصرف را بررسی کنید', $src);
    }
}
