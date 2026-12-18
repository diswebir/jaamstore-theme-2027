<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * DTO supply seam for the catalog REST endpoint. Builder A owns
 * ProductAdapter (phase 3 step 1 §3.1) building the governing
 * 00/04 §4 DTOs; builder B only consumes them here, keyed by
 * product id, batch-loaded (no N+1, §3.7). The endpoint re-asserts
 * the inquiry-price invariant on every DTO it emits, so a provider
 * bug cannot leak an inquiry price through this surface.
 */
interface RestDtoProvider
{
    /**
     * ProductSummaryDTO (00/04 §4) per id, for context=search.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> id => DTO
     */
    public function summaries(array $ids): array;

    /**
     * ProductCardDTO (00/04 §4) per id, for context=catalog.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> id => DTO
     */
    public function cards(array $ids): array;

    /**
     * CategoryDTO suggestions from matched category ids+counts.
     *
     * @param list<array{id: int, label: string, count: int}> $matched
     * @return list<array<string, mixed>>
     */
    public function categorySuggestions(array $matched): array;

    /**
     * BrandDTO suggestions from matched brands. `count` is the
     * governing GLOBAL visible+catalog count and `source` the
     * real indexed source (null = unknown, suggestion dropped;
     * never invented).
     *
     * @param list<array{key: string, label: string, count: int,
     *                   source: ?string}> $matched
     * @return list<array<string, mixed>>
     */
    public function brandSuggestions(array $matched): array;
}
