<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Minimal cache storage seam for the catalog cache (§3.4):
 * object cache is the main path, transient the fallback. add()
 * must be atomic (single-flight lock + degrade slots depend on
 * it); incr() must be atomic (degrade rate window).
 */
interface CacheStore
{
    /** Stored value or null on miss/expiry. */
    public function get(string $key): mixed;

    public function set(string $key, mixed $value, int $ttlSeconds): void;

    /** Atomic create-if-absent; true only for the winner. */
    public function add(string $key, mixed $value, int $ttlSeconds): bool;

    public function delete(string $key): void;

    /** Atomic increment; new value, or null on store failure. */
    public function incr(string $key, int $ttlSeconds): ?int;
}

