<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

require_once __DIR__ . '/QueryIndexReader.php';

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

    public function __construct(object $wpdb)
    {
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
        [$where, $args] = $this->where($context, $filters, $tokens, $orMode);
        [$scoreSql, $scoreArgs] = $this->scoreExpression($tokens, $orMode);
        $total = (int) $this->db->get_var($this->db->prepare(
            "SELECT COUNT(*) FROM {$this->catalog} c WHERE {$where}",
            ...$args
        ));
        $order = $this->orderBy($sort);
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT c.product_id, c.brand_key, c.price_min, c.can_order,"
            . " c.has_image, c.total_sales, c.date_created_gmt,"
            . " c.visibility, c.sku_norm, c.title_norm,"
            . " ({$scoreSql}) AS score"
            . " FROM {$this->catalog} c WHERE {$where}"
            . " ORDER BY {$order} LIMIT %d OFFSET %d",
            ...array_merge($scoreArgs, $args, [$limit, $offset])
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
            QueryInMemoryIndex::withoutGroup($filters, $facetKey),
            $tokens,
            $orMode
        );
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT f.facet_value, MAX(f.facet_label) AS facet_label,"
            . " MAX(f.numeric_value) AS numeric_value,"
            . " COUNT(DISTINCT f.product_id) AS cnt"
            . " FROM {$this->facets} f"
            . " JOIN {$this->catalog} c ON c.product_id = f.product_id"
            . " WHERE f.facet_key = %s AND {$where}"
            . " GROUP BY f.facet_value",
            ...array_merge([$facetKey], $args)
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
        $brands = $this->facetCounts('search', $filters, $tokens, $orMode, 'brand');
        $categories = $this->facetCounts('search', $filters, $tokens, $orMode, 'category');
        $top = static function (array $rows): array {
            usort($rows, static fn (array $a, array $b): int =>
                $b['count'] <=> $a['count']);
            return array_slice($rows, 0, 5);
        };
        return [
            'brands' => array_map(static fn (array $r): array => [
                'key' => $r['facet_value'], 'label' => $r['facet_label'],
                'count' => $r['count'],
            ], $top($brands)),
            'categories' => array_map(static fn (array $r): array => [
                'id' => (int) $r['facet_value'], 'label' => $r['facet_label'],
                'count' => $r['count'],
            ], $top($categories)),
        ];
    }

    /**
     * WHERE clause + args for context, filters and search tokens.
     *
     * @param array<string, mixed> $filters
     * @param list<string> $tokens
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(
        string $context,
        array $filters,
        array $tokens,
        bool $orMode
    ): array {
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
        if ([] !== $tokens) {
            $tokenClauses = [];
            foreach ($tokens as $token) {
                $tokenClauses[] = $this->tokenMatchClause();
                array_push($args, ...$this->tokenMatchArgs($token));
            }
            $clauses[] = '(' . implode($orMode ? ' OR ' : ' AND ', $tokenClauses) . ')';
        }
        return [implode(' AND ', $clauses), $args];
    }

    /** One query token matches exact, title-prefix, or SKU-prefix. */
    private function tokenMatchClause(): string
    {
        return "(EXISTS (SELECT 1 FROM {$this->tokens} t"
            . " WHERE t.product_id = c.product_id"
            . " AND (t.token = %s"
            . " OR (t.token_type = 'title' AND t.token LIKE %s)))"
            . " OR c.sku_norm LIKE %s)";
    }

    /** @return list<string> */
    private function tokenMatchArgs(string $token): array
    {
        $prefix = mb_strlen($token) >= SearchScoring::PREFIX_MIN_CHARS
            ? self::likePrefix($token) : $token;
        return [$token, $prefix, self::likePrefix($token)];
    }

    /**
     * Score expression mirroring SearchScoring::score().
     *
     * @param list<string> $tokens
     * @return array{0: string, 1: list<mixed>}
     */
    private function scoreExpression(array $tokens, bool $orMode): array
    {
        if ([] === $tokens) {
            return ['0', []];
        }
        $case = 'CASE t.token_type';
        foreach (SearchScoring::TYPE_SCORES as $type => $points) {
            $case .= " WHEN '{$type}' THEN {$points}";
        }
        $case .= ' ELSE 0 END';
        $titleHalf = intdiv(SearchScoring::TYPE_SCORES['title'], 2);
        $parts = [];
        $args = [];
        foreach ($tokens as $token) {
            $parts[] = "GREATEST(COALESCE((SELECT MAX(CASE"
                . " WHEN t.token = %s THEN {$case}"
                . " WHEN t.token_type = 'title' THEN {$titleHalf}"
                . " ELSE 0 END)"
                . " FROM {$this->tokens} t"
                . " WHERE t.product_id = c.product_id"
                . " AND (t.token = %s"
                . " OR (t.token_type = 'title' AND t.token LIKE %s))), 0),"
                . " CASE WHEN c.sku_norm LIKE %s"
                . " THEN " . SearchScoring::SKU_PREFIX . ' ELSE 0 END)';
            $prefix = mb_strlen($token) >= SearchScoring::PREFIX_MIN_CHARS
                ? self::likePrefix($token) : $token;
            array_push($args, $token, $token, $prefix, self::likePrefix($token));
        }
        $compact = implode('', $tokens);
        $phrase = implode(' ', $tokens);
        $sql = '(' . implode(' + ', $parts) . ')'
            . ' + CASE WHEN c.sku_norm = %s THEN ' . SearchScoring::SKU_EXACT
            . ' WHEN c.sku_norm LIKE %s THEN ' . SearchScoring::SKU_PREFIX
            . ' ELSE 0 END'
            . ' + CASE WHEN c.title_norm LIKE %s THEN ' . SearchScoring::PHRASE
            . ' ELSE 0 END';
        array_push(
            $args,
            $compact,
            self::likePrefix($compact),
            '%' . self::likeEscape($phrase) . '%'
        );
        if ($orMode) {
            $matched = [];
            foreach ($parts as $part) {
                $matched[] = "({$part} > 0)";
            }
            // Rebind: matched reuses the same placeholders, so the
            // per-token args are repeated in the same order.
            $tokenArgs = array_slice($args, 0, count($tokens) * 4);
            $sql .= ' - ' . SearchScoring::OR_PENALTY_PER_MISSING
                . ' * (' . count($tokens) . ' - (' . implode(' + ', $matched) . '))';
            $args = array_merge($args, $tokenArgs);
        }
        return [$sql, $args];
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

    private static function likeEscape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    private static function likePrefix(string $value): string
    {
        return self::likeEscape($value) . '%';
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
