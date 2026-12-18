<?php
/**
 * ستون‌های اختصاصی جم‌استور در لیست سفارش‌های پیشخوان کلاسیک (فاز ۶ گام ۳).
 *
 * - ستون «کد پیگیری جم» (متای `_jaam_tracking_code`) و «موبایل مشتری»
 *   (لینک tel:) — برای هر دو جدول کلاسیک و HPOS.
 * - جستجو: اگر عبارت جستجو با JM شروع شود، روی متای کد فیلتر می‌کند.
 *
 * ثبت فقط در ادمین (Bootstrap::register_admin_services).
 *
 * @package JaamStore
 * @subpackage Admin\Orders
 */

declare( strict_types=1 );

namespace JaamStore\Admin\Orders;

/**
 * Order admin columns.
 */
class OrderAdminColumns {

	/** شناسه ستون کد پیگیری. */
	public const CODE_COLUMN = 'jaam_tracking_code';

	/** شناسه ستون موبایل. */
	public const MOBILE_COLUMN = 'jaam_mobile';

	/** ثبت هوک‌ها. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		// جدول کلاسیک (posts). ستون‌ها با هوک صفحهٔ edit-shop_order می‌آیند ولی
		// رندر سلول با manage_{post_type}_posts_custom_column هسته فایر می‌شود.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_classic_column' ), 10, 2 );

		// جدول HPOS.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_hpos_column' ), 10, 2 );

		// جستجوی کد JM و موبایل: کلاسیک (postmeta) و HPOS (جدول سفارش‌ها).
		add_filter( 'woocommerce_shop_order_search_fields', array( __CLASS__, 'extend_search_meta_keys' ) );
		add_filter( 'woocommerce_order_table_search_query_meta_keys', array( __CLASS__, 'extend_search_meta_keys' ) );

		// تطبیق دقیق عبارت JM در کوئری اصلی لیست کلاسیک.
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_search' ) );
	}

	/**
	 * افزودن متاهای کد پیگیری و موبایل به فیلدهای جستجوی سفارش ووکامرس.
	 *
	 * برای هر دو ذخیره‌ساز: کلاسیک با `woocommerce_shop_order_search_fields`
	 * و HPOS با `woocommerce_order_table_search_query_meta_keys` جستجو می‌شود.
	 *
	 * @param array<int,string> $meta_keys
	 * @return array<int,string>
	 */
	/**
	 * Extend search meta keys.
	 *
	 * @param array<mixed> $meta_keys Meta keys.
	 * @return array<mixed>
	 */
	public static function extend_search_meta_keys( array $meta_keys ): array {
		foreach ( array( '_jaam_tracking_code', '_jaam_mobile' ) as $key ) {
			if ( ! in_array( $key, $meta_keys, true ) ) {
				$meta_keys[] = $key;
			}
		}
		return $meta_keys;
	}

	/**
	 * افزودن ستون‌ها بعد از «سفارش».
	 *
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	/**
	 * Add columns.
	 *
	 * @param array<mixed> $columns Columns.
	 * @return array<mixed>
	 */
	public static function add_columns( array $columns ): array {
		$extra = array(
			self::CODE_COLUMN   => __( 'کد پیگیری جم', 'jaamstore' ),
			self::MOBILE_COLUMN => __( 'موبایل مشتری', 'jaamstore' ),
		);

		if ( ! isset( $columns['order_number'] ) ) {
			return array_merge( $columns, $extra );
		}

		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_number' === $key ) {
				$out = array_merge( $out, $extra );
			}
		}
		return $out;
	}

	/**
	 * رندر سلول در جدول کلاسیک (شناسه پست).
	 *
	 * @param string $column
	 * @param int    $post_id
	 */
	/**
	 * Render classic column.
	 *
	 * @param string $column Column.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public static function render_classic_column( string $column, int $post_id ): void {
		if ( self::CODE_COLUMN !== $column && self::MOBILE_COLUMN !== $column ) {
			return;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $post_id ) : null;
		self::render_column_value( $column, $order );
	}

	/**
	 * رندر سلول در جدول HPOS (آبجکت سفارش).
	 *
	 * @param string $column
	 * @param mixed  $order آبجکت WC_Order.
	 */
	/**
	 * Render hpos column.
	 *
	 * @param string $column Column.
	 * @param mixed  $order Order.
	 * @return void
	 */
	public static function render_hpos_column( string $column, $order ): void {
		if ( self::CODE_COLUMN !== $column && self::MOBILE_COLUMN !== $column ) {
			return;
		}
		self::render_column_value( $column, $order );
	}

	/** چاپ مقدار سلول (بدون سفارش هم خالی می‌ماند). */
	/**
	 * Render column value.
	 *
	 * @param string $column Column.
	 * @param mixed  $order Order.
	 * @return void
	 */
	private static function render_column_value( string $column, $order ): void {
		if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}

		if ( self::CODE_COLUMN === $column ) {
			$code_raw = $order->get_meta( '_jaam_tracking_code' );
			$code     = is_scalar( $code_raw ) ? (string) $code_raw : '';
			if ( '' !== $code ) {
				echo esc_html( $code );
			}
			return;
		}

		$mobile = '';
		if ( method_exists( $order, 'get_billing_phone' ) ) {
			$phone_raw = $order->get_billing_phone();
			$mobile    = is_scalar( $phone_raw ) ? (string) $phone_raw : '';
		}
		if ( '' === trim( $mobile ) ) {
			$meta_mobile = $order->get_meta( '_jaam_mobile' );
			$mobile      = is_scalar( $meta_mobile ) ? (string) $meta_mobile : '';
		}
		$mobile = trim( $mobile );
		if ( '' === $mobile ) {
			return;
		}
		$tel = preg_replace( '/[^\d+]/', '', $mobile );
		echo '<a href="tel:' . esc_attr( (string) $tel ) . '" dir="ltr">' . esc_html( $mobile ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- هر دو بخش escape شده‌اند.
	}

	/**
	 * فیلتر جستجوی لیست سفارش‌ها: عبارت JM.... روی متای کد.
	 *
	 * @param mixed $query WP_Query.
	 */
	/**
	 * Filter search.
	 *
	 * @param mixed $query Query.
	 * @return void
	 */
	public static function filter_search( $query ): void {
		if ( ! $query || ! method_exists( $query, 'get' ) || ! method_exists( $query, 'set' ) ) {
			return;
		}
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return;
		}
		if ( method_exists( $query, 'is_main_query' ) && ! $query->is_main_query() ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( 'shop_order' !== $post_type ) {
			return;
		}
		$search_raw = $query->get( 's' );
		$search     = trim( is_scalar( $search_raw ) ? (string) $search_raw : '' );
		if ( '' === $search || 0 !== stripos( $search, 'JM' ) ) {
			return;
		}

		$query->set( 'meta_key', '_jaam_tracking_code' );
		$query->set( 'meta_value', strtoupper( $search ) );
		$query->set( 's', '' );
	}
}
