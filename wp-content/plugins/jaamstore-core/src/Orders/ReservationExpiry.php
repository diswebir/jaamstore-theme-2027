<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Awaiting-order expiry (phase 6 doc 03 §7.2): exactly one
 * Action Scheduler action per order in group jaamstore-orders
 * with fixed args {order_id}, scheduled BEFORE publication and
 * deduped via as_has_scheduled_action. Execution re-reads the
 * order and cancels only while still jaam-awaiting — a paid or
 * confirmed order always wins the race, and cancelling releases
 * reservation + coupon usage through Woo's own hooks.
 */
final class ReservationExpiry
{
    public const HOOK = 'jaam_order_awaiting_expiry';
    public const GROUP = 'jaamstore-orders';
    public const META_EXPIRED_REASON = '_jaam_expired_unconfirmed';

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action(self::HOOK, [self::class, 'expire']);
        // Confirmation/cancel before the deadline unschedules.
        add_action('woocommerce_order_status_changed',
            [self::class, 'onStatusChanged'], 10, 3);
    }

    /** Expiry timestamp for a new mode-1 order. */
    public static function expiresAt(int $createdAt, int $expiryHours): int
    {
        return $createdAt + $expiryHours * 3600;
    }

    /**
     * Schedule the single expiry action (dedupe first). Returns
     * false when Action Scheduler is unavailable — publication
     * must then rely on the reconciliation sweep, never proceed
     * believing an action exists.
     */
    public static function schedule(int $orderId, int $when): bool
    {
        if (!function_exists('as_schedule_single_action')) {
            return false;
        }
        if (function_exists('as_has_scheduled_action')
            && as_has_scheduled_action(self::HOOK, [$orderId], self::GROUP)) {
            return true;
        }
        return (bool) as_schedule_single_action(
            $when, self::HOOK, [$orderId], self::GROUP);
    }

    public static function unschedule(int $orderId): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::HOOK, [$orderId], self::GROUP);
        }
    }

    /** Pure race decision: only a still-awaiting order expires. */
    public static function shouldExpire(
        string $status,
        int $expiresAt,
        int $now
    ): bool {
        return OrderStatusRegistrar::STATUS === $status
            && $expiresAt > 0 && $now >= $expiresAt;
    }

    /** Action Scheduler callback. */
    public static function expire($orderId = 0): void
    {
        $orderId = (int) $orderId;
        if ($orderId <= 0 || !function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order($orderId);
        if (!is_object($order)) {
            return;
        }
        $expiresAt = (int) $order->get_meta(
            StockReservation::META_EXPIRES_AT);
        if (!self::shouldExpire(
            (string) $order->get_status(), $expiresAt, time())) {
            return; // confirmed/paid/cancelled wins, no-op
        }
        $order->update_meta_data(self::META_EXPIRED_REASON, '1');
        $order->update_status('cancelled',
            'لغو خودکار به دلیل عدم تأیید در مهلت مقرر.');
    }

    /** Leaving awaiting for any reason drops the pending action. */
    public static function onStatusChanged($orderId, $from, $to): void
    {
        if (OrderStatusRegistrar::STATUS === (string) $from
            && OrderStatusRegistrar::STATUS !== (string) $to) {
            self::unschedule((int) $orderId);
        }
    }

    /** Remaining seconds for the seller waiting list (§8). */
    public static function remainingSeconds(int $expiresAt, int $now): int
    {
        return max(0, $expiresAt - $now);
    }
}
