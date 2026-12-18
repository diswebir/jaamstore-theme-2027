<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Storage seam for the three index tables. writeProduct() is ONE
 * transaction (upsert catalog + rewrite tokens/facets of that
 * product); a reader never sees a half-written product and a
 * mid-write failure rolls back to the previous healthy row
 * (phase-3 step-1 §3.6).
 */
interface IndexDb
{
    /** @return array{source_hash:string,index_version:int}|null */
    public function rowMeta(int $productId): ?array;

    /**
     * @param array<string,mixed> $row catalog row (IndexBuilder shape)
     * @param list<array{token:string,token_type:string,weight:int}> $tokens
     * @param list<array{facet_key:string,facet_value:string,facet_label:string,numeric_value:?int}> $facets
     * @throws \Throwable on write failure (caller logs + retries)
     */
    public function writeProduct(array $row, array $tokens, array $facets): void;

    /** Delete catalog+tokens+facets of one product, transactionally. */
    public function deleteProduct(int $productId): void;

    public function countRows(): int;

    /**
     * Indexed product ids after $cursor, ascending (reconcile).
     *
     * @return list<int>
     */
    public function idsAfter(int $cursor, int $limit): array;

    /**
     * Row meta for many ids at once (reconcile stale check).
     *
     * @param list<int> $ids
     * @return array<int,array{source_hash:string,index_version:int}>
     */
    public function rowMetaMany(array $ids): array;
}
