<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/RateLimitStore.php';

/** In-memory RateLimitStore for unit tests; can simulate failure. */
final class RateLimitInMemoryStore implements RateLimitStore
{
    /** @var array<string, int> */
    private array $counts = [];

    /** When true, hit() returns null (counter failure). */
    public bool $fail = false;

    public function hit(string $bucketHash, int $windowStart, int $windowSeconds): ?int
    {
        if ($this->fail) {
            return null;
        }
        $key = $bucketHash . '|' . $windowStart;
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
        return $this->counts[$key];
    }

    public function count(string $bucketHash, int $windowStart): ?int
    {
        if ($this->fail) {
            return null;
        }
        return $this->counts[$bucketHash . '|' . $windowStart] ?? 0;
    }
}
