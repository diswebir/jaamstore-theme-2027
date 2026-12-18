<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/RateLimitStore.php';

/**
 * RateLimitStore on {$prefix}jaam_rate_limits (00/04 §8):
 * PK (bucket_hash, window_start), one atomic upsert whose
 * LAST_INSERT_ID carries this request's own sequence number.
 * Table creation belongs to the migration registry.
 */
final class RateLimitSqlStore implements RateLimitStore
{
    /** @var object wpdb-like */
    private object $db;
    private string $table;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
        $this->table = (string) $wpdb->prefix . 'jaam_rate_limits';
    }

    public function hit(string $bucketHash, int $windowStart, int $windowSeconds): ?int
    {
        $start = gmdate('Y-m-d H:i:s', $windowStart);
        // Expiry one window late (fix round 2 R7): the sliding
        // read needs the previous window row alive until the
        // current window ends; cleanup must not eat it early.
        $expires = gmdate('Y-m-d H:i:s', $windowStart + 2 * $windowSeconds);
        $ok = $this->db->query($this->db->prepare(
            "INSERT INTO {$this->table}"
            . " (bucket_hash, window_start, count, expires_at)"
            . " VALUES (%s, %s, LAST_INSERT_ID(1), %s)"
            . " ON DUPLICATE KEY UPDATE"
            . " count = LAST_INSERT_ID(count + 1), expires_at = VALUES(expires_at)",
            $bucketHash,
            $start,
            $expires
        ));
        if (false === $ok) {
            return null;
        }
        $count = $this->db->get_var('SELECT LAST_INSERT_ID()');
        // LAST_INSERT_ID()=0 means no row was written: fail
        // closed (null), never mask it as count 1.
        if (null === $count || (int) $count < 1) {
            return null;
        }
        // Opportunistic bounded purge (fix round 2 R7): expired
        // rows are reaped even when Action Scheduler/WP-Cron
        // never runs the daily cleanup, so session rotation
        // cannot grow the table without bound. Deterministic
        // 1-in-64 by bucket hash, indexed expires_at, LIMIT
        // caps each purge; failure never fails the request
        // (the counter itself already succeeded).
        if (0 === crc32($bucketHash) % 64) {
            $this->db->query(
                "DELETE FROM {$this->table}"
                . ' WHERE expires_at <= UTC_TIMESTAMP() LIMIT 500');
        }
        return (int) $count;
    }

    public function count(string $bucketHash, int $windowStart): ?int
    {
        $count = $this->db->get_var($this->db->prepare(
            "SELECT count FROM {$this->table}"
            . ' WHERE bucket_hash = %s AND window_start = %s',
            $bucketHash,
            gmdate('Y-m-d H:i:s', $windowStart)
        ));
        // Missing row = 0; a failed query also yields null in
        // wpdb, indistinguishable here — the hit() that precedes
        // this read already proved the counter works, and a
        // vanished previous row only weakens the burst guard
        // for that minute, never the current-window limit.
        return null === $count ? 0 : (int) $count;
    }

    /** Delete expired buckets (daily cleanup); returns rows removed. */
    public function cleanupExpired(): int
    {
        $deleted = $this->db->query(
            "DELETE FROM {$this->table} WHERE expires_at <= UTC_TIMESTAMP()");
        return false === $deleted ? 0 : (int) $deleted;
    }
}
