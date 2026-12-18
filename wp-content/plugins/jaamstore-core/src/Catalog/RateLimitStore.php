<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Rate-counter storage seam. The ONLY production store is the
 * governing jaam_rate_limits table (00/04 §5.4/§8) with atomic
 * upsert; no object-cache, transient or options counter exists,
 * so flushing caches never zeroes a limit. Keys arrive already
 * hashed — raw IP/session never reach storage or logs.
 */
interface RateLimitStore
{
    /**
     * Atomically increment one bucket in its fixed window and
     * return the new count. Null = counter failure (caller must
     * fail closed with 429, §3.6).
     */
    public function hit(string $bucketHash, int $windowStart, int $windowSeconds): ?int;

    /**
     * Current count of one bucket window without incrementing
     * (sliding-window previous-window read, fix round 2 R7).
     * Null = counter failure (fail closed).
     */
    public function count(string $bucketHash, int $windowStart): ?int;
}
