<?php
/**
 * بارگذاری فونت، CSS و JS فرانت‌اند و پنل ادمین.
 *
 * ترتیب CSS فرانت‌اند عین زنجیره import رفرنس است تا cascade دقیقاً حفظ شود:
 *   fonts ← reset (preflight) ← navigation ← storefront ← shop ← compare
 *   ← content ← orders ← globals (قواعد :root و عمومی رفرنس در انتها)
 * سپس style.css قالب (هدر معرفی؛ rtl.css جایگزین آن در حالت RTL می‌شود).
 * باندل‌های مینیفای‌شده با tools/build-css.mjs ساخته می‌شوند و ماژول‌های
 * storefront/shop/compare/content/orders فقط در بافت مربوط بار می‌شوند.
 *
 * @package JaamStore
 * @subpackage Setup
 */

declare( strict_types=1 );

namespace JaamStore\Setup;

use JaamStore\Bootstrap;

/**
 * Enqueue.
 */
class Enqueue {

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend' ), 10 );
		add_action( 'wp_head', array( __CLASS__, 'preload_main_font' ), 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ), 10 );
	}

	/**
	 * Version for.
	 *
	 * @param string $relative_path Relative path.
	 * @return string
	 */
	private static function version_for( string $relative_path ): string {
		$file = get_template_directory() . '/' . ltrim( $relative_path, '/' );
		if ( is_file( $file ) ) {
			return (string) filemtime( $file );
		}
		return Bootstrap::version();
	}

	/**
	 * Css url.
	 *
	 * @param string $relative_path Relative path.
	 * @return string
	 */
	private static function css_url( string $relative_path ): string {
		return get_template_directory_uri() . '/' . ltrim( $relative_path, '/' );
	}

	/**
	 * Enqueue frontend.
	 *
	 * @return void
	 */
	public static function enqueue_frontend(): void {
		$css = 'assets/css';

		// باندل‌ها با tools/build-css.mjs از فایل‌های ماژول ساخته می‌شوند (مینیفای + چسباندن).
		// ترتیب زنجیره عین رفرنس حفظ می‌شود: core ← storefront ← shop ← compare
		// ← content ← orders ← globals ← style؛ باندل‌های غیرلازم شرطی بار نمی‌شوند.
		wp_enqueue_style( 'jaamstore-core', self::css_url( $css . '/bundle-core.css' ), array(), self::version_for( $css . '/bundle-core.css' ) );
		$previous = 'jaamstore-core';

		$enqueue_bundle = static function ( string $handle, string $file ) use ( &$previous, $css ): void {
			wp_enqueue_style( $handle, self::css_url( $css . '/' . $file ), array( $previous ), self::version_for( $css . '/' . $file ) );
			$previous = $handle;
		};

		// صفحات سیستمی فاز ۵ (برگه همه دسته‌بندی‌ها و لیست قیمت روز).
		$is_categories_page  = ( function_exists( 'is_page' ) && is_page( 'categories' ) )
			|| ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-categories.php' ) );
		$is_daily_price_page = ( function_exists( 'is_page' ) && is_page( 'daily-price' ) )
			|| ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-daily-price.php' ) );

		// صفحات سیستمی فاز ۶ (مقایسه، علاقه‌مندی، سبد، تسویه، پیگیری، حساب).
		$page_template_is = static function ( string $slug, string $template ): bool {
			return ( function_exists( 'is_page' ) && is_page( $slug ) )
				|| ( function_exists( 'is_page_template' ) && is_page_template( $template ) );
		};
		$is_compare_page  = $page_template_is( 'compare', 'page-templates/template-compare.php' );
		$is_wishlist_page = $page_template_is( 'wishlist', 'page-templates/template-wishlist.php' )
			|| ( function_exists( 'is_page' ) && is_page( 'لیست-علاقه-مندی' ) );
		$is_cart_page     = $page_template_is( 'cart', 'page-templates/template-cart.php' );
		$is_checkout_page = $page_template_is( 'checkout', 'page-templates/template-checkout.php' );
		$is_tracing_page  = $page_template_is( 'tracing', 'page-templates/template-tracing.php' );
		$is_account_page  = $page_template_is( 'my_account', 'page-templates/template-account.php' )
			|| ( function_exists( 'is_page' ) && ( is_page( 'account' ) || is_page( 'my-account' ) ) );

		if ( ( function_exists( 'is_front_page' ) && is_front_page() ) || $is_categories_page ) {
			$enqueue_bundle( 'jaamstore-storefront', 'bundle-storefront.css' );
		}

		$is_shop_context = ( function_exists( 'is_front_page' ) && is_front_page() )
			|| ( function_exists( 'is_shop' ) && is_shop() )
			|| ( function_exists( 'is_product' ) && is_product() )
			|| ( function_exists( 'is_product_archive' ) && is_product_archive() )
			|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
			|| ( function_exists( 'is_search' ) && is_search() )
			|| $is_daily_price_page
			// گرید علاقه‌مندی و ریل پیشنهادهای مقایسه از کارت محصول (باندل shop) استفاده می‌کنند.
			|| $is_wishlist_page
			|| $is_compare_page;
		if ( $is_shop_context ) {
			$enqueue_bundle( 'jaamstore-shop', 'bundle-shop.css' );
		}

		$is_compare_context = $is_compare_page
			|| ( function_exists( 'is_page' ) && is_page( 'مقایسه' ) );
		if ( $is_compare_context ) {
			$enqueue_bundle( 'jaamstore-compare', 'bundle-compare.css' );
		}

		$is_content_context = ( function_exists( 'is_front_page' ) && is_front_page() )
			|| ( function_exists( 'is_home' ) && is_home() )
			|| ( function_exists( 'is_archive' ) && is_archive() )
			|| ( function_exists( 'is_singular' ) && is_singular() )
			|| ( function_exists( 'is_search' ) && is_search() );
		if ( $is_content_context ) {
			$enqueue_bundle( 'jaamstore-content', 'bundle-content.css' );
		}

		$is_orders_context = ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() )
			|| $is_cart_page
			|| $is_checkout_page
			|| $is_tracing_page
			|| $is_wishlist_page
			|| $is_account_page;
		if ( $is_orders_context ) {
			$enqueue_bundle( 'jaamstore-orders', 'bundle-orders.css' );
		}

		$enqueue_bundle( 'jaamstore-globals', 'bundle-globals.css' );

		// هدر استاندارد قالب؛ در RTL وردپرس rtl.css را جایگزین آن می‌کند.
		wp_enqueue_style( 'jaamstore-style', get_stylesheet_uri(), array( $previous ), Bootstrap::version() );
		if ( function_exists( 'wp_style_add_data' ) ) {
			wp_style_add_data( 'jaamstore-style', 'rtl', 'replace' );
		}

		// ابزارهای پایه دیالوگ/Toast فرانت‌اند (فاز ۱ گام ۳؛ مصرف در فازهای ۴ تا ۷).
		wp_enqueue_script(
			'jaamstore-ui',
			self::css_url( 'assets/js/ui.js' ),
			array(),
			self::version_for( 'assets/js/ui.js' ),
			true
		);

		// رفتار پوسته هدر/مگامنو/دراور (فاز ۴) — روی JaamUI سوار است.
		wp_enqueue_script(
			'jaamstore-navigation',
			self::css_url( 'assets/js/navigation.js' ),
			array( 'jaamstore-ui' ),
			self::version_for( 'assets/js/navigation.js' ),
			true
		);
		wp_localize_script(
			'jaamstore-navigation',
			'jaamNav',
			array(
				'restUrl' => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/catalog' ) : '/wp-json/jaamstore/v1/catalog',
				'shopUrl' => function_exists( 'jaam_page_url' ) ? jaam_page_url( 'shop', '/shop' ) : home_url( '/shop' ),
				'i18n'    => array(
					'loading'     => __( 'در حال جستجو…', 'jaamstore' ),
					'retry'       => __( 'تلاش دوباره', 'jaamstore' ),
					'empty'       => __( 'نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.', 'jaamstore' ),
					'allResults'  => __( 'مشاهده همه نتایج', 'jaamstore' ),
					'clear'       => __( 'پاک کردن جستجو', 'jaamstore' ),
					'closeSearch' => __( 'بستن جستجو', 'jaamstore' ),
				),
			)
		);

		// موتور State فروشگاه (فاز ۶) — سراسری فرانت؛ روی ui/navigation سوار است.
		wp_enqueue_script(
			'jaamstore-store',
			self::css_url( 'assets/js/store.js' ),
			array( 'jaamstore-ui', 'jaamstore-navigation' ),
			self::version_for( 'assets/js/store.js' ),
			true
		);
		$orders_mode = function_exists( 'jaam_option' ) ? (string) jaam_option( 'orders', 'mode', 'request' ) : 'request';
		wp_localize_script(
			'jaamstore-store',
			'JaamStoreCfg',
			array(
				'stateUrl'    => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/state' ) : '/wp-json/jaamstore/v1/state',
				'productsUrl' => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/products' ) : '/wp-json/jaamstore/v1/products',
				'compareUrl'  => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/compare' ) : '/wp-json/jaamstore/v1/compare',
				'catalogUrl'  => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/catalog' ) : '/wp-json/jaamstore/v1/catalog',
				'ordersUrl'   => function_exists( 'rest_url' ) ? rest_url( 'jaamstore/v1/orders' ) : '/wp-json/jaamstore/v1/orders',
				'cartUrl'     => function_exists( 'jaam_page_url' ) ? jaam_page_url( 'cart', '/cart' ) : home_url( '/cart' ),
				'shopUrl'     => function_exists( 'jaam_page_url' ) ? jaam_page_url( 'shop', '/shop' ) : home_url( '/shop' ),
				'mode'        => 'online' === $orders_mode ? 'online' : 'request',
				// همگام‌سازی بهترین‌تلاش سبد ووکامرس در حالت آنلاین (سبد استاندارد مرجع نهایی است).
				'wcAjaxBase'  => 'online' === $orders_mode ? home_url( '/?wc-ajax=' ) : '',
				'wcAddNonce'  => 'online' === $orders_mode && function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'woocommerce-add-to-cart' ) : '',
			)
		);

		// صفحه مقایسه (فاز ۶ گام ۲).
		if ( $is_compare_context ) {
			wp_enqueue_script(
				'jaamstore-compare',
				self::css_url( 'assets/js/compare.js' ),
				array( 'jaamstore-store' ),
				self::version_for( 'assets/js/compare.js' ),
				true
			);
		}

		// صفحات سفارش/علاقه‌مندی/حساب (فاز ۶ گام ۳).
		if ( $is_orders_context ) {
			wp_enqueue_script(
				'jaamstore-orders',
				self::css_url( 'assets/js/orders.js' ),
				array( 'jaamstore-store' ),
				self::version_for( 'assets/js/orders.js' ),
				true
			);
		}

		// تعامل‌های مجله و FAQ (فاز ۷): اندازه متن مقاله و جستجوی زنده — روی بافت محتوا.
		if ( $is_content_context ) {
			wp_enqueue_script(
				'jaamstore-magazine',
				self::css_url( 'assets/js/magazine.js' ),
				array( 'jaamstore-store' ),
				self::version_for( 'assets/js/magazine.js' ),
				true
			);
		}

		// تعامل‌های ویترین/آرشیو/تک‌محصول (فاز ۵: اسلایدر، ریل، گالری، تب‌ها، فیلتر).
		if ( $is_shop_context || $is_categories_page ) {
			wp_enqueue_script(
				'jaamstore-sliders',
				self::css_url( 'assets/js/sliders.js' ),
				array( 'jaamstore-ui' ),
				self::version_for( 'assets/js/sliders.js' ),
				true
			);
		}
	}

	/** Preload فونت اصلی برای نمایش فوری متن بدون پرش چیدمان (CLS = 0). */
	/**
	 * Preload main font.
	 *
	 * @return void
	 */
	public static function preload_main_font(): void {
		$href = self::css_url( 'assets/fonts/vazirmatn/vazirmatn-arabic-wght-normal.woff2' );
		echo '<link rel="preload" href="' . esc_url( $href ) . '" as="font" type="font/woff2" crossorigin fetchpriority="high">' . "\n";
	}

	/**
	 * استایل/اسکریپت پنل کلاسیک ادمین فقط روی صفحات لازم بارگذاری می‌شود:
	 * صفحه تنظیمات جم استور، ویرایش محصول/نوشته/برگه و صفحه دسته‌بندی محصول.
	 */
	/**
	 * Enqueue admin.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public static function enqueue_admin( string $hook_suffix ): void {
		if ( ! self::is_admin_context( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style( 'jaamstore-fonts', self::css_url( 'assets/css/fonts.css' ), array(), self::version_for( 'assets/css/fonts.css' ) );
		wp_enqueue_style( 'jaamstore-admin-panel', self::css_url( 'assets/css/admin-panel.min.css' ), array( 'jaamstore-fonts' ), self::version_for( 'assets/css/admin-panel.min.css' ) );

		// wp.media در صورت لود بودن اسکریپت رسانه استفاده می‌شود (بررسی در JS).
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		// بدون وابستگی jQuery: admin-panel.js خالص است (wp.media وابستگی خودش را دارد).
		wp_enqueue_script(
			'jaamstore-admin-panel',
			self::css_url( 'assets/js/admin-panel.js' ),
			array(),
			self::version_for( 'assets/js/admin-panel.js' ),
			true
		);

		wp_localize_script(
			'jaamstore-admin-panel',
			'jaamAdmin',
			array(
				// nonce پنل فقط برای دارندگان manage_options لوکالایز می‌شود؛ صفحات
				// ویرایش محصول/نوشته برای کاربران کم‌اختیارتر nonce معتبر نمی‌گیرند.
				'nonce'   => current_user_can( 'manage_options' ) ? wp_create_nonce( 'jaam_admin_nonce' ) : '',
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'saving'         => __( 'در حال ذخیره…', 'jaamstore' ),
					'saved'          => __( 'ذخیره شد.', 'jaamstore' ),
					'error'          => __( 'خطا در ذخیره؛ دوباره تلاش کنید.', 'jaamstore' ),
					'mediaTitle'     => __( 'انتخاب تصویر', 'jaamstore' ),
					'mediaButton'    => __( 'استفاده از این تصویر', 'jaamstore' ),
					'searching'      => __( 'در حال جستجو…', 'jaamstore' ),
					'noResult'       => __( 'نتیجه‌ای پیدا نشد.', 'jaamstore' ),
					'confirmReset'   => __( 'این بخش به پیش‌فرض برگردد؟', 'jaamstore' ),
					'confirmPages'   => __( 'برگه‌های سیستمی خالی ساخته شوند؟ محصولات و مقالات دست نخورده می‌مانند.', 'jaamstore' ),
					'confirmRebuild' => __( 'ایندکس جستجوی فارسی همه محصولات بازسازی شود؟', 'jaamstore' ),
					'pagesCreated'   => __( 'برگه‌های سیستمی آماده شدند.', 'jaamstore' ),
					'indexRebuilt'   => __( 'ایندکس جستجو بازسازی شد.', 'jaamstore' ),
				),
			)
		);
	}

	/**
	 * Is admin context.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return bool
	 */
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
		if ( in_array( $screen->base, array( 'post', 'post-new' ), true )
			&& in_array( $screen->post_type, array( 'product', 'post', 'page' ), true )
		) {
			return true;
		}

		// افزودن/ویرایش دسته‌بندی محصول.
		if ( isset( $screen->taxonomy ) && 'product_cat' === $screen->taxonomy
			&& in_array( $screen->base, array( 'edit-tags', 'term' ), true )
		) {
			return true;
		}

		return false;
	}
}
