<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;


final class InMemoryPriceBatchStore implements PriceBatchStore
{
    /** @var array<string,array<string,mixed>> */
    private array $batches = [];

    public function save(array $batch): void
    {
        $this->batches[(string) $batch['batch_id']] = $batch;
    }

    public function get(string $batchId): ?array
    {
        return $this->batches[$batchId] ?? null;
    }

    public function claim(string $batchId, string $fromStatus, string $toStatus): bool
    {
        if (!isset($this->batches[$batchId])
            || $fromStatus !== (string) $this->batches[$batchId]['status']) {
            return false;
        }
        // Same-value claim is an idempotent win (fix round 2 CAS
        // ruling), mirroring the $wpdb store.
        $this->batches[$batchId]['status'] = $toStatus;
        return true;
    }

    public function pruneExpiredPreviews(int $before): void
    {
        // Same per-call bound as the $wpdb store (one chunk).
        $deleted = 0;
        foreach ($this->batches as $id => $batch) {
            if ($deleted >= WpdbPriceBatchStore::PRUNE_CHUNK) {
                break;
            }
            if ('preview' === (string) $batch['status']
                && (int) ($batch['created_at'] ?? 0) < $before) {
                unset($this->batches[$id]);
                $deleted++;
            }
        }
    }

    public function heldQueue(int $limit = 500): array
    {
        $out = [];
        foreach ($this->batches as $batch) {
            if ('applied' !== (string) ($batch['status'] ?? '')) {
                continue;
            }
            foreach ((array) ($batch['items'] ?? []) as $item) {
                if ('held' === (string) ($item['status'] ?? '')) {
                    $item['batch_id'] = (string) $batch['batch_id'];
                    $item['held_since'] = (int) ($batch['applied_at']
                        ?? $batch['created_at'] ?? 0);
                    $out[] = $item;
                }
            }
        }
        usort($out, static fn (array $a, array $b): int =>
            $a['held_since'] <=> $b['held_since']);
        return array_slice($out, 0, max(1, $limit));
    }

    public function stuckBatchIds(int $leaseBefore, int $limit): array
    {
        $out = [];
        foreach ($this->batches as $batch) {
            if (in_array((string) ($batch['status'] ?? ''),
                    ['applying', 'rolling_back'], true)
                && self::isStuck($batch, $leaseBefore)) {
                $out[] = (string) $batch['batch_id'];
            }
        }
        return array_slice($out, 0, max(0, $limit));
    }

    /** Lease marker (r6): >0 running, <0 idle since -value. */
    private static function isStuck(array $batch, int $leaseBefore): bool
    {
        $claimed = $batch['claimed_at'] ?? null;
        if (null === $claimed) {
            return (int) ($batch['created_at'] ?? 0) < $leaseBefore;
        }
        $claimed = (int) $claimed;
        if (abs($claimed) < $leaseBefore) {
            return true;
        }
        return 'applying' === (string) ($batch['status'] ?? '')
            && $claimed < 0
            && null !== ($batch['token_expires_at'] ?? null)
            && (int) $batch['token_expires_at'] < $leaseBefore + 900;
    }

    public function childrenOf(string $parentBatchId): array
    {
        return array_values(array_filter($this->batches,
            static fn (array $b): bool =>
                $parentBatchId === (string) ($b['parent_batch_id'] ?? '')));
    }

    public function pruneBatches(array $statuses, int $before): int
    {
        // Same per-call bound as the $wpdb store (chunk budget).
        $cap = WpdbPriceBatchStore::PRUNE_CHUNK
            * WpdbPriceBatchStore::PRUNE_RETENTION_CHUNKS;
        $deleted = 0;
        foreach ($this->batches as $id => $batch) {
            if ($deleted >= $cap) {
                break;
            }
            if (!in_array((string) ($batch['status'] ?? ''), $statuses, true)) {
                continue;
            }
            // Retention clock (r9): blocked batches run
            // from blocked_at, legacy rows fall back.
            $at = (int) ($batch['blocked_at'] ?? $batch['applied_at']
                ?? $batch['created_at'] ?? 0);
            if ($at >= $before) {
                continue;
            }
            foreach ((array) ($batch['items'] ?? []) as $item) {
                if ('held' === (string) ($item['status'] ?? '')) {
                    continue 2; // undecided held rows are never pruned
                }
            }
            unset($this->batches[$id]);
            $deleted++;
        }
        return $deleted;
    }

    public function reclaim(string $batchId, string $status, ?int $expectedClaimedAt, int $newClaimedAt): bool
    {
        if (!isset($this->batches[$batchId])
            || $status !== (string) $this->batches[$batchId]['status']) {
            return false;
        }
        $current = $this->batches[$batchId]['claimed_at'] ?? null;
        if ((null === $current ? null : (int) $current) !== $expectedClaimedAt) {
            return false;
        }
        $this->batches[$batchId]['claimed_at'] = $newClaimedAt;
        return true;
    }

    public function insertHeldChildIfNoneActive(array $child): bool
    {
        foreach ($this->batches as $batch) {
            if ((string) ($child['parent_batch_id'] ?? '')
                    === (string) ($batch['parent_batch_id'] ?? '')
                && in_array((string) ($batch['status'] ?? ''),
                    ['preview', 'applying'], true)) {
                return false;
            }
        }
        $this->save($child);
        return true;
    }

    public function rejectHeldItem(string $batchId, int $productId): bool
    {
        if (!isset($this->batches[$batchId])) {
            return false;
        }
        foreach ((array) ($this->batches[$batchId]['items'] ?? []) as $i => $item) {
            if ((int) ($item['id'] ?? 0) === $productId
                && 'held' === (string) ($item['status'] ?? '')) {
                $this->batches[$batchId]['items'][$i]['status'] = 'rejected';
                $reasons = array_values(array_unique(array_merge(
                    (array) ($item['reasons'] ?? []), ['admin_rejected']
                )));
                $this->batches[$batchId]['items'][$i]['reasons'] = $reasons;
                return true;
            }
        }
        return false;
    }

    public function removeHeldChildItem(string $batchId, int $productId, ?int $now = null): bool
    {
        if (!isset($this->batches[$batchId])
            || 'preview' !== (string) $this->batches[$batchId]['status']) {
            return false;
        }
        $items = array_values(array_filter(
            (array) $this->batches[$batchId]['items'],
            static fn (array $i): bool => (int) ($i['id'] ?? 0) !== $productId));
        if (count($items) === count((array) $this->batches[$batchId]['items'])) {
            return false;
        }
        $this->batches[$batchId]['items'] = $items;
        if ([] === $items) {
            $this->batches[$batchId]['token_expires_at'] = ($now ?? time()) - 1;
        }
        return true;
    }

    public function heldQueueMeta(int $limit = 500): array
    {
        $all = $this->heldQueue(PHP_INT_MAX);
        $rows = array_slice($all, 0, max(1, $limit));
        return ['rows' => $rows, 'total' => count($all),
            'limit' => max(1, $limit), 'truncated' => count($all) > count($rows)];
    }

    public function blockedBatches(int $actorId, bool $isAdmin, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $rows = [];
        foreach ($this->batches as $batch) {
            if ('rollback_blocked' !== (string) ($batch['status'] ?? '')
                || (!$isAdmin
                    && (int) ($batch['actor_id'] ?? 0) !== $actorId)) {
                continue;
            }
            $rows[] = $batch;
        }
        $since = static fn (array $b): int => (int) ($b['blocked_at']
            ?? $b['applied_at'] ?? $b['created_at'] ?? 0);
        usort($rows, static fn (array $a, array $b): int =>
            $since($a) <=> $since($b));
        // Same aggregate shape as the $wpdb store (r12
        // seo-perf): exact counts + first 100 conflicts.
        $rows = array_map(static function (array $batch): array {
            $restored = 0;
            $conflicts = [];
            foreach ((array) ($batch['items'] ?? []) as $item) {
                $status = (string) ($item['status'] ?? '');
                if ('rolled_back' === $status) {
                    $restored++;
                } elseif ('applied' === $status
                    || 'rollback_conflict' === $status) {
                    $conflicts[] = $item;
                }
            }
            $batch['restored_count'] = $restored;
            $batch['conflict_count'] = count($conflicts);
            $batch['items'] = array_slice($conflicts, 0, 100);
            return $batch;
        }, $rows);
        return ['rows' => array_slice($rows, 0, $limit),
            'total' => count($rows), 'limit' => $limit,
            'truncated' => count($rows) > $limit];
    }
}
