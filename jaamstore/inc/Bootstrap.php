<?php
/**
 * راه‌انداز قالب جم استور.
 *
 * - ثبت PSR-4 Autoloader برای JaamStore\ ← inc/
 * - سرویس‌های فرانت‌اند همیشه؛ سرویس‌های ادمین فقط در is_admin()
 *
 * @package JaamStore
 */

declare( strict_types=1 );

namespace JaamStore;

use JaamStore\Setup\ClassicMode;
use JaamStore\Setup\Enqueue;
use JaamStore\Setup\Permalinks;
use JaamStore\Setup\ThemeSetup;

/**
 * Bootstrap.
 */
class Bootstrap {

	/**
	 * آیا راه‌اندازی قالب در همین درخواست انجام شده است؟
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/** نسخه قالب (از هدر style.css در صورت فعال بودن وردپرس). */
	/**
	 * Version.
	 *
	 * @return string
	 */
	public static function version(): string {
		if ( defined( 'JAAMSTORE_VERSION' ) ) {
			return (string) JAAMSTORE_VERSION;
		}
		if ( function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme();
			if ( $theme && $theme->exists() ) {
				$version = $theme->get( 'Version' );
				if ( $version ) {
					return (string) $version;
				}
			}
		}
		return '1.0.0';
	}

	/**
	 * Init.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		self::register_autoloader();

		// توابع کمکی عمومی قالب (jaam_*).
		require_once __DIR__ . '/Helpers.php';

		// --- سرویس‌های مشترک فرانت‌اند و ادمین ---
		self::declare_woocommerce_compatibility();
		ThemeSetup::register();
		// متاتگ‌ها و اسکیمای JSON-LD خودکار (فاز ۸) — با افزونه سئو خاموش می‌شوند.
		\JaamStore\Seo\MetaTags::register();
		\JaamStore\Seo\SchemaBuilder::register();
		ClassicMode::register();
		\JaamStore\Setup\FrontendPerformance::register();
		\JaamStore\Setup\FrontCache::register();
		Enqueue::register();
		Permalinks::register();

		// ایندکس‌سازی خودکار محصول هنگام ذخیره (فاز ۳) — در همه بافت‌ها (ادمین، REST، CLI)
		// ثبت می‌شود تا ذخیره محصول از هر مسیر، ایندکس جستجو را تازه نگه دارد.
		\JaamStore\Catalog\ProductAdapter::register_hooks();
		\JaamStore\Catalog\CatalogIndex::register_hooks();

		// اندپوینت جستجوی کاتالوگ برای هدر (فاز ۴) — ثبت روی rest_api_init انجام می‌شود.
		\JaamStore\Rest\CatalogController::register();

		// مخزن نشست کلاینت (فاز ۶) — جدول روی فعال‌سازی قالب ساخته می‌شود.
		\JaamStore\Store\SessionStore::register();
		\JaamStore\Rest\StateController::register();
		\JaamStore\Rest\OrdersController::register();
		\JaamStore\Rest\CompareController::register();

		// وضعیت سفارشی «در انتظار تماس و تأیید» برای درخواست‌های سایت (فاز ۶).
		\JaamStore\Orders\OrderService::register_status();
		\JaamStore\Orders\OrderService::register_tracking_code_hook();

		if ( is_admin() ) {
			self::register_admin_services();
			self::woocommerce_notice();
		}
	}

	/**
	 * اعلام سازگاری با HPOS و بلاک‌های سبد/تسویه ووکامرس.
	 *
	 * قالب سفارش‌ها را با API استاندارد ووکامرس می‌سازد و برای سبد/تسویه
	 * قالب‌های کلاسیک PHP دارد؛ بدون این اعلام، ووکامرس هنگام فعال‌سازی
	 * HPOS روی سایت هشدار ناسازگاری می‌دهد. Hook روی before_woocommerce_init
	 * است تا فقط وقتی کلاس FeaturesUtil حاضر است اجرا شود.
	 */
	/**
	 * Declare woocommerce compatibility.
	 *
	 * @return void
	 */
	private static function declare_woocommerce_compatibility(): void {
		add_action(
			'before_woocommerce_init',
			static function (): void {
				if ( ! class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
					return;
				}
				$main_file = function_exists( 'get_template_directory' ) ? get_template_directory() . '/functions.php' : __FILE__;
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $main_file, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $main_file, true );
			}
		);
	}

	/**
	 * Register autoloader.
	 *
	 * @return void
	 */
	private static function register_autoloader(): void {
		spl_autoload_register(
			static function ( string $class_name ): void {
				$prefix = 'JaamStore\\';
				if ( 0 !== strpos( $class_name, $prefix ) ) {
					return;
				}
				$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
				$file     = __DIR__ . '/' . $relative . '.php';
				if ( is_file( $file ) ) {
					require_once $file;
				}
			}
		);
	}

	/**
	 * Register admin services.
	 *
	 * @return void
	 */
	private static function register_admin_services(): void {
		\JaamStore\Admin\ThemeOptions\OptionsPage::register();
		\JaamStore\Admin\ThemeOptions\AjaxHandlers::register();

		\JaamStore\Admin\MetaBoxes\ProductMetaBox::register();
		\JaamStore\Admin\MetaBoxes\CategoryTermMeta::register();
		\JaamStore\Admin\MetaBoxes\ArticleMetaBox::register();
		\JaamStore\Admin\MetaBoxes\ServicePagesMetaBox::register();

		// ستون‌های کد پیگیری و موبایل در لیست سفارش‌های ووکامرس (فاز ۶).
		\JaamStore\Admin\Orders\OrderAdminColumns::register();
	}

	/** هشدار نبود ووکامرس (فال‌بک خالی قالب کار می‌کند ولی فروشگاه خالی است). */
	/**
	 * Woocommerce notice.
	 *
	 * @return void
	 */
	private static function woocommerce_notice(): void {
		add_action(
			'admin_notices',
			static function (): void {
				if ( class_exists( 'WooCommerce' ) ) {
					return;
				}
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				echo '<div class="notice notice-warning"><p>';
				echo esc_html__( 'قالب جم استور برای نمایش فروشگاه به افزونه ووکامرس نیاز دارد. پنل تنظیمات و متاباکس‌ها فعال‌اند، اما کاتالوگ تا نصب ووکامرس خالی نمایش داده می‌شود.', 'jaamstore' );
				echo '</p></div>';
			}
		);
	}
}
