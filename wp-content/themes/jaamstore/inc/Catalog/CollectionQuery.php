<?php
namespace JaamStore\Catalog;

final class CollectionQuery {
    private const SORTS = ['default','new','cheap','expensive'];

    public static function register(): void {
        add_action('woocommerce_product_query',static function ($query) {
            if (is_admin() || !$query->is_main_query()) { return; }
            $params = self::params(wp_unslash($_GET));
            $query->set('jaam_filters',$params);
            if ($params['category'] !== '') {
                $tax = $query->get('tax_query') ?: [];
                $tax[] = self::category($params['category']);
                $query->set('tax_query',$tax);
            }
        },30);
        add_filter('posts_clauses',[self::class,'clauses'],999,2);
        add_action('rest_api_init',static function () {
            register_rest_route('jaamstore/v1','/catalog',[
                'methods'=>'GET','permission_callback'=>'__return_true',
                'callback'=>static fn($request)=>rest_ensure_response(self::run($request->get_query_params())),
            ]);
        });
    }

    private static function params(array $input): array {
        $params = [];
        foreach (['category','q','brand','storage','ram','min','max','available','sort','limit','page','slug'] as $key) {
            $raw = $input[$key] ?? '';
            $params[$key] = is_scalar($raw) ? sanitize_text_field((string)$raw) : '';
        }
        $params['q'] = Normalizer::search(wp_html_excerpt($params['q'],120,''));
        foreach (['min','max','limit','page'] as $key) {
            $params[$key] = max(0,(int)str_replace([',','٬'],'',Normalizer::latin($params[$key])));
        }
        foreach (['storage','ram'] as $key) {
            $params[$key] = Normalizer::capacities($params[$key])[0] ?? 0;
        }
        // Legacy reference URLs use storage=1 for a terabyte. Internally capacities are GB.
        if (is_scalar($input['storage'] ?? '') && Normalizer::latin((string)($input['storage'] ?? '')) === '1') { $params['storage'] = 1024; }
        $params['limit'] = min(24,$params['limit'] ?: 24);
        $params['page'] = min(1000000,max(1,$params['page']));
        if (!in_array($params['sort'],self::SORTS,true)) { $params['sort'] = 'default'; }
        return $params;
    }

    private static function category(string $category): array {
        $byId = ctype_digit($category);
        return ['taxonomy'=>'product_cat','field'=>$byId ? 'term_id' : 'slug',
            'terms'=>[$byId ? (int)$category : sanitize_title($category)],'include_children'=>true];
    }

    // Only our catalog queries use these indexed post IDs. Each field has one row per product.
    public static function clauses(array $sql,\WP_Query $query): array {
        global $wpdb;
        $p = $query->get('jaam_filters');
        if (!is_array($p)) { return $sql; }
        $joined = [];
        $column = static function (string $name) use (&$joined,&$sql,$wpdb): string {
            // Names are constants from this method, never request values.
            $alias = 'jaam_'.$name;
            if (!isset($joined[$name])) {
                $sql['join'] .= " LEFT JOIN {$wpdb->postmeta} $alias ON ($alias.post_id = {$wpdb->posts}.ID AND $alias.meta_key = '_$alias')";
                $joined[$name] = true;
            }
            return "$alias.meta_value";
        };
        if ($p['slug'] !== '') {
            $sql['where'] .= $wpdb->prepare(" AND {$wpdb->posts}.post_name = %s",sanitize_title($p['slug']));
        }
        if ($p['q'] !== '') {
            $index = $column('search_index');
            $words = explode(' ',$p['q']);
            foreach (array_unique($words) as $i=>$word) {
                // Match series and model together so 'a56' cannot match an unrelated 's56'.
                if (in_array($word,['a','s','x'],true) && ctype_digit($words[$i+1] ?? '')) {
                    $word .= $words[$i+1];
                }
                $sql['where'] .= $wpdb->prepare(" AND REPLACE($index,' ','') LIKE %s",'%'.$wpdb->esc_like($word).'%');
            }
        }
        if ($query->get('jaam_facets')) { return $sql; }
        if ($p['brand'] !== '') { $sql['where'] .= $wpdb->prepare(' AND '.$column('brand').' = %s',$p['brand']); }
        foreach (['storage','ram'] as $name) {
            if (!$p[$name]) { continue; }
            // Exact matches in a comma-separated list, including the first and last value.
            $field = $column($name);
            $gb = (string)$p[$name];
            $sql['where'] .= $wpdb->prepare(
                " AND ($field = %s OR $field LIKE %s OR $field LIKE %s OR $field LIKE %s)",
                $gb, "$gb,%", "%,$gb", "%,$gb,%"
            );
        }
        if ($p['available'] === '1' || $p['min'] || $p['max']) { $sql['where'] .= ' AND '.$column('can_order')." = '1'"; }
        foreach (['min'=>'>=','max'=>'<='] as $key=>$op) {
            if ($p[$key]) { $sql['where'] .= $wpdb->prepare(' AND CAST('.$column('price')." AS UNSIGNED) $op %d",$p[$key]); }
        }
        $order = match ($p['sort']) {
            'new'=>'',
            'cheap','expensive'=>$column('can_order').' DESC, CAST('.$column('price').' AS UNSIGNED) '.($p['sort'] === 'cheap' ? 'ASC' : 'DESC').', ',
            default=>$column('rank').' DESC, ',
        };
        $sql['orderby'] = $order."{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
        return $sql;
    }

    private static function facets(array $args): array {
        global $wpdb;
        // Facets follow the category and search, before the user's individual selections.
        // Ask WordPress to build the visibility/category subquery, without fetching
        // every matching post ID into PHP or issuing a query per batch of IDs.
        $scope = new \WP_Query();
        $skip = static fn($posts,$query)=>$query === $scope ? [] : $posts;
        add_filter('posts_pre_query',$skip,10,2);
        try {
            $scope->query(['fields'=>'ids','posts_per_page'=>-1,'no_found_rows'=>true,
                'cache_results'=>false,'orderby'=>'none','jaam_facets'=>true]+$args);
        } finally {
            remove_filter('posts_pre_query',$skip,10);
        }
        $sets = ['brands'=>[],'storage'=>[],'ram'=>[]];
        $rows = $wpdb->get_results("SELECT DISTINCT meta_key,meta_value FROM {$wpdb->postmeta}
            WHERE meta_key IN ('_jaam_brand','_jaam_storage','_jaam_ram') AND meta_value <> ''
            AND post_id IN ({$scope->request})");
        foreach ($rows as $row) {
            $key = substr($row->meta_key,6);
            if ($key === 'brand') { $sets['brands'][$row->meta_value] = $row->meta_value; continue; }
            foreach (explode(',',$row->meta_value) as $value) { $sets[$key][$value] = $value; }
        }
        sort($sets['brands'],SORT_STRING);
        sort($sets['storage'],SORT_NUMERIC);
        sort($sets['ram'],SORT_NUMERIC);
        return $sets;
    }

    public static function run(array $input): array {
        $p = self::params($input);
        $empty = ['products'=>[],'total'=>0,'page'=>1,'pages'=>1,'brands'=>[],'storage'=>[],'ram'=>[]];
        if (!function_exists('wc_get_product')) { return $empty; }
        $visibility = wc_get_product_visibility_term_ids();
        $exclude = [$visibility[$p['q'] !== '' ? 'exclude-from-search' : 'exclude-from-catalog']];
        if (get_option('woocommerce_hide_out_of_stock_items') === 'yes') { $exclude[] = $visibility['outofstock']; }
        $tax = [['taxonomy'=>'product_visibility','field'=>'term_taxonomy_id','terms'=>array_filter($exclude),'operator'=>'NOT IN']];
        if ($p['category'] !== '') { $tax[] = self::category($p['category']); }
        $args = ['post_type'=>'product','post_status'=>'publish','has_password'=>false,'tax_query'=>$tax,
            'ignore_sticky_posts'=>true,'jaam_filters'=>$p,'posts_per_page'=>$p['limit']];
        $query = new \WP_Query(['paged'=>$p['page']]+$args);
        if (!$query->posts && $p['page'] > 1) {
            $query = new \WP_Query(['paged'=>1]+$args);
            $p['page'] = max(1,$query->max_num_pages);
            if ($p['page'] > 1) { $query = new \WP_Query(['paged'=>$p['page']]+$args); }
        }
        $products = [];
        foreach ($query->posts as $post) {
            $product = wc_get_product($post->ID);
            if (!$product) { continue; }
            $data = ProductAdapter::card($product);
            $products[] = array_intersect_key($data,array_flip(['id','name','title','slug','url','caption','image','imageIsOriginal',
                'brand','storage','ram','colors','price','inStock','canOrder','mode']));
        }
        return ['products'=>$products,'page'=>$p['page'],'pages'=>max(1,(int)$query->max_num_pages),'total'=>(int)$query->found_posts]+self::facets($args);
    }
}
