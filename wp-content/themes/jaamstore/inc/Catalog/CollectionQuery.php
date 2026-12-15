<?php
namespace JaamStore\Catalog;

final class CollectionQuery
{
    const FACETS = ['brand', 'storage', 'ram'];

    public static function boot(): void
    {
        add_filter('posts_clauses', [self::class, 'clauses'], 20, 2);
        add_action(
            'woocommerce_product_query',
            static function ($query) {
                if (is_admin() || !$query->is_main_query()) {
                    return;
                }
                $params = wp_unslash($_GET);
                $args = self::filters($params, $query->get('meta_query') ?: []);
                if (isset($params['orderby']) && !isset($params['sort'])) {
                    $args['jaam_sort'] = 'native';
                }
                if (!empty($params['category'])) {
                    $tax = $query->get('tax_query') ?: [];
                    if (strtoupper($tax['relation'] ?? 'AND') === 'OR') $tax = [$tax];
                    $tax[] = self::category($params['category']);
                    $query->set('tax_query', $tax);
                }
                foreach ($args as $key => $value) {
                    $query->set($key, $value);
                }
            },
            50,
        );
    }

    private static function category($raw): array
    {
        $value = is_scalar($raw) ? Normalizer::digits($raw) : '';
        $numeric = ctype_digit($value);
        if ($value === '' || (!$numeric && sanitize_title($value) === '')) {
            return ['taxonomy'=>'product_cat','field'=>'term_id','terms'=>[]];
        }
        return [
            'taxonomy' => 'product_cat',
            'field' => $numeric ? 'term_id' : 'slug',
            'terms' => [$numeric ? absint($value) : sanitize_title($value)],
            'include_children' => true,
        ];
    }

    private static function filters(array $params, array $meta = []): array
    {
        $get = static fn($key) => isset($params[$key]) && is_scalar($params[$key])
            ? sanitize_text_field((string) $params[$key])
            : '';
        $sort = $get('sort');
        if (!in_array($sort, ['new', 'cheap', 'expensive'], true)) {
            $sort = 'default';
        }
        $offers = [];
        $brand = Normalizer::normalize($get('brand'));
        if ($brand !== '') {
            if (strtoupper($meta['relation'] ?? 'AND') === 'OR') $meta = [$meta];
            $meta[] = ['key' => '_jaam_brand', 'value' => $brand];
        }
        foreach (['storage', 'ram'] as $key) {
            $capacity = Normalizer::capacity($get($key));
            if ($capacity !== '') {
                $offers[$key] = $capacity;
            }
        }
        if (Normalizer::digits($get('available')) === '1') {
            $offers['available'] = '1';
        }
        foreach (['min', 'max'] as $key) {
            $amount = Normalizer::amount($get($key));
            if ($amount !== null) {
                $offers[$key] = $amount;
            }
        }
        if ($offers && get_option('woocommerce_hide_out_of_stock_items') === 'yes') {
            $offers['available'] = '1';
        }
        return [
            'meta_query' => $meta,
            'jaam_search' => Normalizer::tokens(wp_html_excerpt($get('q'), 120)),
            'jaam_sort' => $sort,
            'jaam_offers' => $offers,
        ];
    }

    public static function clauses($sql, $query)
    {
        global $wpdb;
        $sort = $query->get('jaam_sort');
        if (!$sort) {
            return $sql;
        }
        $tokens = $query->get('jaam_search');
        if ($tokens) {
            $sql[
                'join'
            ] .= " INNER JOIN {$wpdb->postmeta} jt ON jt.post_id={$wpdb->posts}.ID AND jt.meta_key='_jaam_search_index'";
            foreach ($tokens as $token) {
                // Pad numeric tokens to keep A56 distinct from A560 or an unrelated 256 GB option.
                if (preg_match('/^(?:[asx] )?\\d+$/D', $token)) {
                    $sql['where'] .= $wpdb->prepare(
                        " AND CONCAT(' ',jt.meta_value,' ') LIKE %s",
                        '% ' . $token . ' %',
                    );
                } else {
                    $sql['where'] .= $wpdb->prepare(
                        ' AND jt.meta_value LIKE %s',
                        '%' . $wpdb->esc_like($token) . '%',
                    );
                }
            }
        }
        $offers = $query->get('jaam_offers');
        $priceSort = in_array($sort, ['cheap', 'expensive'], true);
        if ($offers) {
            $where = OfferIndex::conditions($offers);
            // Group before joining so multiple matching variations never duplicate a product.
            $sql['join'] .= " INNER JOIN (
                SELECT offer.post_id, MIN(CASE WHEN SUBSTRING_INDEX(SUBSTRING_INDEX(offer.meta_value,'|',3),'|',-1)='1'
                    THEN NULLIF(CAST(SUBSTRING_INDEX(offer.meta_value,'|',-1) AS UNSIGNED),0) END) AS amount
                FROM {$wpdb->postmeta} offer WHERE $where GROUP BY offer.post_id
            ) jo ON jo.post_id={$wpdb->posts}.ID";
        }
        if ($sort === 'native' || $sort === 'facets') {
            return $sql;
        }
        $order = [];
        if ($sort !== 'new') {
            if ($offers) {
                $order[] = '(jo.amount IS NOT NULL) DESC';
            }
            foreach (['can_order', $priceSort ? 'price' : 'image'] as $key) {
                if ($offers && $key === 'can_order') {
                    continue;
                }
                $direction = $key === 'price' && $sort === 'cheap' ? 'ASC' : 'DESC';
                if ($offers && $key === 'price') {
                    $order[] = "jo.amount $direction";
                    continue;
                }
                $alias = 'jaam_sort_' . $key;
                $sql[
                    'join'
                ] .= " LEFT JOIN {$wpdb->postmeta} $alias ON $alias.post_id={$wpdb->posts}.ID AND $alias.meta_key='_jaam_$key'";
                $order[] = "COALESCE($alias.meta_value+0,0) $direction";
            }
        }
        $order[] = "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
        $sql['orderby'] = implode(', ', $order);
        return $sql;
    }

    public static function run(array $params = [], int $page = 1, int $limit = 24, bool $facets = true): array
    {
        $empty = array_fill_keys(self::FACETS, []);
        if (!function_exists('wc_get_product_visibility_term_ids')) {
            return ['ids' => [], 'total' => 0, 'pages' => 0, 'facets' => $facets ? $empty : []];
        }
        $filters = self::filters($params);
        $hidden = wc_get_product_visibility_term_ids();
        $exclude = [$hidden[$filters['jaam_search'] ? 'exclude-from-search' : 'exclude-from-catalog']];
        if (get_option('woocommerce_hide_out_of_stock_items') === 'yes') {
            $exclude[] = $hidden['outofstock'];
        }
        $tax = [
            [
                'taxonomy' => 'product_visibility',
                'field' => 'term_taxonomy_id',
                'terms' => array_filter($exclude),
                'operator' => 'NOT IN',
            ],
        ];
        if (!empty($params['category'])) {
            $tax[] = self::category($params['category']);
        }
        $args = $filters + [
            'post_type' => 'product',
            'post_status' => 'publish',
            'has_password' => false,
            'tax_query' => $tax,
            'fields' => 'ids',
            'paged' => max(1, $page),
            'posts_per_page' => min(250, max(1, $limit)),
        ];
        $query = new \WP_Query($args);
        // WP skips FOUND_ROWS on an empty page beyond the last result.
        $counts = $page > 1 && !$query->posts ? new \WP_Query(array_replace($args, ['paged' => 1])) : $query;
        return [
            'ids' => array_map('intval', $query->posts),
            'total' => (int) $counts->found_posts,
            'pages' => (int) $counts->max_num_pages,
            'facets' => $facets ? ($counts->found_posts ? self::facets($args) : $empty) : [],
        ];
    }

    private static function facets(array $args): array
    {
        global $wpdb;
        $options = array_fill_keys(self::FACETS, []);
        $offers = $args['jaam_offers'];
        if (get_option('woocommerce_hide_out_of_stock_items') === 'yes') {
            $offers['available'] = '1';
        }
        $where = OfferIndex::conditions($offers);
        // Let WP build all taxonomy/visibility predicates. Read distinct options in SQL,
        // not an unbounded PHP list of every matching ID. Restrict interception to this instance.
        $collection = new \WP_Query();
        $capture = static function ($posts, $query) use ($collection, &$options, $where, $wpdb) {
            if ($query !== $collection || $posts !== null) {
                return $posts;
            }
            $rows = $wpdb->get_results(
                "SELECT DISTINCT brand.meta_value AS brand,
                SUBSTRING_INDEX(offer.meta_value,'|',1) AS storage,
                SUBSTRING_INDEX(SUBSTRING_INDEX(offer.meta_value,'|',2),'|',-1) AS ram
                FROM ({$query->request}) matches_jaam
                INNER JOIN {$wpdb->postmeta} offer ON offer.post_id=matches_jaam.ID
                LEFT JOIN {$wpdb->postmeta} brand ON brand.post_id=matches_jaam.ID AND brand.meta_key='_jaam_brand'
                WHERE $where",
                ARRAY_A,
            );
            foreach ($rows as $row) {
                foreach ($row as $key => $value) {
                    if ($value !== null && $value !== '') {
                        $options[$key][$value] = $value;
                    }
                }
            }
            return [];
        };
        add_filter('posts_pre_query', $capture, 10, 2);
        try {
            $collection->query(
                array_replace($args, [
                    'posts_per_page' => -1,
                    'paged' => 1,
                    'orderby' => 'none',
                    'jaam_sort' => 'facets',
                    'jaam_offers' => [],
                    'no_found_rows' => true,
                    'cache_results' => false,
                ]),
            );
        } finally {
            remove_filter('posts_pre_query', $capture, 10);
        }
        foreach ($options as &$values) {
            sort($values, SORT_NATURAL);
        }
        return $options;
    }
}
