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
					'jaam_postal'   => __( 'کد پیگیری پستی', 'jaamstore' ),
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
					if ( ! in_array( $column, array( 'jaam_code', 'jaam_postal', 'jaam_mobile', 'jaam_codemeli' ), true ) ) {
						return;
					}
					$order = is_object( $item ) ? $item : wc_get_order( $item );
					if ( ! ( $order instanceof \WC_Order ) ) {
						return;
					}
					if ( 'jaam_code' === $column ) {
						echo esc_html( $order->get_meta( Orders::META ) );
					} elseif ( 'jaam_postal' === $column ) {
						$info = Orders::postal_tracking( $order );
						if ( '' === $info['code'] ) {
							echo '—';
						} else {
							printf(
								'<div class="jaam-admin-postal-col"><bdi dir="ltr"><code>%s</code></bdi><small>%s%s</small></div>',
								esc_html( $info['code'] ),
								esc_html( $info['carrier_label'] ),
								$info['visible'] ? '' : ' ' . esc_html__( '(مخفی از مشتری)', 'jaamstore' )
							);
						}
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
		// Register CPT and HPOS tracking-code, postal-tracking, and national-ID meta search directly inside the theme.
		foreach (
			array( 'woocommerce_shop_order_search_fields', 'woocommerce_order_table_search_query_meta_keys' )
			as $hook
		) {
			add_filter( $hook, array( self::class, 'search_fields' ) );
			add_filter( $hook, array( self::class, 'codemeli_search_fields' ) );
			add_filter( $hook, array( self::class, 'postal_search_fields' ) );
		}
		add_filter( 'woocommerce_shop_order_search_results', array( self::class, 'cpt_search_results' ), 10, 3 );
		add_filter( 'woocommerce_hpos_admin_search_filters', array( self::class, 'admin_search_filters' ) );
		add_filter( 'woocommerce_hpos_generate_where_for_search_filter', array( self::class, 'hpos_tracking_where' ), 10, 4 );
		add_filter( 'woocommerce_orders_table_query_clauses', array( self::class, 'hpos_fts_clauses' ), 10, 3 );
		add_action( 'add_meta_boxes', array( self::class, 'register_postal_metabox' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save_postal_metabox' ), 35, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Append the postal tracking meta key separately so existing tracking-field unit contracts remain intact.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function postal_search_fields( mixed $keys ): array {
		$fields = is_array( $keys ) ? $keys : array();
		if ( ! in_array( Orders::POSTAL_META, $fields, true ) ) {
			$fields[] = Orders::POSTAL_META;
		}
		return $fields;
	}

	/** Register the postal tracking metabox on both legacy CPT and HPOS order edit screens. */
	public static function register_postal_metabox(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = (string) wc_get_page_screen_id( 'shop-order' );
			if ( '' !== $hpos_screen ) {
				$screens[] = $hpos_screen;
			}
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'jaam-order-postal-tracking',
				__( 'کد پیگیری پستی جم استور', 'jaamstore' ),
				array( self::class, 'render_postal_metabox' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/** Render the postal tracking code, carrier, and visibility controls on the order edit screen. */
	public static function render_postal_metabox( mixed $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order
			? $post_or_order
			: wc_get_order( $post_or_order instanceof \WP_Post ? $post_or_order->ID : 0 );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$info     = Orders::postal_tracking( $order );
		$carriers = Orders::postal_carriers();
		wp_nonce_field( 'jaam_postal_tracking_' . $order->get_id(), 'jaam_postal_tracking_nonce' );
		?>
		<div class="jaam-postal-box">
			<p class="jaam-postal-field">
				<label for="jaam_postal_tracking"><?php esc_html_e( 'کد پیگیری پستی', 'jaamstore' ); ?></label>
				<input type="text" id="jaam_postal_tracking" name="jaam_postal_tracking" class="widefat" dir="ltr" maxlength="64" autocomplete="off" placeholder="<?php esc_attr_e( 'مثال: 12345678901234567890', 'jaamstore' ); ?>" value="<?php echo esc_attr( $info['code'] ); ?>">
			</p>
			<p class="jaam-postal-field">
				<label for="jaam_postal_carrier"><?php esc_html_e( 'شرکت / روش ارسال', 'jaamstore' ); ?></label>
				<select id="jaam_postal_carrier" name="jaam_postal_carrier" class="widefat">
					<?php foreach ( $carriers as $carrier_key => $carrier_label ) : ?>
						<option value="<?php echo esc_attr( $carrier_key ); ?>" <?php selected( $info['carrier'], $carrier_key ); ?>><?php echo esc_html( $carrier_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<input type="hidden" name="jaam_postal_visible_present" value="1">
			<label class="jaam-postal-toggle">
				<input type="checkbox" name="jaam_postal_visible" value="1" <?php checked( $info['order_visible'] ); ?>>
				<span><?php esc_html_e( 'نمایش کد پیگیری پستی در پنل مشتری برای این سفارش', 'jaamstore' ); ?></span>
			</label>
			<?php if ( '' !== $info['code'] ) : ?>
				<div class="jaam-postal-meta-actions">
					<button type="button" class="button button-small" data-jaam-copy="<?php echo esc_attr( $info['code'] ); ?>"><?php esc_html_e( 'کپی کد', 'jaamstore' ); ?></button>
					<?php if ( '' !== $info['url'] ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $info['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'رهگیری مرسوله ↗', 'jaamstore' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( ! $info['global_enabled'] ) : ?>
				<p class="jaam-postal-warn">
					<?php esc_html_e( 'نمایش عمومی کد پیگیری پستی در تنظیمات قالب خاموش است.', 'jaamstore' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=jaamstore#orders' ) ); ?>"><?php esc_html_e( 'فعال‌سازی در تنظیمات', 'jaamstore' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Persist postal tracking metadata submitted from the order edit metabox (CPT & HPOS safe). */
	public static function save_postal_metabox( mixed $order_id, mixed $order_or_post = null ): void {
		$id = absint( $order_id );
		if ( ! $id || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$nonce = isset( $_POST['jaam_postal_tracking_nonce'] ) && is_scalar( $_POST['jaam_postal_tracking_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['jaam_postal_tracking_nonce'] ) )
			: '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'jaam_postal_tracking_' . $id ) ) {
			return;
		}
		if ( ! isset( $_POST['jaam_postal_tracking'] ) || ! is_scalar( $_POST['jaam_postal_tracking'] ) ) {
			return;
		}
		$order = $order_or_post instanceof \WC_Order ? $order_or_post : wc_get_order( $id );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$prev_code = Orders::normalize_postal_tracking( (string) $order->get_meta( Orders::POSTAL_META ) );
		$new_code  = Orders::normalize_postal_tracking( sanitize_text_field( wp_unslash( (string) $_POST['jaam_postal_tracking'] ) ) );
		$carriers  = Orders::postal_carriers();
		$raw_carr  = isset( $_POST['jaam_postal_carrier'] ) && is_scalar( $_POST['jaam_postal_carrier'] )
			? sanitize_key( wp_unslash( (string) $_POST['jaam_postal_carrier'] ) )
			: 'post';
		$carrier   = isset( $carriers[ $raw_carr ] ) ? $raw_carr : 'post';
		$visible   = ! empty( $_POST['jaam_postal_visible'] ) ? '1' : '0';

		if ( '' === $new_code ) {
			$order->delete_meta_data( Orders::POSTAL_META );
		} else {
			$order->update_meta_data( Orders::POSTAL_META, $new_code );
		}
		$order->update_meta_data( Orders::POSTAL_CARRIER_META, $carrier );
		$order->update_meta_data( Orders::POSTAL_VISIBLE_META, $visible );
		$order->save_meta_data();

		if ( '' !== $new_code && $new_code !== $prev_code ) {
			/* translators: %s: postal tracking code */
			$order->add_order_note( sprintf( __( 'کد پیگیری پستی ثبت شد: %s', 'jaamstore' ), $new_code ), 0, true );
			do_action( 'jaam_order_postal_saved', $order, $new_code, $carrier, '1' === $visible );
		}
	}

	/** Load Jalali date enhancement and postal tracking styles only on WooCommerce order admin screens. */
	public static function enqueue_assets(): void {
		$screen  = get_current_screen();
		$allowed = array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = (string) wc_get_page_screen_id( 'shop-order' );
			if ( '' !== $hpos_screen ) {
				$allowed[] = $hpos_screen;
			}
		}
		if ( ! $screen || ! in_array( $screen->id, $allowed, true ) ) {
			return;
		}
		$script = 'assets/js/order-admin.js';
		wp_enqueue_script(
			'jaam-order-admin',
			get_theme_file_uri( $script ),
			array(),
			(string) filemtime( get_theme_file_path( $script ) ),
			true
		);
		$css = '.jaam-hidden-gregorian-date{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important}'
			. '.jaam-jalali-order-date{width:132px!important;direction:ltr;text-align:center;font-variant-numeric:tabular-nums}'
			. '.jaam-jalali-order-date.is-invalid{border-color:#d63638!important;box-shadow:0 0 0 1px #d63638!important}'
			. '.jaam-jalali-order-human{display:block;margin-top:4px;font-size:12px;color:#50575e}'
			. '.jaam-jalali-order-error{display:block;margin-top:4px;font-size:12px;color:#d63638;font-weight:600}'
			. '.jaam-postal-box{display:grid;gap:10px}'
			. '.jaam-postal-field{margin:0}'
			. '.jaam-postal-field label{display:block;margin-bottom:4px;font-weight:600}'
			. '.jaam-postal-toggle{display:flex;align-items:flex-start;gap:6px;line-height:1.5}'
			. '.jaam-postal-toggle input{margin-top:3px}'
			. '.jaam-postal-meta-actions{display:flex;flex-wrap:wrap;gap:6px}'
			. '.jaam-postal-warn{margin:0;padding:8px 10px;border-radius:4px;background:#fcf9e8;border:1px solid #dba617;font-size:12px;line-height:1.6}'
			. '.jaam-admin-postal-col small{display:block;color:#646970;font-size:11px;margin-top:2px}';
		wp_register_style( 'jaam-order-admin', false, array(), (string) filemtime( get_theme_file_path( $script ) ) );
		wp_enqueue_style( 'jaam-order-admin' );
		wp_add_inline_style( 'jaam-order-admin', $css );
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
