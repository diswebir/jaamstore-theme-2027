<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Scoped cache generations (§3.4): domains are `all`,
 * `brand:{brand_key}`, `category:{term_id}`; each domain has three
 * independent families — count (membership/visibility/brand/
 * category/attribute value+label/stock/inquiry), price (price and
 * ordering fields incl. sales/rating), search (title/tokens).
 * The only store is the governing jaam_cache_generations table
 * (00/04 §8); no options counter, no object-cache-only counter.
 * Builder A bumps on real index writes; builder B reads for keys
 * and exposes bump() for the integrator/A to call.
 */
interface CacheGenerations
{
    public const FAMILIES = ['count', 'price', 'search'];

    /**
     * Current generation per "scope|family" pair (0 when absent).
     *
     * @param list<string> $scopes
     * @param list<string> $families
     * @return array<string, int>
     */
    public function current(array $scopes, array $families): array;

    /**
     * Atomically bump one scope+family. Coalescing (once per
     * request per affected generation, §3.4) is the caller's
     * in-request set; CacheCatalog::bumpCoalesced() provides it.
     */
    public function bump(string $scope, string $family): void;

    /**
     * Every scope a clear-all must bump (fix round 1): `all`, every
     * scope already in the generations table, and every brand /
     * category scope present in the index — a scoped key may be
     * cached for a domain that was never bumped, so enumerating
     * only existing generation rows would leave it stale.
     *
     * @return list<string>
     */
    public function scopes(): array;
}
