<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Catalog rate policy (governing 00/04 §5.0/§5.4, phase 3 §3.6):
 *   context=search   60/min/IP + 20/min/session
 *   context=catalog 120/min/IP + 60/min/session (with or without q)
 * The bucket is read from the explicit context, never from q.
 *
 * IP basis is REMOTE_ADDR only, unless the integrator passes an
 * explicit trusted-proxy list (from wp-config, §3.6): a forged
 * X-Forwarded-For from a direct client has no effect. Bucket keys
 * are sha256 hashes; raw IP and raw session id are never stored
 * or logged. Counter failure is fail-closed 429.
 *
 * Session rotation (fix round 1): besides the IP bucket and the
 * session bucket, a COMBINED ip+session bucket at the session
 * limit binds a session to its IP, and the IP bucket key uses
 * the IPv6 /64 network so rotating addresses inside one /64 (or
 * rotating/dropping the session cookie) cannot exceed the plan
 * IP limit. The plan IP limit itself is the rotation bound —
 * tightening it to the session limit would break shared-IP
 * (NAT) users, each with a legitimate own session.
 *
 * Fix round 2 (audit R7): IPv4-mapped IPv6 (::ffff:a.b.c.d)
 * buckets as the embedded IPv4 — never the shared ::/64 — and
 * the fixed window is sliding-weighted (previous window count
 * decays linearly across the current window), so the boundary
 * cannot double-burst 2x the limit. Session cookies over 128
 * chars create no session rows (IP bucket still applies);
 * expired rows are reaped opportunistically by the SQL store
 * even without cron.
 */
final class RateLimit
{
    public const LIMITS = [
        'search'  => ['ip' => 60, 'session' => 20],
        'catalog' => ['ip' => 120, 'session' => 60],
    ];
    private const WINDOW = 60;

    /** @var list<string> trusted reverse-proxy IPs (wp-config) */
    private array $trustedProxies;
    /** @var callable(): int */
    private mixed $clock;

    /**
     * @param list<string> $trustedProxies
     * @param null|callable(): int $clock injectable for tests
     */
    public function __construct(
        private RateLimitStore $store,
        array $trustedProxies = [],
        ?callable $clock = null,
    ) {
        $this->trustedProxies = $trustedProxies;
        $this->clock = $clock;
    }

    /**
     * Check (and count) one request.
     *
     * @param array<string, mixed> $server $_SERVER-like
     * @param ?string $sessionCookie raw jaam_session cookie, if sent
     * @return array{allowed: bool, retry_after: int, failed: bool}
     *         failed=true means the counter itself failed (still 429)
     */
    public function check(string $context, array $server, ?string $sessionCookie): array
    {
        $limits = self::LIMITS[$context] ?? self::LIMITS['catalog'];
        $now = null !== $this->clock ? (int) ($this->clock)() : time();
        $windowStart = $now - ($now % self::WINDOW);
        $retryAfter = max(1, $windowStart + self::WINDOW - $now);

        $ip = self::bucketIp($this->clientIp($server));
        $buckets = [
            ['catalog:' . $context . ':ip:' . $ip, $limits['ip']],
        ];
        if (null !== $sessionCookie && '' !== $sessionCookie
            && strlen($sessionCookie) <= 128) {
            $buckets[] = [
                'catalog:' . $context . ':session:' . $sessionCookie,
                $limits['session'],
            ];
            $buckets[] = [
                'catalog:' . $context . ':ip-session:' . $ip
                    . '|' . $sessionCookie,
                $limits['session'],
            ];
        }
        $elapsed = $now - $windowStart;
        foreach ($buckets as [$bucket, $limit]) {
            $hash = hash('sha256', $bucket);
            $count = $this->store->hit($hash, $windowStart, self::WINDOW);
            $previous = null === $count ? null
                : $this->store->count($hash, $windowStart - self::WINDOW);
            if (null === $count || null === $previous) {
                // Fail closed (§3.6); log carries no raw IP/session.
                error_log('jaamstore catalog rate counter failure');
                return ['allowed' => false, 'retry_after' => $retryAfter,
                        'failed' => true];
            }
            // Sliding weight: previous window decays linearly;
            // at the boundary it counts in full (no 2x burst).
            $effective = $count
                + $previous * (1 - $elapsed / self::WINDOW);
            if ($effective > $limit) {
                return ['allowed' => false,
                        'retry_after' => self::retryAfter(
                            $count, $previous, $limit, $elapsed),
                        'failed' => false];
            }
        }
        return ['allowed' => true, 'retry_after' => 0, 'failed' => false];
    }

    /**
     * Bucket form of an IP: IPv6 collapses to its /64 network
     * (address rotation inside one allocation shares one bucket);
     * IPv4 and unparseable values pass through unchanged.
     */
    public static function bucketIp(string $ip): string
    {
        $packed = @inet_pton($ip);
        if (false === $packed || 16 !== strlen($packed)) {
            return $ip;
        }
        // IPv4-mapped ::ffff:a.b.c.d buckets as a.b.c.d (R7):
        // collapsing it to ::/64 would put every mapped client
        // in ONE shared bucket and 429 them all together.
        if (str_repeat("\0", 10) . "\xff\xff" === substr($packed, 0, 12)) {
            $v4 = inet_ntop(substr($packed, 12));
            return false === $v4 ? $ip : $v4;
        }
        $network = substr($packed, 0, 8) . str_repeat("\0", 8);
        $text = inet_ntop($network);
        return false === $text ? $ip : $text . '/64';
    }

    /**
     * Seconds until the sliding weight falls to the limit with
     * no new hits (bounded 1..2 windows).
     */
    private static function retryAfter(
        int $count, int $previous, int $limit, int $elapsed
    ): int {
        if ($previous > 0 && $count <= $limit) {
            // Solve count + prev*(1-(elapsed+t)/W) = limit.
            $t = self::WINDOW * (1 - ($limit - $count) / $previous)
                - $elapsed;
            return max(1, min(2 * self::WINDOW, (int) ceil($t)));
        }
        return max(1, self::WINDOW - $elapsed);
    }

    /**
     * Client IP: REMOTE_ADDR, unless REMOTE_ADDR is a configured
     * trusted proxy — only then is X-Forwarded-For consulted, and
     * the first untrusted hop from the right wins.
     *
     * @param array<string, mixed> $server
     */
    public function clientIp(array $server): string
    {
        $remote = (string) ($server['REMOTE_ADDR'] ?? '');
        if (!in_array($remote, $this->trustedProxies, true)) {
            return $remote;
        }
        $forwarded = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '');
        $hops = array_values(array_filter(array_map(
            'trim',
            explode(',', $forwarded)
        )));
        for ($i = count($hops) - 1; $i >= 0; $i--) {
            if (!in_array($hops[$i], $this->trustedProxies, true)
                && false !== filter_var($hops[$i], FILTER_VALIDATE_IP)) {
                return $hops[$i];
            }
        }
        return $remote;
    }
}
