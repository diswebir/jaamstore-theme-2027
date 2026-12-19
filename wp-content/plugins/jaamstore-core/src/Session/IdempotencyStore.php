<?php
declare(strict_types=1);

namespace JaamStoreCore\Session;

/**
 * Atomic idempotency (JS-P6-T09; 00/04 §5.2, 06/01 §7).
 * UNIQUE(scope, idempotency_key); the in_progress row is
 * inserted BEFORE execution so two concurrent same-key
 * requests never both run. 120s lease with owner token;
 * an expired lease is takeable by CAS only when no order is
 * bound. Stored responses are redacted (order code never in
 * DB: code=null + code_last4 + code_already_shown). Retention:
 * orders 24h, cart 10min; daily cron cleanup. Lives in
 * Session (phase6 fix2 #19): scope IS the session/user
 * identity, so Session never depends on Api and Orders
 * never depends on Api for the claim store.
 */
final class IdempotencyStore
{
    public const LEASE_SECONDS = 120;
    public const RETENTION = ['orders' => 86400, 'cart' => 600];

    private object $db;
    private string $table;
    private mixed $clock;

    public function __construct(object $wpdb, ?callable $clock = null)
    {
        $this->db = $wpdb;
        $this->table = (string) $wpdb->prefix . 'jaam_idempotency';
        $this->clock = $clock;
    }

    private function now(): int
    {
        return null !== $this->clock ? (int) ($this->clock)() : time();
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',
            str_split(bin2hex($bytes), 4));
    }

    public static function keyValid(?string $key): bool
    {
        return is_string($key) && 1 === preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}'
            . '-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $key
        );
    }

    /** Canonical body hash (key order independent). */
    public static function bodyHash(array $body): string
    {
        $sort = static function (array $value) use (&$sort): array {
            ksort($value);
            foreach ($value as $k => $v) {
                if (is_array($v)) {
                    $value[$k] = $sort($v);
                }
            }
            return $value;
        };
        return hash('sha256', (string) json_encode($sort($body)));
    }

    /**
     * Claim a key. Outcomes:
     *  claimed   — caller executes, then complete()/release()
     *  replay    — completed same-body response (redacted)
     *  conflict  — same key, different body (409)
     *  in_progress — live lease held by another request (409)
     *
     * @return array{outcome:string,response:?array,owner:?string}
     */
    public function claim(
        string $scope, string $endpoint, string $key, string $bodyHash
    ): array {
        $now = $this->now();
        $owner = self::uuid();
        $retention = self::RETENTION[$endpoint] ?? self::RETENTION['cart'];
        $inserted = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->table}"
            . " (scope, idempotency_key, endpoint, body_hash, status,"
            . " response_redacted, order_id, code_last4, owner_token,"
            . " lease_expires_at, created_at, expires_at)"
            . " VALUES (%s, %s, %s, %s, 'in_progress', NULL, NULL,"
            . " NULL, %s, %s, %s, %s)",
            $scope, $key, $endpoint, $bodyHash, $owner,
            gmdate('Y-m-d H:i:s', $now + self::LEASE_SECONDS),
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + $retention)
        ));
        if (false === $inserted) {
            return ['outcome' => 'in_progress', 'response' => null,
                    'owner' => null];
        }
        if (1 === (int) $inserted) {
            return ['outcome' => 'claimed', 'response' => null,
                    'owner' => $owner];
        }
        $row = $this->find($scope, $key);
        if (null === $row) {
            return ['outcome' => 'in_progress', 'response' => null,
                    'owner' => null];
        }
        if (!hash_equals((string) $row['body_hash'], $bodyHash)) {
            return ['outcome' => 'conflict', 'response' => null,
                    'owner' => null];
        }
        if ('completed' === $row['status']) {
            $response = json_decode(
                (string) ($row['response_redacted'] ?? ''), true);
            return ['outcome' => 'replay',
                    'response' => is_array($response) ? $response : null,
                    'owner' => null];
        }
        // in_progress with a bound order that no longer exists
        // (publish failed after linking and the draft was
        // deleted, phase6 fix1 #10): the record must not 409
        // until retention. Once the lease expired, CAS-delete
        // the orphan record and re-claim from scratch.
        if ((int) $row['lease_ts'] <= $now && null !== $row['order_id']
            && function_exists('wc_get_order')
            && !is_object(wc_get_order((int) $row['order_id']))) {
            $deleted = $this->db->query($this->db->prepare(
                "DELETE FROM {$this->table} WHERE scope = %s"
                . " AND idempotency_key = %s"
                . " AND status = 'in_progress' AND order_id = %d"
                . " AND owner_token = %s",
                $scope, $key, (int) $row['order_id'],
                (string) $row['owner_token']
            ));
            if (1 === (int) $deleted) {
                return $this->claim($scope, $endpoint, $key, $bodyHash);
            }
        }
        // in_progress: take over only an expired lease with no
        // bound order, by CAS on (lease, owner) — one winner.
        if ((int) $row['lease_ts'] <= $now && null === $row['order_id']) {
            $taken = $this->db->query($this->db->prepare(
                "UPDATE {$this->table} SET owner_token = %s,"
                . " lease_expires_at = %s"
                . " WHERE scope = %s AND idempotency_key = %s"
                . " AND status = 'in_progress' AND order_id IS NULL"
                . " AND owner_token = %s AND lease_expires_at = %s",
                $owner,
                gmdate('Y-m-d H:i:s', $now + self::LEASE_SECONDS),
                $scope, $key,
                (string) $row['owner_token'],
                gmdate('Y-m-d H:i:s', (int) $row['lease_ts'])
            ));
            if (1 === (int) $taken) {
                return ['outcome' => 'claimed', 'response' => null,
                        'owner' => $owner];
            }
        }
        return ['outcome' => 'in_progress', 'response' => null,
                'owner' => null];
    }

    /**
     * Read-only peek (replay is not rate-counted, §5.4): returns
     * replay/conflict/in_progress outcome or null when no record
     * exists yet. The atomic claim() still decides races.
     *
     * @return null|array{outcome:string,response:?array,owner:?string}
     */
    public function peek(string $scope, string $key, string $bodyHash): ?array
    {
        $row = $this->find($scope, $key);
        if (null === $row) {
            return null;
        }
        if (!hash_equals((string) $row['body_hash'], $bodyHash)) {
            return ['outcome' => 'conflict', 'response' => null,
                    'owner' => null];
        }
        if ('completed' === $row['status']) {
            $response = json_decode(
                (string) ($row['response_redacted'] ?? ''), true);
            return ['outcome' => 'replay',
                    'response' => is_array($response) ? $response : null,
                    'owner' => null];
        }
        if ((int) $row['lease_ts'] > $this->now()) {
            return ['outcome' => 'in_progress', 'response' => null,
                    'owner' => null];
        }
        return null; // expired lease: claim() takeover decides
    }

    /** Store the redacted final response under our lease. */
    public function complete(
        string $scope, string $key, string $owner,
        array $redactedResponse, ?int $orderId = null,
        ?string $codeLast4 = null
    ): bool {
        $ok = $this->db->query($this->db->prepare(
            "UPDATE {$this->table} SET status = 'completed',"
            . " response_redacted = %s, order_id = %s, code_last4 = %s"
            // Owner+key, not scope (phase6 fix2 #13): a login
            // scope transfer mid-flight must not orphan the
            // original request's complete. The owner token is
            // the unguessable claim proof.
            . " WHERE idempotency_key = %s AND owner_token = %s"
            . " AND status = 'in_progress'",
            (string) json_encode(self::redact($redactedResponse)),
            null === $orderId ? null : (string) $orderId,
            $codeLast4, $key, $owner
        ));
        return false !== $ok && 1 === (int) $ok;
    }

    /** Release a claim whose execution failed before any effect. */
    public function release(string $scope, string $key, string $owner): void
    {
        $this->db->query($this->db->prepare(
            "DELETE FROM {$this->table} WHERE idempotency_key = %s"
            . " AND owner_token = %s"
            . " AND status = 'in_progress' AND order_id IS NULL",
            $key, $owner
        ));
    }

    /**
     * Release a claim whose bound order was deleted by the
     * failure path itself (phase6 fix1 #10): only our own
     * lease, only that order id, only in_progress — a retry
     * with the same key then executes fresh instead of 409ing
     * until retention cleanup.
     */
    public function releaseDeletedOrder(
        string $scope,
        string $key,
        string $owner,
        int $orderId
    ): bool {
        $ok = $this->db->query($this->db->prepare(
            "DELETE FROM {$this->table} WHERE idempotency_key = %s"
            . " AND owner_token = %s"
            . " AND status = 'in_progress' AND order_id = %d",
            $key, $owner, $orderId
        ));
        return 1 === (int) $ok;
    }

    /**
     * Login scope transfer (§5.2): SETTLED guest records
     * (completed, or in_progress with an expired lease) move
     * to the user scope; a live in-flight claim is NEVER
     * moved or deleted (phase6 fix2 #13) — the original
     * request still links/completes it by owner token, and
     * no second execution can start under the user scope
     * for that key while it runs. On key collision the
     * existing user record stays (retry then conflicts).
     * Moved guest rows are deleted so the old cookie reaches
     * nothing settled.
     */
    public function transferScope(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }
        $moved = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->table}"
            . " (scope, idempotency_key, endpoint, body_hash, status,"
            . " response_redacted, order_id, code_last4, owner_token,"
            . " lease_expires_at, created_at, expires_at)"
            . " SELECT %s, idempotency_key, endpoint, body_hash,"
            . " status, response_redacted, order_id, code_last4,"
            . " owner_token, lease_expires_at, created_at, expires_at"
            . " FROM {$this->table}"
            . " WHERE scope = %s AND expires_at > UTC_TIMESTAMP()"
            . " AND (status = 'completed'"
            . " OR lease_expires_at <= UTC_TIMESTAMP())",
            $to, $from
        ));
        if (false === $moved) {
            return false; // caller keeps guest row; retry on login
        }
        // Delete ONLY rows actually copied (fix3 #7): a live
        // guest claim completing between the INSERT and this
        // DELETE was not copied, and the old same-predicate
        // delete destroyed it uncopied (retry re-executed).
        // Join on key+owner_token = the copied row identity.
        $deleted = $this->db->query($this->db->prepare(
            "DELETE g FROM {$this->table} g"
            . " INNER JOIN {$this->table} u"
            . " ON u.scope = %s"
            . " AND u.idempotency_key = g.idempotency_key"
            . " AND u.owner_token = g.owner_token"
            . " WHERE g.scope = %s"
            . " AND (g.status = 'completed'"
            . " OR g.lease_expires_at <= UTC_TIMESTAMP())",
            $to, $from));
        return false !== $deleted;
    }

    public function cleanupExpired(): int
    {
        $deleted = $this->db->query(
            "DELETE FROM {$this->table} WHERE expires_at <= UTC_TIMESTAMP()");
        return false === $deleted ? 0 : (int) $deleted;
    }

    private function find(string $scope, string $key): ?array
    {
        $row = $this->db->get_row($this->db->prepare(
            "SELECT body_hash, status, response_redacted, order_id,"
            . " owner_token, UNIX_TIMESTAMP(lease_expires_at) AS lease_ts"
            . " FROM {$this->table}"
            . " WHERE scope = %s AND idempotency_key = %s",
            $scope, $key
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }

    /**
     * Strip any full order code before storage/replay: a stored
     * response carries code=null + code_last4 +
     * code_already_shown=true, never the raw JM code (§7).
     */
    public static function redact(array $response): array
    {
        $walk = static function (array $value) use (&$walk): array {
            foreach ($value as $k => $v) {
                if ('code' === $k && is_string($v) && '' !== $v) {
                    $value['code_last4'] = substr($v, -4);
                    $value['code'] = null;
                    $value['code_already_shown'] = true;
                } elseif (is_array($v)) {
                    $value[$k] = $walk($v);
                }
            }
            return $value;
        };
        return $walk($response);
    }
}
