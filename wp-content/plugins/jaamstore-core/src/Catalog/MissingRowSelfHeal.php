<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Missing-row self-heal in the RESULT path (JS-P3-T31; governing
 * 00/04 §2 + phase-3 §3.9, fix round 2 builder C): a published
 * product whose index row is missing/stale is visible in the
 * SAME search/archive response with a live DTO, its single index
 * is scheduled, and the seller gets a health warning — it is
 * never invisible until the daily reconcile.
 *
 * Query cap (the §3.9 cost contract): ONE bounded candidate
 * query (published ids with no/stale row, LIMIT MAX_CANDIDATES)
 * + ONE batch product load for those candidates + one schedule
 * call per matched product (queue-deduped) + one warning-option
 * write. No per-product query, no unbounded scan: past the cap
 * the daily reconcile/backfill owns the rest and the health
 * panel says so via the recorded total.
 *
 * Matching reuses the governing IndexBuilder (same tokens/facets
 * the index would hold), so a missing product matches exactly
 * the queries its future row will match — no second matcher to
 * drift. Facet counts/sitemap/ItemList stay index-only in this
 * window (§3.9): merge() changes ids/total only, never facets.
 *
 * Wiring (integrator, CatalogWiring::endpoint): wrap the
 * QueryCollection result before DTO supply —
 *   $heal = new MissingRowSelfHeal(
 *       MissingRowSelfHeal::wpdbCandidates($wpdb),
 *       static fn (array $ids): array => $source->productsBatch($ids),
 *       new IndexBuilder($service->adapter(), Normalizer::tokens(...)),
 *       self::configProvider(),
 *       static fn (int $id): bool => $service->scheduleSingle($id));
 *   $result = $heal->merge($query->catalog($params), $params, 'catalog');
 *   $result = $heal->merge($query->search($params), $params, 'search');
 * DTO supply already serves these ids live (SelfHealService).
 */
final class MissingRowSelfHeal
{
    /** Bounded candidate scan per result request. */
    public const MAX_CANDIDATES = 200;
    /** Seller warning store read by CatalogHealth (tools tab). */
    public const WARNING_OPTION = 'jaam_catalog_missing_index';
    private const WARNING_CAP = 500;

    /** @var callable(int):list<int> */
    private $candidateIds;
    /** @var callable(list<int>):array<int,array<string,mixed>> */
    private $productsBatch;
    /** @var callable():array<string,mixed> */
    private $configProvider;
    /** @var callable(int):mixed */
    private $scheduleSingle;
    /** @var null|callable(list<array<string,mixed>>):void */
    private $recordWarning;
    /** @var callable():int */
    private $clock;

    /**
     * @param callable(int):list<int> $candidateIds published ids
     *        with missing/stale row, already capped by $cap
     * @param callable(list<int>):array<int,array<string,mixed>> $productsBatch
     * @param callable():array<string,mixed> $configProvider tab-5 config
     * @param callable(int):mixed $scheduleSingle single-index scheduler
     * @param null|callable(list<array<string,mixed>>):void $recordWarning
     *        seller-warning sink; default merges into WARNING_OPTION
     * @param null|callable():int $clock
     */
    public function __construct(
        callable $candidateIds,
        callable $productsBatch,
        private IndexBuilder $builder,
        callable $configProvider,
        callable $scheduleSingle,
        ?callable $recordWarning = null,
        ?callable $clock = null,
        private int $cap = self::MAX_CANDIDATES,
    ) {
        $this->candidateIds = $candidateIds;
        $this->productsBatch = $productsBatch;
        $this->configProvider = $configProvider;
        $this->scheduleSingle = $scheduleSingle;
        $this->recordWarning = $recordWarning;
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Merge matched missing-row products into a QueryCollection
     * result (catalog or search shape). Matched products are
     * prepended on page 1 (seen in this response, §3.9), total
     * grows by every matched product, each matched product is
     * scheduled for single indexing and recorded as a seller
     * warning. Ids already in the result are never duplicated.
     *
     * @param array<string,mixed> $result QueryCollection payload
     * @param array<string,mixed> $query normalized QueryParams output
     * @return array<string,mixed>
     */
    public function merge(array $result, array $query, string $context): array
    {
        if (null !== ($query['ids'] ?? null)) {
            return $result; // ids mode: caller named the ids (§5.0)
        }
        $candidates = array_values(array_unique(array_map('intval',
            (array) ($this->candidateIds)($this->cap))));
        $candidates = array_slice(array_filter($candidates,
            static fn (int $id): bool => $id > 0), 0, $this->cap);
        if ([] === $candidates) {
            return $result;
        }
        $existing = array_map('intval', (array) ($result['ids'] ?? []));
        $candidates = array_values(array_diff($candidates, $existing));
        if ([] === $candidates) {
            return $result;
        }
        $products = (array) ($this->productsBatch)($candidates);
        $config = ($this->configProvider)();
        $tokens = array_values(array_map('strval',
            (array) ($query['tokens'] ?? [])));
        // Mirror the indexed OR fallback: only when the indexed
        // AND pass found nothing and the query has >1 token.
        $orMode = [] !== $tokens && count($tokens) > 1
            && 0 === (int) ($result['total'] ?? 0);
        $matched = [];
        $warnings = [];
        foreach ($candidates as $id) {
            $product = $products[$id] ?? null;
            if (!is_array($product)) {
                continue;
            }
            $built = $this->builder->build($product, $config);
            if (null === $built
                || !$this->matches($built, $query, $context, $tokens, $orMode)) {
                continue;
            }
            $matched[] = $id;
            $warnings[] = [
                'product_id' => $id,
                'title' => (string) ($product['title'] ?? ''),
                'brand_key' => $built['row']['brand_key'] ?? null,
                'seen_at' => ($this->clock)(),
            ];
            ($this->scheduleSingle)($id);
        }
        if ([] === $matched) {
            return $result;
        }
        $this->record($warnings);
        $result['total'] = (int) ($result['total'] ?? 0) + count($matched);
        $page = (int) ($result['page'] ?? 1);
        if (1 === $page) {
            $limit = 'search' === $context
                ? max(1, (int) ($query['limit'] ?? count($existing) + count($matched)))
                : max(1, (int) ($result['per_page'] ?? count($existing) + count($matched)));
            $result['ids'] = array_slice(
                [...$matched, ...$existing], 0, $limit);
        }
        if (isset($result['total_pages'], $result['per_page'])
            && (int) $result['per_page'] > 0) {
            $result['total_pages'] = (int) ceil(
                $result['total'] / (int) $result['per_page']);
        }
        $result['self_healed_ids'] = $matched;
        return $result;
    }

    /**
     * Live match against the built row/tokens/facets — the same
     * algebra as the indexed reader: OR inside one facet, AND
     * between facets, price filter on price_min, in_stock =
     * can_order (§3.3).
     *
     * @param array<string,mixed> $built IndexBuilder::build output
     * @param array<string,mixed> $query
     * @param list<string> $tokens
     */
    private function matches(
        array $built,
        array $query,
        string $context,
        array $tokens,
        bool $orMode
    ): bool {
        $row = $built['row'];
        $visibility = (string) ($row['visibility'] ?? 'visible');
        $allowed = 'search' === $context
            ? ['visible', 'search'] : ['visible', 'catalog'];
        if (!in_array($visibility, $allowed, true)) {
            return false;
        }
        if ([] !== $tokens) {
            $have = [];
            foreach ((array) $built['tokens'] as $token) {
                $have[(string) ($token['token'] ?? '')] = true;
            }
            $sku = (string) ($row['sku_norm'] ?? '');
            $hits = 0;
            foreach ($tokens as $token) {
                if (isset($have[$token])
                    || ('' !== $sku && str_starts_with($sku, $token))) {
                    $hits++;
                }
            }
            if ($orMode ? 0 === $hits : $hits < count($tokens)) {
                return false;
            }
        }
        $filters = (array) ($query['filters'] ?? []);
        $facetValues = [];
        foreach ((array) $built['facets'] as $facet) {
            $facetValues[(string) $facet['facet_key']][]
                = (string) $facet['facet_value'];
        }
        $facetMatch = static function (string $key, array $selected) use ($facetValues): bool {
            return [] === $selected
                || [] !== array_intersect(
                    array_map('strval', $selected),
                    $facetValues[$key] ?? []);
        };
        if (!$facetMatch('brand', (array) ($filters['brand'] ?? []))
            || !$facetMatch('storage', (array) ($filters['storage'] ?? []))
            || !$facetMatch('ram', (array) ($filters['ram'] ?? []))
            || !$facetMatch('color', (array) ($filters['color'] ?? []))) {
            return false;
        }
        if (null !== ($filters['category_id'] ?? null)
            && !$facetMatch('category',
                [(string) $filters['category_id']])) {
            return false;
        }
        foreach ((array) ($filters['attrs'] ?? []) as $slug => $values) {
            if (!$facetMatch('attr:' . $slug, (array) $values)) {
                return false;
            }
        }
        if (!empty($filters['inquiry'])
            && !$facetMatch('inquiry', ['1'])) {
            return false;
        }
        // Inquiry (NULL price) never enters a price range (§3.3).
        $priceMin = $row['price_min'] ?? null;
        if (null !== ($filters['min_price'] ?? null)
            && (null === $priceMin
                || (int) $priceMin < (int) $filters['min_price'])) {
            return false;
        }
        if (null !== ($filters['max_price'] ?? null)
            && (null === $priceMin
                || (int) $priceMin > (int) $filters['max_price'])) {
            return false;
        }
        if (!empty($filters['in_stock']) && 1 !== (int) ($row['can_order'] ?? 0)) {
            return false;
        }
        return true;
    }

    /** @param list<array<string,mixed>> $warnings */
    private function record(array $warnings): void
    {
        if (null !== $this->recordWarning) {
            ($this->recordWarning)($warnings);
            return;
        }
        self::recordWarningOption($warnings, ($this->clock)());
    }

    /**
     * Default seller-warning sink: merge rows into
     * WARNING_OPTION {rows:[{product_id,title,brand_key,seen_at}],
     * total, updated_at}, capped, newest kept. CatalogHealth
     * renders it with edit links; a product leaves the list when
     * its row lands and reconcile/health next rewrites the option
     * (integrator may clear rows for indexed ids).
     *
     * @param list<array<string,mixed>> $warnings
     */
    public static function recordWarningOption(array $warnings, ?int $now = null): void
    {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return;
        }
        $now ??= time();
        $stored = get_option(self::WARNING_OPTION, []);
        $rows = [];
        foreach ((array) (is_array($stored) ? ($stored['rows'] ?? []) : []) as $row) {
            if (is_array($row) && (int) ($row['product_id'] ?? 0) > 0) {
                $rows[(int) $row['product_id']] = $row;
            }
        }
        foreach ($warnings as $warning) {
            $rows[(int) $warning['product_id']] = $warning;
        }
        $rows = array_slice($rows, -self::WARNING_CAP, null, true);
        update_option(self::WARNING_OPTION, [
            'rows' => array_values($rows),
            'total' => count($rows),
            'updated_at' => $now,
        ], false);
    }

    /**
     * Drop warning rows for products whose index row has landed
     * (reconcile calls this after indexing missing/stale ids, so
     * the health list never shows already-fixed products).
     *
     * @param list<int> $productIds
     */
    public static function clearWarningRows(array $productIds): void
    {
        if ([] === $productIds || !function_exists('get_option')
            || !function_exists('update_option')) {
            return;
        }
        $stored = get_option(self::WARNING_OPTION, []);
        if (!is_array($stored) || !is_array($stored['rows'] ?? null)) {
            return;
        }
        $drop = array_flip(array_map('intval', $productIds));
        $rows = array_values(array_filter(
            $stored['rows'],
            static fn (mixed $row): bool => is_array($row)
                && !isset($drop[(int) ($row['product_id'] ?? 0)])));
        if (count($rows) === count($stored['rows'])) {
            return;
        }
        update_option(self::WARNING_OPTION, [
            'rows' => $rows,
            'total' => count($rows),
            'updated_at' => time(),
        ], false);
    }

    /**
     * Bounded candidate query over wpdb: ONE query, published
     * products with no row or a stale index_version, id order,
     * LIMIT cap. Visibility is checked live in matches().
     *
     * @return callable(int):list<int>
     */
    public static function wpdbCandidates(object $wpdb): callable
    {
        return static function (int $cap) use ($wpdb): array {
            if (!method_exists($wpdb, 'get_col')
                || !method_exists($wpdb, 'prepare')) {
                return [];
            }
            $prefix = (string) ($wpdb->prefix ?? 'wp_');
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM `{$prefix}posts` p"
                . " LEFT JOIN `{$prefix}jaam_catalog_index` i"
                . ' ON i.product_id = p.ID'
                . " WHERE p.post_type = 'product'"
                . " AND p.post_status = 'publish'"
                . ' AND (i.product_id IS NULL OR i.index_version <> %d)'
                . ' ORDER BY p.ID ASC LIMIT %d',
                IndexSchema::INDEX_VERSION,
                max(1, $cap)
            ));
            return array_map('intval', (array) $ids);
        };
    }
}
