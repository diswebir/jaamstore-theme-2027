<?php
declare(strict_types=1);

namespace JaamStoreCore\Session;

/**
 * jaam_sessions storage (JS-P6-T01/T02; governing schema
 * 00/04 §8, behaviour 06/01 §4). Wishlist/compare ONLY — no
 * cart column exists and the cart lives solely in WooCommerce.
 * Raw cookie token never reaches the DB: only its SHA-256.
 * Every list mutation is CAS on (session_hash PK, version);
 * a lost race re-reads and retries a bounded number of times,
 * never a silent overwrite. Table creation is the migration
 * registry's job, never the theme's.
 */
final class SessionStore
{
    public const COOKIE = 'jaam_session';
    public const WISHLIST_CAP = 100;
    public const COMPARE_CAP = 4;
    public const TTL_SECONDS = 90 * 86400;
    private const CAS_ATTEMPTS = 5;

    private object $db;
    private string $table;
    /** @var callable(): int */
    private mixed $clock;

    public function __construct(object $wpdb, ?callable $clock = null)
    {
        $this->db = $wpdb;
        $this->table = (string) $wpdb->prefix . 'jaam_sessions';
        $this->clock = $clock;
    }

    private function now(): int
    {
        return null !== $this->clock ? (int) ($this->clock)() : time();
    }

    /** Fresh server-minted token: 256 bits, base64url (fixation-proof). */
    public static function mintToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Client-proposed values are never adopted: shape gate first. */
    public static function tokenShapeOk(string $token): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token);
    }

    /**
     * Row by cookie token, or null (unknown/expired/bad shape —
     * indistinguishable to the caller, §4.2 anti-fixation).
     *
     * @return null|array{session_hash:string,user_id:?int,wishlist:list<int>,compare:list<int>,version:int,expires_at:int}
     */
    public function findByToken(string $token): ?array
    {
        if (!self::tokenShapeOk($token)) {
            return null;
        }
        return $this->findByHash(self::hashToken($token));
    }

    /** @return null|array<string,mixed> normalised row */
    public function findByHash(string $hash): ?array
    {
        $row = $this->db->get_row($this->db->prepare(
            "SELECT session_hash, user_id, wishlist_ids, compare_ids,"
            . " version, UNIX_TIMESTAMP(expires_at) AS expires_ts"
            . " FROM {$this->table} WHERE session_hash = %s",
            $hash
        ), ARRAY_A);
        return $this->normalise(is_array($row) ? $row : null);
    }

    /** The single account row (UNIQUE user_id), or null. */
    public function findByUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $row = $this->db->get_row($this->db->prepare(
            "SELECT session_hash, user_id, wishlist_ids, compare_ids,"
            . " version, UNIX_TIMESTAMP(expires_at) AS expires_ts"
            . " FROM {$this->table} WHERE user_id = %d",
            $userId
        ), ARRAY_A);
        return $this->normalise(is_array($row) ? $row : null);
    }

    /** @param null|array<string,mixed> $row */
    private function normalise(?array $row): ?array
    {
        if (null === $row || (int) ($row['expires_ts'] ?? 0) <= $this->now()) {
            return null; // expired reads as absent
        }
        return [
            'session_hash' => (string) $row['session_hash'],
            'user_id' => null === ($row['user_id'] ?? null)
                ? null : (int) $row['user_id'],
            'wishlist' => self::decodeIds($row['wishlist_ids'] ?? '[]'),
            'compare' => self::decodeIds($row['compare_ids'] ?? '[]'),
            'version' => (int) ($row['version'] ?? 0),
            'expires_at' => (int) $row['expires_ts'],
        ];
    }

    /** @return list<int> positive unique ids, order preserved */
    public static function decodeIds(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($decoded)) {
            return [];
        }
        $ids = [];
        foreach ($decoded as $value) {
            $id = (int) $value;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Create a guest row for a server-minted token. INSERT
     * IGNORE: a concurrent first toggle has one winner, the
     * loser re-reads the same row and CASes (§4.2).
     *
     * @return null|array<string,mixed> the row (created or existing)
     */
    public function createGuest(string $token): ?array
    {
        $now = $this->now();
        $ok = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->table}"
            . " (session_hash, user_id, wishlist_ids, compare_ids,"
            . " version, created_at, last_seen_at, expires_at)"
            . " VALUES (%s, NULL, '[]', '[]', 0, %s, %s, %s)",
            self::hashToken($token),
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + self::TTL_SECONDS)
        ));
        return false === $ok ? null : $this->findByToken($token);
    }

    /**
     * Create-or-read the unique account row. Its session_hash
     * comes from a random token that is never stored raw nor
     * sent as a cookie (00/04 §6); reads go through user_id.
     */
    public function ensureAccountRow(int $userId): ?array
    {
        $existing = $this->findByUser($userId);
        if (null !== $existing) {
            return $existing;
        }
        $now = $this->now();
        // Revive an expired-but-not-yet-cleaned account row in
        // place (phase6 fix1 #13): UNIQUE(user_id) would make a
        // fresh INSERT IGNORE a no-op and lock the user out
        // until the daily cron. CAS on the expired predicate;
        // lists are kept (they are the account's own data).
        $revived = $this->db->query($this->db->prepare(
            "UPDATE {$this->table} SET version = version + 1,"
            . " last_seen_at = %s, expires_at = %s"
            . " WHERE user_id = %d AND expires_at <= %s",
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + self::TTL_SECONDS),
            $userId,
            gmdate('Y-m-d H:i:s', $now)
        ));
        if (1 === (int) $revived) {
            return $this->findByUser($userId);
        }
        $ok = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->table}"
            . " (session_hash, user_id, wishlist_ids, compare_ids,"
            . " version, created_at, last_seen_at, expires_at)"
            . " VALUES (%s, %d, '[]', '[]', 0, %s, %s, %s)",
            self::hashToken(self::mintToken()),
            $userId,
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now),
            gmdate('Y-m-d H:i:s', $now + self::TTL_SECONDS)
        ));
        return false === $ok ? null : $this->findByUser($userId);
    }

    /**
     * CAS list mutation. $mutator receives the current lists and
     * returns [wishlist, compare] or an error array
     * ['error'=>code,'cap'=>int] (cap checked on the computed
     * list of THIS attempt). Sliding expiry refreshes only on
     * real activity (a successful mutation).
     *
     * @param callable(list<int>,list<int>):array $mutator
     * @return array{ok:bool,row:?array,error:?string,cap:?int}
     */
    public function mutate(string $sessionHash, callable $mutator): array
    {
        for ($attempt = 0; $attempt < self::CAS_ATTEMPTS; $attempt++) {
            $row = $this->findByHash($sessionHash);
            if (null === $row) {
                return ['ok' => false, 'row' => null,
                        'error' => 'not_found', 'cap' => null];
            }
            $result = $mutator($row['wishlist'], $row['compare']);
            if (isset($result['error'])) {
                return ['ok' => false, 'row' => $row,
                        'error' => (string) $result['error'],
                        'cap' => isset($result['cap'])
                            ? (int) $result['cap'] : null];
            }
            [$wishlist, $compare] = $result;
            $now = $this->now();
            $updated = $this->db->query($this->db->prepare(
                "UPDATE {$this->table} SET wishlist_ids = %s,"
                . " compare_ids = %s, version = version + 1,"
                . " last_seen_at = %s, expires_at = %s"
                . " WHERE session_hash = %s AND version = %d",
                (string) json_encode(array_values($wishlist)),
                (string) json_encode(array_values($compare)),
                gmdate('Y-m-d H:i:s', $now),
                gmdate('Y-m-d H:i:s', $now + self::TTL_SECONDS),
                $sessionHash,
                $row['version']
            ));
            if (false === $updated) {
                return ['ok' => false, 'row' => $row,
                        'error' => 'internal', 'cap' => null];
            }
            if (1 === (int) $updated) {
                $row['wishlist'] = array_values($wishlist);
                $row['compare'] = array_values($compare);
                $row['version']++;
                return ['ok' => true, 'row' => $row,
                        'error' => null, 'cap' => null];
            }
            // Version moved under us: re-read and retry (bounded).
        }
        return ['ok' => false, 'row' => $this->findByHash($sessionHash),
                'error' => 'revision_conflict', 'cap' => null];
    }

    /** Delete a row (guest invalidation after merge/rotation). */
    public function delete(string $sessionHash): bool
    {
        $ok = $this->db->query($this->db->prepare(
            "DELETE FROM {$this->table} WHERE session_hash = %s",
            $sessionHash
        ));
        return false !== $ok;
    }

    /**
     * Run $fn inside one DB transaction (login merge + scope
     * transfer + guest delete, phase6 fix1 #18): any false
     * return or throw rolls back, so a failed transfer never
     * leaves the guest row deleted with scope unmoved.
     *
     * @template T
     * @param callable():T $fn
     * @return T|false false when rolled back
     */
    public function transaction(callable $fn): mixed
    {
        if (false === $this->db->query('START TRANSACTION')) {
            return false;
        }
        try {
            $result = $fn();
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
        if (false === $result) {
            $this->db->query('ROLLBACK');
            return false;
        }
        return false === $this->db->query('COMMIT') ? false : $result;
    }

    /** Daily cron: expired sessions + (caller) idempotency rows. */
    public function cleanupExpired(): int
    {
        $deleted = $this->db->query(
            "DELETE FROM {$this->table} WHERE expires_at <= UTC_TIMESTAMP()");
        return false === $deleted ? 0 : (int) $deleted;
    }

    /**
     * Login merge rule (§4.2): account order kept, guest-only
     * wishlist items appended in guest order, cap cut from the
     * tail; account compare wins unless empty.
     *
     * @param list<int> $accountWish @param list<int> $guestWish
     * @param list<int> $accountCompare @param list<int> $guestCompare
     * @return array{0:list<int>,1:list<int>}
     */
    public static function mergeLists(
        array $accountWish, array $guestWish,
        array $accountCompare, array $guestCompare
    ): array {
        $wish = $accountWish;
        foreach ($guestWish as $id) {
            if (!in_array($id, $wish, true)) {
                $wish[] = $id;
            }
        }
        $wish = array_slice($wish, 0, self::WISHLIST_CAP);
        $compare = [] !== $accountCompare ? $accountCompare : $guestCompare;
        return [array_values($wish),
                array_values(array_slice($compare, 0, self::COMPARE_CAP))];
    }

    /** Toggle one id under a cap; pure, shared by both lists. */
    public static function toggleList(array $ids, int $id, int $cap): array
    {
        $pos = array_search($id, $ids, true);
        if (false !== $pos) {
            unset($ids[$pos]);
            return ['ids' => array_values($ids), 'active' => false];
        }
        if (count($ids) >= $cap) {
            return ['error' => 'limit_exceeded', 'cap' => $cap];
        }
        $ids[] = $id;
        return ['ids' => array_values($ids), 'active' => true];
    }
}
