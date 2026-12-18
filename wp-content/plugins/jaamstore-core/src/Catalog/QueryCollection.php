<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/CatalogQuery.php';
require_once __DIR__ . '/CollectionResult.php';
require_once __DIR__ . '/SearchResult.php';

/**
 * Catalog collection query (phase 3 step 2 §3.2–§3.5): the
 * CollectionQuery contract phases 4/5 consume. Reads ONLY through
 * QueryIndexReader (builder A's typed index); DTOs are built by
 * the caller from the returned page ids (max per_page products).
 *
 * Search: AND over canonical tokens; one OR pass with rank
 * penalty only when AND is empty (§3.2). Facets: exclude-own
 * counts (§3.4), zero-count selected options retained.
 * Decision (fix round 2, UX audit r2 #1): an empty facet group
 * is NEVER dropped — every registered group is always present
 * with options=[] when it has no option, so the phase-5 sidebar
 * renders it disabled in a stable position instead of groups
 * appearing/disappearing (layout jump) as filters change. The
 * FacetDTO shape (00/04 §4) is unchanged: emptiness is exactly
 * options === []. Sorts:
 * the four §3.5 orders, relevance when q is present and orderby
 * is not explicit. Optional CacheCatalog wraps the id/facet/chip
 * payload (never DTOs, never user state).
 */
final class QueryCollection
{
    /** Facet group labels (FacetDTO.label). */
    private const GROUP_LABELS = [
        'brand' => 'برند',
        'category' => 'دسته‌بندی',
        'storage' => 'حافظه داخلی',
        'ram' => 'حافظه رم',
        'color' => 'رنگ',
        'inquiry' => 'استعلام قیمت',
    ];

    /** @var null|array<string,string> memoized lazy labels */
    private ?array $resolvedLabels = null;

    /**
     * @param array<string, string> $extraAttrLabels registered slug => label
     * @param null|callable():array<string,string> $labelsResolver
     *        lazy tab-5 labels (fix round 2): resolved only when
     *        a catalog payload actually builds facet groups,
     *        never at endpoint construction / rest_api_init.
     */
    public function __construct(
        private QueryIndexReader $reader,
        private ?CacheCatalog $cache = null,
        private array $extraAttrLabels = [],
        private mixed $labelsResolver = null,
    ) {
    }

    /** @return array<string, string> */
    private function extraAttrLabels(): array
    {
        if (null === $this->resolvedLabels) {
            $this->resolvedLabels = is_callable($this->labelsResolver)
                ? (array) ($this->labelsResolver)()
                : $this->extraAttrLabels;
        }
        return $this->resolvedLabels;
    }

    /** Cooperative degrade-cap check between sub-queries. */
    private function assertDegradeBudget(): void
    {
        $this->cache?->assertWithinDegradeDeadline();
    }

    /**
     * context=catalog result payload (ids page + facets + chips).
     *
     * @param array<string, mixed> $query normalized QueryParams output
     * @return array{ids: list<int>, total: int, page: int, per_page: int,
     *               total_pages: int, sort: string,
     *               facets: list<array<string, mixed>>,
     *               chips: list<array<string, string>>,
     *               missing: list<int>}
     */
    public function catalog(array $query): array
    {
        if (null !== $query['ids']) {
            return $this->byIds($query);
        }
        $compute = fn (): array => $this->computeCatalog($query);
        if (null === $this->cache) {
            return $compute();
        }
        return $this->cache->remember(
            $this->cache->resultKey($query),
            'catalog',
            $compute
        );
    }

    /**
     * context=search result payload (header suggestions).
     * q under 2 normalized chars is an empty 200 result (§5.0),
     * handled by the caller via tokens === [].
     *
     * @param array<string, mixed> $query
     * @return array{ids: list<int>, total: int,
     *               suggestions: array<string, mixed>}
     */
    public function search(array $query): array
    {
        $compute = function () use ($query): array {
            [$rows, $total, $orMode] = $this->searchRows(
                'search',
                $query['filters'],
                $query['tokens'],
                'relevance',
                (int) $query['limit'],
                0
            );
            $this->assertDegradeBudget();
            return [
                'ids' => self::idsOf($rows),
                'total' => $total,
                'suggestions' => $this->reader->suggestions(
                    $query['tokens'],
                    $orMode
                ),
            ];
        };
        if (null === $this->cache) {
            return $compute();
        }
        return $this->cache->remember(
            $this->cache->resultKey($query),
            'search',
            $compute
        );
    }

    /**
     * Cheap search validator (fix round 1): hash of the cache
     * result key (normalized tokens + limit + scoped generations),
     * computable BEFORE the query/DTO work so If-None-Match can
     * answer 304 without paying for it. Null without a cache —
     * the endpoint then falls back to a body-hash ETag.
     *
     * @param array<string, mixed> $query
     */
    public function searchValidator(array $query): ?string
    {
        if (null === $this->cache) {
            return null;
        }
        return '"' . hash('sha256', $this->cache->resultKey($query)) . '"';
    }

    /**
     * Typed catalog boundary (fix round 2, A5): phases 4/5
     * consume CatalogQuery -> CollectionResult; the array
     * catalog() below is the legacy adapter over this.
     */
    public function catalogTyped(CatalogQuery $query): CollectionResult
    {
        return CollectionResult::fromArray(
            $this->catalog($query->toArray()));
    }

    /** Typed search boundary (fix round 2, A5). */
    public function searchTyped(CatalogQuery $query): SearchResult
    {
        return SearchResult::fromArray(
            $this->search($query->toArray()));
    }

    /** Typed search validator (fix round 2, A5). */
    public function searchValidatorTyped(CatalogQuery $query): ?string
    {
        return $this->searchValidator($query->toArray());
    }

    /**
     * Chip removal contract (fix round 1, T32): removing a chip =
     * removing these request/URL parameters (for list params,
     * removing chip `value` from the comma list; an emptied list
     * drops the parameter). Chip `value` is always the parameter
     * value (category = slug, never term id; price = "min-max").
     *
     * @param array{facet_key: string, value: string, label: string} $chip
     * @return list<string>
     */
    public static function chipRemovalParams(array $chip): array
    {
        return match ($chip['facet_key']) {
            'brand' => ['brand'],
            'category' => ['category'],
            'storage' => ['attr_storage'],
            'ram' => ['attr_ram'],
            'color' => ['attr_color'],
            'price' => ['min_price', 'max_price'],
            'in_stock' => ['in_stock'],
            'inquiry' => ['inquiry'],
            'q' => ['q', 's'],
            default => str_starts_with($chip['facet_key'], 'attr:')
                ? ['attr_' . substr($chip['facet_key'], 5)] : [],
        };
    }

    /** @param array<string, mixed> $query */
    private function computeCatalog(array $query): array
    {
        $sort = $query['orderby']
            ?? ([] !== $query['tokens'] ? 'relevance' : 'popularity');
        $offset = ((int) $query['page'] - 1) * (int) $query['per_page'];
        [$rows, $total, $orMode] = $this->searchRows(
            'catalog',
            $query['filters'],
            $query['tokens'],
            $sort,
            (int) $query['per_page'],
            $offset
        );
        $this->assertDegradeBudget();
        $facets = $this->facets($query, $orMode);
        return [
            'ids' => self::idsOf($rows),
            'total' => $total,
            'page' => (int) $query['page'],
            'per_page' => (int) $query['per_page'],
            'total_pages' => 0 === $total ? 0
                : (int) ceil($total / (int) $query['per_page']),
            'sort' => $sort,
            'facets' => $facets,
            'chips' => $this->chips($query, $facets),
            'missing' => [],
        ];
    }

    /**
     * AND first, OR fallback only when AND total is 0 (§3.2).
     *
     * @param array<string, mixed> $filters
     * @param list<string> $tokens
     * @return array{0: list<array<string, mixed>>, 1: int, 2: bool}
     */
    private function searchRows(
        string $context,
        array $filters,
        array $tokens,
        string $sort,
        int $limit,
        int $offset
    ): array {
        $result = $this->reader->candidates(
            $context, $filters, $tokens, false, $sort, $limit, $offset
        );
        if ([] !== $tokens && 0 === $result['total'] && count($tokens) > 1) {
            $or = $this->reader->candidates(
                $context, $filters, $tokens, true, $sort, $limit, $offset
            );
            if ($or['total'] > 0) {
                return [$or['rows'], $or['total'], true];
            }
        }
        return [$result['rows'], $result['total'], false];
    }

    /**
     * Exclude-own facet groups (§3.4) in FacetDTO shape.
     *
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>>
     */
    private function facets(array $query, bool $orMode): array
    {
        $groups = ['brand', 'category', 'storage', 'ram', 'color'];
        foreach (array_keys($this->extraAttrLabels()) as $slug) {
            $groups[] = 'attr:' . $slug;
        }
        $groups[] = 'inquiry';
        // Pass 1: counts per group (cached). Pass 2: options, with
        // zero-count selected labels fetched in ONE batch query —
        // never a facetLabel query per option (fix round 1).
        $countsByGroup = [];
        $missingPairs = [];
        foreach ($groups as $group) {
            $this->assertDegradeBudget();
            $compute = fn (): array => $this->reader->facetCounts(
                'catalog', $query['filters'], $query['tokens'], $orMode, $group
            );
            $counts = null === $this->cache ? $compute()
                : $this->cache->remember(
                    $this->cache->facetKey($query, $group),
                    'catalog',
                    $compute
                );
            $countsByGroup[$group] = $counts;
            $present = array_column($counts, 'facet_value');
            foreach ($this->selectedValues($query['filters'], $group) as $value) {
                if (!in_array($value, $present, true)) {
                    $missingPairs[] = [$group, $value];
                }
            }
        }
        $batchLabels = [] === $missingPairs
            ? [] : $this->reader->facetLabels($missingPairs);
        $out = [];
        foreach ($groups as $group) {
            $counts = $countsByGroup[$group];
            $selected = $this->selectedValues($query['filters'], $group);
            $options = [];
            foreach ($counts as $row) {
                $options[] = [
                    'value' => $row['facet_value'],
                    'label' => $this->optionLabel($group, $row),
                    'count' => $row['count'],
                    'selected' => in_array($row['facet_value'], $selected, true),
                    'numeric_value' => $row['numeric_value'],
                ];
            }
            // Selected option with zero count stays (§3.4) so the
            // user can uncheck it.
            foreach ($selected as $idx => $value) {
                if (!in_array($value, array_column($options, 'value'), true)) {
                    $options[] = [
                        'value' => $value,
                        'label' => $batchLabels[$group . '|' . $value]
                            ?? $this->fallbackLabel($group, $value,
                                $idx, count($selected)),
                        'count' => 0,
                        'selected' => true,
                        'numeric_value' => ctype_digit($value)
                            ? (int) $value : null,
                    ];
                }
            }
            $options = self::sortOptions($group, $options);
            // Empty group stays (decision in class docblock):
            // options=[] is the disabled-stable state, the group
            // itself never vanishes from the sidebar.
            $out[] = [
                'key' => $group,
                'label' => $this->groupLabel($group),
                'options' => $options,
            ];
        }
        return $out;
    }

    /**
     * Active-selection chips (ChipDTO shape, §3.4).
     *
     * @param array<string, mixed> $query
     * @param list<array<string, mixed>> $facets
     * @return list<array{facet_key: string, value: string, label: string}>
     */
    private function chips(array $query, array $facets): array
    {
        $labels = [];
        foreach ($facets as $facet) {
            foreach ($facet['options'] as $option) {
                $labels[$facet['key'] . '|' . $option['value']] = $option['label'];
            }
        }
        $filters = $query['filters'];
        $chips = [];
        $add = static function (string $key, string $value, string $label) use (&$chips): void {
            $chips[] = ['facet_key' => $key, 'value' => $value, 'label' => $label];
        };
        // Search chip: removable like every other chip. Value is
        // the trimmed parameter value; the label is capped so a
        // long query never blows up the chip row (UX r2 #5).
        if (null !== ($query['q'] ?? null) && '' !== trim((string) $query['q'])) {
            $q = trim((string) $query['q']);
            $label = mb_strlen($q) > 64 ? mb_substr($q, 0, 64) . '…' : $q;
            $add('q', $q, 'جستجو: «' . $label . '»');
        }
        foreach ($filters['brand'] as $idx => $brand) {
            $add('brand', $brand,
                $this->chipLabel('brand', $brand,
                    $labels['brand|' . $brand] ?? null,
                    $idx, count($filters['brand'])));
        }
        if (null !== $filters['category_id']) {
            // Value is the category SLUG (the removable parameter
            // value), never the term id. Without a slug the chip
            // could not be removed by parameter, so no chip is
            // emitted at all rather than an unremovable one
            // (UX r2 #5); the archive path itself carries it.
            $slug = (string) ($filters['category_slug'] ?? '');
            $idValue = (string) $filters['category_id'];
            if ('' !== $slug) {
                $add('category', $slug,
                    $this->chipLabel('category', $idValue,
                        $labels['category|' . $idValue] ?? null));
            }
        }
        foreach (['storage', 'ram', 'color'] as $group) {
            foreach ($filters[$group] as $idx => $value) {
                $value = (string) $value;
                $add($group, $value, $this->chipLabel($group, $value,
                    $labels[$group . '|' . $value] ?? null,
                    $idx, count($filters[$group])));
            }
        }
        foreach ($filters['attrs'] as $slug => $values) {
            foreach ($values as $idx => $value) {
                $add('attr:' . $slug, $value, $this->chipLabel(
                    'attr:' . $slug, $value,
                    $labels['attr:' . $slug . '|' . $value] ?? null,
                    $idx, count($values)));
            }
        }
        if (null !== $filters['min_price'] || null !== $filters['max_price']) {
            $min = null === $filters['min_price'] ? ''
                : Normalizer::fa(number_format($filters['min_price']));
            $max = null === $filters['max_price'] ? ''
                : Normalizer::fa(number_format($filters['max_price']));
            $label = '' !== $min && '' !== $max
                ? "قیمت: {$min} تا {$max} تومان"
                : ('' !== $min ? "قیمت: از {$min} تومان" : "قیمت: تا {$max} تومان");
            // Removal drops BOTH bounds (chipRemovalParams).
            $add('price', ($filters['min_price'] ?? '') . '-'
                . ($filters['max_price'] ?? ''), $label);
        }
        if ($filters['in_stock']) {
            $add('in_stock', '1', 'فقط موجود');
        }
        if ($filters['inquiry']) {
            $add('inquiry', '1', 'فقط استعلامی');
        }
        return $chips;
    }

    /**
     * Chip label: the facet label when it is a real (Persian)
     * label; a raw Latin slug/id is NEVER shown — brand aliases
     * resolve to their Persian label, anything else falls back
     * to a Persian group label.
     */
    private function chipLabel(string $group, string $value, ?string $label,
        int $ordinal = 0, int $siblings = 1): string
    {
        if (null !== $label && '' !== trim($label) && $label !== $value
            && preg_match('/\p{Arabic}/u', $label)) {
            return $label;
        }
        if ('brand' === $group) {
            foreach (BrandAliases::table() as [$key, $aliasLabel]) {
                if ($key === $value) {
                    return $aliasLabel;
                }
            }
        }
        if (null !== $label && '' !== trim($label) && $label !== $value
            && ('storage' === $group || 'ram' === $group)) {
            return $label;
        }
        return $this->fallbackLabel($group, $value, $ordinal, $siblings);
    }

    /** ids mode (§5.0): request order kept, absent ids in missing. */
    private function byIds(array $query): array
    {
        $rows = $this->reader->byIds('catalog', $query['ids']);
        $found = self::idsOf($rows);
        $ids = [];
        $missing = [];
        foreach ($query['ids'] as $id) {
            if (in_array($id, $found, true)) {
                $ids[] = $id;
            } else {
                $missing[] = $id;
            }
        }
        return [
            'ids' => $ids,
            'total' => count($ids),
            'page' => 1,
            'per_page' => (int) $query['per_page'],
            'total_pages' => [] === $ids ? 0 : 1,
            'sort' => 'popularity',
            'facets' => [],
            'chips' => [],
            'missing' => $missing,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<string>
     */
    private function selectedValues(array $filters, string $group): array
    {
        return match ($group) {
            'brand' => $filters['brand'],
            'category' => null === $filters['category_id']
                ? [] : [(string) $filters['category_id']],
            'storage', 'ram' => array_map('strval', $filters[$group]),
            'color' => $filters['color'],
            'inquiry' => $filters['inquiry'] ? ['1'] : [],
            default => str_starts_with($group, 'attr:')
                ? ($filters['attrs'][substr($group, 5)] ?? []) : [],
        };
    }

    private function groupLabel(string $group): string
    {
        if (str_starts_with($group, 'attr:')) {
            $label = $this->extraAttrLabels()[substr($group, 5)] ?? '';
            return '' !== trim($label) ? $label : 'ویژگی';
        }
        return self::GROUP_LABELS[$group] ?? $group;
    }

    /** @param array<string, mixed> $row facet count row */
    private function optionLabel(string $group, array $row): string
    {
        if ('inquiry' === $group) {
            return 'استعلام قیمت';
        }
        if (('storage' === $group || 'ram' === $group)
            && null !== $row['numeric_value']) {
            return self::capacityLabel((int) $row['numeric_value']);
        }
        return (string) $row['facet_label'];
    }

    private function fallbackLabel(string $group, string $value,
        int $ordinal = 0, int $siblings = 1): string
    {
        if (('storage' === $group || 'ram' === $group) && ctype_digit($value)) {
            return self::capacityLabel((int) $value);
        }
        if ('inquiry' === $group) {
            return 'استعلام قیمت';
        }
        if ('brand' === $group) {
            foreach (BrandAliases::table() as [$key, $aliasLabel]) {
                if ($key === $value) {
                    return $aliasLabel;
                }
            }
        }
        // Never a raw Latin slug/id as a user-facing label.
        // Several unlabelled values of one group must still be
        // distinguishable chips (audit round 4 UX): number them
        // by selection order, same ordinal in facet + chip.
        $label = $this->groupLabel($group) . ' انتخاب‌شده';
        return $siblings > 1
            ? $label . ' ' . Normalizer::fa($ordinal + 1) : $label;
    }

    /** Canonical MB → Persian capacity label (§3.5 step 1). */
    public static function capacityLabel(int $mb): string
    {
        if ($mb >= 1048576 && 0 === $mb % 1048576) {
            return Normalizer::fa(intdiv($mb, 1048576)) . ' ترابایت';
        }
        if ($mb >= 1024 && 0 === $mb % 1024) {
            return Normalizer::fa(intdiv($mb, 1024)) . ' گیگابایت';
        }
        return Normalizer::fa($mb) . ' مگابایت';
    }

    /**
     * Option ordering (§3.4): storage/ram numeric ascending,
     * others count descending then label.
     *
     * @param list<array<string, mixed>> $options
     * @return list<array<string, mixed>>
     */
    private static function sortOptions(string $group, array $options): array
    {
        if ('storage' === $group || 'ram' === $group) {
            usort($options, static fn (array $a, array $b): int =>
                ($a['numeric_value'] ?? (int) $a['value'])
                <=> ($b['numeric_value'] ?? (int) $b['value']));
            return $options;
        }
        usort($options, static fn (array $a, array $b): int =>
            [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);
        return $options;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private static function idsOf(array $rows): array
    {
        return array_map(
            static fn (array $r): int => (int) $r['product_id'],
            $rows
        );
    }
}
