<?php
declare( strict_types=1 );
/**
 * پیش‌فرض‌های تنظیمات قالب جم‌استور.
 *
 * مقادیر پیش‌فرض هر ۷ تب و سازنده‌های megamenu/homepage؛ تفکیک‌شده از OptionsSchema (فاساد).
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\AttributeMapper;

final class OptionsDefaults {

	public static function defaults(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = self::build_defaults();
		return $cache;
	}

	private static function build_defaults(): array {
		return [
			'general' => [
				'brand_name' => 'جم استور',
				'logo_url' => '',
				'logo_id' => 0,
				'favicon_url' => '',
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
				'main_store_url' => 'https://jaamstore.ir/my_account/',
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
							$link( 'نقد و بررسی', '/blog?topic=نقد%20و%20بررسی' ),
							$link( 'مقایسه', '/blog?topic=مقایسه' ),
							$link( 'راهنمای خرید', '/blog?topic=راهنمای%20خرید' ),
							$link( 'فناوری', '/blog?topic=فناوری' ),
						],
					],
				],
				'promo' => [ 'label' => 'از مجله جم', 'title' => 'مجله جم را بخوانید', 'image' => 'store:buds', 'style' => 'promo-journal', 'href' => '/blog' ],
			],
		];
	}

	/* ---------------- خواندن / ادغام با پیش‌فرض ---------------- */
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
}
