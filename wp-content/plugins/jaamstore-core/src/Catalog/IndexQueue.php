<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * In-request coalescing queue (§3.6): many hooks on one product
 * in one request produce exactly one index run at shutdown.
 * Hooks only enqueue ids; heavy work happens in flush().
 */
final class IndexQueue
{
    /** @var array<int,true> */
    private array $ids = [];
    /** @var array<int,true> */
    private array $removals = [];
    private bool $backfill = false;
    private bool $flushing = false;

    /** @var callable(int):void */
    private $indexOne;
    /** @var callable(int):void */
    private $removeOne;
    /** @var null|callable():bool */
    private $scheduleBackfill;

    /**
     * @param callable(int):void $indexOne
     * @param callable(int):void $removeOne
     * @param null|callable():bool $scheduleBackfill FULL backfill
     *        restart with cursor reset (IndexService::
     *        restartBackfill), not merely scheduling one chunk —
     *        mapping/attribute/oversized-term changes must
     *        re-index from cursor 0 (§3.8, audit wp-woo 2).
     */
    public function __construct(callable $indexOne, callable $removeOne, ?callable $scheduleBackfill = null)
    {
        $this->indexOne = $indexOne;
        $this->removeOne = $removeOne;
        $this->scheduleBackfill = $scheduleBackfill;
    }

    public function enqueue(int $productId): void
    {
        if ($productId > 0) {
            unset($this->removals[$productId]);
            $this->ids[$productId] = true;
        }
    }

    public function enqueueRemoval(int $productId): void
    {
        if ($productId > 0) {
            unset($this->ids[$productId]);
            $this->removals[$productId] = true;
        }
    }

    public function enqueueBackfill(): void
    {
        $this->backfill = true;
    }

    /** @return list<int> */
    public function pending(): array
    {
        return array_keys($this->ids);
    }

    /** Register the shutdown flush (WP glue; no-op without WP). */
    public function registerShutdown(): void
    {
        if (function_exists('add_action')) {
            add_action('shutdown', function (): void {
                $this->flush();
            }, 20);
        }
    }

    /** Run queued work once; re-entrant calls are ignored. */
    public function flush(): void
    {
        if ($this->flushing) {
            return;
        }
        $this->flushing = true;
        try {
            $removals = array_keys($this->removals);
            $ids = array_keys($this->ids);
            $backfill = $this->backfill;
            $this->removals = [];
            $this->ids = [];
            $this->backfill = false;
            foreach ($removals as $id) {
                ($this->removeOne)($id);
            }
            foreach ($ids as $id) {
                ($this->indexOne)($id);
            }
            if ($backfill && null !== $this->scheduleBackfill) {
                ($this->scheduleBackfill)();
            }
        } finally {
            $this->flushing = false;
        }
    }
}
