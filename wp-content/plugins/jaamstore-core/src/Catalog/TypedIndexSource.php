<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/IndexSource.php';
require_once __DIR__ . '/ProductSource.php';

/**
 * Typed product-source seam (fix round 2, architect A5).
 * Production sources implement this; the legacy
 * IndexSource::product(): ?array stays only as the
 * serialization edge / test-fake compatibility shape.
 */
interface TypedIndexSource extends IndexSource
{
    public function productSource(int $productId): ?ProductSource;

    /**
     * Batch light-card load, typed.
     *
     * @param list<int> $productIds
     * @return array<int, ProductSource> id => product
     */
    public function productsBatchTyped(array $productIds): array;
}
