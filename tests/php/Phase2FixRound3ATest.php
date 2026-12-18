<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 3, agent A (core security): adversarial
 * tests for audit-round-3 security §3 + architect C2/C3/C4/C6/C7.
 * Paid-order money reduction (comma/space fee, line cut, qty 0,
 * admin coupon on paid, shipping cut; unpaid untouched), audit
 * rejection checked + tools audit + fault injection, legacy
 * current-logo SVG re-sanitize, contact-channel domain binding,
 * substitute bilingual mapping, rollback-window stuck recovery,
 * atomic re-claim/single-child, held-queue cap explicit, import
 * recovery only on landed proof, T51 v1->v2 migration, dropped-
 * column self-heal, schema descriptions/enum labels, meta errors
 * in catalog.
 */

use JaamStoreCore\Meta\AttachmentGate;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Options\ImportExport;
use JaamStoreCore\Options\OptionsDb;
use JaamStoreCore\Options\OptionsDecoder;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsStore;
use JaamStoreCore\Options\SchemaSetup;
use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\SubstituteProductGuard;
use JaamStoreCore\Pricing\WpdbPriceBatchStore;
use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use JaamStoreCore\Support\ErrorMessages;
use JaamStoreCore\Support\SystemTools;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r3a_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r3a_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r3a_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r3a_src . '/*/*.php') as $jaam_r3a_file) {
    require_once $jaam_r3a_file;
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
if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        return in_array($cap, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('get_post_type')) {
    function get_post_type(int $id): string|false
    {
        return $GLOBALS['jaam_a_post_types'][$id] ?? false;
    }
}
if (!function_exists('get_post_mime_type')) {
    function get_post_mime_type(int $id): string|false
    {
        return $GLOBALS['jaam_test_mimes'][$id] ?? false;
    }
}

/** Fake order item: total/quantity/code/type. */
final class JaamR3aItem
{
    public function __construct(
        private int $id,
        private float $total,
        private float $quantity = 1,
        private ?string $code = null
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_subtotal(): float { return $this->total; }
    public function get_total_tax(): float { return 0.0; }
    public function get_quantity(): float { return $this->quantity; }
    public function get_code(): ?string { return $this->code; }
    public function get_type(): string { return null !== $this->code ? 'coupon' : 'line_item'; }
    public function get_order_id(): int { return 0; }
}

/** Fake WC_Order surface the paid gate reads. */
final class JaamR3aOrder
{
    /** @param array<string,JaamR3aItem[]> $itemsByType */
    public function __construct(
        private int $id,
        private float $total,
        private string $status,
        private bool $datePaid,
        private array $itemsByType = []
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_total(): float { return $this->total; }
    public function get_status(): string { return $this->status; }
    public function get_date_paid(): ?object
    {
        return $this->datePaid ? new DateTimeImmutable('@1700000000') : null;
    }
    /**
     * Mirrors Woo's REAL default (fix round 4, wp-woo §1):
     * get_items() with no argument returns line_item ONLY.
     * The previous null-returns-everything stub masked the
     * existingOrderShape shipping/fee/coupon defect.
     *
     * @param string|string[] $types @return JaamR3aItem[]
     */
    public function get_items($types = 'line_item'): array
    {
        $out = [];
        foreach ((array) $types as $type) {
            $out = array_merge($out, $this->itemsByType[$type] ?? []);
        }
        return $out;
    }
}

/** In-memory OptionsDb (CAS + token claim), import-recovery tests. */
final class JaamR3aFakeDb implements OptionsDb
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
            return true;
        }
        if (($current['status'] ?? '') !== $from) {
            return false;
        }
        $this->tokens[$token_hash] = $payload_json;
        return true;
    }
}

final class Phase2FixRound3ATest extends TestCase
{
    /** @var array<int,array{event:string,details:array}> */
    private array $auditRows = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        AuditLog::setWriterForTests(function (string $event, int $actor, array $details): bool {
            $this->auditRows[] = ['event' => $event, 'details' => $details];
            return true;
        });
        $GLOBALS['jaam_test_options'] = [];
        // Fresh audit rate-limit window (r8 E, seed 123): a
        // prior test's coalescing transient for the same
        // event/actor/object suppressed this test's audit row.
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_attached_files'] = [];
        $GLOBALS['jaam_r3a_orders'] = [];
        $this->setCaps(['edit_shop_orders']); // seller, no refund cap
        $this->setUser(7);
        unset($GLOBALS['wpdb']);
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->setCaps([]);
        $this->setUser(0);
        unset($GLOBALS['wpdb']);
    }

    /** @param string[] $caps */
    private function setCaps(array $caps): void
    {
        $GLOBALS['jaam_a_caps'] = $caps;
        $GLOBALS['jaam_c_test_caps'] = $caps;
        $GLOBALS['jaam_panel_test_caps'] = $caps;
    }

    private function setUser(int $id): void
    {
        $GLOBALS['jaam_b_user_id'] = $id;
        $GLOBALS['jaam_c_test_user_id'] = $id;
    }

    /** @return string[] */
    private function auditEvents(): array
    {
        return array_column($this->auditRows, 'event');
    }

    private function paidOrder(float $total = 10000000): JaamR3aOrder
    {
        return new JaamR3aOrder(55, $total, 'completed', true, [
            'line_item' => [new JaamR3aItem(1, 9500000, 1)],
            'shipping' => [new JaamR3aItem(2, 500000, 1)],
        ]);
    }

    // ---------- paid-order money reduction ----------

    public function testNormalizeMoneySeesWhatWooSees(): void
    {
        self::assertSame(-9000000.0, MetaCapGuard::normalizeMoneyValue('-9,000,000'));
        self::assertSame(-9000000.0, MetaCapGuard::normalizeMoneyValue('-9 000 000'));
        self::assertSame(-9000000.0, MetaCapGuard::normalizeMoneyValue(" -۹٬۰۰۰٬۰۰۰ "));
        self::assertSame(-9000000.0, MetaCapGuard::normalizeMoneyValue('-9000000.00'));
        self::assertSame(100.0, MetaCapGuard::normalizeMoneyValue('100'));
        self::assertNull(MetaCapGuard::normalizeMoneyValue('abc'));
        // Fix round 4: Woo strips the 'e' (wc_format_decimal),
        // so '1e6' is 16 to Woo — the mirror judges 16, and
        // '-9000000e0' is -90000000, never "not money".
        self::assertSame(16.0, MetaCapGuard::normalizeMoneyValue('1e6'));
        self::assertSame(-90000000.0, MetaCapGuard::normalizeMoneyValue('-9000000e0'));
        self::assertNull(MetaCapGuard::normalizeMoneyValue(null));
    }

    public function testCommaSpaceFeeDetectedOnEveryRestShape(): void
    {
        foreach (['-9,000,000', '-9 000 000', '-۹,۰۰۰,۰۰۰'] as $fee) {
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                '/wc/v3/orders/55', 'PUT',
                ['fee_lines' => [['total' => $fee]]]), $fee);
            self::assertTrue(MetaCapGuard::isRefundRestRequest(
                '/wc/v3/orders/batch', 'POST',
                ['update' => [['id' => 55, 'fee_lines' => [['total' => $fee]]]]]), $fee);
        }
        self::assertFalse(MetaCapGuard::isRefundRestRequest(
            '/wc/v3/orders/55', 'PUT', ['fee_lines' => [['total' => '9,000']]]));
    }

    public function testPaidDecisionBeforeAfter(): void
    {
        $before = ['total' => 10000000.0, 'date_paid' => true, 'status' => 'completed'];
        $after = static fn (float $total, ?float $computed = null, bool $paid = true): array => [
            'total' => $total, 'computed_total' => $computed,
            'date_paid' => $paid, 'status' => 'completed'];
        self::assertSame('total_reduced',
            MetaCapGuard::paidOrderReductionReason($before, $after(100)));
        // Intermediate save: total prop not yet recalculated but
        // items already cut (apply_coupon / calculate_taxes).
        self::assertSame('total_reduced',
            MetaCapGuard::paidOrderReductionReason($before, $after(10000000, 1000000)));
        self::assertSame('date_paid_cleared',
            MetaCapGuard::paidOrderReductionReason($before, $after(10000000, null, false)));
        self::assertNull(MetaCapGuard::paidOrderReductionReason($before, $after(10000000)));
        self::assertNull(MetaCapGuard::paidOrderReductionReason($before, $after(11000000)));
        // Unpaid untouched: any reduction is ordinary management.
        $unpaid = ['total' => 10000000.0, 'date_paid' => false, 'status' => 'pending'];
        self::assertNull(MetaCapGuard::paidOrderReductionReason($unpaid, $after(0, 0, false)));
    }

    public function testPaidPayloadNamedAttacks(): void
    {
        $existing = ['total' => 10000000.0, 'coupon_codes' => ['old10'], 'items' => [
            1 => ['total' => 9500000.0, 'quantity' => 1.0],
            2 => ['total' => 500000.0, 'quantity' => 1.0],
        ]];
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'total' => '100', 'subtotal' => '100']]], $existing));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'quantity' => 0]]], $existing));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['shipping_lines' => [['id' => 2, 'total' => '0']]], $existing));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['coupon_lines' => [['code' => 'admin90']]], $existing));
        self::assertTrue(MetaCapGuard::paidPayloadReducesMoney(
            ['date_paid' => null], $existing));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['coupon_lines' => [['code' => 'OLD10']]], $existing));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['line_items' => [['id' => 1, 'total' => '9600000']]], $existing));
        self::assertFalse(MetaCapGuard::paidPayloadReducesMoney(
            ['billing' => ['first_name' => 'الف']], $existing));
    }

    public function testWooLayerGateThrowsAndAudits(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $cut = new JaamR3aOrder(55, 100, 'completed', true, [
            'line_item' => [new JaamR3aItem(1, 100, 1)],
        ]);
        try {
            MetaCapGuard::guardPaidOrderSave($cut);
            self::fail('paid reduction must throw before persisting');
        } catch (Exception $e) {
            self::assertStringContainsString('پرداخت‌شده', $e->getMessage());
        }
        self::assertContains('paid_order_reduction_rejected', $this->auditEvents());

        // Unpaid order: same cut passes untouched.
        $GLOBALS['jaam_r3a_orders'][56] = new JaamR3aOrder(56, 10000000, 'pending', false);
        MetaCapGuard::guardPaidOrderSave(new JaamR3aOrder(56, 0, 'pending', false));
        // Refund-capable admin passes.
        $this->setCaps(['jaam_refund_orders']);
        MetaCapGuard::guardPaidOrderSave($cut);
        // System actor (gateway/cron) passes.
        $this->setCaps([]);
        $this->setUser(0);
        MetaCapGuard::guardPaidOrderSave($cut);
        $this->addToAssertionCount(3);
    }

    public function testRestPaidPreCheckClean403(): void
    {
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $request = static fn (string $route, array $params): object => new class($route, $params) {
            public function __construct(private string $route, private array $params) {}
            public function get_route(): string { return $this->route; }
            public function get_method(): string { return 'PUT'; }
            public function get_params(): array { return $this->params; }
        };
        $attacks = [
            ['/wc/v3/orders/55', ['line_items' => [['id' => 1, 'total' => '100']]]],
            ['/wc/v3/orders/55', ['coupon_lines' => [['code' => 'admin90']]]],
            ['/wc/v3/orders/55', ['shipping_lines' => [['id' => 2, 'total' => '0']]]],
            ['/wc/v3/orders/batch', ['update' => [['id' => 55,
                'line_items' => [['id' => 1, 'quantity' => 0]]]]]],
        ];
        foreach ($attacks as [$route, $params]) {
            $result = MetaCapGuard::guardRefundRest(null, null, $request($route, $params));
            self::assertInstanceOf(WP_Error::class, $result, $route);
            self::assertSame(403, $result->get_error_data()['status']);
        }
        self::assertContains('paid_order_reduction_rejected', $this->auditEvents());
        // Unpaid order management untouched.
        $GLOBALS['jaam_r3a_orders'][57] = new JaamR3aOrder(57, 10000000, 'pending', false, [
            'line_item' => [new JaamR3aItem(1, 9500000, 1)],
        ]);
        self::assertNull(MetaCapGuard::guardRefundRest(null, null,
            $request('/wc/v3/orders/57', ['line_items' => [['id' => 1, 'total' => '100']]])));
    }

    // ---------- audit checked + fault injection ----------

    public function testRejectionAuditCheckedWithFallbackAlert(): void
    {
        AuditLog::setWriterForTests(static fn (): bool => false);
        self::assertFalse(AuditLog::recordRejection(
            'refund_attempt_rejected', 7, ['surface' => 'rest'], 'order'));
        $alert = get_option(AuditLog::FAILURE_ALERT_OPTION);
        self::assertIsArray($alert);
        self::assertSame('refund_attempt_rejected', $alert['event']);
        self::assertSame(1, $alert['count']);
        // Retry lands: transient failure, no new alert.
        $calls = 0;
        AuditLog::setWriterForTests(static function () use (&$calls): bool {
            return ++$calls >= 2;
        });
        self::assertTrue(AuditLog::recordRejection(
            'refund_attempt_rejected', 7, [], 'order'));
        self::assertSame(1, get_option(AuditLog::FAILURE_ALERT_OPTION)['count']);
    }

    public function testRejectionStandsWhenAuditFails(): void
    {
        AuditLog::setWriterForTests(static fn (): bool => false);
        $GLOBALS['jaam_r3a_orders'][55] = $this->paidOrder();
        $request = new class {
            public function get_route(): string { return '/wc/v3/orders/55'; }
            public function get_method(): string { return 'PUT'; }
            public function get_params(): array
            {
                return ['fee_lines' => [['total' => '-9,000,000']]];
            }
        };
        $result = MetaCapGuard::guardRefundRest(null, null, $request);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame(403, $result->get_error_data()['status']);
        self::assertTrue($result->get_error_data()['audit_failed']);
        self::assertIsArray(get_option(AuditLog::FAILURE_ALERT_OPTION));
    }

    public function testSystemToolsAuditedAndCapChecked(): void
    {
        $this->setCaps(['manage_options']);
        $result = SystemTools::runClearCache();
        self::assertIsString($result);
        $toolEvents = array_values(array_filter($this->auditRows,
            static fn (array $r): bool => 'system_tool_run' === $r['event']));
        self::assertCount(2, $toolEvents);
        self::assertSame('intent', $toolEvents[0]['details']['phase']);
        self::assertSame('completion', $toolEvents[1]['details']['phase']);
        self::assertSame('clear_cache', $toolEvents[0]['details']['tool']);

        // Seller: forbidden, rejection audited, nothing runs.
        $this->setCaps(['jaam_manage_storefront']);
        $this->auditRows = [];
        $result = SystemTools::runClearCache();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertSame('rejected', $this->auditRows[0]['details']['phase']);

        // Audit store dead: intent fail-closed, tool does not run.
        $this->setCaps(['manage_options']);
        AuditLog::setWriterForTests(static fn (): bool => false);
        $result = SystemTools::runClearCache();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('اجرا نشد', $result['message']);
    }

    public function testBatchCompletionAuditFaultInjection(): void
    {
        $now = 1000000;
        $rows = [['id' => 1, 'parent_id' => 0, 'type' => 'simple', 'title' => 'الف',
            'sku' => 'A-1', 'category_ids' => [10], 'regular_price' => 1000000,
            'sale_price' => null, 'stock_status' => 'instock', 'inquiry' => false,
            'baseline_regular' => 1000000, 'baseline_sale' => null]];
        $current = static function (int $id) use (&$rows): ?array {
            return $rows[0] ?? null;
        };
        $writer = static function (array $item) use (&$rows): bool {
            $rows[0]['regular_price'] = $item['new_regular'];
            return true;
        };
        $auditOk = true;
        $events = [];
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            static function () use (&$now): int { return $now; },
            static function (string $event) use (&$auditOk, &$events): bool {
                $events[] = $event;
                return $auditOk || 'price_batch_applied' !== $event;
            });
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]), 7);
        $auditOk = false; // completion audit dies
        $res = $batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer);
        self::assertFalse($res['ok']);
        self::assertSame('audit_failed', $res['error']);
        self::assertSame('applying', $store->get($issued['batch_id'])['status']);
        // Recovery with audit back seals idempotently.
        $auditOk = true;
        $recovered = $batch->recoverStuck($current, $writer);
        self::assertTrue($recovered[0]['ok'], json_encode($recovered));
        self::assertSame('applied', $store->get($issued['batch_id'])['status']);
        self::assertContains('price_batch_recovered', $events);
    }

    // ---------- legacy logo SVG ----------

    public function testLegacyCurrentLogoResanitized(): void
    {
        $this->setCaps(['jaam_manage_storefront', 'jaam_upload_logo_svg']);
        $GLOBALS['jaam_a_post_types'][501] = 'attachment';
        $GLOBALS['jaam_test_mimes'][501] = 'image/svg+xml';
        $tmp = tempnam(sys_get_temp_dir(), 'jaam-svg-') . '.svg';
        // Legacy dirty SVG already sitting as the current logo,
        // no sanitized stamp: re-selection must now fail.
        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg">'
            . '<script>alert(1)</script><rect width="10" height="10"/></svg>');
        $GLOBALS['jaam_test_attached_files'][501] = $tmp;
        update_option('jaamstore_options', (string) json_encode(
            ['values' => ['logo_image' => ['id' => 501]]]));
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, true));
        // Same current logo, file clean: re-selection passes.
        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg" '
            . 'viewBox="0 0 10 10"><rect width="10" height="10" fill="#000"/></svg>');
        self::assertNull(AttachmentGate::check(501, true));
        // Favicon/other fields never accept it.
        self::assertSame('svg_not_allowed', AttachmentGate::check(501, false));
        @unlink($tmp);
    }

    // ---------- contact channels domain binding ----------

    public function testChannelDomainBinding(): void
    {
        $ok = [
            ['اینستاگرام', 'https://www.instagram.com/jaamstore'],
            ['تلگرام', 'https://t.me/jaamstore'],
            ['واتساپ', 'https://wa.me/989123456789'],
            ['ایتا', 'https://eitaa.com/jaamstore'],
            ['روبیکا', 'https://rubika.ir/jaamstore'],
            ['نقشه فروشگاه', 'https://neshan.org/maps/x'],
            ['تلفن ثابت', 'tel:+983112345678'],
            ['ایمیل', 'mailto:info@jaamstore.ir'],
            ['شعبه مرکزی', 'https://jaamstore.ir/branch'],
        ];
        foreach ($ok as [$label, $url]) {
            self::assertTrue(MetaRegistry::channelDomainAllowed($label, $url),
                $label . ' ' . $url);
        }
        $bad = [
            ['اینستاگرام', 'https://evil.example/jaamstore'],
            ['اینستاگرام', 'https://instagram.com.evil.example/'],
            ['اینستاگرام', 'https://instagram.com@evil.example/'],
            ['تلگرام', 'https://telegram.evil.example/'],
            ['واتساپ', 'https://whatsapp.evil.example/'],
            ['تلفن ثابت', 'https://evil.example/call'],
            ['ایمیل', 'https://evil.example/mail'],
            ['شعبه مرکزی', 'https://jaamstore.ir@evil.example/'],
        ];
        foreach ($bad as [$label, $url]) {
            self::assertFalse(MetaRegistry::channelDomainAllowed($label, $url),
                $label . ' ' . $url);
        }
        $r = MetaRegistry::validate('_jaam_contact_channels', [
            ['label' => 'اینستاگرام', 'url' => 'https://evil.example/x', 'note' => ''],
        ]);
        self::assertFalse($r['ok']);
        self::assertStringContainsString('دامنه همان شبکه', $r['errors'][0]);
    }

    // ---------- substitute bilingual ----------

    public function testSubstituteBilingualMapping(): void
    {
        $existing = ['title' => 'iPhone 17 Pro Max 256'];
        foreach ([
            'آیفون 17 پرو مکس 256',
            'گوشی موبایل اپل مدل آیفون 17 پرو مکس ظرفیت 256 گیگابایت',
            'Apple iPhone seventeen pro max',
            'آیفون هفده پرومکس',
        ] as $title) {
            self::assertNotNull(
                SubstituteProductGuard::similar(['title' => $title], $existing), $title);
        }
        self::assertNull(SubstituteProductGuard::similar(
            ['title' => 'آیفون 16 پرو مکس 256'], $existing));
        // Cheap bilingual substitute inherits the baseline.
        $d = SubstituteProductGuard::creationDecision(
            ['title' => 'آیفون 17 پرو مکس 256', 'sku' => '', 'brand_key' => 'اپل',
             'regular_price' => 100, 'sale_price' => null],
            [['id' => 9, 'title' => 'iPhone 17 Pro Max 256', 'sku' => '',
              'brand_key' => 'apple', 'baseline_regular' => 100000000,
              'baseline_sale' => null, 'abandoned_at' => null, 'names' => []]],
            false, false, 2000000);
        self::assertNotSame('allow', $d['decision']);
        self::assertSame(9, $d['similar_id']);
    }

    // ---------- batch recovery edges ----------

    /** @return array{0:BulkPriceBatch,1:InMemoryPriceBatchStore,2:callable,3:callable,4:array} */
    private function batchFixture(int &$now, ?callable $audit = null): array
    {
        $rows = [['id' => 1, 'parent_id' => 0, 'type' => 'simple', 'title' => 'الف',
            'sku' => 'A-1', 'category_ids' => [10], 'regular_price' => 1000000,
            'sale_price' => null, 'stock_status' => 'instock', 'inquiry' => false,
            'baseline_regular' => 1000000, 'baseline_sale' => null]];
        $GLOBALS['jaam_r3a_rows'] = $rows;
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            static function () use (&$now): int { return $now; },
            $audit ?? static fn (): bool => true);
        $current = static fn (int $id): ?array => $GLOBALS['jaam_r3a_rows'][0] ?? null;
        $writer = static function (array $item): bool {
            $GLOBALS['jaam_r3a_rows'][0]['regular_price'] = $item['new_regular'];
            $GLOBALS['jaam_r3a_rows'][0]['sale_price'] = $item['new_sale'];
            $GLOBALS['jaam_r3a_rows'][0]['stock_status'] = $item['new_stock_status'];
            return true;
        };
        return [$batch, $store, $current, $writer, $rows];
    }

    public function testRollbackWindowStuckRecovery(): void
    {
        $now = 1000000;
        [$batch, $store, $current, $writer, $rows] = $this->batchFixture($now);
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]), 7);
        self::assertTrue($batch->apply($issued['batch_id'], $issued['token'],
            7, $current, $writer)['ok']);
        // Rollback claimed inside the window, lease dies, day 8:
        // resume must finish, not strand in rolling_back forever.
        $store->claim($issued['batch_id'], 'applied', 'rolling_back');
        $saved = $store->get($issued['batch_id']);
        $saved['claimed_at'] = $now;
        $store->save($saved);
        $now += BulkPriceBatch::ROLLBACK_WINDOW + 86400;
        $rb = $batch->rollback($issued['batch_id'], $current, $writer, 1, true);
        self::assertTrue($rb['ok'], json_encode($rb));
        self::assertSame('rolled_back', $store->get($issued['batch_id'])['status']);
        self::assertSame(1000000, $GLOBALS['jaam_r3a_rows'][0]['regular_price']);

        // Starting a rollback past the window still refuses.
        $now2 = 1000000;
        [$batch2, $store2, $current2, $writer2, $rows2] = $this->batchFixture($now2);
        $issued2 = $batch2->createPreview(
            BulkPriceEditor::preview($rows2, [1 => ['regular_price' => 1100000]]), 7);
        $batch2->apply($issued2['batch_id'], $issued2['token'], 7, $current2, $writer2);
        $now2 += BulkPriceBatch::ROLLBACK_WINDOW + 1;
        $rb2 = $batch2->rollback($issued2['batch_id'], $current2, $writer2, 7);
        self::assertFalse($rb2['ok']);
        self::assertSame('rollback_window_expired', $rb2['error']);
    }

    public function testAtomicReclaimAndSingleChild(): void
    {
        $store = new InMemoryPriceBatchStore();
        $store->save(['batch_id' => 'pb_x', 'status' => 'applying',
            'claimed_at' => 100, 'items' => []]);
        self::assertTrue($store->reclaim('pb_x', 'applying', 100, 2000));
        self::assertFalse($store->reclaim('pb_x', 'applying', 100, 3000),
            'second resumer with stale expected claim loses');

        $child = ['batch_id' => 'pb_c1', 'parent_batch_id' => 'pb_x',
            'status' => 'preview', 'items' => []];
        self::assertTrue($store->insertHeldChildIfNoneActive($child));
        $child['batch_id'] = 'pb_c2';
        self::assertFalse($store->insertHeldChildIfNoneActive($child));

        // $wpdb store: conditional UPDATE + parent-row lock SQL.
        $wpdb = new class {
            public string $prefix = 'wp_';
            /** @var string[] */
            public array $queries = [];
            public function prepare(string $q, ...$args): string
            {
                foreach ($args as $arg) {
                    $q = (string) preg_replace('/%[sd]/', (string) $arg, $q, 1);
                }
                return $q;
            }
            public function query(string $q): int
            {
                $this->queries[] = $q;
                return 1;
            }
            public function get_var(string $q): ?string
            {
                $this->queries[] = $q;
                return str_contains($q, 'parent_batch_id') ? null : 'pb_x';
            }
            public function replace(string $t, array $d): int { return 1; }
            public function delete(string $t, array $w): int { return 1; }
        };
        $wpStore = new WpdbPriceBatchStore($wpdb);
        self::assertTrue($wpStore->reclaim('pb_x', 'applying', 100, 2000));
        self::assertStringContainsString('claimed_at = 100', $wpdb->queries[0]);
        self::assertTrue($wpStore->insertHeldChildIfNoneActive(
            ['batch_id' => 'pb_c9', 'parent_batch_id' => 'pb_x',
             'status' => 'preview', 'items' => []]));
        $joined = implode("\n", $wpdb->queries);
        self::assertStringContainsString('FOR UPDATE', $joined);
        self::assertStringContainsString('START TRANSACTION', $joined);
    }

    public function testResumeClaimLostDoesNotExecute(): void
    {
        $now = 1000000;
        $storeRef = null;
        $batchIdRef = null;
        // Audit intent side effect: a rival resumer re-claims
        // between our read and our reclaim — we must lose.
        $audit = static function (string $event) use (&$storeRef, &$batchIdRef, &$now): bool {
            if ('price_batch_intent' === $event && null !== $storeRef) {
                $saved = $storeRef->get($batchIdRef);
                $saved['claimed_at'] = $now;
                $storeRef->save($saved);
            }
            return true;
        };
        [$batch, $store, $current, $writer, $rows] = $this->batchFixture($now, $audit);
        $storeRef = $store;
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, [1 => ['regular_price' => 1100000]]), 7);
        $batchIdRef = $issued['batch_id'];
        $store->claim($issued['batch_id'], 'preview', 'applying');
        $saved = $store->get($issued['batch_id']);
        $saved['claimed_at'] = $now - BulkPriceBatch::CLAIM_LEASE - 10;
        $store->save($saved);
        $res = $batch->apply($issued['batch_id'], $issued['token'], 7, $current, $writer);
        self::assertFalse($res['ok']);
        self::assertSame('claim_lost', $res['error']);
        self::assertSame(1000000, $GLOBALS['jaam_r3a_rows'][0]['regular_price'],
            'loser never writes prices');
    }

    public function testHeldQueueCapExplicit(): void
    {
        $now = 1000000;
        [$batch, $store] = $this->batchFixture($now);
        $items = [];
        for ($i = 1; $i <= 501; $i++) {
            $items[] = ['id' => $i, 'status' => 'held'];
        }
        $store->save(['batch_id' => 'pb_held', 'status' => 'applied',
            'applied_at' => $now - 100, 'created_at' => $now - 100,
            'items' => $items]);
        $view = $batch->heldQueueView();
        self::assertSame(501, $view['total']);
        self::assertSame(500, $view['shown']);
        self::assertTrue($view['truncated']);
        self::assertCount(500, $batch->heldRows());
    }

    // ---------- import recovery landed proof ----------

    public function testImportRecoveryOnlyOnLandedProof(): void
    {
        $now = 1000000;
        $db = new JaamR3aFakeDb();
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
        // Claim dies mid-apply; an UNRELATED save advances the
        // revision. That must not seal already_applied.
        $hash = hash('sha256', $dry['apply_token']);
        $record = $db->get_import_token($hash);
        $record['status'] = 'applying';
        $record['claimed_at'] = $now - ImportExport::CLAIM_LEASE - 10;
        $db->update_import_token($hash, (string) json_encode($record));
        $store->save_tab('identity', ['brand_name' => 'نامرتبط'],
            $store->revision_token(), 7, ['can_manage_options' => true]);
        $res = $ie->apply($dry['apply_token'], $export['json'], 7);
        self::assertFalse($res['ok'], json_encode($res));
        self::assertEmpty($res['already_applied'] ?? null);
        self::assertSame('نامرتبط', $store->get()['brand_name']);
    }

    public function testImportRecoveryLandedSealsApplied(): void
    {
        $now = 1000000;
        $db = new JaamR3aFakeDb();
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
        // Import lands, process dies before sealing the token.
        $applied = $ie->apply($dry['apply_token'], $export['json'], 7);
        self::assertTrue($applied['ok'], json_encode($applied));
        $hash = hash('sha256', $dry['apply_token']);
        $record = $db->get_import_token($hash);
        // Rebuild an applying record carrying the imported values
        // (finishToken stripped them; a died process had not).
        $record['status'] = 'applying';
        $record['claimed_at'] = $now - ImportExport::CLAIM_LEASE - 10;
        $record['values'] = $store->get();
        $db->update_import_token($hash, (string) json_encode($record));
        $res = $ie->apply($dry['apply_token'], $export['json'], 7);
        self::assertTrue($res['ok'], json_encode($res));
        self::assertTrue($res['already_applied']);
        self::assertTrue($res['recovered']);
    }

    // ---------- T51 migration + schema descriptions ----------

    public function testSchemaMigrationV1ToV2(): void
    {
        self::assertSame(2, OptionsSchema::SCHEMA_VERSION);
        $decoder = new OptionsDecoder(static function (): void {});
        $raw = (string) json_encode(['schema_version' => 1, 'revision' => 3,
            'values' => ['brand_name' => 'برند قدیمی', 'mystery_key' => 1]]);
        $r = $decoder->decode($raw);
        self::assertFalse($r['blocked']);
        self::assertSame(1, $r['migrated_from']);
        self::assertSame(2, $r['schema_version']);
        self::assertSame('برند قدیمی', $r['values']['brand_name']);
        self::assertArrayNotHasKey('mystery_key', $r['values']);
        $reasons = array_column($r['warnings'], 'reason');
        self::assertContains('schema_migrated', $reasons);
        self::assertContains('unknown_key', $reasons);
        // Unknown/newer and missing-step chains block, never guess.
        $r = $decoder->decode((string) json_encode(
            ['schema_version' => 99, 'revision' => 1, 'values' => []]));
        self::assertTrue($r['blocked']);
        self::assertNull(OptionsDecoder::migrateValues([], 1, 3));
        self::assertNull(OptionsDecoder::migrateValues([], 3, 2));
        // v1 export file imports through the same steps.
        $now = 1000000;
        $store = new OptionsStore(new JaamR3aFakeDb(), null,
            static function () use (&$now): int { return $now; },
            static fn (): bool => true);
        $ie = new ImportExport($store, static function () use (&$now): int { return $now; });
        $v1 = (string) json_encode(['schema_version' => 1,
            'values' => ['brand_name' => 'از فایل قدیمی']]);
        $dry = $ie->dry_run($v1, 7);
        self::assertTrue($dry['ok'], json_encode($dry));
    }

    public function testSchemaDescriptionsAndEnumLabelsInCore(): void
    {
        $walk = static function (array $defs) use (&$walk): void {
            foreach ($defs as $key => $def) {
                self::assertNotSame('', trim((string) ($def['description'] ?? '')),
                    'description for ' . $key);
                if ('enum' === ($def['type'] ?? '')) {
                    foreach ((array) $def['choices'] as $value => $label) {
                        self::assertIsString($value, 'enum value key ' . $key);
                        self::assertMatchesRegularExpression('/\p{Arabic}/u',
                            (string) $label, 'Persian label ' . $key . '=' . $value);
                    }
                }
                if (isset($def['item'])) {
                    $walk($def['item']);
                }
            }
        };
        $walk(OptionsSchema::fields());
    }

    // ---------- SchemaSetup dropped column ----------

    public function testDroppedColumnSelfHeal(): void
    {
        $expected = SchemaSetup::expectedColumns();
        self::assertArrayHasKey('claimed_at', $expected['jaam_price_batches']);
        self::assertArrayHasKey('status', $expected['jaam_import_tokens']);
        self::assertSame($expected, SchemaSetup::columnMigrations());

        $prefix = 'wp_';
        $allRows = [];
        foreach ($expected as $suffix => $columns) {
            foreach (array_keys($columns) as $column) {
                if ('jaam_price_batches' === $suffix && 'claimed_at' === $column) {
                    continue; // the dropped column
                }
                $allRows[] = ['table_name' => $prefix . $suffix,
                    'column_name' => $column];
            }
        }
        $wpdb = new class($allRows) {
            public string $prefix = 'wp_';
            /** @var string[] */
            public array $queries = [];
            public function __construct(private array $rows) {}
            public function prepare(string $q, ...$args): string
            {
                foreach ($args as $arg) {
                    $q = (string) preg_replace('/%[sd]/', (string) $arg, $q, 1);
                }
                return $q;
            }
            public function query(string $q): int
            {
                $this->queries[] = $q;
                return 0;
            }
            public function get_col(string $q): array
            {
                if (str_contains($q, 'information_schema.tables')) {
                    return array_map(static fn (string $s): string => 'wp_' . $s,
                        array_keys(SchemaSetup::expectedColumns()));
                }
                // SHOW COLUMNS: claimed_at missing, everything else present.
                return str_contains($q, 'claimed_at') ? [] : ['x'];
            }
            public function get_results(string $q, $format = null): array
            {
                return $this->rows;
            }
        };
        update_option(SchemaSetup::VERSION_OPTION, SchemaSetup::VERSION);
        self::assertTrue(SchemaSetup::ensureWithSelfHeal($wpdb));
        $joined = implode("\n", $wpdb->queries);
        self::assertStringContainsString(
            'ALTER TABLE wp_jaam_price_batches ADD COLUMN claimed_at', $joined);
    }

    // ---------- meta errors in catalog ----------

    public function testMetaErrorsComeFromCatalog(): void
    {
        $r = MetaRegistry::validate('_jaam_colors', [['name' => '', 'hex' => '#fff000']]);
        self::assertFalse($r['ok']);
        self::assertSame(
            ErrorMessages::message('meta_color_name_required', ['row' => 1]),
            $r['errors'][0]);
        self::assertSame('«نام کوتاه نمایشی» باید متن باشد.',
            ErrorMessages::message('meta_must_be_text', ['label' => 'نام کوتاه نمایشی']));
        self::assertSame(
            ErrorMessages::message('unknown_placeholder'),
            ErrorMessages::message('unknown_placeholder:{evil}'));
        // No inline Persian fail strings left in meta layer.
        foreach (['MetaRegistry.php', 'MetaSaver.php'] as $file) {
            $source = (string) file_get_contents(
                __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Meta/' . $file);
            self::assertDoesNotMatchRegularExpression(
                "/self::fail\\('[^']*\\p{Arabic}/u", $source, $file);
            self::assertStringContainsString('ErrorMessages::message', $source, $file);
        }
    }
}
