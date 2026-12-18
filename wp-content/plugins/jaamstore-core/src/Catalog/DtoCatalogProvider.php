<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/TypedRestDtoProvider.php';
require_once __DIR__ . '/ProductSource.php';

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
final class DtoCatalogProvider implements TypedRestDtoProvider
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

    /**
     * Panel config with a REAL log on failure (fix round 2):
     * a throwing provider is never silently swallowed into an
     * empty mapping — error_log carries the failure, and the
     * empty config is only the degrade value.
     *
     * @return array<string,mixed>
     */
    private function config(): array
    {
        try {
            $config = ($this->configProvider)();
            return is_array($config) ? $config : [];
        } catch (\Throwable $e) {
            error_log('[jaamstore] catalog config_provider_failed: '
                . $e->getMessage());
            return [];
        }
    }

    /**
     * Typed summaries (fix round 2, A5): DTO objects cross
     * the seam; brand counts applied by rebuilding the DTO.
     *
     * @param list<int> $ids
     * @return array<int, DtoProductSummary>
     */
    public function summariesTyped(array $ids): array
    {
        $config = $this->config();
        $summaries = null !== $this->selfHeal
            ? $this->selfHeal->liveSummaries($ids, $config, $this->productsBatch)
            : $this->batchDtos($ids, $config, false);
        return $this->withBrandCountsTyped($summaries);
    }

    /**
     * Typed cards (fix round 2, A5).
     *
     * @param list<int> $ids
     * @return array<int, DtoProductCard>
     */
    public function cardsTyped(array $ids): array
    {
        $config = $this->config();
        $cards = null !== $this->selfHeal
            ? $this->selfHeal->liveCards($ids, $config, $this->productsBatch)
            : $this->batchDtos($ids, $config, true);
        return $this->withBrandCountsTyped($cards);
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function summaries(array $ids): array
    {
        $rows = [];
        foreach ($this->summariesTyped($ids) as $id => $summary) {
            $rows[$id] = $summary->toArray();
        }
        return $rows;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function cards(array $ids): array
    {
        $rows = [];
        foreach ($this->cardsTyped($ids) as $id => $card) {
            $rows[$id] = $card->toArray();
        }
        return $rows;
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
                $product = ProductSource::fromSource(
                    $this->source, $id)?->toArray();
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
     * memoized per distinct brand (never per card). DTOs are
     * readonly, so the count is applied by rebuilding.
     *
     * @template T of DtoProductCard|DtoProductSummary
     * @param array<int, T> $dtos
     * @return array<int, T>
     */
    private function withBrandCountsTyped(array $dtos): array
    {
        $keys = [];
        foreach ($dtos as $dto) {
            if (null !== $dto->brand) {
                $keys[$dto->brand->key] = true;
            }
        }
        if ([] === $keys) {
            return $dtos;
        }
        if (null !== $this->brandCountsBatch) {
            $counts = (array) ($this->brandCountsBatch)(array_keys($keys));
        } elseif (null !== $this->brandCounter) {
            $counts = [];
            foreach (array_keys($keys) as $key) {
                $counts[$key] = ($this->brandCounter)($key);
            }
        } else {
            return $dtos;
        }
        foreach ($dtos as $id => $dto) {
            if (null === $dto->brand) {
                continue;
            }
            $brand = new DtoBrand(
                $dto->brand->key, $dto->brand->label,
                $dto->brand->source,
                max(0, (int) ($counts[$dto->brand->key] ?? 0)));
            $dtos[$id] = $dto instanceof DtoProductCard
                ? new DtoProductCard(
                    $dto->id, $dto->slug, $dto->url, $dto->title,
                    $dto->shortName, $dto->type, $brand, $dto->price,
                    $dto->inStock, $dto->purchasable, $dto->image,
                    $dto->colors, $dto->ratingAvg, $dto->ratingCount,
                    $dto->badges)
                : new DtoProductSummary(
                    $dto->id, $dto->slug, $dto->url, $dto->title,
                    $dto->shortName, $brand, $dto->price,
                    $dto->inStock, $dto->image);
        }
        return $dtos;
    }

    /**
     * @param list<array{id:int,label:string,count:int}> $matched
     * @return list<array<string,mixed>> CategoryDTO list (00/04 §4)
     */
    public function categorySuggestions(array $matched): array
    {
        return array_map(
            static fn (DtoCategory $c): array => $c->toArray(),
            $this->categorySuggestionsTyped($matched));
    }

    /**
     * Typed category suggestions (fix round 2, A5).
     *
     * @param list<array{id:int,label:string,count:int}> $matched
     * @return list<DtoCategory>
     */
    public function categorySuggestionsTyped(array $matched): array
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
            $out[] = new DtoCategory(
                (int) $row['id'],
                (string) ($resolved['slug'] ?? ''),
                (string) ($resolved['url'] ?? ''),
                (string) ($resolved['name'] ?? $row['label']),
                // Governing global count, never matched-set count.
                max(0, (int) ($globalCounts[(int) $row['id']]
                    ?? $row['count'])),
                isset($resolved['image_key'])
                    ? (string) $resolved['image_key'] : null,
                []);
        }
        return $out;
    }

    /**
     * @param list<array{key:string,label:string,count:int}> $matched
     * @return list<array<string,mixed>> BrandDTO list (00/04 §4)
     */
    public function brandSuggestions(array $matched): array
    {
        return array_map(
            static fn (DtoBrand $b): array => $b->toArray(),
            $this->brandSuggestionsTyped($matched));
    }

    /**
     * Typed brand suggestions (fix round 2, A5).
     *
     * @param list<array{key:string,label:string,count:int,source:?string}> $matched
     * @return list<DtoBrand>
     */
    public function brandSuggestionsTyped(array $matched): array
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
            $out[] = new DtoBrand(
                $key,
                '' !== $label && $label !== $key
                    ? $label : ($labels[$key] ?? 'برند انتخاب‌شده'),
                $source,
                // Governing global count, never matched-set count.
                max(0, (int) ($globalCounts[$key] ?? $row['count'])));
        }
        return $out;
    }

}
