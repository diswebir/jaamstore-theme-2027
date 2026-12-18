<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * $wpdb implementation of IndexDb: prepared statements only,
 * explicit transaction per product write. Any failed query
 * rolls back and throws so IndexWriter can log + queue a retry
 * without failing the merchant's product save.
 */
final class IndexWpdb implements IndexDbSnapshot
{
    /** Catalog columns in write order (IndexSchema is the DDL truth). */
    private const COLUMNS = ['product_id', 'product_type', 'sku_norm', 'title_norm',
        'brand_key', 'brand_source', 'storage_mb_min', 'storage_mb_max',
        'ram_mb_min', 'ram_mb_max', 'price_min', 'price_max', 'can_order',
        'stock_status', 'visibility', 'has_image', 'total_sales',
        'average_rating', 'date_created_gmt', 'date_modified_gmt',
        'source_hash', 'index_version', 'indexed_at'];

    private object $wpdb;
    /** @var array<string,string> */
    private array $tables;

    public function __construct(?object $wpdb = null)
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($wpdb)) {
            throw new \RuntimeException('wpdb unavailable');
        }
        $this->wpdb = $wpdb;
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $this->tables = IndexSchema::tableNames(
            1 === preg_match('/^[A-Za-z0-9_]+$/', $prefix) ? $prefix : 'wp_');
    }

    public function rowMeta(int $productId): ?array
    {
        // Token/facet counts ride along: dedupe must not skip
        // when a child table was dropped+recreated empty under
        // an unchanged hash (live table-self-heal evidence).
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT source_hash, index_version,"
            . " (SELECT COUNT(*) FROM `{$this->tables['jaam_catalog_tokens']}`"
            . ' WHERE product_id = %d) AS token_count,'
            . " (SELECT COUNT(*) FROM `{$this->tables['jaam_catalog_facets']}`"
            . ' WHERE product_id = %d) AS facet_count'
            . " FROM `{$this->tables['jaam_catalog_index']}`"
            . ' WHERE product_id = %d',
            $productId, $productId, $productId), 'ARRAY_A');
        if (!is_array($row)) {
            return null;
        }
        return ['source_hash' => (string) $row['source_hash'],
            'index_version' => (int) $row['index_version'],
            'token_count' => (int) ($row['token_count'] ?? -1),
            'facet_count' => (int) ($row['facet_count'] ?? -1)];
    }

    public function writeProduct(array $row, array $tokens, array $facets): void
    {
        $id = (int) $row['product_id'];
        $this->query('START TRANSACTION');
        try {
            $values = [];
            $holders = [];
            foreach (self::COLUMNS as $column) {
                $value = $row[$column] ?? null;
                if (null === $value) {
                    $holders[] = 'NULL';
                } elseif (is_int($value) || is_bool($value)) {
                    $holders[] = '%d';
                    $values[] = (int) $value;
                } elseif (is_float($value)) {
                    $holders[] = '%f';
                    $values[] = $value;
                } else {
                    $holders[] = '%s';
                    $values[] = (string) $value;
                }
            }
            $updates = implode(', ', array_map(
                static fn (string $c): string => "`{$c}` = VALUES(`{$c}`)",
                array_diff(self::COLUMNS, ['product_id'])));
            $this->query($this->wpdb->prepare(
                "INSERT INTO `{$this->tables['jaam_catalog_index']}` (`"
                . implode('`, `', self::COLUMNS) . '`) VALUES ('
                . implode(', ', $holders) . ") ON DUPLICATE KEY UPDATE {$updates}",
                ...$values));
            $this->deleteChildren($id);
            $this->insertTokens($id, $tokens);
            $this->insertFacets($id, $facets);
            $this->query('COMMIT');
        } catch (\Throwable $e) {
            $this->wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    public function deleteProduct(int $productId): void
    {
        $this->query('START TRANSACTION');
        try {
            $this->deleteChildren($productId);
            $this->query($this->wpdb->prepare(
                "DELETE FROM `{$this->tables['jaam_catalog_index']}` WHERE product_id = %d",
                $productId));
            $this->query('COMMIT');
        } catch (\Throwable $e) {
            $this->wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    public function countRows(): int
    {
        return (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM `{$this->tables['jaam_catalog_index']}`");
    }

    public function idsAfter(int $cursor, int $limit): array
    {
        $ids = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT product_id FROM `{$this->tables['jaam_catalog_index']}`"
            . ' WHERE product_id > %d ORDER BY product_id ASC LIMIT %d',
            $cursor, max(1, $limit)));
        return array_map('intval', is_array($ids) ? $ids : []);
    }

    public function rowMetaMany(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids),
            static fn (int $i): bool => $i > 0));
        if ([] === $ids) {
            return [];
        }
        $holders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT product_id, source_hash, index_version"
            . " FROM `{$this->tables['jaam_catalog_index']}`"
            . " WHERE product_id IN ({$holders})", ...$ids), 'ARRAY_A');
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['product_id']] = [
                'source_hash' => (string) $row['source_hash'],
                'index_version' => (int) $row['index_version']];
        }
        return $out;
    }

    /**
     * Old-row snapshot for the IndexChange signal: catalog row
     * plus facet rows (brand/category scopes, facet signature).
     */
    public function rowSnapshot(int $productId): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            'SELECT ' . implode(', ', self::COLUMNS)
            . " FROM `{$this->tables['jaam_catalog_index']}`"
            . ' WHERE product_id = %d', $productId), 'ARRAY_A');
        if (!is_array($row)) {
            return null;
        }
        foreach (['product_id', 'storage_mb_min', 'storage_mb_max',
            'ram_mb_min', 'ram_mb_max', 'price_min', 'price_max',
            'can_order', 'has_image', 'total_sales', 'index_version']
            as $intColumn) {
            $row[$intColumn] = null === ($row[$intColumn] ?? null)
                ? null : (int) $row[$intColumn];
        }
        $row['average_rating'] = (float) ($row['average_rating'] ?? 0);
        $facets = $this->wpdb->get_results($this->wpdb->prepare(
            'SELECT facet_key, facet_value, facet_label'
            . " FROM `{$this->tables['jaam_catalog_facets']}`"
            . ' WHERE product_id = %d', $productId), 'ARRAY_A');
        return IndexChange::snapshot($row,
            is_array($facets) ? $facets : []);
    }

    private function deleteChildren(int $id): void
    {
        foreach (['jaam_catalog_tokens', 'jaam_catalog_facets'] as $suffix) {
            $this->query($this->wpdb->prepare(
                "DELETE FROM `{$this->tables[$suffix]}` WHERE product_id = %d", $id));
        }
    }

    /** @param list<array{token:string,token_type:string,weight:int}> $tokens */
    private function insertTokens(int $id, array $tokens): void
    {
        foreach (array_chunk($tokens, 100) as $chunk) {
            $holders = [];
            $values = [];
            foreach ($chunk as $token) {
                $holders[] = '(%d, %s, %s, %d)';
                array_push($values, $id, $token['token'], $token['token_type'],
                    max(0, min(255, (int) $token['weight'])));
            }
            $this->query($this->wpdb->prepare(
                "INSERT IGNORE INTO `{$this->tables['jaam_catalog_tokens']}`"
                . ' (product_id, token, token_type, weight) VALUES '
                . implode(', ', $holders), ...$values));
        }
    }

    /** @param list<array{facet_key:string,facet_value:string,facet_label:string,numeric_value:?int}> $facets */
    private function insertFacets(int $id, array $facets): void
    {
        foreach (array_chunk($facets, 100) as $chunk) {
            $holders = [];
            $values = [];
            foreach ($chunk as $facet) {
                $numeric = $facet['numeric_value'] ?? null;
                $holders[] = null === $numeric ? '(%d, %s, %s, %s, NULL)' : '(%d, %s, %s, %s, %d)';
                array_push($values, $id, $facet['facet_key'], $facet['facet_value'],
                    $facet['facet_label']);
                if (null !== $numeric) {
                    $values[] = (int) $numeric;
                }
            }
            $this->query($this->wpdb->prepare(
                "INSERT IGNORE INTO `{$this->tables['jaam_catalog_facets']}`"
                . ' (product_id, facet_key, facet_value, facet_label, numeric_value) VALUES '
                . implode(', ', $holders), ...$values));
        }
    }

    private function query(string $sql): void
    {
        if (false === $this->wpdb->query($sql)) {
            throw new \RuntimeException('catalog index query failed');
        }
    }
}
