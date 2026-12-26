<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\Orders;
/** Extend legacy (CPT) and HPOS order lists with JaamStore tracking columns and resilient search. */
final class OrderAdminColumns {

	private const HPOS_FILTER = 'jaam_tracking';
	private const FTS_MARKER  = 'fts_addresses.order_id IS NOT NULL';

	/** Register the hooks and filters for this service. */
	public static function register(): void {
		foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_filter(
				"manage_{$screen}_columns",
				static fn( $cols ) => ( is_array( $cols ) ? $cols : array() ) + array(
					'jaam_code'     => __( 'کد پیگیری جم استور', 'jaamstore' ),
					'jaam_mobile'   => __( 'موبایل مشتری', 'jaamstore' ),
					'jaam_codemeli' => __( 'کد ملی خریدار', 'jaamstore' ),
				),
			);
		}
		foreach (
			array( 'manage_shop_order_posts_custom_column', 'manage_woocommerce_page_wc-orders_custom_column' )
			as $hook
		) {
			add_action(
				$hook,
				static function ( $column, $item ) {
					if ( ! in_array( $column, array( 'jaam_code', 'jaam_mobile', 'jaam_codemeli' ), true ) ) {
						return;
					}
					$order = is_object( $item ) ? $item : wc_get_order( $item );
					if ( ! $order ) {
						return;
					}
					if ( 'jaam_code' === $column ) {
						echo esc_html( $order->get_meta( Orders::META ) );
					} elseif ( 'jaam_codemeli' === $column ) {
						$code = Orders::normalize_national_code( (string) $order->get_meta( Orders::CODEMELI_META ) );
						echo '' !== $code ? '<bdi dir="ltr">' . esc_html( $code ) . '</bdi>' : '—';
					} else {
						printf(
							'<a href="%s"><bdi dir="ltr">%s</bdi></a>',
							esc_url( 'tel:' . $order->get_billing_phone() ),
							esc_html( $order->get_billing_phone() ),
						);
					}
				},
				10,
				2,
			);
		}
		// Register CPT and HPOS tracking-code and national-ID meta search directly inside the theme.
		foreach (
			array( 'woocommerce_shop_order_search_fields', 'woocommerce_order_table_search_query_meta_keys' )
			as $hook
		) {
			add_filter( $hook, array( self::class, 'search_fields' ) );
			add_filter( $hook, array( self::class, 'codemeli_search_fields' ) );
		}
		add_filter( 'woocommerce_shop_order_search_results', array( self::class, 'cpt_search_results' ), 10, 3 );
		add_filter( 'woocommerce_hpos_admin_search_filters', array( self::class, 'admin_search_filters' ) );
		add_filter( 'woocommerce_hpos_generate_where_for_search_filter', array( self::class, 'hpos_tracking_where' ), 10, 4 );
		add_filter( 'woocommerce_orders_table_query_clauses', array( self::class, 'hpos_fts_clauses' ), 10, 3 );
	}

	/** Normalize an admin tracking-code search term (digits, whitespace, casing). */
	public static function normalize_term( string $term ): string {
		return strtoupper( trim( Normalizer::latin( $term ) ) );
	}

	/**
	 * Append JaamStore tracking meta key safely to CPT/HPOS search field lists.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function search_fields( mixed $keys ): array {
		$fields = is_array( $keys ) ? $keys : array();
		if ( ! in_array( Orders::META, $fields, true ) ) {
			$fields[] = Orders::META;
		}
		return $fields;
	}

	/**
	 * Append the national-ID meta key separately so existing tracking-field unit contracts remain intact.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function codemeli_search_fields( mixed $keys ): array {
		$fields = is_array( $keys ) ? $keys : array();
		if ( ! in_array( Orders::CODEMELI_META, $fields, true ) ) {
			$fields[] = Orders::CODEMELI_META;
		}
		return $fields;
	}

	/**
	 * Add a dedicated JaamStore tracking-code filter to the HPOS admin search dropdown.
	 *
	 * @return array<string,string>
	 */
	public static function admin_search_filters( mixed $options ): array {
		$filters                      = is_array( $options ) ? $options : array();
		$filters[ self::HPOS_FILTER ] = __( 'کد پیگیری جم استور', 'jaamstore' );
		return $filters;
	}

	/**
	 * Catch CPT order searches using Persian/Arabic digits or lowercase codes on strict collations.
	 *
	 * @return array<int,int>
	 */
	public static function cpt_search_results( mixed $order_ids, mixed $term, mixed $search_fields ): array {
		$ids = is_array( $order_ids ) ? array_map( 'absint', $order_ids ) : array();
		if ( ! is_array( $search_fields ) || ! in_array( Orders::META, $search_fields, true ) ) {
			return $ids;
		}
		$raw        = trim( is_scalar( $term ) ? (string) $term : '' );
		$normalized = self::normalize_term( $raw );
		if ( '' === $normalized || $normalized === $raw || ! preg_match( '/^JM[0-9A-Z]+$/D', $normalized ) ) {
			return $ids;
		}
		global $wpdb;
		$extra = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'shop_order' AND pm.meta_key = %s AND pm.meta_value LIKE %s",
				Orders::META,
				'%' . $wpdb->esc_like( $normalized ) . '%'
			)
		);
		if ( ! $extra ) {
			return $ids;
		}
		return array_values( array_unique( array_merge( $ids, array_map( 'absint', $extra ) ) ) );
	}

	/**
	 * Generate a prepared HPOS WHERE clause for the dedicated tracking-code search filter.
	 */
	public static function hpos_tracking_where( mixed $where, mixed $search_term, mixed $search_filter, mixed $query ): string {
		$base = is_string( $where ) ? $where : '';
		if ( self::HPOS_FILTER !== $search_filter ) {
			return $base;
		}
		$normalized = self::normalize_term( is_scalar( $search_term ) ? (string) $search_term : '' );
		$sql        = self::tracking_subquery( $query, $normalized );
		return '' !== $sql ? $sql : '1=0';
	}

	/**
	 * Preserve tracking-code search in HPOS "all"/"customers" queries when FTS bypasses meta_keys.
	 *
	 * @param array<string,mixed> $clauses
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function hpos_fts_clauses( mixed $clauses, mixed $query, mixed $args ): array {
		if ( ! is_array( $clauses ) || ! is_array( $args ) ) {
			return is_array( $clauses ) ? $clauses : array();
		}
		$where = $clauses['where'] ?? '';
		if ( ! is_string( $where ) ) {
			return $clauses;
		}
		$pos = strpos( $where, self::FTS_MARKER );
		if ( false === $pos ) {
			return $clauses;
		}
		$filter = is_scalar( $args['search_filter'] ?? null ) ? (string) $args['search_filter'] : '';
		if ( ! in_array( $filter, array( '', 'all', 'customers' ), true ) ) {
			return $clauses;
		}
		$normalized = self::normalize_term( is_scalar( $args['s'] ?? null ) ? (string) $args['s'] : '' );
		$sql        = self::tracking_subquery( $query, $normalized );
		if ( '' === $sql ) {
			return $clauses;
		}
		$replacement      = '(' . self::FTS_MARKER . ' OR ' . $sql . ')';
		$clauses['where'] = substr_replace( $where, $replacement, $pos, strlen( self::FTS_MARKER ) );
		return $clauses;
	}

	/** Build a prepared HPOS orders-meta subquery matching normalized JaamStore tracking codes. */
	private static function tracking_subquery( mixed $query, string $normalized ): string {
		if ( '' === $normalized || ! is_object( $query ) || ! method_exists( $query, 'get_table_name' ) ) {
			return '';
		}
		$orders_table = $query->get_table_name( 'orders' );
		$meta_table   = $query->get_table_name( 'meta' );
		if (
			! is_string( $orders_table ) || ! is_string( $meta_table ) ||
			! preg_match( '/^[a-zA-Z0-9_]+$/D', $orders_table ) ||
			! preg_match( '/^[a-zA-Z0-9_]+$/D', $meta_table )
		) {
			return '';
		}
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from WooCommerce and are validated against /^[a-zA-Z0-9_]+$/.
		$prepared = $wpdb->prepare(
			"`{$orders_table}`.id IN (SELECT search_query_meta.order_id FROM `{$meta_table}` AS search_query_meta WHERE search_query_meta.meta_key = %s AND search_query_meta.meta_value LIKE %s)",
			Orders::META,
			'%' . $wpdb->esc_like( $normalized ) . '%'
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_string( $prepared ) ? $prepared : '';
	}
}
