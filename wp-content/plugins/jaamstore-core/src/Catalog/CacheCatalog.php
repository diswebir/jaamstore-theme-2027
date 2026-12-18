<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Catalog result/facet cache with scoped-generation invalidation
 * (phase 3 step 2 §3.4, JS-P3-T27).
 *
 * Key = sha256(normalized params + context + effective-domain
 * generations). Effective domains are exact (§3.4): each selected
 * brand contributes brand:{key}, a category filter contributes
 * category:{term_id}, both together contribute both, and a filter
 * with neither contributes only `all`. A facet group's key builds
 * its domains from the OTHER groups' filters (exclude-own).
 * Result keys carry count+price generations (+search when q is
 * active); facet keys carry count, plus price when a price range
 * is active and search when q is active — so a price-only change
 * never burns a count facet without a price range, and a title
 * change refreshes q-facets. Payload is page ids + facets + chips
 * DTO data only, never card DTOs, never user state. TTL cap 600s;
 * generation bump is the real invalidation.
 *
 * Cold-key stampede (§3.4): one holder computes (atomic add lock,
 * 5s, random token, compare-then-delete release); waiters poll
 * 10ms up to 100ms (search) / 150ms (catalog), take a
 * same-generation stale copy when present, else degrade through a
 * bounded semaphore (max 4 concurrent, max 20/minute per key) or
 * throw CacheDegraded. Transient volume caps and the scheduled
 * cleanup belong to the ledger/cron wiring (integrator, §3.4);
 * this class enforces per-entry size refusal.
 */
final class CacheCatalog
{
    public const TTL = 600;
    private const LOCK_TTL = 5;
    private const MAX_ENTRY_BYTES = 65536;
    private const DEGRADE_CONCURRENT = 4;
    private const DEGRADE_PER_MINUTE = 20;

    /** @var array<string, true> in-request bump coalescing set */
    private array $bumped = [];

    public function __construct(
        private CacheStore $store,
        private CacheGenerations $generations,
    ) {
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
     * Cache key for one facet group (exclude-own domains/families).
     *
     * @param array<string, mixed> $query
     */
    public function facetKey(array $query, string $facetKey): string
    {
        $filters = QueryInMemoryIndex::withoutGroup($query['filters'], $facetKey);
        $families = ['count'];
        if (null !== $query['filters']['min_price']
            || null !== $query['filters']['max_price']) {
            $families[] = 'price';
        }
        if ([] !== $query['tokens']) {
            $families[] = 'search';
        }
        return $this->key('facet:' . $facetKey, $query, $filters, $families);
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
        $fresh = $this->read($key, false);
        if (null !== $fresh) {
            return $fresh;
        }
        $token = bin2hex(random_bytes(16));
        $lockKey = 'jaam_lock_' . hash('sha256', $key);
        if ($this->store->add($lockKey, $token, self::LOCK_TTL)) {
            try {
                $value = $compute();
                $this->write($key, $value);
                return $value;
            } finally {
                $this->release($lockKey, $token);
            }
        }
        // Waiter: bounded poll, stale same-generation copy wins.
        $budgetMs = 'search' === $context ? 100 : 150;
        $deadline = microtime(true) + $budgetMs / 1000;
        while (microtime(true) < $deadline) {
            usleep(10000);
            $fresh = $this->read($key, false);
            if (null !== $fresh) {
                return $fresh;
            }
        }
        $stale = $this->read($key, true);
        if (null !== $stale) {
            return $stale;
        }
        return $this->degrade($key, $compute);
    }

    /**
     * Bump generations for one product write, coalesced per
     * request (§3.4): domains are the product's brand, its
     * categories + ancestors, and `all`; only families that
     * actually changed. Builder A calls this on real writes
     * (dedupe no-change writes bump nothing).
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

    /** @param callable(): mixed $compute */
    private function degrade(string $key, callable $compute): mixed
    {
        $hash = hash('sha256', $key);
        $minute = intdiv(time(), 60);
        $rate = $this->store->incr(
            'jaam_deg_rate_' . $hash . '_' . $minute,
            60 - (time() % 60)
        );
        if (null === $rate || $rate > self::DEGRADE_PER_MINUTE) {
            throw new CacheDegraded('degrade rate exceeded');
        }
        $slotKey = null;
        $token = bin2hex(random_bytes(16));
        for ($i = 0; $i < self::DEGRADE_CONCURRENT; $i++) {
            $candidate = 'jaam_deg_' . $hash . '_' . $i;
            if ($this->store->add($candidate, $token, self::LOCK_TTL)) {
                $slotKey = $candidate;
                break;
            }
        }
        if (null === $slotKey) {
            throw new CacheDegraded('degrade concurrency exceeded');
        }
        try {
            return $compute(); // direct, uncached (§3.4)
        } finally {
            $this->release($slotKey, $token);
        }
    }

    private function release(string $key, string $token): void
    {
        // Compare-then-delete with nothing between (§3.4 bounded
        // race on object cache; option path deletes conditionally).
        if ($this->store->get($key) === $token) {
            $this->store->delete($key);
        }
    }

    private function read(string $key, bool $allowStale): mixed
    {
        $entry = $this->store->get($key);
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
        if (strlen(serialize($entry)) > self::MAX_ENTRY_BYTES) {
            return; // oversize entry is not cached (§3.4 cap)
        }
        // Physical TTL keeps a stale copy for waiters past logical TTL.
        $this->store->set($key, $entry, self::TTL * 2);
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
        array $families
    ): string {
        $domains = self::domains($domainFilters);
        $generations = $this->generations->current($domains, $families);
        ksort($generations);
        $params = $query;
        unset($params['view']); // view never changes result/facets (§3.3)
        ksort($params);
        return 'jaam_cat_' . hash('sha256', (string) json_encode([
            $kind, $params, $generations,
        ], JSON_UNESCAPED_UNICODE));
    }
}
