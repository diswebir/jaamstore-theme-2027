<?php
declare( strict_types=1 );
/**
 * کش گذرای فرانت‌اند (فاز ۸ گام ۲): مگامنو و خانواده‌های دسته.
 *
 * دو لایه: memo درون‌درخواستی + Transient دوازده‌ساعته. باطل‌سازی روی هر
 * رویدادی که می‌تواند خروجی را عوض کند: ذخیره/حذف محصول و دسته، تغییر
 * تنظیمات قالب و جابه‌جایی قالب.
 *
 * @package JaamStore
 * @subpackage Setup
 */

namespace JaamStore\Setup;

final class FrontCache {

	/** TTL کش (ثانیه) — ۱۲ ساعت. */
	public const TTL = 43200;

	/** کلیدهای کش. */
	private const KEYS = [
		'megamenu'  => 'jaam_cache_megamenu_v1',
		'families'  => 'jaam_cache_families_v1',
	];

	/** memo درون‌درخواستی. */
	private static $memo = [];

	/** ثبت هوک‌های باطل‌سازی. */
	public static function register(): void {
		add_action( 'save_post', [ __CLASS__, 'flush_all' ] );
		add_action( 'delete_post', [ __CLASS__, 'flush_all' ] );
		add_action( 'created_term', [ __CLASS__, 'flush_all' ] );
		add_action( 'edited_term', [ __CLASS__, 'flush_all' ] );
		add_action( 'delete_term', [ __CLASS__, 'flush_all' ] );
		add_action( 'switch_theme', [ __CLASS__, 'flush_all' ] );
		add_action( 'updated_option', [ __CLASS__, 'maybe_flush_option' ], 10, 2 );
		add_action( 'added_option', [ __CLASS__, 'maybe_flush_option' ], 10, 2 );
	}

	/**
	 * خواندن از کش یا تولید و ذخیره.
	 *
	 * @param string   $bucket   نام باکت (megamenu|families)
	 * @param callable $producer سازنده مقدار در نبود کش
	 * @return mixed
	 */
	public static function remember( string $bucket, callable $producer ) {
		if ( array_key_exists( $bucket, self::$memo ) ) {
			return self::$memo[ $bucket ];
		}

		$key = self::KEYS[ $bucket ] ?? null;
		if ( null === $key || ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			$value = $producer();
			self::$memo[ $bucket ] = $value;
			return $value;
		}

		$cached = get_transient( $key );
		if ( false !== $cached ) {
			self::$memo[ $bucket ] = $cached;
			return $cached;
		}

		$value = $producer();
		set_transient( $key, $value, self::TTL );
		self::$memo[ $bucket ] = $value;
		return $value;
	}

	/** پاک‌کردن همه باکت‌های کش (ترنزینت و memo). */
	public static function flush_all(): void {
		self::$memo = [];
		if ( function_exists( 'delete_transient' ) ) {
			foreach ( self::KEYS as $key ) {
				delete_transient( $key );
			}
		}
	}

	/** باطل‌سازی هنگام تغییر آپشن تنظیمات قالب. */
	public static function maybe_flush_option( $option_name, $value = null ): void {
		if ( 'jaamstore_options' === (string) $option_name ) {
			self::flush_all();
		}
	}
}
