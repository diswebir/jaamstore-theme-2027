<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Backfill state seam (§3.7): {cursor_id,total,done,
 * index_version,started_at,lock_token,lock_expires,finished,
 * restart_requested,schedule_error,schedule_failed_at,
 * last_revive_at,last_chunk_errors} lives in core DB/option —
 * never in scheduler args (args only differentiate AS dedupe).
 * Atomic transitions live in BackfillStateAtomic.
 */
interface BackfillState
{
    /** @return array<string,mixed> */
    public function read(): array;

    /** @param array<string,mixed> $state */
    public function write(array $state): void;
}
