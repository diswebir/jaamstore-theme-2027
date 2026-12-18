<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Read contract over builder A's three typed index tables
 * (phase 3 step 1 §3.2): jaam_catalog_index / _tokens / _facets,
 * all with the real site prefix. This is the ONLY index interface
 * builder B depends on; builder A owns writing those tables.
 *
 * Row shape returned everywhere (catalog index columns + score):
 *   product_id:int, brand_key:?string, price_min:?int,
 *   can_order:int, has_image:int, total_sales:int,
 *   date_created_gmt:string, visibility:string,
 *   sku_norm:?string, title_norm:string, score:int
 * Hidden/draft/private products have NO index row (§3.2), so no
 * reader can ever return them; visibility filtering here only
 * separates catalog-only from search-only (§3.3/00-04 §5.0):
 *   context=search  -> visibility IN (visible, search)
 *   context=catalog -> visibility IN (visible, catalog)
 *
 * Filters shape is QueryParams::emptyFilters() normalized output.
 * Filter algebra: OR inside one facet, AND between facets (§3.3).
 */
interface QueryIndexReader
{
    /**
     * Matching rows for one page plus the full match count.
     *
     * @param list<string> $tokens canonical query tokens ([] = no search)
     * @param bool $orMode false = AND (all tokens), true = OR fallback
     * @param string $sort relevance|popularity|date|price|price-desc
     * @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function candidates(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $sort,
        int $limit,
        int $offset
    ): array;

    /**
     * Exclude-own facet counts for ONE group (§3.4): counts are
     * computed with every active filter except this group's own.
     *
     * @param array<string, mixed> $filters
     * @param list<string> $tokens
     * @return list<array{facet_value: string, facet_label: string,
     *                    numeric_value: ?int, count: int}>
     */
    public function facetCounts(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $facetKey
    ): array;

    /** Display label of one facet value, for zero-count selected options. */
    public function facetLabel(string $facetKey, string $facetValue): ?string;

    /**
     * Batch facet labels in ONE query (fix round 1, no per-option
     * query in the facet loop).
     *
     * @param list<array{0: string, 1: string}> $pairs [facet_key, facet_value]
     * @return array<string, string> "facet_key|facet_value" => label
     */
    public function facetLabels(array $pairs): array;

    /**
     * Rows for explicit ids (compare picker), context-filtered.
     * Missing/hidden/wrong-context ids are simply absent.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function byIds(string $context, array $ids): array;

    /**
     * Header-search suggestions (§5.0 SearchResultDTO): brands and
     * categories OF the matched set (selection/order by matched
     * count), but `count` is the governing GLOBAL count
     * (visible+catalog, BrandDTO/CategoryDTO semantics) and brand
     * `source` is the real indexed brand_source (dominant source
     * for that brand; null when unknown — never invented).
     *
     * @param list<string> $tokens
     * @return array{brands: list<array{key: string, label: string,
     *               count: int, source: ?string}>,
     *               categories: list<array{id: int, label: string, count: int}>}
     */
    public function suggestions(array $tokens, bool $orMode): array;
}
