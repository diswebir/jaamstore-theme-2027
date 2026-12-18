<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/** Price/name history persistence seam (30-day baseline, §7.1). */
interface PriceHistoryStore
{
    public function recordPrice(int $productId, ?int $regular, ?int $sale, string $source, int $actorId, int $at): bool;

    /** @return array<int,array{regular_price:?int,sale_price:?int,created_at:int}> oldest first */
    public function priceEntries(int $productId): array;

    /**
     * Baselines for many products in one query.
     * @param int[] $productIds
     * @return array<int,array{regular:?int,sale:?int}> product id => baseline at $at
     */
    public function baselines(array $productIds, int $at): array;

    public function recordName(int $productId, string $title, string $normalized, int $at): bool;

    /** Mark the previous title abandoned at rename time (180-day window). */
    public function abandonName(int $productId, string $normalized, int $at): bool;

    /** @return array<int,array{product_id:int,title:string,normalized:string,abandoned_at:?int}> */
    public function recentNames(int $since): array;

    /**
     * Retention prune (fix round 2, seo-perf #6): delete price
     * entries older than $cutoff except the newest entry at or
     * before the cutoff per product (the baseline anchor must
     * survive), and name rows abandoned before $nameCutoff.
     * Returns total rows deleted.
     */
    public function pruneOlderThan(int $cutoff, int $nameCutoff): int;
}
