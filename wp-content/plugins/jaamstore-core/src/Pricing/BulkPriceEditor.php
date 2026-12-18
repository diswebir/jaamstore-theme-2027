<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Bulk price editor domain logic (JS-P2-T18; canon plan 02/01 §6 tab 5).
 * Pure over row arrays so it is unit-testable without WooCommerce; the
 * Woo row source/writer live in WooPriceRepository.
 *
 * Row shape: id,parent_id,type(simple|variation),title,sku,
 * category_ids(int[]),regular_price(?int toman),sale_price(?int),
 * stock_status(instock|outofstock|onbackorder),inquiry(bool),
 * baseline_regular(?int),baseline_sale(?int),updated_at(int)
 * Variable parents never appear as writable rows (display summary only,
 * built by the theme); each variation is its own row.
 */
final class BulkPriceEditor
{
    public const CAPABILITY = 'jaam_edit_prices';
    public const PAGE_SIZE = 50;
    // Apply bound + chunk size (fix round 4 GW1 measured on
    // test WP, 752 synthetic products, no persistent object
    // cache: 50-row sync apply = ~19-22s / 3,417 queries,
    // ~0.4s and ~68 queries per row: Woo product save +
    // history + audit + verify; a 1,000-row sync apply would
    // extrapolate to ~400s, beyond typical PHP
    // max_execution_time). Fix round 5: apply is therefore
    // chunked continuation — each request executes at most
    // APPLY_CHUNK_ROWS writable rows (~10s at the GW1 rate)
    // under the same claim lease + one-time token, persists
    // per-row outcomes + progress, and the client continues
    // until complete; MAX_APPLY_ROWS stays the correctness
    // bound for one batch. These two constants are the single
    // source the panel UI text (fix round 5, agent B) reads
    // for its wait warning — do not hardcode 25/1000 in text.
    public const MAX_APPLY_ROWS = 1000;
    public const APPLY_CHUNK_ROWS = 25;
    /** Measured GW1 estimate per chunk, for honest UI text. */
    public const APPLY_CHUNK_EST_SECONDS = 10;

    /**
     * Filter by category / search / stock status, then paginate 50/page.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param array{category_id?:int,search?:string,stock_status?:string,page?:int} $filter
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int}
     */
    public static function filterRows(array $rows, array $filter): array
    {
        $category = (int) ($filter['category_id'] ?? 0);
        $search = trim((string) ($filter['search'] ?? ''));
        $stock = (string) ($filter['stock_status'] ?? '');
        $out = [];
        foreach ($rows as $row) {
            if ($category > 0 && !in_array($category, array_map('intval', (array) ($row['category_ids'] ?? [])), true)) {
                continue;
            }
            if ('' !== $stock && $stock !== (string) ($row['stock_status'] ?? '')) {
                continue;
            }
            if ('' !== $search) {
                $hay = (string) ($row['title'] ?? '') . ' ' . (string) ($row['sku'] ?? '');
                if (false === mb_stripos(self::normalizeFa($hay), self::normalizeFa($search))) {
                    continue;
                }
            }
            $out[] = $row;
        }
        $total = count($out);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, (int) ($filter['page'] ?? 1)), $pages);
        return [
            'rows' => array_slice($out, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /** Persian search normalization: ي/ك, ZWNJ and diacritics folded. */
    public static function normalizeFa(string $s): string
    {
        $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ']);
        return (string) preg_replace('/[\x{064B}-\x{0652}]/u', '', $s);
    }

    /**
     * Mandatory diff preview. $changes maps row id =>
     * ['regular_price'=>?int,'sale_price'=>?int,'stock_status'=>?string]
     * (manual edit; sale_price null = remove discount, key absent = keep),
     * or ['percent_regular'=>float,'percent_sale'=>float].
     * Only selected rows (present in $changes) can change. Inquiry rows
     * keep their inquiry flag and are flagged in the preview.
     *
     * @param array<int,array<string,mixed>> $rows current rows by any key
     * @param array<int,array<string,mixed>> $changes
     * @return array{rows:array<int,array<string,mixed>>,counts:array<string,int>,snapshot_hash:string}
     */
    public static function preview(array $rows, array $changes): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $out = [];
        $counts = ['changed' => 0, 'unchanged' => 0, 'held' => 0, 'invalid' => 0];
        foreach ($changes as $id => $change) {
            $id = (int) $id;
            if (!isset($byId[$id])) {
                $out[] = ['id' => $id, 'status' => 'invalid', 'reasons' => ['row_not_found']];
                $counts['invalid']++;
                continue;
            }
            $row = $byId[$id];
            $oldR = isset($row['regular_price']) && null !== $row['regular_price'] ? (int) $row['regular_price'] : null;
            $oldS = isset($row['sale_price']) && null !== $row['sale_price'] ? (int) $row['sale_price'] : null;
            $newR = $oldR;
            $newS = $oldS;
            if (array_key_exists('percent_regular', $change)) {
                $newR = PriceMath::applyPercent($oldR, (float) $change['percent_regular']);
            } elseif (array_key_exists('regular_price', $change)) {
                $newR = null === $change['regular_price'] ? null : (int) $change['regular_price'];
            }
            if (array_key_exists('percent_sale', $change)) {
                $newS = PriceMath::applyPercent($oldS, (float) $change['percent_sale']);
            } elseif (array_key_exists('sale_price', $change)) {
                $newS = null === $change['sale_price'] || '' === $change['sale_price']
                    ? null : (int) $change['sale_price'];
            }
            $oldStock = (string) ($row['stock_status'] ?? 'instock');
            $newStock = isset($change['stock_status']) && '' !== (string) $change['stock_status']
                ? (string) $change['stock_status'] : $oldStock;
            $reasons = [];
            if (!in_array($newStock, ['instock', 'outofstock', 'onbackorder'], true)) {
                $reasons[] = 'invalid_stock_status';
            }
            $changed = $newR !== $oldR || $newS !== $oldS || $newStock !== $oldStock;
            $anomaly = $changed ? PriceMath::anomalyReasons(
                $oldR,
                $newR,
                $oldS,
                $newS,
                isset($row['baseline_regular']) && null !== $row['baseline_regular'] ? (int) $row['baseline_regular'] : null,
                isset($row['baseline_sale']) && null !== $row['baseline_sale'] ? (int) $row['baseline_sale'] : null
            ) : [];
            // sale>=regular / zero are held (anomalous), not silently dropped.
            $status = !$changed ? 'unchanged'
                : ([] !== $reasons ? 'invalid'
                : ([] !== $anomaly ? 'held' : 'changed'));
            $counts[$status]++;
            $out[] = [
                'id' => $id,
                'parent_id' => (int) ($row['parent_id'] ?? 0),
                'type' => (string) ($row['type'] ?? 'simple'),
                'title' => (string) ($row['title'] ?? ''),
                'sku' => (string) ($row['sku'] ?? ''),
                'inquiry' => !empty($row['inquiry']),
                'status' => $status,
                'reasons' => array_merge($reasons, $anomaly),
                'expected_regular' => $oldR,
                'expected_sale' => $oldS,
                'expected_stock_status' => $oldStock,
                'expected_updated_at' => (int) ($row['updated_at'] ?? 0),
                'new_regular' => $newR,
                'new_sale' => $newS,
                'new_stock_status' => $newStock,
                'percent_regular' => PriceMath::percentChange($oldR, $newR),
                'percent_sale' => PriceMath::percentChange($oldS, $newS),
                'sale_removed' => null !== $oldS && null === $newS,
            ];
        }
        return [
            'rows' => $out,
            'counts' => $counts,
            'snapshot_hash' => hash('sha256', (string) json_encode($out)),
        ];
    }
}
