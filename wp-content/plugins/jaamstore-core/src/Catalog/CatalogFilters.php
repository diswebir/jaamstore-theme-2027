<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Typed catalog filter set (fix round 2, architect A5): the
 * normalized QueryParams filters as a readonly object.
 * withoutGroup() is the SINGLE exclude-own implementation
 * (§3.4) — production SQL/cache paths and the in-memory
 * oracle all delegate here, so production code no longer
 * depends on the in-memory oracle (architect A8).
 */
final class CatalogFilters
{
    /**
     * @param list<string> $brand brand_keys
     * @param list<int> $storage MB values
     * @param list<int> $ram MB values
     * @param list<string> $color color keys
     * @param array<string, list<string>> $attrs extra attr slug => term slugs
     */
    public function __construct(
        public readonly array $brand = [],
        public readonly ?string $categorySlug = null,
        public readonly ?int $categoryId = null,
        public readonly array $storage = [],
        public readonly array $ram = [],
        public readonly array $color = [],
        public readonly array $attrs = [],
        public readonly ?int $minPrice = null,
        public readonly ?int $maxPrice = null,
        public readonly bool $inStock = false,
        public readonly bool $inquiry = false,
    ) {
    }

    /** @param array<string,mixed> $filters QueryParams shape */
    public static function fromArray(array $filters): self
    {
        $strList = static fn (string $k): array => array_values(
            array_map('strval', (array) ($filters[$k] ?? [])));
        $intList = static fn (string $k): array => array_values(
            array_map('intval', (array) ($filters[$k] ?? [])));
        $attrs = [];
        foreach ((array) ($filters['attrs'] ?? []) as $slug => $values) {
            $attrs[(string) $slug] = array_values(
                array_map('strval', (array) $values));
        }
        return new self(
            brand: $strList('brand'),
            categorySlug: isset($filters['category_slug'])
                ? (string) $filters['category_slug'] : null,
            categoryId: isset($filters['category_id'])
                ? (int) $filters['category_id'] : null,
            storage: $intList('storage'),
            ram: $intList('ram'),
            color: $strList('color'),
            attrs: $attrs,
            minPrice: isset($filters['min_price'])
                ? (int) $filters['min_price'] : null,
            maxPrice: isset($filters['max_price'])
                ? (int) $filters['max_price'] : null,
            inStock: !empty($filters['in_stock']),
            inquiry: !empty($filters['inquiry']),
        );
    }

    /** @return array<string,mixed> QueryParams filter shape */
    public function toArray(): array
    {
        return [
            'brand' => $this->brand,
            'category_slug' => $this->categorySlug,
            'category_id' => $this->categoryId,
            'storage' => $this->storage,
            'ram' => $this->ram,
            'color' => $this->color,
            'attrs' => $this->attrs,
            'min_price' => $this->minPrice,
            'max_price' => $this->maxPrice,
            'in_stock' => $this->inStock,
            'inquiry' => $this->inquiry,
        ];
    }

    /**
     * Filters with one facet group's own filter removed
     * (exclude-own counts, §3.4). Unknown group = unchanged.
     */
    public function withoutGroup(string $facetKey): self
    {
        $f = $this->toArray();
        switch ($facetKey) {
            case 'brand':
                $f['brand'] = [];
                break;
            case 'category':
                $f['category_id'] = null;
                $f['category_slug'] = null;
                break;
            case 'storage':
            case 'ram':
            case 'color':
                $f[$facetKey] = [];
                break;
            case 'inquiry':
                $f['inquiry'] = false;
                break;
            default:
                if (str_starts_with($facetKey, 'attr:')) {
                    unset($f['attrs'][substr($facetKey, 5)]);
                }
        }
        return self::fromArray($f);
    }

    /** Any active filter (ids-combination rule, §5.0). */
    public function hasFilters(): bool
    {
        return [] !== $this->brand || null !== $this->categoryId
            || [] !== $this->storage || [] !== $this->ram
            || [] !== $this->color || [] !== $this->attrs
            || null !== $this->minPrice || null !== $this->maxPrice
            || $this->inStock || $this->inquiry;
    }
}
