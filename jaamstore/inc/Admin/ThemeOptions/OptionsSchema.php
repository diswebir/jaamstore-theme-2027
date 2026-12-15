<?php
/**
 * اسکیمای تنظیمات قالب — پیش‌فرض‌ها، Sanitization و ذخیره‌سازی jaamstore_options.
 *
 * پلن فاز ۲ گام ۱: هفت تب «داشبورد جم استور». هر تب یک فرم مجزا است که با AJAX
 * ذخیره می‌شود؛ sanitize_section برای هر تب فیلدهای همان تب را می‌سازد و
 * چک‌باکس غایب در فرم ارسالی یعنی ۰. درون‌ریزی JSON از همین مسیر whole-schema
 * می‌گذرد تا هیچ مقدار نامعتبر وارد دیتابیس نشود.
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\AttributeMapper;
use JaamStore\UI\Icons;

class OptionsSchema {

	const OPTION_KEY = 'jaamstore_options';

	/** ترتیب تب‌ها: کلید => عنوان فارسی. */
	public static function sections(): array {
		return [
			'general' => 'هویت برند و عمومی',
			'contact' => 'تماس و شبکه‌های اجتماعی',
			'header' => 'هدر، جستجو و مگامنو ساز',
			'homepage' => 'صفحه اصلی ساز',
			'shop' => 'فروشگاه و نگاشت ویژگی‌ها',
			'orders' => 'سبد خرید و سفارش‌ها',
			'tools' => 'ابزارها و پشتیبان‌گیری',
		];
	}

	public static function defaults(): array {
		return [
			'general' => [
				'brand_name' => 'جم استور',
				'logo_url' => '',
				'logo_id' => 0,
				'favicon_url' => '',
				'favicon_id' => 0,
				'footer_about' => 'فروشگاه آنلاین و حضوری تلفن همراه و لوازم جانبی در اصفهان. مشخصات گوشی‌ها را بررسی کنید، مدل‌ها را کنار هم بگذارید و برای خرید با ما در تماس باشید.',
				'copyright_text' => 'تمامی حقوق این وب‌سایت متعلق به جم استور است.',
				'back_to_top' => 1,
				'catalog_note_enabled' => 1,
				'catalog_note_text' => 'قیمت‌ها مربوط به آرشیو فروشگاه هستند. پیش از خرید، قیمت و موجودی روز را استعلام کنید.',
			],
			'contact' => [
				'mobile' => '09138008763',
				'phone' => '03132245500',
				'email' => 'hamrahjaam@gmail.com',
				'address' => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
				'postal_code' => '8143713911',
				'maps_url' => 'https://www.google.com/maps/search/?api=1&query=جم+استور+اصفهان+خیابان+فردوسی',
				'social_instagram' => 'https://instagram.com/jaamstore.ir',
				'social_telegram' => '',
				'social_whatsapp' => '',
				'social_eita' => '',
				'social_rubika' => '',
			],
			'header' => [
				'search_placeholder' => 'جستجو در محصولات، برندها و دسته‌بندی‌ها…',
				'search_suggestions' => [
					[ 'label' => 'آیفون ۱۷', 'query' => 'آیفون ۱۷', 'url' => '' ],
					[ 'label' => 'سامسونگ A56', 'query' => 'سامسونگ A56', 'url' => '' ],
					[ 'label' => 'ردمی نوت', 'query' => 'ردمی نوت', 'url' => '' ],
					[ 'label' => 'مک‌بوک ایر', 'query' => 'مک‌بوک ایر', 'url' => '' ],
					[ 'label' => 'ایرپاد', 'query' => 'ایرپاد', 'url' => '' ],
				],
				'desktop_bar_items' => [
					[ 'label' => 'فروشگاه', 'url' => '/shop', 'enabled' => 1 ],
					[ 'label' => 'لیست قیمت', 'url' => '/daily-price', 'enabled' => 1 ],
					[ 'label' => 'مقایسه محصولات', 'url' => '/compare', 'enabled' => 1 ],
					[ 'label' => 'مجله جم', 'url' => '/blog', 'enabled' => 1 ],
				],
				'megamenu' => self::default_megamenu(),
			],
			'homepage' => self::default_homepage(),
			'shop' => [
				'attribute_map' => [
					'brand' => '',
					'storage' => '',
					'ram' => '',
					'color' => '',
				],
				'spec_groups' => AttributeMapper::default_spec_groups(),
				'daily_price' => [
					'category_id' => 0,
					'per_page' => 100,
					'banner_text' => '',
				],
			],
			'orders' => [
				'mode' => 'request',
				'buy_box_note' => '',
				'shipping_note' => '',
				'checkout_notice_text' => '',
				'success_message' => 'درخواست شما ثبت شد؛ کارشناسان جم استور برای تأیید موجودی و هماهنگی ارسال با شما تماس می‌گیرند.',
			],
			'tools' => [],
		];
	}

	private static function default_megamenu(): array {
		$link = static function ( string $label, string $url ): array {
			return [ 'label' => $label, 'url' => $url ];
		};
		return [
			[
				'enabled' => 1,
				'title' => 'گوشی موبایل',
				'icon' => 'smartphone',
				'href' => '',
				'mode' => 'auto',
				'auto_category_id' => 0,
				'columns' => [
					[
						'title' => 'بر اساس قیمت',
						'links' => [
							$link( 'تا ۵۰ میلیون تومان', '/shop?max=50000000' ),
							$link( '۵۰ تا ۸۰ میلیون', '/shop?min=50000000&max=80000000' ),
							$link( '۸۰ تا ۱۲۰ میلیون', '/shop?min=80000000&max=120000000' ),
							$link( '۱۲۰ تا ۲۰۰ میلیون', '/shop?min=120000000&max=200000000' ),
							$link( 'بیش از ۲۰۰ میلیون', '/shop?min=200000001' ),
							$link( 'لیست قیمت موبایل', '/daily-price' ),
						],
					],
				],
				'promo' => [ 'label' => 'خانواده اپل', 'title' => 'سری آیفون ۱۷', 'image' => 'store:orange', 'style' => 'promo-phones', 'href' => '/shop?q=آیفون+۱۷' ],
			],
			[
				'enabled' => 1,
				'title' => 'لوازم جانبی',
				'icon' => 'headphones',
				'href' => '',
				'mode' => 'auto',
				'auto_category_id' => 0,
				'columns' => [
					[
						'title' => 'صدا و موسیقی',
						'links' => [
							$link( 'ایرپاد اپل', '/shop?q=ایرپاد' ),
							$link( 'گلکسی بادز', '/shop?q=بادز' ),
							$link( 'پاوربانک', '/shop?q=پاوربانک' ),
						],
					],
					[
						'title' => 'انتخاب برند ساعت',
						'links' => [
							$link( 'اپل واچ', '/shop?q=ساعت&brand=اپل' ),
							$link( 'گلکسی واچ', '/shop?q=ساعت&brand=سامسونگ' ),
						],
					],
				],
				'promo' => [ 'label' => 'گجت‌های پوشیدنی', 'title' => 'ساعت هوشمند', 'image' => 'store:ultra', 'style' => 'promo-gear', 'href' => '/shop?q=ساعت' ],
			],
			[
				'enabled' => 1,
				'title' => 'مک‌بوک اپل',
				'icon' => 'laptop',
				'href' => '',
				'mode' => 'auto',
				'auto_category_id' => 0,
				'columns' => [
					[
						'title' => 'خانواده مک‌بوک',
						'links' => [
							$link( 'مک‌بوک ایر', '/shop?q=مک‌بوک+ایر' ),
							$link( 'مک‌بوک پرو', '/shop?q=مک‌بوک+پرو' ),
							$link( 'تمام مک‌بوک‌ها', '/shop?q=مک‌بوک' ),
						],
					],
					[
						'title' => 'حافظه داخلی',
						'links' => [
							$link( '۲۵۶ گیگابایت', '/shop?storage=256' ),
							$link( '۵۱۲ گیگابایت', '/shop?storage=512' ),
						],
					],
					[
						'title' => 'حافظه رم',
						'links' => [
							$link( '۸ گیگابایت', '/shop?ram=8' ),
							$link( '۱۶ گیگابایت', '/shop?ram=16' ),
							$link( '۲۴ گیگابایت', '/shop?ram=24' ),
						],
					],
				],
				'promo' => [ 'label' => 'سبک و قدرتمند', 'title' => 'مک‌بوک ایر', 'image' => 'store:air', 'style' => 'promo-mac', 'href' => '/shop?q=مک‌بوک+ایر' ],
			],
			[
				'enabled' => 1,
				'title' => 'گوشی کارکرده',
				'icon' => 'refresh-cw',
				'href' => '',
				'mode' => 'auto',
				'auto_category_id' => 0,
				'columns' => [
					[
						'title' => 'انتخاب حافظه',
						'links' => [
							$link( '۱۲۸ گیگابایت', '/shop?storage=128' ),
							$link( '۲۵۶ گیگابایت', '/shop?storage=256' ),
						],
					],
					[
						'title' => 'راهنمای خرید',
						'links' => [
							$link( 'مقایسه محصولات', '/compare' ),
							$link( 'مشاوره با فروشگاه', '/contact' ),
							$link( 'سوالات متداول', '/faq' ),
						],
					],
				],
				'promo' => [ 'label' => 'خرید اقتصادی', 'title' => 'آیفون کارکرده', 'image' => 'store:blue', 'style' => 'promo-used', 'href' => '/shop?q=کارکرده' ],
			],
			[
				'enabled' => 1,
				'title' => 'مجله جم',
				'icon' => 'book-open',
				'href' => '/blog',
				'mode' => 'manual',
				'auto_category_id' => 0,
				'columns' => [
					[
						'title' => 'موضوعات',
						'links' => [
							$link( 'نقد و بررسی', '/blog?topic=نقد و بررسی' ),
							$link( 'مقایسه', '/blog?topic=مقایسه' ),
							$link( 'راهنمای خرید', '/blog?topic=راهنمای خرید' ),
							$link( 'فناوری', '/blog?topic=فناوری' ),
						],
					],
				],
				'promo' => [ 'label' => 'از مجله جم', 'title' => 'مجله جم را بخوانید', 'image' => 'store:buds', 'style' => 'promo-journal', 'href' => '/blog' ],
			],
		];
	}

	private static function default_homepage(): array {
		return [
			'sections_order' => [
				[ 'key' => 'hero', 'label' => 'اسلایدر اصلی و بنرها', 'enabled' => 1 ],
				[ 'key' => 'category_row', 'label' => 'گوی‌های دسته‌بندی سریع', 'enabled' => 1 ],
				[ 'key' => 'rail1', 'label' => 'ریل اول محصولات', 'enabled' => 1 ],
				[ 'key' => 'decision', 'label' => 'بنرهای مقایسه و لیست قیمت', 'enabled' => 1 ],
				[ 'key' => 'brands', 'label' => 'خرید بر اساس برند', 'enabled' => 1 ],
				[ 'key' => 'rail2', 'label' => 'ریل دوم محصولات', 'enabled' => 1 ],
				[ 'key' => 'magazine', 'label' => 'تازه‌های مجله جم', 'enabled' => 1 ],
				[ 'key' => 'benefits', 'label' => 'نوار مزایا', 'enabled' => 1 ],
			],
			'slides' => [
				[
					'title' => 'آیفون ۱۷ پرو مکس',
					'subtitle' => 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
					'button_text' => 'مشاهده مدل‌ها',
					'url' => '/shop?q=آیفون+۱۷',
					'icon' => 'smartphone',
					'image' => 'store:studio',
					'background' => '',
					'alt' => 'آیفون‌های سری ۱۷ پرو به رنگ نقره‌ای و سرمه‌ای',
				],
				[
					'title' => 'مک‌بوک ایر',
					'subtitle' => 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
					'button_text' => 'مشاهده مک‌بوک‌ها',
					'url' => '/shop?q=مک‌بوک+ایر',
					'icon' => 'laptop',
					'image' => 'store:air',
					'background' => '',
					'alt' => 'مک‌بوک ایر اپل',
				],
				[
					'title' => 'گوشی‌های سامسونگ',
					'subtitle' => 'از سری اقتصادی تا پرچم‌داران گلکسی',
					'button_text' => 'مشاهده گوشی‌ها',
					'url' => '/shop?q=سامسونگ',
					'icon' => 'smartphone',
					'image' => 'store:galaxy',
					'background' => '',
					'alt' => 'گلکسی اولترا با قلم هوشمند',
				],
				[
					'title' => 'مقایسه هوشمند',
					'subtitle' => 'قیمت و مشخصات چهار محصول در یک نگاه',
					'button_text' => 'شروع مقایسه',
					'url' => '/compare',
					'icon' => 'arrow-right-left',
					'image' => 'store:phones',
					'background' => '',
					'alt' => 'گوشی‌های هوشمند در کنار هم',
				],
			],
			'side_banners' => [
				'top' => [
					'title' => 'هدفون و هندزفری',
					'mobile_label' => 'ایرپاد',
					'image' => 'store:max',
					'url' => '/shop?q=ایرپاد',
					'background' => '',
				],
				'bottom' => [
					'title' => 'ساعت هوشمند',
					'mobile_label' => '',
					'image' => 'store:ultra',
					'url' => '/shop?q=ساعت',
					'background' => '',
				],
			],
			'category_row' => [
				'enabled' => 1,
				'mode' => 'manual',
				'items' => [
					[ 'label' => 'گوشی موبایل', 'url' => '/shop?q=گوشی', 'image' => 'store:orange', 'style' => 'orange', 'cord' => 0 ],
					[ 'label' => 'مک‌بوک', 'url' => '/shop?q=مک‌بوک', 'image' => 'store:air', 'style' => 'air', 'cord' => 0 ],
					[ 'label' => 'ساعت هوشمند', 'url' => '/shop?q=ساعت', 'image' => 'store:graphite', 'style' => 'graphite', 'cord' => 0 ],
					[ 'label' => 'ایرپاد و هندزفری', 'url' => '/shop?q=ایرپاد', 'image' => 'store:buds', 'style' => 'buds', 'cord' => 0 ],
					[ 'label' => 'اسپیکر', 'url' => '/shop?q=اسپیکر', 'image' => 'store:speaker', 'style' => 'speaker', 'cord' => 0 ],
					[ 'label' => 'پاوربانک', 'url' => '/shop?q=پاوربانک', 'image' => 'store:battery', 'style' => 'battery', 'cord' => 0 ],
					[ 'label' => 'کابل و شارژر', 'url' => '/shop?q=شارژر', 'image' => 'store:plug', 'style' => 'plug', 'cord' => 1 ],
					[ 'label' => 'گوشی کارکرده', 'url' => '/shop?q=کارکرده', 'image' => 'store:blue', 'style' => 'blue', 'cord' => 0 ],
				],
			],
			'rail1' => [
				'enabled' => 1,
				'title' => 'پیشنهادهای ویژه جم',
				'icon' => 'zap',
				'url' => '/shop?available=1',
				'count' => 12,
				'source' => 'featured',
				'category_id' => 0,
				'manual_ids' => [],
			],
			'decision' => [
				'enabled' => 1,
				'compare' => [
					'title' => 'مقایسه محصولات',
					'text' => 'تفاوت‌های چهار مدل را کنار هم ببینید.',
					'link_text' => 'شروع مقایسه',
					'image1' => 'store:lilac',
					'image2' => 'store:sage',
					'url' => '/compare',
				],
				'price' => [
					'title' => 'لیست قیمت موبایل',
					'text' => 'بر اساس برند و بودجه انتخاب کنید.',
					'link_text' => 'مشاهده قیمت‌ها',
					'image' => 'store:galaxy',
					'url' => '/daily-price',
				],
			],
			'brands' => [
				'enabled' => 1,
				'title' => 'خرید بر اساس برند',
				'url' => '/categories',
				'mode' => 'auto',
				'parent_category_id' => 0,
				'items' => [],
			],
			'rail2' => [
				'enabled' => 1,
				'title' => 'لوازم جانبی منتخب',
				'icon' => 'sparkles',
				'url' => '/shop',
				'count' => 12,
				'source' => 'latest_category',
				'category_id' => 0,
				'manual_ids' => [],
			],
			'magazine' => [
				'enabled' => 1,
				'title' => 'تازه‌های مجله جم',
				'count' => 3,
				'category_id' => 0,
				'url' => '/blog',
			],
			'benefits' => [
				[ 'icon' => 'truck', 'title' => 'ارسال به سراسر ایران', 'text' => 'پست یا تیپاکس', 'url' => '/faq' ],
				[ 'icon' => 'shield-check', 'title' => 'ضمانت اصالت کالا', 'text' => 'شرایط گارانتی و بازگشت', 'url' => '/terms' ],
				[ 'icon' => 'headset', 'title' => 'مشاوره تخصصی', 'text' => 'راهنمایی قبل از خرید', 'url' => '/contact' ],
				[ 'icon' => 'wallet-cards', 'title' => 'پیگیری سفارش', 'text' => 'بررسی وضعیت درخواست', 'url' => '/tracing' ],
			],
		];
	}

	/* ---------------- خواندن / ادغام با پیش‌فرض ---------------- */

	public static function get_options(): array {
		$saved = [];
		if ( function_exists( 'get_option' ) ) {
			$raw = get_option( self::OPTION_KEY, [] );
			$saved = is_array( $raw ) ? $raw : [];
		}
		return self::merge_defaults( self::defaults(), $saved );
	}

	public static function get_section( string $section ): array {
		$options = self::get_options();
		return isset( $options[ $section ] ) && is_array( $options[ $section ] ) ? $options[ $section ] : [];
	}

	/** ادغام عمیق: آرایه‌های انجمنی بازگشتی، لیست‌ها (تکرارگرها) جایگزین می‌شوند. */
	public static function merge_defaults( array $defaults, array $saved ): array {
		$out = $defaults;
		foreach ( $saved as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value )
				&& ! self::is_sequential( $defaults[ $key ] ) && ! self::is_sequential( $value )
			) {
				$out[ $key ] = self::merge_defaults( $defaults[ $key ], $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	private static function is_sequential( array $arr ): bool {
		if ( [] === $arr ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/* ---------------- ذخیره / بازنشانی ---------------- */

	/** ذخیره یک تب (خروجی sanitize_section با $from_form=true). */
	public static function update_section( string $section, array $sanitized ): bool {
		if ( ! isset( self::sections()[ $section ] ) ) {
			return false;
		}
		$stored = [];
		if ( function_exists( 'get_option' ) ) {
			$raw = get_option( self::OPTION_KEY, [] );
			$stored = is_array( $raw ) ? $raw : [];
		}
		$existing = isset( $stored[ $section ] ) ? $stored[ $section ] : null;
		if ( $existing === $sanitized ) {
			// مقدار بدون تغییر: update_option وردپرس false می‌دهد ولی ذخیره موفق است.
			return true;
		}
		$stored[ $section ] = $sanitized;
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}
		if ( update_option( self::OPTION_KEY, $stored ) ) {
			return true;
		}
		// fallback: اگر مقدار تازه با مقدار ذخیره‌شده برابر است، موفق حساب شود.
		$now = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		return is_array( $now ) && isset( $now[ $section ] ) && $now[ $section ] == $sanitized; // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison
	}

	public static function reset_section( string $section ): bool {
		$defaults = self::defaults();
		if ( ! isset( $defaults[ $section ] ) ) {
			return false;
		}
		return self::update_section( $section, $defaults[ $section ] );
	}

	/* ---------------- Sanitization ---------------- */

	private static function text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		return trim( strip_tags( $value ) );
	}

	private static function textarea( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'wp_kses_post' ) ) {
			return wp_kses_post( $value );
		}
		return trim( strip_tags( $value ) );
	}

	/** URL کامل یا مسیر داخلی (/shop?...)؛ رشته خالی مجاز است. */
	private static function url( $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( '' === $value ) {
			return '';
		}
		if ( function_exists( 'sanitize_url' ) ) {
			return sanitize_url( $value );
		}
		if ( function_exists( 'esc_url' ) ) {
			return esc_url( $value );
		}
		return str_replace( [ '"', "'", '<', '>', ' ' ], '', $value );
	}

	private static function key( $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $value );
		}
		return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) );
	}

	private static function bool_value( array $input, string $key, int $default, bool $from_form ): int {
		if ( array_key_exists( $key, $input ) ) {
			$value = $input[ $key ];
			if ( is_bool( $value ) ) {
				return $value ? 1 : 0;
			}
			if ( is_numeric( $value ) ) {
				return (int) $value ? 1 : 0;
			}
			return in_array( (string) $value, [ '1', 'true', 'on', 'yes' ], true ) ? 1 : 0;
		}
		return $from_form ? 0 : $default;
	}

	private static function int_value( $value, int $default = 0 ): int {
		return is_numeric( $value ) ? (int) $value : $default;
	}

	/** اعتبارسنجی مقدار تصویر ذخیره‌شده (store:/fallback:/رسانه/URL). */
	public static function sanitize_image_value( $value ): string {
		if ( is_numeric( $value ) ) {
			$id = (int) $value;
			return $id > 0 ? (string) $id : '';
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 'store:' ) ) {
			$slug = substr( $value, strlen( 'store:' ) );
			return '' !== StudioPresets::store_url( $slug ) ? 'store:' . $slug : '';
		}
		if ( 0 === strpos( $value, 'fallback:' ) ) {
			$file = substr( $value, strlen( 'fallback:' ) );
			return '' !== StudioPresets::fallback_url( $file ) ? 'fallback:' . $file : '';
		}
		if ( preg_match( '#^/#', $value ) || preg_match( '#^https?://#i', $value ) ) {
			return self::url( $value );
		}
		// اسلاگ استودیویی خام.
		if ( '' !== StudioPresets::store_url( $value ) ) {
			return 'store:' . $value;
		}
		return '';
	}

	public static function sanitize_icon( $value ): string {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$normalized = Icons::normalize_name( $value );
		return Icons::has( $normalized ) ? $normalized : '';
	}

	/** اجرای sanitize روی ردیف‌های تکرارگر و بازشماری آن‌ها. */
	private static function sanitize_rows( $rows, callable $row_sanitizer ): array {
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = call_user_func( $row_sanitizer, $row );
			if ( null !== $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/** ورودی اصلی sanitize یک تب. $from_form=true یعنی چک‌باکس غایب = خاموش. */
	public static function sanitize_section( string $section, array $input, bool $from_form = true ): array {
		switch ( $section ) {
			case 'general':
				return self::sanitize_general( $input, $from_form );
			case 'contact':
				return self::sanitize_contact( $input, $from_form );
			case 'header':
				return self::sanitize_header( $input, $from_form );
			case 'homepage':
				return self::sanitize_homepage( $input, $from_form );
			case 'shop':
				return self::sanitize_shop( $input, $from_form );
			case 'orders':
				return self::sanitize_orders( $input, $from_form );
			case 'tools':
				return [];
		}
		return [];
	}

	/** sanitize کل ساختار (درون‌ریزی JSON). null اگر ورودی معتبر نباشد. */
	public static function sanitize_all( $input ) {
		if ( ! is_array( $input ) ) {
			return null;
		}
		$out = [];
		foreach ( self::sections() as $section => $title ) {
			$out[ $section ] = isset( $input[ $section ] ) && is_array( $input[ $section ] )
				? self::sanitize_section( $section, $input[ $section ], false )
				: self::defaults()[ $section ];
		}
		return $out;
	}

	private static function sanitize_general( array $input, bool $from_form ): array {
		$default = self::defaults()['general'];
		// لوگو/فاوآیکون مقدار تصویرند (store:/fallback:/شناسه رسانه/URL) نه URL خام؛
		// شناسه رسانه از مقدار عددی مشتق می‌شود تا logo_id/favicon_id معنادار بمانند.
		$logo = isset( $input['logo_url'] ) ? self::sanitize_image_value( $input['logo_url'] ) : $default['logo_url'];
		$favicon = isset( $input['favicon_url'] ) ? self::sanitize_image_value( $input['favicon_url'] ) : $default['favicon_url'];
		$logo_id = is_numeric( $logo ) ? (int) $logo : ( '' === $logo && isset( $input['logo_id'] ) ? self::int_value( $input['logo_id'] ) : 0 );
		$favicon_id = is_numeric( $favicon ) ? (int) $favicon : ( '' === $favicon && isset( $input['favicon_id'] ) ? self::int_value( $input['favicon_id'] ) : 0 );
		return [
			'brand_name' => isset( $input['brand_name'] ) ? self::text( $input['brand_name'] ) : $default['brand_name'],
			'logo_url' => $logo,
			'logo_id' => $logo_id,
			'favicon_url' => $favicon,
			'favicon_id' => $favicon_id,
			'footer_about' => isset( $input['footer_about'] ) ? self::textarea( $input['footer_about'] ) : $default['footer_about'],
			'copyright_text' => isset( $input['copyright_text'] ) ? self::text( $input['copyright_text'] ) : $default['copyright_text'],
			'back_to_top' => self::bool_value( $input, 'back_to_top', (int) $default['back_to_top'], $from_form ),
			'catalog_note_enabled' => self::bool_value( $input, 'catalog_note_enabled', (int) $default['catalog_note_enabled'], $from_form ),
			'catalog_note_text' => isset( $input['catalog_note_text'] ) ? self::text( $input['catalog_note_text'] ) : $default['catalog_note_text'],
		];
	}

	private static function sanitize_contact( array $input, bool $from_form ): array {
		$default = self::defaults()['contact'];
		$email = isset( $input['email'] ) ? trim( (string) $input['email'] ) : $default['email'];
		if ( function_exists( 'sanitize_email' ) ) {
			$email = sanitize_email( $email );
		}
		return [
			'mobile' => isset( $input['mobile'] ) ? self::text( $input['mobile'] ) : $default['mobile'],
			'phone' => isset( $input['phone'] ) ? self::text( $input['phone'] ) : $default['phone'],
			'email' => $email,
			'address' => isset( $input['address'] ) ? self::textarea( $input['address'] ) : $default['address'],
			'postal_code' => isset( $input['postal_code'] ) ? self::text( $input['postal_code'] ) : $default['postal_code'],
			'maps_url' => isset( $input['maps_url'] ) ? self::url( $input['maps_url'] ) : $default['maps_url'],
			'social_instagram' => isset( $input['social_instagram'] ) ? self::url( $input['social_instagram'] ) : $default['social_instagram'],
			'social_telegram' => isset( $input['social_telegram'] ) ? self::url( $input['social_telegram'] ) : $default['social_telegram'],
			'social_whatsapp' => isset( $input['social_whatsapp'] ) ? self::url( $input['social_whatsapp'] ) : $default['social_whatsapp'],
			'social_eita' => isset( $input['social_eita'] ) ? self::url( $input['social_eita'] ) : $default['social_eita'],
			'social_rubika' => isset( $input['social_rubika'] ) ? self::url( $input['social_rubika'] ) : $default['social_rubika'],
		];
	}

	private static function sanitize_header( array $input, bool $from_form ): array {
		$default = self::defaults()['header'];

		$suggestions = isset( $input['search_suggestions'] )
			? self::sanitize_rows(
				$input['search_suggestions'],
				static function ( array $row ): array {
					return [
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'query' => isset( $row['query'] ) ? self::text( $row['query'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
					];
				}
			)
			: $default['search_suggestions'];
		$suggestions = array_values( array_filter( $suggestions, static function ( array $row ): bool {
			return '' !== $row['label'] || '' !== $row['query'];
		} ) );

		$desktop_bar = isset( $input['desktop_bar_items'] )
			? self::sanitize_rows(
				$input['desktop_bar_items'],
				static function ( array $row ) use ( $from_form ): array {
					return [
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'enabled' => self::bool_value( $row, 'enabled', 1, $from_form ),
					];
				}
			)
			: $default['desktop_bar_items'];

		$megamenu = isset( $input['megamenu'] )
			? self::sanitize_rows(
				$input['megamenu'],
				static function ( array $row ) use ( $from_form ): array {
					$columns = isset( $row['columns'] )
						? self::sanitize_rows(
							$row['columns'],
							static function ( array $column ): array {
								$links = isset( $column['links'] )
									? self::sanitize_rows(
										$column['links'],
										static function ( array $link_row ): array {
											return [
												'label' => isset( $link_row['label'] ) ? self::text( $link_row['label'] ) : '',
												'url' => isset( $link_row['url'] ) ? self::url( $link_row['url'] ) : '',
											];
										}
									)
									: [];
								return [
									'title' => isset( $column['title'] ) ? self::text( $column['title'] ) : '',
									'links' => $links,
								];
							}
						)
						: [];
					$promo_in = isset( $row['promo'] ) && is_array( $row['promo'] ) ? $row['promo'] : [];
					$promo_style = isset( $promo_in['style'] ) ? self::key( $promo_in['style'] ) : '';
					if ( ! in_array( $promo_style, [ 'promo-phones', 'promo-gear', 'promo-mac', 'promo-used', 'promo-journal' ], true ) ) {
						$promo_style = 'promo-phones';
					}
					$mode = isset( $row['mode'] ) ? self::key( $row['mode'] ) : 'auto';
					return [
						'enabled' => self::bool_value( $row, 'enabled', 1, $from_form ),
						'title' => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'icon' => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'href' => isset( $row['href'] ) ? self::url( $row['href'] ) : '',
						'mode' => 'manual' === $mode ? 'manual' : 'auto',
						'auto_category_id' => isset( $row['auto_category_id'] ) ? self::int_value( $row['auto_category_id'] ) : 0,
						'columns' => $columns,
						'promo' => [
							'label' => isset( $promo_in['label'] ) ? self::text( $promo_in['label'] ) : '',
							'title' => isset( $promo_in['title'] ) ? self::text( $promo_in['title'] ) : '',
							'image' => isset( $promo_in['image'] ) ? self::sanitize_image_value( $promo_in['image'] ) : '',
							'style' => $promo_style,
							'href' => isset( $promo_in['href'] ) ? self::url( $promo_in['href'] ) : '',
						],
					];
				}
			)
			: $default['megamenu'];

		return [
			'search_placeholder' => isset( $input['search_placeholder'] ) ? self::text( $input['search_placeholder'] ) : $default['search_placeholder'],
			'search_suggestions' => $suggestions,
			'desktop_bar_items' => $desktop_bar,
			'megamenu' => $megamenu,
		];
	}

	private static function sanitize_rail( array $input, array $default, bool $from_form ): array {
		$source = isset( $input['source'] ) ? self::key( $input['source'] ) : (string) $default['source'];
		if ( ! in_array( $source, [ 'manual', 'featured', 'sale', 'latest_category' ], true ) ) {
			$source = 'featured';
		}
		$manual_ids = [];
		if ( isset( $input['manual_ids'] ) && is_array( $input['manual_ids'] ) ) {
			foreach ( $input['manual_ids'] as $row ) {
				$id = 0;
				if ( is_array( $row ) && isset( $row['product_id'] ) ) {
					$id = self::int_value( $row['product_id'] );
				} elseif ( is_numeric( $row ) ) {
					$id = (int) $row;
				}
				if ( $id > 0 ) {
					$manual_ids[] = $id;
				}
			}
		} elseif ( isset( $default['manual_ids'] ) ) {
			$manual_ids = array_map( 'intval', (array) $default['manual_ids'] );
		}
		$count = isset( $input['count'] ) ? self::int_value( $input['count'], (int) $default['count'] ) : (int) $default['count'];
		if ( $count < 1 ) {
			$count = 1;
		}
		if ( $count > 50 ) {
			$count = 50;
		}
		return [
			'enabled' => self::bool_value( $input, 'enabled', isset( $default['enabled'] ) ? (int) $default['enabled'] : 1, $from_form ),
			'title' => isset( $input['title'] ) ? self::text( $input['title'] ) : (string) $default['title'],
			'icon' => isset( $input['icon'] ) ? self::sanitize_icon( $input['icon'] ) : self::sanitize_icon( $default['icon'] ?? '' ),
			'url' => isset( $input['url'] ) ? self::url( $input['url'] ) : (string) $default['url'],
			'count' => $count,
			'source' => $source,
			'category_id' => isset( $input['category_id'] ) ? self::int_value( $input['category_id'] ) : (int) $default['category_id'],
			'manual_ids' => $manual_ids,
		];
	}

	private static function sanitize_homepage( array $input, bool $from_form ): array {
		$default = self::defaults()['homepage'];

		$sections_order = isset( $input['sections_order'] )
			? self::sanitize_rows(
				$input['sections_order'],
				static function ( array $row ) use ( $from_form ): array {
					return [
						'key' => isset( $row['key'] ) ? self::key( $row['key'] ) : '',
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'enabled' => self::bool_value( $row, 'enabled', 1, $from_form ),
					];
				}
			)
			: $default['sections_order'];
		// فقط کلیدهای شناخته‌شده، بدون تکرار؛ بخش جاافتاده با پیش‌فرض به انتها اضافه می‌شود.
		$known_sections = [];
		foreach ( $default['sections_order'] as $default_section ) {
			$known_sections[ $default_section['key'] ] = $default_section;
		}
		$clean_sections = [];
		$seen_sections = [];
		foreach ( $sections_order as $section_row ) {
			$skey = $section_row['key'];
			if ( ! isset( $known_sections[ $skey ] ) || isset( $seen_sections[ $skey ] ) ) {
				continue;
			}
			$seen_sections[ $skey ] = true;
			if ( '' === $section_row['label'] ) {
				$section_row['label'] = $known_sections[ $skey ]['label'];
			}
			$clean_sections[] = $section_row;
		}
		foreach ( $known_sections as $skey => $default_section ) {
			if ( ! isset( $seen_sections[ $skey ] ) ) {
				$clean_sections[] = $default_section;
			}
		}
		$sections_order = $clean_sections;

		$slides = isset( $input['slides'] )
			? self::sanitize_rows(
				$input['slides'],
				static function ( array $row ): array {
					return [
						'title' => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'subtitle' => isset( $row['subtitle'] ) ? self::text( $row['subtitle'] ) : '',
						'button_text' => isset( $row['button_text'] ) ? self::text( $row['button_text'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'icon' => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'image' => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : '',
						'background' => isset( $row['background'] ) ? self::text( $row['background'] ) : '',
						'alt' => isset( $row['alt'] ) ? self::text( $row['alt'] ) : '',
					];
				}
			)
			: $default['slides'];

		$banner = static function ( $row, array $fallback ): array {
			if ( ! is_array( $row ) ) {
				return $fallback;
			}
			return [
				'title' => isset( $row['title'] ) ? self::text( $row['title'] ) : $fallback['title'],
				'mobile_label' => isset( $row['mobile_label'] ) ? self::text( $row['mobile_label'] ) : $fallback['mobile_label'],
				'image' => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : $fallback['image'],
				'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : $fallback['url'],
				'background' => isset( $row['background'] ) ? self::text( $row['background'] ) : $fallback['background'],
			];
		};
		$side_in = isset( $input['side_banners'] ) && is_array( $input['side_banners'] ) ? $input['side_banners'] : [];
		$side_banners = [
			'top' => $banner( isset( $side_in['top'] ) ? $side_in['top'] : null, $default['side_banners']['top'] ),
			'bottom' => $banner( isset( $side_in['bottom'] ) ? $side_in['bottom'] : null, $default['side_banners']['bottom'] ),
		];

		$cat_in = isset( $input['category_row'] ) && is_array( $input['category_row'] ) ? $input['category_row'] : [];
		$cat_items = isset( $cat_in['items'] )
			? self::sanitize_rows(
				$cat_in['items'],
				static function ( array $row ) use ( $from_form ): array {
					$style = isset( $row['style'] ) ? self::key( $row['style'] ) : '';
					$allowed_orb = [ 'orange', 'air', 'graphite', 'buds', 'speaker', 'battery', 'plug', 'blue' ];
					return [
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'image' => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : '',
						'style' => in_array( $style, $allowed_orb, true ) ? $style : 'orange',
						'cord' => self::bool_value( $row, 'cord', 0, $from_form ),
					];
				}
			)
			: $default['category_row']['items'];

		$rail1_in = isset( $input['rail1'] ) && is_array( $input['rail1'] ) ? $input['rail1'] : $default['rail1'];
		$rail2_in = isset( $input['rail2'] ) && is_array( $input['rail2'] ) ? $input['rail2'] : $default['rail2'];

		$dec_in = isset( $input['decision'] ) && is_array( $input['decision'] ) ? $input['decision'] : [];
		$compare_in = isset( $dec_in['compare'] ) && is_array( $dec_in['compare'] ) ? $dec_in['compare'] : $default['decision']['compare'];
		$price_in = isset( $dec_in['price'] ) && is_array( $dec_in['price'] ) ? $dec_in['price'] : $default['decision']['price'];

		$brands_in = isset( $input['brands'] ) && is_array( $input['brands'] ) ? $input['brands'] : $default['brands'];
		$brands_items = isset( $brands_in['items'] )
			? self::sanitize_rows(
				$brands_in['items'],
				static function ( array $row ): array {
					return [
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'category_id' => isset( $row['category_id'] ) ? self::int_value( $row['category_id'] ) : 0,
					];
				}
			)
			: $default['brands']['items'];

		$mag_in = isset( $input['magazine'] ) && is_array( $input['magazine'] ) ? $input['magazine'] : $default['magazine'];
		$mag_count = isset( $mag_in['count'] ) ? self::int_value( $mag_in['count'], (int) $default['magazine']['count'] ) : (int) $default['magazine']['count'];
		if ( $mag_count < 1 ) {
			$mag_count = 1;
		}
		if ( $mag_count > 12 ) {
			$mag_count = 12;
		}

		$benefits = isset( $input['benefits'] )
			? self::sanitize_rows(
				$input['benefits'],
				static function ( array $row ): array {
					return [
						'icon' => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'title' => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'text' => isset( $row['text'] ) ? self::text( $row['text'] ) : '',
						'url' => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
					];
				}
			)
			: $default['benefits'];

		return [
			'sections_order' => $sections_order,
			'slides' => $slides,
			'side_banners' => $side_banners,
			'category_row' => [
				'enabled' => self::bool_value( $cat_in, 'enabled', 1, $from_form ),
				'mode' => isset( $cat_in['mode'] ) && 'manual' === self::key( $cat_in['mode'] ) ? 'manual' : 'auto',
				'items' => $cat_items,
			],
			'rail1' => self::sanitize_rail( $rail1_in, $default['rail1'], $from_form ),
			'decision' => [
				'enabled' => self::bool_value( $dec_in, 'enabled', 1, $from_form ),
				'compare' => [
					'title' => isset( $compare_in['title'] ) ? self::text( $compare_in['title'] ) : $default['decision']['compare']['title'],
					'text' => isset( $compare_in['text'] ) ? self::text( $compare_in['text'] ) : $default['decision']['compare']['text'],
					'link_text' => isset( $compare_in['link_text'] ) ? self::text( $compare_in['link_text'] ) : $default['decision']['compare']['link_text'],
					'image1' => isset( $compare_in['image1'] ) ? self::sanitize_image_value( $compare_in['image1'] ) : $default['decision']['compare']['image1'],
					'image2' => isset( $compare_in['image2'] ) ? self::sanitize_image_value( $compare_in['image2'] ) : $default['decision']['compare']['image2'],
					'url' => isset( $compare_in['url'] ) ? self::url( $compare_in['url'] ) : $default['decision']['compare']['url'],
				],
				'price' => [
					'title' => isset( $price_in['title'] ) ? self::text( $price_in['title'] ) : $default['decision']['price']['title'],
					'text' => isset( $price_in['text'] ) ? self::text( $price_in['text'] ) : $default['decision']['price']['text'],
					'link_text' => isset( $price_in['link_text'] ) ? self::text( $price_in['link_text'] ) : $default['decision']['price']['link_text'],
					'image' => isset( $price_in['image'] ) ? self::sanitize_image_value( $price_in['image'] ) : $default['decision']['price']['image'],
					'url' => isset( $price_in['url'] ) ? self::url( $price_in['url'] ) : $default['decision']['price']['url'],
				],
			],
			'brands' => [
				'enabled' => self::bool_value( $brands_in, 'enabled', 1, $from_form ),
				'title' => isset( $brands_in['title'] ) ? self::text( $brands_in['title'] ) : $default['brands']['title'],
				'url' => isset( $brands_in['url'] ) ? self::url( $brands_in['url'] ) : $default['brands']['url'],
				'mode' => isset( $brands_in['mode'] ) && 'manual' === self::key( $brands_in['mode'] ) ? 'manual' : 'auto',
				'parent_category_id' => isset( $brands_in['parent_category_id'] ) ? self::int_value( $brands_in['parent_category_id'] ) : 0,
				'items' => $brands_items,
			],
			'rail2' => self::sanitize_rail( $rail2_in, $default['rail2'], $from_form ),
			'magazine' => [
				'enabled' => self::bool_value( $mag_in, 'enabled', 1, $from_form ),
				'title' => isset( $mag_in['title'] ) ? self::text( $mag_in['title'] ) : $default['magazine']['title'],
				'count' => $mag_count,
				'category_id' => isset( $mag_in['category_id'] ) ? self::int_value( $mag_in['category_id'] ) : 0,
				'url' => isset( $mag_in['url'] ) ? self::url( $mag_in['url'] ) : $default['magazine']['url'],
			],
			'benefits' => $benefits,
		];
	}

	private static function sanitize_shop( array $input, bool $from_form ): array {
		$default = self::defaults()['shop'];
		$map_in = isset( $input['attribute_map'] ) && is_array( $input['attribute_map'] ) ? $input['attribute_map'] : [];
		$map_field = static function ( string $field ) use ( $map_in, $default ): string {
			if ( ! isset( $map_in[ $field ] ) ) {
				return (string) $default['attribute_map'][ $field ];
			}
			$value = trim( (string) $map_in[ $field ] );
			if ( '' === $value ) {
				return '';
			}
			// نگاشت می‌تواند نامک تاکسونومی (pa_brand) یا نام نمایشی فارسی ویژگی باشد؛
			// هر دو با sanitize_text_field نگه داشته می‌شوند تا AttributeMapper تطبیق دهد.
			return self::text( $value );
		};

		$spec_groups = isset( $input['spec_groups'] )
			? self::sanitize_rows(
				$input['spec_groups'],
				static function ( array $row ): array {
					$keys = [];
					$raw_keys = '';
					if ( isset( $row['keys_text'] ) ) {
						$raw_keys = (string) $row['keys_text'];
					} elseif ( isset( $row['keys'] ) && is_array( $row['keys'] ) ) {
						$raw_keys = implode( "\n", $row['keys'] );
					} elseif ( isset( $row['keys'] ) ) {
						$raw_keys = (string) $row['keys'];
					}
					foreach ( preg_split( '/[\r\n،,]+/u', $raw_keys ) as $key ) {
						$key = trim( $key );
						if ( '' !== $key ) {
							$keys[] = $key;
						}
					}
					return [
						'name' => isset( $row['name'] ) ? self::text( $row['name'] ) : '',
						'keys' => $keys,
					];
				}
			)
			: $default['spec_groups'];
		$spec_groups = array_values(
			array_filter(
				$spec_groups,
				static function ( array $group ): bool {
					return '' !== $group['name'];
				}
			)
		);
		// کلید مشخصه فقط در اولین گروهی می‌ماند که آمده است (داخل گروه و بین گروه‌ها)
		// تا AttributeMapper مشخصه را در دو گروه تکرار نکند.
		$seen_spec_keys = [];
		foreach ( $spec_groups as $gi => $group ) {
			$clean_keys = [];
			foreach ( $group['keys'] as $spec_key ) {
				if ( isset( $seen_spec_keys[ $spec_key ] ) ) {
					continue;
				}
				$seen_spec_keys[ $spec_key ] = true;
				$clean_keys[] = $spec_key;
			}
			$spec_groups[ $gi ]['keys'] = $clean_keys;
		}

		$daily_in = isset( $input['daily_price'] ) && is_array( $input['daily_price'] ) ? $input['daily_price'] : [];
		$per_page = isset( $daily_in['per_page'] ) ? self::int_value( $daily_in['per_page'], 100 ) : 100;
		if ( $per_page < 1 ) {
			$per_page = 1;
		}
		if ( $per_page > 500 ) {
			$per_page = 500;
		}

		return [
			'attribute_map' => [
				'brand' => $map_field( 'brand' ),
				'storage' => $map_field( 'storage' ),
				'ram' => $map_field( 'ram' ),
				'color' => $map_field( 'color' ),
			],
			'spec_groups' => $spec_groups,
			'daily_price' => [
				'category_id' => isset( $daily_in['category_id'] ) ? self::int_value( $daily_in['category_id'] ) : 0,
				'per_page' => $per_page,
				'banner_text' => isset( $daily_in['banner_text'] ) ? self::text( $daily_in['banner_text'] ) : '',
			],
		];
	}

	private static function sanitize_orders( array $input, bool $from_form ): array {
		$default = self::defaults()['orders'];
		$mode = isset( $input['mode'] ) ? self::key( $input['mode'] ) : (string) $default['mode'];
		return [
			'mode' => 'online' === $mode ? 'online' : 'request',
			'buy_box_note' => isset( $input['buy_box_note'] ) ? self::text( $input['buy_box_note'] ) : $default['buy_box_note'],
			'shipping_note' => isset( $input['shipping_note'] ) ? self::text( $input['shipping_note'] ) : $default['shipping_note'],
			'checkout_notice_text' => isset( $input['checkout_notice_text'] ) ? self::textarea( $input['checkout_notice_text'] ) : $default['checkout_notice_text'],
			'success_message' => isset( $input['success_message'] ) ? self::textarea( $input['success_message'] ) : $default['success_message'],
		];
	}

	/* ---------------- برون‌ریزی / درون‌ریزی ---------------- */

	public static function export_json(): string {
		$json = function_exists( 'wp_json_encode' )
			? wp_json_encode( self::get_options(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE )
			: json_encode( self::get_options(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		return false === $json ? '{}' : $json;
	}

	/** درون‌ریزی: خروجی sanitize_all یا null اگر JSON معتبر نباشد. */
	public static function sanitize_import( string $json ) {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		return self::sanitize_all( $decoded );
	}
}
