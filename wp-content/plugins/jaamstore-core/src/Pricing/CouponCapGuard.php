<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\WooRequestParse;

/**
 * Seller coupon caps + single-price anomaly guard (JS-P2-T56;
 * hook wiring on the named Woo hooks is in PricingHooks). Error
 * shapes are canon: save-time rejection is
 * coupon_cap_exceeded/seller_cap; aggregate cart rejection is
 * coupon_invalid/aggregate_cap.
 *
 * Cap source (owner decision, closure round): there is NO fixed
 * percent in code. The seller percent cap is derived from
 * percent coupons created by an administrator (manage_options
 * author, not seller-stamped, published, unexpired) — reading it
 * from the seller's own coupons would be circular. The derived
 * cap is the SMALLEST such admin percent, so an admin campaign
 * coupon never raises the seller ceiling. When no admin percent
 * coupon exists the cap is null and every seller coupon save /
 * seller-coupon aggregate is rejected fail-closed; the UI says
 * so plainly and asks the admin to create a percent coupon.
 */
final class CouponCapGuard
{
    public const MAX_EXPIRY_DAYS = 30;

    /**
     * Derive the seller percent cap from coupon rows. Row keys:
     * discount_type, amount, author_is_admin (bool),
     * seller_stamped (bool), status (?string, publish required
     * when present), expired (bool). Returns the smallest valid
     * admin percent, or null when none exists (fail-closed).
     *
     * @param array<int,array<string,mixed>> $coupons
     */
    public static function deriveCapPercent(array $coupons): ?float
    {
        $cap = null;
        foreach ($coupons as $coupon) {
            if (!is_array($coupon)
                || 'percent' !== (string) ($coupon['discount_type'] ?? '')
                || empty($coupon['author_is_admin'])
                || !empty($coupon['seller_stamped'])
                || !empty($coupon['expired'])
                || (isset($coupon['status'])
                    && 'publish' !== (string) $coupon['status'])) {
                continue;
            }
            $amount = WooRequestParse::decimal($coupon['amount'] ?? 0);
            if (null === $amount || !is_finite($amount)
                || $amount <= 0 || $amount > 100) {
                continue;
            }
            $cap = null === $cap ? $amount : min($cap, $amount);
        }
        return $cap;
    }

    /** @var array{cap:?float}|null per-request resolved cap */
    private static ?array $resolvedCap = null;

    /**
     * Resolve the cap from live Woo coupons (published percent
     * coupons whose author holds manage_options and which carry
     * no seller stamp). $load injects rows for unit tests; the
     * production loader is one bounded ids query + meta reads.
     * Result is cached per request only.
     *
     * @param null|callable():array<int,array<string,mixed>> $load
     */
    public static function adminCouponCapPercent(?callable $load = null): ?float
    {
        if (null !== $load) {
            return self::deriveCapPercent((array) $load());
        }
        if (null !== self::$resolvedCap) {
            return self::$resolvedCap['cap'];
        }
        $cap = null;
        if (function_exists('get_posts') && function_exists('get_post_meta')) {
            $ids = (array) get_posts([
                'post_type' => 'shop_coupon', 'post_status' => 'publish',
                'posts_per_page' => 500, 'no_found_rows' => true,
                'fields' => 'ids', 'update_post_term_cache' => false,
                'meta_query' => [[
                    'key' => 'discount_type', 'value' => 'percent',
                ]],
            ]);
            $rows = [];
            foreach ($ids as $id) {
                $id = (int) $id;
                $author = function_exists('get_post_field')
                    ? (int) get_post_field('post_author', $id) : 0;
                $expires = (int) get_post_meta($id, 'date_expires', true);
                $rows[] = [
                    'discount_type' => (string) get_post_meta($id, 'discount_type', true),
                    'amount' => get_post_meta($id, 'coupon_amount', true),
                    'author_is_admin' => $author > 0
                        && function_exists('user_can')
                        && (bool) user_can($author, 'manage_options'),
                    'seller_stamped' => 'yes' === (string) get_post_meta(
                        $id, '_jaam_seller_coupon', true),
                    'status' => 'publish',
                    'expired' => $expires > 0 && $expires < time(),
                ];
            }
            $cap = self::deriveCapPercent($rows);
        }
        self::$resolvedCap = ['cap' => $cap];
        return $cap;
    }

    /** Forget the per-request cap (tests / long-running CLI). */
    public static function resetCapCache(): void
    {
        self::$resolvedCap = null;
    }

    /** A usable cap is finite and inside (0, 100]. */
    private static function usableCap(?float $capPercent): bool
    {
        return null !== $capPercent && is_finite($capPercent)
            && $capPercent > 0 && $capPercent <= 100;
    }

    /**
     * Validate a seller coupon save. $coupon keys: discount_type,
     * amount, minimum_amount, expiry_days_from_creation (null = none),
     * usage_limit (?int), usage_limit_per_user (?int),
     * free_shipping (bool — the separate Woo flag; a percent coupon
     * with free shipping is still forbidden for the seller).
     *
     * @return array{ok:bool,error:?string,reason:?string,stamp:array<string,mixed>}
     */
    public static function validateSellerCoupon(array $coupon, ?float $capPercent = null): array
    {
        $reject = static fn (): array => [
            'ok' => false, 'error' => 'coupon_cap_exceeded', 'reason' => 'seller_cap',
            'stamp' => ['_jaam_seller_coupon' => 'yes', 'individual_use' => 'yes'],
        ];
        $type = (string) ($coupon['discount_type'] ?? '');
        // Decimal mirror (r8): a string amount judges as
        // Woo's setter stores it ("3e1" percent = 31).
        $amount = WooRequestParse::decimal($coupon['amount'] ?? 0) ?? NAN;
        // Decision layer is fail-closed on non-finite numbers
        // (fix round 2, security T7): NaN comparisons are all
        // false, so amount=NaN previously validated ok.
        $minimum = WooRequestParse::decimal(
            $coupon['minimum_amount'] ?? 0) ?? NAN;
        if (!is_finite($amount) || !is_finite($minimum)) {
            return $reject();
        }
        if (!empty($coupon['free_shipping'])) {
            return $reject(); // no reliable equivalent cap (canon)
        }
        // No admin percent coupon = no seller cap = fail-closed.
        if (!self::usableCap($capPercent)) {
            return $reject();
        }
        if ('percent' === $type) {
            if ($amount <= 0 || $amount > $capPercent) {
                return $reject();
            }
        } elseif ('fixed_cart' === $type) {
            $min = $minimum;
            if ($min <= 0 || $amount <= 0 || $amount > $min * $capPercent / 100.0) {
                return $reject();
            }
        } else {
            // fixed_product / free_shipping have no reliable equivalent
            // cap at save time: forbidden for the seller (canon).
            return $reject();
        }
        $expiry = $coupon['expiry_days_from_creation'] ?? null;
        if (null === $expiry || !is_numeric($expiry) || !is_finite((float) $expiry)
            || (int) $expiry < 0 || (int) $expiry > self::MAX_EXPIRY_DAYS) {
            return $reject();
        }
        $limit = $coupon['usage_limit'] ?? null;
        if (null === $limit || !is_numeric($limit) || !is_finite((float) $limit)
            || (int) $limit <= 0) {
            return $reject();
        }
        $perUser = $coupon['usage_limit_per_user'] ?? null;
        if (null !== $perUser && (!is_numeric($perUser) || !is_finite((float) $perUser)
            || (int) $perUser <= 0 || (int) $perUser > (int) $limit)) {
            return $reject();
        }
        return [
            'ok' => true, 'error' => null, 'reason' => null,
            // Stamp on EVERY seller save; individual_use forced on.
            'stamp' => ['_jaam_seller_coupon' => 'yes', 'individual_use' => 'yes'],
        ];
    }

    /**
     * Aggregate cap: if any seller-stamped coupon is on the order,
     * total coupon discount <= cap% of items subtotal (pre
     * shipping/tax); no admin-derived cap rejects any discount.
     *
     * @return array{ok:bool,error:?string,reason:?string}
     */
    public static function validateAggregate(float $itemsSubtotal, float $totalDiscount, bool $hasSellerCoupon, ?float $capPercent = null): array
    {
        if ($hasSellerCoupon
            && (!is_finite($itemsSubtotal) || !is_finite($totalDiscount))) {
            return ['ok' => false, 'error' => 'coupon_invalid', 'reason' => 'aggregate_cap'];
        }
        if ($hasSellerCoupon && $totalDiscount > 0
            && !self::usableCap($capPercent)) {
            return ['ok' => false, 'error' => 'coupon_invalid', 'reason' => 'aggregate_cap'];
        }
        if ($hasSellerCoupon && $itemsSubtotal > 0
            && $totalDiscount > $itemsSubtotal * $capPercent / 100.0) {
            return ['ok' => false, 'error' => 'coupon_invalid', 'reason' => 'aggregate_cap'];
        }
        return ['ok' => true, 'error' => null, 'reason' => null];
    }

    /**
     * Prospective aggregate check at coupon validation time: the
     * discount THIS coupon will add counts before it is applied
     * (fix round 1 wp-woo #2 — checking only the pre-existing cart
     * discount let the first 90% coupon through, and a seller
     * coupon already in the cart must cap a later admin coupon).
     */
    public static function validateAggregateProspective(
        float $itemsSubtotal,
        float $existingDiscount,
        float $thisCouponDiscount,
        bool $hasSellerCoupon,
        ?float $capPercent = null
    ): array {
        return self::validateAggregate(
            $itemsSubtotal,
            $existingDiscount + max(0.0, $thisCouponDiscount),
            $hasSellerCoupon,
            $capPercent
        );
    }

    /** Estimated discount a coupon adds on a subtotal (cap check). */
    public static function estimateDiscount(string $type, float $amount, float $itemsSubtotal): float
    {
        if (!is_finite($amount) || !is_finite($itemsSubtotal)) {
            return INF; // unmeasurable discount breaches any cap
        }
        return match ($type) {
            'percent' => $itemsSubtotal * $amount / 100.0,
            'fixed_cart', 'fixed_product' => $amount,
            default => 0.0,
        };
    }

    /**
     * Single price edit guard (§7.1): >20% step or >20% cumulative
     * drop, zero/negative or sale>=regular = reject for seller;
     * 10-20% step/cumulative = second confirm with reason required.
     *
     * @return array{decision:string,reasons:string[]} decision: allow|confirm|reject
     */
    public static function singlePriceDecision(
        ?int $oldRegular,
        ?int $newRegular,
        ?int $oldSale,
        ?int $newSale,
        ?int $baselineRegular = null,
        ?int $baselineSale = null,
        bool $isAdmin = false,
        bool $confirmedWithReason = false
    ): array {
        if ($isAdmin) {
            return ['decision' => 'allow', 'reasons' => []];
        }
        $hard = PriceMath::anomalyReasons($oldRegular, $newRegular, $oldSale, $newSale, $baselineRegular, $baselineSale);
        if ([] !== $hard) {
            return ['decision' => 'reject', 'reasons' => $hard];
        }
        $needsConfirm = false;
        foreach ([[$oldRegular, $newRegular], [$oldSale, $newSale]] as [$old, $new]) {
            $pct = PriceMath::percentChange($old, $new);
            if (null !== $pct && abs($pct) >= 10.0) {
                $needsConfirm = true;
            }
        }
        foreach ([[$baselineRegular, $newRegular], [$baselineSale ?? $baselineRegular, $newSale]] as [$base, $new]) {
            $pct = PriceMath::percentChange($base, $new);
            if (null !== $pct && $pct <= -10.0) {
                $needsConfirm = true;
            }
        }
        if ($needsConfirm && !$confirmedWithReason) {
            return ['decision' => 'confirm', 'reasons' => ['second_confirm_required']];
        }
        return ['decision' => 'allow', 'reasons' => []];
    }
}
