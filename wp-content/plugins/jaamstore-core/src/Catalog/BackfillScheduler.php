<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Background scheduling (§3.2.1): Action Scheduler group
 * `jaamstore-catalog`, fixed hook, FIXED EMPTY ARGS [] so the
 * unique/dedupe check always sees the same action; cursor and
 * version live only in core state. Without Action Scheduler,
 * WP-Cron + the same lock runs the same contract (00/02 §4).
 * Deactivation cancels both groups (integrator calls
 * unscheduleAll() from the deactivation hook).
 */
final class BackfillScheduler
{
    public const GROUP = 'jaamstore-catalog';
    public const ORDERS_GROUP = 'jaamstore-orders';
    public const HOOK_BACKFILL = 'jaam_catalog_backfill';
    public const HOOK_RECONCILE = 'jaam_catalog_reconcile';
    public const HOOK_SINGLE = 'jaam_catalog_index_single';

    /** Schedule one backfill chunk; a second one never queues. */
    public static function scheduleBackfill(): bool
    {
        return self::schedule(self::HOOK_BACKFILL);
    }

    public static function scheduleReconcile(): bool
    {
        return self::schedule(self::HOOK_RECONCILE);
    }

    /**
     * Single-product self-heal index. Args stay fixed [] per
     * §3.2.1; the product id is recorded in core state by the
     * caller (SelfHealService pending list) before scheduling.
     */
    public static function scheduleSingle(): bool
    {
        return self::schedule(self::HOOK_SINGLE);
    }

    private static function schedule(string $hook): bool
    {
        if (function_exists('as_schedule_single_action')) {
            if (function_exists('as_has_scheduled_action')
                && as_has_scheduled_action($hook, [], self::GROUP)) {
                return true; // dedupe: already queued
            }
            return 0 !== (int) as_schedule_single_action(time(), $hook, [], self::GROUP, true);
        }
        if (function_exists('wp_schedule_single_event')) {
            if (function_exists('wp_next_scheduled') && wp_next_scheduled($hook)) {
                return true;
            }
            return true === wp_schedule_single_event(time(), $hook, []);
        }
        return false;
    }

    /** Daily reconcile (drift check); idempotent registration. */
    public static function scheduleDailyReconcile(): bool
    {
        if (function_exists('as_schedule_recurring_action')) {
            if (function_exists('as_has_scheduled_action')
                && as_has_scheduled_action(self::HOOK_RECONCILE, [], self::GROUP)) {
                return true;
            }
            return 0 !== (int) as_schedule_recurring_action(
                time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::HOOK_RECONCILE, [], self::GROUP, true);
        }
        if (function_exists('wp_schedule_event') && function_exists('wp_next_scheduled')
            && !wp_next_scheduled(self::HOOK_RECONCILE)) {
            return true === wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::HOOK_RECONCILE, []);
        }
        return false;
    }

    /** Deactivation: cancel both groups, data/tables stay (§3.2.1). */
    public static function unscheduleAll(): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', [], self::GROUP);
            as_unschedule_all_actions('', [], self::ORDERS_GROUP);
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            foreach ([self::HOOK_BACKFILL, self::HOOK_RECONCILE, self::HOOK_SINGLE] as $hook) {
                wp_clear_scheduled_hook($hook);
            }
        }
    }
}
