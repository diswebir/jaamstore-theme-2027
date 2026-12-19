<?php
/**
 * هرس فرانت‌اند (فاز ۸ گام ۲): حذف دارایی‌های اضافی ووکامرس/jQuery بیرون بافت
 * فروشگاهی و بارگذاری defer برای اسکریپت‌های قالب (Vanilla JS، بدون وابستگی).
 *
 * جریمه‌زدایی محافظه‌کارانه است: هر هندلی که اسکریپت دیگری به آن وابسته باشد،
 * توسط خود هسته WP دوباره چاپ می‌شود؛ پس حذف jQuery فقط وقتی اثر دارد که
 * هیچ اسکریپت فعالی به آن نیاز نداشته باشد (صفحات محتوا/خانه).
 *
 * @package JaamStore
 * @subpackage Setup
 */

declare( strict_types=1 );

namespace JaamStore\Setup;

/**
 * Frontend performance.
 */
final class FrontendPerformance {

	/** ثبت هوک‌های هرس و defer. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'prune_scripts' ), 100 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'add_defer' ), 10, 2 );
	}

	/** آیا بافت فروشگاهی ووکامرس است؟ (محصول/آرشیو/سبد/تسویه/حساب) */
	/**
	 * Is shop context.
	 *
	 * @return bool
	 */
	public static function is_shop_context(): bool {
		foreach ( array( 'is_product', 'is_shop', 'is_product_category', 'is_product_tag', 'is_cart', 'is_checkout', 'is_account_page' ) as $fn ) {
			if ( function_exists( $fn ) && $fn() ) {
				return true;
			}
		}
		return false;
	}

	/** آیا بافت سبد/تسویه/حساب است؟ (نیازمند قطعات سبد و select2 ووکامرس) */
	/**
	 * Is transactional context.
	 *
	 * @return bool
	 */
	public static function is_transactional_context(): bool {
		foreach ( array( 'is_cart', 'is_checkout', 'is_account_page' ) as $fn ) {
			if ( function_exists( $fn ) && $fn() ) {
				return true;
			}
		}
		return false;
	}

	/** حذف اسکریپت‌های اضافی بر اساس بافت جاری. */
	/**
	 * Prune scripts.
	 *
	 * @return void
	 */
	public static function prune_scripts(): void {
		if ( ! function_exists( 'wp_dequeue_script' ) ) {
			return;
		}

		// قطعات سبد ووکامرس فقط در مسیر خرید لازم است؛ سبد قالب با REST کار می‌کند.
		if ( ! self::is_transactional_context() ) {
			wp_dequeue_script( 'wc-cart-fragments' );
			wp_dequeue_script( 'select2' );
		}

		// jQuery و migrate فقط بیرون بافت فروشگاهی حذف می‌شوند؛ فرم تغییرگونه
		// محصول ووکامرس به آن‌ها وابسته است و نباید در صفحه محصول حذف شوند.
		if ( ! self::is_shop_context() ) {
			wp_dequeue_script( 'jquery-migrate' );
			wp_dequeue_script( 'jquery' );
		}
	}

	/**
	 * افزودن defer به تگ اسکریپت‌های قالب (همه jaamstore-*).
	 *
	 * @param string $tag    تگ اسکریپت ساخته‌شده توسط وردپرس
	 * @param string $handle هندل اسکریپت
	 */
	/**
	 * Add defer.
	 *
	 * @param string $tag Tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function add_defer( string $tag, string $handle ): string {
		if ( 0 !== strpos( $handle, 'jaamstore-' ) ) {
			return $tag;
		}
		if ( false !== strpos( $tag, ' defer' ) || false !== strpos( $tag, ' async' ) ) {
			return $tag;
		}
		return str_replace( ' src=', ' defer src=', $tag );
	}
}
