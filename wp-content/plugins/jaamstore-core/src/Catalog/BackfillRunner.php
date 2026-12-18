<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Chunked, resumable, idempotent backfill (JS-P3-T09, §3.7):
 * at most 100 products per run (filter jaam_catalog_backfill_chunk
 * clamped 25..500) and a 20s time budget; cursor by ascending
 * product_id in core state, so a crash/timeout resumes exactly
 * where it stopped. Re-running over an indexed product is free
 * through the dedupe hash.
 *
 * Phase-3 fix round 1 (builder A; audit wp-woo 1,2,6):
 * - Continuation chunks schedule with distinct args [cursor]
 *   so Action Scheduler dedupe (pending+running) never eats
 *   the successor of the running chunk.
 * - Lock acquisition, cursor reset and chunk completion are
 *   atomic state mutations (CAS via BackfillStateAtomic); a
 *   stolen/expired lock aborts the chunk write instead of
 *   clobbering the new owner's cursor.
 * - A restart requested while a chunk holds the lock (mapping
 *   change mid-run) is recorded as restart_requested and the
 *   finishing chunk atomically resets to a fresh full pass.
 * - Schedule failure is recorded in state (schedule_error) and
 *   reported in the return value; revive() reschedules an
 *   unfinished backfill that has no pending action (lost AS
 *   action, failed schedule, orphaned state) — IndexService
 *   calls it on init.
 */
final class BackfillRunner
{
    public const LOCK_TTL = 120;
    public const TIME_BUDGET = 20;
    private const REVIVE_THROTTLE = 60;

    /** @var callable():int */
    private $clock;
    /** @var callable():string */
    private $tokenFactory;
    /** @var null|callable(list<int>):bool */
    private $scheduleNext;

    /**
     * @param null|callable():int $clock unix time
     * @param null|callable(list<int>):bool $scheduleNext queue a
     *        chunk with args [] (fresh) or [cursor] (continuation);
     *        false = scheduling failed (recorded + revivable).
     *        Legacy void callables count as success.
     */
    public function __construct(
        private IndexSource $source,
        private IndexWriter $writer,
        private BackfillState $state,
        ?callable $clock = null,
        ?callable $scheduleNext = null,
        private int $chunk = 100,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
        $this->scheduleNext = $scheduleNext;
        $this->tokenFactory = static fn (): string => bin2hex(random_bytes(16));
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_catalog_backfill_chunk', $this->chunk);
            if (is_numeric($filtered)) {
                $this->chunk = (int) $filtered;
            }
        }
        $this->chunk = max(25, min(500, $this->chunk));
    }

    /**
     * Start (or restart) a full backfill from cursor 0. Used on
     * core activation, index_version upgrade, empty-table
     * trigger and mapping/alias/attribute change (§3.7/§3.8).
     * While a chunk holds the lock the restart is recorded and
     * applied atomically when that chunk finishes.
     *
     * @return array<string,mixed> status + started + scheduled
     */
    public function start(): array
    {
        $now = ($this->clock)();
        $total = $this->source->publishedCount();
        $started = $this->mutate(
            function (array $state) use ($now, $total): array {
                if ($this->isLocked($state)) {
                    if (empty($state['restart_requested'])) {
                        $state['restart_requested'] = true;
                        return [$state, false];
                    }
                    return [$state, false];
                }
                return [$this->freshState($now, $total), true];
            });
        if (!$started) {
            return $this->status() + ['started' => false,
                'scheduled' => false, 'restart_requested' => true];
        }
        $scheduled = $this->scheduleFresh();
        if (!$scheduled) {
            $this->recordScheduleError('backfill_start_schedule_failed');
        }
        return $this->status() + ['started' => true,
            'scheduled' => $scheduled];
    }

    /**
     * Run one chunk. Safe to call repeatedly / after a crash.
     *
     * @param array<string,mixed> $config panel tab-5 config
     * @return array<string,mixed> status + ran/locked/scheduled
     */
    public function runChunk(array $config = []): array
    {
        $now = ($this->clock)();
        $token = ($this->tokenFactory)();
        $acquired = $this->mutate(
            function (array $state) use ($now, $token): array {
                if ([] === $state || !empty($state['finished'])) {
                    return [$state, 'finished'];
                }
                if ($this->isLocked($state)) {
                    return [$state, 'locked'];
                }
                $state['lock_token'] = $token;
                $state['lock_expires'] = $now + self::LOCK_TTL;
                return [$state, 'acquired'];
            });
        if ('acquired' !== $acquired) {
            return $this->status() + ['ran' => 0,
                'locked' => 'locked' === $acquired, 'scheduled' => true];
        }

        $snapshot = $this->state->read();
        $deadline = ($this->clock)() + self::TIME_BUDGET;
        $cursor = (int) ($snapshot['cursor_id'] ?? 0);
        $doneBefore = (int) ($snapshot['done'] ?? 0);
        $ran = 0;
        $errors = 0;
        $ids = $this->source->publishedIdsAfter($cursor, $this->chunk);
        foreach ($ids as $id) {
            if ('error' === $this->writer->indexProduct((int) $id, $config)) {
                $errors++; // retry queue owns the product now
            }
            $cursor = (int) $id;
            $ran++;
            if (($this->clock)() >= $deadline) {
                break; // resume next chunk from this cursor
            }
        }
        // A short page means the catalog is exhausted; a full
        // chunk schedules the next run, which may finish empty.
        $finished = count($ids) < $this->chunk && $ran === count($ids);
        $total = $this->source->publishedCount();
        $outcome = $this->mutate(
            function (array $state) use ($token, $cursor, $doneBefore,
                $ran, $errors, $finished, $total): array {
                if (($state['lock_token'] ?? '') !== $token) {
                    return [$state, 'stolen'];
                }
                if ($finished && !empty($state['restart_requested'])) {
                    // Mapping changed mid-run: atomically begin
                    // the fresh full pass instead of finishing
                    // with the stale mapping.
                    return [$this->freshState(($this->clock)(), $total),
                        'restarted'];
                }
                $state['cursor_id'] = $cursor;
                $state['done'] = $doneBefore + $ran;
                // Total is refreshed from the live published
                // count every chunk (fix round 2, audit wp-woo
                // 5): catalog growth/shrinkage mid-pass must
                // not leave the panel percentage stale.
                $state['total'] = max($total, (int) $state['done']);
                $state['finished'] = $finished;
                $state['lock_token'] = '';
                $state['lock_expires'] = 0;
                $state['last_chunk_errors'] = $errors;
                if ($finished) {
                    $state['schedule_error'] = '';
                }
                return [$state, $finished ? 'finished' : 'continue'];
            });
        if ('stolen' === $outcome) {
            return $this->status() + ['ran' => $ran, 'locked' => true,
                'scheduled' => false, 'stolen' => true];
        }
        if ('continue' === $outcome) {
            $scheduled = $this->schedule([$cursor]);
            if (!$scheduled) {
                $this->recordScheduleError(
                    'backfill_continuation_schedule_failed');
            }
            return $this->status() + ['ran' => $ran, 'locked' => false,
                'scheduled' => $scheduled, 'errors' => $errors];
        }
        if ('restarted' === $outcome) {
            $scheduled = $this->scheduleFresh();
            if (!$scheduled) {
                $this->recordScheduleError('backfill_restart_schedule_failed');
            }
            return $this->status() + ['ran' => $ran, 'locked' => false,
                'scheduled' => $scheduled, 'restarted' => true,
                'errors' => $errors];
        }
        return $this->status() + ['ran' => $ran, 'locked' => false,
            'scheduled' => true, 'errors' => $errors];
    }

    /**
     * Revive a stuck backfill: unfinished, not locked, and no
     * pending scheduler action (lost/failed schedule). Called
     * on init by IndexService; throttled so a broken scheduler
     * is not hammered on every request.
     *
     * @param callable():bool $hasPending pending-action probe
     */
    public function revive(callable $hasPending): bool
    {
        $state = $this->state->read();
        if ([] === $state || !empty($state['finished'])
            || $this->isLocked($state)) {
            return false;
        }
        if ($hasPending()) {
            return false;
        }
        $now = ($this->clock)();
        if ((int) ($state['last_revive_at'] ?? 0) > $now - self::REVIVE_THROTTLE
            && '' === (string) ($state['schedule_error'] ?? '')) {
            return false;
        }
        $cursor = (int) ($state['cursor_id'] ?? 0);
        $this->mutate(static function (array $state) use ($now): array {
            $state['last_revive_at'] = $now;
            return [$state, null];
        });
        $scheduled = $this->schedule([$cursor]);
        if (!$scheduled) {
            $this->recordScheduleError('backfill_revive_schedule_failed');
            return false;
        }
        $this->mutate(static function (array $state): array {
            $state['schedule_error'] = '';
            return [$state, null];
        });
        return true;
    }

    /** Progress for the tools tab: «ایندکس کاتالوگ: X از Y محصول». */
    public function status(?array $state = null): array
    {
        $state = $state ?? $this->state->read();
        $total = (int) ($state['total'] ?? 0);
        if ([] !== $state) {
            // Fresh total for the panel (fix round 2): one
            // published-count query on this admin-facing read,
            // never below done. A finished pass over a grown
            // catalog reports the grown total, not the stale
            // start-of-pass snapshot.
            $total = max($total, (int) ($state['done'] ?? 0),
                $this->source->publishedCount());
        }
        return [
            'cursor_id' => (int) ($state['cursor_id'] ?? 0),
            'total' => $total,
            'done' => (int) ($state['done'] ?? 0),
            'index_version' => (int) ($state['index_version'] ?? 0),
            'started_at' => (int) ($state['started_at'] ?? 0),
            'finished' => (bool) ($state['finished'] ?? false),
            'running' => $this->isLocked($state),
            'restart_requested' => (bool) ($state['restart_requested'] ?? false),
            'schedule_error' => (string) ($state['schedule_error'] ?? ''),
            'last_chunk_errors' => (int) ($state['last_chunk_errors'] ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    private function freshState(int $now, int $total): array
    {
        return [
            'cursor_id' => 0,
            'total' => $total,
            'done' => 0,
            'index_version' => IndexSchema::INDEX_VERSION,
            'started_at' => $now,
            'lock_token' => '',
            'lock_expires' => 0,
            'finished' => false,
            'restart_requested' => false,
            'schedule_error' => '',
            'schedule_failed_at' => 0,
            'last_revive_at' => 0,
            'last_chunk_errors' => 0,
        ];
    }

    private function recordScheduleError(string $error): void
    {
        $now = ($this->clock)();
        $this->mutate(static function (array $state) use ($error, $now): array {
            $state['schedule_error'] = $error;
            $state['schedule_failed_at'] = $now;
            return [$state, null];
        });
    }

    /** @param array<string,mixed> $state */
    private function isLocked(array $state): bool
    {
        return '' !== (string) ($state['lock_token'] ?? '')
            && (int) ($state['lock_expires'] ?? 0) > ($this->clock)();
    }

    /**
     * Schedule a fresh pass without the first-chunk delay (fix
     * round 2, audit wp-woo 3): idle start keeps args [] (the
     * pinned contract), but when that schedule is refused
     * because the identical [] chunk is the one currently
     * RUNNING (restart applied at the end of chunk 1, or a
     * start racing a running first chunk), retry immediately
     * with distinct args [-1] instead of waiting for the next
     * init revival. The handler ignores args; cursor truth
     * stays in state. [-1] can never collide with a
     * continuation [cursor>=0] or the revive [0].
     */
    private function scheduleFresh(): bool
    {
        return $this->schedule([]) || $this->schedule([-1]);
    }

    /** @param list<int> $args */
    private function schedule(array $args): bool
    {
        if (null === $this->scheduleNext) {
            return true; // no scheduler wired (unit/manual runs)
        }
        try {
            return false !== ($this->scheduleNext)($args);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Atomic mutation when the state store supports it, else
     * read-modify-write (unit fakes; token checks still guard
     * the chunk-completion write).
     *
     * @param callable(array<string,mixed>):array{0:array<string,mixed>,1:mixed} $mutator
     */
    private function mutate(callable $mutator): mixed
    {
        if ($this->state instanceof BackfillStateAtomic) {
            return $this->state->mutate($mutator);
        }
        $state = $this->state->read();
        [$next, $result] = $mutator($state);
        if ($next !== $state) {
            $this->state->write($next);
        }
        return $result;
    }
}
