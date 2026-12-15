<?php
/**
 * بارگذاری فونت، CSS و JS فرانت‌اند و پنل ادمین.
 *
 * ترتیب CSS فرانت‌اند عین زنجیره import رفرنس است تا cascade دقیقاً حفظ شود:
 *   fonts ← reset (preflight) ← navigation ← storefront ← shop ← compare
 *   ← content ← orders ← globals (قواعد :root و عمومی رفرنس در انتها)
 * سپس style.css قالب (هدر معرفی؛ rtl.css جایگزین آن در حالت RTL می‌شود).
 *
 * @package JaamStore
 * @subpackage Setup
 */

namespace JaamStore\Setup;

use JaamStore\Bootstrap;

class Enqueue {

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_frontend' ], 10 );
		add_action( 'wp_head', [ __CLASS__, 'preload_main_font' ], 1 );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin' ], 10 );
	}

	private static function version_for( string $relative_path ): string {
		$file = get_template_directory() . '/' . ltrim( $relative_path, '/' );
		if ( is_file( $file ) ) {
			return (string) filemtime( $file );
		}
		return Bootstrap::version();
	}

	private static function css_url( string $relative_path ): string {
		return get_template_directory_uri() . '/' . ltrim( $relative_path, '/' );
	}

	public static function enqueue_frontend(): void {
		$css = 'assets/css';

		// فونت لوکال وزیرمتن (Variable + ایستا) — مشترک سایت و ویرایشگر.
		wp_enqueue_style( 'jaamstore-fonts', self::css_url( $css . '/fonts.css' ), [], self::version_for( $css . '/fonts.css' ) );

		// ماژول‌های رفرنس به ترتیب import در globals.css رفرنس.
		$modules = [
			'jaamstore-reset' => 'reset.css',
			'jaamstore-navigation' => 'navigation.css',
			'jaamstore-storefront' => 'storefront.css',
			'jaamstore-shop' => 'shop.css',
			'jaamstore-compare' => 'compare.css',
			'jaamstore-content' => 'content.css',
			'jaamstore-orders' => 'orders.css',
			'jaamstore-globals' => 'globals.css',
		];
		$previous = 'jaamstore-fonts';
		foreach ( $modules as $handle => $file ) {
			wp_enqueue_style( $handle, self::css_url( $css . '/' . $file ), [ $previous ], self::version_for( $css . '/' . $file ) );
			$previous = $handle;
		}

		// هدر استاندارد قالب؛ در RTL وردپرس rtl.css را جایگزین آن می‌کند.
		wp_enqueue_style( 'jaamstore-style', get_stylesheet_uri(), [ $previous ], Bootstrap::version() );
		if ( function_exists( 'wp_style_add_data' ) ) {
			wp_style_add_data( 'jaamstore-style', 'rtl', 'replace' );
		}

		// ابزارهای پایه دیالوگ/Toast فرانت‌اند (فاز ۱ گام ۳؛ مصرف در فازهای ۴ تا ۷).
		wp_enqueue_script(
			'jaamstore-ui',
			self::css_url( 'assets/js/ui.js' ),
			[],
			self::version_for( 'assets/js/ui.js' ),
			true
		);
	}

	/** preload فونت اصلی برای نمایش فوری متن بدون پرش چیدمان (CLS = 0). */
	public static function preload_main_font(): void {
		$href = self::css_url( 'assets/fonts/vazirmatn/vazirmatn-arabic-wght-normal.woff2' );
		echo '<link rel="preload" href="' . esc_url( $href ) . '" as="font" type="font/woff2" crossorigin fetchpriority="high">' . "\n";
	}

	/**
	 * استایل/اسکریپت پنل کلاسیک ادمین فقط روی صفحات لازم بارگذاری می‌شود:
	 * صفحه تنظیمات جم استور، ویرایش محصول/نوشته/برگه و صفحه دسته‌بندی محصول.
	 */
	public static function enqueue_admin( string $hook_suffix ): void {
		if ( ! self::is_admin_context( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style( 'jaamstore-fonts', self::css_url( 'assets/css/fonts.css' ), [], self::version_for( 'assets/css/fonts.css' ) );
		wp_enqueue_style( 'jaamstore-admin-panel', self::css_url( 'assets/css/admin-panel.css' ), [ 'jaamstore-fonts' ], self::version_for( 'assets/css/admin-panel.css' ) );

		// wp.media در صورت لود بودن اسکریپت رسانه استفاده می‌شود (بررسی در JS).
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script(
			'jaamstore-admin-panel',
			self::css_url( 'assets/js/admin-panel.js' ),
			[ 'jquery' ],
			self::version_for( 'assets/js/admin-panel.js' ),
			true
		);

		wp_localize_script(
			'jaamstore-admin-panel',
			'jaamAdmin',
			[
				'nonce' => wp_create_nonce( 'jaam_admin_nonce' ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n' => [
					'saving' => __( 'در حال ذخیره…', 'jaamstore' ),
					'saved' => __( 'ذخیره شد.', 'jaamstore' ),
					'error' => __( 'خطا در ذخیره؛ دوباره تلاش کنید.', 'jaamstore' ),
					'mediaTitle' => __( 'انتخاب تصویر', 'jaamstore' ),
					'mediaButton' => __( 'استفاده از این تصویر', 'jaamstore' ),
					'searching' => __( 'در حال جستجو…', 'jaamstore' ),
					'noResult' => __( 'نتیجه‌ای پیدا نشد.', 'jaamstore' ),
					'confirmReset' => __( 'این بخش به پیش‌فرض برگردد؟', 'jaamstore' ),
					'confirmPages' => __( 'برگه‌های سیستمی خالی ساخته شوند؟ محصولات و مقالات دست نخورده می‌مانند.', 'jaamstore' ),
					'confirmRebuild' => __( 'ایندکس جستجوی فارسی همه محصولات بازسازی شود؟', 'jaamstore' ),
					'pagesCreated' => __( 'برگه‌های سیستمی آماده شدند.', 'jaamstore' ),
					'indexRebuilt' => __( 'ایندکس جستجو بازسازی شد.', 'jaamstore' ),
				],
			]
		);
	}

	private static function is_admin_context( string $hook_suffix ): bool {
		// صفحه تنظیمات قالب.
		if ( false !== strpos( $hook_suffix, 'jaamstore' ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		// ویرایش محصول، نوشته و برگه (متاباکس‌ها).
		if ( in_array( $screen->base, [ 'post', 'post-new' ], true )
			&& in_array( $screen->post_type, [ 'product', 'post', 'page' ], true )
		) {
			return true;
		}

		// افزودن/ویرایش دسته‌بندی محصول.
		if ( isset( $screen->taxonomy ) && 'product_cat' === $screen->taxonomy
			&& in_array( $screen->base, [ 'edit-tags', 'term' ], true )
		) {
			return true;
		}

		return false;
	}
}
