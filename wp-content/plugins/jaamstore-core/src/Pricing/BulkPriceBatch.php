<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Batch apply + rollback (JS-P2-T53; canon tab 5), fix round 1:
 * - apply/rollback are atomically claimed (conditional status
 *   transition); a crash or concurrent apply cannot double-apply
 *   or leave a reusable token over written prices;
 * - held rows complete through a child batch (new batch_id,
 *   parent link) decided by manage_options; applyHeld revalidates
 *   validity — crossing the anomaly cap never crosses validity
 *   (zero/negative, sale>=regular are never written);
 * - conflict checks include stock_status; rollback is bound to
 *   the batch actor (or admin) and stays retryable when every
 *   row conflicts;
 * - audit intent/completion fail-closed when a writer is wired.
 */
final class BulkPriceBatch
{
    public const TOKEN_TTL = 900;          // 15 minutes
    public const ROLLBACK_WINDOW = 604800; // 7 days
    /** Claim lease: applying/rolling_back older than this is stuck. */
    public const CLAIM_LEASE = 900;        // 15 minutes
    /** Stuck batches attempted per recovery call (r7). */
    public const MAX_RECOVERY_BATCHES = 5;
    /** Applied/rolled-back batch retention (held rows exempt). */
    public const RETENTION = 7776000;      // 90 days

    /** @var callable():int */
    private $clock;
    /** @var null|callable(string,int,array,string,int):bool */
    private $audit;

    public function __construct(private PriceBatchStore $store, ?callable $clock = null, ?callable $audit = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
        $this->audit = $audit;
    }

    private function audit(string $event, int $actorId, array $details, string $batchId): bool
    {
        if (null === $this->audit) {
            return true;
        }
        try {
            return (bool) ($this->audit)($event, $actorId, $details, 'price_batch', 0);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param array<string,mixed> $preview BulkPriceEditor::preview() output
     * @return array{batch_id:string,token:string,expires_at:int}
     */
    public function createPreview(array $preview, int $actorId, string $source = 'grid', ?string $parentBatchId = null): array
    {
        $now = ($this->clock)();
        // Prune caller (fix round 2, seo-perf #6): expired
        // previews were defined but never pruned in production.
        $this->store->pruneExpiredPreviews($now - self::TOKEN_TTL);
        [$batch, $token] = $this->buildPreviewBatch($preview, $actorId, $source, $parentBatchId);
        $this->store->save($batch);
        return ['batch_id' => $batch['batch_id'], 'token' => $token,
            'expires_at' => $batch['token_expires_at']];
    }

    /**
     * Preview batch shape + one-time token, without persisting —
     * the held-child path inserts through the store's atomic
     * single-child operation instead of save().
     *
     * @param array<string,mixed> $preview
     * @return array{0:array<string,mixed>,1:string}
     */
    private function buildPreviewBatch(array $preview, int $actorId, string $source, ?string $parentBatchId): array
    {
        $now = ($this->clock)();
        $batchId = 'pb_' . bin2hex(random_bytes(8));
        $token = bin2hex(random_bytes(32));
        $batch = [
            'batch_id' => $batchId,
            'parent_batch_id' => $parentBatchId,
            'actor_id' => $actorId,
            'source' => $source,
            'status' => 'preview',
            'apply_token_hash' => hash('sha256', $token),
            'token_expires_at' => $now + self::TOKEN_TTL,
            'snapshot_hash' => (string) ($preview['snapshot_hash'] ?? ''),
            'items' => array_values((array) ($preview['rows'] ?? [])),
            'report' => ['counts' => $preview['counts'] ?? []],
            'created_at' => $now,
            'applied_at' => null,
            'claimed_at' => null,
            'blocked_at' => null,
        ];
        return [$batch, $token];
    }

    /**
     * Child preview for the held rows of a parent batch (admin
     * decision flow). Held rows keep their reasons and gain
     * held_override; only an applyHeld=true apply (manage_options
     * at the handler) writes them, after validity re-check.
     *
     * @return array{batch_id:string,token:string,expires_at:int,held:int}|array{ok:bool,error:string}
     */
    public function createHeldChild(string $parentBatchId, int $adminActorId): array
    {
        return $this->createHeldChildInternal($parentBatchId, $adminActorId, null);
    }

    /**
     * @param ?int $onlyProductId single-row decision (fix
     *        round 4): the child carries only that held row;
     *        the parent's other held rows stay queued.
     * @return array{batch_id:string,token:string,expires_at:int,held:int}|array{ok:bool,error:string}
     */
    private function createHeldChildInternal(string $parentBatchId, int $adminActorId, ?int $onlyProductId): array
    {
        $parent = $this->store->get($parentBatchId);
        if (null === $parent) {
            return ['ok' => false, 'error' => 'batch_not_found'];
        }
        // Held child only from an applied parent (fix round 2,
        // architect B2): a preview/applying parent's anomalous
        // rows must not be decided before the seller batch
        // itself has applied.
        if ('applied' !== (string) ($parent['status'] ?? '')) {
            return ['ok' => false, 'error' => 'parent_not_applied'];
        }
        // Single active child: duplicate children were issuable
        // and only the conflict check saved the data.
        foreach ($this->store->childrenOf($parentBatchId) as $child) {
            if (in_array((string) ($child['status'] ?? ''),
                    ['preview', 'applying'], true)) {
                return ['ok' => false, 'error' => 'held_child_exists',
                    'batch_id' => (string) $child['batch_id']];
            }
        }
        // Cross-batch dedupe (fix round 4): a product with a
        // NEWER held row in another applied batch is decided
        // from that newer proposal; building a child from the
        // stale row would apply yesterday's price over it.
        $parentSince = (int) ($parent['applied_at'] ?? $parent['created_at'] ?? 0);
        $newerHeld = [];
        foreach ($this->store->heldQueue(500) as $queueRow) {
            if ((string) ($queueRow['batch_id'] ?? '') !== $parentBatchId
                && (int) ($queueRow['held_since'] ?? 0) > $parentSince) {
                $newerHeld[(int) ($queueRow['id'] ?? 0)] = true;
            }
        }
        $rows = [];
        $superseded = 0;
        foreach ((array) $parent['items'] as $item) {
            if ('held' === (string) ($item['status'] ?? '')) {
                if (null !== $onlyProductId
                    && (int) ($item['id'] ?? 0) !== $onlyProductId) {
                    continue;
                }
                if (!empty($newerHeld[(int) ($item['id'] ?? 0)])) {
                    $superseded++;
                    continue;
                }
                $item['status'] = 'changed';
                $item['held_override'] = true;
                $rows[] = $item;
            }
        }
        if ([] === $rows) {
            return ['ok' => false,
                'error' => $superseded > 0 ? 'held_superseded'
                    : (null !== $onlyProductId
                        ? 'held_row_not_found' : 'no_held_rows'),
                'superseded' => $superseded];
        }
        // Atomic single-child (fix round 3, architect C2): the
        // check above only shapes the error; the store insert
        // is the atomic guard two concurrent admins race on.
        $this->store->pruneExpiredPreviews(($this->clock)() - self::TOKEN_TTL);
        [$childBatch, $childToken] = $this->buildPreviewBatch(
            ['rows' => $rows, 'counts' => ['held' => count($rows)],
             'snapshot_hash' => hash('sha256', (string) json_encode($rows))],
            $adminActorId,
            'held_child',
            $parentBatchId
        );
        if (!$this->store->insertHeldChildIfNoneActive($childBatch)) {
            foreach ($this->store->childrenOf($parentBatchId) as $child) {
                if (in_array((string) ($child['status'] ?? ''),
                        ['preview', 'applying'], true)) {
                    return ['ok' => false, 'error' => 'held_child_exists',
                        'batch_id' => (string) $child['batch_id']];
                }
            }
            return ['ok' => false, 'error' => 'held_child_exists'];
        }
        $issued = ['batch_id' => $childBatch['batch_id'], 'token' => $childToken,
            'expires_at' => $childBatch['token_expires_at']];
        // Integration E: the panel needs the diff to render the
        // child apply form (confirm + held checkbox); without a
        // preview payload the held flow dead-ended after creation.
        $displayRows = array_map(static function (array $item): array {
            $item['status'] = 'held';
            return $item;
        }, $rows);
        return $issued + ['held' => count($rows), 'preview' => [
            'rows' => $displayRows,
            'counts' => ['changed' => 0, 'held' => count($rows),
                'unchanged' => 0, 'invalid' => 0],
        ]];
    }

    /**
     * Reject ONE held row (fix round 3, merchant \u00a74; round 4
     * architect D2 / wp-woo \u00a74 / security \u00a73.8): the admin
     * refuses a single anomalous row; its price never changes
     * and the batch's other held rows stay queued. Only from
     * an applied parent, only a currently-held row.
     *
     * Round-4 integrity on top of the conditional single-row
     * update: the audit row is written AFTER the transition
     * succeeds (audit failure is reported as audit_failed
     * with the rejection standing, never an audit claiming a
     * rejection that did not persist, and a save exception
     * is an honest reject_save_failed, not a 500). A preview
     * held-child containing the row has the row removed so
     * it can never apply a rejected price (an applying child
     * refuses the reject: decide the child first), and
     * duplicate held rows for the same product in OTHER
     * applied batches are rejected with it (cross-batch
     * dedupe: one decision settles the product).
     *
     * @return array{ok:bool,error:?string,held_remaining:int,
     *               also_rejected_batches:string[],child_batch_id:?string}
     */
    public function rejectHeldRow(string $batchId, int $productId, int $adminActorId): array
    {
        $fail = static fn (string $e, int $left = 0): array => [
            'ok' => false, 'error' => $e, 'held_remaining' => $left,
            'also_rejected_batches' => [], 'child_batch_id' => null,
        ];
        $batch = $this->store->get($batchId);
        if (null === $batch) {
            return $fail('batch_not_found');
        }
        if ('applied' !== (string) ($batch['status'] ?? '')) {
            return $fail('parent_not_applied');
        }
        $found = null;
        foreach ((array) $batch['items'] as $item) {
            if ((int) ($item['id'] ?? 0) === $productId
                && 'held' === (string) ($item['status'] ?? '')) {
                $found = $item;
                break;
            }
        }
        if (null === $found) {
            return $fail('held_row_not_found');
        }
        $previewChild = null;
        foreach ($this->store->childrenOf($batchId) as $child) {
            $childStatus = (string) ($child['status'] ?? '');
            if (!in_array($childStatus, ['preview', 'applying'], true)) {
                continue;
            }
            foreach ((array) ($child['items'] ?? []) as $childItem) {
                if ((int) ($childItem['id'] ?? 0) === $productId) {
                    if ('applying' === $childStatus) {
                        return $fail('held_child_applying');
                    }
                    $previewChild = $child;
                }
            }
        }
        // Atomic child removal FIRST (fix round 6): the old
        // whole-batch save($previewChild) could overwrite a
        // child claimed applying in the race window back to
        // preview with stale items. removeHeldChildItem
        // succeeds only while the child is still preview;
        // losing that race leaves the parent held, untouched.
        $childBatchId = null;
        if (null !== $previewChild) {
            $childBatchId = (string) $previewChild['batch_id'];
            try {
                $removed = $this->store->removeHeldChildItem(
                    $childBatchId, $productId, ($this->clock)());
            } catch (\Throwable) {
                $removed = false;
            }
            if (!$removed) {
                return $fail('held_child_applying');
            }
        }
        try {
            $moved = $this->store->rejectHeldItem($batchId, $productId);
        } catch (\Throwable) {
            return $fail('reject_save_failed');
        }
        if (!$moved) {
            return $fail('held_row_not_found');
        }
        $alsoRejected = [];
        foreach ($this->store->heldQueue(500) as $row) {
            if ((int) ($row['id'] ?? 0) === $productId
                && (string) ($row['batch_id'] ?? '') !== $batchId) {
                try {
                    if ($this->store->rejectHeldItem(
                            (string) $row['batch_id'], $productId)) {
                        $alsoRejected[] = (string) $row['batch_id'];
                    }
                } catch (\Throwable) {
                    // Duplicate cleanup failure shows as absence
                    // from also_rejected_batches in the audit;
                    // the primary rejection already stands.
                }
            }
        }
        $remaining = 0;
        $fresh = $this->store->get($batchId);
        foreach ((array) ($fresh['items'] ?? []) as $item) {
            if ('held' === (string) ($item['status'] ?? '')) {
                $remaining++;
            }
        }
        if (!$this->audit('price_held_rejected', $adminActorId, [
            'batch_id' => $batchId, 'product_id' => $productId,
            'new_regular' => $found['new_regular'] ?? null,
            'expected_regular' => $found['expected_regular'] ?? null,
            'also_rejected_batches' => $alsoRejected,
            'child_batch_id' => $childBatchId,
        ], $batchId)) {
            return ['ok' => false, 'error' => 'audit_failed',
                'held_remaining' => $remaining,
                'also_rejected_batches' => $alsoRejected,
                'child_batch_id' => $childBatchId];
        }
        return ['ok' => true, 'error' => null,
            'held_remaining' => $remaining,
            'also_rejected_batches' => $alsoRejected,
            'child_batch_id' => $childBatchId];
    }

    /**
     * Approve ONE held row (fix round 4, merchant): mirror of
     * rejectHeldRow through the existing child-batch machinery
     * — a single-row held child (parent link, atomic
     * single-active-child guard, superseded-by-newer check)
     * is created and immediately applied with applyHeld=true,
     * so validity/conflict revalidation, the atomic claim,
     * intent/completion audit and parent-row sync are exactly
     * the batch path's, never a parallel write. The parent's
     * other held rows stay queued. Older duplicate held rows
     * for the same product in other batches are settled
     * (rejected) after a successful apply — one decision
     * settles the product, as with reject — and named in
     * also_settled_batches. The price_held_approved audit is
     * written after the apply lands; its failure is reported
     * as audit_failed with the approval standing (mirror of
     * reject). An active preview/applying child refuses the
     * single-row approve (held_child_exists): decide that
     * child first.
     *
     * @param callable(int):?array $currentRow
     * @param callable(array):bool $writer
     * @return array{ok:bool,error:?string,applied:int[],
     *               conflicts:array,invalid:int[],
     *               child_batch_id:?string,
     *               also_settled_batches:string[]}
     */
    public function approveHeldRow(string $batchId, int $productId, int $adminActorId, callable $currentRow, callable $writer): array
    {
        $fail = static fn (string $e): array => [
            'ok' => false, 'error' => $e, 'applied' => [],
            'conflicts' => [], 'invalid' => [],
            'child_batch_id' => null, 'also_settled_batches' => [],
        ];
        $issued = $this->createHeldChildInternal($batchId, $adminActorId, $productId);
        // Error shapes carry ok=false (held_child_exists also
        // names the existing child batch_id, without a token).
        if (false === ($issued['ok'] ?? true)
            || empty($issued['batch_id']) || empty($issued['token'])) {
            return $fail((string) ($issued['error'] ?? 'held_approve_failed'));
        }
        $childId = (string) $issued['batch_id'];
        $result = $this->apply(
            $childId, (string) $issued['token'], $adminActorId,
            $currentRow, $writer, true
        );
        $applied = array_map('intval', (array) ($result['applied'] ?? []));
        if (empty($result['ok']) || !in_array($productId, $applied, true)) {
            $error = (string) ($result['error'] ?? '');
            if ('' === $error) {
                // Honest labels (fix round 5, architect):
                // a writer failure is not an invalid row.
                $error = [] !== (array) ($result['conflicts'] ?? [])
                    ? 'held_conflict'
                    : ([] !== (array) ($result['errors'] ?? [])
                        ? 'held_writer_error' : 'held_row_invalid');
            }
            return [
                'ok' => false, 'error' => $error, 'applied' => $applied,
                'conflicts' => (array) ($result['conflicts'] ?? []),
                'invalid' => (array) ($result['invalid'] ?? []),
                'errors' => (array) ($result['errors'] ?? []),
                // Row stays held/retryable on conflict,
                // writer error and invalid (syncParentHeld).
                'retryable' => true,
                'child_batch_id' => $childId,
                'also_settled_batches' => [],
            ];
        }
        $alsoSettled = [];
        foreach ($this->store->heldQueue(500) as $row) {
            if ((int) ($row['id'] ?? 0) === $productId
                && (string) ($row['batch_id'] ?? '') !== $batchId) {
                try {
                    if ($this->store->rejectHeldItem(
                            (string) $row['batch_id'], $productId)) {
                        $alsoSettled[] = (string) $row['batch_id'];
                    }
                } catch (\Throwable) {
                    // Duplicate cleanup failure shows as absence
                    // from also_settled_batches; the approved
                    // price already stands and the stale row
                    // conflicts if ever decided.
                }
            }
        }
        if (!$this->audit('price_held_approved', $adminActorId, [
            'batch_id' => $batchId, 'product_id' => $productId,
            'child_batch_id' => $childId,
            'also_settled_batches' => $alsoSettled,
        ], $batchId)) {
            return [
                'ok' => false, 'error' => 'audit_failed',
                'applied' => $applied, 'conflicts' => [],
                'invalid' => [], 'child_batch_id' => $childId,
                'also_settled_batches' => $alsoSettled,
            ];
        }
        return [
            'ok' => true, 'error' => null, 'applied' => $applied,
            'conflicts' => [], 'invalid' => [],
            'child_batch_id' => $childId,
            'also_settled_batches' => $alsoSettled,
        ];
    }

    /** Validity that even an admin override may never cross. */
    public static function heldRowIsValid(array $item): bool
    {
        $regular = $item['new_regular'] ?? null;
        $sale = $item['new_sale'] ?? null;
        if (null !== $regular && (int) $regular <= 0) {
            return false;
        }
        if (null !== $sale && (int) $sale <= 0) {
            return false;
        }
        if (null !== $sale && null !== $regular && (int) $sale >= (int) $regular) {
            return false;
        }
        if (null === $regular && null !== $sale) {
            return false;
        }
        return in_array((string) ($item['new_stock_status'] ?? 'instock'),
            ['instock', 'outofstock', 'onbackorder'], true);
    }

    /**
     * Apply a preview batch, optionally in chunked continuation
     * (fix round 5, seo-perf §1 / QA: 50-row sync apply measured
     * ~20s / 3,417 queries, so a 1,000-row sync apply would run
     * ~400s). With $chunkLimit set, one call executes at most
     * that many writable rows, persists per-row outcomes and
     * progress (report.progress), keeps the batch 'applying'
     * under a refreshed claim lease with the same one-time
     * token, and returns complete=false; the client repeats
     * the call (same batch_id + token + actor) until
     * complete=true seals the batch 'applied' and consumes the
     * token. Safety is unchanged from the sync path:
     * - exactly one executor per slice: the first slice wins
     *   the atomic preview->applying claim, every continuation
     *   wins an atomic CAS re-claim on claimed_at (a concurrent
     *   continuation gets claim_lost and writes nothing);
     * - idempotent rows: terminal row outcomes (applied / held
     *   / invalid / conflict / error / unchanged) are never
     *   re-executed, and a row already at its new values counts
     *   as applied without a rewrite (crash-after-write);
     * - abandonment: if the client stops, the lease expires
     *   (CLAIM_LEASE) and recoverStuck() finishes the batch
     *   exactly as for a crashed sync apply;
     * - audit: intent once at first claim, price_batch_chunk
     *   before each continuation slice, completion only at seal
     *   (fail-closed as before).
     * $rowsByIds, when given, batch-prefetches the slice's
     * current rows (WooPriceRepository::rowsByIds) instead of
     * one currentRow() lookup per row (seo-perf §1 finding).
     *
     * @param callable(int):?array $currentRow
     * @param callable(array):bool $writer
     * @param null|callable(int[]):array<int,?array> $rowsByIds
     * @return array{ok:bool,error:?string,applied:int[],held:int[],conflicts:array,invalid:int[],complete:bool,progress:array}
     */
    public function apply(string $batchId, string $token, int $actorId, callable $currentRow, callable $writer, bool $applyHeld = false, ?int $chunkLimit = null, ?callable $rowsByIds = null): array
    {
        $fail = static fn (string $e): array => [
            'ok' => false, 'error' => $e, 'applied' => [], 'held' => [], 'conflicts' => [], 'invalid' => [],
            'complete' => false, 'progress' => [],
        ];
        $batch = $this->store->get($batchId);
        if (null === $batch) {
            return $fail('batch_not_found');
        }
        $status = (string) $batch['status'];
        // Stuck-claim recovery (fix round 2, architect B2): a
        // batch claimed preview->applying whose process died is
        // resumable by its actor with the same token once the
        // claim lease expires; before that it is still owned.
        // Chunked continuation (fix round 5) is the one
        // exception: the owning actor may continue an
        // 'applying' batch inside its lease, but only through
        // the CAS re-claim below, so two continuations racing
        // still execute exactly one slice.
        $resuming = 'applying' === $status && $this->leaseExpired($batch);
        $continuing = 'applying' === $status && null !== $chunkLimit;
        if ('preview' !== $status && !$resuming && !$continuing) {
            return $fail('token_consumed');
        }
        if ((int) $batch['actor_id'] !== $actorId) {
            return $fail('actor_mismatch');
        }
        // Absolute token deadline (fix round 6): set once at
        // first claim, never extended per slice — a
        // continuation after it is refused and recovery
        // drains the batch in bounded slices instead. The
        // old per-slice extension meant the token never
        // expired (30-day continuation probe).
        if (($this->clock)() > (int) ($batch['token_expires_at'] ?? 0)) {
            return $fail('token_expired');
        }
        if (!hash_equals((string) ($batch['apply_token_hash'] ?? ''), hash('sha256', $token))) {
            return $fail('token_invalid');
        }
        $items = (array) $batch['items'];
        if (count($items) > BulkPriceEditor::MAX_APPLY_ROWS) {
            return $fail('too_many_rows');
        }
        if ('preview' === $status) {
            if (!$this->audit('price_batch_intent', $actorId,
                ['batch_id' => $batchId, 'rows' => count($items),
                 'chunk_rows' => $chunkLimit], $batchId)) {
                return $fail('audit_failed');
            }
            // Atomic claim: exactly one concurrent apply proceeds.
            if (!$this->store->claim($batchId, 'preview', 'applying')) {
                return $fail('token_consumed');
            }
            $batch['status'] = 'applying';
            $batch['claimed_at'] = ($this->clock)();
            $batch['token_expires_at'] = max(
                (int) ($batch['token_expires_at'] ?? 0),
                ($this->clock)() + self::TOKEN_TTL);
            $this->store->save($batch);
        } else {
            // A lease-expired sync resume is a fresh execution
            // attempt: intent audit first (pre-round-5 shape),
            // then the CAS re-claim decides the single executor.
            if ($resuming && null === $chunkLimit
                && !$this->audit('price_batch_intent', $actorId,
                    ['batch_id' => $batchId, 'rows' => count($items),
                     'resuming' => true], $batchId)) {
                return $fail('audit_failed');
            }
            // Atomic re-claim (fix round 3, extended round 5 to
            // in-lease continuation): manual resume, chunk
            // continuation and cron recovery racing one batch —
            // exactly one executes the slice. Re-claim first so
            // a losing continuation writes no chunk audit row.
            $claimedAt = $this->reclaimAt($batch, 'applying');
            if (null === $claimedAt) {
                return $fail('claim_lost');
            }
            $batch['claimed_at'] = $claimedAt;
            if (!$this->audit('price_batch_chunk', $actorId,
                ['batch_id' => $batchId, 'rows' => count($items),
                 'chunk_rows' => $chunkLimit, 'resuming' => $resuming],
                $batchId)) {
                // No slice executed; persist idle so the
                // actor can retry before the token deadline.
                $batch['claimed_at'] = -($this->clock)();
                $this->store->save($batch);
                return $fail('audit_failed');
            }
        }
        return $this->executeApply($batch, $actorId, $currentRow, $writer,
            $applyHeld, $resuming, $chunkLimit, $rowsByIds);
    }

    /**
     * Lease marker (fix round 6): claimed_at > 0 = a slice
     * is RUNNING since then; claimed_at < 0 = idle between
     * slices since -claimed_at; null = never claimed/sealed.
     * The old single positive marker let a concurrent
     * continuation CAS against the winner's fresh claimed_at
     * and execute a second slice — exactly-one was false.
     */
    private function leaseExpired(array $batch): bool
    {
        $claimedAt = $batch['claimed_at'] ?? null;
        $since = null === $claimedAt
            ? (int) ($batch['created_at'] ?? 0) : abs((int) $claimedAt);
        return ($this->clock)() - $since > self::CLAIM_LEASE;
    }

    /** A slice is executing right now under a live lease. */
    private function sliceRunning(array $batch): bool
    {
        return (int) ($batch['claimed_at'] ?? 0) > 0
            && !$this->leaseExpired($batch);
    }

    /** Atomic re-claim of a stuck batch at its current status. */
    private function reclaim(array $batch, string $status): bool
    {
        return null !== $this->reclaimAt($batch, $status);
    }

    /**
     * CAS re-claim returning the new claimed_at, or null when
     * another executor won. The new timestamp is strictly
     * greater than the expected one: an in-lease chunk
     * continuation can land in the same second as the previous
     * slice, and a same-value UPDATE reports 0 changed rows in
     * MySQL, which would fail winner and loser alike. Rapid
     * slices can push claimed_at a few seconds into the future
     * (at most one second per slice; 40 slices for a full
     * 1,000-row batch), which only delays lease-expiry
     * recovery by that much — never weakens it.
     */
    private function reclaimAt(array $batch, string $status): ?int
    {
        if ($this->sliceRunning($batch)) {
            return null; // exactly one executor (fix round 6)
        }
        $expected = isset($batch['claimed_at']) && null !== $batch['claimed_at']
            ? (int) $batch['claimed_at'] : null;
        $new = ($this->clock)();
        if (null !== $expected && $expected > 0 && $new <= $expected) {
            $new = $expected + 1;
        }
        return $this->store->reclaim(
            (string) $batch['batch_id'], $status, $expected, $new)
            ? $new : null;
    }

    /**
     * Lease heartbeat (fix round 7, architect §2): a slice
     * running past CLAIM_LEASE renews its claimed_at by CAS
     * before each row and before persisting, so recovery
     * never reclaims a live slice and exactly one executor
     * writes. False = claim lost to another executor; the
     * caller aborts WITHOUT saving (rows already written
     * are idempotent for the winner). A single writer call
     * hanging past the lease can still overlap on that one
     * row — heartbeat bounds it to that row, documented.
     */
    private function renewClaim(array &$batch, string $status): bool
    {
        $claimedAt = (int) ($batch['claimed_at'] ?? 0);
        if ($claimedAt <= 0
            || ($this->clock)() - $claimedAt < 60) {
            return true;
        }
        $new = max(($this->clock)(), $claimedAt + 1);
        if (!$this->store->reclaim(
                (string) $batch['batch_id'], $status, $claimedAt, $new)) {
            return false;
        }
        $batch['claimed_at'] = $new;
        return true;
    }

    /**
     * Row execution shared by apply() and stuck recovery.
     * Idempotent: rows already at their new values (crash after
     * write, or a previous partial run) count as applied and are
     * never rewritten; terminal outcomes from earlier chunk
     * slices (applied/held/invalid/conflict/error/unchanged)
     * are counted, never re-executed. With $chunkLimit, at most
     * that many writable rows execute; the rest stay pending,
     * outcomes + progress persist, and the batch stays
     * 'applying' (complete=false) for continuation. Completion
     * audit is fail-closed: on audit failure the batch stays
     * 'applying' with an expired lease so recovery retries the
     * seal instead of sealing unaudited.
     *
     * @param null|callable(int[]):array<int,?array> $rowsByIds
     */
    private function executeApply(array $batch, int $actorId, callable $currentRow, callable $writer, bool $applyHeld, bool $recovered = false, ?int $chunkLimit = null, ?callable $rowsByIds = null): array
    {
        $batchId = (string) $batch['batch_id'];
        $items = (array) $batch['items'];
        $applied = $held = $invalid = $conflicts = $errors = [];
        $writes = 0;
        $examined = 0; // slice rows judged (r7 recovery budget)
        // Classify first so the slice's current rows can be
        // batch-prefetched (rowsByIds) instead of one
        // currentRow() lookup per row (fix round 5, seo-perf
        // \u00a71). Cheap terminal rows never consume slice budget.
        $slice = [];
        $pending = 0;
        foreach ($items as $i => $item) {
            $status = (string) ($item['status'] ?? '');
            $isHeld = 'held' === $status || !empty($item['held_override']);
            $writable = !in_array($status,
                    ['unchanged', 'invalid', 'applied', 'conflict', 'error'], true)
                && !($isHeld && !$applyHeld)
                && !($isHeld && !self::heldRowIsValid($item));
            if (!$writable) {
                continue;
            }
            if (null === $chunkLimit || count($slice) < $chunkLimit) {
                $slice[$i] = (int) $item['id'];
            } else {
                $pending++;
            }
        }
        $prefetched = null;
        if (null !== $rowsByIds && [] !== $slice
            && count($slice) === count(array_unique($slice))) {
            // Distinct ids only: a duplicated product in one
            // slice must see the previous write, so duplicates
            // fall back to sequential currentRow() lookups.
            try {
                // rowsByIds returns a LIST of rows (input order),
                // not an id-keyed map — normalize by row id.
                // (Live-caught fix round 5: indexing the list by
                // product id conflicted every row whose id was
                // not also a list offset.)
                $prefetched = [];
                foreach ((array) $rowsByIds(array_values($slice)) as $row) {
                    if (is_array($row) && isset($row['id'])) {
                        $prefetched[(int) $row['id']] = $row;
                    }
                }
            } catch (\Throwable) {
                $prefetched = null; // fall back to per-row reads
            }
        }
        foreach ($items as $i => $item) {
            $status = (string) ($item['status'] ?? '');
            if ('unchanged' === $status) {
                continue;
            }
            if ('invalid' === $status) {
                $invalid[] = (int) $item['id'];
                continue;
            }
            if ('applied' === $status) {
                $applied[] = (int) $item['id'];
                continue;
            }
            if ('conflict' === $status) {
                // Terminal from an earlier slice: counted,
                // never re-judged against a moved price.
                $conflicts[] = ['id' => (int) $item['id'],
                    'expected_regular' => $item['expected_regular'] ?? null,
                    'current_regular' => null,
                    'expected_stock_status' => $item['expected_stock_status'] ?? null,
                    'current_stock_status' => null];
                continue;
            }
            if ('error' === $status) {
                $invalid[] = (int) $item['id'];
                $errors[] = (int) $item['id'];
                continue;
            }
            $isHeld = 'held' === $status || !empty($item['held_override']);
            if ($isHeld && !$applyHeld) {
                $held[] = (int) $item['id'];
                $items[$i]['status'] = 'held';
                continue; // rest of the batch still applies (canon)
            }
            if ($isHeld && !self::heldRowIsValid($item)) {
                // Override crosses the cap, never validity (S3).
                $invalid[] = (int) $item['id'];
                $items[$i]['status'] = 'invalid';
                $items[$i]['reasons'] = array_values(array_unique(array_merge(
                    (array) ($item['reasons'] ?? []), ['held_row_invalid']
                )));
                continue;
            }
            if (!isset($slice[$i])) {
                continue; // pending: a later slice executes it
            }
            if (!$this->renewClaim($batch, 'applying')) {
                return ['ok' => false, 'error' => 'claim_lost',
                    'batch_id' => $batchId, 'applied' => $applied,
                    'held' => $held, 'conflicts' => $conflicts,
                    'invalid' => $invalid, 'errors' => $errors,
                    'writes' => $writes, 'examined' => $examined,
                    'complete' => false, 'progress' => []];
            }
            $examined++;
            $current = null !== $prefetched
                ? ($prefetched[(int) $item['id']] ?? null)
                : $currentRow((int) $item['id']);
            if (null !== $current
                && ($current['regular_price'] ?? null) === ($item['new_regular'] ?? null)
                && ($current['sale_price'] ?? null) === ($item['new_sale'] ?? null)
                && (string) ($current['stock_status'] ?? '') === (string) ($item['new_stock_status'] ?? '')) {
                // Crash after the write landed: idempotent resume.
                $applied[] = (int) $item['id'];
                $items[$i]['status'] = 'applied';
                continue;
            }
            if (null === $current
                || ($current['regular_price'] ?? null) !== ($item['expected_regular'] ?? null)
                || ($current['sale_price'] ?? null) !== ($item['expected_sale'] ?? null)
                || (string) ($current['stock_status'] ?? '') !== (string) ($item['expected_stock_status'] ?? '')) {
                $conflicts[] = [
                    'id' => (int) $item['id'],
                    'expected_regular' => $item['expected_regular'] ?? null,
                    'current_regular' => $current['regular_price'] ?? null,
                    'expected_stock_status' => $item['expected_stock_status'] ?? null,
                    'current_stock_status' => $current['stock_status'] ?? null,
                ];
                $items[$i]['status'] = 'conflict';
                continue;
            }
            $writes++;
            try {
                $written = (bool) $writer($item);
            } catch (\Throwable) {
                $written = false;
            }
            if ($written) {
                $applied[] = (int) $item['id'];
                $items[$i]['status'] = 'applied';
            } else {
                $invalid[] = (int) $item['id'];
                $errors[] = (int) $item['id'];
                $items[$i]['status'] = 'error';
            }
        }
        $complete = 0 === $pending;
        $progress = [
            'total' => count($items),
            'done' => count($items) - $pending,
            'remaining' => $pending,
            'chunk_rows' => $chunkLimit,
            'complete' => $complete,
        ];
        $batch['items'] = $items;
        $batch['report'] = [
            'applied' => count($applied), 'held' => count($held),
            'conflicts' => count($conflicts), 'invalid' => count($invalid),
            'progress' => $progress,
        ];
        if (!$this->renewClaim($batch, 'applying')) {
            return ['ok' => false, 'error' => 'claim_lost',
                'batch_id' => $batchId, 'applied' => $applied,
                'held' => $held, 'conflicts' => $conflicts,
                'invalid' => $invalid, 'errors' => $errors,
                'writes' => $writes, 'examined' => $examined,
                'complete' => false, 'progress' => $progress];
        }
        if (!$complete) {
            // Slice persisted; batch stays applying under the
            // refreshed lease with the token unconsumed so the
            // actor continues (or recovery finishes after lease
            // expiry). Parent held rows sync only at seal.
            $batch['status'] = 'applying';
            $batch['claimed_at'] = -($this->clock)(); // idle (r6)
            $this->store->save($batch);
            return ['ok' => true, 'error' => null, 'batch_id' => $batchId,
                'applied' => $applied, 'held' => $held,
                'conflicts' => $conflicts, 'invalid' => $invalid,
                'errors' => $errors, 'writes' => $writes, 'examined' => $examined,
                'complete' => false, 'progress' => $progress];
        }
        // Completion audit fail-closed (architect B4): no audit
        // row, no seal. The batch stays applying/lease-expired
        // with item outcomes saved, so recovery re-seals it.
        if (!$this->audit('price_batch_applied', $actorId, [
            'batch_id' => $batchId, 'applied' => count($applied),
            'held' => count($held), 'conflicts' => count($conflicts),
            'invalid' => count($invalid), 'apply_held' => $applyHeld,
            'recovered' => $recovered,
        ], $batchId)) {
            $batch['status'] = 'applying';
            $batch['claimed_at'] = ($this->clock)() - self::CLAIM_LEASE - 1;
            $this->store->save($batch);
            return ['ok' => false, 'error' => 'audit_failed', 'batch_id' => $batchId,
                'applied' => $applied, 'held' => $held,
                'conflicts' => $conflicts, 'invalid' => $invalid,
                'errors' => $errors, 'writes' => $writes, 'examined' => $examined,
                'complete' => false, 'progress' => $progress];
        }
        $batch['status'] = 'applied';
        $batch['applied_at'] = ($this->clock)();
        $batch['claimed_at'] = null;
        $batch['apply_token_hash'] = null; // one-time token consumed
        $this->store->save($batch);
        $this->syncParentHeld($batch, $items);
        return [
            'ok' => true, 'error' => null, 'batch_id' => $batchId,
            'applied' => $applied,
            'held' => $held, 'conflicts' => $conflicts, 'invalid' => $invalid,
            'errors' => $errors, 'writes' => $writes, 'examined' => $examined,
            'complete' => true, 'progress' => $progress,
        ];
    }

    /**
     * Reflect a child batch outcome onto the parent's held
     * rows. ONLY 'applied' settles a parent row (fix round
     * 5, architect): conflict / writer-error / invalid
     * outcomes leave the parent row 'held' so it stays in
     * the decision queue and approve/reject can be retried
     * — previously syncParentHeld copied the child outcome
     * verbatim and the row vanished from the queue forever
     * with no retry path.
     */
    private function syncParentHeld(array $batch, array $items): void
    {
        $parentId = (string) ($batch['parent_batch_id'] ?? '');
        if ('' === $parentId) {
            return;
        }
        $parent = $this->store->get($parentId);
        if (null === $parent) {
            return;
        }
        $outcome = [];
        foreach ($items as $item) {
            $outcome[(int) $item['id']] = (string) $item['status'];
        }
        $changed = false;
        foreach ((array) $parent['items'] as $i => $item) {
            if ('held' === (string) ($item['status'] ?? '')
                && 'applied' === ($outcome[(int) $item['id']] ?? '')) {
                $parent['items'][$i]['status'] = $outcome[(int) $item['id']];
                $changed = true;
            }
        }
        if ($changed) {
            $this->store->save($parent);
        }
    }

    /**
     * Roll back within 7 days, bound to the batch actor
     * (admin may roll back any batch), in bounded slices
     * (fix round 6, architect/seo-perf): at most $chunkLimit
     * pending rows are examined/written per call — the old
     * unbounded loop wrote 200 rows in one request and
     * recovery could run it on a panel load. Restored rows
     * are marked 'rolled_back' so slices resume where they
     * stopped; conflict rows are marked 'rollback_conflict'
     * so they cannot starve later rows, and completion
     * with ANY conflicts (fix round 8: partial counts too,
     * not only all-conflict) resets them to 'applied'
     * (retryable) and seals 'rollback_blocked' with a
     * non-ok result + audited transition, never
     * 'rolled_back' over stranded rows. Incomplete slices
     * stay 'rolling_back' idle
     * (claimed_at < 0) for the next call/recovery slice.
     *
     * @param null|callable(int[]):array $rowsByIds
     * @return array{ok:bool,error:?string,restored:int[],
     *   conflicts:array,complete:bool,writes:int,progress:array}
     */
    /**
     * Conflict row for rollback results + queue (r10): the
     * applied target (regular/sale/stock) and sku ride along
     * so the merchant can restore exactly what was applied.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private static function conflictRow(array $item, string $reason): array
    {
        return ['id' => (int) $item['id'], 'reason' => $reason,
            'sku' => (string) ($item['sku'] ?? ''),
            'expected_regular' => $item['expected_regular'] ?? null,
            'expected_sale' => $item['expected_sale'] ?? null,
            'new_regular' => $item['new_regular'] ?? null,
            'new_sale' => $item['new_sale'] ?? null,
            'new_stock_status' => (string) ($item['new_stock_status'] ?? ''),
            'expected_stock_status' => (string) ($item['expected_stock_status'] ?? '')];
    }

    public function rollback(string $batchId, callable $currentRow, callable $writer, ?int $actorId = null, bool $isAdmin = false, ?int $chunkLimit = 25, ?callable $rowsByIds = null): array
    {
        $fail = static fn (string $e): array => ['ok' => false,
            'error' => $e, 'restored' => [], 'conflicts' => [],
            'complete' => false, 'writes' => 0, 'progress' => []];
        $batch = $this->store->get($batchId);
        if (null === $batch) {
            return $fail('batch_not_applied');
        }
        $status = (string) $batch['status'];
        if ('rolling_back' === $status && $this->sliceRunning($batch)) {
            return $fail('claim_lost'); // exactly one executor
        }
        $resuming = 'rolling_back' === $status;
        // Terminal all-conflict state (r7): manual retry is
        // allowed (window-exempt, rollback already started),
        // recovery never picks it up — no loop, no re-audit.
        $retrying = 'rollback_blocked' === $status;
        if ('applied' !== $status && !$resuming && !$retrying) {
            return $fail('batch_not_applied');
        }
        if (null !== $actorId && !$isAdmin && (int) $batch['actor_id'] !== $actorId) {
            return $fail('actor_mismatch');
        }
        // Window gates STARTING a rollback (fix round 3): a
        // claimed rolling_back past day 7 must still finish.
        if (!$resuming && !$retrying
            && ($this->clock)() - (int) ($batch['applied_at'] ?? 0) > self::ROLLBACK_WINDOW) {
            return $fail('rollback_window_expired');
        }
        if (!$resuming) {
            if (!$this->store->claim($batchId, $status, 'rolling_back')) {
                return $fail('batch_not_applied');
            }
            $batch['status'] = 'rolling_back';
            $batch['claimed_at'] = ($this->clock)();
            $this->store->save($batch);
        } else {
            $claimedAt = $this->reclaimAt($batch, 'rolling_back');
            if (null === $claimedAt) {
                return $fail('claim_lost');
            }
            $batch['claimed_at'] = $claimedAt;
        }
        $items = (array) $batch['items'];
        $restored = $conflicts = [];
        $pendingIdx = [];
        foreach ($items as $i => $item) {
            $st = (string) ($item['status'] ?? '');
            if ('rolled_back' === $st) {
                $restored[] = (int) $item['id'];
            } elseif ('applied' === $st) {
                $pendingIdx[] = $i;
            } elseif ('rollback_conflict' === $st) {
                $conflicts[] = self::conflictRow($item,
                    (string) ($item['rollback_conflict'] ?? 'diverged'));
            }
        }
        $sliceIdx = null === $chunkLimit
            ? $pendingIdx : array_slice($pendingIdx, 0, max(1, $chunkLimit));
        $remaining = count($pendingIdx) - count($sliceIdx);
        $prefetched = null;
        if (null !== $rowsByIds && [] !== $sliceIdx) {
            try {
                $prefetched = [];
                $ids = array_map(static fn (int $i): int =>
                    (int) $items[$i]['id'], $sliceIdx);
                foreach ((array) $rowsByIds($ids) as $row) {
                    if (is_array($row) && isset($row['id'])) {
                        $prefetched[(int) $row['id']] = $row;
                    }
                }
            } catch (\Throwable) {
                $prefetched = null;
            }
        }
        $writes = 0;
        $examined = 0;
        foreach ($sliceIdx as $i) {
            if (!$this->renewClaim($batch, 'rolling_back')) {
                return ['ok' => false, 'error' => 'claim_lost',
                    'batch_id' => $batchId, 'restored' => $restored,
                    'conflicts' => $conflicts, 'complete' => false,
                    'writes' => $writes, 'examined' => $examined,
                    'progress' => []];
            }
            $examined++;
            $item = $items[$i];
            $current = null !== $prefetched
                ? ($prefetched[(int) $item['id']] ?? null)
                : $currentRow((int) $item['id']);
            if (null !== $current
                && ($current['regular_price'] ?? null) === ($item['expected_regular'] ?? null)
                && ($current['sale_price'] ?? null) === ($item['expected_sale'] ?? null)
                && (string) ($current['stock_status'] ?? '') === (string) ($item['expected_stock_status'] ?? '')) {
                $items[$i]['status'] = 'rolled_back';
                $restored[] = (int) $item['id']; // already restored
                continue;
            }
            if (null === $current
                || ($current['regular_price'] ?? null) !== ($item['new_regular'] ?? null)
                || ($current['sale_price'] ?? null) !== ($item['new_sale'] ?? null)
                || (string) ($current['stock_status'] ?? '') !== (string) ($item['new_stock_status'] ?? '')) {
                $items[$i]['status'] = 'rollback_conflict';
                $items[$i]['rollback_conflict'] = 'diverged';
                $conflicts[] = self::conflictRow($item, 'diverged');
                continue;
            }
            $restore = $item;
            $restore['new_regular'] = $item['expected_regular'] ?? null;
            $restore['new_sale'] = $item['expected_sale'] ?? null;
            $restore['new_stock_status'] = (string) ($item['expected_stock_status'] ?? 'instock');
            $writes++;
            try {
                $written = (bool) $writer($restore);
            } catch (\Throwable) {
                $written = false;
            }
            if ($written) {
                $items[$i]['status'] = 'rolled_back';
                $restored[] = (int) $item['id'];
            } else {
                $items[$i]['status'] = 'rollback_conflict';
                $items[$i]['rollback_conflict'] = 'write_failed';
                $conflicts[] = self::conflictRow($item, 'write_failed');
            }
        }
        $batch['items'] = $items;
        // Cumulative from row states (r9 merchant): $restored
        // is seeded with earlier slices' rolled_back rows, so
        // slice 2 of 60 reads 50, never this slice's 25. The
        // explicit aliases keep theme summaries honest even
        // if a caller treats 'restored' as slice-local.
        // Denominator = applied-ever rows only (r10 merchant):
        // held/unchanged/invalid preview rows were never
        // applied and never enter rollback, so restored +
        // conflicts + remaining must reconcile with total.
        $progress = ['total' => count($restored)
                + count($conflicts) + $remaining,
            'restored' => count($restored),
            'restored_cumulative' => count($restored),
            'restored_total' => count($restored),
            'conflicts' => count($conflicts),
            'remaining' => $remaining, 'chunk_rows' => $chunkLimit,
            'complete' => 0 === $remaining];
        if (!$this->renewClaim($batch, 'rolling_back')) {
            return ['ok' => false, 'error' => 'claim_lost',
                'batch_id' => $batchId, 'restored' => $restored,
                'conflicts' => $conflicts, 'complete' => false,
                'writes' => $writes, 'examined' => $examined,
                'progress' => $progress];
        }
        if ($remaining > 0) {
            $audited = $this->audit('price_batch_chunk',
                $actorId ?? (int) $batch['actor_id'], [
                    'batch_id' => $batchId, 'phase' => 'rollback',
                    'restored' => count($restored),
                    'remaining' => $remaining,
                ], $batchId);
            $batch['status'] = 'rolling_back';
            $batch['claimed_at'] = -($this->clock)(); // idle
            $this->store->save($batch);
            return ['ok' => $audited,
                'error' => $audited ? null : 'audit_failed',
                'batch_id' => $batchId, 'restored' => $restored,
                'conflicts' => $conflicts,
                'conflict_count' => count($conflicts),
                'complete' => false,
                'writes' => $writes, 'examined' => $examined, 'progress' => $progress];
        }
        if ([] !== $conflicts) {
            // Completion with conflicts (r8 convergent
            // stranding): sealing 'rolled_back' here left
            // conflict rows at the applied price with no
            // retry path (batch_not_applied thereafter) —
            // the natural fix-prices-mid-rollback order
            // lost every conflict row of earlier slices.
            // Conflict rows reset to 'applied' so a manual
            // retry re-examines exactly them; restored rows
            // stay 'rolled_back'. rollback_blocked is
            // manual-retry only (recovery never picks it
            // up, retention prunes it; status columns
            // widened to varchar(32) in schema v4).
            foreach ($items as $i => $item) {
                if ('rollback_conflict' === (string) ($item['status'] ?? '')) {
                    $items[$i]['status'] = 'applied'; // retryable
                    unset($items[$i]['rollback_conflict']);
                }
            }
            $batch['items'] = $items;
            // The blocked transition manufactures the
            // window-exempt retry right, so it is audited
            // (r8 security 3.6/architect 4); audit failure
            // leaves the batch rolling_back/lease-expired
            // with conflict rows already retryable, so
            // recovery/manual resume re-examines them and
            // nothing seals unaudited or stranded.
            if (!$this->audit('price_batch_rollback_blocked',
                    $actorId ?? (int) $batch['actor_id'], [
                        'batch_id' => $batchId,
                        'restored' => count($restored),
                        'conflicts' => count($conflicts),
                        'conflict_ids' => array_column($conflicts, 'id'),
                    ], $batchId)) {
                $batch['status'] = 'rolling_back';
                $batch['claimed_at'] = ($this->clock)()
                    - self::CLAIM_LEASE - 1;
                $this->store->save($batch);
                return ['ok' => false, 'error' => 'audit_failed',
                    'batch_id' => $batchId, 'restored' => $restored,
                    'conflicts' => $conflicts,
                    'conflict_count' => count($conflicts),
                    'complete' => false, 'writes' => $writes,
                    'examined' => $examined, 'progress' => $progress];
            }
            $batch['status'] = 'rollback_blocked';
            $batch['claimed_at'] = null;
            // Retention clock (r9): first blocked instant
            // stamps blocked_at; re-blocking on retry keeps
            // the earliest, so the announced deadline is
            // fixed and prune never silently runs from apply.
            if (empty($batch['blocked_at'])) {
                $batch['blocked_at'] = ($this->clock)();
            }
            $this->store->save($batch);
            return ['ok' => false,
                'error' => [] === $restored
                    ? 'all_conflicts' : 'rollback_conflicts',
                'batch_id' => $batchId,
                'restored' => $restored, 'conflicts' => $conflicts,
                'conflict_count' => count($conflicts),
                'complete' => true, 'writes' => $writes,
                'examined' => $examined, 'progress' => $progress];
        }
        if (!$this->audit('price_batch_rolled_back', $actorId ?? (int) $batch['actor_id'], [
            'batch_id' => $batchId, 'restored' => count($restored),
            'conflicts' => count($conflicts), 'recovered' => $resuming,
        ], $batchId)) {
            $batch['status'] = 'rolling_back';
            $batch['claimed_at'] = ($this->clock)() - self::CLAIM_LEASE - 1;
            $this->store->save($batch);
            return ['ok' => false, 'error' => 'audit_failed', 'batch_id' => $batchId,
                'restored' => $restored, 'conflicts' => $conflicts,
                'complete' => false, 'writes' => $writes,
                'progress' => $progress];
        }
        $batch['status'] = 'rolled_back';
        $batch['claimed_at'] = null;
        $this->store->save($batch);
        return ['ok' => true, 'error' => null, 'batch_id' => $batchId,
            'restored' => $restored, 'conflicts' => $conflicts,
            'conflict_count' => 0,
            'complete' => true, 'writes' => $writes, 'examined' => $examined,
            'progress' => $progress];
    }

    /**
     * Persistent blocked queue view (fix round 9, architect
     * blocked lifecycle): rollback_blocked batches from the
     * store, actor-scoped unless admin, oldest blocked
     * first — rediscoverable next day, never only inside
     * the 600s result transient. Each row carries the
     * cumulative restored count, bounded conflict ids/names
     * (100 per batch, titles filled from one bounded
     * title-only lookup of at most 500 ids, r12 seo-perf;
     * deleted products keep an empty
     * title for the theme's number fallback), blocked_at
     * and the retention deadline the prune actually uses
     * (blocked_at, legacy fallback applied/created, plus
     * RETENTION).
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,
     *               shown:int,limit:int,truncated:bool}
     */
    public function blockedQueueView(
        int $actorId, bool $isAdmin, int $limit = 50
    ): array {
        $meta = $this->store->blockedBatches($actorId, $isAdmin, $limit);
        $now = ($this->clock)();
        $rows = [];
        $nameIds = [];
        foreach ($meta['rows'] as $batch) {
            // Store rows carry exact aggregates + only the
            // first 100 conflicts (r12 seo-perf); counts
            // fall back to the items for a legacy store row.
            $conflicts = [];
            $restored = 0;
            foreach ((array) ($batch['items'] ?? []) as $item) {
                $status = (string) ($item['status'] ?? '');
                if ('rolled_back' === $status) {
                    $restored++;
                } elseif ('applied' === $status
                    || 'rollback_conflict' === $status) {
                    $conflicts[] = $item;
                }
            }
            $restored = isset($batch['restored_count'])
                ? (int) $batch['restored_count'] : $restored;
            $conflictCount = isset($batch['conflict_count'])
                ? (int) $batch['conflict_count']
                : count($conflicts);
            $blockedAt = isset($batch['blocked_at'])
                && null !== $batch['blocked_at']
                ? (int) $batch['blocked_at'] : null;
            $since = $blockedAt
                ?? (int) ($batch['applied_at']
                    ?? $batch['created_at'] ?? 0);
            $shown = array_slice($conflicts, 0, 100);
            foreach ($shown as $item) {
                if (count($nameIds) < 500) {
                    $nameIds[(int) $item['id']] = (int) $item['id'];
                }
            }
            $rows[] = [
                'batch_id' => (string) $batch['batch_id'],
                'actor_id' => (int) ($batch['actor_id'] ?? 0),
                'source' => (string) ($batch['source'] ?? ''),
                'status' => 'rollback_blocked',
                'created_at' => (int) ($batch['created_at'] ?? 0),
                'applied_at' => isset($batch['applied_at'])
                    && null !== $batch['applied_at']
                    ? (int) $batch['applied_at'] : null,
                'blocked_at' => $blockedAt,
                'blocked_since' => $since,
                'deadline' => $since + self::RETENTION,
                'retention_deadline' => $since + self::RETENTION,
                'age_seconds' => max(0, $now - $since),
                // Applied-ever denominator (r10): held/
                // unchanged/invalid rows never applied.
                'total_rows' => $restored + $conflictCount,
                'progress' => ['total' => $restored + $conflictCount,
                    'restored' => $restored,
                    'conflicts' => $conflictCount, 'remaining' => 0],
                'restored_count' => $restored,
                'restored_total' => $restored,
                'conflict_count' => $conflictCount,
                'conflicts' => array_map(
                    static fn (array $item): array => [
                        'id' => (int) $item['id'],
                        'title' => '',
                        'sku' => (string) ($item['sku'] ?? ''),
                        'expected_regular' => $item['expected_regular'] ?? null,
                        'expected_sale' => $item['expected_sale'] ?? null,
                        'new_regular' => $item['new_regular'] ?? null,
                        'new_sale' => $item['new_sale'] ?? null,
                        // Applied stock target (r10 merchant):
                        // conflict judging includes stock, so
                        // the queue must name the value to
                        // restore, beside applied prices/sku.
                        'new_stock_status' => (string) ($item['new_stock_status'] ?? ''),
                        'expected_stock_status' => (string) ($item['expected_stock_status'] ?? ''),
                    ], $shown),
                'conflict_ids' => array_map(
                    static fn (array $item): int => (int) $item['id'],
                    $shown),
                'conflicts_truncated' => $conflictCount > count($shown),
            ];
        }
        if ([] !== $nameIds) {
            try {
                // Title-only bounded lookup (r12 seo-perf):
                // no rowsByIds baselines/history scan. The
                // title+sku keys stay core-supplied on every
                // conflict (empty when deleted/no SKU), so
                // the theme never re-looks-up queue rows.
                $titles = WooPriceRepository::titlesByIds(
                    array_values($nameIds));
                foreach ($rows as $i => $row) {
                    foreach ($row['conflicts'] as $j => $conflict) {
                        $rows[$i]['conflicts'][$j]['title'] =
                            $titles[$conflict['id']] ?? '';
                    }
                }
            } catch (\Throwable) {
                // Names are guidance; ids/sku still render.
            }
        }
        return ['rows' => $rows, 'total' => $meta['total'],
            'shown' => count($rows), 'limit' => $meta['limit'],
            'truncated' => $meta['truncated']];
    }

    /**
     * Audited abandon/accept of a rollback_blocked batch
     * (fix round 9): the terminal exit for permanently
     * diverged rows (deleted product, price deliberately
     * kept) that retry can never seal. Actor-bound exactly
     * like rollback (batch actor or admin), reason required
     * and audited, conflict rows seal rollback_abandoned,
     * restored rows stay rolled_back, batch leaves the
     * blocked queue. The claim CAS makes abandon race
     * retry/recovery exactly-one; audit failure restores
     * the blocked state untouched (fail-closed, retryable).
     *
     * @return array{ok:bool,error:?string,batch_id:string,
     *               status:?string,restored_count:int,
     *               conflict_count:int,conflict_ids:int[]}
     */
    public function abandonBlocked(
        string $batchId, int $actorId, bool $isAdmin,
        string $reason = ''
    ): array {
        $fail = static fn (string $e): array => [
            'ok' => false, 'error' => $e, 'batch_id' => $batchId,
            'status' => null, 'restored_count' => 0,
            'conflict_count' => 0, 'conflict_ids' => []];
        $reason = trim($reason);
        if ('' === $reason) {
            return $fail('abandon_reason_required');
        }
        $batch = $this->store->get($batchId);
        if (null === $batch) {
            return $fail('batch_not_found');
        }
        if ('rollback_blocked' !== (string) ($batch['status'] ?? '')) {
            return $fail('batch_not_blocked');
        }
        if (!$isAdmin && (int) ($batch['actor_id'] ?? 0) !== $actorId) {
            return $fail('actor_mismatch');
        }
        if (!$this->store->claim(
                $batchId, 'rollback_blocked', 'rolling_back')) {
            return $fail('claim_lost');
        }
        $items = (array) ($batch['items'] ?? []);
        $conflictIds = [];
        $restored = 0;
        foreach ($items as $i => $item) {
            $status = (string) ($item['status'] ?? '');
            if ('rolled_back' === $status) {
                $restored++;
            } elseif ('applied' === $status
                || 'rollback_conflict' === $status) {
                $conflictIds[] = (int) $item['id'];
                $items[$i]['status'] = 'rollback_abandoned';
                $items[$i]['reasons'] = array_values(array_unique(
                    array_merge((array) ($item['reasons'] ?? []),
                        ['rollback_abandoned'])));
                unset($items[$i]['rollback_conflict']);
            }
        }
        $restoreBlocked = function () use ($batch): void {
            $batch['status'] = 'rollback_blocked';
            $batch['claimed_at'] = null;
            try {
                $this->store->save($batch);
            } catch (\Throwable) {
                // Lease-expired rolling_back is recoverable.
            }
        };
        // Seal BEFORE audit (r10 architect): audit-first left
        // a success event claiming abandonment when the seal
        // save failed, and the retry wrote a second identical
        // event. Now a save failure audits nothing and the
        // retry writes exactly one event; an audit failure
        // after the seal restores the blocked state (the
        // failed audit wrote no row), so its retry also
        // writes exactly one. If that restore save also
        // fails the batch stays sealed — terminal, reported
        // audit_failed, never a duplicate on retry.
        $blockedAt = $batch['blocked_at'] ?? null;
        $batch['items'] = $items;
        $batch['status'] = 'rollback_abandoned';
        $batch['claimed_at'] = null;
        try {
            $this->store->save($batch);
        } catch (\Throwable) {
            $restoreBlocked();
            return $fail('abandon_save_failed');
        }
        if (!$this->audit('price_batch_rollback_abandoned', $actorId, [
                'batch_id' => $batchId,
                'restored' => $restored,
                'conflicts' => count($conflictIds),
                'conflict_ids' => array_slice($conflictIds, 0, 100),
                'conflict_ids_truncated' => count($conflictIds) > 100,
                'reason_text' => mb_substr($reason, 0, 500),
                'blocked_at' => $blockedAt,
            ], $batchId)) {
            $restoreBlocked();
            return $fail('audit_failed');
        }
        return ['ok' => true, 'error' => null,
            'batch_id' => $batchId, 'status' => 'rollback_abandoned',
            'restored_count' => $restored,
            'conflict_count' => count($conflictIds),
            'conflict_ids' => array_slice($conflictIds, 0, 100)];
    }

    /**
     * Held rows awaiting an admin decision ("قیمت در انتظار
     * تصمیم" view model): age, working-day deadline, overdue.
     * Fix round 2 (architect B2): fed by the store's persistent
     * held queue, not a newest-50 scan — older held rows no
     * longer fall out, and the queue survives tab close / next
     * working day because it is data, not a result transient.
     *
     * @return array<int,array<string,mixed>>
     */
    /**
     * Held rows only. Callers that render a decision surface
     * must use heldQueueView() instead: heldRows() discards
     * the truncation/dedupe meta and row 501+ would fall out
     * silently (fix round 4, architect D2 — the panel now
     * consumes the view).
     *
     * @return array<int,array<string,mixed>>
     */
    public function heldRows(): array
    {
        return $this->heldQueueView()['rows'];
    }

    /**
     * Held queue view with the cap explicit (fix round 3) and
     * cross-batch dedupe (fix round 4): one product held by
     * two batches is ONE decision — the newest held row is
     * shown, older duplicates are counted in
     * duplicates_suppressed and named on the row
     * (duplicate_batch_ids), and rejectHeldRow settles them
     * together. total is the deduped decision count when the
     * queue is not truncated; raw_total always carries the
     * store's raw held-row count.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,raw_total:int,
     *               shown:int,limit:int,truncated:bool,duplicates_suppressed:int}
     */
    public function heldQueueView(int $limit = 500): array
    {
        $meta = $this->store->heldQueueMeta($limit);
        $now = ($this->clock)();
        $byProduct = [];
        $order = [];
        $suppressed = 0;
        foreach ($meta['rows'] as $item) {
            $productId = (int) ($item['id'] ?? 0);
            if (isset($byProduct[$productId])) {
                // Older duplicate of a product already queued:
                // the later row (rows are oldest-first) is the
                // current proposal and replaces it in place.
                $suppressed++;
                // Deadline honesty: the product has waited
                // since its OLDEST held row, even though the
                // newest proposal is the one shown.
                $item['held_since'] = min(
                    (int) ($item['held_since'] ?? 0),
                    (int) ($byProduct[$productId]['held_since'] ?? 0));
                $item['duplicate_batch_ids'] = array_merge(
                    (array) ($byProduct[$productId]['duplicate_batch_ids'] ?? []),
                    [(string) ($byProduct[$productId]['batch_id'] ?? '')]);
            } else {
                $order[] = $productId;
                $item['duplicate_batch_ids'] = [];
            }
            $byProduct[$productId] = $item;
        }
        $out = [];
        foreach ($order as $productId) {
            $item = $byProduct[$productId];
            $since = (int) ($item['held_since'] ?? 0);
            $deadline = HeldPriceEscalation::deadline($since);
            $item['age_seconds'] = $now - $since;
            $item['deadline'] = $deadline;
            $item['overdue'] = $now > $deadline;
            $out[] = $item;
        }
        return ['rows' => $out,
            'total' => $meta['truncated'] ? $meta['total'] : count($out),
            'raw_total' => $meta['total'],
            'shown' => count($out), 'limit' => $meta['limit'],
            'truncated' => $meta['truncated'],
            'duplicates_suppressed' => $suppressed];
    }

    /**
     * Recover batches stuck in applying/rolling_back past their
     * claim lease (process death, audit-seal failure). Applying
     * batches resume idempotently; held-child batches keep their
     * admin-approved held override. Returns per-batch outcomes.
     *
     * @param callable(int):?array $currentRow
     * @param callable(array):bool $writer
     * @return array<int,array<string,mixed>>
     */
    public function recoverStuck(callable $currentRow, callable $writer, ?callable $rowsByIds = null): array
    {
        // Bounded recovery (r6 writes, r7 examined): budget
        // is rows EXAMINED across all stuck batches, not
        // writes — conflict-heavy batches examined unbounded
        // rows at 0 writes. IDs are fetched bounded (+1 to
        // know more remain), one full batch loaded at a
        // time, at most MAX_RECOVERY_BATCHES attempted; the
        // last outcome flags recovery_remaining so an exact
        // budget exhaust still re-arms cron (PricingHooks).
        $budget = BulkPriceEditor::APPLY_CHUNK_ROWS;
        $outcomes = [];
        $ids = $this->store->stuckBatchIds(
            ($this->clock)() - self::CLAIM_LEASE,
            self::MAX_RECOVERY_BATCHES + 1);
        $moreRemain = count($ids) > self::MAX_RECOVERY_BATCHES;
        $ids = array_slice($ids, 0, self::MAX_RECOVERY_BATCHES);
        foreach ($ids as $index => $batchId) {
            if ($budget <= 0) {
                $moreRemain = true;
                break;
            }
            $batch = $this->store->get($batchId);
            if (null === $batch) {
                continue;
            }
            if ('applying' === (string) $batch['status']) {
                $claimedAt = $this->reclaimAt($batch, 'applying');
                if (null === $claimedAt) {
                    $result = ['ok' => false, 'error' => 'claim_lost',
                        'complete' => false, 'writes' => 0, 'examined' => 0];
                } else {
                    $batch['claimed_at'] = $claimedAt;
                    $applyHeld = 'held_child' === (string) ($batch['source'] ?? '')
                        || '' !== (string) ($batch['parent_batch_id'] ?? '');
                    $result = $this->executeApply($batch, (int) $batch['actor_id'],
                        $currentRow, $writer, $applyHeld, true, $budget, $rowsByIds);
                }
            } else {
                $result = $this->rollback($batchId, $currentRow, $writer,
                    (int) $batch['actor_id'], true, $budget, $rowsByIds);
            }
            if (!$this->audit('price_batch_recovered', (int) $batch['actor_id'], [
                'batch_id' => $batchId,
                'from_status' => (string) $batch['status'],
                'ok' => !empty($result['ok']),
                'error' => $result['error'] ?? null,
            ], $batchId)) {
                $result['audit_failed'] = true;
            }
            $budget -= (int) ($result['examined'] ?? $result['writes'] ?? 0);
            if ($budget <= 0 && $index < count($ids) - 1) {
                $moreRemain = true;
            }
            $outcomes[] = ['batch_id' => $batchId] + $result;
        }
        if ($moreRemain && [] !== $outcomes) {
            $outcomes[count($outcomes) - 1]['recovery_remaining'] = true;
        }
        return $outcomes;
    }

    /**
     * Retention maintenance (seo-perf #6): expired previews plus
     * applied/rolled-back/rollback-blocked batches past RETENTION. Batches with
     * undecided held rows are exempt in the store prune.
     *
     * @return array{previews_pruned_before:int,batches_deleted:int}
     */
    public function pruneRetention(): array
    {
        $now = ($this->clock)();
        $this->store->pruneExpiredPreviews($now - self::TOKEN_TTL);
        $deleted = $this->store->pruneBatches(
            ['applied', 'rolled_back', 'rollback_blocked',
             'rollback_abandoned'], $now - self::RETENTION);
        return ['previews_pruned_before' => $now - self::TOKEN_TTL,
            'batches_deleted' => $deleted];
    }
}
