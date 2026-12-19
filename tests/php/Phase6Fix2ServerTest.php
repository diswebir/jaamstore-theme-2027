<?php
declare(strict_types=1);

/**
 * Phase 6 fix round 2, server items 11-21 (audit-round-2
 * synthesis): behavioural tests per defect, not source
 * strings. Live-WP proof is the integrator's serial probe
 * (strengthened assertions in tests/live/phase6-e-live-probe.py).
 */

use JaamStoreCore\Api\RestBootstrap;
use JaamStoreCore\Notifications\MerchantNotifications;
use JaamStoreCore\Api\OrderRoutes;
use JaamStoreCore\Orders\CheckoutContract;
use JaamStoreCore\Orders\CouponUsageGuard;
use JaamStoreCore\Orders\PaymentReturnHandler;
use JaamStoreCore\Orders\OrderGates;
use JaamStoreCore\Orders\OrderInput;
use JaamStoreCore\Orders\OrderCreator;
use JaamStoreCore\Orders\PublishRecoverySweep;
use JaamStoreCore\Orders\ShippingQuote;
use JaamStoreCore\Session\IdempotencyStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}
$core = dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/src/';
foreach ([
    'Options/Grapheme', 'Catalog/RateLimitStore',
    'Catalog/RateLimitInMemoryStore', 'Catalog/RateLimit',
    'Roles/AuditLog', 'Pricing/CouponCapGuard',
    'Orders/OrderInput', 'Orders/OrderMeta',
    'Orders/TrackingCode', 'Orders/OrderStatusRegistrar',
    'Orders/StockReservation', 'Orders/ReservationExpiry',
    'Orders/CouponUsageGuard', 'Orders/OrderDto',
    'Orders/ShippingQuote', 'Orders/CheckoutContract',
    'Orders/PaymentReturnHandler', 'Orders/PublishRecoverySweep',
    'Orders/OrderGates', 'Orders/OrderCreator',
    'Session/SessionStore', 'Session/SessionLifecycle',
    'Session/IdempotencyStore',
    'Notifications/OrderNotificationSettings',
    'Notifications/OrderNotificationMailer',
    'Notifications/JaamEmailBase', 'Notifications/JaamSellerEmail',
    'Notifications/JaamCustomerEmail',
    'Notifications/MerchantNotifications',
    'Security/BucketLimiter', 'Security/OrderAntiAbuse',
    'Api/RestGuard', 'Api/WooSessionInitializer', 'Api/OrderRoutes',
    'Api/RestBootstrap',
] as $file) {
    require_once $core . $file . '.php';
}

// ---- guarded stubs, same registries as sibling suites ----
if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}
if (!function_exists('wc_get_orders')) {
    function wc_get_orders(array $args = []): array
    {
        $handler = $GLOBALS['jaam_fix1_orders_handler'] ?? null;
        return is_callable($handler) ? $handler($args) : [];
    }
}
if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $body): bool
    {
        $GLOBALS['jaam_fix1_mail'][] = [$to, $subject, $body];
        return !in_array($to, (array) ($GLOBALS['jaam_fix1_mail_fail'] ?? []), true);
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('wc_get_order_statuses')) {
    function wc_get_order_statuses(): array
    {
        return $GLOBALS['jaam_fix2_statuses'] ?? [
            'wc-pending' => 'Pending', 'wc-processing' => 'Processing',
            'wc-jaam-awaiting' => 'Awaiting', 'wc-refunded' => 'Refunded',
            'wc-cancelled' => 'Cancelled', 'wc-completed' => 'Completed',
        ];
    }
}


if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value): string
    {
        return trim((string) $value);
    }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return is_array($value) ? array_map('wp_unslash', $value)
            : stripslashes((string) $value);
    }
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action): bool
    {
        return 'nonce-' . $action === $nonce;
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        return in_array($cap, $GLOBALS['jaam_c_test_caps'] ?? [], true);
    }
}
if (!function_exists('wp_get_referer')) {
    function wp_get_referer()
    {
        return $GLOBALS['jaam_c_test_referer'] ?? 'https://example.test/wp-admin/admin.php?page=wc-orders';
    }
}
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg(string $key, string $value, string $url): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?')
            . $key . '=' . rawurlencode($value);
    }
}
if (!function_exists('wp_safe_redirect')) {
    function wp_safe_redirect(string $url): bool
    {
        throw new RuntimeException('redirect:' . $url);
    }
}


if (!function_exists('WC')) {
    function WC()
    {
        return $GLOBALS['jaam_fix1_wc'] ?? null;
    }
}
if (!function_exists('remove_action')) {
    function remove_action(string $tag, $callback, int $priority = 10): bool
    {
        $GLOBALS['jaam_a_removed'][] = [$tag, $callback, $priority];
        return true;
    }
}

/** In-memory wpdb: idempotency + notification claims. */
final class Phase6Fix2FakeWpdb
{
    public string $prefix = 'wp_';
    public array $idem = [];   // "scope|key" => row
    public array $claims = []; // "order|event|channel" => row

    public function prepare(string $sql, ...$args): array
    {
        return [$sql, $args];
    }

    public function get_row(array $prepared, $output = null): ?array
    {
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'jaam_notification_claims')) {
            return $this->claims[$args[0] . '|' . $args[1] . '|' . $args[2]]
                ?? null;
        }
        if (str_contains($sql, 'jaam_idempotency')) {
            return $this->idem[$args[0] . '|' . $args[1]] ?? null;
        }
        return null; // tracking etc.: no row
    }

    public function get_var(array|string $prepared): mixed
    {
        if (is_string($prepared)) {
            return null;
        }
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'jaam_notification_claims')) {
            $row = $this->claims[$args[0] . '|' . $args[1] . '|' . $args[2]]
                ?? null;
            if (null === $row) {
                return null;
            }
            return str_contains($sql, 'SELECT status')
                ? $row['status'] : $row['attempts'];
        }
        if (str_contains($sql, 'GET_LOCK')) {
            return 1;
        }
        return null;
    }

    public function query(array|string $prepared): int|false
    {
        if (is_string($prepared)) {
            return 0;
        }
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_idempotency')
            && str_contains($sql, 'SELECT')) {
            // transferScope: args [to, from]; SQL carries the
            // completed/expired-only condition — mirror it.
            $onlySettled = str_contains($sql, "status = 'completed'");
            foreach (array_values($this->idem) as $row) {
                if ($row['scope'] !== $args[1]) {
                    continue;
                }
                if ($onlySettled && 'completed' !== $row['status']
                    && $row['lease_ts'] > time()) {
                    continue;
                }
                if (!isset($this->idem[$args[0] . '|' . $row['key']])) {
                    $row['scope'] = $args[0];
                    $this->idem[$args[0] . '|' . $row['key']] = $row;
                }
            }
            return 1;
        }
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_idempotency')) {
            $k = $args[0] . '|' . $args[1];
            if (isset($this->idem[$k])) {
                return 0;
            }
            $this->idem[$k] = [
                'scope' => $args[0], 'key' => $args[1],
                'endpoint' => $args[2], 'body_hash' => $args[3],
                'status' => 'in_progress', 'response_redacted' => null,
                'order_id' => null, 'owner_token' => $args[4],
                'lease_ts' => strtotime($args[5]),
            ];
            return 1;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_idempotency')) {
            return $this->updateIdem($sql, $args);
        }
        if (str_contains($sql, 'DELETE FROM wp_jaam_idempotency')) {
            return $this->deleteIdem($sql, $args);
        }
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_notification_claims')) {
            $k = $args[0] . '|' . $args[1] . '|' . $args[2];
            if (isset($this->claims[$k])) {
                return 0;
            }
            $this->claims[$k] = [
                'order_id' => $args[0], 'event' => $args[1],
                'channel' => $args[2], 'status' => 'sending',
                'attempts' => 0,
                'lease_ts' => null === $args[3] ? null : strtotime($args[3]),
                'last_error' => null,
            ];
            return 1;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_notification_claims')) {
            return $this->updateClaim($sql, $args);
        }
        return 0;
    }

    private function updateIdem(string $sql, array $args): int
    {
        // Locate by owner_token when present (fix2 #13: link /
        // complete / release match owner+key in any scope).
        foreach ($this->idem as $k => $row) {
            if (str_contains($sql, "status = 'completed'")) {
                // complete: [response, order, last4, key, owner]
                // or sweep: [scope, key] / [response, scope, key]
                if (5 === count($args)) {
                    if ($row['key'] !== $args[3]
                        || $row['owner_token'] !== $args[4]) {
                        continue;
                    }
                    $this->idem[$k]['order_id'] = null === $args[1]
                        ? $row['order_id'] : (int) $args[1];
                    $this->idem[$k]['response_redacted'] = $args[0];
                } elseif (3 === count($args)) {
                    if ($row['scope'] !== $args[1] || $row['key'] !== $args[2]) {
                        continue;
                    }
                    $this->idem[$k]['response_redacted'] = $args[0];
                } else {
                    if ($row['scope'] !== $args[0] || $row['key'] !== $args[1]) {
                        continue;
                    }
                }
                $this->idem[$k]['status'] = 'completed';
                return 1;
            }
            if (str_contains($sql, 'SET order_id')) {
                // link: [order, last4, key, owner]
                if ($row['key'] === $args[2]
                    && $row['owner_token'] === $args[3]) {
                    $this->idem[$k]['order_id'] = (int) $args[0];
                    return 1;
                }
                continue;
            }
            // takeover CAS: [owner, lease, scope, key, oldOwner, oldLease]
            if (6 === count($args) && $row['scope'] === $args[2]
                && $row['key'] === $args[3]
                && $row['owner_token'] === $args[4]) {
                $this->idem[$k]['owner_token'] = $args[0];
                $this->idem[$k]['lease_ts'] = strtotime($args[1]);
                return 1;
            }
        }
        return 0;
    }

    private function deleteIdem(string $sql, array $args): int
    {
        if (str_contains($sql, 'order_id = %d')) {
            // releaseDeletedOrder: [key, owner, order]
            foreach ($this->idem as $k => $row) {
                if ($row['key'] === $args[0]
                    && $row['owner_token'] === $args[1]
                    && $row['order_id'] === (int) $args[2]) {
                    unset($this->idem[$k]);
                    return 1;
                }
            }
            return 0;
        }
        if (str_contains($sql, 'owner_token')) {
            // release: [key, owner]
            foreach ($this->idem as $k => $row) {
                if ($row['key'] === $args[0]
                    && $row['owner_token'] === $args[1]
                    && 'in_progress' === $row['status']
                    && null === $row['order_id']) {
                    unset($this->idem[$k]);
                    return 1;
                }
            }
            return 0;
        }
        // transferScope delete: [from] + settled-only condition
        $onlySettled = str_contains($sql, "status = 'completed'");
        $n = 0;
        foreach (array_keys($this->idem) as $k) {
            $row = $this->idem[$k];
            if ($row['scope'] !== $args[0]) {
                continue;
            }
            if ($onlySettled && 'completed' !== $row['status']
                && $row['lease_ts'] > time()) {
                continue;
            }
            unset($this->idem[$k]);
            $n++;
        }
        return $n;
    }

    private function updateClaim(string $sql, array $args): int
    {
        // claimRecipient takeover: [lease, updated, order,
        // event, channel, now]; others end order/event/channel.
        $tail = 6 === count($args)
            ? [$args[2], $args[3], $args[4]]
            : array_slice($args, -3);
        $k = $tail[0] . '|' . $tail[1] . '|' . $tail[2];
        if (!isset($this->claims[$k])) {
            // recipient takeover: args [lease, updated, order,
            // event, channel, now] — tail still order/event/channel
            // only when now is last; handled below.
            return 0;
        }
        $row = $this->claims[$k];
        if (str_contains($sql, "status = 'sending'")
            && str_contains($sql, 'lease_expires_at')) {
            // claimRecipient takeover with its WHERE conditions:
            // failed/unknown, or sending with expired lease.
            // A sent row must never be re-claimed (fix2 #16).
            $claimable = in_array($row['status'], ['failed', 'unknown'], true)
                || ('sending' === $row['status']
                    && null !== $row['lease_ts']
                    && $row['lease_ts'] < time());
            if (!$claimable) {
                return 0;
            }
            $this->claims[$k]['status'] = 'sending';
            $this->claims[$k]['lease_ts'] = strtotime($args[0]);
            return 1;
        }
        if (str_contains($sql, "status = 'sent'")) {
            $this->claims[$k]['status'] = 'sent';
            $this->claims[$k]['lease_ts'] = null;
        } elseif (str_contains($sql, "status = 'failed'")) {
            $this->claims[$k]['status'] = 'failed';
            $this->claims[$k]['lease_ts'] = null;
            if (str_contains($sql, 'last_error')) {
                $this->claims[$k]['last_error'] = 'wp_mail_false';
            }
        } elseif (str_contains($sql, "status = 'sending'")) {
            $this->claims[$k]['status'] = 'sending';
        }
        if (str_contains($sql, 'attempts = %d')) {
            $this->claims[$k]['attempts'] = $args[0];
        }
        return 1;
    }
}

final class Phase6Fix2Coupon
{
    public function __construct(
        public int $usageLimit = 0,
        public int $usageCount = 0,
        public int $perUser = 1,
        public array $usedBy = [],
        public string $code = 'once',
    ) {
    }
    public function get_usage_limit(): int { return $this->usageLimit; }
    public function get_usage_count(): int { return $this->usageCount; }
    public function get_usage_limit_per_user(): int { return $this->perUser; }
    public function get_used_by(): array { return $this->usedBy; }
    public function get_code(): string { return $this->code; }
}

final class Phase6Fix2CouponItem
{
    public function __construct(private string $code) {}
    public function get_code(): string { return $this->code; }
}

final class Phase6Fix2Order
{
    public array $meta = [];
    public array $notes = [];
    public bool $deleted = false;
    public ?bool $updateStatusResult = true;
    public function __construct(
        public int $id,
        public string $status = 'jaam-awaiting',
        public string $phone = '',
        public string $email = '',
        public array $couponCodes = [],
        public bool $recorded = false,
        public int $customerId = 0,
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_status(): string { return $this->status; }
    public function get_billing_phone(): string { return $this->phone; }
    public function set_billing_phone(string $p): void { $this->phone = $p; }
    public function get_billing_email(): string { return $this->email; }
    public function get_customer_id(): int { return $this->customerId; }
    public function get_recorded_coupon_usage_counts(): bool
    {
        return $this->recorded;
    }
    public function get_items($type = ''): array
    {
        if ('coupon' === $type) {
            return array_map(
                fn ($c) => new Phase6Fix2CouponItem($c), $this->couponCodes);
        }
        return [];
    }
    public function get_coupon_codes(): array { return $this->couponCodes; }
    public function get_billing_first_name(): string { return 'Probe'; }
    public function get_billing_last_name(): string { return 'User'; }
    public function get_total(): float { return 1000.0; }
    public function get_meta($key) { return $this->meta[$key] ?? ''; }
    public function update_meta_data($k, $v): void { $this->meta[$k] = $v; }
    public function save_meta_data(): void {}
    public function add_order_note($n): void { $this->notes[] = $n; }
    public function update_status($to): bool
    {
        if (true === $this->updateStatusResult) {
            $this->status = (string) $to;
            return true;
        }
        return false;
    }
    public function delete($force = false): bool
    {
        $this->deleted = true;
        return true;
    }
}

final class Phase6Fix2ServerTest extends TestCase
{
    private Phase6Fix2FakeWpdb $db;

    protected function setUp(): void
    {
        $this->db = new Phase6Fix2FakeWpdb();
        $GLOBALS['wpdb'] = $this->db;
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_fix1_mail'] = [];
        $GLOBALS['jaam_fix1_mail_fail'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_b_user_id'] = 0;
        unset($GLOBALS['jaam_fix1_orders_handler']);
        $_REQUEST = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_fix1_orders_handler']);
        $_REQUEST = [];
        $_POST = [];
    }

    /** wc_get_orders handler over a fixed order list. */
    private function ordersHandler(array $orders): void
    {
        $GLOBALS['jaam_fix1_orders_handler'] =
            static function (array $args) use ($orders): array {
                $out = [];
                foreach ($orders as $order) {
                    if (isset($args['billing_phone'])
                        && $order->phone !== $args['billing_phone']) {
                        continue;
                    }
                    if (isset($args['billing_email'])
                        && strtolower($order->email)
                            !== strtolower((string) $args['billing_email'])) {
                        continue;
                    }
                    if (isset($args['status'])
                        && !in_array($order->status, (array) $args['status'], true)) {
                        continue;
                    }
                    $out[] = $order;
                }
                return array_slice($out, 0, (int) ($args['limit'] ?? 100));
            };
    }

    // ---- #11 logged-in identity counting ----
    public function testLoggedInFreshAccountSameMobileBlocked(): void
    {
        $prior = new Phase6Fix2Order(1, 'completed', '09123456789',
            'guest@example.test', ['once']);
        $this->ordersHandler([$prior]);
        $coupon = new Phase6Fix2Coupon(perUser: 1, usedBy: []);
        // Fresh account (user 77, empty used_by), same mobile.
        self::assertTrue(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09123456789', 'fresh@example.test'));
        // Different mobile+email: allowed.
        self::assertFalse(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09120001122', 'fresh@example.test'));
        // Same email as guest order, different mobile: blocked.
        self::assertTrue(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09120001122', 'guest@example.test'));
    }

    public function testUsedByEmailEntryCountsForLoggedIn(): void
    {
        $this->ordersHandler([]);
        $coupon = new Phase6Fix2Coupon(perUser: 1,
            usedBy: ['Person@Example.test']);
        self::assertTrue(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09120001122', 'person@example.test'));
    }

    // ---- #11 self-exclusion in every branch ----
    public function testSelfExclusionRecordedOrderAllBranches(): void
    {
        $self = new Phase6Fix2Order(9, 'checkout-draft', '09123456789',
            'a@example.test', ['once'], recorded: true, customerId: 77);
        $GLOBALS['jaam_r3a_orders'][9] = $self;
        $this->ordersHandler([$self]);
        // Global limit 1 already counted by this very order,
        // per-user 1 already in used_by: sweep must not cancel.
        $coupon = new Phase6Fix2Coupon(usageLimit: 1, usageCount: 1,
            perUser: 1, usedBy: [77]);
        self::assertFalse(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09123456789', 'a@example.test', 9));
        // Another order (no exclusion) is still blocked.
        self::assertTrue(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 88, '09120001122', 'b@example.test'));
    }

    public function testProspectiveDraftSubtractsNothing(): void
    {
        $draft = new Phase6Fix2Order(10, 'checkout-draft', '09123456789',
            'a@example.test', ['once'], recorded: false, customerId: 77);
        $GLOBALS['jaam_r3a_orders'][10] = $draft;
        $this->ordersHandler([]);
        $coupon = new Phase6Fix2Coupon(usageLimit: 1, usageCount: 1,
            perUser: 1, usedBy: [77]);
        self::assertTrue(CouponUsageGuard::usageExceeded(
            $this->db, $coupon, 77, '09123456789', 'a@example.test', 10));
    }

    // ---- #12 mobile forms + write normalization ----
    public function testMobileFormsCoverEquivalents(): void
    {
        $forms = CouponUsageGuard::mobileForms('09123456789');
        foreach (['09123456789', '(0912) 345-6789', '0912 34 56 789',
                  '98 912 345 6789', '+98 912 345 6789',
                  '0098-912-345-6789', '۰۹۱۲۳۴۵۶۷۸۹'] as $form) {
            self::assertContains($form, $forms, $form);
            self::assertSame('09123456789',
                OrderInput::normalizeMobile($form));
        }
        // Counting finds a legacy Store-API order stored raw.
        $legacy = new Phase6Fix2Order(2, 'completed',
            '(0912) 345-6789', '', ['once']);
        $this->ordersHandler([$legacy]);
        self::assertSame(1, CouponUsageGuard::countGuestUsage(
            $this->db, 'once', 'mobile:09123456789', true, 1));
    }

    public function testNormalizeOrderPhoneAllWritePaths(): void
    {
        $order = new Phase6Fix2Order(3, 'pending', '(0912) 345-6789');
        CouponUsageGuard::normalizeOrderPhone($order);
        self::assertSame('09123456789', $order->phone);
        $landline = new Phase6Fix2Order(4, 'pending', '02112345678');
        CouponUsageGuard::normalizeOrderPhone($landline);
        self::assertSame('02112345678', $landline->phone);
    }

    // ---- #13 scope transfer never orphans a live claim ----
    public function testTransferKeepsLiveClaimAndOwnerCompletes(): void
    {
        $store = new IdempotencyStore($this->db);
        $key = '123e4567-e89b-42d3-a456-426614174000';
        $claim = $store->claim('guest:abc', 'orders', $key,
            IdempotencyStore::bodyHash(['a' => 1]));
        self::assertSame('claimed', $claim['outcome']);
        // Login in another tab mid-flight.
        self::assertTrue($store->transferScope('guest:abc', 'user:77'));
        // Live claim stayed under guest scope, not moved/deleted.
        self::assertArrayHasKey('guest:abc|' . $key, $this->db->idem);
        self::assertArrayNotHasKey('user:77|' . $key, $this->db->idem);
        // Original request completes by owner token.
        self::assertTrue($store->complete('guest:abc', $key,
            $claim['owner'], ['order_id' => 5], 5, '1234'));
        self::assertSame('completed',
            $this->db->idem['guest:abc|' . $key]['status']);
        // A later login transfer moves the settled record.
        self::assertTrue($store->transferScope('guest:abc', 'user:77'));
        self::assertArrayHasKey('user:77|' . $key, $this->db->idem);
        $replay = $store->claim('user:77', 'orders', $key,
            IdempotencyStore::bodyHash(['a' => 1]));
        self::assertSame('replay', $replay['outcome']);
    }

    public function testCompleteByOwnerAfterScopeMoved(): void
    {
        // Even if a settled-looking row was moved, owner+key
        // complete still lands (defence in depth, fix2 #13).
        $store = new IdempotencyStore($this->db);
        $key = '123e4567-e89b-42d3-a456-426614174001';
        $claim = $store->claim('guest:xyz', 'orders', $key,
            IdempotencyStore::bodyHash(['a' => 2]));
        $row = $this->db->idem['guest:xyz|' . $key];
        unset($this->db->idem['guest:xyz|' . $key]);
        $row['scope'] = 'user:88';
        $this->db->idem['user:88|' . $key] = $row;
        self::assertTrue($store->complete('guest:xyz', $key,
            $claim['owner'], ['order_id' => 6], 6, '9999'));
        self::assertSame('completed',
            $this->db->idem['user:88|' . $key]['status']);
    }

    // ---- #14 publish boundary ----
    public function testDiscardDraftNeverDeletesPublished(): void
    {
        $published = new Phase6Fix2Order(20, 'jaam-awaiting');
        $GLOBALS['jaam_r3a_orders'][20] = $published;
        $discard = new ReflectionMethod(OrderCreator::class, 'discardDraft');
        $discard->setAccessible(true);
        self::assertFalse($discard->invoke(
            null, $this->db, $published, false, null));
        self::assertFalse($published->deleted);
        $draft = new Phase6Fix2Order(21, 'checkout-draft');
        $GLOBALS['jaam_r3a_orders'][21] = $draft;
        self::assertTrue($discard->invoke(
            null, $this->db, $draft, false, null));
        self::assertTrue($draft->deleted);
    }

    // ---- #15 REST batch gate + bulk action2 ----
    public function testBatchGateAllVersions(): void
    {
        $GLOBALS['jaam_c_test_caps'] = $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_panel_test_caps'] = [];
        $mk = static fn (string $route, array $params) => new class($route, $params) {
            public function __construct(
                private string $route, private array $params) {}
            public function get_route(): string { return $this->route; }
            public function get_method(): string { return 'POST'; }
            public function get_param($k) { return $this->params[$k] ?? null; }
        };
        foreach (['v1', 'v2', 'v3'] as $v) {
            $err = OrderGates::restPreDispatch(null, null,
                $mk("/wc/{$v}/orders/batch",
                    ['create' => [['status' => 'refunded']]]));
            self::assertNotNull($err, $v);
            self::assertSame('jaam_order_gate', $err->code ?? $err->get_error_code());
        }
        // Batch update to refunded without capability: rejected.
        $order = new Phase6Fix2Order(30, 'processing');
        $GLOBALS['jaam_r3a_orders'][30] = $order;
        $err = OrderGates::restPreDispatch(null, null,
            $mk('/wc/v3/orders/batch',
                ['update' => [['id' => 30, 'status' => 'refunded']]]));
        self::assertNotNull($err);
        self::assertSame('processing', $order->status);
        // Innocent batch passes untouched.
        self::assertNull(OrderGates::restPreDispatch(null, null,
            $mk('/wc/v3/orders/batch',
                ['create' => [['status' => 'pending']],
                 'update' => [['id' => 30, 'status' => 'completed']]])));
    }

    public function testBulkAction2PreCheckAndFeedback(): void
    {
        $GLOBALS['jaam_c_test_caps'] = $GLOBALS['jaam_a_caps']
            = $GLOBALS['jaam_panel_test_caps'] = ['edit_shop_orders'];
        $ok = new Phase6Fix2Order(31, 'jaam-awaiting');
        $fail = new Phase6Fix2Order(32, 'jaam-awaiting');
        $fail->updateStatusResult = false;
        $GLOBALS['jaam_r3a_orders'] = [31 => $ok, 32 => $fail];
        $_REQUEST = [
            'action' => '-1', 'action2' => 'mark_processing',
            'id' => [31, 32], '_wpnonce' => 'nonce-bulk-orders',
        ];
        try {
            OrderGates::bulkPreCheck();
            self::fail('redirect expected');
        } catch (RuntimeException $e) {
            // done counts only the persisted transition (#18).
            self::assertStringContainsString('jaam_bulk_done=1', $e->getMessage());
            self::assertStringContainsString('jaam_bulk_blocked=1', $e->getMessage());
        }
        self::assertSame('processing', $ok->status);
        // Invalid status: blocked, never done.
        $_REQUEST['action2'] = 'mark_nonsense';
        $_REQUEST['id'] = [31];
        try {
            OrderGates::bulkPreCheck();
            self::fail('redirect expected');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('jaam_bulk_done=0', $e->getMessage());
            self::assertStringContainsString('jaam_bulk_blocked=1', $e->getMessage());
        }
    }

    // ---- #16 multi-recipient retry (behavioural) ----
    private function attemptSend(object $order, array $recipients): void
    {
        $m = new ReflectionMethod(MerchantNotifications::class, 'attemptSend');
        $m->setAccessible(true);
        $m->invoke(null, $this->db, $order, 'awaiting_published',
            'seller_email', [
                'subject' => 's', 'body' => 'b',
                'recipients' => $recipients,
            ]);
    }

    public function testRetryOnlyFailedRecipient(): void
    {
        $order = new Phase6Fix2Order(40, 'jaam-awaiting', '09123456789');
        MerchantNotifications::insertClaim(
            $this->db, 40, 'awaiting_published', 'seller_email', false);
        $GLOBALS['jaam_fix1_mail_fail'] = ['b@example.test'];
        $this->attemptSend($order, ['a@example.test', 'b@example.test']);
        $main = $this->db->claims['40|awaiting_published|seller_email'];
        self::assertSame('sending', $main['status']); // not false-sent
        self::assertSame(['a@example.test', 'b@example.test'],
            array_column($GLOBALS['jaam_fix1_mail'], 0));
        // Retry: b now succeeds; a must NOT get a second copy.
        $GLOBALS['jaam_fix1_mail'] = [];
        $GLOBALS['jaam_fix1_mail_fail'] = [];
        $this->attemptSend($order, ['a@example.test', 'b@example.test']);
        self::assertSame(['b@example.test'],
            array_column($GLOBALS['jaam_fix1_mail'], 0));
        self::assertSame('sent',
            $this->db->claims['40|awaiting_published|seller_email']['status']);
    }

    public function testAllFailedNeverFalseSentAndEmptyRecipients(): void
    {
        $order = new Phase6Fix2Order(41, 'jaam-awaiting', '09123456789');
        MerchantNotifications::insertClaim(
            $this->db, 41, 'awaiting_published', 'seller_email', false);
        $GLOBALS['jaam_fix1_mail_fail'] = ['a@example.test', 'b@example.test'];
        $this->attemptSend($order, ['a@example.test', 'b@example.test']);
        self::assertSame('sending',
            $this->db->claims['41|awaiting_published|seller_email']['status']);
        // Empty recipients on retry: failure, not vacuous sent.
        $order2 = new Phase6Fix2Order(42, 'jaam-awaiting', '09123456789');
        MerchantNotifications::insertClaim(
            $this->db, 42, 'awaiting_published', 'seller_email', false);
        $this->attemptSend($order2, []);
        self::assertNotSame('sent',
            $this->db->claims['42|awaiting_published|seller_email']['status']);
    }

    // ---- #17 collaterals defaults removed ----
    public function testCollateralsDefaultsRemoved(): void
    {
        require_once dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Setup/WooCompat.php';
        $GLOBALS['jaam_a_removed'] = [];
        \JaamStore\Setup\WooCompat::remove_default_collaterals();
        self::assertContains(
            ['woocommerce_cart_collaterals', 'woocommerce_cart_totals', 10],
            $GLOBALS['jaam_a_removed']);
        self::assertContains(
            ['woocommerce_cart_collaterals', 'woocommerce_cross_sell_display', 10],
            $GLOBALS['jaam_a_removed']);
    }

    // ---- #18 shipping package semantics ----
    public function testShippingPackageWooSemantics(): void
    {
        $product = new class {
            public function needs_shipping(): bool { return true; }
        };
        $virtual = new class {
            public function needs_shipping(): bool { return false; }
        };
        $captured = null;
        $session = new class {
            public array $data = ['chosen_shipping_methods' => ['flat:1'],
                'shipping_for_package_0' => ['keep']];
            public function get($k) { return $this->data[$k] ?? null; }
            public function set($k, $v): void { $this->data[$k] = $v; }
        };
        $cart = new class($product, $virtual) {
            public function __construct(private $p, private $v) {}
            public function is_empty(): bool { return false; }
            public function get_cart(): array
            {
                return [
                    'a' => ['data' => $this->p, 'line_total' => 800.0],
                    'b' => ['data' => $this->v, 'line_total' => 200.0],
                ];
            }
            public function get_applied_coupons(): array { return []; }
            public function get_displayed_subtotal(): float { return 1100.0; }
            public function get_subtotal(): float { return 1000.0; }
        };
        $shipping = new class($captured, $session) {
            public function __construct(private &$cap, private $session) {}
            public function calculate_shipping(array $packages): array
            {
                $this->cap = $packages[0];
                // Woo writes these session keys during calc.
                $this->session->set('chosen_shipping_methods', ['x']);
                $this->session->set('shipping_for_package_0', ['y']);
                return [['rates' => []]];
            }
        };
        $GLOBALS['jaam_fix1_wc'] = new class($cart, $shipping, $session) {
            public $cart; public $session; public $customer;
            public $shipping;
            public function __construct($cart, $shipping, $session)
            {
                $this->cart = $cart; $this->shipping = $shipping;
                $this->session = $session; $this->customer = new stdClass();
            }
            public function shipping() { return $this->shipping; }
        };
        ShippingQuote::quote('THR', 'Tehran', '1234567890');
        self::assertSame(800.0, $captured['contents_cost']);
        self::assertSame(1100.0, $captured['cart_subtotal']);
        self::assertArrayHasKey('address_1', $captured['destination']);
        self::assertSame(['flat:1'], $session->data['chosen_shipping_methods']);
        self::assertSame(['keep'], $session->data['shipping_for_package_0']);
        unset($GLOBALS['jaam_fix1_wc']);
    }

    // ---- #18 headers_sent after commit: no fake 503 ----
    public function testEmitCookiesHeadersSentKeepsResponse(): void
    {
        $request = new class {
            public function get_route(): string { return '/jaamstore/v1/orders'; }
        };
        \JaamStoreCore\Session\SessionLifecycle::queueCookie('tok', time() + 60);
        $out = RestBootstrap::emitCookies(
            false, null, $request, null, true);
        self::assertFalse($out); // served value stands, no 503 echo
    }

    // ---- #20 behavioural: item 8 session-create cap ----
    public function testInvalidOrderMintsNoSession(): void
    {
        unset($GLOBALS['jaam_fix1_wc']);
        $request = new class {
            public function get_json_params(): array { return ['name' => '']; }
            public function get_header($k): string { return ''; }
        };
        $queriesBefore = count($this->db->idem);
        $resp = OrderRoutes::handleCreateOrder($request);
        $data = is_object($resp) && method_exists($resp, 'get_data')
            ? $resp->get_data() : $resp;
        self::assertSame('validation_failed', $data['error']['code']);
        self::assertSame($queriesBefore, count($this->db->idem));
        self::assertSame([], $this->db->claims);
    }

    // ---- #20 behavioural: item 18 mode2 code + note ----
    public function testMode2FullCodeShownOnceThenLast4(): void
    {
        $session = new class {
            public array $data = [];
            public function get($k) { return $this->data[$k] ?? null; }
            public function set($k, $v): void { $this->data[$k] = $v; }
        };
        $session->data['jaam_full_code_50'] = 'JM-ABCDEF1234';
        $GLOBALS['jaam_fix1_wc'] = new class($session) {
            public $session;
            public function __construct($s) { $this->session = $s; }
        };
        $order = new Phase6Fix2Order(50, 'pending', '09123456789');
        $first = PaymentReturnHandler::receivedText('thanks', $order);
        self::assertStringContainsString('JM-ABCDEF1234', $first);
        // Session copy consumed: second read cannot show it
        // again (tracking row absent in fake -> no last4 text
        // with the full code either).
        $second = PaymentReturnHandler::receivedText('thanks', $order);
        self::assertStringNotContainsString('JM-ABCDEF1234', $second);
        unset($GLOBALS['jaam_fix1_wc']);
    }

    public function testNoteEnabledGateAndStoreModeGuard(): void
    {
        $body = [
            'name' => 'Probe User', 'mobile' => '09123456789',
            'province' => 'THR', 'city' => 'Tehran',
            'address' => 'Street 1', 'note' => 'hello note',
            'terms_accepted' => true,
        ];
        $off = OrderInput::validate($body, ['THR' => 'Tehran'],
            ['note_enabled' => false]);
        self::assertSame('', $off['data']['note']);
        $on = OrderInput::validate($body, ['THR' => 'Tehran'],
            ['note_enabled' => true]);
        self::assertSame('hello note', $on['data']['note']);
        // Inquiry mode (no OptionsStore loaded): Store checkout
        // guard throws instead of silently allowing mode 2.
        $this->expectException(RuntimeException::class);
        CheckoutContract::guardStoreCheckout();
    }
}
