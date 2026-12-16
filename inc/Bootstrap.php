<?php
/**
 * jaamstore — راه‌انداز قالب (Bootstrap)
 *
 * ثبت PSR-4 Autoloader فضای نام JaamStore\ به مسیر inc/ و تفکیک راه‌اندازی
 * سرویس‌های فرانت‌اند در برابر سرویس‌های پیشخوان ادمین (is_admin()).
 *
 * @package JaamStore
 */

namespace JaamStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bootstrap {

	/**
	 * آیا راه‌اندازی انجام شده است؟ (جلوگیری از اجرای دوباره)
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * راه‌اندازی کل قالب.
	 */
	public static function init(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		spl_autoload_register( array( __CLASS__, 'autoload' ) );

		// سرویس‌های مشترک فرانت‌اند و پیشخوان.
		Setup\ThemeSetup::register();
		Setup\Enqueue::register();
		Setup\ClassicMode::register();
		Catalog\Normalizer::init();
		Catalog\AttributeMapper::register();
		Catalog\ProductAdapter::register();
		Catalog\CollectionQuery::init();
		REST\CatalogEndpoint::register();
		REST\StateEndpoint::register();
		REST\OrdersEndpoint::register();
		State\SessionStore::register();
		Setup\OrderStatus::register();

		// سرویس‌های ویژه پیشخوان ادمین.
		if ( is_admin() ) {
			Admin\ThemeOptions\OptionsSchema::register();
			Admin\ThemeOptions\OptionsPage::register();
			Admin\ThemeOptions\AjaxHandlers::register();
			Admin\MetaBoxes\ProductMetaBox::register();
			Admin\MetaBoxes\CategoryTermMeta::register();
			Admin\MetaBoxes\ArticleMetaBox::register();
			Admin\MetaBoxes\ServicePagesMetaBox::register();
			Admin\MetaBoxes\OrderAdminColumns::register();
		}
	}

	/**
	 * PSR-4 Autoloader: JaamStore\Foo\Bar ← inc/Foo/Bar.php
	 *
	 * @param string $class کلاس کامل (با فضای نام).
	 */
	public static function autoload( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = JAAMSTORE_DIR . '/inc/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
