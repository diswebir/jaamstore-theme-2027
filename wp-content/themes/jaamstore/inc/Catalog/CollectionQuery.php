<?php
namespace JaamStore\Catalog;

final class CollectionQuery
{
    const FACETS = ['brand', 'storage', 'ram'];

    public static function boot(): void
    {
        foreach (['clean_post_cache', 'clean_term_cache', 'set_object_terms', 'jaam_index_written'] as $hook) {
            add_action($hook, static function () {
                if (!wp_using_ext_object_cache()) delete_transient('jaam_counts');
            }, 10, 0);
        }
        add_filter('posts_clauses', [self::class, 'clauses'], 20, 2);
        add_action(
            'woocommerce_product_query',
            static function ($query) {
                if (is_admin() || !$query->is_main_query()) {
                    return;
                }
                $params = wp_unslash($_GET);
                $query->set('posts_per_page', Storefront::limit());
                $query->set('has_password',false);
                $extra = Storefront::tax($params);
                if ($extra) {
                    $tax = $query->get('tax_query') ?: [];
                    $query->set('tax_query', $tax ? [$tax,$extra] : [$extra]);
                }
                $args = self::filters($params, $query->get('meta_query') ?: []);
                // The archive switch requires a positive price on the same in-stock offer.
                if (($params['available'] ?? '') === '1') $args['jaam_offers']['min'] ??= 1;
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
            'jaam_brand' => $brand,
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
        $prefix = $wpdb->prefix . 'jaam_';
        $sql['join'] .= " LEFT JOIN {$prefix}catalog jc ON jc.post_id={$wpdb->posts}.ID";
        $brand = $query->get('jaam_brand');
        if ($brand !== '') $sql['where'] .= $wpdb->prepare(' AND jc.brand=%s', $brand);
        foreach ($query->get('jaam_search') ?: [] as $token) {
            $predicate = preg_match('/^(?:[asx] )?[0-9]+$/D', $token)
                ? $wpdb->prepare('token=%s', $token)
                : $wpdb->prepare('token LIKE %s', $wpdb->esc_like($token) . '%');
            $sql['where'] .= " AND EXISTS (SELECT 1 FROM {$prefix}tokens jt WHERE jt.post_id={$wpdb->posts}.ID AND jt.revision=jc.revision AND $predicate)";
        }
        $offers = $query->get('jaam_offers');
        $priceSort = in_array($sort, ['cheap', 'expensive'], true);
        if ($offers) {
            $where = OfferIndex::conditions($offers);
            // Group before joining so multiple matching variations never duplicate a product.
            $sql['join'] .= " INNER JOIN (
                SELECT offer.post_id, offer.revision, MIN(CASE WHEN offer.available=1 THEN NULLIF(offer.amount,0) END) AS amount
                FROM {$prefix}offers offer WHERE $where GROUP BY offer.post_id, offer.revision
            ) jo ON jo.revision=jc.revision AND jo.post_id={$wpdb->posts}.ID";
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
                $order[] = "COALESCE(jc.$key,0) $direction";
            }
        }
        $order[] = "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
        $sql['orderby'] = implode(', ', $order);
        return $sql;
    }

    public static function run(array $params = [], int $page = 1, int $limit = 24, bool $facets = true, bool $extraFacets = false): array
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
        if ($extra = Storefront::tax($params)) $tax[] = $extra;
        $args = $filters + [
            'post_type' => 'product',
            'post_status' => 'publish',
            'has_password' => false,
            'tax_query' => $tax,
            'jaam_attributes' => $extraFacets ? Storefront::attributes() : [],
            'fields' => 'ids',
            'paged' => max(1, $page),
            'posts_per_page' => min(250, max(1, $limit)),
        ];
        $context = [wp_cache_get_last_changed('posts'), wp_cache_get_last_changed('terms'),
            get_current_user_id(), get_locale(), get_option('woocommerce_hide_out_of_stock_items')];
        $key = hash('sha256', serialize([$args, $context, $facets]));
        // Keep the database fallback bounded: one hot anonymous collection per site.
        $fallback = !wp_using_ext_object_cache() && !get_current_user_id() && !$filters['jaam_search'] && $page === 1;
        if ($fallback) {
            $key = hash('sha256', serialize([$args, array_slice($context, 2), $facets]));
            $hot = get_transient('jaam_counts');
            if (($hot['key'] ?? '') === $key) return $hot['result'];
        }
        $cached = $fallback ? false : wp_cache_get($key, 'jaam_counts');
        if ($cached !== false) return $cached;
        $query = new \WP_Query($args);
        // WP skips FOUND_ROWS on an empty page beyond the last result.
        $counts = $page > 1 && !$query->posts ? new \WP_Query(array_replace($args, ['paged' => 1])) : $query;
        $result = [
            'ids' => array_map('intval', $query->posts),
            'total' => (int) $counts->found_posts,
            'pages' => (int) $counts->max_num_pages,
            'facets' => $facets ? ($counts->found_posts ? self::facets($args) : $empty) : [],
        ];
        if (!isset($GLOBALS['wpdb']->last_error) || !$GLOBALS['wpdb']->last_error) {
            if (!$fallback) wp_cache_set($key, $result, 'jaam_counts', 300);
            if ($fallback) set_transient('jaam_counts', compact('key','result'), 300);
        }
        return $result;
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
                "SELECT DISTINCT brand.brand, offer.storage, offer.ram
                FROM ({$query->request}) matches_jaam
                INNER JOIN {$wpdb->prefix}jaam_offers offer ON offer.post_id=matches_jaam.ID
                LEFT JOIN {$wpdb->prefix}jaam_catalog brand ON brand.post_id=matches_jaam.ID
                WHERE offer.revision=brand.revision AND $where",
                ARRAY_A,
            );
            foreach ($rows as $row) {
                foreach ($row as $key => $value) {
                    if ($value !== null && $value !== '') {
                        $options[$key][$value] = $value;
                    }
                }
            }
            // Scope optional Woo attributes to the same visible parents, not all terms on the site.
            $taxonomies = $query->get('jaam_attributes');
            if ($taxonomies) {
                $placeholders = implode(',',array_fill(0,count($taxonomies),'%s'));
                $allowed = $wpdb->prepare("tt.taxonomy IN ($placeholders)",array_values($taxonomies));
                $terms = $wpdb->get_results("SELECT DISTINCT tt.taxonomy,tt.term_id
                    FROM ({$query->request}) matched
                    JOIN {$wpdb->term_relationships} tr ON tr.object_id=matched.ID
                    JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id
                    WHERE $allowed");
                foreach ($terms as $term) $options['attr_'.$term->taxonomy][] = (int)$term->term_id;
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
