<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheFreshStore.php';

/** In-memory CacheStore for unit tests (Pricing InMemory* pattern). */
final class CacheInMemoryStore implements CacheFreshStore
{
    /** @var array<string, array{value: mixed, expires: int}> */
    private array $entries = [];

    /** Injectable clock for expiry tests. */
    public function __construct(private mixed $clock = null)
    {
    }

    public function get(string $key): mixed
    {
        $entry = $this->entries[$key] ?? null;
        if (null === $entry || $entry['expires'] <= $this->now()) {
            unset($this->entries[$key]);
            return null;
        }
        return $entry['value'];
    }

    public function getFresh(string $key): mixed
    {
        return $this->get($key);
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->entries[$key] = [
            'value' => $value,
            'expires' => $this->now() + $ttlSeconds,
        ];
    }

    public function add(string $key, mixed $value, int $ttlSeconds): bool
    {
        if (null !== $this->get($key)) {
            return false;
        }
        $this->set($key, $value, $ttlSeconds);
        return true;
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }

    public function incr(string $key, int $ttlSeconds): ?int
    {
        $current = $this->get($key);
        $next = (is_int($current) ? $current : 0) + 1;
        $this->set($key, $next, $ttlSeconds);
        return $next;
    }

    private function now(): int
    {
        return is_callable($this->clock) ? (int) ($this->clock)() : time();
    }
}
