<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * 30-day cumulative baseline service (§7.1): every price-change
 * path records here (single, quick/bulk, REST, bulk/CSV, batch
 * rollback); the seller cannot edit or delete history. Baseline =
 * last recorded price at 30 days ago; a younger product uses its
 * first recorded price; a migrated product with no history seeds
 * its current price as the first record. Sale baseline falls back
 * to the regular baseline when no sale existed then.
 */
final class PriceHistory
{
    public const BASELINE_WINDOW = 2592000; // 30 days

    /** @var callable():int */
    private $clock;

    public function __construct(private PriceHistoryStore $store, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public static function make(): ?self
    {
        return isset($GLOBALS['wpdb']) && is_object($GLOBALS['wpdb'])
            ? new self(new WpdbPriceHistoryStore($GLOBALS['wpdb'])) : null;
    }

    public function store(): PriceHistoryStore
    {
        return $this->store;
    }

    public function record(int $productId, ?int $regular, ?int $sale, string $source, int $actorId): bool
    {
        if ($productId <= 0) {
            return false;
        }
        return $this->store->recordPrice($productId, $regular, $sale, $source, $actorId, ($this->clock)());
    }

    /**
     * Baseline for one product; seeds history from the current
     * price when none exists (migrated product, §7.1).
     *
     * @return array{regular:?int,sale:?int}
     */
    public function baseline(int $productId, ?int $currentRegular = null, ?int $currentSale = null, int $actorId = 0): array
    {
        $entries = $this->store->priceEntries($productId);
        if ([] === $entries
            && (null !== $currentRegular || null !== $currentSale)) {
            $this->record($productId, $currentRegular, $currentSale, 'seed', $actorId);
            return ['regular' => $currentRegular, 'sale' => $currentSale];
        }
        return self::baselineFromEntries($entries, ($this->clock)());
    }

    /**
     * @param array<int,array{regular_price:?int,sale_price:?int,created_at:int}> $entries oldest first
     * @return array{regular:?int,sale:?int}
     */
    public static function baselineFromEntries(array $entries, int $now): array
    {
        if ([] === $entries) {
            return ['regular' => null, 'sale' => null];
        }
        $cutoff = $now - self::BASELINE_WINDOW;
        // Null entries are clears, not prices (fix round 10):
        // a product created unpriced (null entry), priced,
        // then cleared must keep its priced baseline — the
        // old first-entry rule read the leading null and
        // let clear->reprice reset the cap. Baseline = the
        // priced state at the cutoff when priced then, else
        // the first priced entry inside the window (young
        // or recently-first-priced product); priced only
        // before the window and cleared since = expired.
        $priced = static fn (array $e): bool =>
            null !== ($e['regular_price'] ?? null)
            || null !== ($e['sale_price'] ?? null);
        $atCutoff = null;
        $firstPricedInWindow = null;
        foreach ($entries as $entry) {
            if ((int) $entry['created_at'] <= $cutoff) {
                $atCutoff = $entry;
            } elseif (null === $firstPricedInWindow && $priced($entry)) {
                $firstPricedInWindow = $entry;
            }
        }
        $chosen = null !== $atCutoff && $priced($atCutoff)
            ? $atCutoff : $firstPricedInWindow;
        if (null === $chosen) {
            return ['regular' => null, 'sale' => null];
        }
        return [
            'regular' => $chosen['regular_price'] ?? null,
            'sale' => $chosen['sale_price'] ?? null,
        ];
    }
}
