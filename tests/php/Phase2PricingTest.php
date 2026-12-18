<?php
declare(strict_types=1);

use JaamStore\Admin\NotificationsTab;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Notifications\OrderNotificationMailer;
use JaamStoreCore\Notifications\OrderNotificationSettings;
use JaamStoreCore\Notifications\TestEmailConfirmation;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PriceCsv;
use JaamStoreCore\Pricing\PriceDraft;
use JaamStoreCore\Pricing\PriceMath;
use JaamStoreCore\Pricing\SkuGovernance;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
// Interface first: PSR-4 split (phase-2 integration) put
// InMemory/Wpdb stores in their own files, alphabetically before
// the PriceBatchStore interface file.
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/PriceBatchStore.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/PriceHistoryStore.php';
foreach (glob(__DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/*.php') as $f) {
    require_once $f;
}
foreach (glob(__DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Notifications/*.php') as $f) {
    require_once $f;
}
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Admin/PriceEditor.php';
require_once __DIR__ . '/../../wp-content/themes/jaamstore/inc/Admin/NotificationsTab.php';

/** Phase 2 builder D: JS-P2-T18/T19/T52/T53/T54/T56/T59/T60/T61. */
final class Phase2PricingTest extends TestCase
{
    /** @return array<int,array<string,mixed>> */
    private function rows(): array
    {
        return [
            ['id' => 1, 'parent_id' => 0, 'type' => 'simple', 'title' => 'گوشی ساده', 'sku' => 'A-1',
             'category_ids' => [10], 'regular_price' => 1000000, 'sale_price' => 900000,
             'stock_status' => 'instock', 'inquiry' => false, 'baseline_regular' => 1000000, 'baseline_sale' => 900000],
            ['id' => 2, 'parent_id' => 9, 'type' => 'variation', 'title' => 'گوشی متغیر — آبی', 'sku' => 'B-2',
             'category_ids' => [10, 11], 'regular_price' => 2000000, 'sale_price' => null,
             'stock_status' => 'outofstock', 'inquiry' => true, 'baseline_regular' => 2000000, 'baseline_sale' => null],
            ['id' => 3, 'parent_id' => 0, 'type' => 'simple', 'title' => 'هدفون', 'sku' => 'C-3',
             'category_ids' => [11], 'regular_price' => 500000, 'sale_price' => null,
             'stock_status' => 'instock', 'inquiry' => false, 'baseline_regular' => 500000, 'baseline_sale' => null],
        ];
    }

    public function testRound100HalfUpAndPercent(): void
    {
        self::assertSame(100, PriceMath::round100(50));
        self::assertSame(0, PriceMath::round100(49));
        self::assertSame(1100, PriceMath::round100(1050));
        self::assertSame(0, PriceMath::round100(-500));
        self::assertSame(1100000, PriceMath::applyPercent(1000000, 10.0));
        self::assertSame(975000, PriceMath::applyPercent(1000000, -2.5));
        self::assertNull(PriceMath::applyPercent(null, 10.0));
    }

    public function testFilterCategorySearchStock(): void
    {
        $r = BulkPriceEditor::filterRows($this->rows(), ['category_id' => 11]);
        self::assertSame(2, $r['total']);
        $r = BulkPriceEditor::filterRows($this->rows(), ['search' => 'b-2']);
        self::assertSame(1, $r['total']);
        self::assertSame('variation', $r['rows'][0]['type']);
        $r = BulkPriceEditor::filterRows($this->rows(), ['stock_status' => 'outofstock']);
        self::assertSame(1, $r['total']);
    }

    public function testPreviewManualPercentHeldAndInquiry(): void
    {
        $p = BulkPriceEditor::preview($this->rows(), [
            1 => ['percent_regular' => 10.0, 'percent_sale' => 10.0],
            2 => ['regular_price' => 1000000],          // -50% => held, inquiry flagged
            3 => ['regular_price' => 500000, 'sale_price' => null], // unchanged
        ]);
        self::assertSame(['changed' => 1, 'unchanged' => 1, 'held' => 1, 'invalid' => 0], $p['counts']);
        self::assertSame(1100000, $p['rows'][0]['new_regular']);
        self::assertTrue($p['rows'][1]['inquiry']);
        self::assertContains('change_over_20_percent', $p['rows'][1]['reasons']);
    }

    public function testPreviewSaleRemovalAndSaleGeRegularHeld(): void
    {
        $p = BulkPriceEditor::preview($this->rows(), [
            1 => ['regular_price' => 1000000, 'sale_price' => null],
        ]);
        self::assertTrue($p['rows'][0]['sale_removed']);
        self::assertSame('changed', $p['rows'][0]['status']);
        $p = BulkPriceEditor::preview($this->rows(), [
            1 => ['regular_price' => 1000000, 'sale_price' => 1000000],
        ]);
        self::assertSame('held', $p['rows'][0]['status']);
        self::assertContains('sale_not_below_regular', $p['rows'][0]['reasons']);
    }

    public function testCumulativeBaselineDropHeld(): void
    {
        $rows = $this->rows();
        $rows[0]['baseline_regular'] = 2000000; // already halved within 30d
        $p = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 950000, 'sale_price' => 900000]]);
        self::assertSame('held', $p['rows'][0]['status']);
        self::assertContains('cumulative_drop_over_20_percent', $p['rows'][0]['reasons']);
    }

    public function testBatchApplyHeldRestAppliesConflictAndToken(): void
    {
        $rows = $this->rows();
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store, static fn (): int => 1000000);
        $preview = BulkPriceEditor::preview($rows, [
            1 => ['regular_price' => 1100000, 'sale_price' => 990000, 'stock_status' => 'outofstock'],
            2 => ['regular_price' => 1000000], // held
            3 => ['regular_price' => 550000],
        ]);
        $issued = $batch->createPreview($preview, 7);
        // Wrong actor / wrong token: zero apply.
        $current = static function (int $id) use (&$rows): ?array {
            foreach ($rows as $r) {
                if ($r['id'] === $id) {
                    return $r;
                }
            }
            return null;
        };
        $writer = static function (array $item) use (&$rows): bool {
            foreach ($rows as $i => $r) {
                if ($r['id'] === $item['id']) {
                    $rows[$i]['regular_price'] = $item['new_regular'];
                    $rows[$i]['sale_price'] = $item['new_sale'];
                    $rows[$i]['stock_status'] = $item['new_stock_status'];
                }
            }
            return true;
        };
        self::assertFalse($batch->apply($issued['batch_id'], $issued['token'], 8, $current, $writer)['ok']);
        self::assertFalse($batch->apply($issued['batch_id'], 'bad', 7, $current, $writer)['ok']);
        // Row 3 changed by someone else meanwhile => conflict, rest applies.
        $rows[2]['regular_price'] = 600000;
        $res = $batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer);
        self::assertTrue($res['ok']);
        self::assertSame([1], $res['applied']);
        self::assertSame([2], $res['held']);
        self::assertCount(1, $res['conflicts']);
        self::assertSame(1100000, $rows[0]['regular_price']);
        self::assertSame('outofstock', $rows[0]['stock_status']);
        self::assertSame(2000000, $rows[1]['regular_price']); // held untouched
        // Token is one-time.
        self::assertFalse($batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer)['ok']);
        // Snapshot carries stock before/after.
        $saved = $store->get($issued['batch_id']);
        self::assertSame('instock', $saved['items'][0]['expected_stock_status']);
        self::assertSame('outofstock', $saved['items'][0]['new_stock_status']);
        // Rollback restores price + stock.
        $rb = $batch->rollback($issued['batch_id'], $current, $writer);
        self::assertTrue($rb['ok']);
        self::assertSame([1], $rb['restored']);
        self::assertSame(1000000, $rows[0]['regular_price']);
        self::assertSame('instock', $rows[0]['stock_status']);
    }

    public function testRollbackDivergenceAndExpiry(): void
    {
        $rows = $this->rows();
        $now = 1000000;
        $batch = new BulkPriceBatch(new InMemoryPriceBatchStore(), static function () use (&$now): int {
            return $now;
        });
        $preview = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000, 'sale_price' => 990000]]);
        $issued = $batch->createPreview($preview, 7);
        $current = static function (int $id) use (&$rows): ?array {
            return $rows[0]['id'] === $id ? $rows[0] : null;
        };
        $writer = static function (array $item) use (&$rows): bool {
            $rows[0]['regular_price'] = $item['new_regular'];
            $rows[0]['sale_price'] = $item['new_sale'];
            $rows[0]['stock_status'] = $item['new_stock_status'];
            return true;
        };
        self::assertTrue($batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer)['ok']);
        $rows[0]['regular_price'] = 1234567; // diverged after batch
        $rb = $batch->rollback($issued['batch_id'], $current, $writer);
        self::assertSame([], $rb['restored']);
        self::assertCount(1, $rb['conflicts']);
        self::assertSame(1234567, $rows[0]['regular_price']);
    }

    public function testCsvEscapeRoundTripCanonVectors(): void
    {
        $vectors = ['=SKU', '+SKU', '-SKU', '@SKU', "'=SKU", "''=SKU",
            "'\t=SKU", "\t=SKU", "\t\t=SKU", " \r\t=SKU", 'PLAIN-1', "'PLAIN"];
        foreach ($vectors as $sku) {
            $escaped = PriceCsv::escapeCell($sku);
            self::assertSame($sku, PriceCsv::unescapeCell($escaped), 'round-trip: ' . json_encode($sku));
            if (preg_match('/^[ \t\r]*[=+\-@]/', $sku) || str_starts_with($sku, "'")) {
                self::assertStringStartsWith("'", $escaped);
            }
        }
        self::assertSame("''=SKU", PriceCsv::escapeCell("'=SKU"));
        self::assertSame("'''=SKU", PriceCsv::escapeCell("''=SKU"));
        self::assertSame("'\t=SKU", PriceCsv::escapeCell("\t=SKU"));
        // LF/VT/FF are not prefix chars: not escaped, apostrophe kept.
        self::assertSame("\n=SKU", PriceCsv::escapeCell("\n=SKU"));
        self::assertSame("'\x0B=SKU", PriceCsv::unescapeCell("'\x0B=SKU"));
    }

    public function testCsvExportImportAndRowErrors(): void
    {
        $csv = PriceCsv::export($this->rows());
        self::assertStringStartsWith("\xEF\xBB\xBFsku,regular_price,sale_price,stock_status", $csv);
        $parsed = PriceCsv::parseImport(
            "\xEF\xBB\xBFsku,regular_price,sale_price,stock_status\r\n"
            . "A-1,1100000,990000,instock\r\n"
            . "NOPE,100,,instock\r\n"
            . "A-1,100,,instock\r\n"
            . "B-2,abc,,instock\r\n"
            . "C-3,400000,450000,instock\r\n",
            ['A-1' => 1, 'B-2' => 2, 'C-3' => 3]
        );
        self::assertSame([1], array_keys($parsed['changes']));
        self::assertSame(
            ['unknown_sku', 'duplicate_sku', 'invalid_regular_price', 'sale_not_below_regular'],
            array_column($parsed['errors'], 'error')
        );
        self::assertSame([3, 4, 5, 6], array_column($parsed['errors'], 'line'));
        self::assertStringContainsString('line,sku,error', PriceCsv::errorReport($parsed['errors']));
    }

    public function testSkuGovernanceAndDraft(): void
    {
        $report = SkuGovernance::report([
            ['id' => 1, 'title' => 'a', 'sku' => 'X-1', 'status' => 'publish'],
            ['id' => 2, 'title' => 'b', 'sku' => ' x-1 ', 'status' => 'publish'],
            ['id' => 3, 'title' => 'c', 'sku' => '', 'status' => 'draft'],
            ['id' => 4, 'title' => 'd', 'sku' => 'BAD SKU', 'status' => 'publish'],
        ]);
        self::assertCount(1, $report['missing']);
        self::assertCount(1, $report['duplicates']);
        self::assertCount(2, $report["invalid"]); // spaced duplicate + BAD SKU
        self::assertFalse($report['launch_ready']);

        $store = [];
        $now = 5000;
        $draft = new PriceDraft(
            static function (int $u) use (&$store): ?array {
                return $store[$u] ?? null;
            },
            static function (int $u, ?array $v) use (&$store): bool {
                if (null === $v) {
                    unset($store[$u]);
                } else {
                    $store[$u] = $v;
                }
                return true;
            },
            static function () use (&$now): int {
                return $now;
            }
        );
        $draft->autosave(7, [1 => ['regular_price' => 5]]);
        self::assertNotNull($draft->recover(7));
        $now += PriceDraft::TTL + 1;
        self::assertNull($draft->recover(7));
    }

    public function testCouponCapsAndSinglePriceGuard(): void
    {
        self::assertTrue(CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'percent', 'amount' => 30, 'expiry_days_from_creation' => 30,
            'usage_limit' => 10, 'usage_limit_per_user' => 1,
        ], 30.0)['ok']);
        $over = CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'percent', 'amount' => 31, 'expiry_days_from_creation' => 30,
            'usage_limit' => 10,
        ], 30.0);
        self::assertSame('coupon_cap_exceeded', $over['error']);
        self::assertSame('seller_cap', $over['reason']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'fixed_cart', 'amount' => 400, 'minimum_amount' => 1000,
            'expiry_days_from_creation' => 10, 'usage_limit' => 5,
        ], 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon([
            'discount_type' => 'free_shipping', 'amount' => 0,
            'expiry_days_from_creation' => 10, 'usage_limit' => 5,
        ], 30.0)['ok']);
        $agg = CouponCapGuard::validateAggregate(1000.0, 301.0, true, 30.0);
        self::assertSame('coupon_invalid', $agg['error']);
        self::assertSame('aggregate_cap', $agg['reason']);
        self::assertTrue(CouponCapGuard::validateAggregate(1000.0, 900.0, false, 30.0)['ok']);

        self::assertSame('allow', CouponCapGuard::singlePriceDecision(1000000, 1050000, null, null)['decision']);
        self::assertSame('confirm', CouponCapGuard::singlePriceDecision(1000000, 1150000, null, null)['decision']);
        self::assertSame('allow', CouponCapGuard::singlePriceDecision(1000000, 1150000, null, null, null, null, false, true)['decision']);
        self::assertSame('reject', CouponCapGuard::singlePriceDecision(1000000, 700000, null, null)['decision']);
        self::assertSame('allow', CouponCapGuard::singlePriceDecision(1000000, 700000, null, null, null, null, true)['decision']);
    }

    public function testNotificationSettingsValidation(): void
    {
        [$ok, $errors] = OrderNotificationSettings::validate([
            'recipients' => ['shop@example.com', 'bad-email'],
            'subject' => 'سفارش {tracking_code}',
            'body' => 'متن {unknown}',
            'api_key' => 'should-not-store',
        ]);
        self::assertNull($ok);
        self::assertSame('invalid_email', $errors['recipients']);
        self::assertStringStartsWith('unknown_placeholder', $errors['subject']);
        self::assertSame('secret_not_allowed_in_option', $errors['api_key']);
        [$ok] = OrderNotificationSettings::validate(OrderNotificationSettings::defaults()
            + ['recipients' => ['shop@example.com']]);
        self::assertNotNull($ok);
    }

    public function testMailerLast4OnlyAndToggles(): void
    {
        $sent = [];
        $mailer = new OrderNotificationMailer(
            static function (string $to, string $subject, string $body) use (&$sent): bool {
                $sent[] = [$to, $subject, $body];
                return true;
            }
        );
        $settings = OrderNotificationSettings::defaults();
        $settings['recipients'] = ['shop@example.com'];
        $res = $mailer->send($settings, [
            'customer_name' => 'رضا', 'amount' => 1500000,
            'tracking_code' => 'JM12345678', 'customer_email' => 'c@example.com',
        ]);
        self::assertCount(2, $res['sent']);
        self::assertStringContainsString('۵۶۷۸', $sent[0][2]); // Persian digits (r7)
        self::assertStringNotContainsString('JM12345678', $sent[0][2]);
        self::assertStringNotContainsString('1234', $sent[0][2]);
    }

    public function testTestEmailConfirmationOneTime(): void
    {
        $record = null;
        $confirm = new TestEmailConfirmation(
            static function () use (&$record): ?array {
                return $record;
            },
            static function (?array $v) use (&$record): void {
                $record = $v;
            }
        );
        $token = $confirm->issue('shop@example.com');
        self::assertGreaterThanOrEqual(64, strlen($token));
        self::assertStringNotContainsString($token, (string) json_encode($record));
        self::assertFalse($confirm->confirm('wrong'));
        self::assertTrue($confirm->confirm($token));
        self::assertFalse($confirm->confirm($token)); // one-time
        self::assertTrue($confirm->isConfirmed());
    }

    public function testHandlerRedirectFallbackIsPanelNotDashboard(): void
    {
        // Integration E live find: no-referer POST stranded the
        // result transient on the bare dashboard.
        foreach (['Pricing/PricingHooks.php', 'Options/LogoUpload.php',
            'Notifications/NotificationHooks.php'] as $rel) {
            $src = (string) file_get_contents(dirname(__DIR__, 2)
                . '/wp-content/plugins/jaamstore-core/src/' . $rel);
            self::assertStringContainsString(
                "admin_url('admin.php?page=jaamstore-panel')", $src, $rel);
            self::assertStringNotContainsString('$url = admin_url();', $src, $rel);
        }
    }

    public function testThemeTabsRenderTableCardsStickyAndReadonly(): void
    {
        // Fix round 1 (B): ONE markup — the table becomes cards via
        // CSS data-label on mobile; no duplicate card inputs, no
        // inline styles. Sticky lives in admin-panel.css tokens.
        $page = BulkPriceEditor::filterRows($this->rows(), []);
        $html = PriceEditor::html($page, [], null);
        self::assertStringContainsString('jaam-price-table', $html);
        self::assertStringNotContainsString('jaam-price-card', $html);
        self::assertStringContainsString('data-label="قیمت عادی (تومان)"', $html);
        self::assertStringContainsString('jaam-price-applybar', $html);
        self::assertStringNotContainsString('style=', $html);
        foreach ([1, 2, 3] as $id) {
            self::assertSame(1, substr_count($html, 'name="jaam_regular[' . $id . ']"'));
            self::assertSame(1, substr_count($html, 'name="jaam_sale[' . $id . ']"'));
            self::assertSame(1, substr_count($html, 'name="jaam_stock[' . $id . ']"'));
        }
        self::assertStringContainsString('aria-label="قیمت عادی گوشی ساده"', $html);
        self::assertStringContainsString('<caption', $html);
        $css = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/assets/css/admin-panel.css');
        self::assertMatchesRegularExpression(
            '/\.jaam-price-applybar \{[^}]*position: sticky/s', $css);
        self::assertStringContainsString('استعلامی', $html);
        $preview = BulkPriceEditor::preview($this->rows(), [1 => ['percent_regular' => 50.0]]);
        $html = PriceEditor::html($page, [], [
            'preview' => $preview, 'batch_id' => 'pb_x', 'token' => 'tok',
        ]);
        self::assertStringContainsString('ردیف ناهنجار نگه داشته می‌شود', $html);
        self::assertStringContainsString('jaam_price_apply', $html);
        self::assertStringContainsString('data-jaam-confirm-submit', $html);
        // Integration E: apply result renders rollback + held-child
        // forms for admin (batch_id round-trip), neither for seller.
        $result = ['kind' => 'apply', 'result' => [
            'ok' => true, 'batch_id' => 'pb_x', 'applied' => [1],
            'held' => [2], 'conflicts' => [],
        ]];
        $adminHtml = PriceEditor::html($page, [], $result, [], true);
        self::assertStringContainsString('value="jaam_price_rollback"', $adminHtml);
        self::assertStringContainsString('value="jaam_price_held_child"', $adminHtml);
        $sellerHtml = PriceEditor::html($page, [], $result, [], false);
        self::assertStringNotContainsString('value="jaam_price_held_child"', $sellerHtml);

        // Fix round 1 (B): single notification UI — schema form owns
        // the fields; this slot is test-email only, disabled for
        // non-admin, placeholder guidance kept.
        $tab = NotificationsTab::html(false);
        self::assertStringNotContainsString('jaam_notifications_save', $tab);
        self::assertStringNotContainsString('name="jaam_recipients"', $tab);
        self::assertSame(1, substr_count($tab, '<form'));
        self::assertStringContainsString('disabled', $tab);
        self::assertStringContainsString('{tracking_last4}', $tab);
        self::assertStringContainsString('چهار رقم آخر', $tab);
    }
}
