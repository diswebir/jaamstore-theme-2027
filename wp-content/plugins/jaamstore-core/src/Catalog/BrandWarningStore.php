<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Brand health warnings sink (phase-3 fix round 1, builder A;
 * audit merchant م۱ / synthesis 7): unknown, ambiguous and
 * invalid/conflicting manual brands were computed by
 * BrandResolver/IndexBuilder and then discarded by IndexWriter,
 * so the seller never learned which products need a manual
 * brand. They are now persisted for the panel.
 *
 * Panel read contract (builder D, CatalogHealth):
 * - option jaam_catalog_brand_warnings: list of
 *   {product_id:int, codes:list<string>, title:string,
 *    brand_key:?string, brand_source:?string, updated_at:int}
 *   with codes in manual_brand_invalid|manual_brand_conflict|
 *   ambiguous|unknown. One row per product; a product whose
 *   brand resolves cleanly has its row removed on next index.
 * - option jaam_catalog_brand_warnings_overflow:
 *   {count:int, last_at:int} — products past CAP whose warning
 *   could not be listed; counted, never silently dropped.
 * - BrandWarningStore::all()/count()/overflow() read the same
 *   data for core-side consumers (IndexService::brandWarnings()).
 */
final class BrandWarningStore
{
    public const OPTION = 'jaam_catalog_brand_warnings';
    public const OVERFLOW_OPTION = 'jaam_catalog_brand_warnings_overflow';
    public const CAP = 500;

    /** @var callable():int */
    private $clock;

    /** @param null|callable():int $clock */
    public function __construct(
        private IndexOptionStore $store = new IndexOptionStore(),
        ?callable $clock = null,
        private int $cap = self::CAP,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Sync one product's warnings after an index write. Empty
     * $codes removes the row (brand fixed / product gone).
     *
     * @param list<string> $codes
     * @return 'stored'|'cleared'|'overflow'
     */
    public function sync(
        int $productId,
        string $title,
        array $codes,
        ?string $brandKey = null,
        ?string $brandSource = null,
    ): string {
        if ($productId <= 0) {
            return 'cleared';
        }
        $codes = array_values(array_unique(array_filter(
            array_map('strval', $codes))));
        $now = ($this->clock)();
        $result = $this->store->mutate(self::OPTION,
            function (mixed $rows) use ($productId, $title, $codes,
                $brandKey, $brandSource, $now): array {
                $rows = self::normalize($rows);
                $exists = isset($rows[$productId]);
                if ([] === $codes) {
                    unset($rows[$productId]);
                    return [array_values($rows), 'cleared'];
                }
                if (!$exists && count($rows) >= $this->cap) {
                    return [array_values($rows), 'overflow'];
                }
                $rows[$productId] = [
                    'product_id' => $productId,
                    'codes' => $codes,
                    'title' => $title,
                    'brand_key' => $brandKey,
                    'brand_source' => $brandSource,
                    'updated_at' => $now,
                ];
                return [array_values($rows), 'stored'];
            });
        if ('overflow' === $result) {
            $this->store->mutate(self::OVERFLOW_OPTION,
                static function (mixed $overflow) use ($now): array {
                    $overflow = is_array($overflow) ? $overflow : [];
                    return [[
                        'count' => (int) ($overflow['count'] ?? 0) + 1,
                        'last_at' => $now,
                    ], null];
                });
        }
        return $result;
    }

    /** @return list<array<string,mixed>> warning rows, newest first */
    public function all(): array
    {
        $rows = array_values(self::normalize(
            $this->store->read(self::OPTION)));
        usort($rows, static fn (array $a, array $b): int =>
            ($b['updated_at'] <=> $a['updated_at'])
                ?: ($a['product_id'] <=> $b['product_id']));
        return $rows;
    }

    public function count(): int
    {
        return count(self::normalize($this->store->read(self::OPTION)));
    }

    /** @return array{count:int,last_at:int} */
    public function overflow(): array
    {
        $overflow = $this->store->read(self::OVERFLOW_OPTION, []);
        $overflow = is_array($overflow) ? $overflow : [];
        return ['count' => (int) ($overflow['count'] ?? 0),
            'last_at' => (int) ($overflow['last_at'] ?? 0)];
    }

    /**
     * @return array<int,array<string,mixed>> product_id => row
     */
    private static function normalize(mixed $rows): array
    {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row) || (int) ($row['product_id'] ?? 0) <= 0) {
                continue;
            }
            $id = (int) $row['product_id'];
            $out[$id] = [
                'product_id' => $id,
                'codes' => array_values(array_map('strval',
                    (array) ($row['codes'] ?? []))),
                'title' => (string) ($row['title'] ?? ''),
                'brand_key' => $row['brand_key'] ?? null,
                'brand_source' => $row['brand_source'] ?? null,
                'updated_at' => (int) ($row['updated_at'] ?? 0),
            ];
        }
        return $out;
    }
}
