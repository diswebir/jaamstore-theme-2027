<?php
declare( strict_types=1 );
/**
 * محدودکننده نرخ درخواست (فاز ۸ گام ۲) با Transient وردپرس.
 *
 * کلید بر اساس هش bucket+IP ساخته می‌شود تا آی‌پی خام در کلید ذخیره نشود.
 * اگر API ترنزینت در دسترس نباشد، fail-open است (هرگز درخواست مشروع را رد نمی‌کند).
 *
 * @package JaamStore
 * @subpackage Orders
 */

namespace JaamStore\Orders;

final class RateLimiter {

	/** پیشوند کلیدهای ترنزینت. */
	private const PREFIX = 'jaam_rl_';

	/**
	 * ثبت یک تلاش و بررسی سقف در پنجره زمانی.
	 *
	 * @param string $bucket    نام عملیات (مثلاً orders_create / orders_track)
	 * @param string $ip        آی‌پی کلاینت
	 * @param int    $limit     حداکثر تلاش مجاز در پنجره
	 * @param int    $window    طول پنجره (ثانیه)
	 * @return bool true اگر تلاش مجاز است، false اگر از سقف رد شده
	 */
	public static function hit( string $bucket, string $ip, int $limit, int $window ): bool {
		if ( $limit < 1 || ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			return true;
		}

		$key = self::key( $bucket, $ip );
		$entry = get_transient( $key );
		$now = time();

		if ( ! is_array( $entry ) || ! isset( $entry['count'], $entry['reset_at'] ) || (int) $entry['reset_at'] <= $now ) {
			$entry = [ 'count' => 0, 'reset_at' => $now + $window ];
		}

		$entry['count'] = (int) $entry['count'] + 1;
		$ttl = max( 1, (int) $entry['reset_at'] - $now );
		set_transient( $key, $entry, $ttl );

		return $entry['count'] <= $limit;
	}

	/** پاک‌کردن شمارنده یک bucket/IP (برای تست و ابزارهای ادمین). */
	public static function reset( string $bucket, string $ip ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::key( $bucket, $ip ) );
		}
	}

	/** آی‌پی کلاینت از هدرهای استاندارد (قابل override در تست). */
	public static function client_ip(): string {
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			// فقط REMOTE_ADDR معتبر است؛ X-Forwarded-For قابل جعل است و مبنای تصمیم نیست.
			return trim( (string) $_SERVER['REMOTE_ADDR'] );
		}
		return '0.0.0.0';
	}

	/** کلید ترنزینت هش‌شده (حداکثر ۱۷۲ نویسه مجاز وردپرس). */
	private static function key( string $bucket, string $ip ): string {
		return self::PREFIX . substr( hash( 'sha256', $bucket . '|' . $ip ), 0, 40 );
	}
}
