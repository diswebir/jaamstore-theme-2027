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
        $expires = gmdate('Y-m-d H:i:s', $windowStart + $windowSeconds);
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
        return null === $count ? null : max(1, (int) $count);
    }
}
