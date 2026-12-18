<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 8 (B): flat handler errors never render as
 * false success, every CSV row error code renders Persian with
 * a next step, held reject/approve audit_failed says the action
 * stands, partial/all-conflict rollback renders the retry form
 * with bounded product names and fix-before-first-slice order,
 * and the silent surfaces (held-queue failure, migration
 * dismiss persistence, search-index gated fields) are honest.
 * Shapes below mirror the exact PricingHooks handler payloads.
 */

require_once __DIR__ . '/wp-stubs.php';
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        $caps = array_merge($GLOBALS['jaam_a_caps'] ?? [],
            $GLOBALS['jaam_panel_test_caps'] ?? [],
            $GLOBALS['jaam_c_test_caps'] ?? [],
            $GLOBALS['jaam_r8b_caps'] ?? []);
        return in_array($cap, $caps, true);
    }
}
if (!function_exists('check_ajax_referer')) {
    function check_ajax_referer(string $action, $queryArg = false, bool $die = true)
    {
        return 'nonce-' . $action === ($_REQUEST['_wpnonce'] ?? '') ? 1 : false;
    }
}
if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => true, 'status' => $status, 'data' => $data]));
    }
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => false, 'status' => $status, 'data' => $data]));
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_r8b_user_id'] ?? 0);
    }
}
if (!function_exists('update_user_meta')) {
    function update_user_meta($userId, $key, $value)
    {
        if (!empty($GLOBALS['jaam_r8b_meta_fail'])) {
            return false;
        }
        $GLOBALS['jaam_r8b_user_meta'][(int) $userId][(string) $key] = $value;
        return true;
    }
    function get_user_meta($userId, $key = '', $single = false)
    {
        return $GLOBALS['jaam_r8b_user_meta'][(int) $userId][(string) $key] ?? '';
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

final class Phase2FixRound8BTest extends TestCase
{
    protected function setUp(): void
    {
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
        $GLOBALS['jaam_r8b_caps'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_panel_test_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        $GLOBALS['jaam_r8b_user_meta'] = [];
        $GLOBALS['jaam_r8b_meta_fail'] = false;
        $GLOBALS['jaam_r8b_user_id'] = 0;
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_c_test_user_id'] = 0;
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        $GLOBALS['jaam_r8b_caps'] = [];
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_panel_test_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        $GLOBALS['jaam_r8b_user_meta'] = [];
        $GLOBALS['jaam_r8b_meta_fail'] = false;
        $GLOBALS['jaam_r8b_user_id'] = 0;
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_c_test_user_id'] = 0;
        unset($_REQUEST['_wpnonce']);
    }

    private function resultHtml(array $result, bool $canApplyHeld = false): string
    {
        return PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], $result, [], $canApplyHeld
        );
    }

    private function assertPersianError(string $html, string $code, string $needle): void
    {
        self::assertStringContainsString($needle, $html, $code);
        self::assertStringNotContainsString('نتیجه انجام شد', $html, $code);
        if ('' !== $code) {
            self::assertStringNotContainsString($code, $html, $code);
        }
    }

    /** Exact flat held-child / preview handler shapes (r8 §1). */
    #[\PHPUnit\Framework\Attributes\DataProvider('flatErrors')]
    public function testFlatHandlerErrorsRenderPersianNeverSuccess(
        array $result, string $code, string $needle
    ): void {
        $this->assertPersianError($this->resultHtml($result), $code, $needle);
    }

    public static function flatErrors(): array
    {
        $child = static fn (string $e, array $extra = []): array => [
            ['kind' => 'held_child', 'ok' => false, 'error' => $e] + $extra,
            $e,
        ];
        return [
            'child not found' => [...$child('batch_not_found'), 'این دسته پیدا نشد'],
            'parent not applied' => [...$child('parent_not_applied'),
                'دسته اصلی هنوز اعمال نشده است'],
            'child exists' => [...$child('held_child_exists',
                ['batch_id' => 'pb_child']), 'قبلاً دسته فرزند ساخته شده است'],
            'superseded' => [...$child('held_superseded', ['superseded' => 2]),
                'پیشنهاد تازه‌تری در صف تصمیم هست'],
            'no held rows' => [...$child('no_held_rows'),
                'ردیف نگه‌داشته‌ای برای بررسی نیست'],
            'percent invalid' => [
                ['kind' => 'preview', 'ok' => false, 'error' => 'percent_invalid'],
                'percent_invalid', 'درصد واردشده معتبر نیست'],
            'child forbidden nested' => [
                ['kind' => 'held_child',
                    'result' => ['ok' => false, 'error' => 'forbidden']],
                'forbidden', 'اجازه این اقدام را ندارید'],
            'unknown flat code' => [...$child('some_future_code'),
                'دسته فرزند ساخته نشد'],
        ];
    }

    public function testCsvFileTooLargeNullPreviewIsNotSuccess(): void
    {
        $html = $this->resultHtml([
            'kind' => 'csv_preview', 'preview' => null,
            'errors' => [['line' => 0, 'sku' => '',
                'error' => 'file_too_large_or_missing']],
        ]);
        $this->assertPersianError($html, 'file_too_large_or_missing',
            'حجمش از سقف مجاز (۲ مگابایت) بیشتر است');
        // Sentence once (r9 UX): no duplicated «فایل: …» list
        // entry under the identical summary sentence.
        self::assertSame(1, substr_count($html,
            'حجمش از سقف مجاز (۲ مگابایت) بیشتر است'));
        self::assertStringNotContainsString('ردیف ۰', $html);
    }

    /** Every PriceCsv code + the handler file code (r8 §2). */
    #[\PHPUnit\Framework\Attributes\DataProvider('csvErrors')]
    public function testCsvRowErrorsPersianAllCodes(
        string $code, int $line, string $needle
    ): void {
        $html = $this->resultHtml([
            'kind' => 'csv_preview', 'batch_id' => 'pb_csv', 'token' => 'tok',
            'preview' => [
                'rows' => [],
                'counts' => ['changed' => 1, 'held' => 0,
                    'unchanged' => 0, 'invalid' => 0],
            ],
            'errors' => [['line' => $line, 'sku' => 'SKU-9', 'error' => $code]],
        ]);
        $this->assertPersianError($html, $code, $needle);
        self::assertStringContainsString(
            $line > 0 ? 'ردیف ' . ['۱', '۲', '۳'][$line - 1] . ':' : 'فایل:',
            $html, $code);
        self::assertStringContainsString('بارگذاری کنید', $html, $code);
    }

    public static function csvErrors(): array
    {
        return [
            'bad header' => ['bad_header', 1, 'سربرگ فایل درست نیست'],
            'bad columns' => ['bad_column_count', 3, 'تعداد ستون‌های این ردیف درست نیست'],
            'missing sku' => ['missing_sku', 3, 'کد کالا (SKU) این ردیف خالی است'],
            'duplicate sku' => ['duplicate_sku', 3, 'در فایل تکرار شده است'],
            'duplicate in catalog' => ['duplicate_sku_in_catalog', 3,
                'روی چند محصول ثبت شده است'],
            'unknown sku' => ['unknown_sku', 3, 'در فروشگاه پیدا نشد'],
            'invalid regular' => ['invalid_regular_price', 3,
                'قیمت عادی این ردیف عدد معتبر نیست'],
            'invalid sale' => ['invalid_sale_price', 3,
                'قیمت فروش ویژه این ردیف عدد معتبر نیست'],
            'price too large' => ['price_too_large', 3, 'بیش از حد بزرگ است'],
            'sale not below' => ['sale_not_below_regular', 3,
                'باید از قیمت عادی کمتر باشد'],
            'invalid stock' => ['invalid_stock_status', 3,
                'وضعیت موجودی این ردیف معتبر نیست'],
            'too many rows' => ['too_many_rows', 0, 'به چند بخش کوچک‌تر تقسیم کنید'],
            'file too large' => ['file_too_large', 0, 'فایل کوچک‌تری انتخاب کنید'],
            'file missing' => ['file_too_large_or_missing', 0,
                'فایل CSV درست را انتخاب کنید'],
            'unknown code' => ['some_future_csv_code', 2, 'این ردیف خوانده نشد'],
        ];
    }

    public function testCsvErrorsNameSkuAndAreBounded(): void
    {
        $errors = [];
        for ($i = 0; $i < 105; $i++) {
            $errors[] = ['line' => $i + 2, 'sku' => 'SKU-' . $i,
                'error' => 'unknown_sku'];
        }
        $html = $this->resultHtml([
            'kind' => 'csv_preview', 'batch_id' => 'pb_csv', 'token' => 'tok',
            'preview' => ['rows' => [], 'counts' => ['changed' => 0,
                'held' => 0, 'unchanged' => 0, 'invalid' => 0]],
            'errors' => $errors,
        ]);
        self::assertSame(100, substr_count($html, '<li>ردیف'));
        self::assertStringContainsString('۵ خطای دیگر', $html);
        self::assertStringContainsString(
            'کد کالا: <bdi dir="ltr">SKU-0</bdi>', $html);
        self::assertStringNotContainsString('unknown_sku', $html);
    }

    /** Held reject/approve: every core code, audit stands (r8 §3). */
    #[\PHPUnit\Framework\Attributes\DataProvider('heldDecisionErrors')]
    public function testHeldDecisionErrorsPersian(
        string $kind, string $code, string $needle
    ): void {
        $html = $this->resultHtml([
            'kind' => $kind, 'ok' => false,
            'result' => ['ok' => false, 'error' => $code],
        ], true);
        $this->assertPersianError($html, $code, $needle);
    }

    public static function heldDecisionErrors(): array
    {
        return [
            'reject forbidden' => ['held_reject', 'forbidden', 'تصمیم با مدیر کل است'],
            'reject not found' => ['held_reject', 'batch_not_found', 'این دسته پیدا نشد'],
            'reject parent' => ['held_reject', 'parent_not_applied',
                'دسته اصلی هنوز اعمال نشده است'],
            'reject row gone' => ['held_reject', 'held_row_not_found',
                'شاید قبلاً تعیین تکلیف شده باشد'],
            'reject child applying' => ['held_reject', 'held_child_applying',
                'دسته فرزند این ردیف در حال اعمال است'],
            'reject save failed' => ['held_reject', 'reject_save_failed',
                'رد کردن ردیف ثبت نشد'],
            'reject audit' => ['held_reject', 'audit_failed',
                'رد شد و قیمت فعلی محصول سر جایش ماند، ولی ثبت گزارش حسابرسی انجام نشد'],
            'approve forbidden' => ['held_approve', 'forbidden', 'تصمیم با مدیر کل است'],
            'approve not found' => ['held_approve', 'batch_not_found', 'این دسته پیدا نشد'],
            'approve parent' => ['held_approve', 'parent_not_applied',
                'دسته اصلی هنوز اعمال نشده است'],
            'approve child exists' => ['held_approve', 'held_child_exists',
                'قبلاً دسته فرزند ساخته شده است'],
            'approve superseded' => ['held_approve', 'held_superseded',
                'پیشنهاد تازه‌تری در صف هست'],
            'approve row gone' => ['held_approve', 'held_row_not_found',
                'شاید قبلاً تعیین تکلیف شده باشد'],
            'approve conflict' => ['held_approve', 'held_conflict',
                'از زمان نگه‌داشته‌شدن عوض شده است'],
            'approve writer' => ['held_approve', 'held_writer_error',
                'هنگام ثبت قیمت خطای داخلی رخ داد'],
            'approve invalid' => ['held_approve', 'held_row_invalid',
                'این ردیف دیگر معتبر نیست'],
            'approve failed' => ['held_approve', 'held_approve_failed',
                'قبول ردیف انجام نشد'],
            'approve audit' => ['held_approve', 'audit_failed',
                'قبول و اعمال شد، ولی ثبت گزارش حسابرسی انجام نشد'],
            'approve token expired' => ['held_approve', 'token_expired',
                'مهلت ادامه این اعمال گذشته است'],
            'approve claim' => ['held_approve', 'claim_lost',
                'برش دیگر از اعمال همین دسته در حال اجراست'],
        ];
    }

    public function testHeldAuditFailedSaysActionStandsNotUndone(): void
    {
        $reject = $this->resultHtml(['kind' => 'held_reject', 'ok' => false,
            'result' => ['ok' => false, 'error' => 'audit_failed']], true);
        self::assertStringContainsString('اقدام انجام شده است', $reject);
        self::assertStringContainsString('دوباره ردش نکنید', $reject);
        self::assertStringNotContainsString('رد کردن ردیف انجام نشد', $reject);

        $approve = $this->resultHtml(['kind' => 'held_approve', 'ok' => false,
            'result' => ['ok' => false, 'error' => 'audit_failed']], true);
        self::assertStringContainsString('اقدام انجام شده است', $approve);
        self::assertStringContainsString('دوباره قبولش نکنید', $approve);
        self::assertStringNotContainsString('قبول ردیف انجام نشد', $approve);
    }

    /** Partial-conflict rollback: retry + names + order (r8 §4). */
    #[\PHPUnit\Framework\Attributes\DataProvider('blockedRollbacks')]
    public function testBlockedRollbackRetryFormNamesAndOrder(array $result): void
    {
        $html = $this->resultHtml($result);
        self::assertStringContainsString('تلاش دوباره بازگردانی دسته', $html);
        self::assertStringContainsString('data-jaam-continue-submit', $html);
        self::assertStringContainsString(
            'name="action" value="jaam_price_rollback"', $html);
        self::assertStringContainsString('name="batch_id" value="pb_r8"', $html);
        self::assertStringContainsString('محصول‌های تعارض:', $html);
        self::assertStringContainsString('گوشی تعارضی', $html);
        self::assertStringContainsString('بازنویسی نشد', $html);
        // Fix-then-retry order, before the first retry slice.
        self::assertStringContainsString(
            'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید', $html);
        self::assertStringContainsString('پیش از نخستین برش تلاش دوباره', $html);
        self::assertStringContainsString('دستی اصلاح کنید', $html);
        self::assertStringNotContainsString('rollback_conflicts', $html);
        self::assertStringNotContainsString('all_conflicts', $html);
    }

    public static function blockedRollbacks(): array
    {
        $conflicts = [['id' => 11, 'title' => 'گوشی تعارضی', 'reason' => 'diverged']];
        for ($i = 12; $i < 36; $i++) {
            $conflicts[] = ['id' => $i, 'reason' => 'diverged'];
        }
        $base = ['kind' => 'rollback', 'batch_id' => 'pb_r8'];
        return [
            'partial sealed non-ok' => [$base + ['result' => [
                'ok' => false, 'error' => 'rollback_conflicts', 'complete' => true,
                'restored' => [1, 2, 3, 4, 5], 'conflicts' => $conflicts,
                'progress' => ['total' => 30, 'restored' => 5, 'remaining' => 0],
            ]]],
            'partial complete no error code' => [$base + ['result' => [
                'ok' => true, 'error' => null, 'complete' => true,
                'restored' => [1, 2, 3, 4, 5], 'conflicts' => $conflicts,
                'progress' => ['total' => 30, 'restored' => 5, 'remaining' => 0],
            ]]],
            'blocked audit failed' => [$base + ['result' => [
                'ok' => false, 'error' => 'audit_failed', 'complete' => false,
                'restored' => [1, 2, 3, 4, 5], 'conflicts' => $conflicts,
                'progress' => ['total' => 30, 'restored' => 5, 'remaining' => 0],
            ]]],
            'all conflicts' => [$base + ['result' => [
                'ok' => false, 'error' => 'all_conflicts', 'complete' => true,
                'restored' => [], 'conflicts' => $conflicts,
                'progress' => ['total' => 25, 'restored' => 0, 'remaining' => 0],
            ]]],
        ];
    }

    public function testPartialConflictSummaryIsNeverBareCount(): void
    {
        $conflicts = [['id' => 11, 'title' => 'گوشی تعارضی']];
        for ($i = 12; $i < 36; $i++) {
            $conflicts[] = ['id' => $i];
        }
        $html = $this->resultHtml(['kind' => 'rollback', 'batch_id' => 'pb_r8',
            'result' => ['ok' => false, 'error' => 'partial_conflicts',
                'complete' => true, 'restored' => [1, 2, 3, 4, 5],
                'conflicts' => $conflicts,
                'progress' => ['total' => 30, 'restored' => 5, 'remaining' => 0]]]);
        self::assertStringContainsString('بازگردانده‌شده: ۵', $html);
        self::assertStringContainsString('تعارض: ۲۵', $html);
        self::assertStringContainsString('بازگردانی کامل نشد', $html);
        // Bounded names (widened r9 to 100): all 25 shown,
        // no remainder line for a 25-conflict batch.
        self::assertStringContainsString('محصول شماره ۲۰', $html);
        self::assertStringContainsString('محصول شماره ۳۵', $html);
        self::assertStringNotContainsString('محصول دیگر', $html);
    }

    public function testIncompleteRollbackWithConflictsWarnsOrder(): void
    {
        $html = $this->resultHtml(['kind' => 'rollback', 'batch_id' => 'pb_r8',
            'result' => ['ok' => true, 'error' => null, 'complete' => false,
                'restored' => [], 'conflicts' => [['id' => 1], ['id' => 2]],
                'progress' => ['total' => 30, 'restored' => 0, 'remaining' => 5]]]);
        self::assertStringContainsString('>ادامه بازگردانی دسته</button>', $html);
        self::assertStringContainsString('اول ادامه را تا پایان بزنید', $html);
        self::assertStringContainsString(
            'بعد قیمت و وضعیت موجودی‌شان را به مقدار اعمال‌شده دسته برگردانید و تلاش دوباره را بزنید',
            $html);
    }

    public function testApplyCompleteWithConflictsHasNextStep(): void
    {
        $html = $this->resultHtml(['kind' => 'apply', 'batch_id' => 'pb_r8',
            'token' => 'tok', 'result' => ['ok' => true, 'error' => null,
                'complete' => true, 'applied' => [1], 'held' => [],
                'conflicts' => [['id' => 2]], 'progress' => []]]);
        self::assertStringContainsString('ردیف‌های تعارض بازنویسی نشدند', $html);
        self::assertStringContainsString('پیش‌نمایش تازه بگیرید', $html);
    }

    public function testUnknownShapesNeverClaimSuccess(): void
    {
        $unknown = $this->resultHtml(['kind' => 'mystery', 'ok' => false]);
        self::assertStringContainsString('موفقیتی ثبت نشده است', $unknown);
        self::assertStringNotContainsString('نتیجه انجام شد', $unknown);

        $draft = $this->resultHtml(['kind' => 'draft_saved', 'ok' => false]);
        self::assertStringContainsString('ذخیره پیش‌نویس انجام نشد', $draft);
        self::assertStringContainsString('دوباره تلاش کنید', $draft);
    }

    public function testHeldQueueFailureIsVisibleErrorState(): void
    {
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, [], null, true);
        self::assertStringContainsString('فهرست ردیف‌های نگه‌داشته خوانده نشد', $html);
        self::assertStringContainsString('منتظر تصمیم باشند', $html);
        self::assertStringContainsString('role="alert"', $html);

        $empty = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, [], null, false);
        self::assertStringNotContainsString('خوانده نشد', $empty);
    }

    private function panelHtml(array $caps): string
    {
        return Panel::renderHtml([
            'available' => true,
            'tabs' => [['id' => 'identity', 'label' => 'هویت']],
            'fields' => [
                ['key' => 'brand_name', 'type' => 'string', 'label' => 'نام برند',
                    'tab' => 'identity', 'description' => 'نام نمایشی فروشگاه'],
                ['key' => 'secret_key', 'type' => 'string', 'label' => 'تنظیم محرمانه',
                    'tab' => 'identity', 'description' => 'توضیح محرمانه',
                    'capability' => 'manage_options'],
            ],
            'values' => ['brand_name' => 'جم', 'secret_key' => 'x'],
            'caps' => $caps,
            'nonce' => 'n', 'preview_nonce' => 'p', 'revision_token' => 't',
            'preview_url' => '/', 'site_url' => '/', 'revisions' => [],
            'onboarding' => [],
        ]);
    }

    private function searchIndex(string $html): array
    {
        self::assertSame(1, preg_match(
            '/data-jaam-search-index>(.*?)<\/script>/s', $html, $m));
        return [json_decode($m[1], true), $m[1]];
    }

    public function testSearchIndexExcludesGatedFieldsForSeller(): void
    {
        [$index, $raw] = $this->searchIndex(
            $this->panelHtml(['jaam_manage_storefront']));
        self::assertSame(['brand_name'], array_column($index, 'key'));
        self::assertStringNotContainsString('secret_key', $raw);
        self::assertStringNotContainsString('تنظیم محرمانه', $raw);
        self::assertStringNotContainsString('توضیح محرمانه', $raw);

        [$admin] = $this->searchIndex($this->panelHtml(['manage_options']));
        self::assertSame(['brand_name', 'secret_key'],
            array_column($admin, 'key'));
    }

    public function testMigrationDismissPersistenceChecked(): void
    {
        $persist = new ReflectionMethod(Panel::class, 'persistMigrationDismissal');
        $persist->setAccessible(true);
        self::assertTrue($persist->invoke(null, 9, '1->2:abc'));
        self::assertSame('1->2:abc',
            $GLOBALS['jaam_r8b_user_meta'][9]['_jaam_migration_banner_dismissed']);
        $GLOBALS['jaam_r8b_meta_fail'] = true;
        self::assertFalse($persist->invoke(null, 10, '1->2:abc'));
        self::assertFalse($persist->invoke(null, 0, '1->2:abc'));
    }

    public function testMigrationDismissFailureIsHonestAndUnaudited(): void
    {
        CoreOptions::setDoubleForTests([
            'values' => static fn () => [
                'values' => [], 'warnings' => [[
                    'field' => 'old_key', 'reason' => 'schema_migrated',
                    'from' => 1, 'to' => 2,
                ]],
            ],
            'revisions' => static fn () => [],
        ]);
        $GLOBALS['jaam_r8b_caps'] = ['manage_options'];
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_r8b_user_id'] = 9;
        $GLOBALS['jaam_b_user_id'] = 9;
        $GLOBALS['jaam_c_test_user_id'] = 9;
        $GLOBALS['jaam_r8b_meta_fail'] = true;
        $_REQUEST['_wpnonce'] = 'nonce-' . Panel::NONCE_ACTION;
        try {
            Panel::ajaxDismissMigration();
            self::fail('dismiss failure must not succeed');
        } catch (RuntimeException $e) {
            $payload = json_decode(substr($e->getMessage(), 5), true);
            self::assertSame('dismiss_failed', $payload['data']['code']);
            self::assertStringContainsString('بستن پیام مهاجرت ثبت نشد',
                $payload['data']['message']);
            self::assertStringNotContainsString('پیام مهاجرت بسته شد',
                $payload['data']['message']);
        } finally {
            $GLOBALS['jaam_a_caps'] = [];
            $GLOBALS['jaam_panel_test_caps'] = [];
            $GLOBALS['jaam_c_test_caps'] = [];
        }
        // Persistence gate sits before the audit record in source.
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        $dismiss = substr($src, (int) strpos($src, 'function ajaxDismissMigration'));
        self::assertLessThan(
            strpos($dismiss, 'recordChecked'),
            strpos($dismiss, 'persistMigrationDismissal'));
    }
}
