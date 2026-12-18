<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 11 (B): >100-conflict guidance is
 * iterative on BOTH surfaces (queue + immediate blocked
 * result) — fix the shown rows, press retry, hidden rows
 * surface in the same list, repeat — never «fix all
 * before the first retry slice» when applied targets
 * past the cap are invisible (audit r11 ux-ui §3).
 * <=100 keeps the fix-all-first wording. The canonical
 * core payload (conflict_count/conflicts_truncated/
 * title/sku/new_*) is consumed as supplied — dead alias
 * tolerance was removed in fix round 12 (zero core
 * producers, audit r12 architect); queue render cap
 * stays 5 batches x 100 lines.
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

final class Phase2FixRound11BTest extends TestCase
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

    /** @return array<int,array<string,mixed>> */
    private function conflicts(int $n): array
    {
        $rows = [];
        for ($i = 1; $i <= $n; $i++) {
            $rows[] = ['id' => $i, 'title' => 'محصول تعارض ' . $i,
                'sku' => 'SKU-' . $i, 'new_regular' => 1000 * $i,
                'new_sale' => null, 'new_stock_status' => 'instock'];
        }
        return $rows;
    }

    private function immediateHtml(array $result): string
    {
        return PriceEditor::html($this->page(), [], [
            'kind' => 'rollback', 'batch_id' => 'pb_r11',
            'result' => $result]);
    }

    public function testQueueOver100GuidanceIsIterative(): void
    {
        $html = $this->queueHtml([['batch_id' => 'pb_big11',
            'conflict_count' => 125,
            'conflicts' => $this->conflicts(125)]]);
        self::assertSame(PriceEditor::CONFLICT_LINE_CAP,
            substr_count($html, '<li>'));
        // Intro + list header + remainder all iterative.
        self::assertStringContainsString(
            'در دسته‌هایی که تعارضشان از ردیف‌های دیده‌شده بیشتر است، '
            . 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را',
            $html);
        self::assertStringContainsString(
            'فقط همین ردیف‌ها اینجا دیده می‌شوند', $html);
        self::assertStringContainsString(
            'و ۲۵ محصول دیگر هم در تعارض است که اینجا دیده نمی‌شود',
            $html);
        self::assertStringContainsString(
            'اول همین ردیف‌های دیده‌شده را اصلاح و تلاش دوباره را بزنید؛ '
            . 'بقیه بعد از آن در همین فهرست دیده می‌شوند و همین کار را '
            . 'تکرار کنید تا تعارضی نماند', $html);
        // The unexecutable all-rows order is gone.
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
        self::assertStringNotContainsString(
            'همه ردیف‌های تعارض را', $html);
        self::assertStringContainsString(
            'تلاش دوباره بازگردانی دسته', $html);
    }

    public function testQueueAtOrUnder100KeepsFixAllFirst(): void
    {
        $html = $this->queueHtml([['batch_id' => 'pb_small11',
            'conflict_count' => 2,
            'conflicts' => $this->conflicts(2)]]);
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض را '
            . 'به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
            . 'و اصلاح را پیش از نخستین برش تلاش دوباره کامل کنید',
            $html);
        self::assertStringNotContainsString(
            'همین ردیف‌های دیده‌شده', $html);
    }

    public function testImmediateOver100GuidanceIsIterative(): void
    {
        // Aggregate style: only the shown 100 rows ship,
        // the true total rides in conflict_count.
        $html = $this->immediateHtml([
            'ok' => false, 'error' => 'all_conflicts',
            'complete' => true, 'restored' => [],
            'conflicts' => $this->conflicts(100),
            'conflict_count' => 250,
            'progress' => ['total' => 250, 'restored' => 0,
                'remaining' => 0]]);
        self::assertSame(PriceEditor::CONFLICT_LINE_CAP,
            substr_count($html, '<li>'));
        self::assertStringContainsString('تعارض: ۲۵۰', $html);
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را '
            . 'به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
            . 'و تلاش دوباره را بزنید تا بقیه هم در همین فهرست دیده شوند',
            $html);
        self::assertStringContainsString(
            'و ۱۵۰ محصول دیگر هم در تعارض است که اینجا دیده نمی‌شود',
            $html);
        self::assertStringContainsString(
            'ردیف‌های بعدی بعد از آن در همین فهرست دیده می‌شوند '
            . 'و همین کار را برای آن‌ها هم تکرار کنید تا تعارضی نماند',
            $html);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
        self::assertStringNotContainsString(
            'همه ردیف‌ها را به مقدار اعمال‌شده', $html);
        self::assertStringContainsString(
            'تلاش دوباره بازگردانی دسته', $html);
    }

    public function testImmediateAtOrUnder100KeepsFixAllFirst(): void
    {
        $html = $this->immediateHtml([
            'ok' => false, 'error' => 'all_conflicts',
            'complete' => true, 'restored' => [],
            'conflicts' => $this->conflicts(2),
            'conflict_count' => 2,
            'progress' => ['total' => 2, 'restored' => 0,
                'remaining' => 0]]);
        self::assertStringContainsString(
            'پیش از نخستین برش تلاش دوباره کامل کنید', $html);
        self::assertStringNotContainsString(
            'همین ردیف‌های دیده‌شده', $html);
    }

    public function testTruncatedFlagWithoutCountIterativeNoInventedNumber(): void
    {
        $html = $this->queueHtml([['batch_id' => 'pb_trunc11',
            'conflict_count' => 3, 'conflicts_truncated' => true,
            'conflicts' => $this->conflicts(3)]]);
        self::assertStringContainsString(
            'محصول‌های تعارض دیگری هم هست که اینجا دیده نمی‌شود',
            $html);
        self::assertStringContainsString(
            'همین ردیف‌های دیده‌شده', $html);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
        self::assertDoesNotMatchRegularExpression(
            '/و [۰-۹]+ محصول دیگر هم در تعارض است/', $html);
    }

    public function testCanonicalCorePayload(): void
    {
        // Exact core seam (r12): conflict_count +
        // conflicts_truncated + title/sku/new_* always
        // supplied; restored/total from real core keys.
        $html = $this->queueHtml([[
            'batch_id' => 'pb_canon11',
            'conflict_count' => 130,
            'conflicts_truncated' => true,
            'restored_count' => 7, 'total_rows' => 137,
            'conflicts' => [
                ['id' => 31, 'title' => 'گوشی جایگزین',
                 'sku' => 'ALT-31',
                 'new_regular' => 700000, 'new_sale' => null,
                 'new_stock_status' => 'outofstock'],
                ['id' => 32, 'title' => 'ساعت جایگزین',
                 'sku' => 'ALT-32',
                 'new_regular' => 800000, 'new_sale' => 750000,
                 'new_stock_status' => 'onbackorder'],
            ]]]);
        self::assertStringContainsString('۱۳۰ ردیف تعارض', $html);
        self::assertStringContainsString(
            '۷ از ۱۳۷ ردیف بازگردانده شده', $html);
        self::assertStringContainsString(
            '(کد کالا: <bdi dir="ltr">ALT-31</bdi>)', $html);
        self::assertStringContainsString(
            'عادی ۷۰۰٬۰۰۰ تومان، فروش ویژه ندارد', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: ناموجود', $html);
        self::assertStringContainsString(
            'عادی ۸۰۰٬۰۰۰ تومان، فروش ویژه ۷۵۰٬۰۰۰ تومان', $html);
        self::assertStringContainsString(
            'وضعیت موجودی اعمال‌شده: پیش‌فروش', $html);
        // Remainder from the true conflict_count, iterative.
        self::assertStringContainsString(
            'و ۱۲۸ محصول دیگر هم در تعارض است که اینجا دیده نمی‌شود',
            $html);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
    }

    public function testQueueRenderCap5x100NoRegression(): void
    {
        $batches = [];
        for ($b = 1; $b <= 7; $b++) {
            $batches[] = ['batch_id' => 'pb_cap' . $b,
                'conflict_count' => 125,
                'conflicts' => $this->conflicts(125)];
        }
        $html = $this->queueHtml($batches,
            ['total' => 7, 'truncated' => true]);
        self::assertSame(PriceEditor::BLOCKED_QUEUE_CAP,
            substr_count($html, 'data-jaam-blocked-batch'));
        self::assertSame(
            PriceEditor::BLOCKED_QUEUE_CAP
                * PriceEditor::CONFLICT_LINE_CAP,
            substr_count($html, '<li>'));
        self::assertSame(PriceEditor::BLOCKED_QUEUE_CAP,
            substr_count($html,
                'name="action" value="jaam_price_rollback_abandon"'));
        self::assertStringContainsString(
            'فقط ۵ دسته اول از ۷ دسته نشان داده شده و ۲ دسته دیگر',
            $html);
        self::assertStringContainsString(
            'همین ردیف‌های دیده‌شده', $html);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
    }

    public function testQueueLookupCoordinationInSource(): void
    {
        // Core-supplied title+sku keys (filled or empty)
        // must not re-trigger the theme rowsByIds lookup
        // just because sku is empty (r11 seo-perf).
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php');
        self::assertStringContainsString(
            "array_key_exists('sku', \$c)", $src);
        self::assertStringContainsString('$coreSupplied', $src);
        self::assertStringNotContainsString(
            "needsTitle || empty(\$c['sku'])", $src);
    }
}
