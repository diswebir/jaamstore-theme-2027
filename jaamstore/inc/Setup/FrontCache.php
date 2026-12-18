<?php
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

declare( strict_types=1 );

namespace JaamStore\Setup;

/**
 * Front cache.
 */
final class FrontCache {

	/** TTL کش (ثانیه) — ۱۲ ساعت. */
	public const TTL = 43200;

	/** کلیدهای کش. */
	private const KEYS = array(
		'megamenu' => 'jaam_cache_megamenu_v1',
		'families' => 'jaam_cache_families_v1',
	);

	/**
	 * Memo درون‌درخواستی کش‌ها.
	 *
	 * @var array<string,mixed>
	 */
	private static $memo = array();

	/** ثبت هوک‌های باطل‌سازی. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'save_post', array( __CLASS__, 'flush_all' ) );
		add_action( 'delete_post', array( __CLASS__, 'flush_all' ) );
		add_action( 'created_term', array( __CLASS__, 'flush_all' ) );
		add_action( 'edited_term', array( __CLASS__, 'flush_all' ) );
		add_action( 'delete_term', array( __CLASS__, 'flush_all' ) );
		add_action( 'switch_theme', array( __CLASS__, 'flush_all' ) );
		add_action( 'updated_option', array( __CLASS__, 'maybe_flush_option' ), 10, 2 );
		add_action( 'added_option', array( __CLASS__, 'maybe_flush_option' ), 10, 2 );
	}

	/**
	 * خواندن از کش یا تولید و ذخیره.
	 *
	 * @param string   $bucket   نام باکت (megamenu|families)
	 * @param callable $producer سازنده مقدار در نبود کش
	 * @return mixed
	 */
	/**
	 * Remember.
	 *
	 * @param string   $bucket Bucket.
	 * @param callable $producer Producer.
	 * @return mixed
	 */
	public static function remember( string $bucket, callable $producer ) {
		if ( array_key_exists( $bucket, self::$memo ) ) {
			return self::$memo[ $bucket ];
		}

		$key = self::KEYS[ $bucket ] ?? null;
		if ( null === $key || ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			$value                 = $producer();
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
	/**
	 * Flush all.
	 *
	 * @return void
	 */
	public static function flush_all(): void {
		self::$memo = array();
		if ( function_exists( 'delete_transient' ) ) {
			foreach ( self::KEYS as $key ) {
				delete_transient( $key );
			}
		}
	}

	/** باطل‌سازی هنگام تغییر آپشن تنظیمات قالب. */
	/**
	 * Maybe flush option.
	 *
	 * @param mixed $option_name Option name.
	 * @return void
	 */
	public static function maybe_flush_option( $option_name ): void {
		if ( 'jaamstore_options' === (string) $option_name ) {
			self::flush_all();
		}
	}
}
