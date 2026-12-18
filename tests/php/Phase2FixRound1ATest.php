<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 1, agent A adversarial tests: coupon cap,
 * single-price guard, held child flow, meta-cap decisions, refund
 * detectors, options blocked state, CSV edges, history baseline,
 * substitute similarity, escalation calendar, notification cap.
 */

use JaamStoreCore\Meta\AttachmentGate;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Meta\TrustBadgeExtractor;
use JaamStoreCore\Notifications\OrderNotificationSettings;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\HeldPriceEscalation;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\InMemoryPriceHistoryStore;
use JaamStoreCore\Pricing\PriceCsv;
use JaamStoreCore\Pricing\PriceDraft;
use JaamStoreCore\Pricing\PriceHistory;
use JaamStoreCore\Pricing\SubstituteProductGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\MetaCapGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
foreach ([
    '/Options/Grapheme.php', '/Meta/AttachmentGate.php', '/Roles/AuditLog.php',
    '/Roles/CapabilityMatrix.php', '/Roles/MetaCapGuard.php',
    '/Meta/TrustBadgeExtractor.php', '/Meta/MetaRegistry.php',
    '/Options/OptionsSchema.php', '/Options/OptionsValidator.php',
    '/Options/OptionsDecoder.php', '/Options/OptionsDb.php',
    '/Options/ContactChangeGuard.php', '/Options/OptionsStore.php',
    '/Options/ImportExport.php', '/Notifications/OrderNotificationSettings.php',
    '/Pricing/PriceMath.php', '/Pricing/CouponCapGuard.php',
    '/Pricing/BulkPriceEditor.php', '/Pricing/PriceBatchStore.php',
    '/Pricing/InMemoryPriceBatchStore.php', '/Pricing/BulkPriceBatch.php',
    '/Pricing/PriceCsv.php', '/Pricing/PriceDraft.php',
    '/Pricing/PriceHistoryStore.php', '/Pricing/InMemoryPriceHistoryStore.php',
    '/Pricing/PriceHistory.php', '/Pricing/SubstituteProductGuard.php',
    '/Pricing/HeldPriceEscalation.php',
] as $file) {
    require_once $src . $file;
}

final class Phase2FixRound1AFakeDb implements OptionsDb
{
    public ?string $raw = null;
    /** @var array<int,array<string,mixed>> */
    public array $revisions = [];
    /** @var array<string,string> */
    public array $tokens = [];
    private int $nextRevision = 1;

    public function raw_option(): ?string
    {
        return $this->raw;
    }

    public function cas_update(string $new_raw, ?string $expected_raw): bool
    {
        if ($this->raw !== $expected_raw) {
            return false;
        }
        $this->raw = $new_raw;
        return true;
    }

    public function insert_revision(string $tab, int $user_id, int $revision_number, ?string $raw, string $created_at): int
    {
        $id = $this->nextRevision++;
        $this->revisions[$id] = ['id' => $id, 'tab' => $tab, 'user_id' => $user_id,
            'revision_number' => $revision_number, 'raw' => $raw, 'created_at' => $created_at];
        return $id;
    }

    public function list_revisions(int $limit): array
    {
        return array_slice(array_reverse($this->revisions), 0, $limit);
    }

    public function get_revision(int $id): ?array
    {
        return $this->revisions[$id] ?? null;
    }

    public function prune_revisions(int $keep): void
    {
        while (count($this->revisions) > $keep) {
            unset($this->revisions[array_key_first($this->revisions)]);
        }
    }

    public function transaction(callable $fn): mixed
    {
        return $fn();
    }

    public function save_import_token(string $token_hash, string $payload_json, int $expires_at): void
    {
        $this->tokens[$token_hash] = $payload_json;
    }

    public function get_import_token(string $token_hash): ?array
    {
        $decoded = isset($this->tokens[$token_hash])
            ? json_decode($this->tokens[$token_hash], true) : null;
        return is_array($decoded) ? $decoded : null;
    }

    public function update_import_token(string $token_hash, string $payload_json): void
    {
        $this->tokens[$token_hash] = $payload_json;
    }
}

final class Phase2FixRound1ATest extends TestCase
{
    private function sellerCoupon(array $over = []): array
    {
        return $over + [
            'discount_type' => 'percent', 'amount' => 20.0,
            'minimum_amount' => 0.0, 'free_shipping' => false,
            'expiry_days_from_creation' => 10,
            'usage_limit' => 50, 'usage_limit_per_user' => 2,
        ];
    }

    public function testCouponFreeShippingFlagRejectedEvenAtLegalPercent(): void
    {
        $r = CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['free_shipping' => true]), 30.0);
        self::assertFalse($r['ok']);
        self::assertSame('coupon_cap_exceeded', $r['error']);
        self::assertSame('seller_cap', $r['reason']);
        self::assertSame('yes', $r['stamp']['individual_use']);
    }

    public function testCouponTypeAndBoundaries(): void
    {
        self::assertTrue(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 30.0]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 30.01]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['discount_type' => 'fixed_product', 'amount' => 100.0]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['discount_type' => 'free_shipping', 'amount' => 0.0]), 30.0)['ok']);
        // fixed_cart: needs minimum, amount <= 30% of it
        self::assertTrue(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 300.0, 'minimum_amount' => 1000.0]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 301.0, 'minimum_amount' => 1000.0]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 10.0, 'minimum_amount' => 0.0]), 30.0)['ok']);
        // expiry / usage edges
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['expiry_days_from_creation' => 31]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['expiry_days_from_creation' => null]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['usage_limit' => null]), 30.0)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['usage_limit_per_user' => 51]), 30.0)['ok']);
        self::assertTrue(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['usage_limit_per_user' => null]), 30.0)['ok']);
    }

    public function testAggregateProspectiveFirstCouponAndSellerInCart(): void
    {
        // First 90% coupon: existing discount 0, prospective counts.
        $est = CouponCapGuard::estimateDiscount('percent', 90.0, 1000000.0);
        $r = CouponCapGuard::validateAggregateProspective(1000000.0, 0.0, $est, true, 30.0);
        self::assertFalse($r['ok']);
        self::assertSame('coupon_invalid', $r['error']);
        self::assertSame('aggregate_cap', $r['reason']);
        // Seller coupon in cart caps a later admin coupon.
        $r = CouponCapGuard::validateAggregateProspective(
            1000000.0, 200000.0,
            CouponCapGuard::estimateDiscount('percent', 20.0, 1000000.0), true, 30.0);
        self::assertFalse($r['ok']);
        // No seller coupon: uncapped.
        self::assertTrue(CouponCapGuard::validateAggregateProspective(
            1000000.0, 0.0, 900000.0, false, 30.0)['ok']);
        // Exactly 30% passes.
        self::assertTrue(CouponCapGuard::validateAggregateProspective(
            1000000.0, 100000.0, 200000.0, true, 30.0)['ok']);
    }

    public function testSinglePriceDeepNewSaleAndCumulativeSteps(): void
    {
        // New sale 100 beside regular 10,000,000 must not be "changed".
        $r = CouponCapGuard::singlePriceDecision(
            10000000, 10000000, null, 100, 10000000, null, false, false);
        self::assertSame('reject', $r['decision']);
        // 15% step without confirm+reason => confirm; with => allow.
        $r = CouponCapGuard::singlePriceDecision(
            1000000, 850000, null, null, 1000000, null, false, false);
        self::assertSame('confirm', $r['decision']);
        $r = CouponCapGuard::singlePriceDecision(
            1000000, 850000, null, null, 1000000, null, false, true);
        self::assertSame('allow', $r['decision']);
        // Small steps accumulating past 20% vs 30-day baseline reject.
        $r = CouponCapGuard::singlePriceDecision(
            810000, 790000, null, null, 1000000, null, false, true);
        self::assertSame('reject', $r['decision']);
        // Zero / sale>=regular reject; admin unrestricted.
        self::assertSame('reject', CouponCapGuard::singlePriceDecision(
            1000000, 0, null, null, 1000000, null, false, true)['decision']);
        self::assertSame('reject', CouponCapGuard::singlePriceDecision(
            1000000, 1000000, null, 1000000, 1000000, null, false, true)['decision']);
        self::assertSame('allow', CouponCapGuard::singlePriceDecision(
            10000000, 100, null, null, 10000000, null, true, false)['decision']);
    }

    /** @return array<int,array<string,mixed>> */
    private function rows(): array
    {
        return [
            ['id' => 1, 'parent_id' => 0, 'type' => 'simple', 'title' => 'گوشی',
             'sku' => 'A-1', 'category_ids' => [10], 'regular_price' => 1000000,
             'sale_price' => null, 'stock_status' => 'instock', 'inquiry' => false,
             'baseline_regular' => 1000000, 'baseline_sale' => null],
        ];
    }

    public function testHeldChildFlowAndInvalidHeldNeverWritten(): void
    {
        $batch = new BulkPriceBatch(new InMemoryPriceBatchStore());
        $rows = $this->rows();
        $preview = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 500000]]);
        self::assertSame('held', $preview['rows'][0]['status']);
        $issued = $batch->createPreview($preview, 7);
        $current = static fn (int $id): ?array => $rows[0];
        $written = [];
        $writer = static function (array $item) use (&$written): bool {
            $written[] = $item;
            return true;
        };
        $res = $batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer);
        self::assertTrue($res['ok']);
        self::assertSame([], $written); // held not written by seller apply
        // Held view model carries deadline/overdue.
        $held = $batch->heldRows();
        self::assertCount(1, $held);
        self::assertArrayHasKey('deadline', $held[0]);
        self::assertArrayHasKey('overdue', $held[0]);
        // Admin child batch completes the flow.
        self::assertSame($issued['batch_id'], $res['batch_id'] ?? null);
        $child = $batch->createHeldChild($issued['batch_id'], 1);
        self::assertSame(1, $child['held']);
        // Integration E: child carries a renderable diff preview so
        // the panel can show the apply form (held flow UI path).
        self::assertSame(1, $child['preview']['counts']['held']);
        self::assertSame('held', $child['preview']['rows'][0]['status']);
        $res = $batch->apply($child['batch_id'], $child['token'], 1, $current, $writer, true);
        self::assertTrue($res['ok']);
        self::assertCount(1, $written);
        self::assertSame(500000, $written[0]['new_regular']);
        // Second apply of same child: claim blocks replay.
        self::assertFalse($batch->apply(
            $child['batch_id'], $child['token'], 1, $current, $writer, true)['ok']);
        // Invalid held rows are never valid for override.
        self::assertFalse(BulkPriceBatch::heldRowIsValid(
            ['new_regular' => -5, 'new_sale' => null, 'new_stock_status' => 'instock']));
        self::assertFalse(BulkPriceBatch::heldRowIsValid(
            ['new_regular' => 100, 'new_sale' => 100, 'new_stock_status' => 'instock']));
        self::assertFalse(BulkPriceBatch::heldRowIsValid(
            ['new_regular' => null, 'new_sale' => 50, 'new_stock_status' => 'instock']));
        self::assertTrue(BulkPriceBatch::heldRowIsValid(
            ['new_regular' => 500000, 'new_sale' => null, 'new_stock_status' => 'instock']));
    }

    public function testRollbackActorBoundAndAllConflictRetryable(): void
    {
        $batch = new BulkPriceBatch(new InMemoryPriceBatchStore());
        $rows = $this->rows();
        $preview = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]);
        $issued = $batch->createPreview($preview, 7);
        $current = static function (int $id) use (&$rows): ?array {
            return $rows[0];
        };
        $writer = static function (array $item) use (&$rows): bool {
            $rows[0]['regular_price'] = $item['new_regular'];
            return true;
        };
        self::assertTrue($batch->apply(
            $issued['batch_id'], $issued['token'], 7, $current, $writer)['ok']);
        // Another seller cannot roll back; admin can.
        self::assertFalse($batch->rollback(
            $issued['batch_id'], $current, $writer, 8, false)['ok'] ?? false);
        $rows[0]['regular_price'] = 1234567; // diverged
        $rb = $batch->rollback($issued['batch_id'], $current, $writer, 7, false);
        self::assertSame([], $rb['restored']);
        self::assertCount(1, $rb['conflicts']);
        // All-conflict rollback stays retryable (not consumed).
        $rows[0]['regular_price'] = 1100000;
        $rb = $batch->rollback($issued['batch_id'], $current, $writer, 7, false);
        self::assertSame([1], $rb['restored']);
        self::assertSame(1000000, $rows[0]['regular_price']);
    }

    public function testPriceHistoryBaselineRules(): void
    {
        $now = 1700000000;
        $entries = [
            ['regular_price' => 1000000, 'sale_price' => null, 'created_at' => $now - 40 * 86400],
            ['regular_price' => 900000, 'sale_price' => 800000, 'created_at' => $now - 10 * 86400],
        ];
        $b = PriceHistory::baselineFromEntries($entries, $now);
        self::assertSame(1000000, $b['regular']); // last at/before 30d ago
        // Young product: first recorded price.
        $b = PriceHistory::baselineFromEntries([$entries[1]], $now);
        self::assertSame(900000, $b['regular']);
        self::assertSame(800000, $b['sale']);
        // Sale baseline falls back to regular baseline.
        $b = PriceHistory::baselineFromEntries([$entries[0]], $now);
        self::assertSame(1000000, $b['sale'] ?? $b['regular']);
        // Store round-trip + seeding migrated product.
        $history = new PriceHistory(new InMemoryPriceHistoryStore(),
            static fn (): int => $now);
        $b = $history->baseline(42, 700000, null, 7);
        self::assertSame(700000, $b['regular']);
    }

    public function testSubstituteSimilarityCanonVectors(): void
    {
        self::assertEqualsWithDelta(1.0, SubstituteProductGuard::tokenOverlap(
            SubstituteProductGuard::normalizeName('آیفون 17 پرو'),
            SubstituteProductGuard::normalizeName('آیفون 17 پرو مکس')), 0.001);
        self::assertEqualsWithDelta(0.75, SubstituteProductGuard::tokenOverlap(
            SubstituteProductGuard::normalizeName('Samsung Galaxy A56'),
            SubstituteProductGuard::normalizeName('Samsung Galaxy A55')), 0.001);
        self::assertGreaterThan(0.85, SubstituteProductGuard::editSimilarity(
            SubstituteProductGuard::normalizeName('آیفون 17 پرو'),
            SubstituteProductGuard::normalizeName('آیفون 17 پروو')));
    }

    public function testMetaCapDecisions(): void
    {
        $roles = [CapabilityMatrix::ROLE];
        $caps = CapabilityMatrix::seller_caps();
        $deny = ['do_not_allow'];
        self::assertSame(['edit_products'], MetaCapGuard::decide($roles, $caps,
            'delete_post', ['post_type' => 'product', 'post_status' => 'publish']));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'delete_post', ['post_type' => 'product', 'post_status' => 'trash']));
        self::assertSame(['edit_products'], MetaCapGuard::decide($roles, $caps,
            'untrash_post', ['post_type' => 'product']));
        foreach (['shop_coupon', 'shop_order', 'attachment', 'page', 'post'] as $type) {
            self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
                'delete_post', ['post_type' => $type, 'post_status' => 'publish']), $type);
        }
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'edit_page', ['post_type' => 'page', 'template' => 'page-contact.php']));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'edit_page', ['post_type' => 'page', 'template' => '']));
        self::assertSame(['edit_pages'], MetaCapGuard::decide($roles, $caps,
            'edit_page', ['post_type' => 'page', 'template' => MetaCapGuard::FAQ_TEMPLATE]));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'edit_post', ['post_type' => 'post', 'post_author' => 9, 'user_id' => 7]));
        self::assertSame(['edit_posts'], MetaCapGuard::decide($roles, $caps,
            'edit_post', ['post_type' => 'post', 'post_author' => 7, 'user_id' => 7]));
        self::assertSame(['moderate_comments'], MetaCapGuard::decide($roles, $caps,
            'moderate_comment', ['comment_post_type' => 'product']));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'moderate_comment', ['comment_post_type' => 'post']));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'delete_comment', ['comment_post_type' => 'product']));
        self::assertSame(['edit_product_terms'], MetaCapGuard::decide($roles, $caps,
            'edit_term', ['taxonomy' => 'product_cat']));
        self::assertSame($deny, MetaCapGuard::decide($roles, $caps,
            'delete_term', ['taxonomy' => 'product_cat']));
        // Admin untouched.
        self::assertNull(MetaCapGuard::decide(['administrator'],
            ['manage_options'], 'delete_post', ['post_type' => 'page']));
    }

    public function testRefundSurfaceDetectors(): void
    {
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/12/refunds', 'POST', []));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/12/refunds/3', 'DELETE', []));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/12', 'PUT', ['status' => 'refunded']));
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/12', 'PUT', ['status' => 'completed']));
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/12/refunds', 'GET', []));
        self::assertTrue(MetaCapGuard::isRefundAdminRequest(
            ['action' => 'woocommerce_mark_order_status', 'status' => 'refunded']));
        self::assertFalse(MetaCapGuard::isRefundAdminRequest(
            ['action' => 'woocommerce_mark_order_status', 'status' => 'completed']));
        $methods = MetaCapGuard::xmlrpcMethods(
            ['pingback.ping' => 'x', 'wp.getPosts' => 'y']);
        self::assertArrayNotHasKey('pingback.ping', $methods);
        self::assertArrayHasKey('wp.getPosts', $methods);
    }

    public function testOptionsSchemaMismatchBlocksWrites(): void
    {
        $db = new Phase2FixRound1AFakeDb();
        $db->raw = (string) json_encode([
            'schema_version' => 99, 'revision' => 7,
            'values' => ['brand_name' => 'OLD-DATA'],
        ]);
        $store = new OptionsStore($db);
        $r = $store->save_tab('identity', ['brand_name' => 'جدید'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
        self::assertStringContainsString('OLD-DATA', (string) $db->raw);
        // Corrupt root also blocked, never overwritten with defaults.
        $db2 = new Phase2FixRound1AFakeDb();
        $db2->raw = '{corrupt';
        $store2 = new OptionsStore($db2);
        $r = $store2->save_tab('identity', ['brand_name' => 'جدید'],
            $store2->revision_token(), 7, ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
        self::assertSame('{corrupt', $db2->raw);
    }

    public function testContactConfirmationBoundToChange(): void
    {
        $db = new Phase2FixRound1AFakeDb();
        $store = new OptionsStore($db);
        $values = ['social_instagram' => 'https://instagram.com/jaamstore'];
        $r = $store->save_tab('contact', $values, $store->revision_token(), 7,
            ['can_manage_options' => true]);
        self::assertSame(428, $r['status']);
        self::assertSame('contact_confirmation_required', $r['code']);
        // Token for a different change is rejected.
        $r2 = $store->save_tab('contact',
            ['social_instagram' => 'https://instagram.com/other'],
            $store->revision_token(), 7,
            ['can_manage_options' => true,
             'contact_confirmation' => $r['confirmation_token']]);
        self::assertFalse($r2['ok']);
        // Correct token saves.
        $r3 = $store->save_tab('contact', $values, $store->revision_token(), 7,
            ['can_manage_options' => true,
             'contact_confirmation' => $r['confirmation_token']]);
        self::assertTrue($r3['ok'], json_encode($r3, JSON_UNESCAPED_UNICODE));
    }

    public function testAuditFailClosedAndMasking(): void
    {
        self::assertFalse(AuditLog::record('not_a_real_event', 7, []));
        $masked = AuditLog::mask([
            'phone' => '09123456789', 'email' => 'shop@example.ir',
            'token' => 'secret-token', 'nested' => ['password' => 'x'],
        ]);
        self::assertStringNotContainsString('09123456789', json_encode($masked));
        self::assertStringNotContainsString('secret-token', json_encode($masked));
        // Audit writer failure aborts the save (fail-closed).
        $db = new Phase2FixRound1AFakeDb();
        $store = new OptionsStore($db, null, null,
            static fn (): bool => false);
        $r = $store->save_tab('identity', ['brand_name' => 'جم استور'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
        self::assertNull($db->raw);
    }

    public function testCsvMultilineOverflowAndDuplicates(): void
    {
        $header = implode(',', PriceCsv::COLUMNS) . "\n";
        $csv = $header . "\"A\n-1\",1000000,,instock\n";
        $r = PriceCsv::parseImport($csv, ["A\n-1" => 1]);
        self::assertSame([], $r['errors']);
        self::assertArrayHasKey(1, $r['changes']);
        // Huge price rejected, not PHP_INT_MAX.
        $r = PriceCsv::parseImport(
            $header . "A-1,99999999999999999999999,,instock\n", ['A-1' => 1]);
        self::assertNotSame([], $r['errors']);
        self::assertSame([], $r['changes']);
        // Case-variant duplicate in file + catalog duplicate.
        $r = PriceCsv::parseImport(
            $header . "A-1,1000000,,instock\na-1,900000,,instock\n", ['A-1' => 1]);
        self::assertNotSame([], $r['errors']);
        $r = PriceCsv::parseImport(
            $header . "DUP-1,1000000,,instock\n", [], ['DUP-1']);
        self::assertSame('duplicate_sku_in_catalog', $r['errors'][0]['error']);
    }

    public function testDraftBounded(): void
    {
        $saved = null;
        $draft = new PriceDraft(
            static fn (int $uid): ?array => $saved,
            static function (int $uid, ?array $value) use (&$saved): bool {
                $saved = $value;
                return true;
            });
        self::assertTrue($draft->autosave(7, [1 => ['regular_price' => 100]]));
        self::assertFalse($draft->autosave(7,
            array_fill(0, PriceDraft::MAX_CHANGES + 1, ['regular_price' => 100])));
    }

    public function testEscalationCalendar(): void
    {
        // 2026-12-18 is a Friday (Asia/Tehran): not a working day.
        $friday = (new DateTimeImmutable('2026-12-18 10:00:00',
            new DateTimeZone('Asia/Tehran')))->getTimestamp();
        self::assertFalse(HeldPriceEscalation::isWorkingDay($friday));
        $thursday = (new DateTimeImmutable('2026-12-17 10:00:00',
            new DateTimeZone('Asia/Tehran')))->getTimestamp();
        self::assertTrue(HeldPriceEscalation::isWorkingDay($thursday));
        // Deadline from Thursday skips Friday to Saturday 17:00.
        $deadline = new DateTimeImmutable('@' . HeldPriceEscalation::deadline($thursday));
        $deadline = $deadline->setTimezone(new DateTimeZone('Asia/Tehran'));
        self::assertSame('2026-12-19 17:00', $deadline->format('Y-m-d H:i'));
        $slot = HeldPriceEscalation::nextSlot($thursday);
        self::assertGreaterThan($thursday, $slot);
    }

    public function testNotificationRecipientCapSingleSource(): void
    {
        self::assertSame(10, OrderNotificationSettings::MAX_RECIPIENTS);
        $many = array_map(static fn (int $i): string => "user{$i}@example.ir",
            range(1, 11));
        [$settings, $errors] = OrderNotificationSettings::validate([
            'recipients' => $many, 'admin_enabled' => true,
            'customer_enabled' => true,
            'subject' => OrderNotificationSettings::defaults()['subject'],
            'body' => OrderNotificationSettings::defaults()['body'],
        ]);
        self::assertNull($settings);
        self::assertSame('too_many_recipients', $errors['recipients']);
    }

    public function testDirtyUrlBadgeChannelRejection(): void
    {
        self::assertFalse(TrustBadgeExtractor::isCleanUrl(
            'https://enamad.ir/a b'));
        self::assertFalse(TrustBadgeExtractor::isCleanUrl(
            'https://enamad.ir/"onclick="x'));
        self::assertNull(TrustBadgeExtractor::extract(
            '<a href="https://trustseal.enamad.ir/"><img src="https://trustseal.enamad.ir/i.svg"></a>'));
        self::assertNull(TrustBadgeExtractor::mapIframeSrc(
            '<iframe src="https://www.google.com/maps?q=a b"></iframe>'));
        $r = MetaRegistry::validate('_jaam_contact_channels', [[
            'label' => 'تماس', 'url' => 'tel:123" onclick="x', 'note' => '',
        ]]);
        self::assertFalse($r['ok']);
        $html = MetaRegistry::limitedHtml(
            "<a href='javascript:alert(1)'>x</a>");
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testAttachmentGateSvgAndAnimated(): void
    {
        $GLOBALS['jaam_a_post_types'][501] = 'attachment';
        $GLOBALS['jaam_test_mimes'][501] = 'image/svg+xml';
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, false));
        // Fix round 2 (security T4): allow_svg alone no longer
        // admits an existing unsanitized SVG as logo; it must
        // carry the sanitizer stamp and still sanitize clean.
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, true));
        $GLOBALS['jaam_a_post_types'][502] = 'attachment';
        $GLOBALS['jaam_test_mimes'][502] = 'image/gif';
        self::assertSame('animated_not_allowed', AttachmentGate::check(502, false));
        $GLOBALS['jaam_a_post_types'][503] = 'attachment';
        $GLOBALS['jaam_test_mimes'][503] = 'image/png';
        self::assertNull(AttachmentGate::check(503, false));
        // Meta image field rejects the SVG attachment.
        $r = MetaRegistry::validate('_jaam_cat_art',
            ['id' => 501, 'alt' => 'گوی', 'decorative' => false]);
        self::assertFalse($r['ok']);
    }
}
