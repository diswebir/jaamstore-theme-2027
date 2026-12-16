<?php
declare( strict_types=1 );
/**
 * مسیرها، نامک‌های فارسی/مستعار و برگه‌های سیستمی قالب.
 *
 * پلن فاز ۰ سند ۳: نگاشت مسیرهای رفرنس روی وردپرس/ووکامرس، پشتیبانی نامک‌های
 * فارسی و مستعار، و ابزار تک‌کلیکی ساخت برگه‌های سیستمی خالی (بدون درون‌ریزی
 * محصول یا مقاله). لینک‌های قالب از page_url() خوانده می‌شوند تا با تغییر
 * نامک برگه در پیشخوان، همه لینک‌ها خودکار به روز شوند.
 *
 * @package JaamStore
 * @subpackage Setup
 */

namespace JaamStore\Setup;

class Permalinks {

	/**
	 * نگاشت کلید داخلی صفحه => [نامک پیش‌فرض برگه، عنوان برگه، فایل قالب برگه].
	 *
	 * وضعیت صریح (بند ب بریف اصلاحات): قالب برگه فقط وقتی assign می‌شود که
	 * فایلش در جدول ثبت و روی دیسک موجود باشد (گارد locate_template در
	 * create_system_pages؛ هرگز قالب ناموجود assign نمی‌شود). همه قالب‌های
	 * برگه‌های سیستمی ساخته شده‌اند (فازهای ۵ تا ۷)؛ اگر فایلی حذف شود،
	 * برگه با page.php پیش‌فرض رندر می‌شود و خطایی رخ نمی‌دهد.
	 */
	private const SYSTEM_PAGES = [
		'shop' => [ 'shop', 'فروشگاه', null ],
		'categories' => [ 'categories', 'همه دسته‌بندی‌ها', 'page-templates/template-categories.php' ],
		'daily-price' => [ 'daily-price', 'لیست قیمت روز', 'page-templates/template-daily-price.php' ],
		'compare' => [ 'compare', 'مقایسه محصولات', 'page-templates/template-compare.php' ],
		'wishlist' => [ 'wishlist', 'علاقه‌مندی‌ها', 'page-templates/template-wishlist.php' ],
		'cart' => [ 'cart', 'سبد خرید جم استور', 'page-templates/template-cart.php' ],
		'checkout' => [ 'checkout', 'ثبت سفارش جم استور', 'page-templates/template-checkout.php' ],
		'tracing' => [ 'tracing', 'پیگیری سفارش', 'page-templates/template-tracing.php' ],
		'account' => [ 'my_account', 'حساب کاربری', 'page-templates/template-account.php' ],
		'blog' => [ 'blog', 'مجله جم', null ],
		'faq' => [ 'faq', 'سوالات متداول', 'page-templates/template-faq.php' ],
		'terms' => [ 'terms', 'قوانین و مقررات', 'page-templates/template-terms.php' ],
		'licenses' => [ 'licenses', 'مجوزهای فروشگاه', 'page-templates/template-licenses.php' ],
		'contact' => [ 'contact', 'ارتباط با ما', 'page-templates/template-contact.php' ],
	];

	/** نامک مستعار => نامک اصلی برگه (فارسی و my-account). */
	private const ALIASES = [
		'وبلاگ' => 'blog',
		'مقایسه' => 'compare',
		'لیست-علاقه-مندی' => 'wishlist',
		'سوالات-متداول' => 'faq',
		'قوانین-و-مقررات' => 'terms',
		'مجوز-ها' => 'licenses',
		'ارتباط-با-ما' => 'contact',
		'my-account' => 'my_account',
	];

	public static function register(): void {
		add_action( 'init', [ __CLASS__, 'register_rewrites' ] );
		// ساخت خودکار برگه‌های سیستمی هنگام فعال‌سازی قالب و یک بار هم روی
		// اولین admin_init پس از فعال‌سازی (برای مسیرهایی که ساخت برگه در
		// after_switch_theme ممکن نیست) — بدون نیاز به اقدام دستی ادمین.
		add_action( 'after_switch_theme', [ __CLASS__, 'on_theme_activation' ] );
		add_action( 'admin_init', [ __CLASS__, 'ensure_pages_after_activation' ] );
	}

	/** نشانگر نصب برگه‌های سیستمی (فقط برای اجرای یک‌باره پس از فعال‌سازی). */
	private const PAGES_INSTALLED_OPTION = 'jaamstore_system_pages_ready';

	/** فعال‌سازی قالب: ساخت برگه‌ها + flush قوانین بازنویسی (aliasهای فارسی). */
	public static function on_theme_activation(): void {
		self::create_system_pages();
		self::mark_pages_ready();
		self::register_rewrites();
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}
	}

	/**
	 * اجرای یک‌باره پس از فعال‌سازی روی اولین admin_init — اگر به هر دلیلی
	 * after_switch_theme برگه‌ها را نساخت، اینجا ساخته و flush می‌شوند.
	 * پس از ثبت نشانگر دیگر هرگز خودکار اجرا نمی‌شود (حذف عمدی برگه توسط
	 * ادمین محترم است؛ دکمه پنل همچنان قابل استفاده است).
	 */
	public static function ensure_pages_after_activation(): void {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		if ( get_option( self::PAGES_INSTALLED_OPTION ) ) {
			return;
		}
		self::on_theme_activation();
	}

	private static function mark_pages_ready(): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::PAGES_INSTALLED_OPTION, '1', false );
		}
	}

	public static function system_pages(): array {
		return self::SYSTEM_PAGES;
	}

	public static function aliases(): array {
		return self::ALIASES;
	}

	public static function register_rewrites(): void {
		foreach ( self::ALIASES as $alias => $target ) {
			add_rewrite_rule( '^' . preg_quote( $alias, '/' ) . '/?$', 'index.php?pagename=' . $target, 'top' );
		}
	}

	/**
	 * آدرس نهایی یک صفحه سیستمی.
	 *
	 * اولویت: برگه واقعی با همان نامک در پیشخوان ← برگه ووکامرس (shop/cart/...)
	 * ← مسیر پیش‌فرض رفرنس. $fallback_path مسیر مطلق پیش‌فرض است (مثل '/compare').
	 */
	public static function page_url( string $key, string $fallback_path = '' ): string {
		// صفحات استاندارد ووکامرس (shop، cart، checkout، myaccount).
		$woo_keys = [
			'shop' => 'shop',
			'cart' => 'cart',
			'checkout' => 'checkout',
			'account' => 'myaccount',
		];
		if ( isset( $woo_keys[ $key ] ) && function_exists( 'wc_get_page_permalink' ) ) {
			$url = wc_get_page_permalink( $woo_keys[ $key ] );
			if ( $url ) {
				return $url;
			}
		}

		if ( isset( self::SYSTEM_PAGES[ $key ] ) ) {
			$slug = self::SYSTEM_PAGES[ $key ][0];
			$page = self::find_page_by_slug( $slug );
			if ( $page ) {
				return get_permalink( $page );
			}
		}

		if ( '' !== $fallback_path ) {
			return home_url( $fallback_path );
		}
		if ( isset( self::SYSTEM_PAGES[ $key ] ) ) {
			return home_url( '/' . self::SYSTEM_PAGES[ $key ][0] );
		}
		return home_url( '/' . $key );
	}

	/** پیدا کردن برگه منتشرشده با نامک مشخص (پشتیبانی هم‌زمان از نامک فارسی). */
	public static function find_page_by_slug( string $slug ) {
		if ( function_exists( 'get_page_by_path' ) ) {
			$page = get_page_by_path( $slug );
			if ( $page ) {
				return $page;
			}
		}
		if ( isset( self::ALIASES[ $slug ] ) ) {
			$target = self::ALIASES[ $slug ];
			return self::find_page_by_slug( $target );
		}
		// برعکس: نامک اصلی آمده ولی برگه با نامک مستعار ساخته شده است.
		foreach ( self::ALIASES as $alias => $target ) {
			if ( $target === $slug && function_exists( 'get_page_by_path' ) ) {
				$page = get_page_by_path( $alias );
				if ( $page ) {
					return $page;
				}
			}
		}
		return null;
	}

	/**
	 * ساخت برگه‌های سیستمی خالی در صورت نبودن (ابزار تب ۷ پنل).
	 * هیچ محصول، دسته یا مقاله‌ای ایجاد نمی‌شود. اجرای مکرر بی‌خطر است.
	 *
	 * @return array{created:string[], skipped:string[]}
	 */
	public static function create_system_pages(): array {
		$created = [];
		$skipped = [];

		foreach ( self::SYSTEM_PAGES as $key => $definition ) {
			list( $slug, $title, $template ) = $definition;

			if ( self::find_page_by_slug( $slug ) ) {
				$skipped[] = $key;
				continue;
			}

			// برگه فروشگاه/حساب ووکامرس را ووکامرس خودش مدیریت می‌کند؛ اگر
			// هنوز نبود، برگه خالی می‌سازیم و در صورت امکان به ووکامرس وصلش می‌کنیم.
			$page_id = wp_insert_post(
				[
					'post_type' => 'page',
					'post_status' => 'publish',
					'post_title' => $title,
					'post_name' => $slug,
					'post_content' => '',
				],
				true
			);

			if ( is_wp_error( $page_id ) || ! $page_id ) {
				$skipped[] = $key;
				continue;
			}

			// قالب خدماتی تا فاز ۶ ساخته نمی‌شود؛ assign فقط وقتی فایل قالب موجود است
			// تا متای برگه به قالب ناموجود اشاره نکند و متاباکس خدماتی گمراه‌کننده فعال نشود.
			if ( $template && function_exists( 'locate_template' ) && locate_template( $template ) ) {
				update_post_meta( $page_id, '_wp_page_template', $template );
			}

			if ( 'shop' === $key && function_exists( 'update_option' ) ) {
				$current = function_exists( 'get_option' ) ? (int) get_option( 'woocommerce_shop_page_id', 0 ) : 0;
				if ( ! $current ) {
					update_option( 'woocommerce_shop_page_id', (int) $page_id );
				}
			}

			$created[] = $key;
		}

		self::mark_pages_ready();

		// وقتی برگه تازه ساخته شد، قوانین بازنویسی (از جمله aliasهای فارسی)
		// باید بلافاصله معتبر شوند؛ flush کردن در مسیر فعال‌سازی هم انجام می‌شود.
		if ( $created && function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}

		return [ 'created' => $created, 'skipped' => $skipped ];
	}
}
