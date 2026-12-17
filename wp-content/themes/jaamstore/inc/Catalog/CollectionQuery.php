<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

/** Resolve catalog filters, facets and paginated product cards. */
final class CollectionQuery {

    private const SORTS = array( 'default', 'new', 'cheap', 'expensive' );

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action(
            'woocommerce_product_query',
            static function ( $query ) {
                if ( is_admin() || ! $query->is_main_query() ) {
                    return;
                }
                $params = self::params( wp_unslash( $_GET ) );
                $query->set( 'jaam_filters', $params );
                $query->set( 'posts_per_page', jaam_settings( 'shop' )['page_size'] );
                $tax = $query->get( 'tax_query' ) ?: array();
                foreach ( Storefront::attributes() as $key => $value ) {
                    $tax[] = array(
                        'taxonomy' => $key,
                        'field'    => 'term_id',
                        'terms'    => array( $value ),
                    );
                }
                $query->set( 'tax_query', $tax );
                if ( $params['category'] !== '' ) {
                    $tax   = $query->get( 'tax_query' ) ?: array();
                    $tax[] = self::category( $params['category'] );
                    $query->set( 'tax_query', $tax );
                }
            },
            30,
        );
        // Run after WooCommerce visibility/taxonomy constraints; never modify unrelated queries.
        add_filter( 'posts_clauses', array( self::class, 'clauses' ), 30, 2 );
        add_action(
            'rest_api_init',
            static function () {
                register_rest_route(
                    'jaamstore/v1',
                    '/catalog',
                    array(
                        'args'                => self::restArgs(),
                        'methods'             => 'GET',
                        'permission_callback' => '__return_true',
                        'callback'            => static fn( $request ) => rest_ensure_response(
                            self::run( $request->get_query_params() ) + array(
                                'categories' => \JaamStore\Navigation\MegaMenuResolver::matches(
                                    trim( (string) $request['q'] ),
                                ),
                            ),
                        ),
                    )
                );
            }
        );
    }

    /**
     * @return array<string,mixed>
     */
    private static function restArgs(): array {
        $args                       = array_fill_keys(
            array( 'q', 'category', 'slug', 'brand', 'ram', 'storage', 'min', 'max' ),
            array(
                'type'      => 'string',
                'maxLength' => 160,
            ),
        );
        $args['q']['maxLength']     = 120;
        $args['brand']['maxLength'] = 191;
        $args['available']          = array(
            'type' => 'integer',
            'enum' => array( 0, 1 ),
        );
        $args['sort']               = array(
            'type' => 'string',
            'enum' => self::SORTS,
        );
        $args['limit']              = array(
            'type'    => 'integer',
            'minimum' => 1,
            'maximum' => 24,
        );
        $args['page']               = array(
            'type'    => 'integer',
            'minimum' => 1,
            'maximum' => 1000000,
        );
        return $args;
    }

    /**
     * @param array<array-key,mixed> $input
     * @return array<string,mixed>
     */
    private static function params( array $input ): array {
        $params = array();
        foreach (
            array(
                'category',
                'q',
                'brand',
                'storage',
                'ram',
                'min',
                'max',
                'available',
                'sort',
                'limit',
                'page',
                'slug',
            )
            as $key
        ) {
            $raw            = $input[ $key ] ?? '';
            $params[ $key ] = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
        }
        $params['q'] = Normalizer::search( wp_html_excerpt( $params['q'], 120, '' ) );
        foreach ( array( 'min', 'max', 'limit', 'page' ) as $key ) {
            $params[ $key ] = max( 0, (int) str_replace( array( ',', '٬' ), '', Normalizer::latin( $params[ $key ] ) ) );
        }
        foreach ( array( 'storage', 'ram' ) as $key ) {
            $params[ $key ] = Normalizer::capacities( $params[ $key ] )[0] ?? 0;
        }
        // Legacy reference URLs use storage=1 for a terabyte. Internally capacities are GB.
        if (
            is_scalar( $input['storage'] ?? '' ) &&
            Normalizer::latin( (string) ( $input['storage'] ?? '' ) ) === '1'
        ) {
            $params['storage'] = 1024;
        }
        $params['limit'] = min( 24, $params['limit'] ?: 24 );
        $params['page']  = min( 1000000, max( 1, $params['page'] ) );
        if ( ! in_array( $params['sort'], self::SORTS, true ) ) {
            $params['sort'] = 'default';
        }
        return $params;
    }

    /**
     * @return array<string,mixed>
     */
    private static function category( string $category ): array {
        $byId = ctype_digit( $category );
        return array(
            'taxonomy'         => 'product_cat',
            'field'            => $byId ? 'term_id' : 'slug',
            'terms'            => array( $byId ? (int) $category : sanitize_title( $category ) ),
            'include_children' => true,
        );
    }

    // Only our catalog queries use these indexed post IDs. Each field has one row per product.
    /**
     * Apply catalog projections to WordPress SQL clauses.
     *
     * @param array<string,string> $sql
     * @return array<string,string>
     */
    public static function clauses( array $sql, \WP_Query $query ): array {
        global $wpdb;
        $p = $query->get( 'jaam_filters' );
        if ( ! is_array( $p ) ) {
            return $sql;
        }
        $prefix = $wpdb->prefix . 'jaam_';
        $id     = "{$wpdb->posts}.ID";
        if ( $p['slug'] !== '' ) {
            $sql['where'] .= $wpdb->prepare( " AND {$wpdb->posts}.post_name = %s", sanitize_title( $p['slug'] ) );
        }
        foreach ( IndexStore::tokens( $p['q'] ) as $word ) {
            $sql['where'] .= $wpdb->prepare(
                " AND $id IN (SELECT post_id FROM {$prefix}tokens WHERE token LIKE %s)",
                $wpdb->esc_like( $word ) . '%',
            );
        }
        if ( $query->get( 'jaam_facets' ) ) {
            return $sql;
        }
        $sql['join'] .= " LEFT JOIN {$prefix}catalog jc ON jc.post_id=$id ";
        if ( $p['brand'] !== '' ) {
            $sql['where'] .= $wpdb->prepare(
                ' AND jc.brand_key = %s AND jc.brand = %s',
                IndexStore::brandKey( $p['brand'] ),
                $p['brand'],
            );
        }
        foreach ( array( 'storage', 'ram' ) as $kind ) {
            if ( ! $p[ $kind ] ) {
                continue;
            }
            $sql['where'] .= $wpdb->prepare(
                " AND $id IN (SELECT post_id FROM {$prefix}capacities WHERE kind=%s AND gb=%d)",
                $kind,
                $p[ $kind ],
            );
        }
        if ( $p['available'] === '1' || $p['min'] || $p['max'] ) {
            $sql['where'] .= ' AND jc.can_order=1';
        }
        foreach ( array(
            'min' => '>=',
            'max' => '<=',
        ) as $key => $op ) {
            if ( $p[ $key ] ) {
                $sql['where'] .= $wpdb->prepare( " AND jc.price $op %d", $p[ $key ] );
            }
        }
        $order = match ( $p['sort'] ) {
            'new' => '',
            'cheap' => 'jc.can_order DESC, jc.price ASC, ',
            'expensive' => 'jc.can_order DESC, jc.price DESC, ',
            default => 'jc.rank_score DESC, ',
        };
        $sql['orderby'] = $query->get( 'jaam_count' ) ? '' : $order . "{$wpdb->posts}.post_date DESC, $id DESC";
        return $sql;
    }

    // Hash the final WP scope, including visibility, translated taxonomies and other plugin constraints.
    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    private static function aggregate( array $args, bool $facets ): array {
        global $wpdb;
        $scope = new \WP_Query();
        $skip  = static fn( $posts, $query ) => $query === $scope ? array() : $posts;
        add_filter( 'posts_pre_query', $skip, 10, 2 );
        try {
            $scope->query(
                array(
                    'fields'         => 'ids',
                    'posts_per_page' => -1,
                    'no_found_rows'  => true,
                    'cache_results'  => false,
                    'orderby'        => 'none',
                    'jaam_facets'    => $facets,
                    'jaam_count'     => ! $facets,
                ) + $args,
            );
        } finally {
            remove_filter( 'posts_pre_query', $skip, 10 );
        }
        $scopeSql = $scope->request;
        $key      =
            'jaam_' .
            ( $facets ? 'facets_' : 'count_' ) .
            hash( 'sha256', IndexStore::stamp() . $wpdb->remove_placeholder_escape( $scopeSql ) );
        $cached   = get_transient( $key );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        if ( ! $facets ) {
            $result = array( 'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM ($scopeSql) jaam_matches" ) );
        } else {
            $result = self::facets( $scopeSql );
        }
        if ( ! $wpdb->last_error ) {
            set_transient( $key, $result, 300 );
        }
        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    private static function facets( string $scopeSql ): array {
        global $wpdb;
        $prefix         = $wpdb->prefix . 'jaam_';
        $sets           = array(
            'brands'  => array(),
            'storage' => array(),
            'ram'     => array(),
        );
        $sets['brands'] = $wpdb->get_col(
            "SELECT DISTINCT brand FROM {$prefix}catalog WHERE brand <> '' AND post_id IN ($scopeSql)",
        );
        $rows           = $wpdb->get_results(
            "SELECT DISTINCT kind,gb FROM {$prefix}capacities WHERE post_id IN ($scopeSql)",
        );
        foreach ( $rows as $row ) {
            $sets[ $row->kind ][] = (string) $row->gb;
        }
        sort( $sets['brands'], SORT_STRING );
        sort( $sets['storage'], SORT_NUMERIC );
        sort( $sets['ram'], SORT_NUMERIC );
        return $sets;
    }

    /**
     * Return a paged catalog result or only the matching facets.
     *
     * @param array<array-key,mixed> $input
     * @return array<string,mixed>
     */
    public static function run( array $input, int $pageSize = 0, bool $facetsOnly = false ): array {
        $p     = self::params( $input );
        $empty = array(
            'products' => array(),
            'total'    => 0,
            'page'     => 1,
            'pages'    => 1,
            'brands'   => array(),
            'storage'  => array(),
            'ram'      => array(),
        );
        if ( ! function_exists( 'wc_get_product' ) ) {
            return $empty;
        }
        $visibility = wc_get_product_visibility_term_ids();
        $exclude    = array( $visibility[ $p['q'] !== '' ? 'exclude-from-search' : 'exclude-from-catalog' ] );
        if ( get_option( 'woocommerce_hide_out_of_stock_items' ) === 'yes' ) {
            $exclude[] = $visibility['outofstock'];
        }
        $tax = array(
            array(
                'taxonomy' => 'product_visibility',
                'field'    => 'term_taxonomy_id',
                'terms'    => array_filter( $exclude ),
                'operator' => 'NOT IN',
            ),
        );
        if ( $p['category'] !== '' ) {
            $tax[] = self::category( $p['category'] );
        }
        $args = array(
            'post_type'           => 'product',
            'post_status'         => 'publish',
            'has_password'        => false,
            'tax_query'           => $tax,
            'ignore_sticky_posts' => true,
            'jaam_filters'        => $p,
            'posts_per_page'      => $p['limit'],
        );
        if ( $facetsOnly ) {
            return self::aggregate( $args, true );
        }
        if ( $pageSize > 0 ) {
            $args['posts_per_page'] = $p['limit'] = min( 500, $pageSize );
        }
        $total     = self::aggregate( $args, false )['total'];
        $pages     = max( 1, (int) ceil( $total / $p['limit'] ) );
        $p['page'] = min( $pages, $p['page'] );
        $query     = new \WP_Query(
            array(
                'paged'         => $p['page'],
                'no_found_rows' => true,
            ) + $args
        );
        ProductImages::prime( $query->posts );
        $products = array();
        foreach ( $query->posts as $post ) {
            $product = wc_get_product( $post->ID );
            if ( ! $product ) {
                continue;
            }
            $data          = ProductAdapter::card( $product );
            $data['specs'] = $data['groups'];
            $products[]    = array_intersect_key(
                $data,
                array_flip(
                    array(
                        'id',
                        'name',
                        'title',
                        'slug',
                        'url',
                        'caption',
                        'specs',
                        'image',
                        'imageIsOriginal',
                        'brand',
                        'storage',
                        'ram',
                        'colors',
                        'price',
                        'inStock',
                        'canOrder',
                        'mode',
                    )
                ),
            );
        }
        return array(
            'products' => $products,
            'page'     => $p['page'],
            'pages'    => $pages,
            'total'    => $total,
        ) +
            self::aggregate( $args, true );
        }
}
