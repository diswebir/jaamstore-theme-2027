<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Index change signal (phase-3 fix round 1, builder A; audit
 * architect A2 / QA T27): everything scoped cache invalidation
 * (builder B) needs, carried by the write itself instead of
 * being re-read from the index after the fact — the old
 * onChange(int $productId) signature structurally lost the old
 * brand/category scopes and the changed family, so a moved or
 * deleted product never invalidated its old domain.
 *
 * Contract for builder B:
 * - $action: 'written' | 'deleted' (row removed: hidden, draft,
 *   trash, missing product). No signal fires for a dedupe skip
 *   or for removing a row that did not exist.
 * - $changedFields: subset of brand|categories|visibility|
 *   price|stock|title|sku|image|sales|rating|storage|ram|
 *   facets|type|tokens. Created/deleted rows report every
 *   field present in the surviving snapshot.
 * - $oldRow/$newRow: snapshots (null on create/delete) with
 *   product_id, brand_key, brand_source, category_ids (with
 *   ancestors), visibility, price_min, price_max, can_order,
 *   stock_status, title_norm, sku_norm, has_image, total_sales,
 *   average_rating, storage_mb_min/max, ram_mb_min/max,
 *   product_type, facets (list of "key|value|label").
 * - $families: cache families that actually changed, subset of
 *   count|price|search in that order, using builder B's §3.4
 *   field->family mapping (CacheCatalog::FIELD_FAMILIES) so
 *   both sides derive the same families: price/sales/rating/
 *   image (price-sorted lists) are [price] — a price-only
 *   change never burns count facets without a price range;
 *   title/sku/tokens are [search]; stock is [count]; brand,
 *   categories, facets, storage, ram are [count, search];
 *   visibility, type and create/delete are all three. B may
 *   consume $families directly or re-derive from
 *   $changedFields; the results are identical.
 * - $scopes: 'all' plus brand:{key} and category:{term_id} for
 *   the UNION of old and new rows, so the old domain is
 *   invalidated on a move/delete/hide.
 * B bumps generations for $scopes x $families. The legacy
 * callable(int) onChange shape is still honoured by
 * IndexWriter until B migrates to callable(IndexChange).
 */
final class IndexChange
{
    /**
     * @param list<string> $changedFields
     * @param array<string,mixed>|null $oldRow
     * @param array<string,mixed>|null $newRow
     * @param list<string> $families
     * @param list<string> $scopes
     */
    public function __construct(
        public readonly int $productId,
        public readonly string $action,
        public readonly array $changedFields,
        public readonly ?array $oldRow,
        public readonly ?array $newRow,
        public readonly array $families,
        public readonly array $scopes,
    ) {
    }

    /**
     * Build the signal from old/new snapshots (either may be
     * null for create/delete).
     *
     * @param array<string,mixed>|null $oldRow
     * @param array<string,mixed>|null $newRow
     */
    public static function between(
        int $productId,
        string $action,
        ?array $oldRow,
        ?array $newRow,
    ): self {
        $fields = self::changedFields($oldRow, $newRow);
        return new self(
            $productId,
            $action,
            $fields,
            $oldRow,
            $newRow,
            self::familiesFor($fields, null === $oldRow || null === $newRow),
            self::scopesFor($oldRow, $newRow),
        );
    }

    /**
     * Snapshot shape shared by IndexInMemoryDb/IndexWpdb and
     * the writer's new-row snapshot.
     *
     * @param array<string,mixed> $row catalog row (IndexBuilder shape)
     * @param list<array{facet_key:string,facet_value:string,facet_label:string}> $facets
     * @return array<string,mixed>
     */
    public static function snapshot(array $row, array $facets): array
    {
        $categoryIds = [];
        $facetSignature = [];
        foreach ($facets as $facet) {
            $facetSignature[] = ($facet['facet_key'] ?? '') . '|'
                . ($facet['facet_value'] ?? '') . '|'
                . ($facet['facet_label'] ?? '');
            if ('category' === ($facet['facet_key'] ?? '')) {
                $categoryIds[] = (int) ($facet['facet_value'] ?? 0);
            }
        }
        sort($categoryIds);
        sort($facetSignature);
        return [
            'product_id' => (int) ($row['product_id'] ?? 0),
            'product_type' => (string) ($row['product_type'] ?? 'simple'),
            'brand_key' => $row['brand_key'] ?? null,
            'brand_source' => $row['brand_source'] ?? null,
            'category_ids' => array_values(array_filter($categoryIds)),
            'visibility' => (string) ($row['visibility'] ?? 'visible'),
            'price_min' => $row['price_min'] ?? null,
            'price_max' => $row['price_max'] ?? null,
            'can_order' => (int) ($row['can_order'] ?? 0),
            'stock_status' => (string) ($row['stock_status'] ?? ''),
            'title_norm' => (string) ($row['title_norm'] ?? ''),
            'sku_norm' => $row['sku_norm'] ?? null,
            'has_image' => (int) ($row['has_image'] ?? 0),
            'total_sales' => (int) ($row['total_sales'] ?? 0),
            'average_rating' => (float) ($row['average_rating'] ?? 0),
            'storage_mb_min' => $row['storage_mb_min'] ?? null,
            'storage_mb_max' => $row['storage_mb_max'] ?? null,
            'ram_mb_min' => $row['ram_mb_min'] ?? null,
            'ram_mb_max' => $row['ram_mb_max'] ?? null,
            'facets' => $facetSignature,
        ];
    }

    /**
     * @param array<string,mixed>|null $old
     * @param array<string,mixed>|null $new
     * @return list<string>
     */
    private static function changedFields(?array $old, ?array $new): array
    {
        $map = [
            'brand' => ['brand_key', 'brand_source'],
            'categories' => ['category_ids'],
            'visibility' => ['visibility'],
            'price' => ['price_min', 'price_max'],
            'stock' => ['can_order', 'stock_status'],
            'title' => ['title_norm'],
            'sku' => ['sku_norm'],
            'image' => ['has_image'],
            'sales' => ['total_sales'],
            'rating' => ['average_rating'],
            'storage' => ['storage_mb_min', 'storage_mb_max'],
            'ram' => ['ram_mb_min', 'ram_mb_max'],
            'facets' => ['facets'],
            'type' => ['product_type'],
        ];
        if (null === $old || null === $new) {
            return array_keys($map);
        }
        $fields = [];
        foreach ($map as $field => $keys) {
            foreach ($keys as $key) {
                if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                    $fields[] = $field;
                    break;
                }
            }
        }
        // Hash changed but no snapshot field did (token-only
        // change, e.g. alias table): search must still refresh.
        return [] === $fields ? ['tokens'] : $fields;
    }

    /**
     * @param list<string> $fields
     * @return list<string> subset of count|price|search, in order
     */
    private static function familiesFor(array $fields, bool $createdOrDeleted): array
    {
        if ($createdOrDeleted) {
            return ['count', 'price', 'search'];
        }
        // Builder B's governing §3.4 mapping
        // (CacheCatalog::FIELD_FAMILIES), same result both sides.
        $map = [
            'price' => ['price'], 'sales' => ['price'],
            'rating' => ['price'], 'image' => ['price'],
            'title' => ['search'], 'sku' => ['search'],
            'tokens' => ['search'],
            'stock' => ['count'],
            'brand' => ['count', 'search'],
            'categories' => ['count', 'search'],
            'facets' => ['count', 'search'],
            'storage' => ['count', 'search'],
            'ram' => ['count', 'search'],
            'visibility' => ['count', 'price', 'search'],
            'type' => ['count', 'price', 'search'],
        ];
        $families = ['count' => false, 'price' => false, 'search' => false];
        foreach ($fields as $field) {
            foreach ($map[$field] ?? ['count', 'price', 'search'] as $family) {
                $families[$family] = true;
            }
        }
        return array_keys(array_filter($families));
    }

    /**
     * @param array<string,mixed>|null $old
     * @param array<string,mixed>|null $new
     * @return list<string>
     */
    private static function scopesFor(?array $old, ?array $new): array
    {
        $scopes = ['all' => true];
        foreach ([$old, $new] as $row) {
            if (null === $row) {
                continue;
            }
            $brand = (string) ($row['brand_key'] ?? '');
            if ('' !== $brand) {
                $scopes['brand:' . $brand] = true;
            }
            foreach ((array) ($row['category_ids'] ?? []) as $termId) {
                if ((int) $termId > 0) {
                    $scopes['category:' . (int) $termId] = true;
                }
            }
        }
        return array_keys($scopes);
    }
}
