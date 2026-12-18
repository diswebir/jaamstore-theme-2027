<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/IndexChange.php';
require_once __DIR__ . '/CatalogFilters.php';
require_once __DIR__ . '/CatalogQuery.php';

/**
 * Catalog result/facet cache with scoped-generation invalidation
 * (phase 3 step 2 §3.4, JS-P3-T27; fix round 1).
 *
 * Key = sha256(canonical params + effective-domain generations).
 * Canonical params never carry the raw `q` (only normalized
 * tokens, so «ایفون ۱۷» = `iphone17` = `IPHONE 17`), never `view`,
 * and a facet key never carries page/per_page/orderby or its own
 * group's selection (exclude-own counts depend on none of them).
 * Effective domains are exact (§3.4): each selected brand
 * contributes brand:{key}, a category filter contributes
 * category:{term_id}, both together contribute both, and a filter
 * with neither contributes only `all`. Result keys carry
 * count+price generations (+search when q is active); facet keys
 * carry count, plus price when a price range is active and search
 * when q is active — so a price-only change never burns a count
 * facet without a price range, and a title change refreshes
 * q-facets. Payload is page ids + facets + chips data only, never
 * card DTOs, never user state. TTL cap 600s; generation bump is
 * the real invalidation.
 *
 * Invalidation contract (fix round 1, consumer side): builder A's
 * writer must call onIndexChange($oldRow, $newRow, $changedFields)
 * after a REAL write/delete — $oldRow is the index row BEFORE the
 * write (null on create), $newRow after it (null on delete /
 * hidden / unpublish), $changedFields the row/logical field names
 * that actually changed ([] = dedupe, bumps nothing). Only the
 * changed families of the union of old+new scopes (all, old/new
 * brand, old/new categories incl. ancestors) are bumped.
 * clearAll() bumps every scope (clear_cache / registry change).
 *
 * Cold-key stampede (§3.4): one holder computes (atomic add lock,
 * 5s, random token, compare-then-delete release); waiters poll
 * with backoff+jitter up to 70ms (search) / 100ms (catalog,
 * fix round 3) with a FRESH read
 * (CacheFreshStore) so another process's write is seen on both
 * object-cache and transient paths, take a same-generation stale
 * copy when present, else degrade through a bounded semaphore
 * (max 4 concurrent, max 20/minute per key; the rate budget is
 * consumed only after a slot is held) or throw CacheDegraded.
 * Nested remember() calls (result -> facet groups) share ONE wait
 * deadline per top-level request tree: the budget never multiplies.
 */
final class CacheCatalog
{
    public const TTL = 600;
    private const LOCK_TTL = 5;
    private const MAX_ENTRY_BYTES = 65536;
    private const DEGRADE_CONCURRENT = 4;
    private const DEGRADE_PER_MINUTE = 20;
    /**
     * Governing p95 budgets (plan README §7): search 250ms,
     * catalog 350ms. The degrade compute cap is this budget
     * minus the wait already spent (fix round 2, audit seo 2):
     * a waiter that burned its 70/100ms poll may only compute
     * inside the remainder, cooperatively checked between
     * sub-queries (QueryCollection) and enforced on return.
     */
    private const P95_BUDGET_MS = ['search' => 250, 'catalog' => 350];
    /** Fix round 3 stampede: degrade deadline reserves this
     * much p95 budget for return/throw + one sub-query step,
     * so the degraded RESPONSE lands inside budget. */
    private const DEGRADE_RESERVE_MS = 80;
    /** Slot attempts per degrade; deadline-gated (round 3). */
    private const DEGRADE_SLOT_ATTEMPTS = 2;

    /** @var array<string, true> in-request bump coalescing set */
    private array $bumped = [];
    /** Shared wait deadline (float seconds) for nested remember(). */
    private ?float $waitDeadline = null;
    /** Active degrade compute deadline (float seconds), if any. */
    private ?float $degradeDeadline = null;
    private int $depth = 0;
    /** @var null|callable(): float injectable clock (tests) */
    private mixed $clock;
    /** @var null|callable(int): void injectable sleeper, microseconds */
    private mixed $sleeper;

    public function __construct(
        private CacheStore $store,
        private CacheGenerations $generations,
        ?callable $clock = null,
        ?callable $sleeper = null,
    ) {
        $this->clock = $clock;
        $this->sleeper = $sleeper;
    }

    /**
     * Effective domains for a filter set (§3.4 exact rule).
     *
     * @param array<string, mixed> $filters
     * @return list<string>
     */
    public static function domains(array $filters): array
    {
        $domains = [];
        foreach ($filters['brand'] as $brand) {
            $domains[] = 'brand:' . $brand;
        }
        if (null !== $filters['category_id']) {
            $domains[] = 'category:' . $filters['category_id'];
        }
        return [] === $domains ? ['all'] : $domains;
    }

    /**
     * Cache key for a result payload.
     *
     * @param array<string, mixed> $query normalized QueryParams output
     */
    public function resultKey(array $query): string
    {
        $families = ['count', 'price'];
        if ([] !== $query['tokens']) {
            $families[] = 'search';
        }
        return $this->key('result', $query, $query['filters'], $families);
    }

    /**
     * Cache key for one facet group (exclude-own domains/families,
     * independent of page/per_page/orderby/raw q/own selection).
     *
     * @param array<string, mixed> $query
     */
    public function facetKey(array $query, string $facetKey): string
    {
        $filters = CatalogFilters::fromArray($query['filters'])
            ->withoutGroup($facetKey)->toArray();
        $families = ['count'];
        if (null !== $query['filters']['min_price']
            || null !== $query['filters']['max_price']) {
            $families[] = 'price';
        }
        if ([] !== $query['tokens']) {
            $families[] = 'search';
        }
        $facetQuery = $query;
        $facetQuery['filters'] = $filters;
        return $this->key('facet:' . $facetKey, $facetQuery, $filters, $families, true);
    }

    /** Typed result key (CatalogQuery boundary, fix round 2). */
    public function resultKeyTyped(CatalogQuery $query): string
    {
        return $this->resultKey($query->toArray());
    }

    /** Typed facet key (CatalogQuery boundary, fix round 2). */
    public function facetKeyTyped(CatalogQuery $query, string $facetKey): string
    {
        return $this->facetKey($query->toArray(), $facetKey);
    }

    /**
     * Read-through with single-flight + bounded degrade.
     *
     * @template T
     * @param callable(): T $compute
     * @return T
     * @throws CacheDegraded
     */
    public function remember(string $key, string $context, callable $compute): mixed
    {
        $enteredAt = $this->now();
        $this->depth++;
        try {
            $fresh = $this->read($key, false, false);
            if (null !== $fresh) {
                return $fresh;
            }
            $token = bin2hex(random_bytes(16));
            $lockKey = 'jaam_lock_' . hash('sha256', $key);
            if ($this->tryAdd($lockKey, $token)) {
                try {
                    // Double-check under the lock (fresh): another
                    // holder may have just filled this key.
                    $fresh = $this->read($key, false, true);
                    if (null !== $fresh) {
                        return $fresh;
                    }
                    $value = $compute();
                    $this->write($key, $value);
                    return $value;
                } finally {
                    $this->release($lockKey, $token);
                }
            }
            // Waiter: bounded poll with fresh reads, stale
            // same-generation copy wins. The deadline is shared
            // across nested remember() calls in this request tree.
            // Fix round 3: wait cap 150/100 -> 100/70ms so the
            // crash degrade wave starts (and ends) earlier
            // inside the same p95 budget.
            $budgetMs = 'search' === $context ? 70 : 100;
            $now = $this->now();
            if (null === $this->waitDeadline) {
                $this->waitDeadline = $now + $budgetMs / 1000;
            }
            $deadline = min($this->waitDeadline, $now + $budgetMs / 1000);
            // Fix round 3: backoff 12ms x1.7 cap 45ms + jitter
            // instead of a fixed grid — 100 waiters on one grid
            // are a synchronized transient query wave (round-2
            // crash p95 588ms). Sleep capped by remaining.
            $pollUs = 12000;
            $staleChecked = false;
            while ($this->now() < $deadline) {
                $remainingUs = (int) (($deadline - $this->now())
                    * 1000000);
                $jitterUs = (int) ($pollUs
                    * (50 + random_int(0, 100)) / 100);
                $this->sleep(max(1, min($jitterUs, $remainingUs)));
                $pollUs = min(45000, (int) ($pollUs * 1.7));
                // Last poll doubles as the stale check (round
                // 3): one less synchronized read at wave exit.
                $staleChecked = $this->now() >= $deadline;
                $fresh = $this->read($key, $staleChecked, true);
                if (null !== $fresh) {
                    return $fresh;
                }
            }
            if (!$staleChecked) {
                $stale = $this->read($key, true, true);
                if (null !== $stale) {
                    return $stale;
                }
            }
            // Degrade compute cap: §7 p95 budget from entry,
            // never past an outer degrade deadline (nested calls
            // share the top-level remainder, like the wait budget).
            $cap = $enteredAt
                + ((self::P95_BUDGET_MS[$context] ?? 350)
                    - self::DEGRADE_RESERVE_MS) / 1000;
            if (null !== $this->degradeDeadline) {
                $cap = min($cap, $this->degradeDeadline);
            }
            return $this->degrade($key, $compute, $cap);
        } finally {
            $this->depth--;
            if (0 === $this->depth) {
                $this->waitDeadline = null;
            }
        }
    }

    /**
     * Exact invalidation for one index write (fix round 1).
     * Row shape (old and new): brand_key:?string and category ids
     * under 'category_ids' (list<int>, ancestors included) or
     * 'categories' (list<int|array{id:int}>); other columns are
     * read only via $changedFields names.
     *
     * @param null|array<string, mixed> $oldRow row before (null=create)
     * @param null|array<string, mixed> $newRow row after (null=delete/hidden)
     * @param list<string> $changedFields actually-changed fields
     */
    public function onIndexChange(?array $oldRow, ?array $newRow, array $changedFields): void
    {
        if (null === $oldRow && null === $newRow) {
            return;
        }
        if (null !== $oldRow && null !== $newRow && [] === $changedFields) {
            return; // dedupe write bumps nothing (§3.4)
        }
        $families = (null === $oldRow || null === $newRow)
            ? CacheGenerations::FAMILIES
            : self::familiesForChangedFields($changedFields);
        if ([] === $families) {
            return;
        }
        $this->bumpCoalesced(self::scopesForRows($oldRow, $newRow), $families);
    }

    /**
     * Typed change signal (fix round 2): integrator wires
     * IndexWriter's onChange to this. Families come from the
     * ONE mapping (IndexChange::familiesForChangedFields,
     * §3.4) via onIndexChange — the same derivation that
     * produced $change->families, so they cannot drift.
     */
    public function onChangeSignal(IndexChange $change): void
    {
        $this->onIndexChange(
            $change->oldRow,
            $change->newRow,
            $change->changedFields
        );
    }

    /**
     * Families for a changed-field list (unknown field = all).
     *
     * @param list<string> $changedFields
     * @return list<string>
     */
    public static function familiesForChangedFields(array $changedFields): array
    {
        // Single source of truth: IndexChange::FIELD_FAMILIES.
        return IndexChange::familiesForChangedFields($changedFields);
    }

    /**
     * Scopes for old+new rows: all + old/new brand + old/new
     * categories (ancestors included by the writer's row).
     *
     * @param null|array<string, mixed> $oldRow
     * @param null|array<string, mixed> $newRow
     * @return list<string>
     */
    public static function scopesForRows(?array $oldRow, ?array $newRow): array
    {
        $scopes = ['all' => true];
        foreach ([$oldRow, $newRow] as $row) {
            if (null === $row) {
                continue;
            }
            $brand = $row['brand_key'] ?? null;
            if (is_string($brand) && '' !== $brand) {
                $scopes['brand:' . $brand] = true;
            }
            $categories = $row['category_ids'] ?? $row['categories'] ?? [];
            foreach ((array) $categories as $category) {
                $id = is_array($category)
                    ? (int) ($category['id'] ?? 0) : (int) $category;
                if ($id > 0) {
                    $scopes['category:' . $id] = true;
                }
            }
        }
        return array_keys($scopes);
    }

    /** clear_cache: bump EVERY scope x every family (fix round 1). */
    public function clearAll(): void
    {
        foreach ($this->generations->scopes() as $scope) {
            foreach (CacheGenerations::FAMILIES as $family) {
                $this->generations->bump($scope, $family);
                $this->bumped[$scope . '|' . $family] = true;
            }
        }
    }

    /**
     * Bump one family on every scope (e.g. tab-5 registry change
     * bumps count everywhere, not only `all:count`).
     */
    public function bumpFamilyAllScopes(string $family): void
    {
        foreach ($this->generations->scopes() as $scope) {
            $this->generations->bump($scope, $family);
            $this->bumped[$scope . '|' . $family] = true;
        }
    }

    /**
     * Bump generations, coalesced per request (§3.4).
     *
     * @param list<string> $scopes
     * @param list<string> $families subset of count|price|search
     */
    public function bumpCoalesced(array $scopes, array $families): void
    {
        foreach ($scopes as $scope) {
            foreach ($families as $family) {
                $id = $scope . '|' . $family;
                if (isset($this->bumped[$id])) {
                    continue;
                }
                $this->bumped[$id] = true;
                $this->generations->bump($scope, $family);
            }
        }
    }

    /**
     * Cooperative degrade-cap check for compute callables:
     * QueryCollection calls this between sub-queries so a slow
     * degrade aborts into the degrade contract instead of
     * running unbounded past the §7 p95 remainder. No-op
     * outside a degrade compute (holder path is not capped: it
     * fills the cache for every waiter).
     *
     * @throws CacheDegraded
     */
    public function assertWithinDegradeDeadline(): void
    {
        if (null !== $this->degradeDeadline
            && $this->now() > $this->degradeDeadline) {
            throw new CacheDegraded(
                'degrade compute exceeded p95 budget remainder');
        }
    }

    /** Active degrade deadline (float seconds) or null. */
    public function degradeDeadline(): ?float
    {
        return $this->degradeDeadline;
    }

    /** @param callable(): mixed $compute */
    private function degrade(
        string $key,
        callable $compute,
        float $deadline
    ): mixed {
        if ($this->now() >= $deadline) {
            // Wait already ate the whole p95 budget: degrade
            // contract now, without burning a slot or rate.
            throw new CacheDegraded(
                'degrade budget exhausted by wait');
        }
        $hash = hash('sha256', $key);
        // Slot first, rate second: a request that gets no slot
        // must not burn the 20/minute degrade budget.
        $slotKey = null;
        $token = bin2hex(random_bytes(16));
        // Random slot start (fix round 2). Fix round 3: at
        // most 2 attempts (best-effort slot: under a wave
        // each of the 4 slots still draws ~50 attempts and
        // fills; losers degrade fast instead of queueing on
        // 4 sequential adds) and deadline re-checked before
        // every attempt so contention cannot push the
        // degraded response past the p95 cap.
        $slotStart = random_int(0, self::DEGRADE_CONCURRENT - 1);
        for ($n = 0; $n < self::DEGRADE_SLOT_ATTEMPTS; $n++) {
            if ($this->now() >= $deadline) {
                throw new CacheDegraded(
                    'degrade budget exhausted by slot contention');
            }
            $i = ($slotStart + $n) % self::DEGRADE_CONCURRENT;
            $candidate = 'jaam_deg_' . $hash . '_' . $i;
            if ($this->tryAdd($candidate, $token)) {
                $slotKey = $candidate;
                break;
            }
        }
        if (null === $slotKey) {
            throw new CacheDegraded('degrade concurrency exceeded');
        }
        try {
            if ($this->now() >= $deadline) {
                throw new CacheDegraded(
                    'degrade budget exhausted by slot contention');
            }
            $minute = intdiv(time(), 60);
            $rate = $this->store->incr(
                'jaam_deg_rate_' . $hash . '_' . $minute,
                60 - (time() % 60)
            );
            if (null === $rate || $rate > self::DEGRADE_PER_MINUTE) {
                throw new CacheDegraded('degrade rate exceeded');
            }
            $previous = $this->degradeDeadline;
            $this->degradeDeadline = $deadline;
            try {
                $value = $compute(); // direct, uncached (§3.4)
            } finally {
                $this->degradeDeadline = $previous;
            }
            if ($this->now() > $deadline) {
                // Finished past the cap: answer the degrade
                // contract, never a late payload presented as
                // inside budget. (Cooperative checks between
                // sub-queries abort earlier in the real path.)
                throw new CacheDegraded(
                    'degrade compute exceeded p95 budget remainder');
            }
            return $value;
        } finally {
            $this->release($slotKey, $token);
        }
    }

    /**
     * Read-first atomic add (fix round 3 stampede): a held
     * lock/slot is visible to a cheap MVCC read, so 100
     * waiters/losers skip the INSERT IGNORE write attempt
     * (duplicate-key waits) entirely; add() still decides
     * races where both sides read absent.
     */
    private function tryAdd(string $key, string $token): bool
    {
        return null === $this->store->get($key)
            && $this->store->add($key, $token, self::LOCK_TTL);
    }

    private function release(string $key, string $token): void
    {
        // Compare-then-delete with nothing between (§3.4 bounded
        // race on object cache; option path deletes conditionally).
        if ($this->store->get($key) === $token) {
            $this->store->delete($key);
        }
    }

    private function read(string $key, bool $allowStale, bool $fresh): mixed
    {
        $entry = $fresh && $this->store instanceof CacheFreshStore
            ? $this->store->getFresh($key)
            : $this->store->get($key);
        if (!is_array($entry) || !isset($entry['expires'])) {
            return null;
        }
        if ($entry['expires'] > time()) {
            return $entry['data'];
        }
        // Same key = same generation; only TTL expired (§3.4).
        return $allowStale ? $entry['data'] : null;
    }

    private function write(string $key, mixed $value): void
    {
        $entry = ['data' => $value, 'expires' => time() + self::TTL];
        $bytes = strlen(serialize($entry));
        if ($bytes > self::MAX_ENTRY_BYTES) {
            // Oversize entry is not cached (§3.4 cap) — logged so
            // a permanently-uncacheable payload is visible, never
            // silent. No payload/user data in the log line.
            error_log('jaamstore catalog cache entry oversize: '
                . $bytes . ' bytes, not cached');
            return;
        }
        // Physical TTL keeps a stale copy for waiters past logical TTL.
        $this->store->set($key, $entry, self::TTL * 2);
    }

    private function now(): float
    {
        return null !== $this->clock
            ? (float) ($this->clock)() : microtime(true);
    }

    private function sleep(int $microseconds): void
    {
        if (null !== $this->sleeper) {
            ($this->sleeper)($microseconds);
            return;
        }
        usleep($microseconds);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $domainFilters filters domains derive from
     * @param list<string> $families
     */
    private function key(
        string $kind,
        array $query,
        array $domainFilters,
        array $families,
        bool $isFacet = false
    ): string {
        $domains = self::domains($domainFilters);
        $generations = $this->generations->current($domains, $families);
        ksort($generations);
        $params = self::canonicalParams($query, $isFacet);
        return 'jaam_cat_' . hash('sha256', (string) json_encode([
            $kind, $params, $generations,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Canonical key params (fix round 1): raw q/view never enter
     * (tokens are the normalized form); facet keys also drop
     * page/per_page/orderby/ids. Filter lists are sorted and
     * associative arrays key-sorted recursively.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private static function canonicalParams(array $query, bool $isFacet): array
    {
        $params = $query;
        unset($params['view'], $params['q']);
        if ($isFacet) {
            unset($params['page'], $params['per_page'],
                $params['orderby'], $params['ids'], $params['limit']);
        }
        return self::canonicalize($params);
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        foreach ($value as $k => $v) {
            $value[$k] = self::canonicalize($v);
        }
        if ($isList) {
            // Scalar filter lists sort; token order is meaningful
            // for phrase scoring, so lists of tokens keep order —
            // they arrive under the 'tokens' key only, handled by
            // the caller shape: filter lists are the only other
            // scalar lists and QueryParams already sorts them.
            return $value;
        }
        ksort($value);
        return $value;
    }
}
