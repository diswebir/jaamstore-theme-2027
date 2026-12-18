<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/QueryIndexReader.php';

/**
 * In-memory QueryIndexReader with exactly the SQL reader's
 * semantics (same scoring table, same filter algebra, same
 * visibility rules). It exists so the engine's oracle probes,
 * facet and ranking contracts are unit-testable without WordPress
 * (the Pricing InMemory*Store pattern); production reads through
 * QuerySqlIndex. Fixture products mirror the three index tables:
 * one catalog row + token rows + facet rows per product. A hidden
 * product is represented by ABSENCE, exactly like the real index.
 */
final class QueryInMemoryIndex implements QueryIndexReader
{
    /**
     * @param list<array<string, mixed>> $products each:
     *   row fields (see QueryIndexReader) plus
     *   tokens: array<string, list<string>> token_type => tokens
     *   facets: list<array{key: string, value: string,
     *                      label: string, numeric: ?int}>
     */
    public function __construct(private array $products)
    {
    }

    public function candidates(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $sort,
        int $limit,
        int $offset
    ): array {
        $rows = $this->match($context, $filters, $tokens, $orMode);
        $rows = self::sortRows($rows, $sort);
        return [
            'rows' => array_slice($rows, $offset, $limit),
            'total' => count($rows),
        ];
    }

    public function facetCounts(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $facetKey
    ): array {
        $rows = $this->match(
            $context,
            self::withoutGroup($filters, $facetKey),
            $tokens,
            $orMode
        );
        $byId = [];
        foreach ($this->products as $product) {
            $byId[(int) $product['product_id']] = $product;
        }
        $counts = [];
        foreach ($rows as $row) {
            $product = $byId[(int) $row['product_id']];
            foreach ($product['facets'] ?? [] as $facet) {
                if ($facet['key'] !== $facetKey) {
                    continue;
                }
                $value = (string) $facet['value'];
                $counts[$value] ??= [
                    'facet_value' => $value,
                    'facet_label' => (string) $facet['label'],
                    'numeric_value' => $facet['numeric'] ?? null,
                    'count' => 0,
                ];
                $counts[$value]['count']++;
            }
        }
        return array_values($counts);
    }

    public function facetLabel(string $facetKey, string $facetValue): ?string
    {
        foreach ($this->products as $product) {
            foreach ($product['facets'] ?? [] as $facet) {
                if ($facet['key'] === $facetKey
                    && (string) $facet['value'] === $facetValue) {
                    return (string) $facet['label'];
                }
            }
        }
        return null;
    }

    public function facetLabels(array $pairs): array
    {
        $wanted = [];
        foreach ($pairs as [$key, $value]) {
            $wanted[$key . '|' . $value] = true;
        }
        $out = [];
        foreach ($this->products as $product) {
            foreach ($product['facets'] ?? [] as $facet) {
                $id = $facet['key'] . '|' . (string) $facet['value'];
                if (isset($wanted[$id]) && !isset($out[$id])) {
                    $out[$id] = (string) $facet['label'];
                }
            }
        }
        return $out;
    }

    public function byIds(string $context, array $ids): array
    {
        $out = [];
        foreach ($this->products as $product) {
            if (in_array((int) $product['product_id'], $ids, true)
                && self::visibleIn($context, (string) $product['visibility'])) {
                $out[] = self::row($product, 0);
            }
        }
        return $out;
    }

    public function suggestions(array $tokens, bool $orMode): array
    {
        $rows = $this->match('search', QueryParams::emptyFilters(), $tokens, $orMode);
        $ids = array_map(
            static fn (array $r): int => (int) $r['product_id'],
            $rows
        );
        // Selection/order by MATCHED count; displayed count is the
        // governing global visible+catalog count and brand source
        // is the real indexed brand_source (dominant per brand).
        $matchedBrands = [];
        $matchedCategories = [];
        foreach ($this->products as $product) {
            if (!in_array((int) $product['product_id'], $ids, true)) {
                continue;
            }
            foreach ($product['facets'] ?? [] as $facet) {
                if ('brand' === $facet['key']) {
                    $key = (string) $facet['value'];
                    $matchedBrands[$key] ??= ['key' => $key,
                        'label' => (string) $facet['label'], 'matched' => 0];
                    $matchedBrands[$key]['matched']++;
                } elseif ('category' === $facet['key']) {
                    $id = (int) $facet['value'];
                    $matchedCategories[$id] ??= ['id' => $id,
                        'label' => (string) $facet['label'], 'matched' => 0];
                    $matchedCategories[$id]['matched']++;
                }
            }
        }
        $globalBrands = [];
        $brandSources = [];
        $globalCategories = [];
        foreach ($this->products as $product) {
            if (!in_array((string) $product['visibility'],
                ['visible', 'catalog'], true)) {
                continue;
            }
            $brandKey = $product['brand_key'] ?? null;
            if (is_string($brandKey) && '' !== $brandKey) {
                $globalBrands[$brandKey] = ($globalBrands[$brandKey] ?? 0) + 1;
                $source = $product['brand_source'] ?? null;
                if (is_string($source) && '' !== $source) {
                    $brandSources[$brandKey][$source] =
                        ($brandSources[$brandKey][$source] ?? 0) + 1;
                }
            }
            foreach ($product['facets'] ?? [] as $facet) {
                if ('category' === $facet['key']) {
                    $id = (int) $facet['value'];
                    $globalCategories[$id] =
                        ($globalCategories[$id] ?? 0) + 1;
                }
            }
        }
        $brands = [];
        foreach ($matchedBrands as $row) {
            $sources = $brandSources[$row['key']] ?? [];
            arsort($sources);
            $brands[] = ['key' => $row['key'], 'label' => $row['label'],
                'count' => $globalBrands[$row['key']] ?? 0,
                'source' => [] === $sources ? null : array_key_first($sources),
                '_matched' => $row['matched']];
        }
        $categories = [];
        foreach ($matchedCategories as $row) {
            $categories[] = ['id' => $row['id'], 'label' => $row['label'],
                'count' => $globalCategories[$row['id']] ?? 0,
                '_matched' => $row['matched']];
        }
        $byMatched = static fn (array $a, array $b): int =>
            $b['_matched'] <=> $a['_matched'];
        usort($brands, $byMatched);
        usort($categories, $byMatched);
        $strip = static function (array $rows): array {
            return array_map(static function (array $row): array {
                unset($row['_matched']);
                return $row;
            }, array_slice($rows, 0, 5));
        };
        return ['brands' => $strip($brands),
                'categories' => $strip($categories)];
    }

    /**
     * All matching rows (unpaginated), score attached.
     *
     * @param array<string, mixed> $filters
     * @param list<string> $tokens
     * @return list<array<string, mixed>>
     */
    private function match(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode
    ): array {
        $out = [];
        foreach ($this->products as $product) {
            if (!self::visibleIn($context, (string) $product['visibility'])) {
                continue;
            }
            if (!self::passesFilters($product, $filters)) {
                continue;
            }
            $score = 0;
            if ([] !== $tokens) {
                $result = SearchScoring::score(
                    $tokens,
                    $product['tokens'] ?? [],
                    (string) ($product['sku_norm'] ?? ''),
                    (string) $product['title_norm']
                );
                if ($orMode) {
                    if (0 === $result['matched']) {
                        continue;
                    }
                    $score = $result['score']
                        - SearchScoring::OR_PENALTY_PER_MISSING
                        * (count($tokens) - $result['matched']);
                } else {
                    if ($result['matched'] < count($tokens)) {
                        continue;
                    }
                    $score = $result['score'];
                }
            }
            $out[] = self::row($product, $score);
        }
        return $out;
    }

    /** @param array<string, mixed> $product */
    private static function row(array $product, int $score): array
    {
        return [
            'product_id' => (int) $product['product_id'],
            'brand_key' => $product['brand_key'] ?? null,
            'price_min' => $product['price_min'] ?? null,
            'can_order' => (int) $product['can_order'],
            'has_image' => (int) $product['has_image'],
            'total_sales' => (int) ($product['total_sales'] ?? 0),
            'date_created_gmt' => (string) $product['date_created_gmt'],
            'visibility' => (string) $product['visibility'],
            'sku_norm' => $product['sku_norm'] ?? null,
            'title_norm' => (string) $product['title_norm'],
            'score' => $score,
        ];
    }

    public static function visibleIn(string $context, string $visibility): bool
    {
        return 'search' === $context
            ? in_array($visibility, ['visible', 'search'], true)
            : in_array($visibility, ['visible', 'catalog'], true);
    }

    /**
     * OR inside a facet, AND between facets (§3.3). Inquiry rows
     * have price_min NULL and never enter a price range.
     *
     * @param array<string, mixed> $product
     * @param array<string, mixed> $filters
     */
    public static function passesFilters(array $product, array $filters): bool
    {
        $facetValues = static function (string $key) use ($product): array {
            $values = [];
            foreach ($product['facets'] ?? [] as $facet) {
                if ($facet['key'] === $key) {
                    $values[] = (string) $facet['value'];
                }
            }
            return $values;
        };
        $anyOf = static fn (array $wanted, array $have): bool =>
            [] === $wanted
            || [] !== array_intersect(array_map('strval', $wanted), $have);

        if (!$anyOf($filters['brand'], $facetValues('brand'))) {
            return false;
        }
        if (null !== $filters['category_id']
            && !in_array((string) $filters['category_id'], $facetValues('category'), true)) {
            return false;
        }
        if (!$anyOf($filters['storage'], $facetValues('storage'))
            || !$anyOf($filters['ram'], $facetValues('ram'))
            || !$anyOf($filters['color'], $facetValues('color'))) {
            return false;
        }
        foreach ($filters['attrs'] as $slug => $wanted) {
            if (!$anyOf($wanted, $facetValues('attr:' . $slug))) {
                return false;
            }
        }
        $price = $product['price_min'] ?? null;
        if (null !== $filters['min_price']
            && (null === $price || $price < $filters['min_price'])) {
            return false;
        }
        if (null !== $filters['max_price']
            && (null === $price || $price > $filters['max_price'])) {
            return false;
        }
        if ($filters['in_stock'] && 1 !== (int) $product['can_order']) {
            return false;
        }
        if ($filters['inquiry'] && !in_array('1', $facetValues('inquiry'), true)) {
            return false;
        }
        return true;
    }

    /**
     * Filters with one facet group's own filter removed (§3.4).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function withoutGroup(array $filters, string $facetKey): array
    {
        switch ($facetKey) {
            case 'brand':
                $filters['brand'] = [];
                break;
            case 'category':
                $filters['category_id'] = null;
                $filters['category_slug'] = null;
                break;
            case 'storage':
            case 'ram':
            case 'color':
                $filters[$facetKey] = [];
                break;
            case 'inquiry':
                $filters['inquiry'] = false;
                break;
            default:
                if (str_starts_with($facetKey, 'attr:')) {
                    unset($filters['attrs'][substr($facetKey, 5)]);
                }
        }
        return $filters;
    }

    /**
     * The four sorts (§3.5) + relevance, all ending in the §3.2
     * tie-breaker. NULL prices last in both price directions.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function sortRows(array $rows, string $sort): array
    {
        usort($rows, static function (array $a, array $b) use ($sort): int {
            $primary = match ($sort) {
                'date' => strcmp(
                    (string) $b['date_created_gmt'],
                    (string) $a['date_created_gmt']
                ),
                'price', 'price-desc' => self::priceCompare($a, $b, $sort),
                'popularity' => [(int) $b['can_order'], (int) $b['has_image'],
                                 (int) $b['total_sales'],
                                 (string) $b['date_created_gmt']]
                    <=> [(int) $a['can_order'], (int) $a['has_image'],
                         (int) $a['total_sales'],
                         (string) $a['date_created_gmt']],
                default => 0, // relevance: tie-breaker leads with score
            };
            return 0 !== $primary ? $primary : SearchScoring::tieBreak($a, $b);
        });
        return $rows;
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function priceCompare(array $a, array $b, string $sort): int
    {
        $pa = $a['price_min'] ?? null;
        $pb = $b['price_min'] ?? null;
        if (null === $pa || null === $pb) {
            return (null === $pa) <=> (null === $pb); // NULLs last
        }
        $cmp = 'price' === $sort ? $pa <=> $pb : $pb <=> $pa;
        return 0 !== $cmp ? $cmp
            : (int) $b['can_order'] <=> (int) $a['can_order'];
    }
}
