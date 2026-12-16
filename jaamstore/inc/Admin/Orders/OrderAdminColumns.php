<?php
declare( strict_types=1 );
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

namespace JaamStore\Admin\Orders;

class OrderAdminColumns {

	/** شناسه ستون کد پیگیری. */
	public const CODE_COLUMN = 'jaam_tracking_code';

	/** شناسه ستون موبایل. */
	public const MOBILE_COLUMN = 'jaam_mobile';

	/** ثبت هوک‌ها. */
	public static function register(): void {
		// جدول کلاسیک (posts).
		add_filter( 'manage_edit-shop_order_columns', [ __CLASS__, 'add_columns' ] );
		add_action( 'manage_edit-shop_order_custom_column', [ __CLASS__, 'render_classic_column' ], 10, 2 );

		// جدول HPOS.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', [ __CLASS__, 'add_columns' ] );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ __CLASS__, 'render_hpos_column' ], 10, 2 );

		// جستجوی JM در لیست سفارش‌ها.
		add_action( 'pre_get_posts', [ __CLASS__, 'filter_search' ] );
	}

	/**
	 * افزودن ستون‌ها بعد از «سفارش».
	 *
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public static function add_columns( array $columns ): array {
		$extra = [
			self::CODE_COLUMN   => __( 'کد پیگیری جم', 'jaamstore' ),
			self::MOBILE_COLUMN => __( 'موبایل مشتری', 'jaamstore' ),
		];

		if ( ! isset( $columns['order_number'] ) ) {
			return array_merge( $columns, $extra );
		}

		$out = [];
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
	 * @param string      $column
	 * @param mixed       $order آبجکت WC_Order.
	 */
	public static function render_hpos_column( string $column, $order ): void {
		if ( self::CODE_COLUMN !== $column && self::MOBILE_COLUMN !== $column ) {
			return;
		}
		self::render_column_value( $column, $order );
	}

	/** چاپ مقدار سلول (بدون سفارش هم خالی می‌ماند). */
	private static function render_column_value( string $column, $order ): void {
		if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}

		if ( self::CODE_COLUMN === $column ) {
			$code_raw = $order->get_meta( '_jaam_tracking_code' );
			$code = is_scalar( $code_raw ) ? (string) $code_raw : '';
			if ( '' !== $code ) {
				echo esc_html( $code );
			}
			return;
		}

		$mobile = '';
		if ( method_exists( $order, 'get_billing_phone' ) ) {
			$phone_raw = $order->get_billing_phone();
			$mobile = is_scalar( $phone_raw ) ? (string) $phone_raw : '';
		}
		if ( '' === trim( $mobile ) ) {
			$meta_mobile = $order->get_meta( '_jaam_mobile' );
			$mobile = is_scalar( $meta_mobile ) ? (string) $meta_mobile : '';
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
		$search = trim( is_scalar( $search_raw ) ? (string) $search_raw : '' );
		if ( '' === $search || 0 !== stripos( $search, 'JM' ) ) {
			return;
		}

		$query->set( 'meta_key', '_jaam_tracking_code' );
		$query->set( 'meta_value', strtoupper( $search ) );
		$query->set( 's', '' );
	}
}
