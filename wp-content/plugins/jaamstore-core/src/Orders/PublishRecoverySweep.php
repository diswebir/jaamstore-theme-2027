<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

use JaamStoreCore\Security\OrderAntiAbuse;

/**
 * Publish-recovery + reconciliation sweep (doc 03 §4.1/§7.2):
 * every 15 minutes in group jaamstore-orders. Touches only
 * drafts whose idempotency lease expired and whose CAS takeover
 * wins; live-lease or completed records stay untouched, so
 * takeover + sweep never publish two orders. Also: awaiting
 * past deadline cancels, awaiting without expiry action gets
 * one, orphan drafts older than 30 min without tracking row
 * are deleted. Runs under the same mobile/coupon locks.
 */
final class PublishRecoverySweep
{
    public const HOOK = 'jaam_publish_recovery_sweep';
    public const GROUP = 'jaamstore-orders';

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action(self::HOOK, [self::class, 'run']);
        add_action('init', [self::class, 'schedule']);
    }

    public static function schedule(): void
    {
        if (function_exists('as_schedule_recurring_action')
            && function_exists('as_has_scheduled_action')
            && !as_has_scheduled_action(self::HOOK, [], self::GROUP)) {
            as_schedule_recurring_action(time() + 900, 900,
                self::HOOK, [], self::GROUP);
        }
    }

    /**
     * Pure eligibility: expired lease + linked draft, or orphan
     * draft older than 30 minutes with no tracking row.
     */
    public static function draftAction(
        ?int $leaseExpiresAt,
        bool $hasTrackingRow,
        int $draftAgeSeconds,
        bool $recordCompleted
    ): string {
        if ($recordCompleted) {
            return 'leave';
        }
        if (null !== $leaseExpiresAt) {
            return $leaseExpiresAt <= time() ? 'takeover' : 'leave';
        }
        return !$hasTrackingRow && $draftAgeSeconds > 1800
            ? 'delete_orphan' : 'leave';
    }

    public static function run(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !function_exists('wc_get_orders')) {
            return;
        }
        self::reconcileAwaiting();
        $table = (string) $wpdb->prefix . 'jaam_idempotency';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT scope, idempotency_key, order_id, owner_token,"
            . " lease_expires_at FROM {$table}"
            . " WHERE status = 'in_progress' AND order_id IS NOT NULL"
            . ' AND lease_expires_at < %s LIMIT 20',
            gmdate('Y-m-d H:i:s')
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        foreach ((array) $rows as $row) {
            self::recoverDraft($wpdb, $table, $row);
        }
        // Orphan drafts: no idempotency link, no tracking, >30min.
        $drafts = wc_get_orders([
            'status' => ['checkout-draft'],
            'limit' => 20,
            'return' => 'objects',
            'date_created' => '<' . (time() - 1800),
        ]);
        foreach ((array) $drafts as $draft) {
            $linked = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE order_id = %d",
                (int) $draft->get_id()));
            $tracking = TrackingCode::rowForOrder(
                $wpdb, (int) $draft->get_id());
            if (0 === $linked && null === $tracking
                && 'inquiry' === (string) $draft->get_meta(
                    '_jaam_order_mode')) {
                $draft->delete(true);
            }
        }
    }

    private static function recoverDraft(
        object $wpdb,
        string $table,
        array $row
    ): void {
        $order = function_exists('wc_get_order')
            ? wc_get_order((int) $row['order_id']) : null;
        if (!is_object($order)) {
            // Bound order deleted (publish failure path):
            // free the key instead of no-op until retention
            // (phase6 fix1 #10). CAS on owner+lease so a live
            // takeover is never deleted under it.
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE scope = %s"
                . ' AND idempotency_key = %s AND order_id = %d'
                . " AND status = 'in_progress'"
                . ' AND owner_token = %s AND lease_expires_at = %s',
                (string) $row['scope'],
                (string) $row['idempotency_key'],
                (int) $row['order_id'],
                (string) $row['owner_token'],
                (string) $row['lease_expires_at']));
            return;
        }
        if (OrderStatusRegistrar::STATUS
            === (string) $order->get_status()) {
            // Published but steps 6/7 incomplete: complete the
            // record WITH a redacted response (phase6 fix2
            // #13) — a bare completed row replayed an empty
            // answer to the customer's retry.
            self::completeRecord($wpdb, $table, $row, $order);
            return;
        }
        if ('checkout-draft' !== (string) $order->get_status()) {
            return;
        }
        // CAS takeover on (lease_expires_at, owner_token).
        $token = bin2hex(random_bytes(16));
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET owner_token = %s, lease_expires_at = %s"
            . ' WHERE scope = %s AND idempotency_key = %s'
            . " AND status = 'in_progress' AND owner_token = %s"
            . ' AND lease_expires_at = %s',
            $token, gmdate('Y-m-d H:i:s', time() + 120),
            (string) $row['scope'], (string) $row['idempotency_key'],
            (string) $row['owner_token'],
            (string) $row['lease_expires_at']
        ));
        if (1 !== (int) $taken) {
            return; // another owner won; leave it
        }
        $mobile = OrderInput::normalizeMobile(
            (string) $order->get_billing_phone());
        $lock = OrderAntiAbuse::mobileLockName($mobile);
        $got = $wpdb->get_var($wpdb->prepare(
            'SELECT GET_LOCK(%s, 10)', $lock));
        if (1 !== (int) $got) {
            return; // retry next sweep
        }
        try {
            $tracking = TrackingCode::rowForOrder(
                $wpdb, (int) $order->get_id());
            $expiresAt = (int) $order->get_meta(
                StockReservation::META_EXPIRES_AT);
            $complete = null !== $tracking
                && $expiresAt > time()
                && [] !== $order->get_items();
            // Tri-state (fix3 #8): a transient failure (coupon
            // lock timeout under contention, reservation
            // exception) leaves the complete draft + record
            // for the next sweep — only a definitively
            // incomplete/expired/exceeded draft is deleted.
            $transient = false;
            if ($complete) {
                // Continue the sequence: reserve (idempotent in
                // Woo), expiry action, publish once.
                try {
                    StockReservation::reserve($order);
                } catch (\Throwable) {
                    $transient = true;
                }
            }
            if ($complete && !$transient) {
                // Coupon step replayed like OrderCreator
                // (phase6 fix1 #14/#18): usage check + count
                // under the coupon locks before publication,
                // never publish uncounted.
                $coupon = self::couponStep($wpdb, $order);
                $transient = 'transient' === $coupon;
                $complete = 'ok' === $coupon;
            }
            if ($transient) {
                return; // next sweep retries; finally unlocks
            }
            if ($complete) {
                ReservationExpiry::schedule(
                    (int) $order->get_id(), $expiresAt);
                // Checked (phase6 fix2 #14): a false return
                // leaves the record in_progress for the next
                // sweep instead of completing a lost draft.
                $published = $order->update_status(
                    OrderStatusRegistrar::STATUS,
                    'انتشار بازیابی‌شده پس از وقفه ثبت سفارش.');
                if ($published || OrderStatusRegistrar::STATUS
                        === (string) $order->get_status()) {
                    self::completeRecord($wpdb, $table, $row, $order);
                }
            } else {
                // Incomplete/expired draft: return coupon usage via
                // cancelled transition, release, delete, end record.
                StockReservation::release($order);
                ReservationExpiry::unschedule((int) $order->get_id());
                TrackingCode::discard($wpdb, (int) $order->get_id());
                $order->update_status('cancelled');
                $order->delete(true);
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$table} WHERE scope = %s"
                    . ' AND idempotency_key = %s',
                    (string) $row['scope'],
                    (string) $row['idempotency_key']));
            }
        } finally {
            $wpdb->query($wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * Complete an idempotency record for a published order
     * with the redacted DTO (code null + last4), so a retry
     * replays the real outcome, never an empty response.
     */
    private static function completeRecord(
        object $wpdb,
        string $table,
        array $row,
        object $order
    ): void {
        $tracking = TrackingCode::rowForOrder(
            $wpdb, (int) $order->get_id());
        $last4 = null === $tracking
            ? '' : (string) $tracking['code_last4'];
        $dto = OrderDto::fromOrder($order, null, $last4, true);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'completed',"
            . ' response_redacted = %s, code_last4 = %s'
            . ' WHERE scope = %s AND idempotency_key = %s',
            (string) json_encode($dto), $last4,
            (string) $row['scope'], (string) $row['idempotency_key']));
    }

    /**
     * Coupon usage check + count for a recovered draft,
     * mirroring OrderCreator step 5. Tri-state (fix3 #8):
     * 'ok' publish, 'exceeded' definitive cap (draft is
     * discarded), 'transient' lock/exception (draft stays
     * for the next sweep, never deleted on a lock timeout).
     */
    private static function couponStep(
        object $wpdb,
        object $order
    ): string {
        $codes = method_exists($order, 'get_coupon_codes')
            ? (array) $order->get_coupon_codes() : [];
        if ([] === $codes) {
            return 'ok';
        }
        try {
            $ids = [];
            foreach ($codes as $code) {
                $coupon = new \WC_Coupon((string) $code);
                if ((int) $coupon->get_id() > 0) {
                    $ids[] = (int) $coupon->get_id();
                }
            }
        } catch (\Throwable) {
            return 'transient';
        }
        if ([] === $ids) {
            return 'ok';
        }
        if (!CouponUsageGuard::acquireLocks($wpdb, $ids)) {
            return 'transient';
        }
        try {
            foreach ($ids as $id) {
                $fresh = new \WC_Coupon($id);
                if (CouponUsageGuard::usageExceeded(
                    $wpdb, $fresh, (int) $order->get_customer_id(),
                    (string) $order->get_billing_phone(),
                    (string) $order->get_billing_email(),
                    (int) $order->get_id())) {
                    return 'exceeded';
                }
            }
            if (function_exists('wc_update_coupon_usage_counts')) {
                wc_update_coupon_usage_counts((int) $order->get_id());
            }
            return 'ok';
        } catch (\Throwable) {
            return 'transient';
        } finally {
            CouponUsageGuard::releaseLocks($wpdb, $ids);
        }
    }

    /** Awaiting reconciliation: overdue cancels, missing action added. */
    private static function reconcileAwaiting(): void
    {
        $orders = wc_get_orders([
            'status' => [OrderStatusRegistrar::STATUS],
            'limit' => 100,
            'orderby' => 'date',
            'order' => 'ASC',
            'return' => 'objects',
        ]);
        foreach ((array) $orders as $order) {
            $expiresAt = (int) $order->get_meta(
                StockReservation::META_EXPIRES_AT);
            if ($expiresAt <= 0) {
                // Missing expiry meta (crash mid-sequence):
                // derive from creation + panel hours and store
                // it, never leave an awaiting order immortal.
                $created = method_exists($order, 'get_date_created')
                    && $order->get_date_created()
                    ? (int) $order->get_date_created()->getTimestamp()
                    : time();
                $expiresAt = ReservationExpiry::expiresAt(
                    $created, StockReservation::expiryHours());
                $order->update_meta_data(
                    StockReservation::META_EXPIRES_AT,
                    (string) $expiresAt);
                $order->save_meta_data();
            }
            if (ReservationExpiry::shouldExpire(
                (string) $order->get_status(), $expiresAt, time())) {
                ReservationExpiry::expire((int) $order->get_id());
            } elseif (function_exists('as_has_scheduled_action')
                && !as_has_scheduled_action(
                    ReservationExpiry::HOOK,
                    [(int) $order->get_id()],
                    ReservationExpiry::GROUP)) {
                ReservationExpiry::schedule(
                    (int) $order->get_id(), $expiresAt);
            }
        }
    }
}
