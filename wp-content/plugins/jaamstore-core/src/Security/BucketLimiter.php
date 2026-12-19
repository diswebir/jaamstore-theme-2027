<?php
declare(strict_types=1);

namespace JaamStoreCore\Security;

use JaamStoreCore\Catalog\RateLimit;
use JaamStoreCore\Catalog\RateLimitSqlStore;
use JaamStoreCore\Catalog\RateLimitStore;

/**
 * Generic fixed-window bucket limiter on the ONE governing
 * counter store (jaam_rate_limits, 00/04 §5.4/§8). Catalog keeps
 * its own sliding policy in Catalog\RateLimit; auth, trace,
 * order and shipping surfaces share this seam so no second
 * counter store (cache/transient/options) ever appears.
 * Counter failure is fail-closed: allowed=false, failed=true.
 */
final class BucketLimiter
{
    /** @var callable():int */
    private mixed $clock;

    public function __construct(
        private RateLimitStore $store,
        ?callable $clock = null,
    ) {
        $this->clock = $clock;
    }

    public static function make(): ?self
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        return is_object($wpdb) ? new self(new RateLimitSqlStore($wpdb)) : null;
    }

    private function now(): int
    {
        return null !== $this->clock ? (int) ($this->clock)() : time();
    }

    /**
     * Count one hit; allowed while count <= limit.
     *
     * @return array{allowed:bool,count:int,retry_after:int,failed:bool}
     */
    public function hit(string $bucket, int $limit, int $windowSeconds): array
    {
        $now = $this->now();
        $start = $now - ($now % $windowSeconds);
        $count = $this->store->hit(
            hash('sha256', $bucket), $start, $windowSeconds
        );
        if (null === $count) {
            return ['allowed' => false, 'count' => 0,
                    'retry_after' => $windowSeconds, 'failed' => true];
        }
        return [
            'allowed' => $count <= $limit,
            'count' => $count,
            'retry_after' => max(1, $start + $windowSeconds - $now),
            'failed' => false,
        ];
    }

    /** Current count without counting (pre-checks). Null = failure. */
    public function count(string $bucket, int $windowSeconds): ?int
    {
        $now = $this->now();
        $start = $now - ($now % $windowSeconds);
        return $this->store->count(hash('sha256', $bucket), $start);
    }

    /** Seconds left in the current window (Retry-After). */
    public function retryAfter(int $windowSeconds): int
    {
        $now = $this->now();
        return max(1, $windowSeconds - ($now % $windowSeconds));
    }

    /**
     * Client IP: REMOTE_ADDR only, X-Forwarded-For solely from a
     * configured trusted proxy (00/04 §5.0.1) — same rule as the
     * catalog limiter, reused not re-derived.
     *
     * @param array<string,mixed> $server
     */
    public static function clientIp(array $server): string
    {
        $trusted = defined('JAAMSTORE_TRUSTED_PROXIES')
            && is_array(JAAMSTORE_TRUSTED_PROXIES)
            ? array_values(array_filter(
                JAAMSTORE_TRUSTED_PROXIES, 'is_string'))
            : [];
        $limiter = new RateLimit(
            new class implements RateLimitStore {
                public function hit(string $h, int $w, int $s): ?int
                {
                    return 0;
                }
                public function count(string $h, int $w): ?int
                {
                    return 0;
                }
            },
            $trusted
        );
        return RateLimit::bucketIp($limiter->clientIp($server));
    }
}
