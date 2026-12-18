<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * In-memory IndexDb (same precedent as Pricing InMemory stores):
 * unit tests and failure injection without a live WP. Writes
 * are staged then swapped, so an injected mid-write failure
 * leaves the previous healthy row untouched (rollback proof).
 */
final class IndexInMemoryDb implements IndexDbSnapshot
{
    /** @var array<int,array<string,mixed>> */
    public array $rows = [];
    /** @var array<int,list<array<string,mixed>>> */
    public array $tokens = [];
    /** @var array<int,list<array<string,mixed>>> */
    public array $facets = [];
    public int $writes = 0;
    public int $deletes = 0;
    /** Throw after staging this many writes (0 = never). */
    public int $failOnWrite = 0;

    public function rowMeta(int $productId): ?array
    {
        if (!isset($this->rows[$productId])) {
            return null;
        }
        return ['source_hash' => (string) $this->rows[$productId]['source_hash'],
            'index_version' => (int) $this->rows[$productId]['index_version'],
            'token_count' => count($this->tokens[$productId] ?? []),
            'facet_count' => count($this->facets[$productId] ?? [])];
    }

    public function writeProduct(array $row, array $tokens, array $facets): void
    {
        $this->writes++;
        if ($this->failOnWrite === $this->writes) {
            throw new \RuntimeException('injected index write failure');
        }
        $id = (int) $row['product_id'];
        $this->rows[$id] = $row;
        $this->tokens[$id] = array_values($tokens);
        $this->facets[$id] = array_values($facets);
    }

    public function deleteProduct(int $productId): void
    {
        $this->deletes++;
        unset($this->rows[$productId], $this->tokens[$productId], $this->facets[$productId]);
    }

    public function countRows(): int
    {
        return count($this->rows);
    }

    public function idsAfter(int $cursor, int $limit): array
    {
        $ids = array_values(array_filter(array_keys($this->rows),
            static fn (int $id): bool => $id > $cursor));
        sort($ids);
        return array_slice($ids, 0, max(1, $limit));
    }

    public function rowMetaMany(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $meta = $this->rowMeta((int) $id);
            if (null !== $meta) {
                $out[(int) $id] = $meta;
            }
        }
        return $out;
    }

    public function rowSnapshot(int $productId): ?array
    {
        if (!isset($this->rows[$productId])) {
            return null;
        }
        return IndexChange::snapshot($this->rows[$productId],
            $this->facets[$productId] ?? []);
    }
}
