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
				if ( ! IndexStore::ready() ) {
					$query->set( 'post__in', array( 0 ) );
					return;
				}
				$params = self::params( \JaamStore\PublicQuery::values() );
				$query->set( 'jaam_filters', $params );
				$query->set( 'posts_per_page', jaam_settings( 'shop' )['page_size'] );
				$tax = \JaamStore\Meta::populated( $query->get( 'tax_query' ) ) ?? array();
				foreach ( Storefront::attributes() as $key => $value ) {
					$tax[] = array(
						'taxonomy' => $key,
						'field'    => 'term_id',
						'terms'    => array( $value ),
					);
				}
				$query->set( 'tax_query', $tax );
				if ( '' !== $params['category'] ) {
					$tax   = \JaamStore\Meta::populated( $query->get( 'tax_query' ) ) ?? array();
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
						'args'                => self::rest_args(),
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
	private static function rest_args(): array {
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
		$args['on_sale']            = array(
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
				'on_sale',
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
			$digits         = str_replace( array( ',', '٬' ), '', Normalizer::latin( $params[ $key ] ) );
			$params[ $key ] = ctype_digit( $digits ) ? (int) $digits : 0;
		}
		foreach ( array( 'storage', 'ram' ) as $key ) {
			$raw_val        = trim( Normalizer::latin( $params[ $key ] ) );
			$is_bare        = 1 === preg_match( '/^\d{1,6}$/D', $raw_val );
			$params[ $key ] = Normalizer::capacities( $params[ $key ], $is_bare )[0] ?? 0;
		}
		// Legacy reference URLs use storage=1 for a terabyte. Internally capacities are GB.
		if (
			is_scalar( $input['storage'] ?? '' ) &&
			Normalizer::latin( (string) ( $input['storage'] ?? '' ) ) === '1'
		) {
			$params['storage'] = 1024;
		}
		$params['limit'] = min( 24, \JaamStore\Meta::populated( $params['limit'] ) ?? 24 );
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
		$digits = Normalizer::latin( $category );
		$by_id  = ctype_digit( $digits );
		return array(
			'taxonomy'         => 'product_cat',
			'field'            => $by_id ? 'term_id' : 'slug',
			'terms'            => array( $by_id ? (int) $digits : sanitize_title( $category ) ),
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
		if ( '' !== $p['slug'] ) {
			$sql['where'] .= $wpdb->prepare( " AND {$wpdb->posts}.post_name = %s", sanitize_title( $p['slug'] ) );
		}
		foreach ( IndexStore::tokens( $p['q'] ) as $word ) {
			$sql['where'] .= $wpdb->prepare(
				' AND %i.ID IN (SELECT post_id FROM %i WHERE token LIKE %s)',
				$wpdb->posts,
				$prefix . 'tokens',
				$wpdb->esc_like( $word ) . '%',
			);
		}
		$daily_tab = $query->get( 'jaam_daily_tab' );
		if ( is_string( $daily_tab ) && in_array( $daily_tab, array( 'phones', 'accessories' ), true ) ) {
			$sql['where'] .= self::daily_tab_sql( $daily_tab );
		}
		if ( $query->get( 'jaam_facets' ) ) {
			return $sql;
		}
		$sql['join'] .= " LEFT JOIN {$prefix}catalog jc ON jc.post_id=$id ";
		if ( '' !== $p['brand'] ) {
			$sql['where'] .= $wpdb->prepare(
				' AND jc.brand_key = %s AND jc.brand = %s',
				IndexStore::brand_key( $p['brand'] ),
				$p['brand'],
			);
		}
		foreach ( array( 'storage', 'ram' ) as $kind ) {
			if ( ! $p[ $kind ] ) {
				continue;
			}
			$sql['where'] .= $wpdb->prepare(
				' AND %i.ID IN (SELECT post_id FROM %i WHERE kind=%s AND gb=%d)',
				$wpdb->posts,
				$prefix . 'capacities',
				$kind,
				$p[ $kind ],
			);
		}
		if ( '1' === $p['available'] || $p['min'] || $p['max'] ) {
			$sql['where'] .= ' AND jc.can_order=1';
		}
		if ( '1' === ( $p['on_sale'] ?? '' ) && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$raw_sale = array_map( 'intval', wc_get_product_ids_on_sale() );
			if ( $raw_sale && function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $raw_sale, false, false );
			}
			$sale_ids = array();
			foreach ( $raw_sale as $raw_id ) {
				$parent_id  = wp_get_post_parent_id( $raw_id );
				$sale_ids[] = $parent_id ? $parent_id : $raw_id;
			}
			$sale_ids = array_values( array_unique( array_filter( $sale_ids ) ) );
			if ( $sale_ids ) {
				$sql['where'] .= $wpdb->prepare(
					' AND %i.ID IN (' . implode( ',', array_fill( 0, count( $sale_ids ), '%d' ) ) . ')',
					array_merge( array( $wpdb->posts ), $sale_ids ),
				);
			} else {
				$sql['where'] .= ' AND 1=0';
			}
		}
		if ( $p['min'] ) {
			$sql['where'] .= $wpdb->prepare( ' AND jc.price >= %d', $p['min'] );
		}
		if ( $p['max'] ) {
			$sql['where'] .= $wpdb->prepare( ' AND jc.price <= %d', $p['max'] );
		}
		$tier       = 'COALESCE(jc.can_order, 0) DESC, COALESCE(jc.available, 0) DESC, ';
		$brand_tier = '';
		if ( $query->get( 'jaam_brand_priority' ) && 'default' === $p['sort'] ) {
			$like       = static fn( string $term ): string => '%' . $wpdb->esc_like( $term ) . '%';
			$brand_tier = (string) $wpdb->prepare(
				"CASE WHEN jc.brand LIKE %s OR LOWER(jc.brand) LIKE %s OR (jc.brand = '' AND ({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_title LIKE %s OR LOWER({$wpdb->posts}.post_title) LIKE %s)) THEN 0 WHEN jc.brand LIKE %s OR LOWER(jc.brand) LIKE %s OR (jc.brand = '' AND ({$wpdb->posts}.post_title LIKE %s OR LOWER({$wpdb->posts}.post_title) LIKE %s)) THEN 1 WHEN jc.brand LIKE %s OR LOWER(jc.brand) LIKE %s OR (jc.brand = '' AND ({$wpdb->posts}.post_title LIKE %s OR LOWER({$wpdb->posts}.post_title) LIKE %s OR {$wpdb->posts}.post_title LIKE %s OR LOWER({$wpdb->posts}.post_title) LIKE %s OR {$wpdb->posts}.post_title LIKE %s OR LOWER({$wpdb->posts}.post_title) LIKE %s)) THEN 2 ELSE 3 END ASC, ",
				$like( 'اپل' ),
				$like( 'apple' ),
				$like( 'آیفون' ),
				$like( 'آیفن' ),
				$like( 'iphone' ),
				$like( 'سامسونگ' ),
				$like( 'samsung' ),
				$like( 'سامسونگ' ),
				$like( 'samsung' ),
				$like( 'شیائومی' ),
				$like( 'xiaomi' ),
				$like( 'شیائومی' ),
				$like( 'xiaomi' ),
				$like( 'ردمی' ),
				$like( 'redmi' ),
				$like( 'پوکو' ),
				$like( 'poco' ),
			);
		}
		$order = match ( $p['sort'] ) {
			'new'       => $tier,
			'cheap'     => $tier . 'jc.price ASC, ',
			'expensive' => $tier . 'jc.price DESC, ',
			default     => $tier . $brand_tier . 'jc.rank_score DESC, ',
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
		$scope  = new \WP_Query();
		$key    = '';
		$cached = false;
		// Wrap only the final WordPress-built SELECT, never a request parameter.
		$project    = static function ( $sql, $query ) use ( $scope, $facets, &$key, &$cached, $wpdb ) {
			if ( $query !== $scope ) {
				return $sql;
			}
			$key    = ( $facets ? 'jaam_facets_' : 'jaam_count_' ) . hash( 'sha256', IndexStore::stamp() . $wpdb->remove_placeholder_escape( $sql ) );
			$cached = get_transient( $key );
			return $facets ? $sql : "SELECT COUNT(*) FROM ($sql) jaam_matches";
		};
		$skip       = static function ( $posts, $query ) use ( $scope, &$cached ) {
			return $query === $scope && is_array( $cached ) ? array() : $posts;
		};
		$uniq_field = static function ( $fields, $query ) use ( $scope, $facets, $wpdb ) {
			return ( $query === $scope && ! $facets ) ? "{$wpdb->posts}.ID AS jaam_count_id" : $fields;
		};
		add_filter( 'posts_fields', $uniq_field, PHP_INT_MAX, 2 );
		add_filter( 'posts_request', $project, PHP_INT_MAX, 2 );
		add_filter( 'posts_pre_query', $skip, 10, 2 );
		try {
			$ids = $scope->query(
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
			remove_filter( 'posts_fields', $uniq_field, PHP_INT_MAX );
			remove_filter( 'posts_request', $project, PHP_INT_MAX );
			remove_filter( 'posts_pre_query', $skip, 10 );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$success = ! $wpdb->last_error;
		$result  = $facets ? self::facets( $ids, $success ) : array( 'total' => (int) ( $ids[0] ?? 0 ) );
		if ( $success && $key ) {
			set_transient( $key, $result, 300 );
		}
		return $result;
	}

	/**
	 * Bound each prepared statement independently of catalog size.
	 *
	 * @param array<int,mixed> $ids
	 * @return array<string,mixed>
	 */
	private static function facets( array $ids, bool &$success ): array {
		global $wpdb;
		$sets = array(
			'brands'  => array(),
			'storage' => array(),
			'ram'     => array(),
		);
		foreach ( array_chunk( $ids, 1000 ) as $batch ) {
			$brands  = $wpdb->get_col(
				$wpdb->prepare( "SELECT DISTINCT brand FROM {$wpdb->prefix}jaam_catalog WHERE brand <> '' AND post_id IN (" . implode( ',', array_fill( 0, count( $batch ), '%d' ) ) . ')', $batch )
			);
			$success = $success && ! $wpdb->last_error;
			foreach ( $brands as $brand ) {
				$sets['brands'][ $brand ] = $brand;
			}
			$rows    = $wpdb->get_results(
				$wpdb->prepare( "SELECT DISTINCT kind,gb FROM {$wpdb->prefix}jaam_capacities WHERE post_id IN (" . implode( ',', array_fill( 0, count( $batch ), '%d' ) ) . ')', $batch )
			);
			$success = $success && ! $wpdb->last_error;
			foreach ( $rows as $row ) {
				$sets[ $row->kind ][ $row->gb ] = (string) $row->gb;
			}
		}
		sort( $sets['brands'], SORT_STRING );
		sort( $sets['storage'], SORT_NUMERIC );
		sort( $sets['ram'], SORT_NUMERIC );
		return $sets;
	}

	/**
	 * Build a SQL filter that separates mobile phones from accessories on the daily price page.
	 */
	private static function daily_tab_sql( string $daily_tab ): string {
		global $wpdb;
		$acc_term_ids = array();
		$acc_term     = function_exists( 'get_term_by' ) ? get_term_by( 'slug', 'janebi', 'product_cat' ) : false;
		if ( $acc_term instanceof \WP_Term ) {
			$acc_children   = get_term_children( $acc_term->term_id, 'product_cat' );
			$acc_term_ids   = is_array( $acc_children ) ? array_map( 'intval', $acc_children ) : array();
			$acc_term_ids[] = (int) $acc_term->term_id;
		}
		$like_tab   = static fn( string $term ): string => '%' . $wpdb->esc_like( $term ) . '%';
		$cond_parts = array();
		if ( $acc_term_ids ) {
			$cond_parts[] = (string) $wpdb->prepare(
				'%i.ID IN (SELECT tr.object_id FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tt.term_id IN (' . implode( ',', array_fill( 0, count( $acc_term_ids ), '%d' ) ) . '))',
				array_merge( array( $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, 'product_cat' ), $acc_term_ids ),
			);
		}
		$acc_keywords = array(
			'ساعت هوشمند',
			'smart watch',
			'smartwatch',
			'مچ‌بند',
			'مچ بند',
			'شارژر',
			'شارژ ',
			'آداپتور',
			'کابل',
			'charger',
			'adapter',
			'cable',
			'پاوربانک',
			'پاور بانک',
			'powerbank',
			'power bank',
			'اسپیکر',
			'بلندگو',
			'speaker',
			'هندزفری',
			'هدفون',
			'ایرپاد',
			'ایرفون',
			'earbud',
			'earphone',
			'headphone',
			'airpod',
			'گلس',
			'گارد',
			'محافظ صفحه',
			'محافظ لنز',
			'فلش',
			'مموری',
			'کارت حافظه',
		);
		$kw_parts     = array();
		foreach ( $acc_keywords as $kw ) {
			$kw_parts[] = (string) $wpdb->prepare( "LOWER({$wpdb->posts}.post_title) LIKE %s", $like_tab( $kw ) );
		}
		// Keep phones bundled with accessories (e.g. "+ شارژر") under the phones tab unless assigned to janebi.
		$cond_parts[] = (string) $wpdb->prepare( '(%i.post_title NOT LIKE %s AND (', $wpdb->posts, $like_tab( 'گوشی' ) ) . implode( ' OR ', $kw_parts ) . '))';
		$acc_expr     = '(' . implode( ' OR ', $cond_parts ) . ')';
		return 'accessories' === $daily_tab ? " AND {$acc_expr}" : " AND NOT {$acc_expr}";
	}

	/**
	 * Count available products in each daily price tab.
	 *
	 * @return array{phones:int,accessories:int}
	 */
	public static function daily_tab_counts( string|int $category = '' ): array {
		$counts = array(
			'phones'      => 0,
			'accessories' => 0,
		);
		if ( ! function_exists( 'wc_get_product' ) || ! IndexStore::ready() ) {
			return $counts;
		}
		$p          = self::params(
			array(
				'available' => '1',
				'category'  => (string) $category,
			),
		);
		$visibility = wc_get_product_visibility_term_ids();
		$exclude    = array( $visibility['exclude-from-catalog'] );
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
		if ( '' !== $p['category'] ) {
			$tax[] = self::category( $p['category'] );
		}
		$base = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'has_password'        => false,
			'tax_query'           => $tax,
			'ignore_sticky_posts' => true,
			'jaam_filters'        => $p,
		);
		foreach ( array( 'phones', 'accessories' ) as $tab ) {
			$counts[ $tab ] = (int) self::aggregate( array( 'jaam_daily_tab' => $tab ) + $base, false )['total'];
		}
		return $counts;
	}

	/**
	 * Return a paged catalog result or only the matching facets.
	 *
	 * @param array<array-key,mixed> $input
	 * @return array<string,mixed>
	 */
	public static function run( array $input, int $page_size = 0, bool $facets_only = false, bool $brand_priority = false, string $daily_tab = '' ): array {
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
		if ( ! function_exists( 'wc_get_product' ) || ! IndexStore::ready() ) {
			return $empty;
		}
		$visibility = wc_get_product_visibility_term_ids();
		$exclude    = array( $visibility[ '' !== $p['q'] ? 'exclude-from-search' : 'exclude-from-catalog' ] );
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
		if ( '' !== $p['category'] ) {
			$tax[] = self::category( $p['category'] );
		}
		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'has_password'        => false,
			'tax_query'           => $tax,
			'ignore_sticky_posts' => true,
			'jaam_filters'        => $p,
			'jaam_brand_priority' => $brand_priority,
			'jaam_daily_tab'      => $daily_tab,
			'posts_per_page'      => $p['limit'],
		);
		if ( $facets_only ) {
			return self::aggregate( $args, true );
		}
		if ( $page_size > 0 ) {
			$p['limit']             = min( 500, $page_size );
			$args['posts_per_page'] = $p['limit'];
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
		if ( ! $products && $total ) {
			IndexStore::invalidate();
			return $empty;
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
