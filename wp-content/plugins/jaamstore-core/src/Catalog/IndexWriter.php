<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Transactional index writer with dedupe (JS-P3-T08, §3.6):
 * equal source_hash = zero writes in all three tables and no
 * cache-generation bump; a changed product is one transaction;
 * a non-indexable product (hidden/draft/private/trash) has its
 * row deleted. Indexing errors never fail the merchant's save:
 * they are logged and handed to the retry callback.
 */
final class IndexWriter
{
    /** @var null|callable(int,string):void */
    private $logger;
    /** @var null|callable(int):void */
    private $retry;
    /** @var null|callable(int):void scoped cache-generation bump */
    private $onChange;
    private bool $writing = false;

    /**
     * @param null|callable(int,string):void $logger (productId,event)
     * @param null|callable(int):void $retry schedule a later retry
     * @param null|callable(int):void $onChange after a real write/delete
     */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        private IndexBuilder $builder = new IndexBuilder(),
        ?callable $logger = null,
        ?callable $retry = null,
        ?callable $onChange = null,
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
            $product = $this->source->product($productId);
            if (null === $product) {
                $this->db->deleteProduct($productId);
                $this->changed($productId);
                return 'missing';
            }
            $built = $this->builder->build($product, $config);
            if (null === $built) {
                if (null !== $this->db->rowMeta($productId)) {
                    $this->db->deleteProduct($productId);
                    $this->changed($productId);
                }
                return 'deleted';
            }
            $existing = $this->db->rowMeta($productId);
            if (null !== $existing && $existing['source_hash'] === $built['hash']
                && $existing['index_version'] === IndexSchema::INDEX_VERSION) {
                return 'skipped'; // dedupe: zero writes
            }
            $this->db->writeProduct($built['row'], $built['tokens'], $built['facets']);
            $this->changed($productId);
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
            $this->db->deleteProduct($productId);
            $this->changed($productId);
            return 'deleted';
        } catch (\Throwable) {
            $this->log($productId, 'index_delete_failed');
            return 'error';
        }
    }

    private function changed(int $productId): void
    {
        if (null !== $this->onChange) {
            try {
                ($this->onChange)($productId);
            } catch (\Throwable) {
            }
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
