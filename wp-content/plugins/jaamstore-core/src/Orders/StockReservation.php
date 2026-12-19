<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Per-order stock reservation (phase 6 doc 03 §7.1): Woo's own
 * wc_reserve_stock_for_order / wc_release_stock_for_order and
 * wc_maybe_reduce_stock_levels path only — core never moves
 * physical stock itself and never touches the global
 * woocommerce_hold_stock_minutes option. Mode-1 hold minutes
 * come solely from the woocommerce_order_hold_stock_minutes
 * filter for Jaam-marked mode-1 orders: panel hours × 60 + 60
 * safety margin past order expiry. Mode-2 pending keeps stock
 * Woo behaviour untouched.
 */
final class StockReservation
{
    public const META_MARKER = '_jaam_order_mode';
    public const META_EXPIRES_AT = '_jaam_awaiting_expires_at';
    public const SAFETY_MINUTES = 60;

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        add_filter('woocommerce_order_hold_stock_minutes',
            [self::class, 'holdMinutes'], 10, 2);
    }

    /** Panel expiry hours (tab 6), governing default 48. */
    public static function expiryHours(): int
    {
        $hours = 48;
        if (class_exists('JaamStoreCore\\Options\\OptionsStore')) {
            try {
                $values = \JaamStoreCore\Options\OptionsStore::make()->get();
                if (isset($values['order_expiry_hours'])) {
                    $hours = (int) $values['order_expiry_hours'];
                }
            } catch (\Throwable) {
                $hours = 48;
            }
        }
        return max(1, min(720, $hours));
    }

    /** Hold minutes for a mode-1 order: expiry + safety margin. */
    public static function holdMinutesFor(int $expiryHours): int
    {
        return $expiryHours * 60 + self::SAFETY_MINUTES;
    }

    /**
     * Filter: only Jaam mode-1 orders get the panel-derived hold;
     * every other order keeps Woo's value (global option intact).
     *
     * @param mixed $minutes Woo-computed minutes
     * @param mixed $order WC_Order|null
     * @return mixed
     */
    public static function holdMinutes($minutes, $order = null)
    {
        if (is_object($order) && method_exists($order, 'get_meta')
            && 'inquiry' === (string) $order->get_meta(self::META_MARKER)) {
            return self::holdMinutesFor(self::expiryHours());
        }
        return $minutes;
    }

    /**
     * Reserve on the checkout-draft before publication (§4.1
     * step 3). Woo throws on shortage; the caller aborts the
     * publish sequence and names the short item.
     *
     * @throws \Throwable Woo reserve exception on shortage
     */
    public static function reserve(object $order): void
    {
        if (function_exists('wc_reserve_stock_for_order')) {
            wc_reserve_stock_for_order($order);
        }
    }

    /** Idempotent release; never returns more than reserved. */
    public static function release(object $order): void
    {
        if (function_exists('wc_release_stock_for_order')) {
            wc_release_stock_for_order($order);
        }
    }

    /**
     * Quantity edit after reservation (§7.1 matrix): an increase
     * needs a delta reservation, a decrease lowers the reserved
     * row by the same amount. Pure decision; Woo applies it.
     *
     * @return array{ok:bool,delta:int,reason:?string}
     */
    public static function quantityDelta(
        int $reservedQty,
        int $newQty,
        int $availableQty
    ): array {
        if ($newQty < 0) {
            return ['ok' => false, 'delta' => 0, 'reason' => 'negative'];
        }
        $delta = $newQty - $reservedQty;
        if ($delta > 0 && $delta > $availableQty) {
            return ['ok' => false, 'delta' => $delta,
                    'reason' => 'insufficient_stock'];
        }
        return ['ok' => true, 'delta' => $delta, 'reason' => null];
    }

    /**
     * Transition × stock/coupon matrix (§7.1, single ruling) as
     * data so gates and tests read one source.
     *
     * @return array<string,array{reserved:bool,physical:string,coupon:string}>
     */
    public static function transitionMatrix(): array
    {
        return [
            'checkout-draft' => ['reserved' => true,
                'physical' => 'none', 'coupon' => 'explicit_under_lock'],
            'jaam-awaiting' => ['reserved' => true,
                'physical' => 'none', 'coupon' => 'counted_cancel_returns'],
            'pending' => ['reserved' => true,
                'physical' => 'none', 'coupon' => 'auto_cancel_returns'],
            'on-hold' => ['reserved' => false,
                'physical' => 'reduce_once', 'coupon' => 'auto_if_not_counted'],
            'processing' => ['reserved' => false,
                'physical' => 'reduce_once', 'coupon' => 'auto_if_not_counted'],
            'completed' => ['reserved' => false,
                'physical' => 'reduce_once', 'coupon' => 'auto_if_not_counted'],
            'cancelled' => ['reserved' => false,
                'physical' => 'restore_once_if_reduced',
                'coupon' => 'returns_if_counted'],
            'failed' => ['reserved' => false,
                'physical' => 'restore_once_if_reduced',
                'coupon' => 'returns'],
            'refunded' => ['reserved' => false,
                'physical' => 'restock_only_explicit',
                'coupon' => 'never_auto_returns'],
        ];
    }
}
