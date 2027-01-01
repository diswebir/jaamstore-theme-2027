<?php
declare(strict_types=1);
namespace JaamStore\Commerce;
use JaamStore\Catalog\{ProductAdapter, ProductImages};
use WP_Error;

/** Coordinate customer state with the current WooCommerce cart. */
final class Sessions {

	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action( 'after_switch_theme', array( self::class, 'install' ) );
		add_action( 'switch_theme', static fn() => wp_clear_scheduled_hook( 'jaam_cleanup' ) );
		add_action( 'wp_login', array( self::class, 'rotate_cookie' ) );
		add_action( 'wp_logout', array( self::class, 'rotate_cookie' ) );
		add_action( 'init', static fn() => self::install( false ) );
		// Keep Woo's native cart alive for the same window, including variation data.
		add_filter( 'wc_session_expiration', static fn() => 90 * DAY_IN_SECONDS );
		add_filter( 'wc_session_expiring', static fn() => 89 * DAY_IN_SECONDS );
		add_filter(
			'woocommerce_add_to_cart_validation',
			static function ( $valid, $id, $quantity, $variation_id = 0 ) {
				if ( ! $valid || ! self::cart() ) {
					return $valid;
				}
				$qty = (int) $quantity;
				if ( $qty < 1 ) {
					wc_add_notice( __( 'تعداد انتخاب‌شده معتبر نیست.', 'jaamstore' ), 'error' );
					return false;
				}
				$target  = (int) ( $variation_id ? $variation_id : $id );
				$product = self::product( $target );
				if ( ! $product || ! ProductAdapter::offer( $product )['canOrder'] ) {
					wc_add_notice( __( 'این کالا در حال حاضر قابل خرید نیست.', 'jaamstore' ), 'error' );
					return false;
				}
				$stock_id  = $product->get_stock_managed_by_id();
				$total_qty = $qty;
				$line_qty  = $qty;
				foreach ( WC()->cart->get_cart() as $line ) {
					$line_target = (int) ( \JaamStore\Meta::populated( $line['variation_id'] ) ?? $line['product_id'] );
					if ( $line_target === $target ) {
						$line_qty += (int) $line['quantity'];
					}
					$line_product = self::product( $line_target );
					if ( $line_product && $line_product->get_stock_managed_by_id() === $stock_id ) {
						$total_qty += (int) $line['quantity'];
					}
				}
				if ( $line_qty > 20 ) {
					wc_add_notice( __( 'حداکثر تعداد مجاز هر کالا ۲۰ عدد است', 'jaamstore' ), 'error' );
					return false;
				}
				if ( ! Orders::available_stock_ok( $product, $total_qty ) ) {
					wc_add_notice( __( 'موجودی این کالا کافی نیست.', 'jaamstore' ), 'error' );
					return false;
				}
				return true;
			},
			10,
			4
		);
		add_action(
			'jaam_cleanup',
			static function () {
				global $wpdb;
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_sessions WHERE expires <= %d", time() ) );
			}
		);
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'jaamstore/v1',
					'/state',
					array(
						'methods'             => 'GET,POST',
						'permission_callback' => array( self::class, 'permit' ),
						'callback'            => array( self::class, 'handle' ),
					)
				);
			}
		);
	}
	/** Create or migrate the required database tables. */
	public static function install( bool $verify = true ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'jaam_sessions';
		if ( get_option( 'jaam_session_schema' ) !== '1' || ( $verify && $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			self::reset_legacy_table( $table );
			dbDelta(
				"CREATE TABLE $table (
				session_key char(64) NOT NULL,
				user_id bigint unsigned NOT NULL,
				payload longtext NOT NULL,
				expires bigint unsigned NOT NULL,
				PRIMARY KEY  (session_key),
				KEY expires (expires)
			) " . $wpdb->get_charset_collate() . ';'
			);
			if ( ! $wpdb->last_error && $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				update_option( 'jaam_session_schema', '1' );
			}
		}
		if ( ! wp_next_scheduled( 'jaam_cleanup' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'jaam_cleanup' );
		}
	}
	/** Drop an incompatible pre-2.x jaam_sessions table before dbDelta recreates it. */
	private static function reset_legacy_table( string $table ): void {
		global $wpdb;
		$exists = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $exists ) {
			$pk_rows = $wpdb->get_results( $wpdb->prepare( "SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $table ), ARRAY_A );
			$pk_cols = is_array( $pk_rows )
				? array_values( array_map( static fn( array $row ): string => (string) ( $row['Column_name'] ?? '' ), $pk_rows ) )
				: array();
			if ( array( 'session_key' ) !== $pk_cols ) {
				// Legacy pre-2.x schema uses PRIMARY KEY (session_id) with NOT NULL columns lacking defaults; sessions are ephemeral.
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
			}
		}
		$wpdb->last_error = '';
	}
	/** Check the session request origin and REST credentials. */
	public static function permit( \WP_REST_Request $request ): bool {
		$origin   = \JaamStore\Meta::populated( $request->get_header( 'origin' ) ) ?? get_http_origin();
		$home     = wp_parse_url( home_url() );
		$expected =
			$home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return function_exists( 'WC' ) &&
			( ! $origin || $origin === $expected ) &&
			(bool) wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ) ?? '', 'wp_rest' );
	}
	/** Clear/expire jaam_session cookie on login/logout to prevent cross-account reuse on shared browsers. */
	public static function rotate_cookie(): void {
		if ( ! headers_sent() ) {
			setcookie(
				'jaam_session',
				'',
				array(
					'expires'  => time() - HOUR_IN_SECONDS,
					'path'     => '/',
					'httponly' => true,
					'secure'   => is_ssl(),
					'samesite' => 'Lax',
				)
			);
		}
		unset( $_COOKIE['jaam_session'] );
	}
	/** Hash the current account or anonymous cookie identity. */
	public static function key(): string {
		$token = sanitize_text_field( wp_unslash( $_COOKIE['jaam_session'] ?? '' ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			$token = bin2hex( random_bytes( 32 ) );
			if ( ! headers_sent() ) {
				setcookie(
					'jaam_session',
					$token,
					array(
						'expires'  => time() + 90 * DAY_IN_SECONDS,
						'path'     => '/',
						'httponly' => true,
						'secure'   => is_ssl(),
						'samesite' => 'Lax',
					)
				);
			}
			$_COOKIE['jaam_session'] = $token;
		}
		return hash_hmac( 'sha256', is_user_logged_in() ? 'user:' . get_current_user_id() : $token, wp_salt() );
	}
	/** WooCommerce does not initialize the cart on every REST request. */
	public static function cart(): ?\WC_Cart {
		return function_exists( 'WC' ) ? WC()->cart : null;
	}

	/** Return a published product or variation without a password barrier. */
	public static function product( int $id ): ?\WC_Product {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return null;
		}
		$parent = $p->is_type( 'variation' ) ? $p->get_parent_id() : $id;
		if (
			get_post_status( $parent ) !== 'publish' ||
			$p->get_status() !== 'publish' ||
			get_post_field( 'post_password', $parent ) !== ''
		) {
			return null;
		}
		return $p;
	}
	/**
	 * @param array<int,int> $ids
	 * @return array<int,array<string,mixed>>
	 */
	private static function cards( array $ids, bool $specs ): array {
		if ( ! $ids ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'    => 'product',
				'post_status'  => 'publish',
				'has_password' => false,
				'post__in'     => $ids,
				'orderby'      => 'post__in',
				'numberposts'  => count( $ids ),
			)
		);
		ProductImages::prime( $posts );
		$cards = array();
		foreach ( $posts as $post ) {
			$p = wc_get_product( $post->ID );
			if ( ! $p || $p->get_catalog_visibility() === 'hidden' ) {
				continue;
			}
			$data = ProductAdapter::card( $p );
			$card = array_intersect_key(
				$data,
				array_flip(
					array(
						'id',
						'title',
						'name',
						'url',
						'image',
						'caption',
						'price',
						'regular',
						'mode',
						'brand',
						'storage',
						'ram',
						'colors',
						'slug',
					)
				),
			);
			if ( $specs ) {
				$card['specs'] = $data['groups'];
			}
			$cards[] = $card;
		}
		return $cards;
	}
	/** Build the shared REST validation error response. */
	public static function error( string $message = '', int $status = 400 ): WP_Error {
		return new WP_Error( 'jaam_invalid', $message ? $message : __( 'اطلاعات نامعتبر است', 'jaamstore' ), array( 'status' => $status ) );
	}
	/**
	 * @param array<int,mixed> $rows
	 */
	private static function change( array $rows ): bool|WP_Error {
		$cart     = WC()->cart;
		$existing = $cart->get_cart();
		if ( count( $rows ) > 100 || ! array_is_list( $rows ) ) {
			return self::error();
		}
		// New simple items use IDs. Updates use Woo line keys to disambiguate variations.
		if ( count( $rows ) === 1 && isset( $rows[0]['id'] ) && ! isset( $rows[0]['key'] ) ) {
			$id  = $rows[0]['id'];
			$qty = $rows[0]['quantity'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || ! is_int( $qty ) || $qty < 1 || $qty > 20 ) {
				return self::error();
			}
			$p = self::product( $id );
			if (
				! $p ||
				! $p->is_type( 'simple' ) ||
				( $qty > 1 && $p->is_sold_individually() ) ||
				! $p->is_visible() ||
				! ProductAdapter::offer( $p )['canOrder'] ||
				! Orders::available_stock_ok( $p, $qty )
			) {
				return self::error();
			}
			foreach ( $existing as $key => $line ) {
				if ( (int) $line['product_id'] === $id ) {
					return self::change(
						array(
							array(
								'key'      => $key,
								'quantity' => $qty,
							),
						)
					);
				}
			}
			if (
				! apply_filters( 'woocommerce_add_to_cart_validation', true, $id, $qty ) ||
				! $cart->add_to_cart( $id, $qty )
			) {
				return self::error();
			}
			return true;
		}
		$changes = array();
		foreach ( $rows as $row ) {
			$qty = $row['quantity'] ?? null;
			$key = $row['key'] ?? '';
			if (
				! is_string( $key ) ||
				! is_int( $qty ) ||
				$qty < 0 ||
				$qty > 20 ||
				! isset( $existing[ $key ] ) ||
				isset( $changes[ $key ] )
			) {
				return self::error();
			}
			// Respect the same extension veto as Woo's cart form before mutating any row.
			if ( $qty !== $existing[ $key ]['quantity'] && ! apply_filters( 'woocommerce_update_cart_validation', true, $key, $existing[ $key ], $qty ) ) {
				return self::error();
			}
			$changes[ $key ] = $qty;
		}
		// Removal must remain possible even when another line has sold out.
		$removing = ! array_filter( $changes );
		$totals   = array();
		foreach ( $existing as $key => $line ) {
			$qty = $changes[ $key ] ?? $line['quantity'];
			if ( ! $qty || $removing ) {
				continue;
			}
			$p = self::product( (int) ( \JaamStore\Meta::populated( $line['variation_id'] ) ?? $line['product_id'] ) );
			if ( ! $p || ! ProductAdapter::offer( $p )['canOrder'] || ( $p->is_sold_individually() && $qty > 1 ) ) {
				return self::error( __( 'محصول قابل خرید نیست', 'jaamstore' ) );
			}
			$stock            = $p->get_stock_managed_by_id();
			$totals[ $stock ] = ( $totals[ $stock ] ?? 0 ) + $qty;
			if ( ! Orders::available_stock_ok( $p, $totals[ $stock ] ) ) {
				return self::error( __( 'موجودی کافی نیست', 'jaamstore' ) );
			}
		}
		foreach ( $changes as $key => $qty ) {
			if ( ! $cart->set_quantity( $key, $qty, false ) ) {
				$cart->calculate_totals();
				return self::error();
			}
		}
		$cart->calculate_totals();
		return true;
	}
	/** Read or update the customer state and WooCommerce cart. */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		if ( ! self::cart() ) {
			wc_load_cart();
		}
		$key   = self::key();
		$table = $wpdb->prefix . 'jaam_sessions';
		$saved =
			\JaamStore\Meta::populated(
				json_decode(
					(string) $wpdb->get_var(
						$wpdb->prepare(
							'SELECT payload FROM %i WHERE session_key=%s AND expires>%d',
							$table,
							$key,
							time(),
						),
					),
					true,
				)
			) ??
			array();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$previous = $saved;
		$input    = $request->get_method() === 'POST' ? $request->get_json_params() : array();
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'favorites', 'compare', 'cart' ) ) ) {
			return self::error();
		}
		$out = array();
		foreach ( array(
			'favorites' => 100,
			'compare'   => 4,
		) as $name => $max ) {
			if ( array_key_exists( $name, $input ) ) {
				$ids = $input[ $name ];
			} else {
				// Repair only persisted lists; keep the REST write contract strict.
				$stored = $saved[ $name ] ?? array();
				$ids    = is_array( $stored ) ? array_filter( $stored, static fn( $id ) => is_int( $id ) && $id > 0 ) : array();
				$ids    = array_slice( array_values( array_unique( $ids ) ), 0, $max );
			}
			if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > $max ) {
				return self::error();
			}
			foreach ( $ids as $id ) {
				if ( ! is_int( $id ) || $id < 1 ) {
					return self::error();
				}
			}
			$out[ $name ]   = self::cards( array_unique( $ids ), 'compare' === $name );
			$saved[ $name ] = array_column( $out[ $name ], 'id' );
		}
		if ( array_key_exists( 'cart', $input ) ) {
			if ( ! is_array( $input['cart'] ) ) {
				return self::error();
			}
			$ok = self::change( $input['cart'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		// Native WooCommerce owns variation attributes, persistent user carts and checkout.
		$saved['cart'] = array();
		$out['cart']   = array();
		foreach ( WC()->cart->get_cart() as $line_key => $line ) {
			$id = (int) ( \JaamStore\Meta::populated( $line['variation_id'] ) ?? $line['product_id'] );
			$p  = self::product( $id );
			if ( ! $p ) {
				continue;
			}
			$saved['cart'][] = array(
				'id'       => $id,
				'quantity' => $line['quantity'],
			);
			$out['cart'][]   = array(
				'key'      => $line_key,
				'quantity' => $line['quantity'],
				'parent'   => $line['product_id'],
				'product'  => ProductAdapter::card( $p ),
			);
		}
		if ( $input && $previous !== $saved ) {
			if (
				false ===
				$wpdb->replace(
					$table,
					array(
						'session_key' => $key,
						'user_id'     => get_current_user_id(),
						'expires'     => time() + 90 * DAY_IN_SECONDS,
						'payload'     => wp_json_encode( $saved ),
					)
				)
			) {
				return self::error( __( 'ذخیره انجام نشد', 'jaamstore' ), 500 );
			}
		}
		return new \WP_REST_Response( $out, 200, array( 'Cache-Control' => 'private, no-store' ) );
	}
}
