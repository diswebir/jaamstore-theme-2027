<?php
namespace JaamStore\Catalog;
final class CollectionQuery
{
    const FACETS = ['brand', 'storage', 'ram'];
    static function boot()
    {
        add_filter('posts_clauses', [self::class, 'clauses'], 20, 2);
        add_action(
            'woocommerce_product_query',
            function ($query) {
                if (is_admin() || !$query->is_main_query()) {
                    return;
                }
                $params = wp_unslash($_GET);
                if (isset($params['orderby']) && !isset($params['sort'])) {
                    $params['sort'] = 'native';
                }
                $args = self::filters($params, $query->get('meta_query') ?: []);
                foreach ($args as $key => $value) {
                    $query->set($key, $value);
                }
            },
            50,
        );
    }
    private static function filters(array $params, array $meta = [])
    {
        $get = fn($key) => isset($params[$key]) && is_scalar($params[$key])
            ? sanitize_text_field((string) $params[$key])
            : '';
        $q = Normalizer::normalize($get('q'));
        foreach (self::FACETS as $field) {
            $value = $get($field);
            if ($value === '') {
                continue;
            }
            $meta[] = [
                'key' => '_jaam_' . $field,
                'value' => $field === 'brand' ? Normalizer::normalize($value) : Normalizer::capacity($value),
            ];
        }
        if ($get('available') === '1') {
            $meta[] = ['key' => '_jaam_available', 'value' => '1'];
        }
        $min = Normalizer::digits($get('min'));
        $max = Normalizer::digits($get('max'));
        $range = is_numeric($min) || is_numeric($max);
        if ($range) {
            $meta['jaam_price'] = [
                'key' => '_jaam_price',
                'type' => 'NUMERIC',
                'compare' => 'BETWEEN',
                'value' => [max(1, (int) $min), is_numeric($max) ? (int) $max : PHP_INT_MAX],
            ];
        }
        return ['meta_query' => $meta, 'jaam_search' => $q, 'jaam_sort' => $get('sort') ?: 'default'];
    }
    // All words must match the same index row. Do not join postmeta once per word.
    static function clauses($sql, $query)
    {
        global $wpdb;
        $sort = $query->get('jaam_sort');
        if (!$sort) {
            return $sql;
        }
        $text = $query->get('jaam_search');
        if ($text !== '') {
            $sql[
                'join'
            ] .= " INNER JOIN {$wpdb->postmeta} jaam_text ON jaam_text.post_id={$wpdb->posts}.ID AND jaam_text.meta_key='_jaam_search_index'";
            foreach (array_unique(array_slice(explode(' ', $text), 0, 12)) as $word) {
                $sql['where'] .= $wpdb->prepare(
                    ' AND jaam_text.meta_value LIKE %s',
                    '%' . $wpdb->esc_like($word) . '%',
                );
            }
        }
        if ($sort === 'native' || $sort === 'facets') {
            return $sql;
        }
        $order = [];
        if ($sort !== 'new') {
            $byPrice = in_array($sort, ['cheap', 'expensive'], true);
            // Keep older products visible while the first rebuild is in progress.
            foreach (['can_order', $byPrice ? 'price' : 'image'] as $key) {
                $alias = 'jaam_sort_' . $key;
                $sql[
                    'join'
                ] .= " LEFT JOIN {$wpdb->postmeta} $alias ON $alias.post_id={$wpdb->posts}.ID AND $alias.meta_key='_jaam_$key'";
                $direction = $key === 'price' && $sort === 'cheap' ? 'ASC' : 'DESC';
                $order[] = "COALESCE($alias.meta_value+0,0) $direction";
            }
        }
        $order[] = "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
        $sql['orderby'] = implode(', ', $order);
        return $sql;
    }
    public static function run(array $params = [], int $page = 1, int $limit = 24, bool $facets = true)
    {
        if (!function_exists('wc_get_product_visibility_term_ids')) {
            return ['ids' => [], 'total' => 0, 'pages' => 0, 'facets' => array_fill_keys(self::FACETS, [])];
        }
        $hidden = wc_get_product_visibility_term_ids();
        $exclude = [$hidden[empty($params['q']) ? 'exclude-from-catalog' : 'exclude-from-search']];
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
            $tax[] = [
                'taxonomy' => 'product_cat',
                'field' => 'term_id',
                'terms' => [absint($params['category'])],
                'include_children' => true,
            ];
        }
        $args = self::filters($params) + [
            'post_type' => 'product',
            'post_status' => 'publish',
            'has_password' => false,
            'tax_query' => $tax,
            'fields' => 'ids',
            'paged' => max(1, $page),
            'posts_per_page' => min(250, max(1, $limit)),
        ];
        $query = new \WP_Query($args);
        return [
            'ids' => $query->posts,
            'total' => (int) $query->found_posts,
            'pages' => (int) $query->max_num_pages,
            'facets' => $facets ? self::facets($args) : [],
        ];
    }
    private static function facets($args)
    {
        global $wpdb;
        $options = array_fill_keys(self::FACETS, []);
        $args['posts_per_page'] = -1;
        $args['paged'] = 1;
        $args['orderby'] = 'none';
        $args['jaam_sort'] = 'facets';
        $args['no_found_rows'] = true;
        $collection = new \WP_Query($args);
        $ids = $collection->posts;
        foreach (array_chunk($ids, 500) as $chunk) {
            $list = implode(',', array_map('absint', $chunk));
            $rows = $wpdb->get_results(
                "SELECT DISTINCT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($list) AND meta_key IN ('_jaam_brand','_jaam_storage','_jaam_ram') AND meta_value <> ''",
            );
            foreach ($rows as $row) {
                $options[substr($row->meta_key, 6)][$row->meta_value] = $row->meta_value;
            }
        }
        foreach ($options as $key => $values) {
            sort($values, SORT_NATURAL);
            $options[$key] = $values;
        }
        return $options;
    }
}
