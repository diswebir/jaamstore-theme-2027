<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/QueryIndexReader.php';
require_once __DIR__ . '/CatalogFilters.php';

/**
 * Production QueryIndexReader over builder A's three typed tables
 * (phase 3 step 1 §3.2). Every query is a prepared statement; the
 * catalog query never touches postmeta/WP_Query (§3.3), facet
 * filters are EXISTS joins on KEY facet_lookup (facet_key,
 * facet_value, product_id), token lookup rides KEY lookup (token,
 * weight, product_id), and phrase scoring runs only on the
 * token-matched candidate set (§3.7). Score constants come from
 * SearchScoring so SQL and the in-memory reader cannot drift.
 *
 * $wpdb is injected (prefix + prepare/get_results/get_var) so the
 * SQL shape is reviewable and the class stays unit-loadable.
 */
final class QuerySqlIndex implements QueryIndexReader
{
    /** @var object wpdb-like */
    private object $db;
    private string $catalog;
    private string $tokens;
    private string $facets;

    /**
     * @param bool $forceSortIndex production MySQL only: pin the
     *        price/date index-ordered walk to its composite index
     *        (FORCE INDEX) so the optimizer cannot fall back to a
     *        visibility scan + filesort on a small catalog. The
     *        SQLite harness leaves it off (no such syntax); the
     *        SQL semantics are identical either way.
     */
    public function __construct(
        object $wpdb,
        private bool $forceSortIndex = false,
    ) {
        $this->db = $wpdb;
        $prefix = (string) $wpdb->prefix;
        $this->catalog = $prefix . 'jaam_catalog_index';
        $this->tokens = $prefix . 'jaam_catalog_tokens';
        $this->facets = $prefix . 'jaam_catalog_facets';
    }

    public function candidates(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $sort,
        int $limit,
        int $offset
    ): array {
        [$where, $args] = $this->where($context, $filters);
        [$join, $joinArgs] = $this->tokenAgg($tokens, $orMode);
        [$scoreSql, $scoreArgs] = $this->scoreExpression($tokens, $orMode);
        $total = (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM {$this->catalog} c {$join} WHERE {$where}",
            ...array_merge($joinArgs, $args)
        ));
        // Fix round 2 (audit seo 1): price/date sorts without
        // search tokens ride the composite index in index order
        // (early-terminating walk + exact boundary-group segment
        // fetch) instead of SCAN + temp b-tree over the whole
        // catalog table. With tokens the candidate set is already
        // token-index driven and the sort runs on that set only.
        if ([] === $tokens
            && in_array($sort, ['price', 'price-desc', 'date'], true)) {
            return ['rows' => $this->indexOrderedPage(
                $where, $args, $filters, $sort, $limit, $offset),
                'total' => $total];
        }
        $order = $this->orderBy($sort);
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT c.product_id, c.brand_key, c.price_min, c.can_order,"
            . " c.has_image, c.total_sales, c.date_created_gmt,"
            . " c.visibility, c.sku_norm, c.title_norm,"
            . " ({$scoreSql}) AS score"
            . " FROM {$this->catalog} c {$join} WHERE {$where}"
            . " ORDER BY {$order} LIMIT %d OFFSET %d",
            ...array_merge($scoreArgs, $joinArgs, $args, [$limit, $offset])
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return ['rows' => array_map(self::castRow(...), $rows), 'total' => $total];
    }

    public function facetCounts(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode,
        string $facetKey
    ): array {
        [$where, $args] = $this->where(
            $context,
            CatalogFilters::fromArray($filters)
                ->withoutGroup($facetKey)->toArray()
        );
        [$join, $joinArgs] = $this->tokenAgg($tokens, $orMode);
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT f.facet_value, MAX(f.facet_label) AS facet_label,"
            . " MAX(f.numeric_value) AS numeric_value,"
            . " COUNT(DISTINCT f.product_id) AS cnt"
            . " FROM {$this->facets} f"
            . " JOIN {$this->catalog} c ON c.product_id = f.product_id"
            . " {$join}"
            . " WHERE f.facet_key = %s AND {$where}"
            . " GROUP BY f.facet_value",
            ...array_merge($joinArgs, [$facetKey], $args)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return array_map(static fn (array $r): array => [
            'facet_value' => (string) $r['facet_value'],
            'facet_label' => (string) $r['facet_label'],
            'numeric_value' => null === $r['numeric_value']
                ? null : (int) $r['numeric_value'],
            'count' => (int) $r['cnt'],
        ], $rows);
    }

    public function facetLabel(string $facetKey, string $facetValue): ?string
    {
        $label = $this->db->get_var($this->db->prepare(
            "SELECT facet_label FROM {$this->facets}"
            . " WHERE facet_key = %s AND facet_value = %s LIMIT 1",
            $facetKey,
            $facetValue
        ));
        return null === $label ? null : (string) $label;
    }

    public function facetLabels(array $pairs): array
    {
        if ([] === $pairs) {
            return [];
        }
        $tuples = implode(',', array_fill(0, count($pairs), '(%s,%s)'));
        $args = [];
        foreach ($pairs as [$key, $value]) {
            $args[] = $key;
            $args[] = $value;
        }
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT facet_key, facet_value, MAX(facet_label) AS facet_label"
            . " FROM {$this->facets}"
            . " WHERE (facet_key, facet_value) IN ({$tuples})"
            . ' GROUP BY facet_key, facet_value',
            ...$args
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        $out = [];
        foreach ($rows as $row) {
            $out[$row['facet_key'] . '|' . $row['facet_value']] =
                (string) $row['facet_label'];
        }
        return $out;
    }

    public function byIds(string $context, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT c.product_id, c.brand_key, c.price_min, c.can_order,"
            . " c.has_image, c.total_sales, c.date_created_gmt,"
            . " c.visibility, c.sku_norm, c.title_norm, 0 AS score"
            . " FROM {$this->catalog} c"
            . " WHERE c.visibility IN (%s, %s)"
            . " AND c.product_id IN ({$placeholders})",
            ...array_merge(self::visibilities($context), $ids)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
        return array_map(self::castRow(...), $rows);
    }

    public function suggestions(array $tokens, bool $orMode): array
    {
        $filters = QueryParams::emptyFilters();
        $matchedBrands = $this->facetCounts(
            'search', $filters, $tokens, $orMode, 'brand');
        $matchedCategories = $this->facetCounts(
            'search', $filters, $tokens, $orMode, 'category');
        $top = static function (array $rows): array {
            usort($rows, static fn (array $a, array $b): int =>
                $b['count'] <=> $a['count']);
            return array_slice($rows, 0, 5);
        };
        $matchedBrands = $top($matchedBrands);
        $matchedCategories = $top($matchedCategories);

        // Displayed counts are the governing GLOBAL visible+catalog
        // counts (one aggregate query each), brand source is the
        // real indexed brand_source (dominant per brand).
        $brandGlobal = [];
        $brandSource = [];
        if ([] !== $matchedBrands) {
            $keys = array_column($matchedBrands, 'facet_value');
            $ph = implode(',', array_fill(0, count($keys), '%s'));
            $rows = $this->db->get_results($this->db->prepare(
                "SELECT brand_key, brand_source, COUNT(*) AS cnt"
                . " FROM {$this->catalog}"
                . " WHERE brand_key IN ({$ph})"
                . " AND visibility IN ('visible', 'catalog')"
                . ' GROUP BY brand_key, brand_source',
                ...$keys
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
            $best = [];
            foreach ($rows as $row) {
                $key = (string) $row['brand_key'];
                $brandGlobal[$key] = ($brandGlobal[$key] ?? 0)
                    + (int) $row['cnt'];
                $source = $row['brand_source'] ?? null;
                if (is_string($source) && '' !== $source
                    && (int) $row['cnt'] > ($best[$key] ?? -1)) {
                    $best[$key] = (int) $row['cnt'];
                    $brandSource[$key] = $source;
                }
            }
        }
        $categoryGlobal = [];
        if ([] !== $matchedCategories) {
            $ids = array_column($matchedCategories, 'facet_value');
            $ph = implode(',', array_fill(0, count($ids), '%s'));
            $rows = $this->db->get_results($this->db->prepare(
                "SELECT f.facet_value, COUNT(DISTINCT f.product_id) AS cnt"
                . " FROM {$this->facets} f"
                . " JOIN {$this->catalog} c ON c.product_id = f.product_id"
                . " WHERE f.facet_key = 'category'"
                . " AND f.facet_value IN ({$ph})"
                . " AND c.visibility IN ('visible', 'catalog')"
                . ' GROUP BY f.facet_value',
                ...$ids
            ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
            foreach ($rows as $row) {
                $categoryGlobal[(string) $row['facet_value']] =
                    (int) $row['cnt'];
            }
        }
        return [
            'brands' => array_map(static fn (array $r): array => [
                'key' => $r['facet_value'], 'label' => $r['facet_label'],
                'count' => $brandGlobal[$r['facet_value']] ?? 0,
                'source' => $brandSource[$r['facet_value']] ?? null,
            ], $matchedBrands),
            'categories' => array_map(static fn (array $r): array => [
                'id' => (int) $r['facet_value'], 'label' => $r['facet_label'],
                'count' => $categoryGlobal[$r['facet_value']] ?? 0,
            ], $matchedCategories),
        ];
    }

    /**
     * WHERE clause + args for context and filters. Search
     * tokens ride the tokenAgg() JOIN instead (fix round 1:
     * index-driven candidates, no correlated EXISTS per row).
     *
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(string $context, array $filters): array {
        $clauses = ['c.visibility IN (%s, %s)'];
        $args = self::visibilities($context);
        $facetExists = function (string $key, array $values) use (&$clauses, &$args): void {
            if ([] === $values) {
                return;
            }
            $placeholders = implode(',', array_fill(0, count($values), '%s'));
            $clauses[] = "EXISTS (SELECT 1 FROM {$this->facets} f"
                . " WHERE f.product_id = c.product_id AND f.facet_key = %s"
                . " AND f.facet_value IN ({$placeholders}))";
            $args[] = $key;
            foreach ($values as $value) {
                $args[] = (string) $value;
            }
        };
        $facetExists('brand', $filters['brand']);
        if (null !== $filters['category_id']) {
            $facetExists('category', [(string) $filters['category_id']]);
        }
        $facetExists('storage', $filters['storage']);
        $facetExists('ram', $filters['ram']);
        $facetExists('color', $filters['color']);
        foreach ($filters['attrs'] as $slug => $values) {
            $facetExists('attr:' . $slug, $values);
        }
        if ($filters['inquiry']) {
            $facetExists('inquiry', ['1']);
        }
        // NULL price (inquiry) never enters a range: comparisons
        // against NULL are not true, exactly the §3.3 rule.
        if (null !== $filters['min_price']) {
            $clauses[] = 'c.price_min >= %d';
            $args[] = $filters['min_price'];
        }
        if (null !== $filters['max_price']) {
            $clauses[] = 'c.price_min <= %d';
            $args[] = $filters['max_price'];
        }
        if ($filters['in_stock']) {
            $clauses[] = 'c.can_order = 1';
        }
        return [implode(' AND ', $clauses), $args];
    }

    /**
     * Index-driven token candidate aggregate (fix round 1).
     *
     * The old shape scanned the whole catalog table with a
     * correlated EXISTS + score subquery per token per row; the
     * lookup(token, weight, product_id) index never drove
     * candidate selection (EXPLAIN: SCAN c). Now each query
     * token is one grouped lookup-index range (exact token OR
     * title-prefix), UNION ALLed and aggregated per product:
     * token_score = sum of per-token best, matched = distinct
     * query tokens hit. AND keeps matched = N, OR keeps
     * matched >= 1; a whole-query SKU hit (SearchScoring::
     * skuHit, sku index range) satisfies either mode.
     *
     * @param list<string> $tokens
     * @return array{0: string, 1: list<mixed>} JOIN sql + args
     */
    private function tokenAgg(array $tokens, bool $orMode): array
    {
        if ([] === $tokens) {
            return ['', []];
        }
        $case = 'CASE token_type';
        foreach (SearchScoring::TYPE_SCORES as $type => $points) {
            $case .= " WHEN '{$type}' THEN {$points}";
        }
        $case .= ' ELSE 0 END';
        $titleHalf = intdiv(SearchScoring::TYPE_SCORES['title'], 2);
        $parts = [];
        $args = [];
        foreach ($tokens as $i => $token) {
            // Exact branch: lookup-index equality range.
            $parts[] = "SELECT product_id, {$i} AS qi,"
                . " MAX({$case}) AS best, 0 AS sku_hit"
                . " FROM {$this->tokens} WHERE token = %s"
                . ' GROUP BY product_id';
            $args[] = $token;
            // Title-prefix branch (separate UNION arm so each
            // arm is its own index range, never an OR scan):
            // title tokens starting with the query token score
            // half; exact title rows already counted above and
            // MAX in the aggregate keeps the better score.
            if (mb_strlen($token) >= SearchScoring::PREFIX_MIN_CHARS) {
                // Prefix as an index range (token >= x AND
                // token < upper(x)): LIKE 'x%' cannot use the
                // lookup index under case-insensitive collation
                // in every engine (SQLite EXPLAIN: SCAN).
                $parts[] = "SELECT product_id, {$i} AS qi,"
                    . " {$titleHalf} AS best, 0 AS sku_hit"
                    . " FROM {$this->tokens}"
                    . " WHERE token >= %s AND token < %s"
                    . " AND token_type = 'title'"
                    . ' GROUP BY product_id';
                array_push($args, $token, self::prefixUpper($token));
            }
        }
        $compact = implode('', $tokens);
        if (mb_strlen($compact) >= 4
            && 1 === preg_match('/\p{N}/u', $compact)) {
            $parts[] = 'SELECT product_id, -1 AS qi, 0 AS best,'
                . " 1 AS sku_hit FROM {$this->catalog}"
                . ' WHERE sku_norm >= %s AND sku_norm < %s';
            array_push($args, $compact, self::prefixUpper($compact));
        }
        $having = $orMode
            ? 'COUNT(DISTINCT CASE WHEN qi >= 0 THEN qi END) >= 1'
                . ' OR MAX(sku_hit) = 1'
            : 'COUNT(DISTINCT CASE WHEN qi >= 0 THEN qi END) = %d'
                . ' OR MAX(sku_hit) = 1';
        if (!$orMode) {
            $args[] = count($tokens);
        }
        // Inner aggregate collapses exact+prefix arms of one
        // query token to their MAX before summing per product.
        $join = 'JOIN (SELECT product_id, SUM(best) AS token_score,'
            . ' COUNT(DISTINCT CASE WHEN qi >= 0 THEN qi END) AS matched,'
            . ' MAX(sku_hit) AS sku_hit FROM ('
            . 'SELECT product_id, qi, MAX(best) AS best,'
            . ' MAX(sku_hit) AS sku_hit FROM ('
            . implode(' UNION ALL ', $parts)
            . ') arms GROUP BY product_id, qi'
            . ") u GROUP BY product_id HAVING {$having}) m"
            . ' ON m.product_id = c.product_id';
        return [$join, $args];
    }

    /**
     * Score expression mirroring SearchScoring::score(): the
     * aggregate's token_score + whole-query SKU bonus + phrase,
     * minus the OR penalty for unmatched tokens (a SKU hit
     * matches every token, so it never pays the penalty).
     *
     * @param list<string> $tokens
     * @return array{0: string, 1: list<mixed>}
     */
    private function scoreExpression(array $tokens, bool $orMode): array
    {
        if ([] === $tokens) {
            return ['0', []];
        }
        $compact = implode('', $tokens);
        $phrase = implode(' ', $tokens);
        $sql = 'COALESCE(m.token_score, 0)'
            . ' + CASE WHEN m.sku_hit = 1 AND c.sku_norm = %s THEN '
            . SearchScoring::SKU_EXACT
            . ' WHEN m.sku_hit = 1 THEN ' . SearchScoring::SKU_PREFIX
            . ' ELSE 0 END'
            . ' + CASE WHEN c.title_norm LIKE %s THEN '
            . SearchScoring::PHRASE . ' ELSE 0 END';
        $args = [$compact, '%' . self::likeEscape($phrase) . '%'];
        if ($orMode) {
            $sql .= ' - ' . SearchScoring::OR_PENALTY_PER_MISSING
                . ' * (CASE WHEN m.sku_hit = 1 THEN 0 ELSE '
                . count($tokens) . ' - m.matched END)';
        }
        return [$sql, $args];
    }

    /**
     * Index-ordered price/date page (fix round 2, audit seo 1).
     *
     * The governing order (§3.5 + §3.2 tie-breaker) is price,
     * can_order DESC, has_image DESC, date DESC, id ASC — no
     * single existing composite index carries that exact column
     * order, so a plain ORDER BY scans + temp-b-trees the whole
     * table. Instead: walk the sort index in ITS order with an
     * early-terminating LIMIT (need+1 rows), then resolve only
     * the boundary group (rows sharing the last needed price /
     * date, where index order and semantic order can differ)
     * with segment fetches keyed (group, can_order, has_image)
     * in semantic segment order. Rows before the boundary group
     * are complete by construction (index order visits every
     * earlier group first) and are sorted exactly in PHP; the
     * boundary top-k is exact because segments partition the
     * group in semantic order and each segment query orders by
     * the remaining tie-break columns. NULL prices (inquiry)
     * form the tail segment set, fetched the same bounded way
     * instead of materializing every inquiry row. No query here
     * scans the base table: phase 1 is an index walk with LIMIT,
     * segments are index equality ranges.
     *
     * @param list<mixed> $args
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    private function indexOrderedPage(
        string $where,
        array $args,
        array $filters,
        string $sort,
        int $limit,
        int $offset
    ): array {
        $need = $offset + $limit;
        if ($need <= 0) {
            return [];
        }
        $cols = 'c.product_id, c.brand_key, c.price_min, c.can_order,'
            . ' c.has_image, c.total_sales, c.date_created_gmt,'
            . ' c.visibility, c.sku_norm, c.title_norm, 0 AS score';
        $index = match ($sort) {
            'price' => 'price_order',
            'price-desc' => 'price_desc_order',
            default => 'created_order',
        };
        $hint = $this->forceSortIndex ? " FORCE INDEX ({$index})" : '';
        $walkOrder = match ($sort) {
            'price' => 'c.price_min ASC, c.can_order ASC, c.product_id ASC',
            'price-desc' => 'c.price_min DESC, c.can_order ASC,'
                . ' c.product_id ASC',
            default => 'c.date_created_gmt DESC, c.product_id DESC',
        };
        $pricedOnly = 'date' === $sort ? '' : ' AND c.price_min IS NOT NULL';
        $fetched = array_map(self::castRow(...), $this->db->get_results(
            $this->db->prepare(
                "SELECT {$cols} FROM {$this->catalog} c{$hint}"
                . " WHERE {$where}{$pricedOnly}"
                . " ORDER BY {$walkOrder} LIMIT %d",
                ...array_merge($args, [$need + 1])
            ),
            defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: []);

        if (count($fetched) > $need) {
            $page = array_slice($fetched, 0, $need);
            $boundary = $page[$need - 1];
            $extra = $fetched[$need];
            $sameGroup = 'date' === $sort
                ? $extra['date_created_gmt'] === $boundary['date_created_gmt']
                : $extra['price_min'] === $boundary['price_min'];
            if (!$sameGroup) {
                // Boundary group fully inside the walk: exact.
                return array_slice(
                    self::sortExact($page, $sort), $offset, $limit);
            }
            $before = array_values(array_filter($page,
                static fn (array $r): bool => 'date' === $sort
                    ? $r['date_created_gmt'] > $boundary['date_created_gmt']
                    : ('price' === $sort
                        ? $r['price_min'] < $boundary['price_min']
                        : $r['price_min'] > $boundary['price_min'])));
            $k = $need - count($before);
            $top = 'date' === $sort
                ? $this->segmentTop($cols, $hint, $where, $args, $filters,
                    'c.date_created_gmt = %s',
                    [$boundary['date_created_gmt']], $k,
                    'c.product_id ASC')
                : $this->segmentTop($cols, $hint, $where, $args, $filters,
                    'c.price_min = %d', [$boundary['price_min']], $k,
                    'c.date_created_gmt DESC, c.product_id ASC');
            return array_slice(
                [...self::sortExact($before, $sort), ...$top],
                $offset, $limit);
        }
        if ('date' === $sort || count($fetched) >= $need) {
            return array_slice(
                self::sortExact($fetched, $sort), $offset, $limit);
        }
        // Priced rows exhausted before the page filled: NULL-price
        // (inquiry) tail, bounded segment fetch in semantic order.
        $nullTop = $this->segmentTop($cols, $hint, $where, $args, $filters,
            'c.price_min IS NULL', [], $need - count($fetched),
            'c.date_created_gmt DESC, c.product_id ASC');
        return array_slice(
            [...self::sortExact($fetched, $sort), ...$nullTop],
            $offset, $limit);
    }

    /**
     * Top-k of one boundary/tail group in exact semantic order:
     * segments (can_order DESC, has_image DESC) partition the
     * group; each segment is an index equality range ordered by
     * the remaining tie-break columns, fetched only until k rows
     * are collected (at most 4 small queries, usually 1-2).
     *
     * @param list<mixed> $args
     * @param array<string, mixed> $filters
     * @param list<mixed> $condArgs
     * @return list<array<string, mixed>>
     */
    private function segmentTop(
        string $cols,
        string $hint,
        string $where,
        array $args,
        array $filters,
        string $condition,
        array $condArgs,
        int $k,
        string $segmentOrder
    ): array {
        $out = [];
        foreach ([1, 0] as $canOrder) {
            if (0 === $canOrder && !empty($filters['in_stock'])) {
                continue; // where() already pins can_order = 1
            }
            foreach ([1, 0] as $hasImage) {
                if ($k <= 0) {
                    return $out;
                }
                $rows = $this->db->get_results($this->db->prepare(
                    "SELECT {$cols} FROM {$this->catalog} c{$hint}"
                    . " WHERE {$where} AND {$condition}"
                    . ' AND c.can_order = %d AND c.has_image = %d'
                    . " ORDER BY {$segmentOrder} LIMIT %d",
                    ...array_merge($args, $condArgs,
                        [$canOrder, $hasImage, $k])
                ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A') ?: [];
                foreach ($rows as $row) {
                    $out[] = self::castRow($row);
                    $k--;
                }
            }
        }
        return $out;
    }

    /**
     * Exact §3.5 price/date ordering for the bounded row set the
     * index walk returns (score is 0: this path runs token-free).
     * Mirrors QueryInMemoryIndex::sortRows; equivalence is pinned
     * by Phase3Fix2BTest against the in-memory oracle.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function sortExact(array $rows, string $sort): array
    {
        usort($rows, static function (array $a, array $b) use ($sort): int {
            $primary = 0;
            if ('date' === $sort) {
                $primary = strcmp((string) $b['date_created_gmt'],
                    (string) $a['date_created_gmt']);
            } else {
                $pa = $a['price_min'];
                $pb = $b['price_min'];
                if (null === $pa || null === $pb) {
                    $primary = (null === $pa) <=> (null === $pb);
                } else {
                    $primary = 'price' === $sort ? $pa <=> $pb : $pb <=> $pa;
                    if (0 === $primary) {
                        $primary = (int) $b['can_order']
                            <=> (int) $a['can_order'];
                    }
                }
            }
            return 0 !== $primary ? $primary
                : SearchScoring::tieBreak($a, $b);
        });
        return $rows;
    }

    /** ORDER BY per §3.5, always ending in the §3.2 tie-breaker. */
    private function orderBy(string $sort): string
    {
        $tie = 'score DESC, c.can_order DESC, c.has_image DESC,'
            . ' c.date_created_gmt DESC, c.product_id ASC';
        return match ($sort) {
            'date' => "c.date_created_gmt DESC, {$tie}",
            'price' => '(c.price_min IS NULL) ASC, c.price_min ASC,'
                . " c.can_order DESC, {$tie}",
            'price-desc' => '(c.price_min IS NULL) ASC, c.price_min DESC,'
                . " c.can_order DESC, {$tie}",
            'popularity' => 'c.can_order DESC, c.has_image DESC,'
                . " c.total_sales DESC, c.date_created_gmt DESC, {$tie}",
            default => $tie, // relevance
        };
    }

    /** @return array{0: string, 1: string} */
    private static function visibilities(string $context): array
    {
        return 'search' === $context
            ? ['visible', 'search'] : ['visible', 'catalog'];
    }

    /**
     * Exclusive upper bound for a prefix range: last codepoint
     * incremented. Every string with the prefix lies in
     * [prefix, upper); no other string does (UTF-8 byte order
     * is codepoint order; normalized tokens are letters/digits).
     */
    private static function prefixUpper(string $prefix): string
    {
        $last = mb_substr($prefix, -1, 1, 'UTF-8');
        $head = mb_substr($prefix, 0, -1, 'UTF-8');
        return $head . mb_chr(mb_ord($last, 'UTF-8') + 1, 'UTF-8');
    }

    private static function likeEscape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }


    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function castRow(array $row): array
    {
        return [
            'product_id' => (int) $row['product_id'],
            'brand_key' => $row['brand_key'] ?? null,
            'price_min' => null === $row['price_min'] ? null : (int) $row['price_min'],
            'can_order' => (int) $row['can_order'],
            'has_image' => (int) $row['has_image'],
            'total_sales' => (int) $row['total_sales'],
            'date_created_gmt' => (string) $row['date_created_gmt'],
            'visibility' => (string) $row['visibility'],
            'sku_norm' => $row['sku_norm'] ?? null,
            'title_norm' => (string) $row['title_norm'],
            'score' => (int) $row['score'],
        ];
    }
}
