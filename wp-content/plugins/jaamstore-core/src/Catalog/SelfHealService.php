<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/ProductSource.php';

/**
 * Self-heal on read — the single governing behaviour (00/04 §2,
 * JS-P3-T14): a published product with no index row or a stale
 * index_version is served in the SAME response with a live DTO
 * from the same adapter, and a single-product index is
 * scheduled so the next response comes from the index. It is
 * never invisible until reconcile. Index-based lists (sitemap,
 * ItemList, facet counts) read rows only, so the product joins
 * those after the scheduled index lands.
 */
final class SelfHealService
{
    /** @var callable(int):void record pending id + schedule (args stay []) */
    private $scheduleSingle;

    /** @param callable(int):void $scheduleSingle */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        private DtoProductAdapter $adapter,
        callable $scheduleSingle,
    ) {
        $this->scheduleSingle = $scheduleSingle;
    }

    /** True when the row is missing or from an older index version. */
    public function needsHeal(int $productId): bool
    {
        $meta = $this->db->rowMeta($productId);
        return null === $meta || $meta['index_version'] !== IndexSchema::INDEX_VERSION;
    }

    /**
     * Batch heal check in ONE rowMetaMany query (fix round 1:
     * no per-card rowMeta in the DTO loop).
     *
     * @param list<int> $productIds
     * @return list<int> ids needing a single-product index
     */
    public function needsHealMany(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }
        $meta = $this->db->rowMetaMany($productIds);
        $out = [];
        foreach ($productIds as $id) {
            $row = $meta[(int) $id] ?? null;
            if (null === $row
                || $row['index_version'] !== IndexSchema::INDEX_VERSION) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    /**
     * Batch live cards (fix round 1): one rowMetaMany for the
     * whole page, products from the injected batch loader when
     * given (prime caches in bulk; light card source), else the
     * single-product source as fallback. Missing/stale rows are
     * scheduled exactly like liveCard().
     *
     * @param list<int> $productIds
     * @param array<string, mixed> $config
     * @param null|callable(list<int>): array<int, array<string, mixed>> $batchProducts
     * @return array<int, DtoProductCard>
     */
    public function liveCards(
        array $productIds,
        array $config = [],
        ?callable $batchProducts = null
    ): array {
        $out = [];
        foreach ($this->liveProducts($productIds, $batchProducts) as $id => $product) {
            $out[$id] = $this->adapter->card($product, $config);
        }
        return $out;
    }

    /**
     * Batch live summaries; same batching as liveCards().
     *
     * @param list<int> $productIds
     * @param array<string, mixed> $config
     * @param null|callable(list<int>): array<int, array<string, mixed>> $batchProducts
     * @return array<int, DtoProductSummary>
     */
    public function liveSummaries(
        array $productIds,
        array $config = [],
        ?callable $batchProducts = null
    ): array {
        $out = [];
        foreach ($this->liveProducts($productIds, $batchProducts) as $id => $product) {
            $out[$id] = $this->adapter->summary($product, $config);
        }
        return $out;
    }

    /**
     * Indexable live products for a page, heal-scheduled in batch.
     *
     * @param list<int> $productIds
     * @param null|callable(list<int>): array<int, array<string, mixed>> $batchProducts
     * @return array<int, array<string, mixed>>
     */
    private function liveProducts(array $productIds, ?callable $batchProducts): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if ([] === $ids) {
            return [];
        }
        $products = null !== $batchProducts
            ? (array) $batchProducts($ids) : [];
        $out = [];
        $indexable = [];
        foreach ($ids as $id) {
            $product = $products[$id] ?? null;
            if (null === $product && null === $batchProducts) {
                $product = ProductSource::fromSource(
                    $this->source, $id)?->toArray();
            }
            if (!is_array($product) || !IndexBuilder::isIndexable($product)) {
                continue;
            }
            $out[$id] = $product;
            $indexable[] = $id;
        }
        foreach ($this->needsHealMany($indexable) as $id) {
            ($this->scheduleSingle)($id);
        }
        return $out;
    }

    /**
     * Live card DTO for a possibly-unindexed product; schedules
     * the single index when the row is missing/stale. Returns
     * null for missing/non-indexable products (hidden, draft,
     * private, trash never enter any list).
     *
     * @param array<string,mixed> $config
     */
    public function liveCard(int $productId, array $config = []): ?DtoProductCard
    {
        $product = ProductSource::fromSource(
                $this->source, $productId)?->toArray();
        if (null === $product || !IndexBuilder::isIndexable($product)) {
            return null;
        }
        if ($this->needsHeal($productId)) {
            ($this->scheduleSingle)($productId);
        }
        return $this->adapter->card($product, $config);
    }

    /**
     * Empty-table trigger (§3.7/§3.9): tables empty while
     * published products exist => caller starts a backfill.
     */
    public function tablesEmptyWithProducts(): bool
    {
        return 0 === $this->db->countRows() && $this->source->publishedCount() > 0;
    }
}
