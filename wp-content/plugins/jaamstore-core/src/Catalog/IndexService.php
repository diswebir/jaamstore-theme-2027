<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Wiring facade for the integrator (builder A does not touch
 * the plugin bootstrap): construct once post-guard, call
 * register(), and hook the scheduler actions + activation
 * triggers listed in plan/phase3-execution/A.md.
 *
 * Panel config (tab 5) is read through the injected provider so
 * mapping changes apply without code changes (100% dynamic).
 */
final class IndexService
{
    public const PENDING_OPTION = 'jaam_catalog_pending_single';
    public const REPORT_OPTION = 'jaam_catalog_reconcile_report';

    private IndexQueue $queue;
    private IndexHooks $hooks;
    private BackfillRunner $backfill;
    private SelfHealService $selfHeal;
    private SelfHealReconciler $reconciler;

    /** @var callable():array<string,mixed> */
    private $configProvider;

    /**
     * @param callable():array<string,mixed> $configProvider tab-5 panel config
     * @param null|callable(string):list<string> $tokenize governing normalizer (builder B)
     */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        callable $configProvider,
        ?callable $tokenize = null,
        ?callable $logger = null,
        ?callable $onChange = null,
    ) {
        $this->configProvider = $configProvider;
        $adapter = new DtoProductAdapter();
        $builder = new IndexBuilder($adapter, $tokenize);
        $writer = new IndexWriter($db, $source, $builder, $logger,
            fn (int $id) => $this->scheduleSingle($id), $onChange);
        $this->writer = $writer;
        $this->adapter = $adapter;
        $this->queue = new IndexQueue(
            fn (int $id) => $writer->indexProduct($id, $this->config()),
            fn (int $id) => $writer->removeProduct($id),
            static fn (): bool => BackfillScheduler::scheduleBackfill()
        );
        $this->hooks = new IndexHooks($this->queue, $source);
        $this->backfill = new BackfillRunner($source, $writer, new BackfillWpState(),
            null, static fn (): bool => BackfillScheduler::scheduleBackfill());
        $this->selfHeal = new SelfHealService($db, $source, $adapter,
            fn (int $id) => $this->scheduleSingle($id));
        $this->reconciler = new SelfHealReconciler($db, $source, $writer, null,
            static function (array $report): void {
                if (function_exists('update_option')) {
                    update_option(self::REPORT_OPTION, $report, false);
                }
            });
    }

    private IndexWriter $writer;
    private DtoProductAdapter $adapter;

    /** Production construction (wpdb + Woo source). */
    public static function make(callable $configProvider, ?callable $tokenize = null,
        ?callable $logger = null, ?callable $onChange = null): self
    {
        return new self(new IndexWpdb(), new IndexWooSource(),
            $configProvider, $tokenize, $logger, $onChange);
    }

    /** Register change hooks + scheduler action handlers. */
    public function register(): void
    {
        $this->hooks->register();
        if (!function_exists('add_action')) {
            return;
        }
        add_action(BackfillScheduler::HOOK_BACKFILL,
            fn () => $this->backfill->runChunk($this->config()));
        add_action(BackfillScheduler::HOOK_RECONCILE,
            fn () => $this->reconciler->reconcile($this->config()));
        add_action(BackfillScheduler::HOOK_SINGLE, fn () => $this->runPendingSingles());
    }

    /**
     * Activation / index_version upgrade / empty-table trigger:
     * start the automatic backfill when needed (§3.7). Returns
     * true when a backfill was started.
     */
    public function maybeStartBackfill(bool $force = false): bool
    {
        if (!$force && !$this->selfHeal->tablesEmptyWithProducts()) {
            $status = $this->backfill->status();
            if (0 !== $status['index_version']
                && $status['index_version'] === IndexSchema::INDEX_VERSION) {
                return false;
            }
            if (0 === $this->source->publishedCount()) {
                return false;
            }
        }
        $result = $this->backfill->start();
        return (bool) ($result['started'] ?? false);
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

    /** @return array<string,mixed> */
    public function config(): array
    {
        $config = ($this->configProvider)();
        return is_array($config) ? $config : [];
    }

    /**
     * Record a pending single-product index in core state and
     * schedule with fixed empty args (§3.2.1 dedupe contract).
     */
    public function scheduleSingle(int $productId): void
    {
        if (function_exists('get_option') && function_exists('update_option')) {
            $pending = get_option(self::PENDING_OPTION, []);
            $pending = is_array($pending) ? array_map('intval', $pending) : [];
            if (!in_array($productId, $pending, true)) {
                $pending[] = $productId;
                update_option(self::PENDING_OPTION, array_slice($pending, -500), false);
            }
        }
        BackfillScheduler::scheduleSingle();
    }

    /** Drain the pending single-product list (scheduler handler). */
    public function runPendingSingles(): void
    {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return;
        }
        $pending = get_option(self::PENDING_OPTION, []);
        update_option(self::PENDING_OPTION, [], false);
        foreach (is_array($pending) ? $pending : [] as $id) {
            $this->writer->indexProduct((int) $id, $this->config());
        }
    }
}
