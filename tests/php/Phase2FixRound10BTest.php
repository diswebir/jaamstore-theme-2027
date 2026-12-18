<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 10 (B): conflict line carries name +
 * SKU (bdi) + applied regular/sale Persian amounts +
 * applied stock status in Persian, in the persistent
 * blocked queue AND the immediate blocked result (core A
 * supplies new_regular/new_sale/new_stock_status;
 * absent keys never fabricated — dead alias tolerance
 * removed in fix round 12);
 * deadline is a labelled Gregorian date+time+timezone
 * instant (no Jalali helper exists); abandon reason input
 * has panel styling; queue render is payload-bounded
 * (5 batches / 10 forms / 100 lines each, remainder
 * announced).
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

final class Phase2FixRound10BTest extends TestCase
{
    protected function setUp(): void
    {
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
        $GLOBALS['jaam_test_timezone'] = 'UTC';
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        unset($GLOBALS['jaam_test_timezone']);
    }

    private function page(): array
    {
        return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
    }

    private function queueHtml(array $batches, ?array $meta = null): string
    {
        return PriceEditor::html($this->page(), [], null, [], false,
            [], null, false, $batches,
            $meta ?? ['total' => count($batches), 'truncated' => false],
            false);
    }

    private function conflict(): array
    {
        return ['id' => 11, 'title' => 'گوشی تعارضی',
            'sku' => 'IP17-256-BLK',
            'new_regular' => 500000, 'new_sale' => 450000,
            'new_stock_status' => 'outofstock'];
    }

    public function testQueueConflictLineAppliedTarget(): void
    {
        $html = $this->queueHtml([[
            'batch_id' => 'pb_blocked_abc123', 'conflict_count' => 2,
            'conflicts' => [$this->conflict(), [
                'id' => 12, 'title' => '', 'sku' => '',
                'new_regular' => 120000, 'new_sale' => null,
                'new_stock_status' => 'instock']],
            'restored_count' => 1, 'total_rows' => 3,
        ]]);
        self::assertStringContainsString('گوشی تعارضی', $html);
        self::assertStringContainsString(
            '(کد کالا: <bdi dir="ltr">IP17-256-BLK</bdi>)', $html);
        self::assertStringContainsString(
            'قیمت اعمال‌شده دسته: عادی ۵۰۰٬۰۰۰ تومان، '
            . 'فروش ویژه ۴۵۰٬۰۰۰ تومان', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: ناموجود', $html);
        // Deleted product: number fallback, sale absence
        // stated, stock target still executable.
        self::assertStringContainsString('محصول شماره ۱۲', $html);
        self::assertStringContainsString(
            'عادی ۱۲۰٬۰۰۰ تومان، فروش ویژه ندارد', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: موجود', $html);
        // (stock filter select legitimately carries the code)
        self::assertStringNotContainsString('new_stock_status', $html);
        self::assertStringNotContainsString('new_regular', $html);
    }

    public function testImmediateBlockedResultAppliedTarget(): void
    {
        $html = PriceEditor::html($this->page(), [], [
            'kind' => 'rollback', 'batch_id' => 'pb_r10',
            'result' => ['ok' => false, 'error' => 'all_conflicts',
                'complete' => true, 'restored' => [],
                'conflicts' => [$this->conflict()],
                'conflict_count' => 1,
                'progress' => ['total' => 1, 'restored' => 0,
                    'remaining' => 0]]]);
        self::assertStringContainsString(
            '(کد کالا: <bdi dir="ltr">IP17-256-BLK</bdi>)', $html);
        self::assertStringContainsString(
            'قیمت اعمال‌شده دسته: عادی ۵۰۰٬۰۰۰ تومان، '
            . 'فروش ویژه ۴۵۰٬۰۰۰ تومان', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: ناموجود', $html);
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض را '
            . 'به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید',
            $html);
        self::assertStringNotContainsString('all_conflicts', $html);
    }

    public function testCanonicalKeysAndAbsentKeys(): void
    {
        $html = $this->queueHtml([[
            'batch_id' => 'pb_canon1', 'conflict_count' => 2,
            'conflicts' => [
                ['id' => 21, 'title' => 'ساعت تعارضی', 'sku' => 'W-1',
                 'new_regular' => '800000', 'new_sale' => null,
                 'new_stock_status' => 'onbackorder'],
                // No applied keys at all: nothing fabricated,
                // unknown stock code never prints raw.
                ['id' => 22, 'title' => 'هدفون تعارضی',
                 'new_stock_status' => 'weird_status'],
            ]]]);
        self::assertStringContainsString(
            'عادی ۸۰۰٬۰۰۰ تومان، فروش ویژه ندارد', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: پیش‌فروش', $html);
        self::assertStringContainsString('هدفون تعارضی', $html);
        self::assertStringNotContainsString('weird_status', $html);
        self::assertSame(1, substr_count($html, 'قیمت اعمال‌شده دسته:'));
        self::assertSame(1, substr_count($html, 'وضعیت موجودی اعمال‌شده:'));
    }

    public function testApplyConflictsNeverLabelledApplied(): void
    {
        $html = PriceEditor::html($this->page(), [], [
            'kind' => 'apply', 'batch_id' => 'pb_r10', 'token' => 't',
            'result' => ['ok' => true, 'error' => null,
                'complete' => true, 'applied' => [1], 'held' => [],
                'conflicts' => [$this->conflict()],
                'conflict_count' => 1, 'progress' => []]]);
        self::assertStringContainsString('گوشی تعارضی', $html);
        self::assertStringContainsString(
            '<bdi dir="ltr">IP17-256-BLK</bdi>', $html);
        self::assertStringNotContainsString('قیمت اعمال‌شده دسته:', $html);
        self::assertStringNotContainsString(
            'وضعیت موجودی اعمال‌شده:', $html);
    }

    public function testDeadlineLabelledGregorianDateTimeTimezone(): void
    {
        $GLOBALS['jaam_test_timezone'] = 'Asia/Tehran';
        $blockedAt = gmmktime(10, 0, 0, 12, 10, 2026);
        $deadline = gmmktime(10, 0, 0, 3, 10, 2027);
        $html = $this->queueHtml([[
            'batch_id' => 'pb_deadline1', 'conflict_count' => 1,
            'conflicts' => [$this->conflict()],
            'blocked_at' => $blockedAt, 'deadline' => $deadline]]);
        // 10:00 UTC is 13:30 in Tehran; exact instant,
        // labelled Gregorian, never a bare Jalali-looking date.
        self::assertStringContainsString(
            '۲۰۲۶-۱۲-۱۰ میلادی، ساعت ۱۳:۳۰', $html);
        self::assertStringContainsString(
            'تا ۲۰۲۷-۰۳-۱۰ میلادی، ساعت ۱۳:۳۰', $html);
        self::assertStringContainsString(
            '(منطقه زمانی <bdi dir="ltr">Asia/Tehran</bdi>)', $html);
        self::assertStringContainsString('پیش از آن لحظه', $html);
        self::assertStringNotContainsString('پیش از آن تاریخ', $html);
    }

    public function testQueueRenderBoundBatchesAndFormsAnnounced(): void
    {
        $batches = [];
        for ($i = 1; $i <= 12; $i++) {
            $batches[] = ['batch_id' => 'pb_q' . $i,
                'conflict_count' => 1,
                'conflicts' => [['id' => $i,
                    'title' => 'محصول صف ' . $i,
                    'new_regular' => 1000, 'new_sale' => null,
                    'new_stock_status' => 'instock']]];
        }
        $html = $this->queueHtml($batches,
            ['total' => 12, 'truncated' => true]);
        self::assertSame(PriceEditor::BLOCKED_QUEUE_CAP,
            substr_count($html, 'data-jaam-blocked-batch'));
        self::assertSame(PriceEditor::BLOCKED_QUEUE_CAP,
            substr_count($html,
                'name="action" value="jaam_price_rollback_abandon"'));
        self::assertSame(PriceEditor::BLOCKED_QUEUE_CAP,
            substr_count($html, 'class="jaam-abandon-reason"')
                + substr_count($html, 'jaam-touch jaam-abandon-reason'));
        self::assertStringContainsString(
            'فقط ۵ دسته اول از ۱۲ دسته نشان داده شده و ۷ دسته دیگر',
            $html);
        self::assertStringContainsString('محصول صف 5', $html);
        self::assertStringNotContainsString('محصول صف 6', $html);
        self::assertStringContainsString('دسته‌های بازگردانی مسدود (۱۲ دسته)',
            $html);
    }

    public function testQueueConflictLinesBoundedAt100(): void
    {
        $conflicts = [];
        for ($i = 1; $i <= 125; $i++) {
            $conflicts[] = ['id' => $i, 'title' => 'محصول تعارض ' . $i,
                'sku' => 'SKU-' . $i, 'new_regular' => 1000 * $i,
                'new_sale' => null, 'new_stock_status' => 'instock'];
        }
        $html = $this->queueHtml([['batch_id' => 'pb_big1',
            'conflict_count' => 125, 'conflicts' => $conflicts]]);
        self::assertSame(PriceEditor::CONFLICT_LINE_CAP,
            substr_count($html, '<li>'));
        self::assertStringContainsString('محصول تعارض 100', $html);
        self::assertStringNotContainsString('محصول تعارض 101', $html);
        self::assertStringContainsString('و ۲۵ محصول دیگر', $html);
    }

    public function testAbandonReasonPanelStylingInSourceAndBundle(): void
    {
        $root = dirname(__DIR__, 2);
        $css = (string) file_get_contents(
            $root . '/wp-content/themes/jaamstore/assets/css/admin-panel.css');
        self::assertStringContainsString(
            ".jaam-price-editor input[type='text']", $css);
        self::assertStringContainsString('.jaam-abandon-reason', $css);
        self::assertStringContainsString('.jaam-abandon-form label', $css);
        self::assertStringContainsString('.jaam-conflict-list', $css);
        $bundle = (string) file_get_contents(
            $root . '/wp-content/themes/jaamstore/assets/css/bundles/bundle-admin.css');
        self::assertStringContainsString('jaam-abandon-reason', $bundle);
        self::assertStringContainsString('jaam-conflict-list', $bundle);
    }
}
