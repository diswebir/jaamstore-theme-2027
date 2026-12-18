<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CacheStore.php';

/**
 * Optional fresh-read seam (fix round 1, stampede): a waiter
 * polling for the holder's value must see a write made by ANOTHER
 * process. On the transient path WordPress' in-request option
 * cache (incl. `notoptions`) would otherwise replay the first
 * miss for every poll, so getFresh() bypasses/invalidates that
 * cache before reading. On a persistent object cache get() is
 * already cross-process fresh and getFresh() is the same read.
 */
interface CacheFreshStore extends CacheStore
{
    /** Cross-process fresh value or null on miss/expiry. */
    public function getFresh(string $key): mixed;
}
