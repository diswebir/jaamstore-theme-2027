<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/RestDtoProvider.php';

/**
 * Batch DTO supply for the catalog REST endpoint (builder B's
 * RestDtoProvider seam, same method shapes; the integrator adds
 * `implements RestDtoProvider` at wiring time so this file stays
 * load-order safe in glob test loaders). Cards/summaries are
 * built per id from the live source through DtoProductAdapter;
 * when a SelfHealService is injected, a missing/stale row is
 * served live and its single index scheduled (00/04 §2).
 * BrandDTO.count comes from the injected counter (index read,
 * visible+catalog); without one it stays 0 and the query layer
 * overwrites it. Implements RestDtoProvider (phase-3 integration
 * E wiring; builder A left the clause for the integrator).
 */
final class DtoCatalogProvider implements RestDtoProvider
{
    /** @var callable():array<string,mixed> */
    private $configProvider;
    /** @var null|callable(string):int */
    private $brandCounter;
    /** @var null|callable(int):?array{slug:string,url:string,name:string,image_key:?string} */
    private $categoryResolver;

    /**
     * @param callable():array<string,mixed> $configProvider
     * @param null|callable(string):int $brandCounter
     * @param null|callable(int):?array $categoryResolver
     */
    public function __construct(
        private IndexSource $source,
        private DtoProductAdapter $adapter,
        callable $configProvider,
        ?callable $brandCounter = null,
        ?callable $categoryResolver = null,
        private ?SelfHealService $selfHeal = null,
    ) {
        $this->configProvider = $configProvider;
        $this->brandCounter = $brandCounter;
        $this->categoryResolver = $categoryResolver;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function summaries(array $ids): array
    {
        $out = [];
        foreach ($this->cards($ids) as $id => $card) {
            $out[$id] = [
                'id' => $card['id'], 'slug' => $card['slug'], 'url' => $card['url'],
                'title' => $card['title'], 'short_name' => $card['short_name'],
                'brand' => $card['brand'], 'price' => $card['price'],
                'in_stock' => $card['in_stock'], 'image' => $card['image'],
            ];
        }
        return $out;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function cards(array $ids): array
    {
        $config = ($this->configProvider)();
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            $card = null !== $this->selfHeal
                ? $this->selfHeal->liveCard($id, $config)
                : $this->liveCard($id, $config);
            if (null === $card) {
                continue;
            }
            $row = $card->toArray();
            if (null !== $row['brand'] && null !== $this->brandCounter) {
                $row['brand']['count'] = max(0, (int) ($this->brandCounter)($row['brand']['key']));
            }
            $out[$id] = $row;
        }
        return $out;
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
                'count' => max(0, (int) $row['count']),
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
        $out = [];
        foreach ($matched as $row) {
            $key = (string) $row['key'];
            $out[] = ['key' => $key,
                'label' => '' !== trim((string) $row['label'])
                    ? (string) $row['label'] : ($labels[$key] ?? $key),
                'source' => 'taxonomy',
                'count' => max(0, (int) $row['count'])];
        }
        return $out;
    }

    /** @param array<string,mixed> $config */
    private function liveCard(int $id, array $config): ?DtoProductCard
    {
        $product = $this->source->product($id);
        if (null === $product || !IndexBuilder::isIndexable($product)) {
            return null;
        }
        return $this->adapter->card($product, $config);
    }
}
