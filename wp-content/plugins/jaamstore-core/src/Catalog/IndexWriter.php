<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/ProductSource.php';

/**
 * Transactional index writer with dedupe (JS-P3-T08, §3.6):
 * equal source_hash = zero writes in all three tables and no
 * cache-generation bump; a changed product is one transaction;
 * a non-indexable product (hidden/draft/private/trash) has its
 * row deleted. Indexing errors never fail the merchant's save:
 * they are logged and handed to the retry callback.
 *
 * Phase-3 fix round 1 (builder A):
 * - onChange carries an IndexChange (changed fields, old/new
 *   row snapshots, families, old∪new scopes) so builder B can
 *   invalidate the old brand/category domain and only the
 *   families that changed (audit architect A2). The legacy
 *   callable(int) shape is still honoured until B migrates.
 * - Removing a row that does not exist fires no signal.
 * - Brand warnings (unknown/ambiguous/invalid/conflicting) are
 *   persisted via BrandWarningStore instead of discarded
 *   (audit merchant م۱), and cleared when the brand resolves.
 */
final class IndexWriter
{
    /** @var null|callable(int,string):void */
    private $logger;
    /** @var null|callable(int):void */
    private $retry;
    /** @var null|callable(IndexChange|int):void */
    private $onChange;

    private bool $writing = false;

    /**
     * @param null|callable(int,string):void $logger (productId,event)
     * @param null|callable(int):void $retry schedule a later retry
     * @param null|callable(IndexChange):void $onChange after a real
     *        write/delete; legacy callable(int) still accepted
     */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        private IndexBuilder $builder = new IndexBuilder(),
        ?callable $logger = null,
        ?callable $retry = null,
        ?callable $onChange = null,
        private ?BrandWarningStore $brandWarnings = null,
    ) {
        $this->logger = $logger;
        $this->retry = $retry;
        $this->onChange = $onChange;
    }

    /**
     * Index one parent product.
     *
     * @param array<string,mixed> $config panel tab-5 config
     * @return 'written'|'skipped'|'deleted'|'missing'|'error'|'guarded'
     */
    public function indexProduct(int $productId, array $config = []): string
    {
        if ($this->writing) {
            return 'guarded'; // recursion guard (§3.6)
        }
        $this->writing = true;
        try {
            $product = ProductSource::fromSource(
                $this->source, $productId)?->toArray();
            if (null === $product) {
                $old = $this->snapshot($productId);
                if (null !== $old) {
                    $this->db->deleteProduct($productId);
                    $this->changed(IndexChange::between(
                        $productId, 'deleted', $old, null));
                }
                $this->syncBrandWarnings($productId, '', []);
                return 'missing';
            }
            $built = $this->builder->build($product, $config);
            if (null === $built) {
                $old = $this->snapshot($productId);
                if (null !== $old) {
                    $this->db->deleteProduct($productId);
                    $this->changed(IndexChange::between(
                        $productId, 'deleted', $old, null));
                }
                $this->syncBrandWarnings($productId, '', []);
                return 'deleted';
            }
            $this->syncBrandWarnings($productId,
                (string) ($product['title'] ?? ''),
                $this->brandWarningCodes($built),
                $built['row']['brand_key'] ?? null,
                $built['row']['brand_source'] ?? null);
            $existing = $this->db->rowMeta($productId);
            if (null !== $existing && $existing['source_hash'] === $built['hash']
                && $existing['index_version'] === IndexSchema::INDEX_VERSION
                && (int) ($existing['token_count'] ?? count($built['tokens']))
                    === count($built['tokens'])
                && (int) ($existing['facet_count'] ?? count($built['facets']))
                    === count($built['facets'])) {
                return 'skipped'; // dedupe: zero writes, no bump
            }
            $old = $this->snapshot($productId);
            $this->db->writeProduct($built['row'], $built['tokens'], $built['facets']);
            $this->changed(IndexChange::between($productId, 'written',
                $old, IndexChange::snapshot($built['row'], $built['facets'])));
            return 'written';
        } catch (\Throwable) {
            $this->log($productId, 'index_write_failed');
            if (null !== $this->retry) {
                try {
                    ($this->retry)($productId);
                } catch (\Throwable) {
                }
            }
            return 'error';
        } finally {
            $this->writing = false;
        }
    }

    /** Delete a product's index rows (trash/delete/hidden path). */
    public function removeProduct(int $productId): string
    {
        try {
            $old = $this->snapshot($productId);
            if (null === $old) {
                return 'deleted'; // no row: no write, no bump
            }
            $this->db->deleteProduct($productId);
            $this->syncBrandWarnings($productId, '', []);
            $this->changed(IndexChange::between(
                $productId, 'deleted', $old, null));
            return 'deleted';
        } catch (\Throwable) {
            $this->log($productId, 'index_delete_failed');
            return 'error';
        }
    }

    /** @return array<string,mixed>|null */
    private function snapshot(int $productId): ?array
    {
        return $this->db instanceof IndexDbSnapshot
            ? $this->db->rowSnapshot($productId) : null;
    }

    /**
     * Warning codes for the panel: builder warnings plus
     * unknown/ambiguous derived from the resolved brand.
     *
     * @param array<string,mixed> $built IndexBuilder result
     * @return list<string>
     */
    private function brandWarningCodes(array $built): array
    {
        $codes = array_values(array_map('strval',
            (array) ($built['warnings'] ?? [])));
        if (null === ($built['row']['brand_key'] ?? null)) {
            $codes[] = 'ambiguous' === ($built['row']['brand_source'] ?? null)
                ? 'ambiguous' : 'unknown';
        }
        return array_values(array_unique($codes));
    }

    /** @param list<string> $codes */
    private function syncBrandWarnings(
        int $productId,
        string $title,
        array $codes,
        ?string $brandKey = null,
        ?string $brandSource = null,
    ): void {
        if (null === $this->brandWarnings) {
            return;
        }
        try {
            $this->brandWarnings->sync($productId, $title, $codes,
                $brandKey, $brandSource);
        } catch (\Throwable) {
            $this->log($productId, 'brand_warning_store_failed');
        }
    }

    private function changed(IndexChange $change): void
    {
        if (null === $this->onChange) {
            return;
        }
        try {
            // Legacy callable(int) (current CatalogWiring) keeps
            // working until builder B migrates to IndexChange.
            if ($this->onChangeWantsInt()) {
                ($this->onChange)($change->productId);
            } else {
                ($this->onChange)($change);
            }
        } catch (\Throwable) {
        }
    }

    private function onChangeWantsInt(): bool
    {
        try {
            $reflection = $this->onChange instanceof \Closure
                ? new \ReflectionFunction($this->onChange)
                : new \ReflectionMethod(
                    $this->onChange[0] ?? $this->onChange,
                    is_array($this->onChange)
                        ? (string) $this->onChange[1] : '__invoke');
            $params = $reflection->getParameters();
            if ([] === $params) {
                return false;
            }
            $type = $params[0]->getType();
            return $type instanceof \ReflectionNamedType
                && 'int' === $type->getName();
        } catch (\Throwable) {
            return false;
        }
    }

    private function log(int $productId, string $event): void
    {
        if (null !== $this->logger) {
            try {
                ($this->logger)($productId, $event);
            } catch (\Throwable) {
            }
        }
    }
}
