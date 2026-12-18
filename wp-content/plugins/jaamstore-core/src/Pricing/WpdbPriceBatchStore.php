<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;


/**
 * Live store over $wpdb. Tables are created by ensureTables() (called
 * from PricingHooks on admin_init for manage_options only); until then
 * reads degrade to empty instead of fataling (README C4).
 */
final class WpdbPriceBatchStore implements PriceBatchStore
{
    private object $db;
    private string $batchesTable;
    private string $itemsTable;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
        $prefix = (string) ($wpdb->prefix ?? 'wp_');
        $this->batchesTable = $prefix . 'jaam_price_batches';
        $this->itemsTable = $prefix . 'jaam_price_batch_items';
    }

    /** DDL owned by SchemaSetup (activation/version only). */
    public function ensureTables(): void
    {
        \JaamStoreCore\Options\SchemaSetup::createTables($this->db);
    }

    /**
     * Transactional save: batch row + item replacement commit or
     * roll back together; items go in as one multi-row INSERT
     * (security S8 / seo-perf #6).
     */
    public function save(array $batch): void
    {
        if (!method_exists($this->db, 'replace')) {
            return;
        }
        $this->db->query('START TRANSACTION');
        try {
            $this->saveWithinTransaction($batch);
            $this->db->query('COMMIT');
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }

    /** Batch row + items; caller owns the transaction. */
    private function saveWithinTransaction(array $batch): void
    {
        $batchId = (string) $batch['batch_id'];
        $items = (array) ($batch['items'] ?? []);
        {
            $ok = $this->db->replace($this->batchesTable, [
                'batch_id' => $batchId,
                'parent_batch_id' => $batch['parent_batch_id'] ?? null,
                'actor_id' => (int) ($batch['actor_id'] ?? 0),
                'source' => (string) ($batch['source'] ?? 'grid'),
                'status' => (string) ($batch['status'] ?? 'preview'),
                'apply_token_hash' => $batch['apply_token_hash'] ?? null,
                'token_expires_at' => $batch['token_expires_at'] ?? null,
                'snapshot_hash' => $batch['snapshot_hash'] ?? null,
                'report' => isset($batch['report']) ? json_encode($batch['report']) : null,
                'created_at' => (int) ($batch['created_at'] ?? 0),
                'applied_at' => $batch['applied_at'] ?? null,
                'claimed_at' => $batch['claimed_at'] ?? null,
                'blocked_at' => $batch['blocked_at'] ?? null,
            ]);
            if (false === $ok) {
                throw new \RuntimeException('batch save failed');
            }
            if (method_exists($this->db, 'delete')) {
                $this->db->delete($this->itemsTable, ['batch_id' => $batchId]);
            }
            if ([] !== $items && method_exists($this->db, 'prepare')) {
                // Null prices must stay NULL, not 0: %d would coerce.
                // Rewrite placeholders per row with explicit NULLs.
                $rowsSql = [];
                $values = [];
                foreach ($items as $item) {
                    $cell = static fn ($v): string => null === $v ? 'NULL' : '%d';
                    $rowsSql[] = '(%s,%d,%s,'
                        . $cell($item['expected_regular'] ?? null) . ','
                        . $cell($item['expected_sale'] ?? null) . ','
                        . $cell($item['new_regular'] ?? null) . ','
                        . $cell($item['new_sale'] ?? null)
                        . ',%s,%s,%s,%s)';
                    $values[] = $batchId;
                    $values[] = (int) $item['id'];
                    $values[] = (string) ($item['sku'] ?? '');
                    foreach (['expected_regular', 'expected_sale', 'new_regular', 'new_sale'] as $k) {
                        if (null !== ($item[$k] ?? null)) {
                            $values[] = (int) $item[$k];
                        }
                    }
                    $values[] = (string) ($item['expected_stock_status'] ?? '');
                    $values[] = (string) ($item['new_stock_status'] ?? '');
                    $values[] = (string) ($item['status'] ?? 'changed');
                    $values[] = implode(',', (array) ($item['reasons'] ?? []));
                }
                $sql = "INSERT INTO {$this->itemsTable} (batch_id, product_id, sku, "
                    . "regular_before, sale_before, regular_after, sale_after, "
                    . "stock_status_before, stock_status_after, status, reasons) VALUES "
                    . implode(',', $rowsSql);
                if (false === $this->db->query($this->db->prepare($sql, ...$values))) {
                    throw new \RuntimeException('batch items save failed');
                }
            }
        }
    }

    public function claim(string $batchId, string $fromStatus, string $toStatus): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return false;
        }
        if ($fromStatus === $toStatus) {
            // Same-value claim (fix round 2 CAS ruling): MySQL
            // reports 0 changed rows for a no-op UPDATE, so verify
            // the current status instead of trusting affected rows.
            $current = $this->get($batchId);
            return null !== $current && $fromStatus === (string) $current['status'];
        }
        $changed = $this->db->query($this->db->prepare(
            "UPDATE {$this->batchesTable} SET status = %s, claimed_at = %d "
            . "WHERE batch_id = %s AND status = %s",
            $toStatus, time(), $batchId, $fromStatus
        ));
        return 1 === (int) $changed;
    }

    /** Item row shape shared by get/heldQueue. */
    private function itemFromRow(array $r): array
    {
        return [
            'id' => (int) $r['product_id'],
            'sku' => (string) ($r['sku'] ?? ''),
            'expected_regular' => null === $r['regular_before'] ? null : (int) $r['regular_before'],
            'expected_sale' => null === $r['sale_before'] ? null : (int) $r['sale_before'],
            'new_regular' => null === $r['regular_after'] ? null : (int) $r['regular_after'],
            'new_sale' => null === $r['sale_after'] ? null : (int) $r['sale_after'],
            'expected_stock_status' => (string) ($r['stock_status_before'] ?? ''),
            'new_stock_status' => (string) ($r['stock_status_after'] ?? ''),
            'status' => (string) $r['status'],
            'reasons' => '' === (string) ($r['reasons'] ?? '') ? [] : explode(',', (string) $r['reasons']),
        ];
    }

    public function heldQueue(int $limit = 500): array
    {
        if (!method_exists($this->db, 'get_results') || !method_exists($this->db, 'prepare')) {
            return [];
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT i.*, b.batch_id AS held_batch_id, "
            . "COALESCE(b.applied_at, b.created_at) AS held_since "
            . "FROM {$this->itemsTable} i JOIN {$this->batchesTable} b "
            . "ON b.batch_id = i.batch_id "
            . "WHERE i.status = 'held' AND b.status = 'applied' "
            . "ORDER BY held_since ASC, i.id ASC LIMIT %d",
            max(1, $limit)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        $out = [];
        foreach ((array) $rows as $r) {
            $item = $this->itemFromRow($r);
            $item['batch_id'] = (string) $r['held_batch_id'];
            $item['held_since'] = (int) $r['held_since'];
            $out[] = $item;
        }
        return $out;
    }

    public function stuckBatchIds(int $leaseBefore, int $limit): array
    {
        if (!method_exists($this->db, 'get_results') || !method_exists($this->db, 'prepare')) {
            return [];
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT batch_id FROM {$this->batchesTable} "
            . "WHERE status IN ('applying','rolling_back') AND ("
            // Lease marker (r6): >0 running, <0 idle since
            // -claimed_at; idle applying past token deadline
            // is stuck even inside the idle lease.
            . "(claimed_at > 0 AND claimed_at < %d) "
            . "OR (claimed_at < 0 AND -claimed_at < %d) "
            . "OR (claimed_at IS NULL AND created_at < %d) "
            . "OR (status = 'applying' AND claimed_at < 0 "
            . "AND token_expires_at IS NOT NULL AND token_expires_at < %d)) "
            . "ORDER BY created_at ASC LIMIT %d",
            $leaseBefore, $leaseBefore, $leaseBefore, $leaseBefore + 900,
            max(0, $limit)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        return array_map(static fn ($r): string =>
            (string) $r['batch_id'], (array) $rows);
    }

    public function childrenOf(string $parentBatchId): array
    {
        if (!method_exists($this->db, 'get_results') || !method_exists($this->db, 'prepare')) {
            return [];
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT batch_id FROM {$this->batchesTable} WHERE parent_batch_id = %s "
            . "ORDER BY created_at ASC LIMIT 50",
            $parentBatchId
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        $out = [];
        foreach ((array) $rows as $r) {
            $batch = $this->get((string) $r['batch_id']);
            if (null !== $batch) {
                $out[] = $batch;
            }
        }
        return $out;
    }

    /**
     * Bounded prune (fix round 3, seo-perf §6): at most
     * PRUNE_CHUNK batches per chunk and a capped chunk count
     * per call, so no DELETE ever removes an unbounded
     * backlog in one request; the rest drains over the next
     * cron/preview calls. Ids are selected first, the batch
     * DELETE re-checks the status/held condition (a batch
     * claimed after selection survives), and items are
     * removed only for batches that are actually gone, so
     * the returned count is exact batches deleted. A bounded
     * orphan-item sweep covers a crash between the two
     * deletes.
     */
    public const PRUNE_CHUNK = 100;
    /** Retention (cron) chunk budget per call: 5 x 100 batches. */
    public const PRUNE_RETENTION_CHUNKS = 5;

    /**
     * @param string $wherePlain condition on unqualified columns (id select)
     * @param string $whereB same condition on b.-qualified columns (delete re-check)
     * @param array<int,mixed> $params params for ONE copy of the condition
     */
    private function pruneChunked(string $wherePlain, string $whereB, array $params, int $maxChunks): int
    {
        if (!method_exists($this->db, 'get_col')) {
            return 0;
        }
        $total = 0;
        for ($chunk = 0; $chunk < $maxChunks; $chunk++) {
            $ids = $this->db->get_col($this->db->prepare(
                "SELECT batch_id FROM {$this->batchesTable} WHERE {$wherePlain} "
                . "ORDER BY created_at ASC LIMIT %d",
                ...[...$params, self::PRUNE_CHUNK]
            ));
            $ids = array_values(array_filter(array_map('strval', (array) $ids)));
            if ([] === $ids) {
                break;
            }
            $placeholders = implode(',', array_fill(0, count($ids), '%s'));
            $deleted = $this->db->query($this->db->prepare(
                "DELETE b FROM {$this->batchesTable} b "
                . "WHERE b.batch_id IN ({$placeholders}) AND {$whereB}",
                ...[...$ids, ...$params]
            ));
            $total += false === $deleted ? 0 : (int) $deleted;
            $this->db->query($this->db->prepare(
                "DELETE FROM {$this->itemsTable} WHERE batch_id IN ({$placeholders}) "
                . "AND NOT EXISTS (SELECT 1 FROM {$this->batchesTable} b "
                . "WHERE b.batch_id = {$this->itemsTable}.batch_id)",
                ...$ids
            ));
            if (count($ids) < self::PRUNE_CHUNK) {
                break;
            }
        }
        // Bounded orphan sweep (crash between batch/item delete).
        $this->db->query($this->db->prepare(
            "DELETE FROM {$this->itemsTable} WHERE id IN (SELECT id FROM ("
            . "SELECT i.id FROM {$this->itemsTable} i "
            . "LEFT JOIN {$this->batchesTable} b ON b.batch_id = i.batch_id "
            . "WHERE b.batch_id IS NULL LIMIT %d) AS jaam_orphan_ids)",
            self::PRUNE_CHUNK * 10
        ));
        return $total;
    }

    public function pruneBatches(array $statuses, int $before): int
    {
        if ([] === $statuses || !method_exists($this->db, 'query')
            || !method_exists($this->db, 'prepare')) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
        // Held rows awaiting a decision are never pruned.
        $heldPlain = "NOT EXISTS (SELECT 1 FROM {$this->itemsTable} h "
            . "WHERE h.batch_id = {$this->batchesTable}.batch_id AND h.status = 'held')";
        $heldB = "NOT EXISTS (SELECT 1 FROM {$this->itemsTable} h "
            . "WHERE h.batch_id = b.batch_id AND h.status = 'held')";
        // Retention clock (r9): blocked/abandoned batches
        // run from blocked_at; legacy NULL falls back.
        return $this->pruneChunked(
            "status IN ({$placeholders}) "
            . "AND COALESCE(blocked_at, applied_at, created_at) < %d AND {$heldPlain}",
            "b.status IN ({$placeholders}) "
            . "AND COALESCE(b.blocked_at, b.applied_at, b.created_at) < %d AND {$heldB}",
            [...$statuses, $before],
            self::PRUNE_RETENTION_CHUNKS
        );
    }

    public function pruneExpiredPreviews(int $before): void
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return;
        }
        // Runs on every createPreview: exactly one bounded
        // chunk (<= PRUNE_CHUNK batches), never the backlog.
        $this->pruneChunked(
            "status = 'preview' AND created_at < %d",
            "b.status = 'preview' AND b.created_at < %d",
            [$before],
            1
        );
    }

    public function get(string $batchId): ?array
    {
        if (!method_exists($this->db, 'get_row') || !method_exists($this->db, 'prepare')) {
            return null;
        }
        $row = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$this->batchesTable} WHERE batch_id = %s",
            $batchId
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        if (!is_array($row)) {
            return null;
        }
        $items = [];
        if (method_exists($this->db, 'get_results')) {
            $rows = $this->db->get_results($this->db->prepare(
                "SELECT * FROM {$this->itemsTable} WHERE batch_id = %s ORDER BY id",
                $batchId
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
            foreach ((array) $rows as $r) {
                $items[] = [
                    'id' => (int) $r['product_id'],
                    'sku' => (string) $r['sku'],
                    'expected_regular' => null === $r['regular_before'] ? null : (int) $r['regular_before'],
                    'expected_sale' => null === $r['sale_before'] ? null : (int) $r['sale_before'],
                    'new_regular' => null === $r['regular_after'] ? null : (int) $r['regular_after'],
                    'new_sale' => null === $r['sale_after'] ? null : (int) $r['sale_after'],
                    'expected_stock_status' => (string) $r['stock_status_before'],
                    'new_stock_status' => (string) $r['stock_status_after'],
                    'status' => (string) $r['status'],
                    'reasons' => '' === (string) $r['reasons'] ? [] : explode(',', (string) $r['reasons']),
                ];
            }
        }
        $row['items'] = $items;
        $row['report'] = isset($row['report']) ? json_decode((string) $row['report'], true) : null;
        $row['actor_id'] = (int) $row['actor_id'];
        $row['created_at'] = (int) $row['created_at'];
        $row['applied_at'] = null === $row['applied_at'] ? null : (int) $row['applied_at'];
        $row['claimed_at'] = isset($row['claimed_at']) && null !== $row['claimed_at'] ? (int) $row['claimed_at'] : null;
        $row['blocked_at'] = isset($row['blocked_at']) && null !== $row['blocked_at'] ? (int) $row['blocked_at'] : null;
        $row['token_expires_at'] = null === $row['token_expires_at'] ? null : (int) $row['token_expires_at'];
        return $row;
    }

    /**
     * Atomic re-claim (fix round 3): one conditional UPDATE on
     * (batch_id, status, claimed_at = expected). MySQL reports
     * the changed row only for the winner; a same-second
     * re-claim to the identical timestamp cannot occur because
     * the lease already expired (expected is in the past).
     */
    public function reclaim(string $batchId, string $status, ?int $expectedClaimedAt, int $newClaimedAt): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return false;
        }
        if (null === $expectedClaimedAt) {
            $changed = $this->db->query($this->db->prepare(
                "UPDATE {$this->batchesTable} SET claimed_at = %d "
                . "WHERE batch_id = %s AND status = %s AND claimed_at IS NULL",
                $newClaimedAt, $batchId, $status
            ));
        } else {
            $changed = $this->db->query($this->db->prepare(
                "UPDATE {$this->batchesTable} SET claimed_at = %d "
                . "WHERE batch_id = %s AND status = %s AND claimed_at = %d",
                $newClaimedAt, $batchId, $status, $expectedClaimedAt
            ));
        }
        return 1 === (int) $changed;
    }

    /**
     * Atomic single-active-held-child (fix round 3): lock the
     * parent row, check for an active child, insert — one
     * transaction, so two concurrent admins cannot both issue.
     */
    public function insertHeldChildIfNoneActive(array $child): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')
            || !method_exists($this->db, 'get_var') || !method_exists($this->db, 'replace')) {
            return false;
        }
        $parentId = (string) ($child['parent_batch_id'] ?? '');
        $this->db->query('START TRANSACTION');
        try {
            $parent = $this->db->get_var($this->db->prepare(
                "SELECT batch_id FROM {$this->batchesTable} "
                . "WHERE batch_id = %s FOR UPDATE", $parentId));
            if (null === $parent || false === $parent) {
                $this->db->query('ROLLBACK');
                return false;
            }
            $active = $this->db->get_var($this->db->prepare(
                "SELECT batch_id FROM {$this->batchesTable} "
                . "WHERE parent_batch_id = %s AND status IN ('preview','applying') "
                . "LIMIT 1 FOR UPDATE", $parentId));
            if (null !== $active && false !== $active && '' !== (string) $active) {
                $this->db->query('ROLLBACK');
                return false;
            }
            $this->saveWithinTransaction($child);
            $this->db->query('COMMIT');
            return true;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }

    public function rejectHeldItem(string $batchId, int $productId): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')) {
            return false;
        }
        // One conditional UPDATE on the single item row (fix
        // round 4): reasons is the comma-joined list save()
        // writes, so append in SQL without a read-modify-write
        // of the batch. status='held' in the WHERE is the
        // concurrency guard — a second reject changes 0 rows.
        $changed = $this->db->query($this->db->prepare(
            "UPDATE {$this->itemsTable} SET status = 'rejected', "
            . "reasons = CASE WHEN reasons = '' THEN 'admin_rejected' "
            . "WHEN FIND_IN_SET('admin_rejected', reasons) THEN reasons "
            . "ELSE CONCAT(reasons, ',admin_rejected') END "
            . "WHERE batch_id = %s AND product_id = %d AND status = 'held'",
            $batchId, $productId
        ));
        return 1 === (int) $changed;
    }

    public function removeHeldChildItem(string $batchId, int $productId, ?int $now = null): bool
    {
        if (!method_exists($this->db, 'query') || !method_exists($this->db, 'prepare')
            || !method_exists($this->db, 'get_var')) {
            return false;
        }
        // Row-locked status check + item delete in one
        // transaction (fix round 6): a child claimed
        // applying concurrently can never be overwritten
        // back to preview by a whole-batch save.
        $this->db->query('START TRANSACTION');
        try {
            $status = $this->db->get_var($this->db->prepare(
                "SELECT status FROM {$this->batchesTable} WHERE batch_id = %s FOR UPDATE",
                $batchId));
            if ('preview' !== (string) $status) {
                $this->db->query('ROLLBACK');
                return false;
            }
            $deleted = (int) $this->db->query($this->db->prepare(
                "DELETE FROM {$this->itemsTable} WHERE batch_id = %s AND product_id = %d",
                $batchId, $productId));
            if ($deleted < 1) {
                $this->db->query('ROLLBACK');
                return false;
            }
            $remaining = (int) $this->db->get_var($this->db->prepare(
                "SELECT COUNT(*) FROM {$this->itemsTable} WHERE batch_id = %s",
                $batchId));
            if (0 === $remaining) {
                $this->db->query($this->db->prepare(
                    "UPDATE {$this->batchesTable} SET token_expires_at = %d WHERE batch_id = %s",
                    ($now ?? time()) - 1, $batchId));
            }
            $this->db->query('COMMIT');
            return true;
        } catch (\Throwable) {
            $this->db->query('ROLLBACK');
            return false;
        }
    }

    public function blockedBatches(int $actorId, bool $isAdmin, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $empty = ['rows' => [], 'total' => 0, 'limit' => $limit,
            'truncated' => false];
        if (!method_exists($this->db, 'get_results')
            || !method_exists($this->db, 'prepare')) {
            return $empty;
        }
        $format = defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $scope = $isAdmin ? '' : ' AND actor_id = %d';
        $scopeArgs = $isAdmin ? [] : [$actorId];
        $total = $limit;
        if (method_exists($this->db, 'get_var')) {
            $count = $this->db->get_var($this->db->prepare(
                "SELECT COUNT(*) FROM {$this->batchesTable} "
                . "WHERE status = 'rollback_blocked'{$scope}",
                ...$scopeArgs));
            if (null !== $count && false !== $count) {
                $total = (int) $count;
            }
        }
        $batches = $this->db->get_results($this->db->prepare(
            "SELECT * FROM {$this->batchesTable} "
            . "WHERE status = 'rollback_blocked'{$scope} "
            . "ORDER BY COALESCE(blocked_at, applied_at, created_at) ASC, "
            . "created_at ASC LIMIT %d",
            ...[...$scopeArgs, $limit]
        ), $format);
        if (!is_array($batches) || [] === $batches) {
            return ['rows' => [], 'total' => $total,
                'limit' => $limit, 'truncated' => $total > 0];
        }
        $ids = array_map(
            static fn (array $b): string => (string) $b['batch_id'],
            $batches);
        $placeholders = implode(',', array_fill(0, count($ids), '%s'));
        // Aggregate counts + bounded shown conflicts (r12
        // seo-perf queue core): never SELECT * over every
        // item of the returned batches (worst 5 x 1000
        // rows to count in PHP). One GROUP BY aggregate
        // (<= $limit rows) carries exact restored/conflict
        // counts; shown conflicts are the first 100 per
        // batch by id, needed columns only, LIMIT 100 —
        // the >100 iterative semantics stay exact.
        $counts = [];
        $aggregate = $this->db->get_results($this->db->prepare(
            "SELECT batch_id, "
            . "SUM(status = 'rolled_back') AS restored_count, "
            . "SUM(status IN ('applied', 'rollback_conflict')) "
            . "AS conflict_count FROM {$this->itemsTable} "
            . "WHERE batch_id IN ({$placeholders}) "
            . "GROUP BY batch_id LIMIT %d",
            ...[...$ids, count($ids)]
        ), $format);
        foreach ((array) $aggregate as $r) {
            $counts[(string) $r['batch_id']] = [
                'restored_count' => (int) ($r['restored_count'] ?? 0),
                'conflict_count' => (int) ($r['conflict_count'] ?? 0),
            ];
        }
        $itemsByBatch = [];
        foreach ($ids as $batchId) {
            if (0 === ($counts[$batchId]['conflict_count'] ?? 0)) {
                $itemsByBatch[$batchId] = [];
                continue;
            }
            $itemRows = $this->db->get_results($this->db->prepare(
                "SELECT batch_id, product_id, sku, regular_before, "
                . "sale_before, regular_after, sale_after, "
                . "stock_status_before, stock_status_after, status "
                . "FROM {$this->itemsTable} WHERE batch_id = %s "
                . "AND status IN ('applied', 'rollback_conflict') "
                . "ORDER BY id LIMIT %d",
                $batchId, 100
            ), $format);
            $itemsByBatch[$batchId] = array_map(
                fn (array $r): array => $this->itemFromRow($r),
                (array) $itemRows);
        }
        $out = [];
        foreach ($batches as $row) {
            $row['items'] = $itemsByBatch[(string) $row['batch_id']] ?? [];
            $row['restored_count'] = $counts[(string) $row['batch_id']]['restored_count'] ?? 0;
            $row['conflict_count'] = $counts[(string) $row['batch_id']]['conflict_count'] ?? 0;
            $row['report'] = isset($row['report'])
                ? json_decode((string) $row['report'], true) : null;
            $row['actor_id'] = (int) $row['actor_id'];
            $row['created_at'] = (int) $row['created_at'];
            $row['applied_at'] = null === $row['applied_at']
                ? null : (int) $row['applied_at'];
            $row['claimed_at'] = isset($row['claimed_at'])
                && null !== $row['claimed_at']
                ? (int) $row['claimed_at'] : null;
            $row['blocked_at'] = isset($row['blocked_at'])
                && null !== $row['blocked_at']
                ? (int) $row['blocked_at'] : null;
            $row['token_expires_at'] = null === $row['token_expires_at']
                ? null : (int) $row['token_expires_at'];
            $out[] = $row;
        }
        return ['rows' => $out, 'total' => max($total, count($out)),
            'limit' => $limit,
            'truncated' => $total > count($out)];
    }

    public function heldQueueMeta(int $limit = 500): array
    {
        $limit = max(1, $limit);
        $rows = $this->heldQueue($limit);
        $total = count($rows);
        if (method_exists($this->db, 'get_var') && method_exists($this->db, 'prepare')) {
            $count = $this->db->get_var(
                "SELECT COUNT(*) FROM {$this->itemsTable} i "
                . "JOIN {$this->batchesTable} b ON b.batch_id = i.batch_id "
                . "WHERE i.status = 'held' AND b.status = 'applied'");
            if (null !== $count && false !== $count) {
                $total = (int) $count;
            }
        }
        return ['rows' => $rows, 'total' => $total, 'limit' => $limit,
            'truncated' => $total > count($rows)];
    }
}
