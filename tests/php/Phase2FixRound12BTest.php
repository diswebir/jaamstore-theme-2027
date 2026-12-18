<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 12 (B, theme): mixed blocked queue
 * guidance is accurate per batch kind (audit r12
 * ux-ui §2) — the iterative «next rows appear, repeat»
 * promise applies ONLY to a shown batch actually
 * truncated past the 100-line cap; a <=100 batch in the
 * same queue has no hidden rows and must not be
 * promised any. Dead alias tolerance in queue payload
 * parsing is removed (audit r12 architect): grep of
 * the whole core plugin found zero producers of the
 * alias spellings, while the canonical seam
 * (conflict_count/conflicts_truncated/title/sku/
 * new_regular/new_sale/new_stock_status) is always
 * supplied and consumed unchanged.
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

final class Phase2FixRound12BTest extends TestCase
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

    private function queueHtml(array $batches): string
    {
        return PriceEditor::html($this->page(), [], null, [], false,
            [], null, false, $batches,
            ['total' => count($batches), 'truncated' => false],
            false);
    }

    /** @return array<int,array<string,mixed>> */
    private function conflicts(int $n, int $from = 1): array
    {
        $rows = [];
        for ($i = $from; $i < $from + $n; $i++) {
            $rows[] = ['id' => $i, 'title' => 'محصول تعارض ' . $i,
                'sku' => 'SKU-' . $i, 'new_regular' => 1000 * $i,
                'new_sale' => null, 'new_stock_status' => 'instock'];
        }
        return $rows;
    }

    /** @return string[] per-batch <article> chunks, in order */
    private function articles(string $html): array
    {
        $parts = explode('data-jaam-blocked-batch', $html);
        array_shift($parts);
        return $parts;
    }

    public function testMixedQueueGuidanceExactPerSurface(): void
    {
        // One truncated batch (125 conflicts, 100 shown)
        // + one complete batch (3 conflicts, all shown).
        $html = $this->queueHtml([
            ['batch_id' => 'pb_mixbig12', 'conflict_count' => 125,
             'conflicts_truncated' => true,
             'conflicts' => $this->conflicts(100)],
            ['batch_id' => 'pb_mixsmall12', 'conflict_count' => 3,
             'conflicts_truncated' => false,
             'conflicts' => $this->conflicts(3, 201)],
        ]);
        // Queue intro: iterative clause scoped to the
        // truncated kind only, complete-batch clause
        // states no hidden rows. No «هر دسته» promise.
        self::assertStringContainsString(
            'در دسته‌هایی که تعارضشان از ردیف‌های دیده‌شده بیشتر است، '
            . 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را '
            . 'به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
            . 'و تلاش دوباره همان دسته را بزنید؛ ردیف‌های بعدی همان دسته '
            . 'بعد از آن در همین فهرست دیده می‌شوند و همین کار را برای '
            . 'همان دسته تکرار کنید تا تعارضی نماند.', $html);
        self::assertStringContainsString(
            'در بقیه دسته‌های نشان‌داده‌شده همه ردیف‌های تعارض '
            . 'همین‌جا دیده می‌شوند و ردیف پنهانی ندارند؛ اول قیمت و '
            . 'وضعیت موجودی همه ردیف‌های تعارض آن‌ها را به مقدار '
            . 'اعمال‌شده دسته (کنار نام هر محصول) برگردانید و اصلاح را '
            . 'پیش از نخستین برش تلاش دوباره کامل کنید؛ بعد تلاش دوباره '
            . 'همان دسته را بزنید.', $html);
        self::assertStringNotContainsString(
            'همین ردیف‌های دیده‌شده هر دسته', $html);
        self::assertStringNotContainsString('در بعضی دسته‌ها', $html);

        [$big, $small] = $this->articles($html);
        // Truncated batch surface: header + remainder
        // iterative, remainder counted, no fix-all order.
        self::assertStringContainsString(
            'فقط همین ردیف‌ها اینجا دیده می‌شوند؛ قیمت و وضعیت موجودی '
            . 'همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده کنار نامشان '
            . 'برگردانید و تلاش دوباره را بزنید تا بقیه هم در همین '
            . 'فهرست دیده شوند.', $big);
        self::assertStringContainsString(
            'و ۲۵ محصول دیگر هم در تعارض است که اینجا دیده نمی‌شود؛ '
            . 'قیمت فعلی این محصول‌ها بازنویسی نشد. اول همین ردیف‌های '
            . 'دیده‌شده را اصلاح و تلاش دوباره را بزنید؛ بقیه بعد از آن '
            . 'در همین فهرست دیده می‌شوند و همین کار را تکرار کنید تا '
            . 'تعارضی نماند.', $big);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $big);
        self::assertSame(PriceEditor::CONFLICT_LINE_CAP,
            substr_count($big, '<li>'));
        // Complete batch surface: plain per-row header,
        // no hidden-row promise of any kind.
        self::assertStringContainsString(
            'محصول‌های تعارض: قیمت و وضعیت موجودی هر ردیف را '
            . 'به مقدار اعمال‌شده کنار نامش برگردانید.', $small);
        self::assertStringContainsString(
            'قیمت فعلی این محصول‌ها بازنویسی نشد.', $small);
        foreach (['ردیف‌های بعدی', 'تکرار کنید', 'دیده نمی‌شود',
                  'فقط همین ردیف‌ها', 'همین ردیف‌های دیده‌شده'] as $no) {
            self::assertStringNotContainsString($no, $small, $no);
        }
        self::assertSame(3, substr_count($small, '<li>'));
        // Short single-line button text unchanged.
        self::assertSame(2, substr_count($html,
            '>تلاش دوباره بازگردانی دسته</button>'));
    }

    public function testAllTruncatedQueueIntroHasNoCompleteClause(): void
    {
        $html = $this->queueHtml([
            ['batch_id' => 'pb_allbig1', 'conflict_count' => 125,
             'conflicts_truncated' => true,
             'conflicts' => $this->conflicts(100)],
            ['batch_id' => 'pb_allbig2', 'conflict_count' => 101,
             'conflicts_truncated' => true,
             'conflicts' => $this->conflicts(100, 301)],
        ]);
        self::assertStringContainsString(
            'در دسته‌هایی که تعارضشان از ردیف‌های دیده‌شده بیشتر است،',
            $html);
        self::assertStringNotContainsString('ردیف پنهانی ندارند', $html);
        self::assertStringNotContainsString(
            'پیش از نخستین برش تلاش دوباره', $html);
    }

    public function testAllCompleteQueueIntroHasNoIterativePromise(): void
    {
        $html = $this->queueHtml([
            ['batch_id' => 'pb_allsmall1', 'conflict_count' => 2,
             'conflicts_truncated' => false,
             'conflicts' => $this->conflicts(2)],
            ['batch_id' => 'pb_allsmall2', 'conflict_count' => 1,
             'conflicts_truncated' => false,
             'conflicts' => $this->conflicts(1, 401)],
        ]);
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض را '
            . 'به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
            . 'و اصلاح را پیش از نخستین برش تلاش دوباره کامل کنید؛ '
            . 'بعد تلاش دوباره را بزنید.', $html);
        foreach (['ردیف‌های بعدی', 'تکرار کنید تا تعارضی نماند',
                  'ردیف پنهانی ندارند'] as $no) {
            self::assertStringNotContainsString($no, $html, $no);
        }
    }

    public function testDeadAliasToleranceRemovedFromSource(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php');
        // Zero core producers (grep, audit r12 architect):
        // none of these spellings may be consumed again.
        foreach (['conflict_rows', 'shown_conflicts', 'conflict_lines',
                  'product_sku', 'product_title', 'regular_after',
                  'sale_after', 'stock_after', 'applied_regular',
                  'applied_sale', 'applied_stock_status',
                  'applied_values', 'truncated_conflicts',
                  'conflictsTruncated', 'conflicts_count',
                  'total_conflicts', 'conflict_total',
                  'conflicts_total', 'total_batches', 'queue_total',
                  'batches_total', 'rows_total', 'prune_deadline',
                  'delete_after', 'cumulative_restored',
                  'rollbackBlockedQueueView', 'listBlockedBatches',
                  "'aggregate'", "'totals'"] as $dead) {
            self::assertStringNotContainsString($dead, $src, $dead);
        }
        // Canonical seam still consumed exactly.
        foreach (["'conflict_count'", "'conflicts_truncated'",
                  "'title'", "'sku'", "'new_regular'", "'new_sale'",
                  "'new_stock_status'", 'blockedQueueView('] as $live) {
            self::assertStringContainsString($live, $src, $live);
        }
    }
}
