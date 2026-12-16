<?php
/**
 * jaamstore — ساختار، پیش‌فرض‌ها، Sanitization و ذخیره‌سازی تنظیمات قالب
 *
 * ذخیره‌سازی در یک گزینه (option) واحد به نام «jaamstore_options» با ۷ بخش
 * معادل ۷ تب داشبورد کلاسیک جم استور.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\ThemeOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OptionsSchema {

	/**
	 * نام گزینه ذخیره‌سازی تنظیمات.
	 */
	public const OPTION_KEY = 'jaamstore_options';

	/**
	 * شناسه‌های ۷ تب داشبورد.
	 */
	public const TABS = array(
		'general' => 'هویت برند و تنظیمات عمومی',
		'contact' => 'اطلاعات تماس، مشاوره و شبکه‌های اجتماعی',
		'header'  => 'هدر، جستجوی زنده و مگامنو ساز',
		'home'    => 'صفحه اصلی ساز کلاسیک',
		'shop'    => 'تنظیمات فروشگاه، نگاشت ویژگی‌ها و لیست قیمت',
		'orders'  => 'تنظیمات سبد خرید، ثبت سفارش و پیگیری',
		'tools'   => 'ابزارهای سیستم و پشتیبان‌گیری',
	);

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'ensure_option' ), 1 );
	}

	/**
	 * ایجاد گزینه با پیش‌فرض‌ها در اولین بازدید.
	 */
	public static function ensure_option(): void {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', 'no' );
		}
	}

	/**
	 * خواندن کل تنظیمات (با ادغام پیش‌فرض‌ها).
	 *
	 * @return array
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );

		return self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * خواندن یک مقدار با نوتاسیون نقطه (مثلاً «contact.support_mobile»).
	 *
	 * @param string $key     کلید.
	 * @param mixed  $default مقدار پیش‌فرض.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$value = self::all();

		foreach ( explode( '.', $key ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default;
			}
			$value = $value[ $segment ];
		}

		return $value;
	}

	/**
	 * ذخیره‌سازی کل تنظیمات (پس از Sanitization).
	 *
	 * @param array $input داده خام ورودی.
	 * @return array تنظیمات نهایی ذخیره‌شده.
	 */
	public static function update( array $input ): array {
		$clean = self::sanitize( $input, self::defaults() );
		update_option( self::OPTION_KEY, $clean );

		return $clean;
	 }

	/**
	 * بازنشانی یک بخش (تب) به پیش‌فرض رفرنس.
	 *
	 * @param string $tab شناسه تب.
	 * @return array
	 */
	public static function reset_tab( string $tab ): array {
		$all      = self::all();
		$defaults = self::defaults();

		if ( isset( $defaults[ $tab ] ) ) {
			$all[ $tab ] = $defaults[ $tab ];
			update_option( self::OPTION_KEY, $all );
		}

		return $all;
	}

	/**
	 * Sanitization بازگشتی بر اساس نوع پیش‌فرض‌ها.
	 *
	 * @param array $input    داده خام.
	 * @param array $template قالب نوع‌دهی پیش‌فرض‌ها.
	 * @return array
	 */
	public static function sanitize( array $input, array $template ): array {
		$clean = array();

		foreach ( $template as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$raw = $input[ $key ];

			if ( is_array( $default ) ) {
				// قالب خالی (لیست‌های آزاد مانند «محصولات دستی»): sanitize عمومی.
				if ( array() === $default ) {
					$clean[ $key ] = self::sanitize_free( $raw );
					continue;
				}

				// لیست‌های تکرارگر: اعمال sanitize روی هر آیتم.
				if ( self::is_list( $default ) ) {
					$items = array();
					foreach ( (array) $raw as $item ) {
						if ( is_array( $item ) && is_array( $default[0] ?? null ) ) {
							$items[] = self::sanitize( $item, $default[0] );
						} elseif ( is_array( $item ) ) {
							$items[] = self::sanitize_assoc( $item );
						} else {
							$items[] = sanitize_text_field( (string) $item );
						}
					}
					$clean[ $key ] = $items;
				} elseif ( is_array( $raw ) ) {
					$clean[ $key ] = self::sanitize( $raw, $default );
				}
				continue;
			}

			if ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $raw );
				continue;
			}

			if ( is_int( $default ) ) {
				$clean[ $key ] = (int) $raw;
				continue;
			}

			if ( is_float( $default ) ) {
				$clean[ $key ] = (float) $raw;
				continue;
			}

			// رشته‌ها: متن ساده؛ متن‌های چندخطی/غنی با wp_kses_post.
			$clean[ $key ] = self::is_rich( $key ) ? wp_kses_post( (string) $raw ) : sanitize_text_field( (string) $raw );
		}

		return $clean;
	}

	/**
	 * Sanitization آزاد: لیست ایندکس‌دار یا associative بدون قالب نوع‌دهی.
	 *
	 * @param mixed $raw داده خام.
	 * @return array
	 */
	private static function sanitize_free( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();

		foreach ( $raw as $key => $value ) {
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_assoc( $value );
			} else {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return $clean;
	}

	/**
	 * Sanitization برای آرایه‌های associative بدون قالب (تکرارگرهای ساده).
	 */
	private static function sanitize_assoc( array $item ): array {
		$clean = array();
		foreach ( $item as $k => $v ) {
			$k = sanitize_key( (string) $k );
			$clean[ $k ] = is_array( $v ) ? self::sanitize_assoc( $v ) : sanitize_text_field( (string) $v );
		}

		return $clean;
	}

	/**
	 * آیا این کلید متن چندخطی/غنی است؟
	 */
	private static function is_rich( string $key ): bool {
		$rich = array( 'footer_about', 'buy_box_hint', 'shipping_text', 'success_text', 'daily_banner', 'notice_text', 'licenses_intro' );

		return in_array( $key, $rich, true );
	}

	/**
	 * آیا آرایه لیست (indexed) است؟
	 */
	private static function is_list( array $array ): bool {
		return array_keys( $array ) === range( 0, count( $array ) - 1 );
	}

	/**
	 * ادغام بازگشتی داده ذخیره‌شده روی پیش‌فرض‌ها (کلیدهای جدید پشتیبانی می‌شوند).
	 */
	private static function merge( array $defaults, array $stored ): array {
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $stored ) ) {
				continue;
			}
			if ( is_array( $default ) && is_array( $stored[ $key ] ) ) {
				if ( self::is_list( $default ) ) {
					// لیست‌های تکرارگر: داده ادمین جایگزین پیش‌فرض می‌شود.
					continue;
				}
				$stored[ $key ] = self::merge( $default, $stored[ $key ] );
			}
		}

		return array_merge( $defaults, $stored );
	}

	/**
	 * پیش‌فرض‌های کامل ۷ تب (معادل دقیق مقادیر رفرنس).
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(

			// ————————————————————————————————
			// تب ۱: هویت برند و تنظیمات عمومی
			// ————————————————————————————————
			'general' => array(
				'brand_name'          => 'جم استور',
				'logo'                => '',
				'logo_height'         => 46,
				'favicon'             => '',
				'footer_about'        => 'فروشگاه آنلاین و حضوری تلفن همراه و لوازم جانبی در اصفهان. مشخصات گوشی‌ها را بررسی کنید، مدل‌ها را کنار هم بگذارید و برای خرید با ما در تماس باشید.',
				'footer_copyright'    => 'تمامی حقوق این وب‌سایت متعلق به جم استور است.',
				'back_to_top'         => true,
				'catalog_note_on'     => true,
				'catalog_note'        => 'قیمت‌ها مربوط به آرشیو فروشگاه هستند. پیش از خرید، قیمت و موجودی روز را استعلام کنید.',
			),

			// ————————————————————————————————
			// تب ۲: اطلاعات تماس، مشاوره و شبکه‌های اجتماعی
			// ————————————————————————————————
			'contact' => array(
				'support_mobile'      => '09138008763',
				'support_label'       => '۰۹۱۳ ۸۰۰ ۸۷۶۳',
				'office_phone'        => '03132245500',
				'office_phone_label'  => '۰۳۱ ۳۲۲۴ ۵۵۰۰',
				'email'               => 'hamrahjaam@gmail.com',
				'address'             => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
				'postal_code'         => '',
				'maps_url'            => '',
				'social'              => array(
					'instagram' => 'https://instagram.com/jaamstore.ir',
					'telegram'  => '',
					'whatsapp'  => '',
					'eitaa'     => '',
					'rubika'    => '',
				),
			),

			// ————————————————————————————————
			// تب ۳: هدر، جستجوی زنده و مگامنو ساز
			// ————————————————————————————————
			'header' => array(
				'search_placeholder'  => 'جستجو در محصولات، برندها و دسته‌بندی‌ها…',
				'suggested_searches'  => array(
					array( 'title' => 'آیفون ۱۷', 'query' => 'آیفون ۱۷' ),
					array( 'title' => 'سامسونگ A56', 'query' => 'سامسونگ A56' ),
					array( 'title' => 'ردمی نوت', 'query' => 'ردمی نوت' ),
					array( 'title' => 'مک‌بوک ایر', 'query' => 'مک‌بوک ایر' ),
					array( 'title' => 'ایرپاد', 'query' => 'ایرپاد' ),
				),
				'nav_items'          => array(
					array( 'title' => 'دسته‌بندی کالاها', 'url' => '/categories', 'on' => true ),
					array( 'title' => 'فروشگاه', 'url' => '/shop', 'on' => true ),
					array( 'title' => 'لیست قیمت', 'url' => '/daily-price', 'on' => true ),
					array( 'title' => 'مقایسه محصولات', 'url' => '/compare', 'on' => true ),
				),
				'megamenu'           => self::default_megamenu(),
				'megamenu_badge'     => true,
			),

			// ————————————————————————————————
			// تب ۴: صفحه اصلی ساز کلاسیک
			// ————————————————————————————————
			'home' => array(
				// ترتیب و فعال/غیرفعال بخش‌ها (قابل جابه‌جایی).
				'sections' => array(
					array( 'id' => 'hero', 'on' => true ),
					array( 'id' => 'banners', 'on' => true ),
					array( 'id' => 'category_row', 'on' => true ),
					array( 'id' => 'rail_1', 'on' => true ),
					array( 'id' => 'decision', 'on' => true ),
					array( 'id' => 'brands', 'on' => true ),
					array( 'id' => 'rail_2', 'on' => true ),
					array( 'id' => 'magazine', 'on' => true ),
					array( 'id' => 'benefits', 'on' => true ),
				),
				// ۱) اسلایدر اصلی هیرو.
				'hero' => array(
					array(
						'title'   => 'آیفون ۱۷ پرو مکس',
						'line'    => 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
						'button'  => 'مشاهده مدل‌ها',
						'url'     => '/product-category/apple-phone?q=آیفون ۱۷',
						'icon'    => 'AppleMark',
						'image'   => 'store/studio.webp',
						'alt'     => 'آیفون‌های سری ۱۷ پرو به رنگ نقره‌ای و سرمه‌ای',
						'color'   => '#f2f4f8',
					),
					array(
						'title'   => 'مک‌بوک ایر',
						'line'    => 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
						'button'  => 'مشاهده مک‌بوک‌ها',
						'url'     => '/product-category/apple-macbook?q=مک‌بوک ایر',
						'icon'    => 'AppleMark',
						'image'   => 'store/air.webp',
						'alt'     => 'مک‌بوک ایر اپل',
						'color'   => '#eef4fb',
					),
					array(
						'title'   => 'گوشی‌های سامسونگ',
						'line'    => 'از سری اقتصادی تا پرچم‌داران گلکسی',
						'button'  => 'مشاهده گوشی‌ها',
						'url'     => '/product-category/samsung-phone',
						'icon'    => 'Smartphone',
						'image'   => 'store/galaxy.webp',
						'alt'     => 'گلکسی اولترا با قلم هوشمند',
						'color'   => '#eaf1fb',
					),
					array(
						'title'   => 'مقایسه هوشمند',
						'line'    => 'قیمت و مشخصات چهار محصول در یک نگاه',
						'button'  => 'شروع مقایسه',
						'url'     => '/compare',
						'icon'    => 'ArrowRightLeft',
						'image'   => 'store/phones.webp',
						'alt'     => 'گوشی‌های هوشمند در کنار هم',
						'color'   => '#f4f0fb',
					),
				),
				// ۲) بنرهای تبلیغاتی کنار اسلایدر.
				'banners' => array(
					'a' => array(
						'image'  => 'store/max.webp',
						'title'  => 'هدفون و هندزفری',
						'title_mobile' => 'ایرپاد',
						'url'    => '/product-category/handsf',
						'color'  => '#f3efff',
					),
					'b' => array(
						'image'  => 'store/ultra.webp',
						'title'  => 'ساعت هوشمند',
						'title_mobile' => '',
						'url'    => '/product-category/watch',
						'color'  => '#eef7f2',
					),
				),
				// ۳) ردیف گوی‌های دسته‌بندی سریع.
				'category_row' => array(
					'mode'  => 'auto', // auto | manual
					'items' => array(
						array( 'title' => 'گوشی موبایل', 'url' => '/product-category/mobile-phone', 'image' => 'store/orange.webp', 'style' => 'orange', 'cord' => false ),
						array( 'title' => 'مک‌بوک', 'url' => '/product-category/apple-macbook', 'image' => 'store/air.webp', 'style' => 'air', 'cord' => false ),
						array( 'title' => 'ساعت هوشمند', 'url' => '/product-category/watch', 'image' => 'store/graphite.webp', 'style' => 'graphite', 'cord' => false ),
						array( 'title' => 'ایرپاد و هندزفری', 'url' => '/product-category/handsf', 'image' => 'store/buds.webp', 'style' => 'buds', 'cord' => false ),
						array( 'title' => 'اسپیکر', 'url' => '/product-category/speaker', 'image' => 'store/speaker.webp', 'style' => 'speaker', 'cord' => false ),
						array( 'title' => 'پاوربانک', 'url' => '/product-category/janebi?q=پاوربانک', 'image' => 'store/battery.webp', 'style' => 'battery', 'cord' => false ),
						array( 'title' => 'کابل و شارژر', 'url' => '/product-category/kabl', 'image' => 'store/plug.webp', 'style' => 'plug', 'cord' => true ),
						array( 'title' => 'گوشی کارکرده', 'url' => '/product-category/stock', 'image' => 'store/blue.webp', 'style' => 'blue', 'cord' => false ),
					),
				),
				// ۴) ریل اول محصولات.
				'rail_1' => array(
					'title'  => 'پیشنهادهای ویژه جم',
					'icon'   => 'Zap',
					'url'    => '/shop?available=1',
					'label'  => 'مشاهده همه',
					'count'  => 12,
					'source' => 'featured', // manual | featured | sale | new | category
					'category' => '',
					'ids'    => array(),
				),
				// ۵) بنرهای دوگانه تصمیم‌گیری.
				'decision' => array(
					'compare' => array(
						'title'  => 'مقایسه محصولات',
						'line'   => 'تفاوت‌های چهار مدل را کنار هم ببینید.',
						'button' => 'شروع مقایسه',
						'url'    => '/compare',
						'image_a' => 'store/lilac.webp',
						'image_b' => 'store/sage.webp',
					),
					'price' => array(
						'title'  => 'لیست قیمت موبایل',
						'line'   => 'بر اساس برند و بودجه انتخاب کنید.',
						'button' => 'مشاهده قیمت‌ها',
						'url'    => '/daily-price',
						'image'  => 'store/galaxy.webp',
					),
				),
				// ۶) خرید بر اساس برند.
				'brands' => array(
					'mode'  => 'auto', // auto (زیردسته‌های دسته مادر) | manual
					'parent' => '',
					'items' => array(),
					'title' => 'خرید بر اساس برند',
					'url'   => '/categories',
				),
				// ۷) ریل دوم محصولات.
				'rail_2' => array(
					'title'  => 'لوازم جانبی منتخب',
					'icon'   => 'Sparkles',
					'url'    => '/product-category/janebi',
					'label'  => 'مشاهده همه',
					'count'  => 12,
					'source' => 'category',
					'category' => '',
					'ids'    => array(),
				),
				// ۸) تازه‌های مجله جم + نوار مزایا.
				'magazine' => array(
					'title'    => 'تازه‌های مجله جم',
					'icon'     => 'BookOpen',
					'url'      => '/blog',
					'label'    => 'همه مقاله‌ها',
					'count'    => 3,
					'category' => '',
				),
				'benefits' => array(
					array( 'icon' => 'Truck', 'title' => 'ارسال به سراسر ایران', 'text' => 'پست یا تیپاکس', 'url' => '/faq' ),
					array( 'icon' => 'ShieldCheck', 'title' => 'ضمانت اصالت کالا', 'text' => 'شرایط گارانتی و بازگشت', 'url' => '/terms' ),
					array( 'icon' => 'Headset', 'title' => 'مشاوره تخصصی', 'text' => 'راهنمایی قبل از خرید', 'url' => '/contact' ),
					array( 'icon' => 'WalletCards', 'title' => 'پیگیری سفارش', 'text' => 'بررسی وضعیت درخواست', 'url' => '/tracing' ),
				),
			),

			// ————————————————————————————————
			// تب ۵: فروشگاه، نگاشت ویژگی‌ها و لیست قیمت
			// ————————————————————————————————
			'shop' => array(
				// نگاشت ویژگی‌های ووکامرس (خالی = تشخیص هوشمند فارسی).
				'map_brand'   => '',
				'map_storage' => '',
				'map_ram'     => '',
				'map_color'   => '',
				// گروه‌های مشخصات فنی (پیش‌فرض ۵ گروه رفرنس).
				'spec_groups' => array(
					array( 'name' => 'صفحه‌نمایش و طراحی', 'keys' => 'اندازه نمایشگر,نوع نمایشگر,وضوح تصویر,ابعاد,ابعاد قاب,وزن,جنس بدنه,فرم صفحه نمایش,فرم صفحه,گوریلا گلس,بند,جنس بند,نوع قفل بند' ),
					array( 'name' => 'سخت‌افزار و حافظه', 'keys' => 'تراشه,پردازنده,گرافیک,حافظه داخلی,حافظه رم,سیستم عامل,سیستم عامل های سازگار' ),
					array( 'name' => 'دوربین', 'keys' => 'دوربین اصلی,دوربین سلفی' ),
					array( 'name' => 'باتری و شارژ', 'keys' => 'باتری,قابلیت شارژ,شارژر,ظرفیت,ولتاژ ورودی,شدت جریان ورودی,شدت جریان خروجی,توان خروجی' ),
					array( 'name' => 'ارتباطات و امکانات', 'keys' => 'شبکه ارتباطی,تعداد سیم کارت,درگاه اتصال,بلوتوث,حسگرها,مکان‌یاب,ان‌اف‌سی,جک ۳٫۵ میلی‌متری هندزفری,میکروفن,اسپیکر,قابلیت مکالمه' ),
				),
				// آرشیو فروشگاه (فاز ۵).
				'per_page'    => 24,
				'filter_attrs' => '',
				// صفحه لیست قیمت روز.
				'daily_price_category'   => '',
				'daily_price_per_page'   => 100,
				'daily_price_banner'     => 'توجه: قیمت‌های درج‌شده صرفاً جهت اطلاع بوده و برای خرید نهایی، استعلام موجودی الزامی است.',
				'daily_price_banner_on'  => true,
			),

			// ————————————————————————————————
			// تب ۶: سبد خرید، ثبت سفارش و پیگیری
			// ————————————————————————————————
			'orders' => array(
				'mode'          => 'request', // request (استعلامی) | online (پرداخت آنلاین)
				'buy_box_hint'  => 'برای استعلام قیمت و موجودی روز با ما در تماس باشید؛ کارشناسان فروش پاسخگوی شما هستند.',
				'shipping_text' => 'ارسال به سراسر ایران با پست، تیپاکس یا باربری؛ ارسال در اصفهان رایگان است.',
				'success_text'  => 'سفارش شما با موفقیت ثبت شد. کد پیگیری شما از طریق پیامک ارسال می‌شود.',
				'order_prefix' => 'JM',
			),

			// ————————————————————————————————
			// تب ۷: ابزارهای سیستم (بدون تنظیمات ذخیره‌ای)
			// ————————————————————————————————
			'tools' => array(),
		);
	}

	/**
	 * پیش‌فرض «مگامنو ساز کلاسیک»: ۵ گروه هم‌شکل رفرنس.
	 *
	 * @return array
	 */
	private static function default_megamenu(): array {
		return array(
			array(
				'id'      => 'phones',
				'title'   => 'گوشی موبایل',
				'icon'    => 'Smartphone',
				'url'     => '/product-category/mobile-phone',
				'all'     => 'مشاهده همه گوشی‌ها',
				'mode'    => 'manual', // manual | auto
				'auto_parent' => '',
				'columns' => array(
					array(
						'title' => 'برندهای محبوب',
						'links' => array(
							array( 'title' => 'سامسونگ', 'url' => '/product-category/samsung-phone' ),
							array( 'title' => 'اپل', 'url' => '/product-category/apple-phone' ),
							array( 'title' => 'شیائومی', 'url' => '/product-category/xiaomi-phone' ),
							array( 'title' => 'موتورولا', 'url' => '/product-category/motorola' ),
							array( 'title' => 'آنر', 'url' => '/product-category/honor-phone' ),
							array( 'title' => 'هواوی', 'url' => '/product-category/huawei-phone' ),
						),
					),
					array(
						'title' => 'بر اساس قیمت',
						'links' => array(
							array( 'title' => 'تا ۵۰ میلیون تومان', 'url' => '/product-category/mobile-phone?max=50000000' ),
							array( 'title' => '۵۰ تا ۸۰ میلیون', 'url' => '/product-category/mobile-phone?min=50000000&max=80000000' ),
							array( 'title' => '۸۰ تا ۱۲۰ میلیون', 'url' => '/product-category/mobile-phone?min=80000000&max=120000000' ),
							array( 'title' => '۱۲۰ تا ۲۰۰ میلیون', 'url' => '/product-category/mobile-phone?min=120000000&max=200000000' ),
							array( 'title' => 'بیش از ۲۰۰ میلیون', 'url' => '/product-category/mobile-phone?min=200000001' ),
							array( 'title' => 'لیست قیمت موبایل', 'url' => '/daily-price' ),
						),
					),
				),
				'promo'   => array(
					'label' => 'خانواده اپل',
					'title' => 'سری آیفون ۱۷',
					'image' => 'store/orange.webp',
					'style' => 'promo-phones',
					'url'   => '/product-category/apple-phone?q=آیفون ۱۷',
				),
			),
			array(
				'id'      => 'gear',
				'title'   => 'لوازم جانبی',
				'icon'    => 'Headphones',
				'url'     => '/product-category/janebi',
				'all'     => 'مشاهده همه لوازم جانبی',
				'mode'    => 'manual',
				'auto_parent' => '',
				'columns' => array(
					array(
						'title' => 'صدا و موسیقی',
						'links' => array(
							array( 'title' => 'هدفون و هندزفری', 'url' => '/product-category/handsf' ),
							array( 'title' => 'ایرپاد اپل', 'url' => '/product-category/handsf?q=ایرپاد' ),
							array( 'title' => 'گلکسی بادز', 'url' => '/product-category/handsf?q=بادز' ),
							array( 'title' => 'اسپیکر', 'url' => '/product-category/speaker' ),
						),
					),
					array(
						'title' => 'ساعت هوشمند',
						'links' => array(
							array( 'title' => 'تمام ساعت‌ها', 'url' => '/product-category/watch' ),
							array( 'title' => 'اپل واچ', 'url' => '/product-category/watch?brand=اپل' ),
							array( 'title' => 'گلکسی واچ', 'url' => '/product-category/watch?brand=سامسونگ' ),
							array( 'title' => 'ساعت هواوی', 'url' => '/product-category/watch?brand=هواوی' ),
						),
					),
					array(
						'title' => 'تجهیزات موبایل',
						'links' => array(
							array( 'title' => 'کابل و شارژر', 'url' => '/product-category/kabl' ),
							array( 'title' => 'پاوربانک', 'url' => '/product-category/janebi?q=پاوربانک' ),
							array( 'title' => 'گارد و گلس', 'url' => '/product-category/guard' ),
							array( 'title' => 'فلش و مموری', 'url' => '/product-category/ramm' ),
						),
					),
				),
				'promo'   => array(
					'label' => 'گجت‌های پوشیدنی',
					'title' => 'ساعت هوشمند',
					'image' => 'store/ultra.webp',
					'style' => 'promo-gear',
					'url'   => '/product-category/watch',
				),
			),
			array(
				'id'      => 'mac',
				'title'   => 'مک‌بوک اپل',
				'icon'    => 'Laptop',
				'url'     => '/product-category/apple-macbook',
				'all'     => 'مشاهده همه مک‌بوک‌ها',
				'mode'    => 'manual',
				'auto_parent' => '',
				'columns' => array(
					array(
						'title' => 'خانواده مک‌بوک',
						'links' => array(
							array( 'title' => 'مک‌بوک ایر', 'url' => '/product-category/apple-macbook?q=مک‌بوک ایر' ),
							array( 'title' => 'مک‌بوک پرو', 'url' => '/product-category/apple-macbook?q=مک‌بوک پرو' ),
							array( 'title' => 'تمام مک‌بوک‌ها', 'url' => '/product-category/apple-macbook' ),
						),
					),
					array(
						'title' => 'حافظه داخلی',
						'links' => array(
							array( 'title' => '۲۵۶ گیگابایت', 'url' => '/product-category/apple-macbook?storage=256' ),
							array( 'title' => '۵۱۲ گیگابایت', 'url' => '/product-category/apple-macbook?storage=512' ),
						),
					),
					array(
						'title' => 'حافظه رم',
						'links' => array(
							array( 'title' => '۸ گیگابایت', 'url' => '/product-category/apple-macbook?ram=8' ),
							array( 'title' => '۱۶ گیگابایت', 'url' => '/product-category/apple-macbook?ram=16' ),
							array( 'title' => '۱۸ گیگابایت', 'url' => '/product-category/apple-macbook?ram=18' ),
						),
					),
				),
				'promo'   => array(
					'label' => 'سبک و قدرتمند',
					'title' => 'مک‌بوک ایر',
					'image' => 'store/air.webp',
					'style' => 'promo-mac',
					'url'   => '/product-category/apple-macbook?q=مک‌بوک ایر',
				),
			),
			array(
				'id'      => 'used',
				'title'   => 'گوشی کارکرده',
				'icon'    => 'RefreshCw',
				'url'     => '/product-category/stock',
				'all'     => 'مشاهده همه کارکرده‌ها',
				'mode'    => 'manual',
				'auto_parent' => '',
				'columns' => array(
					array(
						'title' => 'انتخاب برند',
						'links' => array(
							array( 'title' => 'آیفون کارکرده', 'url' => '/product-category/used-iphone' ),
							array( 'title' => 'سامسونگ کارکرده', 'url' => '/product-category/used-samsung' ),
							array( 'title' => 'شیائومی کارکرده', 'url' => '/product-category/used-xiaomi' ),
						),
					),
					array(
						'title' => 'انتخاب حافظه',
						'links' => array(
							array( 'title' => '۱۲۸ گیگابایت', 'url' => '/product-category/stock?storage=128' ),
							array( 'title' => '۲۵۶ گیگابایت', 'url' => '/product-category/stock?storage=256' ),
							array( 'title' => '۵۱۲ گیگابایت', 'url' => '/product-category/stock?storage=512' ),
						),
					),
					array(
						'title' => 'راهنمای خرید',
						'links' => array(
							array( 'title' => 'مقایسه محصولات', 'url' => '/compare' ),
							array( 'title' => 'مشاوره با فروشگاه', 'url' => '/contact' ),
							array( 'title' => 'سوالات متداول', 'url' => '/faq' ),
						),
					),
				),
				'promo'   => array(
					'label' => 'خرید اقتصادی',
					'title' => 'آیفون کارکرده',
					'image' => 'store/blue.webp',
					'style' => 'promo-used',
					'url'   => '/product-category/used-iphone',
				),
			),
			array(
				'id'      => 'journal',
				'title'   => 'مجله جم',
				'icon'    => 'BookOpen',
				'url'     => '/blog',
				'all'     => 'همه مقاله‌ها',
				'mode'    => 'manual',
				'auto_parent' => '',
				'columns' => array(
					array(
						'title' => 'موضوعات',
						'links' => array(
							array( 'title' => 'نقد و بررسی', 'url' => '/blog?topic=نقد و بررسی' ),
							array( 'title' => 'مقایسه', 'url' => '/blog?topic=مقایسه' ),
							array( 'title' => 'راهنمای خرید', 'url' => '/blog?topic=راهنمای خرید' ),
							array( 'title' => 'فناوری', 'url' => '/blog?topic=فناوری' ),
						),
					),
					array(
						'title' => 'بررسی تخصصی',
						'links' => array(
							array( 'title' => 'بررسی ایرپاد پرو ۲', 'url' => '/blog/airpod-pro-2-review' ),
						),
					),
					array(
						'title' => 'مقایسه‌های خواندنی',
						'links' => array(
							array( 'title' => 'گلکسی A۵۴ و A۳۴', 'url' => '/blog/samsung-galaxy-a54-vs-galaxy-a34' ),
						),
					),
				),
				'promo'   => array(
					'label' => 'از مجله جم',
					'title' => 'بررسی ایرپاد پرو ۲',
					'image' => 'store/buds.webp',
					'style' => 'promo-journal',
					'url'   => '/blog/airpod-pro-2-review',
				),
			),
		);
	}
}
