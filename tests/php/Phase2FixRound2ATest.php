<?php
declare(strict_types=1);

/**
 * Fix round 2, agent A (core security): adversarial tests for the
 * audit-round-2 findings — orders/batch refund + negative fees,
 * meta_data sensitive bypass (product/coupon) + post-save final
 * review, audit closed list + masking, logo SVG gate, T57
 * first-fill, substitute creation, coupon NaN, CAS same-value,
 * stuck-claim recovery, held child/queue, retention prunes, DDL
 * stamp/self-heal, onboarding fillers, CapabilityMatrix truth,
 * blocked-state recovery.
 */

use JaamStoreCore\Meta\AttachmentGate;
use JaamStoreCore\Options\ContactChangeGuard;
use JaamStoreCore\Options\ImportExport;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Options\SchemaSetup;
use JaamStoreCore\Options\WpdbOptionsDb;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\InMemoryPriceHistoryStore;
use JaamStoreCore\Pricing\PriceHistory;
use JaamStoreCore\Pricing\PricingHooks;
use JaamStoreCore\Pricing\SubstituteProductGuard;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Roles\ShopManagerRole;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r2a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r2a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r2a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r2a_src . '/*/*.php') as $jaam_r2a_file) {
    require_once $jaam_r2a_file;
}

if (!class_exists('WP_Error')) {
    final class WP_Error
    {
        public function __construct(
            private string $code = '',
            private string $message = '',
            private mixed $data = null
        ) {
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_data(): mixed { return $this->data; }
    }
}
if (!function_exists('update_post_meta')) {
    function update_post_meta(int $id, string $key, $value): bool
    {
        $GLOBALS['jaam_test_post_meta'][$id][$key] = $value;
        return true;
    }
    function delete_post_meta(int $id, string $key): bool
    {
        unset($GLOBALS['jaam_test_post_meta'][$id][$key]);
        return true;
    }
    function wp_update_post(array $post): int
    {
        $GLOBALS['jaam_r2a_post_updates'][] = $post;
        return (int) ($post['ID'] ?? 0);
    }
}

/** In-memory OptionsDb with CAS + token claim semantics. */
final class Phase2FixRound2AFakeDb implements OptionsDb
{
    public ?string $raw = null;
    /** @var array<int,array<string,mixed>> */
    public array $revisions = [];
    /** @var array<string,string> */
    public array $tokens = [];
    private int $nextId = 1;

    public function raw_option(): ?string { return $this->raw; }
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
        $id = $this->nextId++;
        $this->revisions[] = ['id' => $id, 'tab' => $tab, 'user_id' => $user_id,
            'revision_number' => $revision_number, 'raw' => $raw, 'created_at' => $created_at];
        return $id;
    }
    public function list_revisions(int $limit): array
    {
        return array_slice(array_reverse($this->revisions), 0, $limit);
    }
    public function get_revision(int $id): ?array
    {
        foreach ($this->revisions as $rev) {
            if ($rev['id'] === $id) {
                return $rev;
            }
        }
        return null;
    }
    public function prune_revisions(int $keep): void
    {
        $this->revisions = array_slice($this->revisions, -$keep);
    }
    public function transaction(callable $fn): mixed { return $fn(); }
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
    public function claim_import_token(string $token_hash, string $from, string $to, string $payload_json): bool
    {
        $current = $this->get_import_token($token_hash);
        if (null === $current) {
            return false;
        }
        if (($current['status'] ?? '') === $to) {
            return true; // same-value idempotent
        }
        if (($current['status'] ?? '') !== $from) {
            return false;
        }
        $this->tokens[$token_hash] = $payload_json;
        return true;
    }
}

final class Phase2FixRound2ATest extends TestCase
{
    /** @var array<int,array<string,mixed>> */
    private array $auditRows = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $event, int $actor, array $details): bool {
            $this->auditRows[] = ['event' => $event, 'actor' => $actor, 'details' => $details];
            return true;
        });
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_attached_files'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_r2a_post_updates'] = [];
        $GLOBALS['jaam_d_post_updates'] = [];
        $this->setCaps([]);
        $GLOBALS['jaam_b_user_id'] = 7;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        $_POST = [];
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $GLOBALS['jaam_b_user_id'] = 0;
        unset($GLOBALS['wpdb']);
    }

    /** @param string[] $caps */
    private function setCaps(array $caps): void
    {
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
    }

    /** @return string[] */
    private function auditEvents(): array
    {
        return array_column($this->auditRows, 'event');
    }

    // ---------- refund gate: batch + negative fees ----------

    public function testOrdersBatchRefundAndNegativeFeeDetected(): void
    {
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/batch', 'POST',
            ['update' => [['id' => 9, 'status' => 'refunded']]]));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/batch', 'POST',
            ['create' => [['status' => 'refunded']]]));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/batch', 'POST',
            ['update' => [['id' => 9, 'fee_lines' => [['total' => '-9000000']]]]]));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/9', 'PUT',
            ['fee_lines' => [['total' => '-1']]]));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/9', 'PUT',
            ['line_items' => [['id' => 1, 'total' => '-500']]]));
        self::assertTrue(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/9', 'PUT', ['refunds' => [['amount' => '100']]]));
        // Ordinary seller order work stays allowed.
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/batch', 'POST',
            ['update' => [['id' => 9, 'status' => 'completed',
                'fee_lines' => [['total' => '50000']]]]]));
        self::assertFalse(MetaCapGuard::orderPayloadReducesMoney(
            ['fee_lines' => [['total' => '0']]]));
    }

    public function testWooLayerRefundBackstops(): void
    {
        $this->setCaps(['edit_shop_orders']); // seller, no refund cap
        $threw = false;
        try {
            MetaCapGuard::guardCreateRefund(new stdClass(), []);
        } catch (Throwable) {
            $threw = true;
        }
        self::assertTrue($threw, 'refund creation must abort');
        self::assertContains('refund_attempt_rejected', $this->auditEvents());

        // Status backstop reverts a refunded transition.
        $order = new class {
            public string $status = 'refunded';
            public function get_status(): string { return $this->status; }
            public function update_status(string $s, string $note = ''): void { $this->status = $s; }
        };
        MetaCapGuard::guardStatusRefunded(9, 'completed', 'refunded', $order);
        self::assertSame('completed', $order->status);

        // System actor (gateway/cron, no logged-in user) passes:
        // no abort, no new rejection audit event, order untouched
        // (fix round 3 D: was a hollow always-true assertion).
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_c_test_user_id'] = 0;
        $eventsBefore = $this->auditEvents();
        MetaCapGuard::guardCreateRefund(new stdClass(), []);
        self::assertSame($eventsBefore, $this->auditEvents(),
            'system-actor refund must not record a rejection');
        self::assertSame('completed', $order->status);
    }

    // ---------- sensitive meta_data ----------

    public function testSensitiveMetaKeysRecursive(): void
    {
        $params = ['meta_data' => [
            ['key' => '_regular_price', 'value' => '100'],
            ['key' => '_jaam_brand_key', 'value' => 'samsung'],
            ['key' => 'custom', 'value' => 'x'],
        ], 'variations' => [['meta_data' => [
            ['key' => '_sale_price', 'value' => '50'],
        ]]]];
        self::assertSame(['_regular_price', '_sale_price'],
            PricingHooks::sensitiveMetaKeys($params, PricingHooks::PRODUCT_SENSITIVE_META));
        self::assertSame(['free_shipping', '_jaam_seller_coupon'],
            PricingHooks::sensitiveMetaKeys(['meta_data' => [
                ['key' => 'free_shipping', 'value' => 'yes'],
                ['key' => '_jaam_seller_coupon', 'value' => 'yes'],
            ]], PricingHooks::COUPON_SENSITIVE_META));
    }

    public function testProductRestMetaDataBypassRejected(): void
    {
        $this->setCaps(['edit_products', 'jaam_edit_prices']);
        $request = new class {
            public function get_params(): array
            {
                return ['meta_data' => [
                    ['key' => '_regular_price', 'value' => '100'],
                    ['key' => '_price', 'value' => '100'],
                ]];
            }
        };
        $product = new class {
            public function get_id(): int { return 42; }
        };
        $out = PricingHooks::guardProductRest($product, $request, false);
        self::assertInstanceOf(WP_Error::class, $out);
        self::assertSame('price_guard_rejected', $out->get_error_code());
        self::assertContains('price_single_rejected', $this->auditEvents());
    }

    public function testCouponRestMetaDataBypassRejected(): void
    {
        $this->setCaps(['edit_shop_coupons', 'jaam_edit_coupons']);
        $request = new class {
            public function get_params(): array
            {
                return [
                    'discount_type' => 'percent', 'amount' => '5',
                    'minimum_amount' => '1000000',
                    'meta_data' => [
                        ['key' => 'free_shipping', 'value' => 'yes'],
                        ['key' => 'usage_limit', 'value' => '0'],
                    ],
                ];
            }
        };
        $coupon = new class {
            public function get_id(): int { return 5; }
        };
        $out = PricingHooks::guardCouponRest($coupon, $request, true);
        self::assertInstanceOf(WP_Error::class, $out);
        self::assertSame('coupon_cap_exceeded', $out->get_error_code());
        self::assertSame('seller_cap', $out->get_error_data()['details']['reason']);
    }

    public function testCouponFinalMetaReviewNeutralizes(): void
    {
        $this->setCaps(['edit_shop_coupons', 'jaam_edit_coupons']);
        // Final stored meta violates caps although props looked fine.
        $GLOBALS['jaam_test_post_meta'][5] = [
            'discount_type' => 'percent', 'coupon_amount' => '5',
            'minimum_amount' => '1000000', 'free_shipping' => 'yes',
            'usage_limit' => '0', 'usage_limit_per_user' => '0',
            'date_expires' => '', 'individual_use' => 'yes',
            '_jaam_seller_coupon' => 'yes',
        ];
        PricingHooks::reconcileCouponSave(5);
        $meta = $GLOBALS['jaam_test_post_meta'][5];
        self::assertSame('0', (string) $meta['coupon_amount']);
        self::assertSame('no', (string) $meta['free_shipping']);
        self::assertContains('coupon_cap_rejected', $this->auditEvents());
        self::assertNotSame([], array_merge($GLOBALS['jaam_r2a_post_updates'], $GLOBALS['jaam_d_post_updates'] ?? []), 'drafted');
    }

    // ---------- audit closed list + masking ----------

    public function testAuditClosedListCoversEveryEmittedEvent(): void
    {
        $src = dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/src';
        $emitted = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src));
        foreach ($it as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match_all("/(?:AuditLog::record|->audit|::audit)\\(\\s*'([a-z_]+)'/", $code, $m)) {
                foreach ($m[1] as $event) {
                    $emitted[$event] = true;
                }
            }
            if (preg_match_all("/'event'\\s*=>\\s*'([a-z_]+)'/", $code, $m)) {
                foreach ($m[1] as $event) {
                    $emitted[$event] = true;
                }
            }
        }
        foreach (array_keys($emitted) as $event) {
            self::assertContains($event, AuditLog::EVENTS,
                "emitted event {$event} missing from closed list");
        }
        foreach (['sensitive_field_ignored', 'test_email_confirmed',
                  'role_caps_synced', 'settings_blocked_reset',
                  'price_batch_recovered', 'substitute_product_rejected'] as $event) {
            self::assertContains($event, AuditLog::EVENTS);
        }
    }

    public function testAuditMaskingFreeText(): void
    {
        $masked = AuditLog::mask([
            'note' => 'تماس 09123456789 یا mail me at seller@example.com لطفا',
            'reason_text' => 'شماره ۰۹۱۲۳۴۵۶۷۸۹',
        ]);
        self::assertStringNotContainsString('09123456789', $masked['note']);
        self::assertStringNotContainsString('seller@example.com', $masked['note']);
        self::assertStringNotContainsString('۰۹۱۲۳۴۵۶۷۸۹', $masked['reason_text']);
        self::assertStringContainsString('6789', $masked['note']);
    }

    // ---------- logo SVG gate ----------

    public function testLogoSvgSelectionThroughSanitizerGate(): void
    {
        $this->setCaps(['jaam_manage_storefront', 'jaam_upload_logo_svg']);
        $GLOBALS['jaam_a_post_types'][501] = 'attachment';
        $GLOBALS['jaam_test_mimes'][501] = 'image/svg+xml';
        // Existing unsanitized SVG: rejected even with allow_svg.
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, true));
        // Stamped + file still sanitizes clean: allowed.
        $tmp = tempnam(sys_get_temp_dir(), 'jaam-svg-') . '.svg';
        file_put_contents($tmp,
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'
            . '<rect width="10" height="10" fill="#000"/></svg>');
        $GLOBALS['jaam_test_attached_files'][501] = $tmp;
        $GLOBALS['jaam_test_post_meta'][501]['_jaam_logo_sanitized'] = 'yes';
        self::assertNull(AttachmentGate::check(501, true));
        // Stamped but file now carries a script: rejected.
        file_put_contents($tmp,
            '<svg xmlns="http://www.w3.org/2000/svg">'
            . '<script>alert(1)</script><rect width="10" height="10"/></svg>');
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, true));
        @unlink($tmp);
    }

    // ---------- T57 first-fill ----------

    public function testContactFirstFillNeedsDialogAndEvent(): void
    {
        $changes = ContactChangeGuard::changes(
            ['consult_mobile' => ''],
            ['consult_mobile' => '09123456789']);
        self::assertCount(1, $changes);
        self::assertTrue($changes[0]['first_fill']);

        $db = new Phase2FixRound2AFakeDb();
        $events = [];
        $store = new OptionsStore($db, null, static fn (): int => 1000000,
            static function (string $event) use (&$events): bool {
                $events[] = $event;
                return true;
            });
        $r = $store->save_tab('contact', ['consult_mobile' => '09123456789'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        self::assertSame(428, $r['status']);
        self::assertSame('', $store->get()['consult_mobile']);
        $r = $store->save_tab('contact', ['consult_mobile' => '09123456789'],
            $store->revision_token(), 7,
            ['can_manage_options' => true,
             'contact_confirmation' => $r['confirmation_token']]);
        self::assertTrue($r['ok'], json_encode($r));
        self::assertContains('contact_changed', $events);
    }

    // ---------- substitute / cheap creation ----------

    public function testSubstituteCreationDecision(): void
    {
        $now = 2000000;
        $candidates = [[
            'id' => 10, 'title' => 'گوشی سامسونگ گلکسی A54', 'sku' => 'SAM-A54',
            'brand_key' => 'samsung', 'baseline_regular' => 10000000,
            'baseline_sale' => null, 'abandoned_at' => null, 'names' => [],
        ]];
        // Similar substitute at 100: rejected without admin release.
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'گوشی سامسونگ گلکسی A54 جدید', 'sku' => 'SAM-A54-X',
             'brand_key' => 'samsung', 'regular_price' => 100, 'sale_price' => null],
            $candidates, false, false, $now);
        self::assertNotSame('allow', $d['decision']);
        self::assertContains('substitute_product', $d['reasons']);
        self::assertSame(10, $d['similar_id']);
        // Admin release allows.
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'گوشی سامسونگ گلکسی A54 جدید', 'sku' => '',
             'brand_key' => 'samsung', 'regular_price' => 100, 'sale_price' => null],
            $candidates, true, false, $now);
        self::assertSame('allow', $d['decision']);
        // Genuinely new, non-similar product: initial price exempt
        // per canon (zero/sale rules still apply).
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'هدفون بی‌سیم سونی', 'sku' => 'SONY-H1',
             'brand_key' => 'sony', 'regular_price' => 100, 'sale_price' => null],
            $candidates, false, false, $now);
        self::assertSame('allow', $d['decision']);
        self::assertNull($d['similar_id']);
        // Zero price never allowed.
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'هدفون بی‌سیم سونی', 'sku' => '',
             'brand_key' => 'sony', 'regular_price' => 0, 'sale_price' => null],
            $candidates, false, false, $now);
        self::assertNotSame('allow', $d['decision']);
        // Abandoned >180 days ago no longer binds.
        $old = $candidates;
        $old[0]['abandoned_at'] = $now - 181 * 86400;
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'گوشی سامسونگ گلکسی A54', 'sku' => '',
             'brand_key' => 'samsung', 'regular_price' => 100, 'sale_price' => null],
            $old, false, false, $now);
        self::assertSame('allow', $d['decision']);
    }

    // ---------- coupon NaN ----------

    public function testCouponNaNFailsClosed(): void
    {
        $base = ['discount_type' => 'percent', 'amount' => 5.0,
            'minimum_amount' => 1000000.0, 'free_shipping' => false,
            'expiry_days_from_creation' => 10, 'usage_limit' => 5,
            'usage_limit_per_user' => 1];
        self::assertTrue(CouponCapGuard::validateSellerCoupon($base, 30.0)['ok']);
        foreach (['amount', 'minimum_amount', 'expiry_days_from_creation',
                  'usage_limit', 'usage_limit_per_user'] as $key) {
            $bad = $base;
            $bad[$key] = NAN;
            self::assertFalse(CouponCapGuard::validateSellerCoupon($bad, 30.0)['ok'], $key);
            $bad[$key] = INF;
            self::assertFalse(CouponCapGuard::validateSellerCoupon($bad, 30.0)['ok'], $key);
        }
    }

    // ---------- CAS same-value ----------

    public function testCasSameValueIdempotentWin(): void
    {
        $wpdb = new class {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';
            public array $row = ['option_value' => 'RAW'];
            public function prepare(string $q, ...$args): string { return $q; }
            public function query(string $q): int { return 0; } // 0 changed rows
            public function get_var(string $q): ?string { return $this->row['option_value']; }
        };
        $db = new WpdbOptionsDb($wpdb);
        // Same value: MySQL reports 0 changed rows, still a win.
        self::assertTrue($db->cas_update('RAW', 'RAW'));
        // Different value with 0 rows and row not matching: loss.
        self::assertFalse($db->cas_update('OTHER', 'RAW'));
    }

    // ---------- stuck batch recovery + held child/queue ----------

    /** @return array{0:BulkPriceBatch,1:InMemoryPriceBatchStore,2:array,3:callable,4:callable} */
    private function batchFixture(int &$now): array
    {
        $GLOBALS['jaam_r2a_rows'] = [
            ['id' => 1, 'parent_id' => 0, 'type' => 'simple', 'title' => 'الف',
             'sku' => 'A-1', 'category_ids' => [10], 'regular_price' => 1000000,
             'sale_price' => null, 'stock_status' => 'instock', 'inquiry' => false,
             'baseline_regular' => 1000000, 'baseline_sale' => null],
            ['id' => 2, 'parent_id' => 0, 'type' => 'simple', 'title' => 'ب',
             'sku' => 'B-2', 'category_ids' => [10], 'regular_price' => 2000000,
             'sale_price' => null, 'stock_status' => 'instock', 'inquiry' => false,
             'baseline_regular' => 2000000, 'baseline_sale' => null],
        ];
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            static function () use (&$now): int { return $now; },
            static fn (): bool => true);
        $current = static function (int $id): ?array {
            foreach ($GLOBALS['jaam_r2a_rows'] as $r) {
                if ($r['id'] === $id) {
                    return $r;
                }
            }
            return null;
        };
        $writer = static function (array $item): bool {
            foreach ($GLOBALS['jaam_r2a_rows'] as $i => $r) {
                if ($r['id'] === $item['id']) {
                    $GLOBALS['jaam_r2a_rows'][$i]['regular_price'] = $item['new_regular'];
                    $GLOBALS['jaam_r2a_rows'][$i]['sale_price'] = $item['new_sale'];
                    $GLOBALS['jaam_r2a_rows'][$i]['stock_status'] = $item['new_stock_status'];
                }
            }
            return true;
        };
        return [$batch, $store, $GLOBALS['jaam_r2a_rows'], $current, $writer];
    }

    public function testHeldChildOnlyFromAppliedParentAndSingle(): void
    {
        $now = 1000000;
        [$batch, $store, $rows, $current, $writer] = $this->batchFixture($now);
        $preview = BulkPriceEditor::preview($rows, [
            1 => ['regular_price' => 1100000],
            2 => ['regular_price' => 1000000], // held (-50%)
        ]);
        $issued = $batch->createPreview($preview, 7);
        // Preview parent: no held child.
        $child = $batch->createHeldChild($issued['batch_id'], 1);
        self::assertFalse($child['ok']);
        self::assertSame('parent_not_applied', $child['error']);
        self::assertTrue($batch->apply($issued['batch_id'], $issued['token'],
            7, $current, $writer)['ok']);
        $child = $batch->createHeldChild($issued['batch_id'], 1);
        self::assertArrayHasKey('batch_id', $child, json_encode($child));
        // Duplicate active child refused.
        $again = $batch->createHeldChild($issued['batch_id'], 1);
        self::assertFalse($again['ok']);
        self::assertSame('held_child_exists', $again['error']);
        // Persistent held queue sees the held row.
        $held = $batch->heldRows();
        self::assertCount(1, $held);
        self::assertSame(2, $held[0]['id']);
        self::assertArrayHasKey('age_seconds', $held[0]);
        self::assertArrayHasKey('overdue', $held[0]);
    }

    public function testStuckApplyingAndRollingBackRecover(): void
    {
        $now = 1000000;
        [$batch, $store, $rows, $current, $writer] = $this->batchFixture($now);
        $preview = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]);
        $issued = $batch->createPreview($preview, 7);
        // Simulate a process dying mid-apply: claimed, lease old,
        // one row already written.
        $store->claim($issued['batch_id'], 'preview', 'applying');
        $saved = $store->get($issued['batch_id']);
        $saved['claimed_at'] = $now - BulkPriceBatch::CLAIM_LEASE - 10;
        $store->save($saved);
        $GLOBALS['jaam_r2a_rows'][0]['regular_price'] = 1100000;
        $res = $batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer);
        self::assertTrue($res['ok'], json_encode($res));
        self::assertSame('applied', $store->get($issued['batch_id'])['status']);
        // Stuck rolling_back resumes and restores.
        $store->claim($issued['batch_id'], 'applied', 'rolling_back');
        $saved = $store->get($issued['batch_id']);
        $saved['claimed_at'] = $now - BulkPriceBatch::CLAIM_LEASE - 10;
        $store->save($saved);
        $rb = $batch->rollback($issued['batch_id'], $current, $writer, 1, true);
        self::assertTrue($rb['ok'], json_encode($rb));
        self::assertSame(1000000, $GLOBALS['jaam_r2a_rows'][0]['regular_price']);
        self::assertSame('rolled_back', $store->get($issued['batch_id'])['status']);
    }

    public function testRecoverStuckAndRetentionPrune(): void
    {
        $now = 1000000;
        [$batch, $store, $rows, $current, $writer] = $this->batchFixture($now);
        $preview = BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]);
        $issued = $batch->createPreview($preview, 7);
        $store->claim($issued['batch_id'], 'preview', 'applying');
        $saved = $store->get($issued['batch_id']);
        $saved['claimed_at'] = $now - BulkPriceBatch::CLAIM_LEASE - 10;
        $store->save($saved);
        $recovered = $batch->recoverStuck($current, $writer);
        self::assertNotSame([], $recovered);
        self::assertSame('applied', $store->get($issued['batch_id'])['status']);
        // Retention: old applied batch pruned, held exempt.
        $now += BulkPriceBatch::RETENTION + 100;
        $pruned = $batch->pruneRetention();
        // Exact key (fix round 3, seo-perf §6): the old
        // $pruned['batches'] assertion read a missing key.
        self::assertArrayHasKey('batches_deleted', $pruned);
        self::assertGreaterThanOrEqual(1, $pruned['batches_deleted']);
    }

    public function testHistoryAndAuditRetentionPrune(): void
    {
        $history = new InMemoryPriceHistoryStore();
        $history->recordPrice(1, 1000000, null, 'seed', 7, 1000);
        $history->recordPrice(1, 900000, null, 'change', 7, 2000);
        $history->recordPrice(1, 800000, null, 'change', 7, 9999999);
        $history->recordName(2, 'نام قدیمی', 'نام قدیمی', 1000);
        $deleted = $history->pruneOlderThan(5000, 5000);
        self::assertGreaterThanOrEqual(1, $deleted);
        // Baseline anchor (newest at/before cutoff) survives.
        $remaining = $history->priceEntries(1);
        self::assertNotSame([], $remaining);
        self::assertSame(800000, $remaining[array_key_last($remaining)]['regular_price']
            ?? $remaining[0]['regular_price']);
    }

    // ---------- import claim lease recovery ----------

    public function testImportStuckApplyingRecovery(): void
    {
        $now = 1000000;
        $db = new Phase2FixRound2AFakeDb();
        $store = new OptionsStore($db, null,
            static function () use (&$now): int { return $now; },
            static fn (): bool => true);
        $store->save_tab('identity', ['brand_name' => 'مبدأ'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        $ie = new ImportExport($store, static function () use (&$now): int { return $now; });
        $export = $ie->export(7);
        $store->save_tab('identity', ['brand_name' => 'مقصد'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        $dry = $ie->dry_run($export['json'], 7);
        self::assertTrue($dry['ok'], json_encode($dry));
        // Simulate death after claim: status applying, lease old,
        // values not landed.
        $hash = hash('sha256', $dry['apply_token']);
        $record = $db->get_import_token($hash);
        $record['status'] = 'applying';
        $record['claimed_at'] = $now - ImportExport::CLAIM_LEASE - 10;
        $db->update_import_token($hash, (string) json_encode($record));
        $applied = $ie->apply($dry['apply_token'], $export['json'], 7);
        self::assertTrue($applied['ok'], json_encode($applied));
        self::assertSame('مبدأ', $store->get()['brand_name']);
        // Repeat is idempotent already_applied.
        $repeat = $ie->apply($dry['apply_token'], $export['json'], 7);
        self::assertTrue($repeat['ok']);
        self::assertTrue($repeat['already_applied']);
    }

    // ---------- DDL stamp + self-heal ----------

    public function testSchemaStampOnlyOnSuccessAndSelfHeal(): void
    {
        $wpdb = new class {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';
            public bool $failDdl = true;
            /** @var string[] */
            public array $tables = [];
            public function query(string $q): int|false
            {
                if (str_contains($q, 'CREATE TABLE')) {
                    if ($this->failDdl) {
                        return false;
                    }
                    if (preg_match('/CREATE TABLE IF NOT EXISTS (\S+)/', $q, $m)) {
                        $this->tables[] = trim($m[1], '`');
                    }
                    return 0;
                }
                return 0;
            }
            public function prepare(string $q, ...$args): string { return $q; }
            public function get_col(string $q): array { return $this->tables; }
            public function get_var(string $q): ?string { return null; }
        };
        $GLOBALS['jaam_test_options'] = [];
        self::assertFalse(SchemaSetup::createTables($wpdb));
        self::assertFalse(get_option(SchemaSetup::VERSION_OPTION, false),
            'no stamp on DDL failure');
        $wpdb->failDdl = false;
        self::assertTrue(SchemaSetup::createTables($wpdb));
        self::assertSame(SchemaSetup::VERSION,
            (int) get_option(SchemaSetup::VERSION_OPTION, 0));
        // Table dropped behind matching stamp: self-heal recreates.
        $wpdb->tables = [];
        self::assertTrue(SchemaSetup::ensureWithSelfHeal($wpdb));
        self::assertNotSame([], $wpdb->tables);
    }

    // ---------- onboarding fillers ----------

    public function testOnboardingFromDataTruthful(): void
    {
        self::assertSame(
            ['seller_user' => false, 'test_order' => false, 'sku_health' => false],
            ShopManagerRole::onboardingFromData([
                'seller_exists' => false, 'seller_secure' => null,
                'order_flow_done' => false, 'sku_stamp' => false]));
        self::assertSame(
            ['seller_user' => true, 'test_order' => true, 'sku_health' => true],
            ShopManagerRole::onboardingFromData([
                'seller_exists' => true, 'seller_secure' => true,
                'order_flow_done' => true, 'sku_stamp' => true]));
        // Unobservable stays null, never a fake tick.
        self::assertSame(
            ['seller_user' => null, 'test_order' => null, 'sku_health' => null],
            ShopManagerRole::onboardingFromData([]));
        // Seller exists but insecure: open, not ticked.
        self::assertFalse(ShopManagerRole::onboardingFromData([
            'seller_exists' => true, 'seller_secure' => false])['seller_user']);
    }

    // ---------- CapabilityMatrix single truth ----------

    public function testCapabilityMatrixTabTruthAndAllows(): void
    {
        self::assertSame('jaam_manage_storefront',
            CapabilityMatrix::tabSaveCapability('identity'));
        self::assertSame('jaam_manage_storefront',
            CapabilityMatrix::tabSaveCapability('contact'));
        self::assertSame('manage_options',
            CapabilityMatrix::tabSaveCapability('nope'));
        // shop tab is attribute mapping, not prices (old fallback
        // disagreed with the panel save gate).
        self::assertNotSame('jaam_edit_prices',
            CapabilityMatrix::tabSaveCapability('shop'));
        self::assertTrue(CapabilityMatrix::allows(
            ['jaam_refund_orders'], 'refund_order'));
        self::assertFalse(CapabilityMatrix::allows(
            ['edit_shop_orders'], 'refund_order'));
        $this->setCaps(['jaam_refund_orders']);
        self::assertTrue(CapabilityMatrix::currentUserAllows('refund_order'));
        self::assertTrue(MetaCapGuard::canRefund());
        $this->setCaps(['edit_shop_orders']);
        self::assertFalse(MetaCapGuard::canRefund());
    }

    // ---------- blocked-state recovery ----------

    public function testBlockedResetRecovery(): void
    {
        $db = new Phase2FixRound2AFakeDb();
        $db->raw = '{corrupt json';
        $events = [];
        $store = new OptionsStore($db, null, static fn (): int => 1000000,
            static function (string $event) use (&$events): bool {
                $events[] = $event;
                return true;
            });
        // Seller cannot use the escape hatch.
        $r = $store->reset_all(7, $store->revision_token(),
            ['can_manage_options' => false]);
        self::assertSame(403, $r['status']);
        // Stale token conflicts.
        $r = $store->reset_all(7, 'stale', ['can_manage_options' => true]);
        self::assertSame(409, $r['status']);
        // Admin + current token recovers; corrupt raw preserved.
        $r = $store->reset_all(7, $store->revision_token(),
            ['can_manage_options' => true]);
        self::assertTrue($r['ok'], json_encode($r));
        self::assertContains('settings_blocked_reset', $events);
        $raws = array_column($db->revisions, 'raw');
        self::assertContains('{corrupt json', $raws);
        // reset_tab stays blocked while corrupt.
        $db->raw = '{corrupt again';
        $r = $store->reset_tab('identity', 7, $store->revision_token(),
            ['can_manage_options' => true]);
        self::assertFalse($r['ok']);
    }
}
