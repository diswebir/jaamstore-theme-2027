<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\WooRequestParse;

/**
 * WooCommerce row source / writer for the bulk price editor.
 * Fix round 1 (seo-perf #1, wp-woo #10, security S8): every query
 * is paginated (no limit=-1 anywhere), currentRow() is one product
 * lookup (never a catalog rebuild), rows carry their 30-day
 * baseline from price history in one batch query, and write()
 * verifies the result — a manage_stock product whose stock status
 * cannot honestly be reached reports failure instead of a false
 * "applied". Inquiry mode is read for flagging, never modified.
 */
final class WooPriceRepository
{
    public const PAGE_SIZE = 50;
    /**
     * Output-row cap for one editor page (fix round 3,
     * seo-perf §1): pagination is by parent (50), but a page
     * of variable parents expands to variation rows, so the
     * rendered row/input count and the variation include
     * query are capped here. Truncation is reported, never
     * silent; the full scan (rows()) opts out explicitly
     * because CSV/SKU correctness needs every row.
     */
    public const ROW_CAP = 200;
    private const MAX_PAGES = 200; // 20k parents hard stop for full scans
    /** Ids per include query in rowsByIds() (fix round 4). */
    private const IDS_CHUNK = 250;

    /**
     * One page of editor rows (query-level pagination + filters).
     *
     * @param array{category_id?:int,search?:string,stock_status?:string} $filter
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int,row_cap:int,truncated:bool,omitted_rows:int}
     */
    public static function rowsPage(int $page = 1, int $perPage = self::PAGE_SIZE, array $filter = [], ?int $rowCap = self::ROW_CAP): array
    {
        $cap = null === $rowCap ? PHP_INT_MAX : max(1, $rowCap);
        if (!function_exists('wc_get_products')) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1,
                'row_cap' => $cap, 'truncated' => false, 'omitted_rows' => 0];
        }
        $args = [
            'status' => ['publish', 'draft', 'private'],
            'limit' => max(1, min(200, $perPage)),
            'page' => max(1, $page),
            'paginate' => true,
            'type' => ['simple', 'variable'],
            'orderby' => 'title',
            'order' => 'ASC',
        ];
        if (!empty($filter['search'])) {
            // Length cap (fix round 2, seo-perf §7): a pasted essay
            // must not become a giant LIKE scan.
            $args['s'] = self::capSearch((string) $filter['search']);
        }
        if (!empty($filter['stock_status'])) {
            $args['stock_status'] = (string) $filter['stock_status'];
        }
        if (!empty($filter['category_id'])) {
            $term = function_exists('get_term')
                ? get_term((int) $filter['category_id'], 'product_cat') : null;
            if (!is_object($term) || empty($term->slug)) {
                // Unknown category: empty page, never silently the
                // unfiltered catalog (fix round 2, seo-perf §1).
                return ['rows' => [], 'total' => 0,
                    'page' => max(1, $page), 'pages' => 1,
                    'row_cap' => $cap, 'truncated' => false, 'omitted_rows' => 0];
            }
            $args['category'] = [(string) $term->slug];
        }
        $result = wc_get_products($args);
        $products = is_object($result) ? (array) ($result->products ?? []) : (array) $result;
        $total = is_object($result) ? (int) ($result->total ?? count($products)) : count($products);
        $pages = is_object($result) ? max(1, (int) ($result->max_num_pages ?? 1)) : 1;
        [$rows, $omitted] = self::expand($products, $cap);
        return ['rows' => self::withBaselines($rows), 'total' => $total,
            'page' => max(1, $page), 'pages' => $pages,
            'row_cap' => $cap, 'truncated' => $omitted > 0,
            'omitted_rows' => $omitted];
    }

    /**
     * All rows via bounded pages (CSV export / SKU map). Each query
     * is page-sized; the scan stops at MAX_PAGES (200 pages x 100
     * parents = 20k parents hard bound; a 752-product catalog is
     * 8 pages). Callers that do not need the whole catalog in
     * memory at once (CSV export) iterate rowsChunked() instead;
     * skuMap()/governance/substitute candidates inherently need
     * every row and stay on rows() within the same bound.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function rows(): array
    {
        $all = [];
        foreach (self::rowsChunked() as $chunk) {
            $all = array_merge($all, $chunk);
        }
        return $all;
    }

    /**
     * Full scan as a generator of page-sized row chunks (fix
     * round 4, seo-perf §1): peak memory is one page of parents
     * (plus their variations), never the whole catalog, so CSV
     * export can stream. Same MAX_PAGES bound as rows().
     *
     * @return iterable<int,array<int,array<string,mixed>>>
     */
    public static function rowsChunked(int $parentsPerChunk = 100): iterable
    {
        $perChunk = max(1, min(200, $parentsPerChunk));
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            // Full scan: no output cap (CSV/SKU map need every
            // row); bounded by MAX_PAGES parent pages instead.
            $result = self::rowsPage($page, $perChunk, [], null);
            yield $result['rows'];
            if ($page >= $result['pages']) {
                break;
            }
        }
    }

    /**
     * Rows for specific ids only (grid preview of selected rows).
     *
     * Batched (fix round 4, seo-perf §1): one include query per
     * IDS_CHUNK ids plus one for their variation parents,
     * instead of one wc_get_product() per id (up to
     * MAX_APPLY_ROWS=1000 single lookups on the preview path).
     * Semantics are currentRow()'s exactly: input order kept,
     * duplicates collapsed, missing ids skipped, variation rows
     * inherit parent category/inquiry. An id the batch query
     * does not return (status/type outside the editor set, e.g.
     * trash) falls back to the single currentRow() lookup, so
     * the batch can only ever be faster, never narrower.
     *
     * @param int[] $ids
     * @return array<int,array<string,mixed>>
     */
    public static function rowsByIds(array $ids): array
    {
        $unique = array_values(array_unique(array_map('intval', $ids)));
        if ([] === $unique || !function_exists('wc_get_product')) {
            return [];
        }
        $products = self::productsByIds($unique);
        // Variation parents in one more batch (only those not
        // already in the requested set).
        $parentIds = [];
        foreach ($products as $product) {
            $parentId = method_exists($product, 'get_parent_id')
                ? (int) $product->get_parent_id() : 0;
            if ($parentId > 0 && !isset($products[$parentId])) {
                $parentIds[$parentId] = true;
            }
        }
        $parents = [] === $parentIds
            ? [] : self::productsByIds(array_keys($parentIds));
        $rows = [];
        foreach ($unique as $id) {
            $product = $products[$id] ?? null;
            if (null === $product) {
                $row = self::currentRow($id);
                if (null !== $row) {
                    $rows[] = $row;
                }
                continue;
            }
            $parentId = method_exists($product, 'get_parent_id')
                ? (int) $product->get_parent_id() : 0;
            $parent = $parentId > 0
                ? ($products[$parentId] ?? $parents[$parentId] ?? null) : null;
            if ($parentId > 0 && null === $parent) {
                // Parent outside the batch set (e.g. trashed):
                // single lookup, exactly as currentRow() does.
                $fallback = wc_get_product($parentId);
                $parent = is_object($fallback) ? $fallback : null;
            }
            $inquirySource = is_object($parent) ? $parent : $product;
            $inquiry = 'inquiry' === (string) $inquirySource->get_meta('_jaam_price_mode');
            $catsSource = is_object($parent) ? $parent : $product;
            $cats = method_exists($catsSource, 'get_category_ids')
                ? array_map('intval', (array) $catsSource->get_category_ids()) : [];
            $type = $parentId > 0 ? 'variation' : 'simple';
            $rows[] = self::row($product, $parentId, $type, $cats, $inquiry);
        }
        return self::withBaselines($rows);
    }

    /**
     * Titles only for specific ids (r12 seo-perf queue
     * core): one bounded ID+post_title query per
     * IDS_CHUNK ids, at most 500 ids — never rowsByIds,
     * whose baselines() scan returned the unfiltered
     * price history of every shown conflict on each
     * price-tab open just to fill a title. Deleted ids
     * are absent (caller keeps the empty title / number
     * fallback); trashed rows keep their stored title,
     * as the old currentRow fallback did.
     *
     * @param int[] $ids
     * @return array<int,string> id => title
     */
    public static function titlesByIds(array $ids): array
    {
        $unique = array_slice(array_values(array_unique(
            array_filter(array_map('intval', $ids),
                static fn (int $id): bool => $id > 0))), 0, 500);
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if ([] === $unique || !is_object($wpdb)
            || !method_exists($wpdb, 'get_results')
            || !method_exists($wpdb, 'prepare')
            || empty($wpdb->posts)) {
            return [];
        }
        $titles = [];
        foreach (array_chunk($unique, self::IDS_CHUNK) as $chunk) {
            $placeholders = implode(',',
                array_fill(0, count($chunk), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title FROM {$wpdb->posts} "
                . "WHERE ID IN ({$placeholders}) LIMIT %d",
                ...[...$chunk, count($chunk)]),
                defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
            foreach ((array) $rows as $row) {
                $id = (int) (is_array($row)
                    ? ($row['ID'] ?? 0) : ($row->ID ?? 0));
                if ($id > 0) {
                    $titles[$id] = (string) (is_array($row)
                        ? ($row['post_title'] ?? '')
                        : ($row->post_title ?? ''));
                }
            }
        }
        return $titles;
    }

    /**
     * Batch product lookup by id, chunked include queries.
     * Returns id => product for the editor status/type set;
     * anything else is the caller's single-lookup fallback.
     *
     * @param int[] $ids
     * @return array<int,object>
     */
    private static function productsByIds(array $ids): array
    {
        $found = [];
        if (!function_exists('wc_get_products')) {
            return $found;
        }
        foreach (array_chunk($ids, self::IDS_CHUNK) as $chunk) {
            $result = wc_get_products([
                'include' => array_values($chunk),
                'limit' => count($chunk),
                'type' => ['simple', 'variable', 'variation'],
                'status' => ['publish', 'draft', 'private'],
            ]);
            // Without paginate=true Woo returns a plain list; any
            // other shape is not a batch answer — fall back.
            if (!is_array($result)) {
                continue;
            }
            foreach ($result as $product) {
                if (is_object($product) && method_exists($product, 'get_id')) {
                    $found[(int) $product->get_id()] = $product;
                }
            }
        }
        return $found;
    }

    /** Single-product lookup; never rebuilds the catalog. */
    public static function currentRow(int $id): ?array
    {
        if (!function_exists('wc_get_product')) {
            return null;
        }
        $product = wc_get_product($id);
        if (!is_object($product) || !method_exists($product, 'get_id')) {
            return null;
        }
        $parentId = method_exists($product, 'get_parent_id')
            ? (int) $product->get_parent_id() : 0;
        $parent = $parentId > 0 ? wc_get_product($parentId) : null;
        $inquirySource = is_object($parent) ? $parent : $product;
        $inquiry = 'inquiry' === (string) $inquirySource->get_meta('_jaam_price_mode');
        $catsSource = is_object($parent) ? $parent : $product;
        $cats = method_exists($catsSource, 'get_category_ids')
            ? array_map('intval', (array) $catsSource->get_category_ids()) : [];
        $type = $parentId > 0 ? 'variation' : 'simple';
        return self::row($product, $parentId, $type, $cats, $inquiry);
    }

    /**
     * Pre-save REST snapshot (r15 wp-woo §2): currentRow()
     * plus the EXACT persisted active-price meta strings,
     * so the deep-cut backstop revert restores the true
     * pre-save _price and sale window instead of writing
     * the sale price as active outside its window (a
     * future/expired scheduled sale activated early under
     * a rejection audit). Null value = meta absent/empty,
     * which the revert restores by deleting the key; the
     * keys are always present here so the revert can tell
     * "exact absent" from a snapshot that never carried
     * them (created-product null snapshot).
     */
    public static function priceSnapshot(int $id): ?array
    {
        $row = self::currentRow($id);
        if (null === $row) {
            return null;
        }
        foreach (['_price' => '_price_meta',
                  '_sale_price_dates_from' => '_sale_from_meta',
                  '_sale_price_dates_to' => '_sale_to_meta']
                 as $meta => $key) {
            $value = function_exists('get_post_meta')
                ? get_post_meta($id, $meta, true) : '';
            if (is_array($value)) {
                $value = $value[0] ?? '';
            }
            $row[$key] = is_scalar($value)
                && '' !== (string) $value
                ? (string) $value : null;
        }
        return $row;
    }

    /**
     * SKU map with catalog-duplicate detection (trim + Latin
     * case-insensitive, SkuGovernance semantics): a duplicated SKU
     * never silently resolves to the last product (security S9).
     *
     * @return array{map:array<string,int>,duplicates:string[]}
     */
    public static function skuMap(): array
    {
        $byNormalized = [];
        $duplicates = [];
        foreach (self::rows() as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ('' === $sku) {
                continue;
            }
            $key = strtolower($sku);
            if (isset($byNormalized[$key]) || isset($duplicates[$key])) {
                unset($byNormalized[$key]);
                $duplicates[$key] = $sku;
                continue;
            }
            $byNormalized[$key] = [$sku, (int) $row['id']];
        }
        $exact = [];
        foreach ($byNormalized as [$sku, $id]) {
            $exact[$sku] = $id;
        }
        return ['map' => $exact, 'duplicates' => array_values($duplicates)];
    }

    /** Cap a search string at 64 characters (not bytes). */
    public static function capSearch(string $search): string
    {
        $search = trim($search);
        return function_exists('mb_substr')
            ? mb_substr($search, 0, 64, 'UTF-8') : substr($search, 0, 64);
    }

    /**
     * Expand parents to editor rows. Variations for the WHOLE page
     * preload in ONE wc_get_products(include=…) query (fix round 2,
     * seo-perf §1: previously one query per variable parent, so a
     * 50-parent page cost up to 50 extra queries). Row order stays
     * parent order, then each parent's child order.
     *
     * Child ids are sliced to the remaining row budget BEFORE
     * the batch query, so the include list is cap-sized too,
     * not just the rendered output.
     *
     * @param object[] $products
     * @return array{0:array<int,array<string,mixed>>,1:int} rows + omitted row count
     */
    private static function expand(array $products, int $rowCap = self::ROW_CAP): array
    {
        $parents = [];
        $allChildIds = [];
        $budget = $rowCap;
        $omitted = 0;
        foreach ($products as $product) {
            if (!is_object($product) || !method_exists($product, 'get_id')) {
                continue;
            }
            $variable = method_exists($product, 'is_type') && $product->is_type('variable');
            $childIds = $variable
                ? array_map('intval', (array) $product->get_children()) : [];
            $wanted = $variable ? count($childIds) : 1;
            if ($budget <= 0) {
                $omitted += $wanted;
                continue;
            }
            if ($wanted > $budget) {
                $omitted += $wanted - $budget;
                $childIds = array_slice($childIds, 0, $budget);
                $wanted = $budget;
            }
            $budget -= $wanted;
            $parents[] = [$product, $variable, $childIds];
            $allChildIds = [...$allChildIds, ...$childIds];
        }
        $variations = [];
        if ([] !== $allChildIds && function_exists('wc_get_products')) {
            $found = (array) wc_get_products([
                'include' => array_values(array_unique($allChildIds)),
                'limit' => count(array_unique($allChildIds)),
                'type' => 'variation',
                'status' => ['publish', 'draft', 'private'],
            ]);
            foreach ($found as $variation) {
                if (is_object($variation) && method_exists($variation, 'get_id')) {
                    $variations[(int) $variation->get_id()] = $variation;
                }
            }
        }
        // Bulk-prime variation meta (GW1: avoids per-variation
        // single-postmeta lazy loads in row()).
        if ([] !== $variations && function_exists('update_postmeta_cache')) {
            update_postmeta_cache(array_keys($variations));
        }
        $rows = [];
        foreach ($parents as [$product, $variable, $childIds]) {
            $inquiry = 'inquiry' === (string) $product->get_meta('_jaam_price_mode');
            $cats = method_exists($product, 'get_category_ids')
                ? array_map('intval', (array) $product->get_category_ids()) : [];
            if (!$variable) {
                $rows[] = self::row($product, 0, 'simple', $cats, $inquiry);
                continue;
            }
            foreach ($childIds as $childId) {
                $variation = $variations[$childId] ?? null;
                if (null === $variation && function_exists('wc_get_product')) {
                    // Batch query missed it (status/visibility edge):
                    // one targeted fallback, never a page rescan.
                    $fallback = wc_get_product($childId);
                    $variation = is_object($fallback) ? $fallback : null;
                }
                if (null !== $variation) {
                    $rows[] = self::row($variation, (int) $product->get_id(), 'variation', $cats, $inquiry);
                }
            }
        }
        return [$rows, $omitted];
    }

    /**
     * Attach 30-day baselines in one history query. Rows without
     * history report their current price as the baseline IN MEMORY
     * ONLY (fix round 2, seo-perf §1): the read path never writes.
     * The seed record is written by the first price-change path
     * (PriceHistory::baseline() on single save, batch writer on
     * bulk apply), which is where a write belongs.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function withBaselines(array $rows): array
    {
        $history = PriceHistory::make();
        if (null === $history || [] === $rows) {
            foreach ($rows as $i => $row) {
                $rows[$i]['baseline_regular'] = $row['regular_price'] ?? null;
                $rows[$i]['baseline_sale'] = $row['sale_price'] ?? null;
            }
            return $rows;
        }
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $baselines = $history->store()->baselines($ids, time());
        foreach ($rows as $i => $row) {
            $baseline = $baselines[(int) $row['id']] ?? ['regular' => null, 'sale' => null];
            if (null === $baseline['regular'] && null !== ($row['regular_price'] ?? null)) {
                // No seed INSERT here: reading the panel is a GET.
                $baseline = ['regular' => $row['regular_price'], 'sale' => $row['sale_price'] ?? null];
            }
            $rows[$i]['baseline_regular'] = $baseline['regular'];
            $rows[$i]['baseline_sale'] = $baseline['sale'];
        }
        return $rows;
    }

    /** @param int[] $cats */
    private static function row(object $p, int $parentId, string $type, array $cats, bool $inquiry): array
    {
        $regular = (string) $p->get_regular_price();
        $sale = (string) $p->get_sale_price();
        $modified = method_exists($p, 'get_date_modified') ? $p->get_date_modified() : null;
        // Sale window (fix round 5): the price guard judges
        // date changes by effective price, so rows carry it.
        $saleFrom = method_exists($p, 'get_date_on_sale_from')
            ? $p->get_date_on_sale_from() : null;
        $saleTo = method_exists($p, 'get_date_on_sale_to')
            ? $p->get_date_on_sale_to() : null;
        $ts = static fn (mixed $d): ?int => is_object($d)
            && method_exists($d, 'getTimestamp')
            ? (int) $d->getTimestamp() : null;
        return [
            'id' => (int) $p->get_id(),
            'parent_id' => $parentId,
            'type' => $type,
            'title' => (string) $p->get_name(),
            'sku' => (string) $p->get_sku(),
            'category_ids' => $cats,
            'regular_price' => WooRequestParse::priceInt($regular),
            'sale_price' => WooRequestParse::priceInt($sale),
            'sale_date_from' => $ts($saleFrom),
            'sale_date_to' => $ts($saleTo),
            'stock_status' => (string) $p->get_stock_status(),
            'manage_stock' => method_exists($p, 'get_manage_stock') ? (bool) $p->get_manage_stock() : false,
            'inquiry' => $inquiry,
            'status' => method_exists($p, 'get_status') ? (string) $p->get_status() : '',
            'updated_at' => is_object($modified) && method_exists($modified, 'getTimestamp')
                ? (int) $modified->getTimestamp() : 0,
        ];
    }

    /**
     * Write one preview/restore row and VERIFY it landed.
     * manage_stock honesty: outofstock zeroes quantity; instock
     * with zero quantity cannot be invented and fails; sale dates
     * are cleared with the discount (no orphan dates).
     *
     * @param array<string,mixed> $item
     */
    public static function write(array $item): bool
    {
        if (!function_exists('wc_get_product')) {
            return false;
        }
        $product = wc_get_product((int) $item['id']);
        if (!is_object($product)) {
            return false;
        }
        $newRegular = $item['new_regular'] ?? null;
        $newSale = $item['new_sale'] ?? null;
        $newStock = (string) ($item['new_stock_status'] ?? '');
        $product->set_regular_price(null === $newRegular ? '' : (string) (int) $newRegular);
        $product->set_sale_price(null === $newSale ? '' : (string) (int) $newSale);
        if (null === $newSale) {
            if (method_exists($product, 'set_date_on_sale_from')) {
                $product->set_date_on_sale_from(null);
            }
            if (method_exists($product, 'set_date_on_sale_to')) {
                $product->set_date_on_sale_to(null);
            }
        }
        if ('' !== $newStock) {
            $manageStock = method_exists($product, 'get_manage_stock')
                && (bool) $product->get_manage_stock();
            if ($manageStock) {
                $qty = method_exists($product, 'get_stock_quantity')
                    ? $product->get_stock_quantity() : null;
                if ('outofstock' === $newStock && method_exists($product, 'set_stock_quantity')) {
                    $product->set_stock_quantity(0);
                } elseif ('instock' === $newStock && (null === $qty || (int) $qty <= 0)) {
                    return false; // cannot invent stock
                } elseif ('onbackorder' === $newStock) {
                    if (method_exists($product, 'set_backorders')) {
                        $product->set_backorders('yes');
                    }
                    if (method_exists($product, 'set_stock_quantity')) {
                        $product->set_stock_quantity(0);
                    }
                }
            }
            $product->set_stock_status($newStock);
        }
        $product->save();
        // Verify: report only what actually landed.
        $after = wc_get_product((int) $item['id']);
        if (!is_object($after)) {
            return false;
        }
        $regular = (string) $after->get_regular_price();
        $sale = (string) $after->get_sale_price();
        $regularOk = null === $newRegular
            ? '' === $regular
            : WooRequestParse::priceInt($regular) === (int) $newRegular;
        $saleOk = null === $newSale
            ? '' === $sale
            : WooRequestParse::priceInt($sale) === (int) $newSale;
        $stockOk = '' === $newStock || (string) $after->get_stock_status() === $newStock;
        return $regularOk && $saleOk && $stockOk;
    }
}
