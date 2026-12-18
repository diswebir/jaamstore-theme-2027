<?php
/**
 * CI-only probe (mu-plugin, temporary): on HTTP /shop/ requests, dump
 * CollectionQuery behaviour + jaam_coll transients to /tmp/jaamprobe.json,
 * then restore the transients exactly so page behaviour is unchanged.
 * Installed only by .github/workflows/tests.yml; never shipped in the ZIP.
 */
add_action(
	'wp_loaded',
	static function () {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		if ( '/shop' !== $path && '/shop/' !== $path ) {
			return;
		}
		$out = array( 'stage' => 'start' );
		try {
			global $wpdb;
			$out['coll_ver']    = get_option( 'jaamstore_coll_ver', 1 );
			$out['coll_ver_at'] = get_option( 'jaamstore_coll_ver_at', 0 );
			$out['now']         = time();

			$like = $wpdb->esc_like( '_transient_jaam_coll' ) . '%';
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s",
					$like
				),
				ARRAY_A
			);
			$out['transients_before'] = array();
			$saved                    = array();
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$saved[] = $row;
					if ( false !== strpos( (string) $row['option_name'], '_timeout_' ) ) {
						continue;
					}
					$value                             = maybe_unserialize( $row['option_value'] );
					$entry                             = array( 'name' => (string) $row['option_name'] );
					$entry['total']                    = is_array( $value ) ? ( $value['total'] ?? '?' ) : 'not-array';
					$entry['counts']                   = is_array( $value ) ? ( $value['counts'] ?? null ) : null;
					$out['transients_before'][] = $entry;
				}
			}

			$out['stage'] = 'query_a';
			$res_a        = \JaamStore\Catalog\CollectionQuery::query( array( 'limit' => 24 ) );
			$out['a_total']   = $res_a['total'] ?? -1;
			$out['a_count']   = isset( $res_a['products'] ) && is_array( $res_a['products'] ) ? count( $res_a['products'] ) : -1;
			$out['a_ids']     = isset( $res_a['products'] ) && is_array( $res_a['products'] ) ? array_map( static fn ( $d ) => (int) ( $d['id'] ?? 0 ), $res_a['products'] ) : array();

			$out['stage'] = 'purge_and_query_b';
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$like
				)
			);
			$res_b        = \JaamStore\Catalog\CollectionQuery::query( array( 'limit' => 24 ) );
			$out['b_total'] = $res_b['total'] ?? -1;
			$out['b_count'] = isset( $res_b['products'] ) && is_array( $res_b['products'] ) ? count( $res_b['products'] ) : -1;
			$out['b_ids']   = isset( $res_b['products'] ) && is_array( $res_b['products'] ) ? array_map( static fn ( $d ) => (int) ( $d['id'] ?? 0 ), $res_b['products'] ) : array();

			$out['stage'] = 'restore';
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$like
				)
			);
			foreach ( $saved as $row ) {
				$wpdb->replace(
					$wpdb->options,
					array(
						'option_name'  => $row['option_name'],
						'option_value' => $row['option_value'],
						'autoload'     => $row['autoload'],
					)
				);
			}

			$out['stage'] = 'product';
			$post         = get_page_by_path( 'jm-ci-product', OBJECT, 'product' );
			$out['pid']   = $post ? (int) $post->ID : 0;
			if ( $post ) {
				$out['post_status']        = $post->post_status;
				$out['meta_can_order']     = get_post_meta( $post->ID, '_jaam_can_order', true );
				$out['meta_price']         = get_post_meta( $post->ID, '_jaam_price', true );
				$out['meta_visibility']    = get_post_meta( $post->ID, '_visibility', true );
				$out['meta_stock']         = get_post_meta( $post->ID, '_stock_status', true );
				$out['meta_search_exists'] = '' !== (string) get_post_meta( $post->ID, '_jaam_search_index', true );
				$wc                        = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
				$out['wc_product']         = $wc ? get_class( $wc ) : 'null';
				if ( $wc ) {
					$dto                 = \JaamStore\Catalog\ProductAdapter::to_dto( $wc );
					$out['dto_name']     = $dto['name'] ?? 'NONAME';
					$out['dto_short']    = $dto['short_name'] ?? 'NOSSHORT';
					$out['dto_canorder'] = $dto['can_order'] ?? 'NOCO';
				}
			}
			$out['stage'] = 'done';
		} catch ( \Throwable $e ) {
			$out['error'] = get_class( $e ) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine();
		}
		file_put_contents( '/tmp/jaamprobe.json', wp_json_encode( $out ) );
	},
	5
);

// Third probe helpers: which template renders + product-card template part calls.
add_filter(
	'template_include',
	static function ( $template ) {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		if ( '/shop' !== $path && '/shop/' !== $path ) {
			return $template;
		}
		$GLOBALS['jaam_ci_tpl_state'] = array(
			'template'       => (string) $template,
			'card_calls'     => 0,
			'card_products'  => array(),
			'footer_seen'    => false,
		);
		file_put_contents( '/tmp/jaamprobe-tpl.json', wp_json_encode( $GLOBALS['jaam_ci_tpl_state'] ) );
		return $template;
	},
	99
);

add_filter(
	'get_template_part_template-parts/catalog/product-card',
	static function ( $template, $slug, $name ) {
		if ( ! isset( $GLOBALS['jaam_ci_tpl_state'] ) || ! is_array( $GLOBALS['jaam_ci_tpl_state'] ) ) {
			$GLOBALS['jaam_ci_tpl_state'] = array(
				'template'      => '(no template_include seen)',
				'card_calls'    => 0,
				'card_products' => array(),
				'footer_seen'   => false,
			);
		}
		$GLOBALS['jaam_ci_tpl_state']['card_calls']++;
		$prod = isset( $args['product'] ) && is_array( $args['product'] ) ? $args['product'] : array();
		$GLOBALS['jaam_ci_tpl_state']['card_products'][] = array(
			'id'    => isset( $prod['id'] ) ? (int) $prod['id'] : -1,
			'name'  => isset( $prod['name'] ) ? (string) $prod['name'] : '(none)',
			'keys'  => array_keys( $prod ),
		);
		file_put_contents( '/tmp/jaamprobe-tpl.json', wp_json_encode( $GLOBALS['jaam_ci_tpl_state'] ) );
		return $template;
	},
	10,
	4
);

// Second probe: at `wp` the main query has run (template-like context).
add_action(
	'wp',
	static function () {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		if ( '/shop' !== $path && '/shop/' !== $path ) {
			return;
		}
		$out = array( 'stage' => 'start' );
		try {
			global $wp_query;
			$out['is_shop']             = function_exists( 'is_shop' ) ? (bool) is_shop() : 'n/a';
			$out['is_product_category'] = function_exists( 'is_product_category' ) ? (bool) is_product_category() : 'n/a';
			$out['is_tax']              = function_exists( 'is_tax' ) ? (bool) is_tax() : 'n/a';
			$out['is_product_archive']  = function_exists( 'is_post_type_archive' ) ? (bool) is_post_type_archive( 'product' ) : 'n/a';
			$out['qv_is_shop']          = isset( $wp_query->is_shop ) ? (bool) $wp_query->is_shop : null;
			$out['qv_is_tax']           = isset( $wp_query->is_tax ) ? (bool) $wp_query->is_tax : null;
			$vars                       = isset( $wp_query->query_vars ) && is_array( $wp_query->query_vars ) ? $wp_query->query_vars : array();
			$out['query_vars']          = array_intersect_key(
				$vars,
				array_flip( array( 'post_type', 'product_cat', 'pagename', 'page_id', 'post__in', 'meta_query', 'tax_query', 's', 'name' ) )
			);
			$queried               = get_queried_object();
			$out['queried_class']  = is_object( $queried ) ? get_class( $queried ) : gettype( $queried );
			$out['queried_id']     = is_object( $queried ) ? (int) ( $queried->ID ?? $queried->term_id ?? 0 ) : 0;
			$out['queried_slug']   = is_object( $queried ) ? (string) ( $queried->post_name ?? $queried->slug ?? '' ) : '';
			$out['queried_tax']    = is_object( $queried ) ? (string) ( $queried->taxonomy ?? $queried->post_type ?? '' ) : '';
			$out['queried_title']  = is_object( $queried ) ? (string) ( $queried->post_title ?? '' ) : '';
			$out['page_template']  = function_exists( 'get_page_template' ) ? (string) get_page_template() : 'n/a';
			$out['theme_template'] = function_exists( 'get_template' ) ? (string) get_template() : 'n/a';
			$out['theme_stylesheet'] = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : 'n/a';
			$out['has_tpl_filter']   = has_filter( 'template_include' );
			$sim_tpl               = apply_filters( 'template_include', get_page_template() );
			$out['sim_template_include'] = (string) $sim_tpl;
			$out['get']            = isset( $_GET ) && is_array( $_GET ) ? array_map( static fn ( $v ) => is_scalar( $v ) ? (string) $v : '?', $_GET ) : array();

			$raw = array( 'limit' => 24 );
			if ( function_exists( 'is_product_category' ) && is_product_category() ) {
				$term = get_queried_object();
				if ( $term && isset( $term->term_id ) ) {
					$raw['category'] = (string) $term->slug;
				}
			}
			$out['sim_raw']            = $raw;
			$res_sim                 = \JaamStore\Catalog\CollectionQuery::query( $raw );
			$out['sim_total']        = $res_sim['total'] ?? -1;
			$out['sim_count']        = isset( $res_sim['products'] ) && is_array( $res_sim['products'] ) ? count( $res_sim['products'] ) : -1;
			$out['sim_ids']          = isset( $res_sim['products'] ) && is_array( $res_sim['products'] ) ? array_map( static fn ( $d ) => (int) ( $d['id'] ?? 0 ), $res_sim['products'] ) : array();
			$res_plain               = \JaamStore\Catalog\CollectionQuery::query( array( 'limit' => 24 ) );
			$out['plain_total']      = $res_plain['total'] ?? -1;
			$out['plain_ids']        = isset( $res_plain['products'] ) && is_array( $res_plain['products'] ) ? array_map( static fn ( $d ) => (int) ( $d['id'] ?? 0 ), $res_plain['products'] ) : array();
			$out['stage']            = 'done';
		} catch ( \Throwable $e ) {
			$out['error'] = get_class( $e ) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine();
		}
		file_put_contents( '/tmp/jaamprobe-wp.json', wp_json_encode( $out ) );
	},
	5
);
