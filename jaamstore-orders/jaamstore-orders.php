<?php
/**
 * Plugin Name:       JaamStore Orders
 * Plugin URI:        https://jaamstore.ir
 * Description:       اعلام سازگاری جم‌استور با HPOS و بلاک‌های ووکامرس و جستجوی کد پیگیری/موبایل در لیست سفارش‌های پیشخوان (کلاسیک و HPOS).
 * Version:           1.0.0
 * Author:            JaamStore
 * Author URI:        https://jaamstore.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jaamstore-orders
 * Requires at least: 6.4
 * Requires PHP:      8.0
 *
 * @package JaamStoreOrders
 */

declare( strict_types=1 );

/**
 * اعلام سازگاری با HPOS و بلاک‌های سبد/تسویه ووکامرس.
 *
 * سایت جم‌استور سفارش‌ها را با API استاندارد ووکامرس می‌سازد و برای
 * سبد/تسویه قالب‌های کلاسیک PHP دارد؛ بدون این اعلام، ووکامرس هنگام
 * فعال‌سازی HPOS هشدار ناسازگاری نمایش می‌دهد. هوک روی
 * before_woocommerce_init است تا فقط وقتی کلاس FeaturesUtil حاضر
 * باشد اجرا شود.
 */
add_action( 'before_woocommerce_init', 'jaamstore_orders_declare_compatibility' );

/**
 * Declare WooCommerce compatibility (HPOS + cart/checkout blocks).
 *
 * @return void
 */
function jaamstore_orders_declare_compatibility(): void {
	if ( ! class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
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
add_filter( 'woocommerce_shop_order_search_fields', 'jaamstore_orders_extend_search_meta_keys' );
add_filter( 'woocommerce_order_table_search_query_meta_keys', 'jaamstore_orders_extend_search_meta_keys' );

/**
 * Extend order search meta keys with tracking code and customer mobile.
 *
 * @param array<mixed> $meta_keys Meta keys.
 * @return array<mixed>
 */
function jaamstore_orders_extend_search_meta_keys( array $meta_keys ): array {
	foreach ( array( '_jaam_tracking_code', '_jaam_mobile' ) as $key ) {
		if ( ! in_array( $key, $meta_keys, true ) ) {
			$meta_keys[] = $key;
		}
	}
	return $meta_keys;
}

/**
 * تطبیق دقیق عبارت JM در کوئری اصلی لیست کلاسیک سفارش‌ها.
 *
 * @param mixed $query WP_Query.
 */
add_action( 'pre_get_posts', 'jaamstore_orders_filter_search' );

/**
 * Filter classic order list query by exact JM tracking code.
 *
 * @param mixed $query Query.
 * @return void
 */
function jaamstore_orders_filter_search( $query ): void {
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
