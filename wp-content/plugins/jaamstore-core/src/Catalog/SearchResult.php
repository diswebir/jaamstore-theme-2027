<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Typed context=search result (fix round 2, architect A5):
 * suggestion ids + matched category/brand rows, instead of
 * the magic result array. Suggestion rows are the matched
 * input shape RestDtoProvider turns into DTOs.
 */
final class SearchResult
{
    /**
     * @param list<int> $ids
     * @param list<array{id:int,label:string,count:int}> $categoryMatches
     * @param list<array{key:string,label:string,count:int,source:?string}> $brandMatches
     */
    public function __construct(
        public readonly array $ids = [],
        public readonly int $total = 0,
        public readonly array $categoryMatches = [],
        public readonly array $brandMatches = [],
    ) {
    }

    /** @param array<string,mixed> $result legacy result shape */
    public static function fromArray(array $result): self
    {
        $suggestions = (array) ($result['suggestions'] ?? []);
        return new self(
            ids: array_values(array_map(
                'intval', (array) ($result['ids'] ?? []))),
            total: (int) ($result['total'] ?? 0),
            categoryMatches: array_values(
                (array) ($suggestions['categories'] ?? [])),
            brandMatches: array_values(
                (array) ($suggestions['brands'] ?? [])),
        );
    }

    /** @return array<string,mixed> legacy result shape */
    public function toArray(): array
    {
        return [
            'ids' => $this->ids,
            'total' => $this->total,
            'suggestions' => [
                'categories' => $this->categoryMatches,
                'brands' => $this->brandMatches,
            ],
        ];
    }
}
