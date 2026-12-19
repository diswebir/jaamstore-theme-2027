<?php
declare(strict_types=1);

/**
 * Phase 6 builder A (JS-P6-T01..T10; plan 06/01): session
 * CAS/merge, origin matrix, idempotency claim/replay/lease,
 * legacy plan, variation attributes, nonce mapping.
 * Fake wpdb implements the two tables' semantics in memory.
 */

use PHPUnit\Framework\TestCase;
use JaamStoreCore\Api\CartEndpoint;
use JaamStoreCore\Session\IdempotencyStore;
use JaamStoreCore\Api\RestBootstrap;
use JaamStoreCore\Api\RestGuard;
use JaamStoreCore\Catalog\RateLimitStore;
use JaamStoreCore\Session\LegacyCartMigration;
use JaamStoreCore\Session\SessionStore;

require_once __DIR__ . '/wp-stubs.php';
if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}
foreach ([
    'Catalog/RateLimitStore', 'Catalog/RateLimit',
    'Catalog/RateLimitInMemoryStore', 'Catalog/InquiryWall',
    'Support/ErrorMessages', 'Session/SessionStore',
    'Session/SessionLifecycle', 'Session/LegacyCartMigration',
    'Api/RestGuard', 'Session/IdempotencyStore',
    'Api/WooSessionInitializer', 'Api/CartDto',
    'Api/StateEndpoint', 'Api/CartEndpoint', 'Api/RestBootstrap',
] as $file) {
    require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/'
        . $file . '.php';
}

final class Phase6AFakeWpdb
{
    public string $prefix = 'wp_';
    /** @var array<string,array<string,mixed>> hash => row */
    public array $sessions = [];
    /** @var array<string,array<string,mixed>> scope|key => row */
    public array $idem = [];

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
                    return $row + ['expires_ts' => $row['expires_ts']];
                }
            }
            return null;
        }
        return $this->idem[$args[0] . '|' . $args[1]] ?? null;
    }

    public function query(array|string $prepared): int|false
    {
        if (is_string($prepared)) {
            return 0; // cleanup deletes
        }
        [$sql, $args] = $prepared;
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
            // Expired account-row revive (phase6 fix1 #13).
            foreach ($this->sessions as $hash => $row) {
                if ($row['user_id'] === $args[2]
                    && $row['expires_ts'] <= strtotime($args[3])) {
                    $this->sessions[$hash]['version']++;
                    $this->sessions[$hash]['expires_ts'] =
                        strtotime($args[1]);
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
            $moved = 0;
            foreach ($this->idem as $k => $row) {
                if ($row['scope'] === $args[1]
                    && !isset($this->idem[$args[0] . '|' . $row['key']])) {
                    $row['scope'] = $args[0];
                    $this->idem[$args[0] . '|' . $row['key']] = $row;
                    $moved++;
                }
            }
            return $moved;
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
            // complete by owner+key (fix2 #13):
            // [response, order, last4, key, owner]
            $k = null;
            foreach ($this->idem as $key2 => $row2) {
                if ($row2['key'] === $args[3]
                    && $row2['owner_token'] === $args[4]) {
                    $k = $key2;
                }
            }
            if (null === $k) {
                return 0;
            }
            $this->idem[$k]['status'] = 'completed';
            $this->idem[$k]['response_redacted'] = $args[0];
            $this->idem[$k]['order_id'] = null === $args[1]
                ? null : (int) $args[1];
            return 1;
        }
        if (str_contains($sql, 'UPDATE wp_jaam_idempotency')) {
            $k = $args[2] . '|' . $args[3];
            if (!isset($this->idem[$k])
                || $this->idem[$k]['owner_token'] !== $args[4]
                || gmdate('Y-m-d H:i:s', $this->idem[$k]['lease_ts'])
                    !== $args[5]) {
                return 0;
            }
            $this->idem[$k]['owner_token'] = $args[0];
            $this->idem[$k]['lease_ts'] = strtotime($args[1]);
            return 1;
        }
        if (str_contains($sql, 'DELETE g FROM wp_jaam_idempotency')) {
            // transferScope fix3 #7 JOIN delete: args [to, from],
            // only copied rows (same key+owner in target) that
            // are settled (completed or lease expired).
            $n = 0;
            foreach (array_keys($this->idem) as $k) {
                $row = $this->idem[$k];
                if ($row['scope'] !== $args[1]
                    || ('completed' !== $row['status']
                        && $row['lease_ts'] > time())) {
                    continue;
                }
                $copied = $this->idem[$args[0] . '|' . $row['key']]
                    ?? null;
                if (null === $copied
                    || $copied['owner_token'] !== $row['owner_token']) {
                    continue;
                }
                unset($this->idem[$k]);
                $n++;
            }
            return $n;
        }
        if (str_contains($sql, 'DELETE FROM wp_jaam_idempotency')
            && str_contains($sql, 'owner_token')) {
            unset($this->idem[$args[0] . '|' . $args[1]]);
            return 1;
        }
        if (str_contains($sql, 'DELETE FROM wp_jaam_idempotency')) {
            foreach (array_keys($this->idem) as $k) {
                if ($this->idem[$k]['scope'] === $args[0]) {
                    unset($this->idem[$k]);
                }
            }
            return 1;
        }
        return 0;
    }
}

final class Phase6ATest extends TestCase
{
    private Phase6AFakeWpdb $db;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->db = new Phase6AFakeWpdb();
    }

    private function store(): SessionStore
    {
        return new SessionStore($this->db, fn (): int => $this->now);
    }

    public function testGuestRowHashesTokenAndCasToggle(): void
    {
        $store = $this->store();
        $token = SessionStore::mintToken();
        $row = $store->createGuest($token);
        self::assertNotNull($row);
        self::assertSame(SessionStore::hashToken($token),
            $row['session_hash']);
        self::assertArrayNotHasKey($token, $this->db->sessions);
        // Client-proposed / unknown / malformed: absent, no leak.
        self::assertNull($store->findByToken('short'));
        self::assertNull($store->findByToken(str_repeat('a', 43)));
        $result = $store->mutate($row['session_hash'],
            static fn (array $w, array $c): array => [[5], $c]);
        self::assertTrue($result['ok']);
        self::assertSame([5], $result['row']['wishlist']);
        self::assertSame(1, $result['row']['version']);
    }

    public function testCompareCapAndMergeRule(): void
    {
        $full = SessionStore::toggleList([1, 2, 3, 4], 5, 4);
        self::assertSame('limit_exceeded', $full['error']);
        self::assertSame(4, $full['cap']);
        [$wish, $compare] = SessionStore::mergeLists(
            [1, 2], [2, 3, 4], [], [9, 8]);
        self::assertSame([1, 2, 3, 4], $wish);
        self::assertSame([9, 8], $compare);
        [, $compare2] = SessionStore::mergeLists([], [], [7], [9]);
        self::assertSame([7], $compare2);
    }

    public function testAccountRowUnique(): void
    {
        $store = $this->store();
        $a = $store->ensureAccountRow(42);
        $b = $store->ensureAccountRow(42);
        self::assertSame($a['session_hash'], $b['session_hash']);
        self::assertCount(1, $this->db->sessions);
    }

    public function testOriginMatrix(): void
    {
        $prod = ['env' => null, 'env_origin' => null,
                 'home' => 'https://www.jaamstore.ir',
                 'siteurl' => 'https://www.jaamstore.ir'];
        $allowed = RestGuard::allowedOrigin($prod);
        self::assertSame('https://www.jaamstore.ir', $allowed);
        self::assertTrue(RestGuard::originOk(
            ['HTTP_ORIGIN' => 'https://www.jaamstore.ir'], $allowed, true));
        self::assertFalse(RestGuard::originOk(
            ['HTTP_ORIGIN' => 'https://jaamstore.ir'], $allowed, true));
        self::assertFalse(RestGuard::originOk(
            ['HTTP_ORIGIN' => 'http://www.jaamstore.ir'], $allowed, true));
        self::assertFalse(RestGuard::originOk(
            ['HTTP_ORIGIN' => 'null'], $allowed, true));
        self::assertFalse(RestGuard::originOk([], $allowed, true));
        self::assertTrue(RestGuard::originOk([], $allowed, false));
        self::assertTrue(RestGuard::originOk(
            ['HTTP_REFERER' => 'https://www.jaamstore.ir/shop/?x=1'],
            $allowed, true));
        self::assertFalse(RestGuard::originOk(
            ['HTTP_REFERER' => 'https://evil.example/'], $allowed, true));
        // Clone: staging env but production options -> fail closed.
        self::assertNull(RestGuard::allowedOrigin([
            'env' => 'staging',
            'env_origin' => 'https://staging.example',
            'home' => 'https://www.jaamstore.ir',
            'siteurl' => 'https://www.jaamstore.ir',
        ]));
        self::assertNull(RestGuard::allowedOrigin([
            'env' => 'staging', 'env_origin' => null,
            'home' => null, 'siteurl' => null,
        ]));
    }

    public function testIdempotencyClaimReplayConflictLease(): void
    {
        $idem = new IdempotencyStore($this->db, fn (): int => $this->now);
        $key = '123e4567-e89b-42d3-a456-426614174000';
        self::assertTrue(IdempotencyStore::keyValid($key));
        self::assertFalse(IdempotencyStore::keyValid('not-a-uuid'));
        $hash = IdempotencyStore::bodyHash(['a' => 1]);
        $claim = $idem->claim('guest:x', 'orders', $key, $hash);
        self::assertSame('claimed', $claim['outcome']);
        self::assertSame('in_progress',
            $idem->claim('guest:x', 'orders', $key, $hash)['outcome']);
        self::assertSame('conflict', $idem->claim(
            'guest:x', 'orders', $key,
            IdempotencyStore::bodyHash(['a' => 2]))['outcome']);
        $idem->complete('guest:x', $key, $claim['owner'],
            ['data' => ['code' => 'JMABCDEFGHIJKLMNOPQRSTUVWXYZ',
                        'status' => 'wc-jaam-awaiting']], 7, 'WXYZ');
        $replay = $idem->peek('guest:x', $key, $hash);
        self::assertSame('replay', $replay['outcome']);
        self::assertNull($replay['response']['data']['code']);
        self::assertSame('WXYZ', $replay['response']['data']['code_last4']);
        self::assertTrue(
            $replay['response']['data']['code_already_shown']);
        // Scope transfer: guest record moves, guest tombstoned.
        $idem->transferScope('guest:x', 'user:9');
        self::assertNull($idem->peek('guest:x', $key, $hash));
        self::assertSame('replay',
            $idem->peek('user:9', $key, $hash)['outcome']);
        // Expired lease takeover, one winner.
        $key2 = '123e4567-e89b-42d3-a456-426614174001';
        $idem->claim('guest:y', 'cart', $key2, $hash);
        $this->now += IdempotencyStore::LEASE_SECONDS + 1;
        self::assertSame('claimed',
            $idem->claim('guest:y', 'cart', $key2, $hash)['outcome']);
    }

    public function testRateFailClosedAndLimit(): void
    {
        $failing = new class implements RateLimitStore {
            public function hit(string $h, int $w, int $s): ?int
            {
                return null;
            }
            public function count(string $h, int $w): ?int
            {
                return null;
            }
        };
        $guard = new RestGuard($failing, [], fn (): int => $this->now);
        self::assertNotNull($guard->rateCheck('toggle',
            ['REMOTE_ADDR' => '1.2.3.4'], 'guest:x'));
        self::assertNull($guard->rateCheck('state',
            ['REMOTE_ADDR' => '1.2.3.4'], null, true));
    }

    public function testLegacyPlanAndAttributesAndBody(): void
    {
        $plan = LegacyCartMigration::plan([
            ['id' => 5, 'qty' => 30], ['product_id' => 5, 'quantity' => 2],
            ['id' => 0, 'qty' => 1], ['id' => 7, 'qty' => 0],
            ['id' => 8, 'qty' => 3, 'variation_id' => 9],
        ]);
        self::assertSame([
            ['product_id' => 5, 'variation_id' => null, 'quantity' => 20],
            ['product_id' => 8, 'variation_id' => 9, 'quantity' => 3],
        ], $plan);
        $variation = new class {
            public function get_attributes(): array
            {
                return ['attribute_pa_color' => 'red',
                        'attribute_storage' => ''];
            }
        };
        self::assertTrue(CartEndpoint::attributesMatch($variation, [
            'attribute_pa_color' => 'red',
            'attribute_storage' => '256']));
        self::assertFalse(CartEndpoint::attributesMatch($variation, [
            'attribute_pa_color' => 'blue',
            'attribute_storage' => '256']));
        self::assertFalse(CartEndpoint::attributesMatch($variation, [
            'attribute_pa_color' => 'red']));
        $fields = RestGuard::bodyErrors(
            ['product_id' => '5', 'bogus' => 1, 'price' => 1],
            ['product_id' => 'int']);
        self::assertArrayHasKey('product_id', $fields);
        self::assertArrayHasKey('bogus', $fields);
        self::assertArrayNotHasKey('price', $fields);
    }

    public function testNonceMappingScope(): void
    {
        $response = new class {
            public array $data = ['code' => 'rest_cookie_invalid_nonce'];
            public int $status = 403;
            public function get_data(): array { return $this->data; }
            public function set_data(array $d): void { $this->data = $d; }
            public function get_status(): int { return $this->status; }
            public function set_status(int $s): void { $this->status = $s; }
            public function header(string $n, string $v): void {}
        };
        $request = new class {
            public string $route = '/jaamstore/v1/cart/add';
            public function get_route(): string { return $this->route; }
        };
        RestBootstrap::mapNonceError($response, null, $request);
        self::assertSame('nonce_expired', $response->data['error']['code']);
        // Other namespace untouched.
        $response->data = ['code' => 'rest_cookie_invalid_nonce'];
        $request->route = '/wp/v2/posts';
        RestBootstrap::mapNonceError($response, null, $request);
        self::assertSame('rest_cookie_invalid_nonce',
            $response->data['code']);
    }
}
