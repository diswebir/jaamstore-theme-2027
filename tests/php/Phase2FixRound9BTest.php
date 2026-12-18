<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 9 (B): persistent blocked queue UI
 * (held-queue pattern: list, retry + audited abandon forms,
 * empty state, visible exception), conflict names up to
 * 100 + remainder, cumulative rollback progress on slice
 * 2+ and in the multi-slice blocked summary, and the UX
 * minors (CSV file sentence once, apply-complete conflict
 * names, audit_failed blocked wording fix-first).
 * Core A seam shapes: blockedQueueView rows and the
 * jaam_price_rollback_abandon result kind.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound9BTest extends TestCase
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

    private function page(): array
    {
        return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
    }

    private function resultHtml(array $result): string
    {
        return PriceEditor::html($this->page(), [], $result);
    }

    public function testBlockedQueueListsBatchWithRetryAndAbandon(): void
    {
        $blockedAt = gmmktime(10, 0, 0, 12, 10, 2026);
        $deadline = gmmktime(10, 0, 0, 3, 10, 2027);
        $html = PriceEditor::html($this->page(), [], null, [], false,
            [], null, false,
            [[
                'batch_id' => 'pb_blocked_abc123',
                'conflict_count' => 3,
                'conflicts' => [
                    ['id' => 11, 'title' => 'گوشی تعارضی'],
                    ['id' => 12, 'title' => 'تبلت تعارضی'],
                    ['id' => 13],
                ],
                'restored_count' => 27,
                'total_rows' => 30,
                'blocked_at' => $blockedAt,
                'deadline' => $deadline,
            ]],
            ['total' => 1, 'truncated' => false], false);
        // Batch code isolated, counts and names in Persian.
        self::assertStringContainsString(
            'دسته‌های بازگردانی مسدود (۱ دسته)', $html);
        self::assertStringContainsString(
            '<bdi dir="ltr">abc123</bdi>', $html);
        self::assertStringContainsString('۳ ردیف تعارض', $html);
        self::assertStringContainsString(
            '۲۷ از ۳۰ ردیف بازگردانده شده', $html);
        self::assertStringContainsString('گوشی تعارضی', $html);
        self::assertStringContainsString('محصول شماره ۱۳', $html);
        // Blocked instant + retention deadline surface,
        // labelled Gregorian with time + timezone (r10).
        self::assertStringContainsString(
            CoreOptions::faDigits(gmdate('Y-m-d', $blockedAt))
            . ' میلادی، ساعت ۱۰:۰۰', $html);
        self::assertStringContainsString(
            'تا ' . CoreOptions::faDigits(gmdate('Y-m-d', $deadline))
            . ' میلادی، ساعت ۱۰:۰۰', $html);
        self::assertStringContainsString('پیش از آن لحظه', $html);
        // Fix-first guidance before the retry form.
        self::assertStringContainsString(
            'پیش از نخستین برش تلاش دوباره کامل کنید', $html);
        // Retry form: existing rollback action + continue lock.
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback"', $html);
        self::assertStringContainsString('data-jaam-continue-submit', $html);
        self::assertStringContainsString(
            '>تلاش دوباره بازگردانی دسته</button>', $html);
        // Abandon form: Persian confirm + required reason.
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback_abandon"', $html);
        self::assertStringContainsString('data-jaam-confirm-submit', $html);
        self::assertStringContainsString(
            'data-jaam-confirm-title="کنار گذاشتن بازگردانی دسته"', $html);
        self::assertStringContainsString(
            'دیگر بازگردانی این دسته ممکن نیست', $html);
        self::assertStringContainsString(
            'name="jaam_abandon_reason" required', $html);
        self::assertStringContainsString(
            'for="jaam-abandon-reason-0"', $html);
        self::assertStringContainsString(
            'name="batch_id" value="pb_blocked_abc123"', $html);
        self::assertStringNotContainsString('rollback_blocked', $html);
    }

    public function testBlockedQueueEmptyStateAndTruncation(): void
    {
        $empty = PriceEditor::html($this->page(), [], null);
        self::assertStringContainsString('دسته‌های بازگردانی مسدود', $empty);
        self::assertStringContainsString(
            'دسته بازگردانی مسدودی نیست', $empty);
        self::assertStringNotContainsString('خوانده نشد', $empty);
        self::assertStringNotContainsString(
            'jaam_price_rollback_abandon', $empty);

        $batch = ['batch_id' => 'pb_x1', 'conflict_count' => 1,
            'conflicts' => [['id' => 5, 'title' => 'محصول پنج']]];
        $html = PriceEditor::html($this->page(), [], null, [], false,
            [], null, false, [$batch],
            ['total' => 4, 'truncated' => true], false);
        self::assertStringContainsString(
            'فقط ۱ دسته اول از ۴ دسته نشان داده شده و ۳ دسته دیگر',
            $html);
    }

    public function testBlockedQueueFailureIsVisibleAlert(): void
    {
        $html = PriceEditor::html($this->page(), [], null, [], false,
            [], null, false, [], null, true);
        self::assertStringContainsString(
            'فهرست دسته‌های بازگردانی مسدود خوانده نشد', $html);
        self::assertStringContainsString(
            'منتظر اصلاح قیمت و تلاش دوباره باشند', $html);
        self::assertStringContainsString('role="alert"', $html);
        // Never misread as an empty queue.
        self::assertStringNotContainsString(
            'دسته بازگردانی مسدودی نیست', $html);
    }

    public function testConflictNamesUpTo100WithRemainder(): void
    {
        $conflicts = [];
        for ($i = 1; $i <= 125; $i++) {
            $conflicts[] = ['id' => $i, 'title' => 'محصول تعارض ' . $i];
        }
        $html = $this->resultHtml(['kind' => 'rollback',
            'batch_id' => 'pb_r9', 'result' => [
                'ok' => false, 'error' => 'rollback_conflicts',
                'complete' => true, 'restored' => [201],
                'conflicts' => $conflicts, 'conflict_count' => 125,
                'progress' => ['total' => 126, 'restored' => 1,
                    'remaining' => 0],
            ]]);
        self::assertStringContainsString('محصول تعارض 1', $html);
        self::assertStringContainsString('محصول تعارض 100', $html);
        self::assertStringNotContainsString('محصول تعارض 101', $html);
        self::assertStringContainsString('و ۲۵ محصول دیگر', $html);
        self::assertStringContainsString('تعارض: ۱۲۵', $html);
    }

    public function testProgressSliceTwoReadsCumulative(): void
    {
        // Core A cumulative count: slice 2 restored list is
        // slice-only (25), cumulative is 50 of 60, 10 remain.
        $html = $this->resultHtml(['kind' => 'rollback',
            'batch_id' => 'pb_r9', 'result' => [
                'ok' => true, 'error' => null, 'complete' => false,
                'restored' => range(26, 50), 'conflicts' => [],
                'progress' => ['total' => 60, 'restored' => 50,
                    'restored_cumulative' => 50, 'remaining' => 10],
            ]]);
        self::assertStringContainsString('بازگردانده‌شده: ۵۰', $html);
        self::assertStringContainsString(
            'تا اینجا ۵۰ از ۶۰ ردیف بازگردانده شده و ۱۰ ردیف مانده است',
            $html);
        self::assertStringNotContainsString('تا اینجا ۲۵', $html);
    }

    public function testMultiSliceBlockedSummaryTotalRestored(): void
    {
        // Earlier slices restored 50, final slice 5 + 5
        // conflicts: summary shows the cumulative 55.
        $html = $this->resultHtml(['kind' => 'rollback',
            'batch_id' => 'pb_r9', 'result' => [
                'ok' => false, 'error' => 'rollback_conflicts',
                'complete' => true, 'restored' => range(51, 55),
                'conflicts' => [['id' => 56], ['id' => 57],
                    ['id' => 58], ['id' => 59], ['id' => 60]],
                'conflict_count' => 5,
                'progress' => ['total' => 60, 'restored' => 55,
                    'restored_cumulative' => 55, 'remaining' => 0],
            ]]);
        self::assertStringContainsString('بازگردانده‌شده: ۵۵', $html);
        self::assertStringContainsString('تعارض: ۵', $html);
        self::assertStringNotContainsString('بازگردانده‌شده: ۵،', $html);
    }

    public function testCsvFileErrorSentencePrintsOnce(): void
    {
        $html = $this->resultHtml(['kind' => 'csv_preview',
            'preview' => null, 'errors' => [
                ['line' => 0, 'sku' => '',
                    'error' => 'file_too_large_or_missing'],
            ]]);
        $sentence = 'فایل انتخاب نشده یا حجمش از سقف مجاز';
        self::assertSame(1, substr_count($html, $sentence));
        self::assertStringNotContainsString('نتیجه انجام شد', $html);
        self::assertStringNotContainsString(
            'file_too_large_or_missing', $html);
    }

    public function testApplyCompleteConflictsNameProductsBounded(): void
    {
        $html = $this->resultHtml(['kind' => 'apply',
            'batch_id' => 'pb_r9', 'token' => 'tok', 'result' => [
                'ok' => true, 'error' => null, 'complete' => true,
                'applied' => [1], 'held' => [],
                'conflicts' => [
                    ['id' => 2, 'title' => 'گوشی اعمال‌نشده'],
                    ['id' => 3, 'title' => 'تبلت اعمال‌نشده'],
                ],
                'conflict_count' => 4, 'progress' => [],
            ]]);
        self::assertStringContainsString(
            'ردیف‌های تعارض بازنویسی نشدند', $html);
        self::assertStringContainsString('پیش‌نمایش تازه بگیرید', $html);
        self::assertStringContainsString('گوشی اعمال‌نشده', $html);
        self::assertStringContainsString('تبلت اعمال‌نشده', $html);
        self::assertStringContainsString('و ۲ محصول دیگر', $html);
    }

    public function testAuditFailedBlockedWordingFixFirst(): void
    {
        $html = $this->resultHtml(['kind' => 'rollback',
            'batch_id' => 'pb_r9', 'result' => [
                'ok' => false, 'error' => 'audit_failed',
                'complete' => false, 'restored' => [1, 2],
                'conflicts' => [['id' => 3, 'title' => 'گوشی تعارضی']],
                'progress' => ['total' => 3, 'restored' => 2,
                    'remaining' => 0],
            ]]);
        // Summary order matches the retry button: fix first.
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی ردیف‌های تعارض را به مقدار اعمال‌شده دسته '
            . '(کنار نام هر محصول) برگردانید، بعد «تلاش دوباره بازگردانی دسته» را بزنید',
            $html);
        self::assertStringNotContainsString(
            'برای تلاش دوباره دکمه ادامه را بزنید', $html);
        self::assertStringContainsString(
            '>تلاش دوباره بازگردانی دسته</button>', $html);
    }

    public function testAbandonResultPersianOkAndErrors(): void
    {
        $ok = $this->resultHtml(['kind' => 'rollback_abandon',
            'ok' => true, 'result' => ['ok' => true, 'error' => null]]);
        self::assertStringContainsString(
            'بازگردانی این دسته کنار گذاشته شد', $ok);
        self::assertStringContainsString(
            'از فهرست دسته‌های مسدود بیرون آمد', $ok);

        foreach ([
            'reason_required' => 'دلیل تصمیم نوشته نشده است',
            'batch_not_blocked' => 'این دسته مسدود نیست',
            'audit_failed' => 'ثبت گزارش حسابرسی',
        ] as $code => $needle) {
            $html = $this->resultHtml(['kind' => 'rollback_abandon',
                'ok' => false,
                'result' => ['ok' => false, 'error' => $code]]);
            self::assertStringContainsString($needle, $html, $code);
            self::assertStringNotContainsString(
                'بازگردانی این دسته کنار گذاشته شد', $html, $code);
            if ('audit_failed' !== $code) {
                self::assertStringNotContainsString($code, $html, $code);
            }
        }
    }
}
