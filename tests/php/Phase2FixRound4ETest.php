<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 4, integration E coordination:
 *  - D->A handoffs: notification catalog consumer at the
 *    tab-6 save boundary (ADR-027d), migration-warning banner
 *    + structured warnings (ADR-027e), three cap-literal
 *    derivations from CapabilityMatrix (ADR-027b).
 *  - Held single-row approve (core API + handler + UI),
 *    mirroring reject: apply_held_prices, nonce, audit after
 *    save, dedupe/superseded handling.
 *  - Shared studio/icon templates defer off the lazy initial
 *    panel HTML into the lazy tab payload that needs them.
 */

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsValidator;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Support\ErrorMessages;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r4e_root = dirname(__DIR__, 2);
$jaam_r4e_src = $jaam_r4e_root . '/wp-content/plugins/jaamstore-core/src';
foreach ([
    '/Support/ErrorMessages.php',
    '/Options/Grapheme.php',
    '/Notifications/OrderNotificationSettings.php',
    '/Options/OptionsSchema.php',
    '/Options/OptionsValidator.php',
    '/Roles/CapabilityMatrix.php',
    '/Roles/AuditLog.php',
    '/Roles/MetaCapGuard.php',
    '/Pricing/PriceBatchStore.php',
    '/Pricing/InMemoryPriceBatchStore.php',
    '/Pricing/BulkPriceEditor.php',
    '/Pricing/BulkPriceBatch.php',
] as $jaam_r4e_file) {
    require_once $jaam_r4e_src . $jaam_r4e_file;
}
foreach ([
    '/wp-content/themes/jaamstore/inc/UI/Icons.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $jaam_r4e_file) {
    require_once $jaam_r4e_root . $jaam_r4e_file;
}


if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}

final class JaamR4eItem
{
    public function __construct(
        private int $id,
        private float $total,
        private string $type,
        private ?string $code = null
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return 0.0; }
    public function get_quantity(): float { return 1.0; }
    public function get_type(): string { return $this->type; }
    public function get_code(): ?string { return $this->code; }
    // Real WC_Order_Item_Coupon API (fix round 5 stub fix):
    // discount, not get_total. Tax rows use get_tax_total.
    public function get_discount(): float { return 2000000.0; }
    public function get_discount_tax(): float { return 0.0; }
}

final class JaamR4eOrder
{
    /** @param array<string,JaamR4eItem[]> $itemsByType */
    public function __construct(private array $itemsByType)
    {
    }
    public function get_id(): int { return 55; }
    public function get_total(): float { return 10000000.0; }
    public function get_status(): string { return 'completed'; }
    public function get_date_paid(): ?object
    {
        return new DateTimeImmutable('@1700000000');
    }
    /** @param string|string[] $types @return JaamR4eItem[] */
    public function get_items($types = 'line_item'): array
    {
        $out = [];
        foreach ((array) $types as $type) {
            $out = array_merge($out, $this->itemsByType[$type] ?? []);
        }
        return $out;
    }
}

final class Phase2FixRound4ETest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
        // Restore shared stub globals (coupon-echo test sets
        // seller caps/user; leaking them breaks later suites).
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_r3a_orders'] = [];
    }

    /* --- Notification catalog consumer (ADR-027d) ---------- */

    public function testNotificationCodesRenderPersianAtSaveBoundary(): void
    {
        $current = OptionsSchema::defaults();
        $cases = [
            // field => [submitted, catalog code]
            'notification_recipients' => [
                [['email' => 'not-an-email']], 'invalid_email'],
            'notification_subject' => [
                str_repeat('ا', 121), 'subject_length'],
            'notification_template' => [
                'سلام {tracking_code}', 'unknown_placeholder'],
        ];
        foreach ($cases as $field => [$value, $code]) {
            $r = OptionsValidator::validate_tab(
                'orders', [$field => $value], $current, true);
            self::assertArrayHasKey($field, $r['errors'], $field);
            self::assertSame(
                ErrorMessages::message($code),
                $r['errors'][$field]['message'],
                $field . ' renders the catalog text, not the raw code');
            self::assertStringNotContainsString(
                $code, $r['errors'][$field]['message']);
        }
        // Too many recipients + over-long body.
        $many = array_map(
            static fn (int $i): array => ['email' => "a{$i}@example.com"],
            range(1, 11));
        $r = OptionsValidator::validate_tab(
            'orders', ['notification_recipients' => $many], $current, true);
        self::assertSame(ErrorMessages::message('too_many_recipients'),
            $r['errors']['notification_recipients']['message']);
        $r = OptionsValidator::validate_tab('orders',
            ['notification_template' => str_repeat('ا', 2001)],
            $current, true);
        self::assertSame(ErrorMessages::message('body_length'),
            $r['errors']['notification_template']['message']);
        // Secret key posted to the orders tab is refused with
        // the catalog message, not dropped as unknown.
        $r = OptionsValidator::validate_tab(
            'orders', ['api_key' => 'x'], $current, true);
        self::assertSame(
            ErrorMessages::message('secret_not_allowed_in_option'),
            $r['errors']['api_key']['message']);
        self::assertNotContains('api_key', $r['unknown']);
        // Generic reasons keep the generic text.
        $r = OptionsValidator::validate_tab(
            'orders', ['order_mode' => 'bogus'], $current, true);
        self::assertSame(ErrorMessages::message('validation_failed'),
            $r['errors']['order_mode']['message']);
    }

    /* --- Cap-literal derivations (ADR-027b) ----------------- */

    public function testCapLiteralsDeriveFromMatrix(): void
    {
        $panel = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        foreach (['reset_settings', 'system_pages_and_cache',
                  'rollback_revision', 'export_settings',
                  'import_settings'] as $action) {
            self::assertStringContainsString(
                "self::guardAjax(null, '{$action}')", $panel,
                'guardAjax derives ' . $action);
        }
        self::assertStringNotContainsString('self::guardAjax(null);', $panel);
        self::assertStringContainsString(
            "\$matrix::matrix()['upload_logo_svg']", $panel,
            'currentCaps logo cap from matrix row');
        $editor = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php');
        self::assertStringContainsString(
            "currentUserAllows('bulk_prices')", $editor);
        // Behaviour unchanged: reset stays admin-only.
        self::assertTrue(Panel::canReset(['manage_options']));
        self::assertFalse(Panel::canReset(['jaam_manage_storefront']));
        self::assertFalse(Panel::canReset([]));
    }

    /* --- Migration banner (ADR-027e) ------------------------ */

    public function testMigrationWarningsStructuredAndBanner(): void
    {
        $normalized = CoreOptions::normalizeValues([
            'values' => [],
            'corrupted' => true,
            'warnings' => [
                ['field' => '*', 'reason' => 'schema_migrated',
                 'from' => 1, 'to' => 2],
                ['field' => 'legacy_key', 'reason' => 'unknown_key'],
            ],
            'revision_token' => 'tok',
        ]);
        self::assertSame(
            ['from' => 1, 'to' => 2, 'unknown_keys' => ['legacy_key']],
            $normalized['migration']);
        self::assertSame([], $normalized['corrupt'],
            'migration is not corruption; no «کل تنظیمات»');
        self::assertCount(2, $normalized['warnings']);
        self::assertSame('schema_migrated',
            $normalized['warnings'][0]['reason']);

        $ctx = [
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [],
            'corrupt' => [],
            'migration' => $normalized['migration'],
            'revision_token' => 'tok',
            'nonce' => 'nonce',
            'caps' => ['manage_options'],
            'revisions' => [],
            'onboarding' => [],
            'lazy_tabs' => true,
        ];
        $html = Panel::renderHtml($ctx);
        self::assertStringContainsString('data-jaam-migration-banner', $html);
        // Fix round 5 (B) plain-Persian contract: no jargon
        // («کلیدهای ناشناخته» gone), raw old-setting names only
        // inside folded details with dir=ltr, and the export
        // instruction renders for a manage_options exporter.
        self::assertStringContainsString(
            'تنظیمات به نسخه تازه منتقل شد (از نسخه ۱ به ۲)', $html);
        self::assertStringContainsString(
            'بعضی تنظیم‌های نسخه قبلی دیگر استفاده نمی‌شوند؛ اگر تنظیمات را ذخیره کنید، آن‌ها برای همیشه پاک می‌شوند و برنمی‌گردند',
            $html);
        self::assertStringNotContainsString('کلیدهای ناشناخته', $html);
        self::assertStringContainsString(
            '<code dir="ltr">legacy_key</code>', $html);
        self::assertStringContainsString('نسخه پشتیبان بگیرید', $html);
        self::assertStringContainsString('data-jaam-migration-dismiss', $html);
        self::assertStringNotContainsString('jaam-corrupt', $html);
        // Dismissed for this user: banner gone.
        $html = Panel::renderHtml($ctx + ['migration_dismissed' => true]);
        self::assertStringNotContainsString('data-jaam-migration-banner', $html);
        // Dismissal identity changes with the migration.
        self::assertNotSame(
            CoreOptions::migrationDismissKey($normalized['migration']),
            CoreOptions::migrationDismissKey(
                ['from' => 2, 'to' => 3, 'unknown_keys' => []]));
        // Unknown key WITHOUT migration stays corrupt-banner.
        $plain = CoreOptions::normalizeValues([
            'values' => [], 'corrupted' => true,
            'warnings' => [['field' => 'legacy_key',
                            'reason' => 'unknown_key']],
        ]);
        self::assertNull($plain['migration']);
        self::assertSame(['legacy_key'], $plain['corrupt']);
        self::assertContains('migration_banner_dismissed', AuditLog::EVENTS);
    }

    /* --- Held single-row approve ---------------------------- */

    /** @return array<string,mixed> applied batch with held rows */
    private function heldBatch(string $id, int $appliedAt, array $heldIds): array
    {
        $items = [];
        foreach ($heldIds as $productId) {
            $items[] = ['id' => $productId, 'sku' => 'S' . $productId,
                'title' => 'محصول ' . $productId,
                'expected_regular' => 1000000, 'expected_sale' => null,
                'new_regular' => 500000, 'new_sale' => null,
                'expected_stock_status' => 'instock',
                'new_stock_status' => 'instock',
                'status' => 'held', 'reasons' => ['change_over_20_percent']];
        }
        return ['batch_id' => $id, 'parent_batch_id' => null,
            'actor_id' => 7, 'source' => 'grid', 'status' => 'applied',
            'apply_token_hash' => null, 'token_expires_at' => null,
            'snapshot_hash' => '', 'items' => $items,
            'report' => [], 'created_at' => $appliedAt,
            'applied_at' => $appliedAt, 'claimed_at' => null];
    }

    public function testApproveHeldRowSingleRowSettlesDuplicates(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_old', 1000, [1]));
        $store->save($this->heldBatch('pb_new', 2000, [1, 2]));
        $audits = [];
        $batch = new BulkPriceBatch($store, static fn (): int => 3000,
            static function (string $e) use (&$audits): bool {
                $audits[] = $e;
                return true;
            });
        $written = [];
        $result = $batch->approveHeldRow('pb_new', 1, 1,
            static fn (int $id): ?array => [
                'regular_price' => 1000000, 'sale_price' => null,
                'stock_status' => 'instock'],
            static function (array $item) use (&$written): bool {
                $written[] = (int) $item['id'];
                return true;
            });
        self::assertTrue($result['ok'], json_encode($result));
        self::assertSame([1], $written, 'only the approved row writes');
        self::assertSame(['pb_old'], $result['also_settled_batches']);
        self::assertSame('applied',
            $store->get('pb_new')['items'][0]['status'],
            'parent row synced to applied');
        self::assertSame('held',
            $store->get('pb_new')['items'][1]['status'],
            'other held row stays queued');
        self::assertSame('rejected',
            $store->get('pb_old')['items'][0]['status'],
            'older duplicate settled by the decision');
        self::assertContains('price_held_approved', $audits);
        self::assertContains('price_held_approved', AuditLog::EVENTS);
        $child = $store->get((string) $result['child_batch_id']);
        self::assertSame('held_child', $child['source']);
        self::assertSame('pb_new', $child['parent_batch_id']);
        self::assertCount(1, $child['items']);
    }

    public function testApproveHeldRowRefusalsWriteNothing(): void
    {
        $current = static fn (int $id): ?array => [
            'regular_price' => 1000000, 'sale_price' => null,
            'stock_status' => 'instock'];
        $never = static function (array $item): bool {
            throw new RuntimeException('writer must not run');
        };
        // Superseded by a newer proposal.
        $store = new InMemoryPriceBatchStore();
        $store->save($this->heldBatch('pb_old', 1000, [1]));
        $store->save($this->heldBatch('pb_new', 2000, [1]));
        $batch = new BulkPriceBatch($store, static fn (): int => 3000);
        $r = $batch->approveHeldRow('pb_old', 1, 1, $current, $never);
        self::assertFalse($r['ok']);
        self::assertSame('held_superseded', $r['error']);
        // Not a held row.
        $r = $batch->approveHeldRow('pb_new', 99, 1, $current, $never);
        self::assertSame('held_row_not_found', $r['error']);
        // Active child blocks single-row approve.
        $child = $this->heldBatch('pb_child', 2500, [1]);
        $child['status'] = 'preview';
        $child['parent_batch_id'] = 'pb_new';
        $child['token_expires_at'] = 9999;
        $store->save($child);
        $r = $batch->approveHeldRow('pb_new', 1, 1, $current, $never);
        self::assertSame('held_child_exists', $r['error']);
        // Conflict: current price moved since held.
        $store2 = new InMemoryPriceBatchStore();
        $store2->save($this->heldBatch('pb_c', 1000, [3]));
        $batch2 = new BulkPriceBatch($store2, static fn (): int => 3000);
        $r = $batch2->approveHeldRow('pb_c', 3, 1,
            static fn (int $id): ?array => [
                'regular_price' => 900000, 'sale_price' => null,
                'stock_status' => 'instock'],
            $never);
        self::assertFalse($r['ok']);
        self::assertSame('held_conflict', $r['error']);
        // Invalid held row (sale >= regular) never writes.
        $bad = $this->heldBatch('pb_bad', 1000, [4]);
        $bad['items'][0]['new_sale'] = 600000;
        $store2->save($bad);
        $r = $batch2->approveHeldRow('pb_bad', 4, 1, $current, $never);
        self::assertFalse($r['ok']);
        self::assertSame('held_row_invalid', $r['error']);
    }

    public function testHeldApproveUiAdminOnlyAndResultText(): void
    {
        $rows = [[
            'id' => 1, 'batch_id' => 'pb_new', 'title' => 'گوشی',
            'expected_regular' => 1000000, 'new_regular' => 500000,
            'percent_regular' => -50.0, 'age_seconds' => 3600,
            'overdue' => false,
        ]];
        $page = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        $admin = PriceEditor::html($page, [], null, [], true, $rows);
        self::assertStringContainsString(
            'value="jaam_price_held_approve"', $admin);
        self::assertStringContainsString('قبول این ردیف', $admin);
        $seller = PriceEditor::html($page, [], null, [], false, $rows);
        self::assertStringNotContainsString('jaam_price_held_approve', $seller);
        $result = PriceEditor::html($page, [],
            ['kind' => 'held_approve', 'ok' => true,
             'result' => ['ok' => true]], [], true, []);
        self::assertStringContainsString('قبول و اعمال شد', $result);
        $conflict = PriceEditor::html($page, [],
            ['kind' => 'held_approve', 'ok' => false,
             'result' => ['ok' => false, 'error' => 'held_conflict']],
            [], true, []);
        self::assertStringContainsString('عوض شده است', $conflict);
        // Fix round 5 (A+E): writer failure and invalid row are
        // named honestly in Persian, never collapsed into the
        // generic message, and both state the row stays queued.
        $writer = PriceEditor::html($page, [],
            ['kind' => 'held_approve', 'ok' => false,
             'result' => ['ok' => false, 'error' => 'held_writer_error']],
            [], true, []);
        self::assertStringContainsString('خطای داخلی رخ داد', $writer);
        self::assertStringContainsString('همچنان در صف تصمیم است', $writer);
        self::assertStringContainsString('دوباره تلاش کنید', $writer);
        $invalid = PriceEditor::html($page, [],
            ['kind' => 'held_approve', 'ok' => false,
             'result' => ['ok' => false, 'error' => 'held_row_invalid']],
            [], true, []);
        self::assertStringContainsString('دیگر معتبر نیست', $invalid);
        // Handler registered with its own nonce action.
        $hooks = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php');
        self::assertStringContainsString("'held_approve'", $hooks);
        self::assertStringContainsString(
            "self::gate('jaam_price_held_approve')", $hooks);
        self::assertStringContainsString(
            "currentUserAllows('apply_held_prices')", $hooks);
    }

    /* --- Deferred shared templates -------------------------- */

    public function testSharedTemplatesDeferOffLazyInitialHtml(): void
    {
        $ctx = [
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [],
            'corrupt' => [],
            'revision_token' => 'tok',
            'nonce' => 'nonce',
            'caps' => ['manage_options'],
            'revisions' => [],
            'onboarding' => [],
        ];
        $lazy = Panel::renderHtml($ctx + ['lazy_tabs' => true]);
        self::assertStringNotContainsString(
            'data-jaam-studio-template', $lazy,
            'studio template defers to the lazy tab payload');
        self::assertStringNotContainsString(
            'data-jaam-icon-template', $lazy);
        $eager = Panel::renderHtml($ctx);
        self::assertSame(1, substr_count($eager, 'data-jaam-studio-template'));
        self::assertSame(1, substr_count($eager, 'data-jaam-icon-template'));
        self::assertLessThan(strlen($eager), strlen($lazy));
    }

    /* --- Live-found: REST coupon echo 500 + mutation ------- */

    public function testRestCouponEchoStrippedNotReapplied(): void
    {
        // Live E matrix: seller PUT paid order with its own
        // coupon_lines echoed + customer_note returned 500 and
        // persisted total 10M->12M with the coupon item gone
        // (Woo removes + re-applies; applied-coupon guard
        // threw after the mutation). Echo must be stripped so
        // Woo never touches coupons; the legit edit saves.
        $GLOBALS['jaam_r3a_orders'][55] = new JaamR4eOrder([
            'line_item' => [new JaamR4eItem(1, 10000000, 'line_item')],
            'coupon' => [new JaamR4eItem(4, 0, 'coupon', 'JAAME10')],
        ]);
        $GLOBALS['jaam_a_caps'] = ['edit_shop_orders', 'jaam_manage_orders'];
        $GLOBALS['jaam_b_user_id'] = 7;
        $request = new class {
            /** @var array<string,mixed> */
            public array $params = [
                'coupon_lines' => [['code' => 'jaame10', 'discount' => '2000000']],
                'customer_note' => 'یادداشت',
            ];
            public function get_route(): string { return '/wc/v3/orders/55'; }
            public function get_method(): string { return 'PUT'; }
            public function get_params(): array { return $this->params; }
            public function set_param(string $key, mixed $value): void
            {
                $this->params[$key] = $value;
            }
            public function offsetUnset(mixed $key): void
            {
                unset($this->params[$key]);
            }
            /** @var array<string,mixed> */
            public array $attributes = ['args' => [
                'coupon_lines' => ['default' => []]]];
            public function get_attributes(): array
            {
                return $this->attributes;
            }
            public function set_attributes(array $attributes): void
            {
                $this->attributes = $attributes;
            }
        };
        $result = MetaCapGuard::guardRefundRest(null, null, $request);
        self::assertNull($result, 'echo passes, no false 403');
        self::assertNull($request->params['coupon_lines'],
            'echo stripped: Woo cannot remove/re-apply');
        self::assertSame('یادداشت', $request->params['customer_note']);
        // WP_REST_Request::sanitize_params() then restores the
        // schema default [] (Woo reads that as remove-all);
        // the dispatch-request strip unsets it for real.
        $request->params['coupon_lines'] = [];
        MetaCapGuard::stripCouponEcho(null, $request,
            '/wc/v3/orders/55', null);
        self::assertArrayNotHasKey('coupon_lines', $request->params);
        self::assertArrayNotHasKey('default',
            $request->attributes['args']['coupon_lines'],
            'endpoint arg default unset: get_param cannot resurrect []');
        // A genuinely new coupon still 403s and is not stripped.
        $request->params['coupon_lines'] = [['code' => 'ADMIN90']];
        $result = MetaCapGuard::guardRefundRest(null, null, $request);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame([['code' => 'ADMIN90']],
            $request->params['coupon_lines']);
        // Same-code re-apply at the applied-coupon layer passes;
        // a new code still throws.
        $coupon = new class {
            public function get_code(): string { return 'jaame10'; }
        };
        MetaCapGuard::guardAppliedCoupon($coupon,
            $GLOBALS['jaam_r3a_orders'][55]);
        $newCoupon = new class {
            public function get_code(): string { return 'admin90'; }
        };
        $this->expectException(Exception::class);
        MetaCapGuard::guardAppliedCoupon($newCoupon,
            $GLOBALS['jaam_r3a_orders'][55]);
    }
}
