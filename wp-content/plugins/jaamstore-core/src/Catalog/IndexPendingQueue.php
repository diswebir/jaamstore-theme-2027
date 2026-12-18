<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Pending single-product index queue (phase-3 fix round 1,
 * builder A; audit architect A6 / wp-woo 8). Replaces the racy
 * read-modify-write option list that lost concurrent enqueues,
 * silently evicted the oldest entries past 500, cleared the
 * list before processing (crash = lost work) and retried
 * forever with no backoff.
 *
 * State (option jaam_catalog_pending_single, CAS-mutated via
 * IndexOptionStore; the legacy list<int> shape is migrated on
 * read):
 *   entries:  id => {attempts, next_at, claimed_by, claimed_at,
 *                    last_error, enqueued_at}
 *   overflow: {count, last_at, sample} — enqueues past CAP are
 *             recorded here and reported to the caller (which
 *             starts a full backfill), never silently dropped
 *             and never evicting the oldest entries.
 *   dead:     id => {attempts, last_error, failed_at} — retries
 *             exhausted after MAX_ATTEMPTS with backoff; kept
 *             for the health panel instead of vanishing.
 * A claimed entry stays in the store until complete()/fail();
 * a crashed worker's claim expires after CLAIM_TTL and the
 * entry becomes claimable again.
 */
final class IndexPendingQueue
{
    public const OPTION = 'jaam_catalog_pending_single';
    public const CAP = 500;
    public const MAX_ATTEMPTS = 5;
    public const CLAIM_TTL = 300;
    private const DEAD_CAP = 100;
    /** Backoff seconds after attempt 1..4 (attempt 5 = dead). */
    private const BACKOFF = [60, 300, 900, 3600];

    /** @var callable():int */
    private $clock;

    /** @param null|callable():int $clock */
    public function __construct(
        private IndexOptionStore $store = new IndexOptionStore(),
        ?callable $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Record one pending product.
     *
     * @return 'queued'|'overflow' overflow = past CAP, recorded
     *         in overflow() for health; caller must compensate
     *         (IndexService starts a full backfill).
     */
    public function enqueue(int $productId): string
    {
        if ($productId <= 0) {
            return 'queued';
        }
        $now = ($this->clock)();
        return $this->store->mutate(self::OPTION,
            static function (mixed $state) use ($productId, $now): array {
                $state = self::normalize($state);
                if (isset($state['entries'][$productId])) {
                    return [$state, 'queued']; // dedupe, keep attempts
                }
                if (count($state['entries']) >= self::CAP) {
                    $state['overflow']['count']++;
                    $state['overflow']['last_at'] = $now;
                    $state['overflow']['sample'] = array_slice(
                        [...$state['overflow']['sample'], $productId], -20);
                    return [$state, 'overflow'];
                }
                unset($state['dead'][$productId]);
                $state['entries'][$productId] = [
                    'attempts' => 0, 'next_at' => $now,
                    'claimed_by' => '', 'claimed_at' => 0,
                    'last_error' => '', 'enqueued_at' => $now,
                ];
                return [$state, 'queued'];
            });
    }

    /**
     * Atomically claim due entries for one worker. Claimed
     * entries remain stored until complete()/fail().
     *
     * @return array<int,array<string,mixed>> id => entry
     */
    public function claimDue(string $worker, int $limit = 100): array
    {
        $now = ($this->clock)();
        return $this->store->mutate(self::OPTION,
            static function (mixed $state) use ($worker, $limit, $now): array {
                $state = self::normalize($state);
                $claimed = [];
                foreach ($state['entries'] as $id => $entry) {
                    if (count($claimed) >= $limit) {
                        break;
                    }
                    $claimLive = '' !== $entry['claimed_by']
                        && $entry['claimed_at'] + self::CLAIM_TTL > $now;
                    if ($entry['next_at'] > $now || $claimLive) {
                        continue;
                    }
                    $entry['claimed_by'] = $worker;
                    $entry['claimed_at'] = $now;
                    $state['entries'][$id] = $entry;
                    $claimed[$id] = $entry;
                }
                return [$state, $claimed];
            });
    }

    /** Remove a successfully indexed entry (claim owner only). */
    public function complete(int $productId, string $worker): void
    {
        $this->store->mutate(self::OPTION,
            static function (mixed $state) use ($productId, $worker): array {
                $state = self::normalize($state);
                $entry = $state['entries'][$productId] ?? null;
                if (null !== $entry
                    && ('' === $entry['claimed_by']
                        || $entry['claimed_by'] === $worker)) {
                    unset($state['entries'][$productId]);
                }
                return [$state, null];
            });
    }

    /**
     * Record a failed attempt: backoff retry or dead letter.
     * Claim ownership is checked exactly like complete() (fix
     * round 2, audit wp-woo 2): a stale worker whose claim
     * expired and was re-claimed by another worker must not
     * bump attempts, clear the new owner's claim, or
     * dead-letter the entry — it gets 'not_owner' and the
     * entry is untouched.
     *
     * @return array{status:'retry'|'dead'|'gone'|'not_owner',attempts:int,next_at:int}
     */
    public function fail(int $productId, string $worker, string $error): array
    {
        $now = ($this->clock)();
        return $this->store->mutate(self::OPTION,
            static function (mixed $state) use ($productId, $worker, $error, $now): array {
                $state = self::normalize($state);
                $entry = $state['entries'][$productId] ?? null;
                if (null === $entry) {
                    return [$state, ['status' => 'gone',
                        'attempts' => 0, 'next_at' => 0]];
                }
                if ('' !== $entry['claimed_by']
                    && $entry['claimed_by'] !== $worker) {
                    return [$state, ['status' => 'not_owner',
                        'attempts' => $entry['attempts'],
                        'next_at' => $entry['next_at']]];
                }
                $attempts = $entry['attempts'] + 1;
                if ($attempts >= self::MAX_ATTEMPTS) {
                    unset($state['entries'][$productId]);
                    $state['dead'][$productId] = [
                        'attempts' => $attempts,
                        'last_error' => $error, 'failed_at' => $now,
                    ];
                    if (count($state['dead']) > self::DEAD_CAP) {
                        $state['dead'] = array_slice(
                            $state['dead'], -self::DEAD_CAP, null, true);
                    }
                    return [$state, ['status' => 'dead',
                        'attempts' => $attempts, 'next_at' => 0]];
                }
                $nextAt = $now + self::BACKOFF[$attempts - 1];
                $entry['attempts'] = $attempts;
                $entry['next_at'] = $nextAt;
                $entry['claimed_by'] = '';
                $entry['claimed_at'] = 0;
                $entry['last_error'] = $error;
                $state['entries'][$productId] = $entry;
                return [$state, ['status' => 'retry',
                    'attempts' => $attempts, 'next_at' => $nextAt]];
            });
    }

    /** @return array<int,array<string,mixed>> id => entry */
    public function entries(): array
    {
        return self::normalize($this->store->read(self::OPTION))['entries'];
    }

    /** @return array<int,array<string,mixed>> id => dead letter */
    public function deadLetters(): array
    {
        return self::normalize($this->store->read(self::OPTION))['dead'];
    }

    /** @return array{count:int,last_at:int,sample:list<int>} */
    public function overflow(): array
    {
        return self::normalize($this->store->read(self::OPTION))['overflow'];
    }

    public function hasPending(): bool
    {
        return [] !== $this->entries();
    }

    /** Earliest next_at among pending entries, or null when empty. */
    public function nextDueAt(): ?int
    {
        $next = null;
        foreach ($this->entries() as $entry) {
            $next = null === $next ? $entry['next_at']
                : min($next, $entry['next_at']);
        }
        return $next;
    }

    /**
     * Normalize stored state, migrating the legacy list<int>
     * shape written by the pre-fix scheduleSingle().
     *
     * @return array{entries:array<int,array<string,mixed>>,
     *   overflow:array{count:int,last_at:int,sample:list<int>},
     *   dead:array<int,array<string,mixed>>}
     */
    private static function normalize(mixed $state): array
    {
        $out = ['entries' => [],
            'overflow' => ['count' => 0, 'last_at' => 0, 'sample' => []],
            'dead' => []];
        if (!is_array($state)) {
            return $out;
        }
        if (!isset($state['entries']) && !isset($state['overflow'])
            && !isset($state['dead'])) {
            foreach ($state as $id) { // legacy list of ids
                if (is_numeric($id) && (int) $id > 0) {
                    $out['entries'][(int) $id] = [
                        'attempts' => 0, 'next_at' => 0,
                        'claimed_by' => '', 'claimed_at' => 0,
                        'last_error' => '', 'enqueued_at' => 0,
                    ];
                }
            }
            return $out;
        }
        foreach ((array) ($state['entries'] ?? []) as $id => $entry) {
            if (!is_array($entry) || (int) $id <= 0) {
                continue;
            }
            $out['entries'][(int) $id] = [
                'attempts' => (int) ($entry['attempts'] ?? 0),
                'next_at' => (int) ($entry['next_at'] ?? 0),
                'claimed_by' => (string) ($entry['claimed_by'] ?? ''),
                'claimed_at' => (int) ($entry['claimed_at'] ?? 0),
                'last_error' => (string) ($entry['last_error'] ?? ''),
                'enqueued_at' => (int) ($entry['enqueued_at'] ?? 0),
            ];
        }
        $overflow = is_array($state['overflow'] ?? null)
            ? $state['overflow'] : [];
        $out['overflow'] = [
            'count' => (int) ($overflow['count'] ?? 0),
            'last_at' => (int) ($overflow['last_at'] ?? 0),
            'sample' => array_values(array_map('intval',
                (array) ($overflow['sample'] ?? []))),
        ];
        foreach ((array) ($state['dead'] ?? []) as $id => $dead) {
            if (is_array($dead) && (int) $id > 0) {
                $out['dead'][(int) $id] = [
                    'attempts' => (int) ($dead['attempts'] ?? 0),
                    'last_error' => (string) ($dead['last_error'] ?? ''),
                    'failed_at' => (int) ($dead['failed_at'] ?? 0),
                ];
            }
        }
        return $out;
    }
}
