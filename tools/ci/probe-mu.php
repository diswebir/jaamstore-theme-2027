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
