<?php
/**
 * پیش‌فرض‌های تنظیمات قالب جم‌استور.
 *
 * مقادیر پیش‌فرض هر ۷ تب و سازنده‌های megamenu/homepage؛ تفکیک‌شده از OptionsSchema (فاساد).
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Catalog\AttributeMapper;

/**
 * Options defaults.
 */
final class OptionsDefaults {

	/**
	 * Defaults.
	 *
	 * @return array<mixed>
	 */
	public static function defaults(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = self::build_defaults();
		return $cache;
	}

	/**
	 * Build defaults.
	 *
	 * @return array<mixed>
	 */
	private static function build_defaults(): array {
		return array(
			'general'               => array(
				'brand_name'           => 'جم استور',
				'logo_url'             => '',
				'logo_id'              => 0,
				'favicon_url'          => '',
				'footer_about'         => 'فروشگاه آنلاین و حضوری تلفن همراه و لوازم جانبی در اصفهان. مشخصات گوشی‌ها را بررسی کنید، مدل‌ها را کنار هم بگذارید و برای خرید با ما در تماس باشید.',
				'copyright_text'       => 'تمامی حقوق این وب‌سایت متعلق به جم استور است.',
				'back_to_top'          => 1,
				'catalog_note_enabled' => 1,
				'catalog_note_text'    => 'قیمت‌ها مربوط به آرشیو فروشگاه هستند. پیش از خرید، قیمت و موجودی روز را استعلام کنید.',
			),
			'contact'           => array(
				'mobile'           => '09138008763',
				'phone'            => '03132245500',
				'email'            => 'hamrahjaam@gmail.com',
				'address'          => 'اصفهان، خیابان فردوسی، جنب بانک صادرات، فروشگاه همراه جم، پلاک ۷۷',
				'postal_code'      => '8143713911',
				'maps_url'         => 'https://www.google.com/maps/search/?api=1&query=جم+استور+اصفهان+خیابان+فردوسی',
				'social_instagram' => 'https://instagram.com/jaamstore.ir',
				'social_telegram'  => '',
				'social_whatsapp'  => '',
				'social_eita'      => '',
				'social_rubika'    => '',
			),
			'header'              => array(
				'search_placeholder' => 'جستجو در محصولات، برندها و دسته‌بندی‌ها…',
				'search_suggestions' => array(
					array(
						'label' => 'آیفون ۱۷',
						'query' => 'آیفون ۱۷',
						'url'   => '',
					),
					array(
						'label' => 'سامسونگ A56',
						'query' => 'سامسونگ A56',
						'url'   => '',
					),
					array(
						'label' => 'ردمی نوت',
						'query' => 'ردمی نوت',
						'url'   => '',
					),
					array(
						'label' => 'مک‌بوک ایر',
						'query' => 'مک‌بوک ایر',
						'url'   => '',
					),
					array(
						'label' => 'ایرپاد',
						'query' => 'ایرپاد',
						'url'   => '',
					),
				),
				'desktop_bar_items'  => array(
					array(
						'label'   => 'فروشگاه',
						'url'     => '/shop',
						'enabled' => 1,
					),
					array(
						'label'   => 'لیست قیمت',
						'url'     => '/daily-price',
						'enabled' => 1,
					),
					array(
						'label'   => 'مقایسه محصولات',
						'url'     => '/compare',
						'enabled' => 1,
					),
					array(
						'label'   => 'مجله جم',
						'url'     => '/blog',
						'enabled' => 1,
					),
				),
				'megamenu'           => self::default_megamenu(),
			),
			'homepage'       => self::default_homepage(),
			'shop'           => array(
				'attribute_map' => array(
					'brand'        => '',
					'storage'      => '',
					'ram'          => '',
					'color'        => '',
				),
				'spec_groups'  => AttributeMapper::default_spec_groups(),
				'daily_price'  => array(
					'category_id' => 0,
					'per_page'    => 100,
					'banner_text' => '',
				),
			),
			'orders'                => array(
				'mode'                 => 'request',
				'buy_box_note'         => '',
				'shipping_note'        => '',
				'checkout_notice_text' => '',
				'success_message'      => 'درخواست شما ثبت شد؛ کارشناسان جم استور برای تأیید موجودی و هماهنگی ارسال با شما تماس می‌گیرند.',
				'main_store_url'       => 'https://jaamstore.ir/my_account/',
			),
			'tools'    => array(),
		);
	}

	/**
	 * Default megamenu.
	 *
	 * @return array<mixed>
	 */
	private static function default_megamenu(): array {
		$link = static function ( string $label, string $url ): array {
			return array(
				'label' => $label,
				'url'   => $url,
			);
		};
		return array(
			array(
				'enabled'          => 1,
				'title'            => 'گوشی موبایل',
				'icon'             => 'smartphone',
				'href'             => '',
				'mode'             => 'auto',
				'auto_category_id' => 0,
				'columns'          => array(
					array(
						'title' => 'بر اساس قیمت',
						'links' => array(
							$link( 'تا ۵۰ میلیون تومان', '/shop?max=50000000' ),
							$link( '۵۰ تا ۸۰ میلیون', '/shop?min=50000000&max=80000000' ),
							$link( '۸۰ تا ۱۲۰ میلیون', '/shop?min=80000000&max=120000000' ),
							$link( '۱۲۰ تا ۲۰۰ میلیون', '/shop?min=120000000&max=200000000' ),
							$link( 'بیش از ۲۰۰ میلیون', '/shop?min=200000001' ),
							$link( 'لیست قیمت موبایل', '/daily-price' ),
						),
					),
				),
				'promo'  => array(
					'label' => 'خانواده اپل',
					'title' => 'سری آیفون ۱۷',
					'image' => 'store:orange',
					'style' => 'promo-phones',
					'href'  => '/shop?q=آیفون+۱۷',
				),
			),
			array(
				'enabled'          => 1,
				'title'            => 'لوازم جانبی',
				'icon'             => 'headphones',
				'href'             => '',
				'mode'             => 'auto',
				'auto_category_id' => 0,
				'columns'          => array(
					array(
						'title' => 'صدا و موسیقی',
						'links' => array(
							$link( 'ایرپاد اپل', '/shop?q=ایرپاد' ),
							$link( 'گلکسی بادز', '/shop?q=بادز' ),
							$link( 'پاوربانک', '/shop?q=پاوربانک' ),
						),
					),
					array(
						'title' => 'انتخاب برند ساعت',
						'links' => array(
							$link( 'اپل واچ', '/shop?q=ساعت&brand=اپل' ),
							$link( 'گلکسی واچ', '/shop?q=ساعت&brand=سامسونگ' ),
						),
					),
				),
				'promo'  => array(
					'label' => 'گجت‌های پوشیدنی',
					'title' => 'ساعت هوشمند',
					'image' => 'store:ultra',
					'style' => 'promo-gear',
					'href'  => '/shop?q=ساعت',
				),
			),
			array(
				'enabled'          => 1,
				'title'            => 'مک‌بوک اپل',
				'icon'             => 'laptop',
				'href'             => '',
				'mode'             => 'auto',
				'auto_category_id' => 0,
				'columns'          => array(
					array(
						'title' => 'خانواده مک‌بوک',
						'links' => array(
							$link( 'مک‌بوک ایر', '/shop?q=مک‌بوک+ایر' ),
							$link( 'مک‌بوک پرو', '/shop?q=مک‌بوک+پرو' ),
							$link( 'تمام مک‌بوک‌ها', '/shop?q=مک‌بوک' ),
						),
					),
					array(
						'title' => 'حافظه داخلی',
						'links' => array(
							$link( '۲۵۶ گیگابایت', '/shop?storage=256' ),
							$link( '۵۱۲ گیگابایت', '/shop?storage=512' ),
						),
					),
					array(
						'title' => 'حافظه رم',
						'links' => array(
							$link( '۸ گیگابایت', '/shop?ram=8' ),
							$link( '۱۶ گیگابایت', '/shop?ram=16' ),
							$link( '۲۴ گیگابایت', '/shop?ram=24' ),
						),
					),
				),
				'promo'  => array(
					'label' => 'سبک و قدرتمند',
					'title' => 'مک‌بوک ایر',
					'image' => 'store:air',
					'style' => 'promo-mac',
					'href'  => '/shop?q=مک‌بوک+ایر',
				),
			),
			array(
				'enabled'          => 1,
				'title'            => 'گوشی کارکرده',
				'icon'             => 'refresh-cw',
				'href'             => '',
				'mode'             => 'auto',
				'auto_category_id' => 0,
				'columns'          => array(
					array(
						'title' => 'انتخاب حافظه',
						'links' => array(
							$link( '۱۲۸ گیگابایت', '/shop?storage=128' ),
							$link( '۲۵۶ گیگابایت', '/shop?storage=256' ),
						),
					),
					array(
						'title' => 'راهنمای خرید',
						'links' => array(
							$link( 'مقایسه محصولات', '/compare' ),
							$link( 'مشاوره با فروشگاه', '/contact' ),
							$link( 'سوالات متداول', '/faq' ),
						),
					),
				),
				'promo'  => array(
					'label' => 'خرید اقتصادی',
					'title' => 'آیفون کارکرده',
					'image' => 'store:blue',
					'style' => 'promo-used',
					'href'  => '/shop?q=کارکرده',
				),
			),
			array(
				'enabled'          => 1,
				'title'            => 'مجله جم',
				'icon'             => 'book-open',
				'href'             => '/blog',
				'mode'             => 'manual',
				'auto_category_id' => 0,
				'columns'          => array(
					array(
						'title' => 'موضوعات',
						'links' => array(
							$link( 'نقد و بررسی', '/blog?topic=نقد%20و%20بررسی' ),
							$link( 'مقایسه', '/blog?topic=مقایسه' ),
							$link( 'راهنمای خرید', '/blog?topic=راهنمای%20خرید' ),
							$link( 'فناوری', '/blog?topic=فناوری' ),
						),
					),
				),
				'promo'  => array(
					'label' => 'از مجله جم',
					'title' => 'مجله جم را بخوانید',
					'image' => 'store:buds',
					'style' => 'promo-journal',
					'href'  => '/blog',
				),
			),
		);
	}

	/* ---------------- خواندن / ادغام با پیش‌فرض ---------------- */
	/**
	 * Default homepage.
	 *
	 * @return array<mixed>
	 */
	private static function default_homepage(): array {
		return array(
			'sections_order' => array(
				array(
					'key'     => 'hero',
					'label'   => 'اسلایدر اصلی و بنرها',
					'enabled' => 1,
				),
				array(
					'key'     => 'category_row',
					'label'   => 'گوی‌های دسته‌بندی سریع',
					'enabled' => 1,
				),
				array(
					'key'     => 'rail1',
					'label'   => 'ریل اول محصولات',
					'enabled' => 1,
				),
				array(
					'key'     => 'decision',
					'label'   => 'بنرهای مقایسه و لیست قیمت',
					'enabled' => 1,
				),
				array(
					'key'     => 'brands',
					'label'   => 'خرید بر اساس برند',
					'enabled' => 1,
				),
				array(
					'key'     => 'rail2',
					'label'   => 'ریل دوم محصولات',
					'enabled' => 1,
				),
				array(
					'key'     => 'magazine',
					'label'   => 'تازه‌های مجله جم',
					'enabled' => 1,
				),
				array(
					'key'     => 'benefits',
					'label'   => 'نوار مزایا',
					'enabled' => 1,
				),
			),
			'slides'         => array(
				array(
					'title'       => 'آیفون ۱۷ پرو مکس',
					'subtitle'    => 'دوربین ۴۸ مگاپیکسلی، نمایشگر ۶٫۹ اینچی',
					'button_text' => 'مشاهده مدل‌ها',
					'url'         => '/shop?q=آیفون+۱۷',
					'icon'        => 'smartphone',
					'image'       => 'store:studio',
					'background'  => '',
					'alt'         => 'آیفون‌های سری ۱۷ پرو به رنگ نقره‌ای و سرمه‌ای',
				),
				array(
					'title'       => 'مک‌بوک ایر',
					'subtitle'    => 'مدل‌ها را بر اساس حافظه و تراشه بررسی کنید',
					'button_text' => 'مشاهده مک‌بوک‌ها',
					'url'         => '/shop?q=مک‌بوک+ایر',
					'icon'        => 'laptop',
					'image'       => 'store:air',
					'background'  => '',
					'alt'         => 'مک‌بوک ایر اپل',
				),
				array(
					'title'       => 'گوشی‌های سامسونگ',
					'subtitle'    => 'از سری اقتصادی تا پرچم‌داران گلکسی',
					'button_text' => 'مشاهده گوشی‌ها',
					'url'         => '/shop?q=سامسونگ',
					'icon'        => 'smartphone',
					'image'       => 'store:galaxy',
					'background'  => '',
					'alt'         => 'گلکسی اولترا با قلم هوشمند',
				),
				array(
					'title'       => 'مقایسه هوشمند',
					'subtitle'    => 'قیمت و مشخصات چهار محصول در یک نگاه',
					'button_text' => 'شروع مقایسه',
					'url'         => '/compare',
					'icon'        => 'arrow-right-left',
					'image'       => 'store:phones',
					'background'  => '',
					'alt'         => 'گوشی‌های هوشمند در کنار هم',
				),
			),
			'side_banners'   => array(
				'top'           => array(
					'title'        => 'هدفون و هندزفری',
					'mobile_label' => 'ایرپاد',
					'image'        => 'store:max',
					'url'          => '/shop?q=ایرپاد',
					'background'   => '',
				),
				'bottom'        => array(
					'title'        => 'ساعت هوشمند',
					'mobile_label' => '',
					'image'        => 'store:ultra',
					'url'          => '/shop?q=ساعت',
					'background'   => '',
				),
			),
			'category_row' => array(
				'enabled'     => 1,
				'mode'        => 'manual',
				'items'       => array(
					array(
						'label' => 'گوشی موبایل',
						'url'   => '/shop?q=گوشی',
						'image' => 'store:orange',
						'style' => 'orange',
						'cord'  => 0,
					),
					array(
						'label' => 'مک‌بوک',
						'url'   => '/shop?q=مک‌بوک',
						'image' => 'store:air',
						'style' => 'air',
						'cord'  => 0,
					),
					array(
						'label' => 'ساعت هوشمند',
						'url'   => '/shop?q=ساعت',
						'image' => 'store:graphite',
						'style' => 'graphite',
						'cord'  => 0,
					),
					array(
						'label' => 'ایرپاد و هندزفری',
						'url'   => '/shop?q=ایرپاد',
						'image' => 'store:buds',
						'style' => 'buds',
						'cord'  => 0,
					),
					array(
						'label' => 'اسپیکر',
						'url'   => '/shop?q=اسپیکر',
						'image' => 'store:speaker',
						'style' => 'speaker',
						'cord'  => 0,
					),
					array(
						'label' => 'پاوربانک',
						'url'   => '/shop?q=پاوربانک',
						'image' => 'store:battery',
						'style' => 'battery',
						'cord'  => 0,
					),
					array(
						'label' => 'کابل و شارژر',
						'url'   => '/shop?q=شارژر',
						'image' => 'store:plug',
						'style' => 'plug',
						'cord'  => 1,
					),
					array(
						'label' => 'گوشی کارکرده',
						'url'   => '/shop?q=کارکرده',
						'image' => 'store:blue',
						'style' => 'blue',
						'cord'  => 0,
					),
				),
			),
			'rail1'        => array(
				'enabled'     => 1,
				'title'       => 'پیشنهادهای ویژه جم',
				'icon'        => 'zap',
				'url'         => '/shop?available=1',
				'count'       => 12,
				'source'      => 'featured',
				'category_id' => 0,
				'manual_ids'  => array(),
			),
			'decision'    => array(
				'enabled'    => 1,
				'compare'    => array(
					'title'     => 'مقایسه محصولات',
					'text'      => 'تفاوت‌های چهار مدل را کنار هم ببینید.',
					'link_text' => 'شروع مقایسه',
					'image1'    => 'store:lilac',
					'image2'    => 'store:sage',
					'url'       => '/compare',
				),
				'price'      => array(
					'title'     => 'لیست قیمت موبایل',
					'text'      => 'بر اساس برند و بودجه انتخاب کنید.',
					'link_text' => 'مشاهده قیمت‌ها',
					'image'     => 'store:galaxy',
					'url'       => '/daily-price',
				),
			),
			'brands'              => array(
				'enabled'            => 1,
				'title'              => 'خرید بر اساس برند',
				'url'                => '/categories',
				'mode'               => 'auto',
				'parent_category_id' => 0,
				'items'              => array(),
			),
			'rail2'        => array(
				'enabled'     => 1,
				'title'       => 'لوازم جانبی منتخب',
				'icon'        => 'sparkles',
				'url'         => '/shop',
				'count'       => 12,
				'source'      => 'latest_category',
				'category_id' => 0,
				'manual_ids'  => array(),
			),
			'magazine'     => array(
				'enabled'     => 1,
				'title'       => 'تازه‌های مجله جم',
				'count'       => 3,
				'category_id' => 0,
				'url'         => '/blog',
			),
			'benefits'       => array(
				array(
					'icon'  => 'truck',
					'title' => 'ارسال به سراسر ایران',
					'text'  => 'پست یا تیپاکس',
					'url'   => '/faq',
				),
				array(
					'icon'  => 'shield-check',
					'title' => 'ضمانت اصالت کالا',
					'text'  => 'شرایط گارانتی و بازگشت',
					'url'   => '/terms',
				),
				array(
					'icon'  => 'headset',
					'title' => 'مشاوره تخصصی',
					'text'  => 'راهنمایی قبل از خرید',
					'url'   => '/contact',
				),
				array(
					'icon'  => 'wallet-cards',
					'title' => 'پیگیری سفارش',
					'text'  => 'بررسی وضعیت درخواست',
					'url'   => '/tracing',
				),
			),
		);
	}
}
