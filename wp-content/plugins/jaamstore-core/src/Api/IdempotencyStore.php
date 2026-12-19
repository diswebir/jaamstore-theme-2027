<?php
declare(strict_types=1);

namespace JaamStoreCore\Api;

/**
 * Atomic idempotency (JS-P6-T09; 00/04 §5.2, 06/01 §7).
 * UNIQUE(scope, idempotency_key); the in_progress row is
 * inserted BEFORE execution so two concurrent same-key
 * requests never both run. 120s lease with owner token;
 * an expired lease is takeable by CAS only when no order is
 * bound. Stored responses are redacted (order code never in
 * DB: code=null + code_last4 + code_already_shown). Retention:
 * orders 24h, cart 10min; daily cron cleanup.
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
        $owner = RestGuard::requestId();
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
            . " WHERE scope = %s AND idempotency_key = %s"
            . " AND owner_token = %s AND status = 'in_progress'",
            (string) json_encode(self::redact($redactedResponse)),
            null === $orderId ? null : (string) $orderId,
            $codeLast4, $scope, $key, $owner
        ));
        return false !== $ok && 1 === (int) $ok;
    }

    /** Release a claim whose execution failed before any effect. */
    public function release(string $scope, string $key, string $owner): void
    {
        $this->db->query($this->db->prepare(
            "DELETE FROM {$this->table} WHERE scope = %s"
            . " AND idempotency_key = %s AND owner_token = %s"
            . " AND status = 'in_progress' AND order_id IS NULL",
            $scope, $key, $owner
        ));
    }

    /**
     * Login scope transfer (§5.2): unexpired guest records move
     * to the user scope atomically; on key collision with the
     * same body the completed record wins, with a different
     * body the user record stays (retry then conflicts).
     * Guest scope is tombstoned by deleting its rows after the
     * move, so the old cookie reaches nothing.
     */
    public function transferScope(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }
        $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->table}"
            . " (scope, idempotency_key, endpoint, body_hash, status,"
            . " response_redacted, order_id, code_last4, owner_token,"
            . " lease_expires_at, created_at, expires_at)"
            . " SELECT %s, idempotency_key, endpoint, body_hash,"
            . " status, response_redacted, order_id, code_last4,"
            . " owner_token, lease_expires_at, created_at, expires_at"
            . " FROM {$this->table}"
            . " WHERE scope = %s AND expires_at > UTC_TIMESTAMP()",
            $to, $from
        ));
        $this->db->query($this->db->prepare(
            "DELETE FROM {$this->table} WHERE scope = %s", $from));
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
