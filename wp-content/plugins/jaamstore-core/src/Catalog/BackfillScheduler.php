<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Background scheduling (§3.2.1, phase-3 fix round 1 builder A):
 * Action Scheduler group `jaamstore-catalog`, fixed hooks.
 *
 * Audit wp-woo 1: the old fixed-empty-args + as_has_scheduled_
 * action dedupe saw the RUNNING chunk itself (AS checks
 * pending+in-progress), so a backfill over one chunk never
 * scheduled its continuation and stalled forever; the same
 * mechanism swallowed single-product retries. Continuation
 * actions therefore carry distinct args — backfill [cursor_id],
 * single [product_id], drain [0] — while cursor/pending truth
 * stays in core state, and dedupe counts only a PENDING action
 * with identical hook+args+group as "already queued". A
 * schedule that neither queued nor was already pending returns
 * false so callers record it and revival can reschedule.
 *
 * Without Action Scheduler, WP-Cron runs the same contract
 * (distinct args also avoid WP-Cron's duplicate window).
 * Deactivation/uninstall cancel both groups.
 */
final class BackfillScheduler
{
    public const GROUP = 'jaamstore-catalog';
    public const ORDERS_GROUP = 'jaamstore-orders';
    public const HOOK_BACKFILL = 'jaam_catalog_backfill';
    public const HOOK_RECONCILE = 'jaam_catalog_reconcile';
    public const HOOK_SINGLE = 'jaam_catalog_index_single';

    /**
     * Injected scheduler backend (unit tests simulate pinned AS
     * semantics); null = build from WP/AS functions.
     *
     * @var null|array<string,callable>
     */
    private static ?array $backend = null;

    /** @param null|array<string,callable> $backend */
    public static function setBackend(?array $backend): void
    {
        self::$backend = $backend;
    }

    /**
     * Schedule one backfill chunk. $args is [] for a fresh start
     * and [cursor_id] for a continuation, so the running chunk
     * never dedupes its own successor. True when queued now or
     * an identical chunk is already pending.
     *
     * @param list<int> $args
     */
    public static function scheduleBackfill(array $args = [], ?int $when = null): bool
    {
        return self::schedule(self::HOOK_BACKFILL, $args, $when);
    }

    public static function scheduleReconcile(?int $when = null): bool
    {
        return self::schedule(self::HOOK_RECONCILE, [], $when);
    }

    /**
     * Single-product index. Args [product_id] dedupe per product
     * while pending and never collide with the running handler
     * of another product; [0] is the drain continuation that
     * re-checks the pending queue (retry/backoff/overflow).
     */
    public static function scheduleSingle(int $productId = 0, ?int $when = null): bool
    {
        return self::schedule(self::HOOK_SINGLE, [$productId], $when);
    }

    /** Any pending backfill chunk (any args)? Revival check. */
    public static function hasPendingBackfill(): bool
    {
        $backend = self::backend();
        return null !== $backend
            && (bool) ($backend['has_pending'])(self::HOOK_BACKFILL, null, self::GROUP);
    }

    /** Any pending single/drain action (any args)? Revival check. */
    public static function hasPendingSingle(): bool
    {
        $backend = self::backend();
        return null !== $backend
            && (bool) ($backend['has_pending'])(self::HOOK_SINGLE, null, self::GROUP);
    }

    /** @param list<int> $args */
    private static function schedule(string $hook, array $args, ?int $when): bool
    {
        $backend = self::backend();
        if (null === $backend) {
            return false;
        }
        $id = (int) ($backend['schedule_single'])(
            $when ?? time(), $hook, $args, self::GROUP);
        if ($id > 0) {
            return true;
        }
        // Unique scheduling refused: already queued counts as
        // success only when an identical action is PENDING.
        // A merely RUNNING twin is exactly the stall being fixed.
        return (bool) ($backend['has_pending'])($hook, $args, self::GROUP);
    }

    /** Any pending/running daily reconcile occurrence? */
    public static function hasDailyReconcile(): bool
    {
        $backend = self::backend();
        if (null === $backend || !isset($backend['has_pending'])) {
            return false;
        }
        return (bool) ($backend['has_pending'])(
                self::HOOK_RECONCILE, [], self::GROUP)
            || (isset($backend['has_running'])
                && (bool) ($backend['has_running'])(
                    self::HOOK_RECONCILE, [], self::GROUP));
    }

    /**
     * Revive the daily reconcile chain (fix round 2, audit
     * wp-woo 4): if the recurring action was deleted (AS
     * cleanup, manual group cancel) nothing re-registered it
     * until the next schema drift, so daily drift checks slept
     * silently. Called from the throttled init check; a live
     * chain (pending or running occurrence) is left alone.
     */
    public static function reviveDailyReconcile(): bool
    {
        if (self::hasDailyReconcile()) {
            return true;
        }
        return self::scheduleDailyReconcile();
    }

    /** Daily reconcile (drift check); idempotent registration. */
    public static function scheduleDailyReconcile(): bool
    {
        $backend = self::backend();
        if (null === $backend) {
            return false;
        }
        $interval = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
        $id = (int) ($backend['schedule_recurring'])(
            time() + $interval, $interval,
            self::HOOK_RECONCILE, [], self::GROUP);
        if ($id > 0) {
            return true;
        }
        // Recurring chain already alive (pending or running the
        // current occurrence, which reschedules itself in AS).
        return (bool) ($backend['has_pending'])(
                self::HOOK_RECONCILE, [], self::GROUP)
            || (bool) ($backend['has_running'])(
                self::HOOK_RECONCILE, [], self::GROUP);
    }

    /** Deactivation/uninstall: cancel both groups, data stays on deactivation. */
    public static function unscheduleAll(): void
    {
        $backend = self::backend();
        if (null !== $backend) {
            ($backend['unschedule_group'])(self::GROUP);
            ($backend['unschedule_group'])(self::ORDERS_GROUP);
            foreach ([self::HOOK_BACKFILL, self::HOOK_RECONCILE,
                self::HOOK_SINGLE] as $hook) {
                ($backend['clear_hook'])($hook);
            }
            return;
        }
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', [], self::GROUP);
            as_unschedule_all_actions('', [], self::ORDERS_GROUP);
        }
        foreach ([self::HOOK_BACKFILL, self::HOOK_RECONCILE,
            self::HOOK_SINGLE] as $hook) {
            if (function_exists('wp_unschedule_hook')) {
                wp_unschedule_hook($hook);
            } elseif (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook($hook);
            }
        }
    }

    /**
     * Scheduler backend: injected, else Action Scheduler, else
     * WP-Cron, else null (scheduling honestly reports false).
     *
     * @return null|array<string,callable>
     */
    private static function backend(): ?array
    {
        if (null !== self::$backend) {
            return self::$backend;
        }
        if (function_exists('as_schedule_single_action')) {
            return [
                'schedule_single' => static fn (int $when, string $hook,
                    array $args, string $group): int =>
                    (int) as_schedule_single_action(
                        $when, $hook, $args, $group, true),
                'schedule_recurring' => static fn (int $when, int $interval,
                    string $hook, array $args, string $group): int =>
                    function_exists('as_schedule_recurring_action')
                        ? (int) as_schedule_recurring_action(
                            $when, $interval, $hook, $args, $group, true)
                        : 0,
                'has_pending' => static fn (string $hook, ?array $args,
                    string $group): bool =>
                    self::asHasStatus($hook, $args, $group, 'pending'),
                'has_running' => static fn (string $hook, ?array $args,
                    string $group): bool =>
                    self::asHasStatus($hook, $args, $group, 'in-progress'),
                'unschedule_group' => static function (string $group): void {
                    if (function_exists('as_unschedule_all_actions')) {
                        as_unschedule_all_actions('', [], $group);
                    }
                },
                'clear_hook' => static function (string $hook): void {
                    if (function_exists('wp_unschedule_hook')) {
                        wp_unschedule_hook($hook);
                    } elseif (function_exists('wp_clear_scheduled_hook')) {
                        wp_clear_scheduled_hook($hook);
                    }
                },
            ];
        }
        if (function_exists('wp_schedule_single_event')) {
            return [
                'schedule_single' => static fn (int $when, string $hook,
                    array $args, string $group): int =>
                    true === wp_schedule_single_event($when, $hook, $args)
                        ? 1 : 0,
                'schedule_recurring' => static fn (int $when, int $interval,
                    string $hook, array $args, string $group): int =>
                    function_exists('wp_schedule_event')
                        && true === wp_schedule_event(
                            $when, 'daily', $hook, $args) ? 1 : 0,
                // WP-Cron has no running state visible here and
                // wp_next_scheduled matches exact args ([] when
                // $args is null); revival may queue one harmless
                // duplicate chunk, the backfill lock serializes it.
                'has_pending' => static fn (string $hook, ?array $args,
                    string $group): bool =>
                    function_exists('wp_next_scheduled')
                        && false !== wp_next_scheduled($hook, $args ?? []),
                'has_running' => static fn (string $hook, ?array $args,
                    string $group): bool => false,
                'unschedule_group' => static function (string $group): void {
                    if (self::GROUP !== $group) {
                        return;
                    }
                    foreach ([self::HOOK_BACKFILL, self::HOOK_RECONCILE,
                        self::HOOK_SINGLE] as $hook) {
                        if (function_exists('wp_unschedule_hook')) {
                            wp_unschedule_hook($hook);
                        } elseif (function_exists('wp_clear_scheduled_hook')) {
                            wp_clear_scheduled_hook($hook);
                        }
                    }
                },
                'clear_hook' => static function (string $hook): void {
                    if (function_exists('wp_unschedule_hook')) {
                        wp_unschedule_hook($hook);
                    } elseif (function_exists('wp_clear_scheduled_hook')) {
                        wp_clear_scheduled_hook($hook);
                    }
                },
            ];
        }
        return null;
    }

    /**
     * AS status query: pending only / in-progress only, unlike
     * as_has_scheduled_action which conflates the two (the
     * audit-round-1 stall). Args null = any args.
     */
    private static function asHasStatus(
        string $hook,
        ?array $args,
        string $group,
        string $status,
    ): bool {
        if (!function_exists('as_get_scheduled_actions')) {
            return false;
        }
        $query = ['hook' => $hook, 'group' => $group,
            'status' => $status, 'per_page' => 1];
        if (null !== $args) {
            $query['args'] = $args;
        }
        return [] !== as_get_scheduled_actions($query, 'ids');
    }
}
