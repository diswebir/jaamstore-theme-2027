<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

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
     * Live card DTO for a possibly-unindexed product; schedules
     * the single index when the row is missing/stale. Returns
     * null for missing/non-indexable products (hidden, draft,
     * private, trash never enter any list).
     *
     * @param array<string,mixed> $config
     */
    public function liveCard(int $productId, array $config = []): ?DtoProductCard
    {
        $product = $this->source->product($productId);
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
