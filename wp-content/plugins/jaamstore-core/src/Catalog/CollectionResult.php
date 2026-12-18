<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Typed context=catalog result (fix round 2, architect A5):
 * page ids + facets + chips, instead of the magic result
 * array. Facet/chip rows keep their governing DTO shapes
 * (00/04 §4 FacetDTO/ChipDTO) as docblock-typed lists.
 */
final class CollectionResult
{
    /**
     * @param list<int> $ids page product ids, result order
     * @param list<array<string,mixed>> $facets FacetDTO rows
     * @param list<array{facet_key:string,value:string,label:string}> $chips
     * @param list<int> $missing requested ids not found
     */
    public function __construct(
        public readonly array $ids = [],
        public readonly int $total = 0,
        public readonly int $page = 1,
        public readonly int $perPage = 24,
        public readonly int $totalPages = 0,
        public readonly string $sort = 'popularity',
        public readonly array $facets = [],
        public readonly array $chips = [],
        public readonly array $missing = [],
    ) {
    }

    /** @param array<string,mixed> $result legacy result shape */
    public static function fromArray(array $result): self
    {
        return new self(
            ids: array_values(array_map(
                'intval', (array) ($result['ids'] ?? []))),
            total: (int) ($result['total'] ?? 0),
            page: (int) ($result['page'] ?? 1),
            perPage: (int) ($result['per_page'] ?? 24),
            totalPages: (int) ($result['total_pages'] ?? 0),
            sort: (string) ($result['sort'] ?? 'popularity'),
            facets: array_values((array) ($result['facets'] ?? [])),
            chips: array_values((array) ($result['chips'] ?? [])),
            missing: array_values(array_map(
                'intval', (array) ($result['missing'] ?? []))),
        );
    }

    /** @return array<string,mixed> legacy result shape */
    public function toArray(): array
    {
        return [
            'ids' => $this->ids,
            'total' => $this->total,
            'page' => $this->page,
            'per_page' => $this->perPage,
            'total_pages' => $this->totalPages,
            'sort' => $this->sort,
            'facets' => $this->facets,
            'chips' => $this->chips,
            'missing' => $this->missing,
        ];
    }
}
