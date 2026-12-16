<?php
/**
 * jaamstore — ابزارهای کلاسیک مدیریت سفارش در پیشخوان (فاز ۶).
 *
 * - وضعیت سفارشی «در انتظار تماس و تأیید» (در `Setup\OrderStatus`).
 * - ستون «کد پیگیری جم استور (JM...)» و «موبایل مشتری» با لینک تماس.
 * - جستجوی مستقیم کد `JM...` در باکس جستجوی سفارش‌های ووکامرس.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Setup\OrderStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderAdminColumns {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		// لیست کلاسیک (post_type = shop_order).
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );

		// HPOS (صفحهٔ سفارش‌های ووکامرس).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_hpos_column' ), 10, 2 );

		// جستجوی کد پیگیری در باکس جستجوی ووکامرس.
		add_filter( 'woocommerce_shop_order_search_fields', array( __CLASS__, 'search_fields' ) );
		add_filter( 'posts_search', array( __CLASS__, 'posts_search' ), 10, 2 );
	}

	/**
	 * افزودن ستون‌ها به جدول سفارش‌ها.
	 *
	 * @param array<string, string> $columns ستون‌های جاری.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_total' === $key || 'wc_order_date' === $key || 'date' === $key ) {
				$out['jaam_tracking'] = __( 'کد پیگیری جم استور', 'jaamstore' );
				$out['jaam_phone']    = __( 'موبایل مشتری', 'jaamstore' );
			}
		}
		// اگر هیچ نقطهٔ اتصالی پیدا نشد → اضافه در انتها.
		if ( ! isset( $out['jaam_tracking'] ) ) {
			$out['jaam_tracking'] = __( 'کد پیگیری جم استور', 'jaamstore' );
			$out['jaam_phone']    = __( 'موبایل مشتری', 'jaamstore' );
		}

		return $out;
	}

	/**
	 * محتوای ستون‌ها (لیست کلاسیک).
	 *
	 * @param string $column  نام ستون.
	 * @param int    $post_id شناسهٔ پست.
	 */
	public static function render_column( string $column, $post_id ): void {
		if ( ! in_array( $column, array( 'jaam_tracking', 'jaam_phone' ), true ) ) {
			return;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $post_id ) : false;
		if ( ! $order ) {
			return;
		}
		self::echo_cell( $column, $order );
	}

	/**
	 * محتوای ستون‌ها (HPOS).
	 *
	 * @param string $column  نام ستون.
	 * @param object $item    ردیف سفارش.
	 */
	public static function render_hpos_column( string $column, $item ): void {
		if ( ! in_array( $column, array( 'jaam_tracking', 'jaam_phone' ), true ) ) {
			return;
		}
		$order = is_object( $item ) && method_exists( $item, 'get_id' ) ? $item : false;
		if ( ! $order && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $item );
		}
		if ( ! $order ) {
			return;
		}
		self::echo_cell( $column, $order );
	}

	/**
	 * خروجی سلول.
	 *
	 * @param string $column نام ستون.
	 * @param object $order  سفارش.
	 */
	private static function echo_cell( string $column, $order ): void {
		if ( 'jaam_tracking' === $column ) {
			$code = (string) $order->get_meta( OrderStatus::META_TRACKING );
			echo '' !== $code
				? '<code dir="ltr">' . esc_html( $code ) . '</code>'
				: '—'; // phpcs:ignore
			return;
		}

		$phone = (string) $order->get_billing_phone();
		if ( '' === $phone ) {
			echo '—'; // phpcs:ignore
			return;
		}
		printf(
			'<a href="tel:%1$s" dir="ltr">%1$s</a>',
			esc_attr( $phone )
		);
	}

	/**
	 * کلیدهای متای قابل جستجو (HPOS و جستجوی ووکامرس).
	 *
	 * @param string[] $fields کلیدهای جاری.
	 * @return string[]
	 */
	public static function search_fields( array $fields ): array {
		$fields[] = OrderStatus::META_TRACKING;

		return $fields;
	}

	/**
	 * جستجوی مستقیم کد `JM...` در کوئری لیست سفارش‌ها (legacy).
	 *
	 * @param string   $where   شرط SQL جاری.
	 * @param \WP_Query $query کوئری.
	 * @return string
	 */
	public static function posts_search( string $where, $query ): string {
		if ( ! is_admin() || ! $query instanceof \WP_Query || 'shop_order' !== ( $query->get( 'post_type' ) ?? '' ) ) {
			return $where;
		}
		global $wpdb;

		$q = (string) $query->get( 's' );
		$q = trim( $q );
		if ( '' === $q || ! preg_match( '/^[A-Za-z0-9-]{2,32}$/', $q ) ) {
			return $where;
		}

		$like = '%' . $wpdb->esc_like( $q ) . '%';

		return $where . $wpdb->prepare(
			" OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = {$wpdb->posts}.ID AND pm.meta_key = %s AND pm.meta_value LIKE %s)",
			OrderStatus::META_TRACKING,
			$like
		);
	}
}
