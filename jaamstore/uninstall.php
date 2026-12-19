<?php
/**
 * حذف کامل داده‌های قالب هنگام حذف قالب از وردپرس (بند G ممیزی سخت‌گیرانه) — opt-in.
 *
 * وردپرس این فایل را فقط هنگام «حذف» قالب اجرا می‌کند. برای اینکه حذف داده
 * تصادفی نباشد، پاک‌سازی فقط وقتی انجام می‌شود که ثابت
 * JAAMSTORE_REMOVE_DATA_ON_UNINSTALL در wp-config روی true تنظیم شده باشد؛
 * در غیر این صورت فایل هیچ کاری نمی‌کند و همه داده‌ها (تنظیمات، ایندکس،
 * نشست‌ها) برای نصب دوباره قالب حفظ می‌شوند.
 *
 * در صورت فعال‌بودن opt-in پاک می‌شود:
 *   - جدول‌های wp_jaam_catalog_index و wp_jaam_sessions
 *   - همه آپشن‌های jaamstore_* (تنظیمات، نسخه‌ها، کرسر بازسازی، نشانگر برگه‌ها)
 *   - همه متاهای ‎_jaam_*‎ روی محصولات/برگه‌ها (ایندکس جستجو، برند، قیمت و…)
 *   - ترنزینت‌های jaam_* (کش کاتالوگ/مگامنو/خانواده‌ها)
 *   - رویداد کرون هرس نشست‌ها (jaam_sessions_prune)
 *
 * @package JaamStore
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'JAAMSTORE_REMOVE_DATA_ON_UNINSTALL' ) || ! JAAMSTORE_REMOVE_DATA_ON_UNINSTALL ) {
	return;
}

global $wpdb;

if ( isset( $wpdb ) && is_object( $wpdb ) ) {
	$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';

	// جدول‌های اختصاصی تایپ‌دار.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $prefix . 'jaam_catalog_index' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $prefix . 'jaam_sessions' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.

	// آپشن‌ها و ترنزینت‌ها (ترنزینت در جدول options با پیشوند _transient_ ذخیره می‌شود).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'jaamstore_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_jaam_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_jaam_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.

	// متاهای ایندکس روی همه پست‌ها.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_jaam_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- حذف داده‌های خود قالب در uninstall با prepare و نام جدول %i.
}

// رویداد کرون هرس نشست‌ها.
if ( function_exists( 'wp_unschedule_hook' ) ) {
	wp_unschedule_hook( 'jaam_sessions_prune' );
} elseif ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	while ( true ) {
		$timestamp = wp_next_scheduled( 'jaam_sessions_prune' );
		if ( false === $timestamp ) {
			break;
		}
		wp_unschedule_event( $timestamp, 'jaam_sessions_prune' );
	}
}
