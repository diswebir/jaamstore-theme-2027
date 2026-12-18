<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Wiring facade for the integrator: construct once post-guard,
 * call register(), and hook the scheduler actions + activation
 * triggers. Panel config (tab 5) is read through the injected
 * provider so mapping changes apply without code changes
 * (100% dynamic).
 *
 * Phase-3 fix round 1 (builder A):
 * - Mapping/attribute/oversized-term backfill requests restart
 *   the FULL backfill with cursor reset (restartBackfill), not
 *   merely schedule one chunk of a finished pass (wp-woo 2).
 * - Continuation chunks/single retries schedule with distinct
 *   args so AS dedupe never eats them (wp-woo 1); stuck
 *   backfill/pending state revives on init.
 * - Pending singles live in IndexPendingQueue (CAS, claim,
 *   backoff, dead letters, recorded overflow -> full backfill).
 * - Default logger is real: ring buffer option
 *   jaam_catalog_index_log + error_log (architect A6); brand
 *   warnings persist via BrandWarningStore (merchant م۱).
 * - onChange may be callable(IndexChange) (new contract for
 *   builder B) or legacy callable(int).
 */
final class IndexService
{
    public const PENDING_OPTION = IndexPendingQueue::OPTION;
    public const REPORT_OPTION = 'jaam_catalog_reconcile_report';
    public const LOG_OPTION = 'jaam_catalog_index_log';
    private const LOG_CAP = 50;

    private IndexQueue $queue;
    private IndexHooks $hooks;
    private BackfillRunner $backfill;
    private SelfHealService $selfHeal;
    private SelfHealReconciler $reconciler;
    private IndexWriter $writer;
    private DtoProductAdapter $adapter;
    private IndexOptionStore $store;
    private IndexPendingQueue $pendingQueue;
    private BrandWarningStore $brandWarnings;
    private bool $overflowRestarted = false;

    /** @var callable():array<string,mixed> */
    private $configProvider;
    /** @var callable(int,string):void */
    private $logger;
    /** @var callable():int */
    private $clock;

    /**
     * @param callable():array<string,mixed> $configProvider tab-5 panel config
     * @param null|callable(string):list<string> $tokenize governing normalizer (builder B)
     * @param null|callable(int,string):void $logger null = real default logger
     * @param null|callable(IndexChange):void $onChange new signal;
     *        legacy callable(int) still honoured by IndexWriter
     * @param null|callable():int $clock
     */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        callable $configProvider,
        ?callable $tokenize = null,
        ?callable $logger = null,
        ?callable $onChange = null,
        ?callable $clock = null,
    ) {
        $this->configProvider = $configProvider;
        $this->clock = $clock ?? static fn (): int => time();
        $this->store = new IndexOptionStore();
        $this->pendingQueue = new IndexPendingQueue($this->store, $this->clock);
        $this->brandWarnings = new BrandWarningStore($this->store, $this->clock);
        $this->logger = $logger ?? $this->defaultLogger();
        $this->adapter = new DtoProductAdapter();
        $builder = new IndexBuilder($this->adapter, $tokenize);
        $this->writer = new IndexWriter($db, $source, $builder, $this->logger,
            fn (int $id): bool => $this->scheduleSingle($id), $onChange,
            $this->brandWarnings);
        $this->queue = new IndexQueue(
            fn (int $id) => $this->writer->indexProduct($id, $this->config()),
            fn (int $id) => $this->writer->removeProduct($id),
            fn (): bool => $this->restartBackfill()
        );
        $this->hooks = new IndexHooks($this->queue, $source);
        $this->backfill = new BackfillRunner($source, $this->writer,
            new BackfillWpState($this->store), $this->clock,
            static fn (array $args): bool =>
                BackfillScheduler::scheduleBackfill($args));
        $this->selfHeal = new SelfHealService($db, $source, $this->adapter,
            fn (int $id): bool => $this->scheduleSingle($id));
        $this->reconciler = new SelfHealReconciler($db, $source, $this->writer,
            $this->clock,
            static function (array $report): void {
                if (function_exists('update_option')) {
                    update_option(self::REPORT_OPTION, $report, false);
                }
            });
    }

    /** Production construction (wpdb + Woo source). */
    public static function make(callable $configProvider, ?callable $tokenize = null,
        ?callable $logger = null, ?callable $onChange = null,
        ?callable $clock = null): self
    {
        return new self(new IndexWpdb(), new IndexWooSource(),
            $configProvider, $tokenize, $logger, $onChange, $clock);
    }

    /** Register change hooks + scheduler handlers + init revival. */
    public function register(): void
    {
        $this->hooks->register();
        if (!function_exists('add_action')) {
            return;
        }
        add_action(BackfillScheduler::HOOK_BACKFILL,
            fn (...$args) => $this->backfill->runChunk($this->config()));
        add_action(BackfillScheduler::HOOK_RECONCILE,
            fn (...$args) => $this->reconciler->reconcile($this->config()));
        add_action(BackfillScheduler::HOOK_SINGLE,
            fn (...$args) => $this->runPendingSingles());
        // Revive stuck state (lost AS action / failed schedule)
        // instead of waiting for a version change that never
        // comes because start() already stamped the version.
        add_action('init', fn () => $this->reviveStuck(), 5);
    }

    /**
     * Activation / index_version upgrade / empty-table trigger:
     * start the automatic backfill when needed (§3.7), revive a
     * stuck unfinished one. Returns true when a backfill was
     * started or revived.
     */
    public function maybeStartBackfill(bool $force = false): bool
    {
        if (!$force) {
            $status = $this->backfill->status();
            if (!$status['finished'] && $status['started_at'] > 0
                && $status['index_version'] === IndexSchema::INDEX_VERSION) {
                return $this->backfill->revive(
                    static fn (): bool =>
                        BackfillScheduler::hasPendingBackfill());
            }
            if (!$this->selfHeal->tablesEmptyWithProducts()) {
                if (0 !== $status['index_version']
                    && $status['index_version'] === IndexSchema::INDEX_VERSION) {
                    return false;
                }
                if (0 === $this->source->publishedCount()) {
                    return false;
                }
            }
        }
        $result = $this->backfill->start();
        if (!($result['scheduled'] ?? true)) {
            $this->log(0, 'backfill_schedule_failed');
        }
        return (bool) ($result['started'] ?? false);
    }

    /**
     * Full backfill restart with cursor reset (mapping /
     * attribute / oversized-term change, pending overflow).
     * While a chunk runs, the restart is recorded and applied
     * when the chunk finishes. True when started or recorded.
     */
    public function restartBackfill(): bool
    {
        $result = $this->backfill->start();
        if (!($result['scheduled'] ?? true)
            && ($result['started'] ?? false)) {
            $this->log(0, 'backfill_restart_schedule_failed');
        }
        return (bool) ($result['started'] ?? false)
            || (bool) ($result['restart_requested'] ?? false);
    }

    /**
     * Init revival for backfill + pending singles + the daily
     * reconcile chain, throttled (fix round 2, audit wp-woo
     * 1+4): the unthrottled version paid two direct option-row
     * reads plus Action Scheduler probes on EVERY init. The
     * check now runs at most once per REVIVE_THROTTLE window
     * across requests (autoloaded timestamp option, read with
     * the alloptions cache — no query in steady state). This
     * is only the safety net: real work schedules itself
     * (restart/enqueue), so a ≤60s revival delay loses
     * nothing. The daily reconcile chain is revived here too,
     * so a deleted recurring action returns within the window
     * instead of waiting for schema drift.
     */
    public const REVIVE_THROTTLE = 60;
    public const REVIVE_CHECK_OPTION = 'jaam_catalog_revive_checked_at';

    public function reviveStuck(bool $force = false): void
    {
        if (!$force && function_exists('get_option')) {
            $now = ($this->clock)();
            $last = (int) get_option(self::REVIVE_CHECK_OPTION, 0);
            if ($last > 0 && $now - $last < self::REVIVE_THROTTLE) {
                return;
            }
            if (function_exists('update_option')) {
                // Stamp first: concurrent inits in the same
                // window skip instead of stampeding the probes.
                update_option(self::REVIVE_CHECK_OPTION, $now, true);
            }
        }
        $this->backfill->revive(
            static fn (): bool => BackfillScheduler::hasPendingBackfill());
        if ($this->pendingQueue->hasPending()
            && !BackfillScheduler::hasPendingSingle()) {
            $when = $this->pendingQueue->nextDueAt();
            if (!BackfillScheduler::scheduleSingle(0,
                null === $when ? null : max(($this->clock)(), $when))) {
                $this->log(0, 'pending_revive_schedule_failed');
            }
        }
        if (!BackfillScheduler::reviveDailyReconcile()) {
            $this->log(0, 'reconcile_revive_schedule_failed');
        }
    }

    public function adapter(): DtoProductAdapter
    {
        return $this->adapter;
    }

    public function writer(): IndexWriter
    {
        return $this->writer;
    }

    public function backfill(): BackfillRunner
    {
        return $this->backfill;
    }

    public function selfHeal(): SelfHealService
    {
        return $this->selfHeal;
    }

    public function reconciler(): SelfHealReconciler
    {
        return $this->reconciler;
    }

    public function pendingQueue(): IndexPendingQueue
    {
        return $this->pendingQueue;
    }

    public function brandWarnings(): BrandWarningStore
    {
        return $this->brandWarnings;
    }

    /** @return array<string,mixed> */
    public function config(): array
    {
        try {
            $config = ($this->configProvider)();
        } catch (\Throwable) {
            // Never index with a silently empty mapping.
            $this->log(0, 'config_provider_failed');
            return [];
        }
        return is_array($config) ? $config : [];
    }

    /**
     * Record a pending single-product index and schedule it
     * with per-product args [id] (AS dedupe-safe). Overflow
     * past the queue cap is recorded and compensated with a
     * full backfill restart, never a silent drop.
     */
    public function scheduleSingle(int $productId): bool
    {
        try {
            $result = $this->pendingQueue->enqueue($productId);
        } catch (\Throwable) {
            $this->log($productId, 'pending_enqueue_failed');
            return false;
        }
        if ('overflow' === $result) {
            $this->log($productId, 'pending_overflow_backfill');
            if (!$this->overflowRestarted) {
                $this->overflowRestarted = true;
                $this->restartBackfill();
            }
            return true;
        }
        $entry = $this->pendingQueue->entries()[$productId] ?? null;
        $when = null === $entry ? null
            : max(($this->clock)(), (int) $entry['next_at']);
        $scheduled = BackfillScheduler::scheduleSingle($productId, $when);
        if (!$scheduled) {
            // Entry persists; init revival reschedules it.
            $this->log($productId, 'pending_schedule_failed');
        }
        return $scheduled;
    }

    /**
     * Drain due pending singles (scheduler handler). Entries
     * are claimed, not cleared, so a crash mid-batch loses
     * nothing; failures back off and dead-letter after the
     * attempt cap; a drain continuation [0] is scheduled while
     * entries remain.
     *
     * @return array{claimed:int,done:int,retry:int,dead:int}
     */
    public function runPendingSingles(): array
    {
        $summary = ['claimed' => 0, 'done' => 0, 'retry' => 0, 'dead' => 0];
        $worker = bin2hex(random_bytes(8));
        try {
            $claimed = $this->pendingQueue->claimDue($worker);
        } catch (\Throwable) {
            $this->log(0, 'pending_claim_failed');
            return $summary;
        }
        $summary['claimed'] = count($claimed);
        foreach (array_keys($claimed) as $id) {
            $result = $this->writer->indexProduct((int) $id, $this->config());
            if ('error' === $result) {
                $failed = $this->pendingQueue->fail(
                    (int) $id, $worker, 'index_write_failed');
                if ('not_owner' === $failed['status']) {
                    // Claim expired and another worker owns the
                    // entry now (fix round 2): not our failure
                    // to count, entry untouched by fail().
                    continue;
                }
                $summary['dead' === $failed['status'] ? 'dead' : 'retry']++;
                if ('dead' === $failed['status']) {
                    $this->log((int) $id, 'pending_dead_letter');
                }
            } else {
                $this->pendingQueue->complete((int) $id, $worker);
                $summary['done']++;
            }
        }
        if ($this->pendingQueue->hasPending()) {
            $when = $this->pendingQueue->nextDueAt();
            if (!BackfillScheduler::scheduleSingle(0,
                null === $when ? null : max(($this->clock)(), $when))) {
                $this->log(0, 'pending_drain_schedule_failed');
            }
        }
        return $summary;
    }

    /**
     * Recent index log entries, newest first (panel contract).
     *
     * @return list<array{at:int,product_id:int,event:string}>
     */
    public function indexLog(): array
    {
        $log = $this->store->read(self::LOG_OPTION, []);
        return is_array($log) ? array_values($log) : [];
    }

    /**
     * Uninstall cleanup for the catalog footprint (audit
     * wp-woo 9): AS groups + WP-Cron hooks (all arg variants),
     * catalog options, jaam_cat_ transients and jaam_lock_ /
     * jaam_deg_ option rows. Enumerated prefixes only, same
     * namespace discipline as the bootstrap uninstall.
     */
    public static function uninstallCleanup(?object $wpdb = null): void
    {
        $wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        BackfillScheduler::unscheduleAll();
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', [], BackfillScheduler::GROUP);
            as_unschedule_all_actions('', [], BackfillScheduler::ORDERS_GROUP);
        }
        foreach ([BackfillScheduler::HOOK_BACKFILL,
            BackfillScheduler::HOOK_RECONCILE,
            BackfillScheduler::HOOK_SINGLE] as $hook) {
            if (function_exists('wp_unschedule_hook')) {
                wp_unschedule_hook($hook);
            } elseif (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook($hook);
            }
        }
        $options = [
            self::PENDING_OPTION, self::REPORT_OPTION, self::LOG_OPTION,
            BackfillWpState::OPTION, BrandWarningStore::OPTION,
            BrandWarningStore::OVERFLOW_OPTION,
            'jaam_migration_health', 'jaam_upgrade_lock',
        ];
        if (is_object($wpdb) && method_exists($wpdb, 'query')
            && method_exists($wpdb, 'prepare') && !empty($wpdb->options)) {
            foreach ($options as $option) {
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->options}"
                    . ' WHERE BINARY option_name = %s', $option));
            }
            $esc = static fn (string $prefix): string =>
                method_exists($wpdb, 'esc_like')
                    ? $wpdb->esc_like($prefix) . '%' : $prefix . '%';
            foreach (['jaam_cat_', 'jaam_lock_', 'jaam_deg_'] as $prefix) {
                foreach (['_transient_', '_transient_timeout_', ''] as $kind) {
                    $wpdb->query($wpdb->prepare(
                        "DELETE FROM {$wpdb->options}"
                        . ' WHERE option_name LIKE %s',
                        $esc($kind . $prefix)));
                }
            }
            return;
        }
        foreach ($options as $option) {
            if (function_exists('delete_option')) {
                delete_option($option);
            }
        }
    }

    /** Real default logger: ring-buffer option + error_log. */
    private function defaultLogger(): callable
    {
        return function (int $productId, string $event): void {
            error_log('[jaamstore] catalog index event=' . $event
                . ' product=' . $productId);
            try {
                $now = ($this->clock)();
                $this->store->mutate(self::LOG_OPTION,
                    static function (mixed $log) use ($productId, $event, $now): array {
                        $log = is_array($log) ? array_values($log) : [];
                        array_unshift($log, ['at' => $now,
                            'product_id' => $productId, 'event' => $event]);
                        return [array_slice($log, 0, self::LOG_CAP), null];
                    });
            } catch (\Throwable) {
            }
        };
    }

    private function log(int $productId, string $event): void
    {
        try {
            ($this->logger)($productId, $event);
        } catch (\Throwable) {
        }
    }
}
