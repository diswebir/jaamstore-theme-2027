<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Optional snapshot read for the IndexChange signal (phase-3
 * fix round 1, builder A): the writer captures the OLD row
 * (brand, categories, price, facets) before overwriting or
 * deleting it, so cache invalidation can scope to the old
 * domain too. IndexInMemoryDb and IndexWpdb implement it.
 */
interface IndexDbSnapshot extends IndexDb
{
    /**
     * IndexChange::snapshot() shape, or null when no row exists.
     *
     * @return array<string,mixed>|null
     */
    public function rowSnapshot(int $productId): ?array;
}
