<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Chunked, resumable, idempotent backfill (JS-P3-T09, §3.7):
 * at most 100 products per run (filter jaam_catalog_backfill_chunk
 * clamped 25..500) and a 20s time budget; cursor by ascending
 * product_id in core state, so a crash/timeout resumes exactly
 * where it stopped. A token+expiry lock prevents two concurrent
 * backfills; an expired lock frees itself. Re-running over an
 * indexed product is free through the dedupe hash.
 */
final class BackfillRunner
{
    public const LOCK_TTL = 120;
    public const TIME_BUDGET = 20;

    /** @var callable():int */
    private $clock;
    /** @var callable():string */
    private $tokenFactory;
    /** @var null|callable():void */
    private $scheduleNext;

    /**
     * @param null|callable():int $clock unix time
     * @param null|callable():void $scheduleNext queue the next chunk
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
     * core activation, index_version upgrade, empty-table trigger
     * and mapping/alias change (§3.7/§3.8).
     *
     * @return array<string,mixed> status
     */
    public function start(): array
    {
        $state = $this->state->read();
        if ($this->isLocked($state)) {
            return $this->status($state) + ['started' => false];
        }
        $state = [
            'cursor_id' => 0,
            'total' => $this->source->publishedCount(),
            'done' => 0,
            'index_version' => IndexSchema::INDEX_VERSION,
            'started_at' => ($this->clock)(),
            'lock_token' => '',
            'lock_expires' => 0,
            'finished' => false,
        ];
        $this->state->write($state);
        $this->schedule();
        return $this->status($state) + ['started' => true];
    }

    /**
     * Run one chunk. Safe to call repeatedly / after a crash.
     *
     * @param array<string,mixed> $config panel tab-5 config
     * @return array<string,mixed> status + chunk counters
     */
    public function runChunk(array $config = []): array
    {
        $state = $this->state->read();
        if ([] === $state || !empty($state['finished'])) {
            return $this->status($state) + ['ran' => 0, 'locked' => false];
        }
        if ($this->isLocked($state)) {
            return $this->status($state) + ['ran' => 0, 'locked' => true];
        }
        $token = ($this->tokenFactory)();
        $state['lock_token'] = $token;
        $state['lock_expires'] = ($this->clock)() + self::LOCK_TTL;
        $this->state->write($state);

        $deadline = ($this->clock)() + self::TIME_BUDGET;
        $cursor = (int) ($state['cursor_id'] ?? 0);
        $ran = 0;
        $ids = $this->source->publishedIdsAfter($cursor, $this->chunk);
        foreach ($ids as $id) {
            $this->writer->indexProduct((int) $id, $config);
            $cursor = (int) $id;
            $ran++;
            if (($this->clock)() >= $deadline) {
                break; // resume next chunk from this cursor
            }
        }
        // A short page means the catalog is exhausted; a full
        // chunk schedules the next run, which may finish empty.
        $finished = count($ids) < $this->chunk && $ran === count($ids);
        $state['cursor_id'] = $cursor;
        $state['done'] = (int) ($state['done'] ?? 0) + $ran;
        $state['total'] = max((int) ($state['total'] ?? 0), (int) $state['done']);
        $state['finished'] = $finished;
        $state['lock_token'] = '';
        $state['lock_expires'] = 0;
        $this->state->write($state);
        if (!$finished) {
            $this->schedule();
        }
        return $this->status($state) + ['ran' => $ran, 'locked' => false];
    }

    /** Progress for the tools tab: «ایندکس کاتالوگ: X از Y محصول». */
    public function status(?array $state = null): array
    {
        $state = $state ?? $this->state->read();
        return [
            'cursor_id' => (int) ($state['cursor_id'] ?? 0),
            'total' => (int) ($state['total'] ?? 0),
            'done' => (int) ($state['done'] ?? 0),
            'index_version' => (int) ($state['index_version'] ?? 0),
            'started_at' => (int) ($state['started_at'] ?? 0),
            'finished' => (bool) ($state['finished'] ?? false),
            'running' => $this->isLocked($state),
        ];
    }

    /** @param array<string,mixed> $state */
    private function isLocked(array $state): bool
    {
        return '' !== (string) ($state['lock_token'] ?? '')
            && (int) ($state['lock_expires'] ?? 0) > ($this->clock)();
    }

    private function schedule(): void
    {
        if (null !== $this->scheduleNext) {
            ($this->scheduleNext)();
        }
    }
}
