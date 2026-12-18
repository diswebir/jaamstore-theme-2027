<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/RestDtoProvider.php';

/**
 * Batch DTO supply for the catalog REST endpoint (fix round 1:
 * NO N+1). One page = one batch product load (injected
 * $productsBatch: prime post/meta/term/thumbnail caches in bulk,
 * light card fields only — no gallery/variation full read), one
 * rowMetaMany heal check, one aggregate brand-count query for
 * all distinct brands on the page. The single-product source /
 * single brand counter remain only as fallbacks, memoized per
 * distinct brand. BrandDTO.count is the global visible+catalog
 * count; suggestion source is the real indexed source, never
 * invented (unknown source = suggestion dropped).
 */
final class DtoCatalogProvider implements RestDtoProvider
{
    /** @var callable():array<string,mixed> */
    private $configProvider;
    /** @var null|callable(string):int */
    private $brandCounter;
    /** @var null|callable(int):?array{slug:string,url:string,name:string,image_key:?string} */
    private $categoryResolver;
    /** @var null|callable(list<int>):array<int,array<string,mixed>> */
    private $productsBatch;
    /** @var null|callable(list<string>):array<string,int> */
    private $brandCountsBatch;
    /** @var null|callable(list<int>):array<int,int> */
    private $categoryCountsBatch;

    /**
     * @param callable():array<string,mixed> $configProvider
     * @param null|callable(string):int $brandCounter single fallback
     * @param null|callable(int):?array $categoryResolver
     * @param null|callable(list<int>):array<int,array<string,mixed>> $productsBatch
     * @param null|callable(list<string>):array<string,int> $brandCountsBatch
     *        aggregate global brand counts, ONE query per page
     * @param null|callable(list<int>):array<int,int> $categoryCountsBatch
     *        aggregate global category counts for suggestions
     */
    public function __construct(
        private IndexSource $source,
        private DtoProductAdapter $adapter,
        callable $configProvider,
        ?callable $brandCounter = null,
        ?callable $categoryResolver = null,
        private ?SelfHealService $selfHeal = null,
        ?callable $productsBatch = null,
        ?callable $brandCountsBatch = null,
        ?callable $categoryCountsBatch = null,
    ) {
        $this->configProvider = $configProvider;
        $this->brandCounter = $brandCounter;
        $this->categoryResolver = $categoryResolver;
        $this->productsBatch = $productsBatch;
        $this->brandCountsBatch = $brandCountsBatch;
        $this->categoryCountsBatch = $categoryCountsBatch;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function summaries(array $ids): array
    {
        $config = ($this->configProvider)();
        $summaries = null !== $this->selfHeal
            ? $this->selfHeal->liveSummaries($ids, $config, $this->productsBatch)
            : $this->batchDtos($ids, $config, false);
        $rows = [];
        foreach ($summaries as $id => $summary) {
            $rows[$id] = $summary->toArray();
        }
        return $this->withBrandCounts($rows);
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function cards(array $ids): array
    {
        $config = ($this->configProvider)();
        $cards = null !== $this->selfHeal
            ? $this->selfHeal->liveCards($ids, $config, $this->productsBatch)
            : $this->batchDtos($ids, $config, true);
        $rows = [];
        foreach ($cards as $id => $card) {
            $rows[$id] = $card->toArray();
        }
        return $this->withBrandCounts($rows);
    }

    /**
     * Batch DTOs without self-heal: one batch product load.
     *
     * @param list<int> $ids
     * @param array<string, mixed> $config
     * @return array<int, DtoProductCard|DtoProductSummary>
     */
    private function batchDtos(array $ids, array $config, bool $card): array
    {
        $unique = array_values(array_unique(array_map('intval', $ids)));
        $products = null !== $this->productsBatch
            ? (array) ($this->productsBatch)($unique) : [];
        $out = [];
        foreach ($unique as $id) {
            $product = $products[$id] ?? null;
            if (null === $product && null === $this->productsBatch) {
                $product = $this->source->product($id);
            }
            if (!is_array($product) || !IndexBuilder::isIndexable($product)) {
                continue;
            }
            $out[$id] = $card
                ? $this->adapter->card($product, $config)
                : $this->adapter->summary($product, $config);
        }
        return $out;
    }

    /**
     * BrandDTO.count for a whole page: ONE aggregate batch call
     * for the distinct brands; single counter only as fallback,
     * memoized per distinct brand (never per card).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function withBrandCounts(array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            if (null !== ($row['brand'] ?? null)) {
                $keys[(string) $row['brand']['key']] = true;
            }
        }
        if ([] === $keys) {
            return $rows;
        }
        $counts = [];
        if (null !== $this->brandCountsBatch) {
            $counts = (array) ($this->brandCountsBatch)(array_keys($keys));
        } elseif (null !== $this->brandCounter) {
            foreach (array_keys($keys) as $key) {
                $counts[$key] = ($this->brandCounter)($key);
            }
        } else {
            return $rows;
        }
        foreach ($rows as $id => $row) {
            if (null !== ($row['brand'] ?? null)) {
                $rows[$id]['brand']['count'] = max(
                    0, (int) ($counts[(string) $row['brand']['key']] ?? 0));
            }
        }
        return $rows;
    }

    /**
     * @param list<array{id:int,label:string,count:int}> $matched
     * @return list<array<string,mixed>> CategoryDTO list (00/04 §4)
     */
    public function categorySuggestions(array $matched): array
    {
        if (null === $this->categoryResolver) {
            return []; // no slug/url source: never invent one
        }
        $globalCounts = null !== $this->categoryCountsBatch && [] !== $matched
            ? (array) ($this->categoryCountsBatch)(
                array_map(static fn (array $r): int => (int) $r['id'], $matched))
            : null;
        $out = [];
        foreach ($matched as $row) {
            $resolved = ($this->categoryResolver)((int) $row['id']);
            if (!is_array($resolved)) {
                continue;
            }
            $out[] = ['id' => (int) $row['id'],
                'slug' => (string) ($resolved['slug'] ?? ''),
                'url' => (string) ($resolved['url'] ?? ''),
                'name' => (string) ($resolved['name'] ?? $row['label']),
                // Governing global count, never matched-set count.
                'count' => max(0, (int) ($globalCounts[(int) $row['id']]
                    ?? $row['count'])),
                'image_key' => $resolved['image_key'] ?? null,
                'children' => []];
        }
        return $out;
    }

    /**
     * @param list<array{key:string,label:string,count:int}> $matched
     * @return list<array<string,mixed>> BrandDTO list (00/04 §4)
     */
    public function brandSuggestions(array $matched): array
    {
        $labels = [];
        foreach (BrandAliases::table() as [$key, $label]) {
            $labels[$key] ??= $label;
        }
        $globalCounts = null !== $this->brandCountsBatch && [] !== $matched
            ? (array) ($this->brandCountsBatch)(
                array_map(static fn (array $r): string => (string) $r['key'], $matched))
            : null;
        $out = [];
        foreach ($matched as $row) {
            $key = (string) $row['key'];
            $source = $row['source'] ?? null;
            // Real source only; an unknown source is never faked
            // as 'taxonomy' — the suggestion is dropped instead.
            if (!in_array($source,
                ['manual', 'taxonomy', 'attribute', 'title'], true)) {
                continue;
            }
            $label = trim((string) $row['label']);
            $out[] = ['key' => $key,
                'label' => '' !== $label && $label !== $key
                    ? $label : ($labels[$key] ?? 'برند انتخاب‌شده'),
                'source' => $source,
                // Governing global count, never matched-set count.
                'count' => max(0, (int) ($globalCounts[$key] ?? $row['count']))];
        }
        return $out;
    }

}
