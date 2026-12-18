<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 6 (E integration): panel rollback
 * continuation UX. The core handler returns
 * complete/progress/batch_id and resubmitting the rollback
 * form runs the next bounded slice; the panel must render
 * Persian progress + a continue form for incomplete slices
 * (and a retry for claim_lost), never for a sealed rollback.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . $path;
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

final class Phase2FixRound6ETest extends TestCase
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

    private function resultHtml(array $result): string
    {
        return PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], $result
        );
    }

    public function testIncompleteRollbackRendersProgressAndContinueForm(): void
    {
        $html = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r6e',
            'result' => [
                'ok' => true, 'error' => null, 'complete' => false,
                'restored' => range(1, 25), 'conflicts' => [],
                'progress' => ['total' => 60, 'restored' => 25,
                    'remaining' => 35, 'complete' => false],
            ],
        ]);
        self::assertStringContainsString('data-jaam-rollback-progress', $html);
        self::assertStringContainsString('۲۵ از ۶۰ ردیف بازگردانده شده', $html);
        self::assertStringContainsString('۳۵ ردیف مانده است', $html);
        self::assertStringContainsString('ادامه بازگردانی دسته', $html);
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback"', $html);
        self::assertStringContainsString(
            'name="batch_id" value="batch-r6e"', $html);
    }

    public function testClaimLostRollbackOffersRetryAndSealedDoesNot(): void
    {
        $lost = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r6e',
            'result' => [
                'ok' => false, 'error' => 'claim_lost',
                'complete' => false, 'restored' => [],
                'conflicts' => [], 'progress' => [],
            ],
        ]);
        self::assertStringContainsString(
            'یک برش دیگر از بازگردانی همین دسته در حال اجراست', $lost);
        self::assertStringContainsString('ادامه بازگردانی دسته', $lost);

        $sealed = $this->resultHtml([
            'kind' => 'rollback', 'batch_id' => 'batch-r6e',
            'result' => [
                'ok' => true, 'error' => null, 'complete' => true,
                'restored' => [1, 2], 'conflicts' => [],
                'progress' => ['total' => 2, 'restored' => 2,
                    'remaining' => 0, 'complete' => true],
            ],
        ]);
        self::assertStringNotContainsString('ادامه بازگردانی دسته', $sealed);
        self::assertStringNotContainsString('data-jaam-rollback-progress', $sealed);
    }
}
