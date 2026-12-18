<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Typed product-source boundary (fix round 2, architect A5):
 * the readonly object IndexSource consumers receive instead of
 * the magic product array. Field semantics are exactly the
 * IndexSource shape documented there; nested term/image/
 * variation rows stay typed-by-docblock lists (their own DTOs
 * are built by DtoProductAdapter). Unknown extra keys are
 * preserved losslessly in $extra so toArray() round-trips the
 * legacy row byte-for-byte in content — the array form remains
 * only as the serialization edge for IndexBuilder/adapter
 * internals, never as the seam contract.
 */
final class ProductSource
{
    /**
     * @param array<string,mixed>|null $image
     * @param list<array<string,mixed>> $gallery
     * @param list<array<string,mixed>> $categories
     * @param list<array<string,mixed>> $attributes
     * @param list<array<string,mixed>> $brandTerms
     * @param array<string,mixed>|null $manualBrand
     * @param list<string> $includedItems
     * @param list<array{label:string,value:string}> $keyFeatures
     * @param list<array<string,mixed>> $variations
     * @param array<string,mixed> $extra unknown keys, preserved
     */
    public function __construct(
        public readonly int $id,
        public readonly string $slug = '',
        public readonly string $url = '',
        public readonly string $title = '',
        public readonly ?string $shortName = null,
        public readonly string $type = 'simple',
        public readonly string $status = '',
        public readonly string $visibility = 'visible',
        public readonly string $sku = '',
        public readonly ?int $price = null,
        public readonly ?int $regularPrice = null,
        public readonly string $stockStatus = '',
        public readonly bool $inquiry = false,
        public readonly ?bool $purchasable = null,
        public readonly ?array $image = null,
        public readonly array $gallery = [],
        public readonly ?float $ratingAvg = null,
        public readonly int $ratingCount = 0,
        public readonly int $totalSales = 0,
        public readonly string $dateCreatedGmt = '',
        public readonly string $dateModifiedGmt = '',
        public readonly array $categories = [],
        public readonly array $attributes = [],
        public readonly array $brandTerms = [],
        public readonly ?array $manualBrand = null,
        public readonly mixed $colorsMeta = null,
        public readonly mixed $specsMeta = null,
        public readonly string $warranty = '',
        public readonly array $includedItems = [],
        public readonly array $keyFeatures = [],
        public readonly ?bool $isNew = null,
        public readonly ?bool $isBestseller = null,
        public readonly array $variations = [],
        public readonly array $extra = [],
    ) {
    }

    /** @param array<string,mixed> $row IndexSource product shape */
    public static function fromArray(array $row): self
    {
        $known = [
            'id', 'slug', 'url', 'title', 'short_name', 'type',
            'status', 'visibility', 'sku', 'price',
            'regular_price', 'stock_status', 'inquiry',
            'purchasable', 'image', 'gallery', 'rating_avg',
            'rating_count', 'total_sales', 'date_created_gmt',
            'date_modified_gmt', 'categories', 'attributes',
            'brand_terms', 'manual_brand', 'colors_meta',
            'specs_meta', 'warranty', 'included_items',
            'key_features', 'is_new', 'is_bestseller',
            'variations',
        ];
        $extra = array_diff_key($row, array_flip($known));
        $str = static fn (string $k): string =>
            is_scalar($row[$k] ?? null) ? (string) $row[$k] : '';
        $intOrNull = static fn (string $k): ?int =>
            isset($row[$k]) && is_numeric($row[$k])
                ? (int) $row[$k] : null;
        $list = static fn (string $k): array =>
            is_array($row[$k] ?? null)
                ? array_values($row[$k]) : [];
        return new self(
            id: (int) ($row['id'] ?? 0),
            slug: $str('slug'),
            url: $str('url'),
            title: $str('title'),
            shortName: isset($row['short_name'])
                && is_scalar($row['short_name'])
                ? (string) $row['short_name'] : null,
            type: '' !== $str('type') ? $str('type') : 'simple',
            status: $str('status'),
            visibility: '' !== $str('visibility')
                ? $str('visibility') : 'visible',
            sku: $str('sku'),
            price: $intOrNull('price'),
            regularPrice: $intOrNull('regular_price'),
            stockStatus: $str('stock_status'),
            inquiry: !empty($row['inquiry']),
            purchasable: array_key_exists('purchasable', $row)
                ? (bool) $row['purchasable'] : null,
            image: is_array($row['image'] ?? null)
                ? $row['image'] : null,
            gallery: $list('gallery'),
            ratingAvg: isset($row['rating_avg'])
                && is_numeric($row['rating_avg'])
                ? (float) $row['rating_avg'] : null,
            ratingCount: (int) ($row['rating_count'] ?? 0),
            totalSales: (int) ($row['total_sales'] ?? 0),
            dateCreatedGmt: $str('date_created_gmt'),
            dateModifiedGmt: $str('date_modified_gmt'),
            categories: $list('categories'),
            attributes: $list('attributes'),
            brandTerms: $list('brand_terms'),
            manualBrand: is_array($row['manual_brand'] ?? null)
                ? $row['manual_brand'] : null,
            colorsMeta: $row['colors_meta'] ?? null,
            specsMeta: $row['specs_meta'] ?? null,
            warranty: $str('warranty'),
            includedItems: array_map(
                'strval', $list('included_items')),
            keyFeatures: $list('key_features'),
            isNew: array_key_exists('is_new', $row)
                ? (bool) $row['is_new'] : null,
            isBestseller: array_key_exists('is_bestseller', $row)
                ? (bool) $row['is_bestseller'] : null,
            variations: $list('variations'),
            extra: $extra,
        );
    }

    /**
     * Typed read through any IndexSource: the typed seam when
     * the source offers it, otherwise wrap its legacy row once
     * at the boundary (test fakes keep working unchanged).
     */
    public static function fromSource(
        IndexSource $source,
        int $productId
    ): ?self {
        if ($source instanceof TypedIndexSource) {
            return $source->productSource($productId);
        }
        $row = $source->product($productId);
        return null === $row ? null : self::fromArray($row);
    }

    /** @return array<string,mixed> legacy IndexSource shape */
    public function toArray(): array
    {
        $row = [
            'id' => $this->id,
            'slug' => $this->slug,
            'url' => $this->url,
            'title' => $this->title,
            'short_name' => $this->shortName,
            'type' => $this->type,
            'status' => $this->status,
            'visibility' => $this->visibility,
            'sku' => $this->sku,
            'price' => $this->price,
            'regular_price' => $this->regularPrice,
            'stock_status' => $this->stockStatus,
            'inquiry' => $this->inquiry,
            'image' => $this->image,
            'gallery' => $this->gallery,
            'rating_avg' => $this->ratingAvg,
            'rating_count' => $this->ratingCount,
            'total_sales' => $this->totalSales,
            'date_created_gmt' => $this->dateCreatedGmt,
            'date_modified_gmt' => $this->dateModifiedGmt,
            'categories' => $this->categories,
            'attributes' => $this->attributes,
            'brand_terms' => $this->brandTerms,
            'manual_brand' => $this->manualBrand,
            'colors_meta' => $this->colorsMeta,
            'specs_meta' => $this->specsMeta,
            'warranty' => $this->warranty,
            'included_items' => $this->includedItems,
            'key_features' => $this->keyFeatures,
            'variations' => $this->variations,
        ];
        if (null !== $this->purchasable) {
            $row['purchasable'] = $this->purchasable;
        }
        if (null !== $this->isNew) {
            $row['is_new'] = $this->isNew;
        }
        if (null !== $this->isBestseller) {
            $row['is_bestseller'] = $this->isBestseller;
        }
        return array_merge($row, $this->extra);
    }
}
