<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;


/**
 * Batch persistence (canon tables jaam_price_batches /
 * jaam_price_batch_items with stock_status_before/after columns).
 * The $wpdb store is used on a live site; the in-memory store backs
 * unit tests. Batch array shape is shared by both.
 */
interface PriceBatchStore
{
    /** @param array<string,mixed> $batch */
    public function save(array $batch): void;

    /** @return array<string,mixed>|null */
    public function get(string $batchId): ?array;

    /**
     * Atomic status claim (conditional UPDATE): exactly one
     * concurrent apply/rollback wins. False = already claimed.
     */
    public function claim(string $batchId, string $fromStatus, string $toStatus): bool;

    /**
     * Delete expired preview batches (+items) older than
     * $before. Bounded per call (fix round 3): at most one
     * chunk of batches; a backlog drains over later calls.
     */
    public function pruneExpiredPreviews(int $before): void;

    /**
     * Persistent held queue data (fix round 2, architect B2):
     * every held item of an applied batch, oldest first, read
     * from the store itself — never a newest-N scan that older
     * held rows silently fall out of, and never a session
     * transient. Each row carries batch_id + held_since.
     *
     * @return array<int,array<string,mixed>>
     */
    public function heldQueue(int $limit = 500): array;

    /**
     * Stuck batch IDs only, oldest first, at most $limit
     * (fix round 7): recovery loads one full batch at a
     * time instead of preloading up to 50 full batches
     * before its examined-work budget starts.
     *
     * @return string[]
     */
    public function stuckBatchIds(int $leaseBefore, int $limit): array;

    /** @return array<int,array<string,mixed>> child batches of a parent */
    public function childrenOf(string $parentBatchId): array;

    /**
     * Retention prune: delete batches in $statuses whose
     * applied/created time is before $before, except batches
     * that still carry held rows awaiting a decision.
     *
     * Bounded per call (fix round 3): a capped number of
     * chunks; a backlog drains over later cron calls.
     *
     * @param string[] $statuses
     * @return int batches deleted
     */
    public function pruneBatches(array $statuses, int $before): int;

    /**
     * Atomic re-claim of a stuck batch (fix round 3, architect
     * C2): conditional transition claimed_at expected -> now
     * while status stays $status. Exactly one resumer (manual
     * retry vs cron recovery) wins; the loser must not execute.
     */
    public function reclaim(string $batchId, string $status, ?int $expectedClaimedAt, int $newClaimedAt): bool;

    /**
     * Atomic single-active-held-child insert (fix round 3):
     * insert $child only when no preview/applying child of the
     * parent exists, as one atomic store operation (parent-row
     * lock in the $wpdb store). False = a child already exists.
     *
     * @param array<string,mixed> $child
     */
    public function insertHeldChildIfNoneActive(array $child): bool;

    /**
     * Reject ONE held item with a targeted conditional update
     * (fix round 4, seo-perf §12): status held -> rejected and
     * 'admin_rejected' appended to reasons, touching only that
     * item row — never a whole-batch DELETE + re-INSERT of up
     * to MAX_APPLY_ROWS items for a single-row decision. The
     * status condition makes a concurrent double-reject lose
     * honestly: false = the row was no longer held.
     */
    public function rejectHeldItem(string $batchId, int $productId): bool;

    /**
     * Held queue with explicit truncation signal (fix round 3):
     * the cap is a view limit, never a silent cliff — total and
     * truncated travel with the rows so panel/escalation can say
     * «۵۰۰ از N» instead of row 501 falling out unseen.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,limit:int,truncated:bool}
     */
    public function heldQueueMeta(int $limit = 500): array;

    /**
     * Atomically remove one product row from a PREVIEW held
     * child (fix round 6): succeeds only while the child is
     * still preview — a child claimed applying in the race
     * window returns false and is never overwritten back to
     * preview. An emptied child has its token expired.
     */
    public function removeHeldChildItem(string $batchId, int $productId, ?int $now = null): bool;

    /**
     * Persistent blocked queue data (fix round 9, architect
     * blocked lifecycle): rollback_blocked batches, oldest
     * blocked first, actor-scoped unless admin —
     * rediscoverable from data after the result transient
     * expires, never a newest-N scan. Bounded with
     * explicit total/truncated. Each row carries exact
     * restored_count/conflict_count aggregates and items =
     * only the first 100 conflicts (r12 seo-perf: no
     * unbounded item load to count in PHP).
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,limit:int,truncated:bool}
     */
    public function blockedBatches(int $actorId, bool $isAdmin, int $limit = 50): array;
}
