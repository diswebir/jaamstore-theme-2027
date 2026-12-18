<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Pricing\RestSaleDates;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 9 (E integration): A x B seam with the
 * exact landed core shapes — blockedQueueView row keys
 * (restored_count/total_rows/blocked_at/deadline/conflicts
 * with title+sku), abandon result kind rollback_abandon with
 * every core error code rendered in Persian (actor_mismatch,
 * claim_lost and batch_not_found must not fall through to
 * apply/preview wording), and cumulative progress keys.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
$root = dirname(__DIR__, 2);
foreach (glob($root . '/wp-content/plugins/jaamstore-core/src/*/*.php') as $f) {
    require_once $f;
}
if (!class_exists('WP_Error')) {
    final class WP_Error
    {
        public function __construct(
            private string $code = '',
            private string $message = '',
            private mixed $data = null
        ) {}
        public function get_error_code(): string { return $this->code; }
        public function get_error_data(): mixed { return $this->data; }
    }
}
final class JaamR9eRequest
{
    public function __construct(
        private string $route, private array $params,
        private string $method = 'POST') {}
    public function get_route(): string { return $this->route; }
    public function get_params(): array { return $this->params; }
    public function get_method(): string { return $this->method; }
}
foreach ([
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound9ETest extends TestCase
{
    private array $savedCaps = [];

    protected function setUp(): void
    {
        // Lock cap globals (seed-999 isolation): the batch
        // dispatch guard keys on manage_options, which a
        // prior suite may leave in a shared cap global.
        $this->savedCaps = [];
        foreach (['jaam_a_caps', 'jaam_c_test_caps',
                  'jaam_panel_test_caps', 'jaam_r8b_caps'] as $key) {
            $this->savedCaps[$key] = $GLOBALS[$key] ?? null;
            $GLOBALS[$key] = ['edit_products', 'jaam_edit_prices'];
        }
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        foreach ($this->savedCaps as $key => $value) {
            if (null === $value) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
    }

    private function page(): array
    {
        return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
    }

    public function testExactCoreQueueRowRendersInTheme(): void
    {
        $blockedAt = gmmktime(10, 0, 0, 12, 10, 2026);
        // Exact BulkPriceBatch::blockedQueueView row shape.
        $row = [
            'batch_id' => 'pb_0123456789abcdef',
            'actor_id' => 7, 'source' => 'grid',
            'status' => 'rollback_blocked',
            'created_at' => $blockedAt - 86400,
            'applied_at' => $blockedAt - 86400,
            'blocked_at' => $blockedAt,
            'blocked_since' => $blockedAt,
            'deadline' => $blockedAt + 90 * 86400,
            'retention_deadline' => $blockedAt + 90 * 86400,
            'age_seconds' => 3600,
            'total_rows' => 60,
            'restored_count' => 55, 'restored_total' => 55,
            'conflict_count' => 5,
            'conflicts' => [
                ['id' => 56, 'title' => 'گوشی حذف‌شده', 'sku' => 'A1',
                    'expected_regular' => 1000000, 'expected_sale' => null,
                    'new_regular' => 1050000, 'new_sale' => null],
                ['id' => 57, 'title' => '', 'sku' => 'A2',
                    'expected_regular' => 1000000, 'expected_sale' => null,
                    'new_regular' => 1050000, 'new_sale' => null],
            ],
            'conflict_ids' => [56, 57],
            'conflicts_truncated' => false,
        ];
        $html = PriceEditor::html($this->page(), [], null, [], false,
            [], null, false, [$row],
            ['total' => 1, 'truncated' => false], false);
        self::assertStringContainsString('۵ ردیف تعارض', $html);
        self::assertStringContainsString('۵۵ از ۶۰ ردیف بازگردانده شده', $html);
        self::assertStringContainsString('گوشی حذف‌شده', $html);
        self::assertStringContainsString('محصول شماره ۵۷', $html);
        self::assertStringContainsString(
            CoreOptions::faDigits(gmdate('Y-m-d', $blockedAt + 90 * 86400)),
            $html);
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback_abandon"', $html);
        self::assertStringContainsString(
            'name="jaam_abandon_reason" required maxlength="500"', $html);
        self::assertStringNotContainsString('rollback_blocked', $html);
    }

    public function testEveryCoreAbandonErrorIsPersianAndKindAware(): void
    {
        // Every error abandonBlocked() can return.
        $codes = [
            'abandon_reason_required' => 'دلیل تصمیم نوشته نشده است',
            'batch_not_found' => 'این دسته پیدا نشد',
            'batch_not_blocked' => 'این دسته مسدود نیست',
            'actor_mismatch' => 'کاربر دیگری اعمال کرده است',
            'claim_lost' => 'اقدام دیگری روی همین دسته',
            'audit_failed' => 'ثبت گزارش حسابرسی کنار گذاشتن',
            'abandon_save_failed' => 'کنار گذاشتن بازگردانی انجام نشد',
        ];
        foreach ($codes as $code => $needle) {
            $html = PriceEditor::html($this->page(), [], [
                'kind' => 'rollback_abandon', 'ok' => false,
                'result' => ['ok' => false, 'error' => $code,
                    'batch_id' => 'pb_x', 'status' => null,
                    'restored_count' => 0, 'conflict_count' => 0,
                    'conflict_ids' => []],
                'batch_id' => 'pb_x',
            ]);
            self::assertStringContainsString($needle, $html, $code);
            self::assertStringNotContainsString($code, $html, $code);
            // Never apply/preview wording for an abandon refusal.
            self::assertStringNotContainsString('پیش‌نمایش تازه بگیرید', $html, $code);
            self::assertStringNotContainsString('اعمال انجام نشد', $html, $code);
            self::assertStringNotContainsString(
                'بازگردانی این دسته کنار گذاشته شد', $html, $code);
        }
    }

    public function testAbandonSuccessExactCoreShape(): void
    {
        $html = PriceEditor::html($this->page(), [], [
            'kind' => 'rollback_abandon', 'ok' => true,
            'result' => ['ok' => true, 'error' => null,
                'batch_id' => 'pb_x', 'status' => 'rollback_abandoned',
                'restored_count' => 55, 'conflict_count' => 5,
                'conflict_ids' => [56, 57, 58, 59, 60]],
            'batch_id' => 'pb_x',
        ]);
        self::assertStringContainsString(
            'بازگردانی این دسته کنار گذاشته شد', $html);
        self::assertStringNotContainsString('rollback_abandoned', $html);
    }

    public function testStrictOffsetMinutesDroppedAsWooStores(): void
    {
        // E live: 2027-01-10T13:00:00+03:30 stored
        // 1799575200 (10:00Z) in Woo — WP
        // iso8601_timezone_to_offset drops :30 minutes.
        self::assertSame(1799575200, RestSaleDates::parseLocal(
            '2027-01-10T13:00:00+03:30'));
        self::assertSame(1799571600, RestSaleDates::parseLocal(
            '2027-01-10T12:00:00+03:30'));
    }

    public function testBatchCreateIdDispatchGuard(): void
    {
        $rows = [];
        AuditLog::setWriterForTests(
            function (string $e, int $a, array $d) use (&$rows): bool {
                $rows[] = [$e, $d];
                return true;
            });
        try {
            foreach ([
                ['/wc/v3/products/batch',
                    ['create' => [['id' => [9], 'name' => 'x']]]],
                ['/wc/v3/products/batch',
                    ['create' => [['id' => ['x' => 1]]]]],
                ['/wc/v3/coupons/batch',
                    ['create' => [['id' => 5, 'code' => 'x']]]],
                ['/wc/v3/products/40/variations/batch',
                    ['update' => [['id' => [9]]]]],
                ['/wc/v3/products', ['id' => [9], 'name' => 'x']],
            ] as [$route, $params]) {
                $r = RestSaleDates::guardRestCreateIds(null, null,
                    new JaamR9eRequest($route, $params));
                self::assertInstanceOf(WP_Error::class, $r, $route);
                self::assertSame(403, $r->get_error_data()['status']);
            }
            // Clean shapes pass untouched.
            foreach ([
                ['/wc/v3/products/batch',
                    ['create' => [['name' => 'x']],
                     'update' => [['id' => 5]]]],
                ['/wc/v3/products', ['name' => 'x']],
                ['/wc/v3/orders/batch',
                    ['create' => [['id' => [9]]]]],
            ] as [$route, $params]) {
                self::assertNull(RestSaleDates::guardRestCreateIds(
                    null, null, new JaamR9eRequest($route, $params)),
                    $route);
            }
        } finally {
            AuditLog::setWriterForTests(null);
        }
        self::assertNotEmpty($rows);
    }
}
