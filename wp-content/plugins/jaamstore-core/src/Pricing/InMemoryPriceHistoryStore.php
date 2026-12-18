<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

final class InMemoryPriceHistoryStore implements PriceHistoryStore
{
    /** @var array<int,array<int,array<string,mixed>>> */
    public array $prices = [];
    /** @var array<int,array<string,mixed>> */
    public array $names = [];

    public function recordPrice(int $productId, ?int $regular, ?int $sale, string $source, int $actorId, int $at): bool
    {
        $this->prices[$productId][] = [
            'regular_price' => $regular, 'sale_price' => $sale,
            'source' => $source, 'actor_id' => $actorId, 'created_at' => $at,
        ];
        return true;
    }

    public function priceEntries(int $productId): array
    {
        return $this->prices[$productId] ?? [];
    }

    public function baselines(array $productIds, int $at): array
    {
        $out = [];
        foreach ($productIds as $id) {
            $out[(int) $id] = PriceHistory::baselineFromEntries($this->priceEntries((int) $id), $at);
        }
        return $out;
    }

    public function recordName(int $productId, string $title, string $normalized, int $at): bool
    {
        $this->names[] = ['product_id' => $productId, 'title' => $title,
            'normalized' => $normalized, 'abandoned_at' => null, 'created_at' => $at];
        return true;
    }

    public function abandonName(int $productId, string $normalized, int $at): bool
    {
        foreach ($this->names as $i => $row) {
            if ($row['product_id'] === $productId && $row['normalized'] === $normalized
                && null === $row['abandoned_at']) {
                $this->names[$i]['abandoned_at'] = $at;
            }
        }
        return true;
    }

    public function recentNames(int $since): array
    {
        return array_values(array_filter($this->names, static fn (array $r): bool =>
            null === $r['abandoned_at'] || (int) $r['abandoned_at'] >= $since));
    }

    public function pruneOlderThan(int $cutoff, int $nameCutoff): int
    {
        $deleted = 0;
        foreach ($this->prices as $productId => $entries) {
            $anchor = null;
            foreach ($entries as $i => $entry) {
                if ((int) $entry['created_at'] <= $cutoff) {
                    $anchor = $i;
                }
            }
            $kept = [];
            foreach ($entries as $i => $entry) {
                if ((int) $entry['created_at'] < $cutoff && $i !== $anchor) {
                    $deleted++;
                    continue;
                }
                $kept[] = $entry;
            }
            $this->prices[$productId] = $kept;
        }
        $before = count($this->names);
        $this->names = array_values(array_filter($this->names,
            static fn (array $r): bool => null === $r['abandoned_at']
                || (int) $r['abandoned_at'] >= $nameCutoff));
        return $deleted + ($before - count($this->names));
    }
}
