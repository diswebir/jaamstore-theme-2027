<?php
declare(strict_types=1);

/**
 * Phase 6 fix round 1, server items 8-19 (audit-round-1
 * synthesis): targeted behavioural tests per defect. Live-WP
 * concurrency/HPOS/email/quote-zone proof is the integrator's
 * serial probe, not claimed here.
 */

use JaamStoreCore\Api\CartDto;
use JaamStoreCore\Session\IdempotencyStore;
use JaamStoreCore\Api\OrderTraceEndpoint;
use JaamStoreCore\Api\RestGuard;
use JaamStoreCore\Catalog\RateLimitInMemoryStore;
use JaamStoreCore\Notifications\MerchantNotifications;
use JaamStoreCore\Orders\CouponUsageGuard;
use JaamStoreCore\Orders\OrderGates;
use JaamStoreCore\Orders\OrderStatusRegistrar;
use JaamStoreCore\Orders\ShippingQuote;
use JaamStoreCore\Security\AuthRateLimit;
use JaamStoreCore\Security\BucketLimiter;
use JaamStoreCore\Session\SessionLifecycle;
use JaamStoreCore\Session\SessionStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}
$core = dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/src/';
foreach ([
    'Options/Grapheme', 'Catalog/RateLimitStore',
    'Catalog/RateLimitInMemoryStore', 'Catalog/RateLimit',
    'Catalog/RateLimitSqlStore', 'Catalog/InquiryWall',
    'Support/ErrorMessages', 'Session/SessionStore',
    'Session/SessionLifecycle', 'Api/RestGuard',
    'Session/IdempotencyStore', 'Api/WooSessionInitializer',
    'Api/CartDto', 'Api/StateEndpoint', 'Api/OrderTraceEndpoint',
    'Security/BucketLimiter', 'Security/OrderAntiAbuse',
    'Security/AuthRateLimit', 'Roles/AuditLog',
    'Pricing/CouponCapGuard', 'Orders/OrderInput',
    'Orders/TrackingCode', 'Orders/OrderStatusRegistrar',
    'Orders/StockReservation', 'Orders/ReservationExpiry',
    'Orders/CouponUsageGuard', 'Orders/OrderDto',
    'Orders/ShippingQuote', 'Orders/CheckoutContract',
    'Orders/PaymentReturnHandler', 'Orders/PublishRecoverySweep',
    'Orders/OrderGates', 'Orders/OrderAdminColumns',
    'Notifications/OrderNotificationSettings',
    'Notifications/OrderNotificationMailer',
    'Notifications/JaamEmailBase', 'Notifications/JaamSellerEmail',
    'Notifications/JaamCustomerEmail',
    'Notifications/MerchantNotifications',
    'Catalog/SpecCanonicalizer', 'Catalog/DtoMetaDecoder',
    'Catalog/DtoBrand', 'Catalog/DtoPrice', 'Catalog/DtoBadge',
    'Catalog/DtoImage', 'Catalog/DtoProductCard',
    'Catalog/DtoProductAdapter', 'Catalog/ComparisonBoard',
] as $file) {
    require_once $core . $file . '.php';
}

// ---- guarded global stubs (same registries as sibling files) ----
if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
}
if (!function_exists('wc_get_orders')) {
    function wc_get_orders(array $args = []): array
    {
        $handler = $GLOBALS['jaam_fix1_orders_handler'] ?? null;
        return is_callable($handler) ? $handler($args) : [];
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return $value;
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value): string
    {
        return trim((string) $value);
    }
}
if (!function_exists('sanitize_user')) {
    function sanitize_user(string $user, bool $strict = false): string
    {
        return preg_replace('/[^a-zA-Z0-9._-]/', '', $user) ?? '';
    }
}
if (!function_exists('email_exists')) {
    function email_exists(string $email)
    {
        return $GLOBALS['jaam_fix1_emails'][$email] ?? false;
    }
}
if (!function_exists('username_exists')) {
    function username_exists(string $user)
    {
        return $GLOBALS['jaam_fix1_usernames'][$user] ?? false;
    }
}
if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $body): bool
    {
        $GLOBALS['jaam_fix1_mail'][] = [$to, $subject, $body];
        $fail = $GLOBALS['jaam_fix1_mail_fail'] ?? [];
        return !in_array($to, (array) $fail, true);
    }
}
if (!function_exists('wp_insert_user')) {
    function wp_insert_user(array $data)
    {
        $GLOBALS['jaam_fix1_inserted'][] = $data;
        $GLOBALS['jaam_fix1_emails'][$data['user_email']] = 99;
        return 99;
    }
}
if (!function_exists('wp_new_user_notification')) {
    function wp_new_user_notification($id, $deprecated = null, $notify = ''): void
    {
        $GLOBALS['jaam_fix1_new_user_mail'][] = $id;
    }
}
if (!function_exists('get_role')) {
    function get_role(string $role)
    {
        return (object) ['name' => $role];
    }
}
if (!function_exists('wp_login_url')) {
    function wp_login_url(): string
    {
        return 'https://www.jaamstore.ir/my-account/';
    }
}
if (!function_exists('wp_generate_password')) {
    function wp_generate_password(int $len = 12, bool $special = true, bool $extra = false): string
    {
        return str_repeat('x', $len);
    }
}
if (!function_exists('WC')) {
    function WC()
    {
        return $GLOBALS['jaam_fix1_wc'] ?? null;
    }
}

/** In-memory wpdb for sessions/idempotency/claims/rate tables. */
final class Phase6Fix1FakeWpdb
{
    public string $prefix = 'wp_';
    public array $sessions = [];
    public array $idem = [];
    public array $claims = [];
    public array $rates = [];
    public array $queries = [];
    public bool $failTransfer = false;
    private ?array $snapshot = null;
    private int $lastInsertId = 0;

    public function prepare(string $sql, ...$args): array
    {
        return [$sql, $args];
    }

    public function get_row(array $prepared, $output = null): ?array
    {
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'jaam_sessions')) {
            foreach ($this->sessions as $row) {
                $match = str_contains($sql, 'user_id =')
                    ? $row['user_id'] === $args[0]
                    : $row['session_hash'] === $args[0];
                if ($match) {
                    return $row;
                }
            }
            return null;
        }
        if (str_contains($sql, 'jaam_notification_claims')) {
            return $this->claims[$args[0] . '|' . $args[1] . '|' . $args[2]]
                ?? null;
        }
        return $this->idem[$args[0] . '|' . $args[1]] ?? null;
    }

    public function get_var(array|string $prepared): mixed
    {
        if (is_string($prepared)) {
            return $this->lastInsertId;
        }
        [$sql, $args] = $prepared;
        if (str_contains($sql, 'jaam_rate_limits')) {
            return $this->rates[$args[0] . '|' . $args[1]] ?? null;
        }
        if (str_contains($sql, 'jaam_notification_claims')) {
            $row = $this->claims[$args[0] . '|' . $args[1] . '|' . $args[2]]
                ?? null;
            return null === $row ? null : $row['attempts'];
        }
        if (str_contains($sql, 'GET_LOCK')) {
            return 1;
        }
        return null;
    }

    public function get_results(array $prepared, $output = null): array
    {
        [$sql] = $prepared;
        if (str_contains($sql, 'jaam_idempotency')) {
            $out = [];
            foreach ($this->idem as $row) {
                if ('in_progress' === $row['status']
                    && null !== $row['order_id']) {
                    $out[] = [
                        'scope' => $row['scope'],
                        'idempotency_key' => $row['key'],
                        'order_id' => $row['order_id'],
                        'owner_token' => $row['owner_token'],
                        'lease_expires_at' => gmdate(
                            'Y-m-d H:i:s', $row['lease_ts']),
                    ];
                }
            }
            return $out;
        }
        return [];
    }

    public function query(array|string $prepared): int|false
    {
        if (is_string($prepared)) {
            $this->queries[] = $prepared;
            if ('START TRANSACTION' === $prepared) {
                $this->snapshot = [$this->sessions, $this->idem];
            } elseif ('ROLLBACK' === $prepared && null !== $this->snapshot) {
                [$this->sessions, $this->idem] = $this->snapshot;
                $this->snapshot = null;
            } elseif ('COMMIT' === $prepared) {
                $this->snapshot = null;
            }
            return 0;
        }
        [$sql, $args] = $prepared;
        $this->queries[] = $sql;
        if (str_contains($sql, 'jaam_rate_limits')
            && str_contains($sql, 'INSERT')) {
            $k = $args[0] . '|' . $args[1];
            $this->rates[$k] = ($this->rates[$k] ?? 0) + 1;
            $this->lastInsertId = $this->rates[$k];
            return 1;
        }
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_sessions')) {
            $isAccount = str_contains($sql, 'VALUES (%s, %d');
            if ($isAccount) {
                foreach ($this->sessions as $row) {
                    if ($row['user_id'] === $args[1]) {
                        return 0;
                    }
                }
            }
            if (isset($this->sessions[$args[0]])) {
                return 0;
            }
            $this->sessions[$args[0]] = [
                'session_hash' => $args[0],
                'user_id' => $isAccount ? $args[1] : null,
                'wishlist_ids' => '[]', 'compare_ids' => '[]',
                'version' => 0,
                'expires_ts' => strtotime($isAccount ? $args[4] : $args[3]),
            ];
            return 1;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_sessions')
            && str_contains($sql, 'WHERE user_id =')) {
            foreach ($this->sessions as $hash => $row) {
                if ($row['user_id'] === $args[2]
                    && $row['expires_ts'] <= strtotime($args[3])) {
                    $this->sessions[$hash]['version']++;
                    $this->sessions[$hash]['expires_ts'] = strtotime($args[1]);
                    return 1;
                }
            }
            return 0;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_sessions')) {
            $hash = $args[4];
            if (!isset($this->sessions[$hash])
                || $this->sessions[$hash]['version'] !== $args[5]) {
                return 0;
            }
            $this->sessions[$hash]['wishlist_ids'] = $args[0];
            $this->sessions[$hash]['compare_ids'] = $args[1];
            $this->sessions[$hash]['version']++;
            $this->sessions[$hash]['expires_ts'] = strtotime($args[3]);
            return 1;
        }
        if (str_contains($sql, 'DELETE FROM wp_jaam_sessions')) {
            unset($this->sessions[$args[0]]);
            return 1;
        }
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_idempotency')
            && str_contains($sql, 'SELECT')) {
            if ($this->failTransfer) {
                return false;
            }
            foreach ($this->idem as $row) {
                if ($row['scope'] === $args[1]
                    && !isset($this->idem[$args[0] . '|' . $row['key']])) {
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
        if (str_contains($sql, 'UPDATE wp_jaam_idempotency')
            && str_contains($sql, "status = 'completed'")) {
            // complete by owner+key (fix2 #13): 5 args;
            // sweep completeRecord: [response,last4,scope,key]
            foreach ($this->idem as $k => $row) {
                $match = 5 === count($args)
                    ? ($row['key'] === $args[3]
                        && $row['owner_token'] === $args[4])
                    : ($row['scope'] === $args[2]
                        && $row['key'] === $args[3]);
                if ($match) {
                    $this->idem[$k]['status'] = 'completed';
                    return 1;
                }
            }
            return 0;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_idempotency')) {
            $k = $args[2] . '|' . $args[3];
            if (!isset($this->idem[$k])
                || $this->idem[$k]['owner_token'] !== $args[4]) {
                return 0;
            }
            $this->idem[$k]['owner_token'] = $args[0];
            $this->idem[$k]['lease_ts'] = strtotime($args[1]);
            return 1;
        }
        if (str_contains($sql, 'DELETE FROM wp_jaam_idempotency')) {
            if (str_contains($sql, 'order_id = %d')) {
                // claim orphan-delete: [scope,key,order,owner]
                // releaseDeletedOrder (fix2 #13): [key,owner,order]
                if (4 === count($args)) {
                    $k = $args[0] . '|' . $args[1];
                    $orderId = $args[2];
                    $owner = $args[3];
                    if (isset($this->idem[$k])
                        && $this->idem[$k]['order_id'] === $orderId
                        && $this->idem[$k]['owner_token'] === $owner) {
                        unset($this->idem[$k]);
                        return 1;
                    }
                    return 0;
                }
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
                // release by owner+key (fix2 #13): [key, owner]
                foreach ($this->idem as $k => $row) {
                    if ($row['key'] === $args[0]
                        && $row['owner_token'] === $args[1]) {
                        unset($this->idem[$k]);
                        return 1;
                    }
                }
                return 0;
            }
            foreach (array_keys($this->idem) as $k) {
                if ($this->idem[$k]['scope'] === $args[0]) {
                    unset($this->idem[$k]);
                }
            }
            return 1;
        }
        if (str_contains($sql, 'INSERT IGNORE INTO wp_jaam_notification_claims')) {
            $k = $args[0] . '|' . $args[1] . '|' . $args[2];
            if (isset($this->claims[$k])) {
                return 0;
            }
            $this->claims[$k] = [
                'order_id' => $args[0], 'event' => $args[1],
                'channel' => $args[2], 'status' => 'sending',
                'attempts' => 0, 'lease_ts' => null,
            ];
            return 1;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_notification_claims')) {
            // status is in SQL text; locate row by trailing args
            foreach ($this->claims as $k => $row) {
                $tail = array_slice($args, -3);
                if ($row['order_id'] === $tail[0]
                    && $row['event'] === $tail[1]
                    && $row['channel'] === $tail[2]) {
                    if (str_contains($sql, "status = 'sent'")) {
                        if ('sent' === $row['status']) {
                            return 0;
                        }
                        $this->claims[$k]['status'] = 'sent';
                    } elseif (str_contains($sql, "status = 'failed'")) {
                        $this->claims[$k]['status'] = 'failed';
                    } elseif (str_contains($sql, "status = 'sending'")) {
                        if ('sent' === $row['status']) {
                            return 0;
                        }
                        $this->claims[$k]['status'] = 'sending';
                    }
                    if (str_contains($sql, 'attempts = %d')) {
                        $this->claims[$k]['attempts'] = $args[0];
                    }
                    return 1;
                }
            }
            return 0;
        }
        return 0;
    }
}

final class Phase6Fix1FakeError
{
    public array $codes = [];
    public function add(string $code, string $message): void
    {
        $this->codes[$code] = $message;
    }
    public function remove(string $code): void
    {
        unset($this->codes[$code]);
    }
    public function get_error_codes(): array
    {
        return array_keys($this->codes);
    }
}

final class Phase6Fix1ServerTest extends TestCase
{
    private Phase6Fix1FakeWpdb $db;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->db = new Phase6Fix1FakeWpdb();
        $GLOBALS['wpdb'] = $this->db;
        $GLOBALS['jaam_r3a_orders'] = [];
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_fix1_mail'] = [];
        $GLOBALS['jaam_fix1_mail_fail'] = [];
        $GLOBALS['jaam_fix1_emails'] = [];
        $GLOBALS['jaam_fix1_usernames'] = [];
        $GLOBALS['jaam_fix1_inserted'] = [];
        $GLOBALS['jaam_fix1_new_user_mail'] = [];
        $GLOBALS['jaam_b_user_id'] = 0;
        unset($GLOBALS['jaam_fix1_orders_handler'], $_COOKIE['jaam_session']);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        AuthRateLimit::setLimiterForTests(
            new BucketLimiter(new RateLimitInMemoryStore()));
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $_COOKIE['jaam_session']);
        AuthRateLimit::setLimiterForTests(null);
    }

    // #13 expired account row revives instead of lockout
    public function testExpiredAccountRowRevives(): void
    {
        $store = new SessionStore($this->db, fn (): int => $this->now);
        $row = $store->ensureAccountRow(42);
        self::assertNotNull($row);
        $hash = $row['session_hash'];
        $this->db->sessions[$hash]['expires_ts'] = $this->now - 10;
        $this->db->sessions[$hash]['wishlist_ids'] = '[5]';
        self::assertNull($store->findByUser(42));
        $revived = $store->ensureAccountRow(42);
        self::assertNotNull($revived);
        self::assertSame($hash, $revived['session_hash']);
        self::assertSame([5], $revived['wishlist']);
        self::assertGreaterThan($this->now, $revived['expires_at']);
    }

    // #18 logout deletes guest row; login transfer failure rolls back
    public function testLogoutInvalidatesGuestRow(): void
    {
        $store = new SessionStore($this->db);
        $token = SessionStore::mintToken();
        $store->createGuest($token);
        $_COOKIE['jaam_session'] = $token;
        (new SessionLifecycle($store))->onLogout();
        self::assertNull($store->findByToken($token));
        SessionLifecycle::drainCookies();
    }

    public function testLoginTransferFailureKeepsGuestAndRollsBack(): void
    {
        $store = new SessionStore($this->db);
        $token = SessionStore::mintToken();
        $guest = $store->createGuest($token);
        $store->mutate($guest['session_hash'],
            static fn (array $w, array $c): array => [[7], $c]);
        $account = $store->ensureAccountRow(9);
        $_COOKIE['jaam_session'] = $token;
        $this->db->failTransfer = true;
        $lifecycle = new SessionLifecycle(
            $store, new IdempotencyStore($this->db));
        $lifecycle->onLogin(9);
        self::assertNotNull($store->findByToken($token));
        self::assertSame([], $store->findByUser(9)['wishlist']);
        // Success path merges + deletes.
        $this->db->failTransfer = false;
        $lifecycle->onLogin(9);
        self::assertNull($store->findByToken($token));
        self::assertSame([7], $store->findByUser(9)['wishlist']);
        SessionLifecycle::drainCookies();
    }

    // #10 idempotency stuck on deleted order frees the key
    public function testIdempotencyDeletedOrderFreesKey(): void
    {
        $now = $this->now;
        $idem = new IdempotencyStore($this->db, function () use (&$now): int {
            return $now;
        });
        $key = '123e4567-e89b-42d3-a456-426614174000';
        $hash = IdempotencyStore::bodyHash(['a' => 1]);
        $claim = $idem->claim('guest:x', 'orders', $key, $hash);
        self::assertSame('claimed', $claim['outcome']);
        $this->db->idem['guest:x|' . $key]['order_id'] = 555;
        // Live lease: still in progress.
        self::assertSame('in_progress',
            $idem->claim('guest:x', 'orders', $key, $hash)['outcome']);
        // Lease expired + order deleted: fresh claim, not 409.
        $now += IdempotencyStore::LEASE_SECONDS + 1;
        $retry = $idem->claim('guest:x', 'orders', $key, $hash);
        self::assertSame('claimed', $retry['outcome']);
        // releaseDeletedOrder only for own lease + that order.
        $this->db->idem['guest:x|' . $key]['order_id'] = 556;
        self::assertFalse($idem->releaseDeletedOrder(
            'guest:x', $key, 'wrong-owner', 556));
        self::assertTrue($idem->releaseDeletedOrder(
            'guest:x', $key, $retry['owner'], 556));
        self::assertSame([], $this->db->idem);
        // Integration live probe: failure BEFORE the link must
        // fall back to plain release, not strand the claim.
        $creator = (string) file_get_contents(
            __DIR__ . '/../../wp-content/plugins/jaamstore-core'
            . '/src/Orders/OrderCreator.php');
        self::assertStringContainsString(
            'if (!$idem->releaseDeletedOrder(', $creator);
        self::assertStringContainsString('$idem->release(', $creator);
        // Coupon discount must land on order lines or
        // calculate_totals reads discount_total=0 (live probe).
        self::assertStringContainsString(
            "\$args['total'] = (string) \$item['line_total'];", $creator);
    }

    // #9 login attempts reserved atomically before password check
    public function testLoginBurstReservedAtomically(): void
    {
        for ($i = 0; $i < AuthRateLimit::LOGIN_LIMIT; $i++) {
            self::assertNull(AuthRateLimit::authenticate(
                null, 'seller', 'guess-' . $i), 'attempt ' . $i);
        }
        $blocked = AuthRateLimit::authenticate(null, 'seller', 'guess-6');
        self::assertIsObject($blocked);
        self::assertSame(AuthRateLimit::UNIFORM_LOGIN_ERROR,
            $blocked->message ?? $blocked->get_error_message());
    }

    // #9/#18 trace: atomic attempts, code bucket is per-IP
    public function testTraceAtomicAndPerIpCodeBucket(): void
    {
        $code = 'JMAAAAAAAAAAAAAAAAAAAAAAAAAA';
        for ($i = 0; $i < OrderTraceEndpoint::RATE_LIMIT; $i++) {
            $r = OrderTraceEndpoint::handle(
                ['code' => $code, 'mobile' => '09123456789'],
                '203.0.113.1');
            self::assertSame(404, $r['status']);
        }
        $blocked = OrderTraceEndpoint::handle(
            ['code' => $code, 'mobile' => '09123456789'], '203.0.113.1');
        self::assertSame(429, $blocked['status']);
        // Owner from another IP is not locked by the burner.
        $owner = OrderTraceEndpoint::handle(
            ['code' => $code, 'mobile' => '09123456789'], '203.0.113.2');
        self::assertSame(404, $owner['status']);
        // Gate is origin+nonce now, never unconditional true.
        self::assertFalse(OrderTraceEndpoint::canTrace(null));
    }

    // #11 registration uniform fresh vs existing
    public function testRegistrationUniform(): void
    {
        $GLOBALS['jaam_fix1_emails'] = ['old@example.ir' => 5];
        $existing = AuthRateLimit::registrationErrors(
            new Phase6Fix1FakeError(), 'old', 'old@example.ir');
        $fresh = AuthRateLimit::registrationErrors(
            new Phase6Fix1FakeError(), 'new', 'new@example.ir');
        self::assertSame(
            ['jaam_register_uniform'], $existing->get_error_codes());
        self::assertSame(
            $existing->get_error_codes(), $fresh->get_error_codes());
        self::assertSame(
            $existing->codes['jaam_register_uniform'],
            $fresh->codes['jaam_register_uniform']);
        // Fresh account created server-side, username from email,
        // no auto-login (uniform error stops Woo/WP flow).
        self::assertCount(1, $GLOBALS['jaam_fix1_inserted']);
        self::assertSame('new',
            $GLOBALS['jaam_fix1_inserted'][0]['user_login']);
        // Owner notice mail only for existing.
        self::assertSame('old@example.ir',
            $GLOBALS['jaam_fix1_mail'][0][0]);
    }

    // #12 inquiry variation + masked cart totals
    public function testCartDtoMasksInquiryVariationAndTotals(): void
    {
        $parent = new class {
            public function get_type(): string { return 'variable'; }
            public function get_name(): string { return 'گوشی'; }
            public function get_image_id(): int { return 0; }
            public function get_catalog_visibility(): string { return 'visible'; }
            public function get_status(): string { return 'publish'; }
        };
        $variation = new class {
            public function get_type(): string { return 'variation'; }
            public function get_price(): string { return '777000'; }
            public function is_purchasable(): bool { return true; }
            public function is_in_stock(): bool { return true; }
            public function get_catalog_visibility(): string { return 'visible'; }
            public function get_status(): string { return 'publish'; }
            public function get_parent_id(): int { return 10; }
        };
        $GLOBALS['jaam_d_products'] = [10 => $parent];
        $GLOBALS['jaam_test_post_meta'] = [
            11 => ['_jaam_price_mode' => 'inquiry'],
        ];
        $item = CartDto::item('k1', [
            'product_id' => 10, 'variation_id' => 11,
            'quantity' => 2, 'data' => $variation,
            'variation' => ['attribute_color' => 'مشکی'],
        ]);
        self::assertNull($item['unit_price_toman']);
        self::assertNull($item['line_total_toman']);
        self::assertFalse($item['purchasable']);

        $priced = new class {
            public function get_type(): string { return 'simple'; }
            public function get_name(): string { return 'قاب'; }
            public function get_price(): string { return '100000'; }
            public function is_purchasable(): bool { return true; }
            public function is_in_stock(): bool { return true; }
            public function get_catalog_visibility(): string { return 'visible'; }
            public function get_status(): string { return 'publish'; }
            public function get_image_id(): int { return 0; }
        };
        $cart = new class($variation, $priced) {
            public function __construct(
                private object $v, private object $p) {}
            public function calculate_totals(): void {}
            public function get_cart(): array
            {
                return [
                    'k1' => ['product_id' => 10, 'variation_id' => 11,
                        'quantity' => 2, 'data' => $this->v,
                        'variation' => []],
                    'k2' => ['product_id' => 20, 'variation_id' => 0,
                        'quantity' => 1, 'data' => $this->p,
                        'variation' => []],
                ];
            }
            public function get_applied_coupons(): array { return []; }
            public function get_cart_contents_count(): int { return 3; }
            public function get_subtotal(): float { return 1654000.0; }
            public function get_discount_total(): float { return 0.0; }
            public function get_total(string $c = ''): float { return 1654000.0; }
        };
        $GLOBALS['jaam_fix1_wc'] = (object) ['cart' => $cart];
        $dto = CartDto::fromWooCart();
        self::assertSame(100000, $dto['subtotal_toman']);
        self::assertSame(100000, $dto['total_toman']);
        unset($GLOBALS['jaam_fix1_wc']);
    }

    // #14 mobile forms + paginated capped guest count
    public function testCouponGuestCountFormsAndCap(): void
    {
        $forms = CouponUsageGuard::mobileForms('09123456789');
        foreach (['09123456789', '+989123456789', '0912 345 6789',
                  '0912-345-6789', '+98 912 345 6789',
                  '۰۹۱۲۳۴۵۶۷۸۹'] as $form) {
            self::assertContains($form, $forms);
        }
        $order = new class {
            public function get_id(): int { return 77; }
            public function get_billing_phone(): string
            {
                return '0912 345 6789';
            }
            public function get_billing_email(): string { return ''; }
            public function get_items(string $t = ''): array
            {
                return [new class {
                    public function get_code(): string { return 'OFF'; }
                }];
            }
        };
        $seenLimits = [];
        $GLOBALS['jaam_fix1_orders_handler'] =
            static function (array $args) use ($order, &$seenLimits): array {
                $seenLimits[] = $args['limit'] ?? null;
                return '0912 345 6789' === ($args['billing_phone'] ?? '')
                    ? [$order] : [];
            };
        $count = CouponUsageGuard::countGuestUsage(
            $this->db, 'off', 'mobile:09123456789', true, 1);
        self::assertSame(1, $count);
        self::assertNotContains(-1, $seenLimits);
    }

    // #15 gate decision + analytics exclusion + fresh order path
    public function testStatusGateAndAnalytics(): void
    {
        self::assertFalse(OrderGates::decision(
            'processing', 'pending', true, false)['ok']);
        self::assertFalse(OrderGates::decision(
            'processing', 'refunded', true, false)['ok']);
        self::assertTrue(OrderGates::decision(
            'jaam-awaiting', 'on-hold', true, false)['ok']);
        $excluded = OrderStatusRegistrar::analyticsExcludedStatuses(
            ['checkout-draft']);
        self::assertContains('jaam-awaiting', $excluded);
        self::assertContains('wc-jaam-awaiting', $excluded);
        // REST gate covers wc/v1-v4, standalone v4 refunds
        // and refunded creation (fix3 #9).
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Orders/OrderGates.php');
        self::assertStringContainsString('/wc/v[1234]/orders', $src);
        self::assertStringContainsString('/wc/v4/refunds', $src);
        self::assertStringContainsString('new \\WC_Order($orderId)', $src);
        self::assertStringContainsString('bulkPreCheck', $src);
    }

    // #16 shipping contents cost = shippable line_total sum
    public function testShippingContentsCost(): void
    {
        self::assertSame(150000.0, ShippingQuote::contentsCost([
            'a' => ['line_total' => 100000],
            'b' => ['line_total' => 50000],
        ]));
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/woocommerce/cart/cart.php');
        foreach (['woocommerce_before_cart_table',
                  'woocommerce_before_cart_contents',
                  'woocommerce_after_cart_item_name',
                  'woocommerce_cart_contents',
                  'woocommerce_cart_coupon',
                  'woocommerce_cart_actions',
                  'woocommerce_after_cart_contents',
                  'woocommerce_after_cart_table',
                  'woocommerce_before_cart_collaterals',
                  'woocommerce_cart_collaterals'] as $hook) {
            self::assertStringContainsString($hook, $src, $hook);
        }
    }

    // #17 escalation due only after 4 working hours, holidays skip
    public function testEscalationWorkingHours(): void
    {
        $tz = new DateTimeZone('Asia/Tehran');
        // Saturday 09:00 Tehran.
        $sat = (new DateTimeImmutable('2026-12-19 09:00', $tz))
            ->getTimestamp();
        self::assertFalse(MerchantNotifications::escalationDue(
            $sat, $sat + 3 * 3600));
        self::assertTrue(MerchantNotifications::escalationDue(
            $sat, $sat + 4 * 3600 + 60));
        // Friday contributes zero working seconds.
        $fri = (new DateTimeImmutable('2026-12-18 09:00', $tz))
            ->getTimestamp();
        self::assertSame(0,
            MerchantNotifications::workingSecondsBetween(
                $fri, $fri + 8 * 3600));
        // Holiday option removes the day too.
        $GLOBALS['jaam_test_options']['jaamstore_holidays'] =
            ['2026-12-19'];
        self::assertSame(0,
            MerchantNotifications::workingSecondsBetween(
                $sat, $sat + 8 * 3600));
    }

    // #18 origin fail-closed on empty home/siteurl
    public function testAllowedOriginEmptyConfigFailsClosed(): void
    {
        self::assertNull(RestGuard::allowedOrigin([
            'env' => null, 'env_origin' => null,
            'home' => '', 'siteurl' => '',
        ]));
        self::assertSame('https://www.jaamstore.ir',
            RestGuard::allowedOrigin([
                'env' => null, 'env_origin' => null,
                'home' => 'https://www.jaamstore.ir',
                'siteurl' => 'https://www.jaamstore.ir',
            ]));
    }

    // #8/#18 source contracts: capped scope, no NAT scope,
    // quote never mints, mode enforced server-side
    public function testRestBootstrapContracts(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Api/OrderRoutes.php');
        self::assertStringContainsString('session_create_hour', $src);
        self::assertStringContainsString('existingScope', $src);
        self::assertStringNotContainsString(
            "hash('sha256', \$seed)", $src);
        self::assertStringContainsString(
            "CheckoutContract::mode()", $src);
        $creator = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/src/Orders/OrderCreator.php');
        // Publish boundary: discard only in pre-publication catch.
        self::assertStringContainsString(
            'Post-publication steps are idempotent', $creator);
        self::assertStringContainsString(
            'priceModeInquiry($pid)', $creator);
        self::assertStringContainsString(
            'noteEnabled()', $creator);
        self::assertStringNotContainsString("'limit' => 50", $creator);
    }

    // #18 picker same-category slug on compare header
    public function testCompareHeaderCategorySlug(): void
    {
        $board = new JaamStoreCore\Catalog\ComparisonBoard();
        $result = $board->build([[
            'id' => 1, 'title' => 'گوشی', 'slug' => 'phone',
            'type' => 'simple', 'price' => 1000,
            'categories' => [['id' => 3, 'slug' => 'mobile',
                              'name' => 'موبایل']],
        ]]);
        self::assertSame('mobile',
            $result['products'][0]['category_slug'] ?? null);
    }
}
