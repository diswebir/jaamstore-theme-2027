<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Notifications\OrderNotificationMailer;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 7 (B): price-result kind-aware labels,
 * Persian error map for every apply/rollback code, continue
 * forms carry the double-submit lock hook, bdi batch code,
 * readonly picker naming, notification email Persian
 * amount/tracking, bulk 10–20% alternative-path sentence.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . $path;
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
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/plugins/jaamstore-core/src/Notifications/OrderNotificationMailer.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound7BTest extends TestCase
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

    private function resultHtml(array $result, bool $canApplyHeld = false): string
    {
        return PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], $result, [], $canApplyHeld
        );
    }

    public function testRollbackSummaryIsKindAware(): void
    {
        $html = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r7',
            'result' => [
                'ok' => true, 'error' => null, 'complete' => false,
                'restored' => range(1, 25), 'conflicts' => [1],
                'progress' => ['total' => 60, 'restored' => 25,
                    'remaining' => 35, 'complete' => false],
            ],
        ]);
        self::assertStringContainsString('بازگردانده‌شده: ۲۵', $html);
        self::assertStringContainsString('تعارض: ۱', $html);
        self::assertStringNotContainsString('اعمال‌شده: ۲۵', $html);
        self::assertStringNotContainsString('نگه‌داشته‌شده', $html);
        // Continue form carries the lock hook (panel JS).
        self::assertStringContainsString('data-jaam-continue-submit', $html);
        self::assertStringContainsString('ادامه بازگردانی دسته', $html);
    }

    public function testApplySummaryKeepsApplyLabels(): void
    {
        $html = $this->resultHtml([
            'kind' => 'apply', 'batch_id' => 'batch-r7', 'token' => 'tok',
            'result' => [
                'ok' => true, 'error' => null, 'complete' => true,
                'applied' => [1, 2], 'held' => [3], 'conflicts' => [],
                'progress' => ['done' => 3, 'total' => 3],
            ],
        ], true);
        self::assertStringContainsString('اعمال‌شده: ۲', $html);
        self::assertStringContainsString('نگه‌داشته‌شده: ۱', $html);
        self::assertStringContainsString('بازگردانی این دسته', $html);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rollbackErrors')]
    public function testRollbackErrorMapPersian(string $code, string $needle): void
    {
        $html = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r7',
            'result' => [
                'ok' => false, 'error' => $code, 'complete' => false,
                'restored' => [], 'conflicts' => [], 'progress' => [],
            ],
        ]);
        self::assertStringContainsString($needle, $html, $code);
        // No misleading all-zero summary, no raw code.
        self::assertStringNotContainsString('بازگردانده‌شده: ۰', $html, $code);
        self::assertStringNotContainsString($code, $html, $code);
    }

    public static function rollbackErrors(): array
    {
        return [
            'window' => ['rollback_window_expired', 'مهلت هفت‌روزه بازگردانی'],
            'actor' => ['actor_mismatch', 'کاربر دیگری اعمال کرده است'],
            'not applied' => ['batch_not_applied', 'اعمال‌شده نیست'],
            'claim' => ['claim_lost', 'برش دیگر از بازگردانی'],
            'audit' => ['audit_failed', 'ثبت گزارش حسابرسی بازگردانی'],
        ];
    }

    public function testAllConflictsOffersRetryForm(): void
    {
        $html = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r7',
            'result' => [
                'ok' => false, 'error' => 'all_conflicts',
                'complete' => true, 'restored' => [],
                'conflicts' => [['id' => 1], ['id' => 2]],
                'progress' => ['total' => 2, 'restored' => 0,
                    'remaining' => 0, 'complete' => true],
            ],
        ]);
        self::assertStringContainsString('بازگردانده‌شده: ۰', $html);
        self::assertStringContainsString('تعارض: ۲', $html);
        self::assertStringContainsString('همه ردیف‌ها', $html);
        self::assertStringContainsString('تلاش دوباره بازگردانی دسته', $html);
        self::assertStringContainsString('data-jaam-continue-submit', $html);
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback"', $html);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('applyErrors')]
    public function testApplyErrorMapPersian(
        string $code, string $needle, bool $continue
    ): void {
        $html = $this->resultHtml([
            'kind' => 'apply', 'batch_id' => 'batch-r7', 'token' => 'tok',
            'result' => [
                'ok' => false, 'error' => $code, 'complete' => false,
                'applied' => [], 'held' => [], 'conflicts' => [],
                'progress' => [],
            ],
        ], true);
        self::assertStringContainsString($needle, $html, $code);
        self::assertStringNotContainsString('اعمال‌شده: ۰', $html, $code);
        self::assertStringNotContainsString($code, $html, $code);
        // Unsealed batch never offers rollback/held-child.
        self::assertStringNotContainsString('بازگردانی این دسته', $html, $code);
        if ($continue) {
            self::assertStringContainsString('ادامه اعمال قیمت‌ها', $html, $code);
            self::assertStringContainsString('data-jaam-continue-submit', $html, $code);
            self::assertStringContainsString('name="apply_token" value="tok"', $html, $code);
        } else {
            self::assertStringNotContainsString('ادامه اعمال قیمت‌ها', $html, $code);
        }
    }

    public static function applyErrors(): array
    {
        return [
            'claim' => ['claim_lost', 'برش دیگر از اعمال', true],
            'audit' => ['audit_failed', 'ثبت گزارش حسابرسی اعمال', true],
            'expired' => ['token_expired', 'مهلت ادامه این اعمال گذشته است', false],
            'actor' => ['actor_mismatch', 'پیش‌نمایش را کاربر دیگری ساخته است', false],
            'consumed' => ['token_consumed', 'قبلاً اعمال شده است', false],
            'invalid' => ['token_invalid', 'نشانه ادامه این اعمال معتبر نیست', false],
            'not found' => ['batch_not_found', 'این دسته پیدا نشد', false],
            'too many' => ['too_many_rows', 'از سقف مجاز بیشتر است', false],
        ];
    }

    public function testAuditFailedRollbackNamesErrorWithProgress(): void
    {
        $html = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r7',
            'result' => [
                'ok' => false, 'error' => 'audit_failed',
                'complete' => false, 'restored' => range(1, 25),
                'conflicts' => [],
                'progress' => ['total' => 60, 'restored' => 25,
                    'remaining' => 35, 'complete' => false],
            ],
        ]);
        self::assertStringContainsString('بازگردانده‌شده: ۲۵', $html);
        self::assertStringContainsString('ثبت گزارش حسابرسی بازگردانی', $html);
        self::assertStringContainsString('ادامه بازگردانی دسته', $html);
        self::assertStringContainsString('data-jaam-continue-submit', $html);
    }

    public function testBatchCodeIsBdiIsolated(): void
    {
        $row = [
            'id' => 7, 'batch_id' => 'batch-xyz123', 'title' => 'گوشی تست',
            'sku' => 'SKU-7', 'expected_regular' => 1000000,
            'new_regular' => 1000000, 'percent_regular' => 20.0,
            'expected_sale' => null, 'new_sale' => 100000,
            'percent_sale' => -90.0,
            'reasons' => ['new_sale_deep_discount'],
            'age_seconds' => 3600, 'overdue' => false,
        ];
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, [$row],
            ['total' => 1, 'shown' => 1, 'limit' => 500, 'truncated' => false]
        );
        self::assertStringContainsString(
            'کد <bdi dir="ltr">xyz123</bdi>،', $html);
        // aria-label keeps the plain readable code.
        self::assertStringContainsString('بررسی دسته ۱ (کد xyz123،', $html);
    }

    public function testReadonlyPickerNamesSelectionSilently(): void
    {
        $field = ['key' => 'hero_product_id', 'label' => 'محصول قهرمان',
            'type' => 'int', 'description' => ''];
        $readonly = FieldRenderer::render($field + ['readonly' => true], 7);
        self::assertStringNotContainsString('data-jaam-item-search', $readonly);
        self::assertStringContainsString('انتخاب فعلی: گوشی تست', $readonly);
        // Plain hint, never a live region announcing on load.
        self::assertStringNotContainsString('role="status"', $readonly);

        $unknown = FieldRenderer::render($field + ['readonly' => true], 42);
        self::assertStringContainsString('انتخاب فعلی: شناسه ۴۲', $unknown);

        $empty = FieldRenderer::render($field + ['readonly' => true], 0);
        self::assertStringNotContainsString('انتخاب فعلی', $empty);
    }

    public function testNotificationEmailPersianAmountAndTracking(): void
    {
        $body = OrderNotificationMailer::render(
            'مبلغ {amount} تومان — کد …{tracking_last4}',
            ['customer_name' => 'رضا', 'amount' => 1500000,
             'tracking_code' => 'JM12345678']
        );
        self::assertSame('مبلغ ۱٬۵۰۰٬۰۰۰ تومان — کد …۵۶۷۸', $body);
        self::assertStringNotContainsString('1,500,000', $body);
        self::assertStringNotContainsString('5678', $body);
        // Full tracking code still never enters the email.
        self::assertStringNotContainsString('JM12345678', $body);
    }

    public function testBulkRejectionNamesAlternativePath(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/VariationBulkGuard.php');
        self::assertStringContainsString(
            'برای تغییر ۱۰ تا ۲۰٪ از ویرایشگر قیمت پنل یا فرم تکی هر وارییشن'
            . ' با تأیید دوم و دلیل استفاده کنید', $src);
        self::assertStringContainsString(
            'برای تغییر بیش از ۲۰٪ با مدیر فروشگاه هماهنگ کنید', $src);
        self::assertStringContainsString('هیچ قیمتی تغییر نکرد', $src);
    }
}
