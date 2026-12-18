<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Canon tab-5 arithmetic (plan 02/01 §6 tab 5): integer toman only,
 * half-up rounding to the nearest 100 toman, zero floor, 20% anomaly cap.
 */
final class PriceMath
{
    public const ANOMALY_CAP_PERCENT = 20.0;
    public const ROUND_STEP = 100;

    /** Half-up to nearest 100; negatives floor at 0 (canon zero floor). */
    public static function round100(int|float $toman): int
    {
        if ($toman <= 0) {
            return 0;
        }
        return (int) (floor(($toman + 50) / self::ROUND_STEP) * self::ROUND_STEP);
    }

    /**
     * Apply a signed percent to an integer-toman price.
     * Percent may be fractional (e.g. 2.5); result is integer toman,
     * half-up rounded to 100. A null/empty base stays null (no price
     * is invented for an unpriced/inquiry row).
     */
    public static function applyPercent(?int $base, float $percent): ?int
    {
        if (null === $base) {
            return null;
        }
        // Non-finite percent (fix round 4: draft "1e999" -> INF
        // in user meta) never becomes a price: null = invalid
        // row upstream, not an INF/0 toman write.
        if (!is_finite($percent)) {
            return null;
        }
        return self::round100($base * (100.0 + $percent) / 100.0);
    }

    /** Signed percent change old->new, or null when old is empty/zero. */
    public static function percentChange(?int $old, ?int $new): ?float
    {
        if (null === $old || 0 === $old || null === $new) {
            return null;
        }
        return ($new - $old) * 100.0 / $old;
    }

    /**
     * Anomaly reasons for one proposed row (canon): |change| > 20%,
     * cumulative drop vs the 30-day baseline > 20%, zero/negative new
     * regular price, or sale >= regular. Empty array = healthy.
     *
     * @return string[] reason codes
     */
    public static function anomalyReasons(
        ?int $oldRegular,
        ?int $newRegular,
        ?int $oldSale,
        ?int $newSale,
        ?int $baselineRegular = null,
        ?int $baselineSale = null
    ): array {
        $reasons = [];
        if (null !== $newRegular && $newRegular <= 0) {
            $reasons[] = 'zero_or_negative';
        }
        if (null !== $newSale && null !== $newRegular && $newSale >= $newRegular) {
            $reasons[] = 'sale_not_below_regular';
        }
        foreach ([[$oldRegular, $newRegular], [$oldSale, $newSale]] as [$old, $new]) {
            $pct = self::percentChange($old, $new);
            if (null !== $pct && abs($pct) > self::ANOMALY_CAP_PERCENT) {
                $reasons[] = 'change_over_20_percent';
                break;
            }
        }
        // A brand-new sale price is measured against the regular
        // price it discounts (security S3): sale 100 beside regular
        // 10,000,000 is a ~100% drop, not a null-baseline pass.
        // Same for a first regular price on an unpriced/inquiry row
        // when a baseline exists.
        if (null === $oldSale && null !== $newSale) {
            $reference = $baselineRegular ?? $oldRegular ?? $newRegular;
            $pct = self::percentChange($reference, $newSale);
            if (null !== $pct && $pct < -self::ANOMALY_CAP_PERCENT) {
                $reasons[] = 'new_sale_deep_discount';
            }
        }
        if (null === $oldRegular && null !== $newRegular && null !== $baselineRegular) {
            $pct = self::percentChange($baselineRegular, $newRegular);
            if (null !== $pct && $pct < -self::ANOMALY_CAP_PERCENT) {
                $reasons[] = 'cumulative_drop_over_20_percent';
            }
        }
        // Cumulative 30-day drop (§7.1): sale baseline falls back to the
        // regular baseline when no sale existed at baseline time.
        $pairs = [
            [$baselineRegular, $newRegular],
            [$baselineSale ?? $baselineRegular, $newSale],
        ];
        foreach ($pairs as [$base, $new]) {
            $pct = self::percentChange($base, $new);
            if (null !== $pct && $pct < -self::ANOMALY_CAP_PERCENT) {
                $reasons[] = 'cumulative_drop_over_20_percent';
                break;
            }
        }
        return array_values(array_unique($reasons));
    }
}
