<?php
/**
 * Typed settings schema (plan 02/01 §3, §3.2 caps, §6 seven tabs).
 * Single source of truth: no field enters jaamstore_options unless
 * defined here. Defaults are editable reference defaults, never
 * hard-coded front-end data (front reads option/schema default).
 *
 * Schema v2 (fix round 3, architect C7/T51): every field carries
 * its merchant description and every enum choice its Persian
 * label IN CORE — the theme's fieldHint/enumLabels maps were a
 * second presentation truth that phase 4/5 and any REST/app
 * consumer would have had to duplicate. Values shape is
 * unchanged from v1; OptionsDecoder migrates v1 roots forward.
 */

declare(strict_types=1);

namespace JaamStoreCore\Options;

final class OptionsSchema
{
	public const SCHEMA_VERSION = 2;
	public const OPTION_NAME    = 'jaamstore_options';

	/** Slugs that may never be registered as extra filter attributes (§6 tab 5). */
	public const RESERVED_FILTER_SLUGS = [
		'storage', 'ram', 'color', 'brand', 'category', 'price', 'min_price',
		'max_price', 'in_stock', 'inquiry', 'orderby', 'per_page', 'view',
		'page', 's', 'q', 'ids',
	];

	/** @return array<string, array{label: string}> tab key => meta, in panel order */
	public static function tabs(): array
	{
		return [
			'identity' => ['label' => 'هویت برند و تنظیمات عمومی'],
			'contact'  => ['label' => 'اطلاعات تماس، مشاوره و شبکه‌های اجتماعی'],
			'header'   => ['label' => 'هدر، جستجوی زنده و مگامنو'],
			'home'     => ['label' => 'صفحه اصلی‌ساز'],
			'shop'     => ['label' => 'فروشگاه، نگاشت ویژگی‌ها و لیست قیمت'],
			'orders'   => ['label' => 'سبد، سفارش و اعلان سفارش'],
			'tools'    => ['label' => 'ابزارهای سیستم، پشتیبان‌گیری و راه‌اندازی'],
		];
	}

	/**
	 * Field definition shape:
	 * key,type,tab,label,description,default + optional max
	 * (graphemes, or ASCII chars for url/email), min/max_int,
	 * choices (enum value => Persian label), https_only,
	 * format (mobile|landline|postal|slug), sensitive (manage_options
	 * only, §7.1 field-level), max_items + item (repeater sub-schema).
	 *
	 * @return array<string, array<string, mixed>> key => definition
	 */
	public static function fields(): array
	{
		// preset = studio-gallery image (T62); attachment id wins
		// over preset when both are submitted (validator rule).
		$img  = ['id' => 0, 'preset' => '', 'alt' => '', 'decorative' => false, 'focal_x' => 50, 'focal_y' => 50];
		$link = [
			'label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 48, 'default' => ''],
			'url'   => ['type' => 'url', 'label' => 'نشانی', 'max' => 2048, 'default' => ''],
		];
		$f = [];
		$add = static function (array $defs) use (&$f): void {
			foreach ($defs as $key => $def) {
				$f[$key] = ['key' => $key] + $def;
			}
		};

		// Tab 1 — identity (§6, caps §3.2).
		$add([
			'logo_image'          => ['type' => 'image', 'tab' => 'identity', 'label' => 'لوگوی سایت', 'default' => $img, 'allow_svg' => true],
			'favicon_image'       => ['type' => 'image', 'tab' => 'identity', 'label' => 'فاوآیکون', 'default' => $img],
			'brand_name'          => ['type' => 'string', 'tab' => 'identity', 'label' => 'نام برند کنار لوگو', 'max' => 40, 'default' => 'جم استور'],
			'about_text'          => ['type' => 'string', 'tab' => 'identity', 'label' => 'درباره فروشگاه (فوتر)', 'max' => 320, 'default' => ''],
			'footer_copyright'    => ['type' => 'string', 'tab' => 'identity', 'label' => 'کپی‌رایت فوتر', 'max' => 120, 'default' => ''],
			'back_to_top_enabled' => ['type' => 'bool', 'tab' => 'identity', 'label' => 'دکمه بازگشت به بالا', 'default' => true],
			'catalog_note_enabled' => ['type' => 'bool', 'tab' => 'identity', 'label' => 'نمایش یادداشت زیر کاتالوگ', 'default' => true],
			'catalog_note_text'   => ['type' => 'string', 'tab' => 'identity', 'label' => 'متن یادداشت زیر کاتالوگ', 'max' => 160, 'default' => ''],
		]);

		// Tab 2 — contact (§6; empty field = channel hidden, never a dead link).
		$add([
			'consult_mobile' => ['type' => 'phone', 'format' => 'mobile', 'tab' => 'contact', 'label' => 'موبایل مشاوره خرید', 'default' => ''],
			'landline_phone' => ['type' => 'phone', 'format' => 'landline', 'tab' => 'contact', 'label' => 'تلفن ثابت', 'default' => ''],
			'contact_email'  => ['type' => 'email', 'tab' => 'contact', 'label' => 'ایمیل تماس', 'max' => 254, 'default' => ''],
			'store_address'  => ['type' => 'string', 'tab' => 'contact', 'label' => 'نشانی فروشگاه', 'max' => 200, 'default' => ''],
			'postal_code'    => ['type' => 'string', 'format' => 'postal', 'tab' => 'contact', 'label' => 'کد پستی', 'max' => 10, 'default' => ''],
			'map_url'        => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'لینک مسیریابی نقشه', 'max' => 2048, 'default' => ''],
			'working_hours'  => ['type' => 'string', 'tab' => 'contact', 'label' => 'ساعت کاری فروشگاه', 'max' => 120, 'default' => ''],
			'social_instagram' => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'اینستاگرام', 'domains' => ['instagram.com'], 'max' => 2048, 'default' => ''],
			'social_telegram'  => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'تلگرام', 'domains' => ['t.me', 'telegram.me', 'telegram.org'], 'max' => 2048, 'default' => ''],
			'social_whatsapp'  => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'واتساپ', 'domains' => ['wa.me', 'whatsapp.com'], 'max' => 2048, 'default' => ''],
			'social_eitaa'     => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'ایتا', 'domains' => ['eitaa.com'], 'max' => 2048, 'default' => ''],
			'social_rubika'    => ['type' => 'url', 'https_only' => true, 'tab' => 'contact', 'label' => 'روبیکا', 'domains' => ['rubika.ir'], 'max' => 2048, 'default' => ''],
		]);

		// Tab 3 — header, live search, classic mega-menu builder (§6).
		$add([
			'search_placeholder' => ['type' => 'string', 'tab' => 'header', 'label' => 'متن راهنمای جستجو', 'max' => 48, 'default' => 'جستجوی محصول…'],
			'search_capsules'    => ['type' => 'repeater', 'tab' => 'header', 'label' => 'کپسول‌های جستجوی پیشنهادی', 'max_items' => 8,
				'item' => ['label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 32, 'default' => '']],
				'default' => [['label' => 'آیفون ۱۷'], ['label' => 'سامسونگ A56'], ['label' => 'ردمی نوت'], ['label' => 'مک‌بوک ایر'], ['label' => 'ایرپاد']]],
			'desktop_nav' => ['type' => 'repeater', 'tab' => 'header', 'label' => 'نوار دسکتاپ', 'max_items' => 8,
				'item' => ['label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 32, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'نشانی', 'max' => 2048, 'default' => '']],
				'default' => []],
			'mobile_shortcuts' => ['type' => 'repeater', 'tab' => 'header', 'label' => 'میانبرهای موبایل', 'max_items' => 4,
				'item' => ['label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 24, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'نشانی', 'max' => 2048, 'default' => ''],
					'icon' => ['type' => 'string', 'label' => 'آیکون', 'max' => 64, 'default' => '',
						'description' => 'آیکون کنار میانبر در دراور موبایل؛ از فهرست انتخاب کنید، خالی یعنی بدون آیکون و فقط برچسب دیده می‌شود.']],
				'default' => []],
			'megamenu_empty_badge_enabled' => ['type' => 'bool', 'tab' => 'header', 'label' => 'برچسب «بدون محصول» در مگامنو', 'default' => true],
			'megamenu_groups' => ['type' => 'repeater', 'tab' => 'header', 'label' => 'گروه‌های مگامنو', 'max_items' => 8,
				'item' => [
					'title' => ['type' => 'string', 'label' => 'عنوان گروه', 'max' => 28, 'default' => ''],
					'icon' => ['type' => 'string', 'label' => 'آیکون', 'max' => 64, 'default' => '',
						'description' => 'آیکون کنار عنوان این گروه در مگامنو؛ از فهرست انتخاب کنید، خالی یعنی بدون آیکون.'],
					'view_all_url' => ['type' => 'url', 'label' => 'لینک مشاهده همه', 'max' => 2048, 'default' => ''],
					'mode' => ['type' => 'enum', 'label' => 'تولید ستون', 'choices' => ['auto' => 'خودکار (از زیردسته‌های دسته مادر)', 'manual' => 'دستی (ستون‌ها را خودم می‌چینم)'], 'default' => 'auto',
						'description' => 'خودکار: ستون‌ها از زیردسته‌های «دسته مادر» ساخته می‌شوند و با تغییر دسته‌ها خودشان تازه می‌شوند. دستی: ستون‌ها و لینک‌های زیر را خودتان می‌چینید و دسته مادر نقشی ندارد.'],
					'category_id' => ['type' => 'int', 'label' => 'دسته مادر', 'min' => 0, 'default' => 0],
					'magazine_category_id' => ['type' => 'int', 'label' => 'دسته مجله این گروه', 'min' => 0, 'default' => 0,
						'description' => 'اگر انتخاب شود، تازه‌ترین مقاله‌های منتشرشده این دسته مجله به‌صورت یک ستون در این گروه می‌آید؛ صفر یعنی بدون ستون مجله.'],
					'columns' => ['type' => 'repeater', 'label' => 'ستون‌ها', 'max_items' => 6, 'default' => [],
						'item' => ['title' => ['type' => 'string', 'label' => 'عنوان ستون', 'max' => 32, 'default' => ''],
							'links' => ['type' => 'repeater', 'label' => 'لینک‌ها', 'max_items' => 12, 'default' => [], 'item' => $link]]],
					'promo_label' => ['type' => 'string', 'label' => 'برچسب پرومو', 'max' => 24, 'default' => ''],
					'promo_title' => ['type' => 'string', 'label' => 'عنوان پرومو', 'max' => 64, 'default' => ''],
					'promo_subtitle' => ['type' => 'string', 'label' => 'زیرعنوان پرومو', 'max' => 96, 'default' => ''],
					'promo_image' => ['type' => 'image', 'label' => 'تصویر پرومو', 'default' => $img],
					'promo_style' => ['type' => 'enum', 'label' => 'استایل پرومو', 'choices' => ['promo-phones' => 'گوشی‌ها', 'promo-gear' => 'لوازم جانبی', 'promo-mac' => 'مک و لپ‌تاپ', 'promo-used' => 'کارکرده', 'promo-journal' => 'مجله'], 'default' => 'promo-phones',
						'description' => 'ظاهر کارت ویژه کنار ستون‌های این گروه؛ گزینه‌ای را برگزینید که به موضوع گروه نزدیک‌تر است (گوشی‌ها، لوازم جانبی، مک و لپ‌تاپ، کارکرده یا مجله).'],
					'promo_url' => ['type' => 'url', 'label' => 'لینک پرومو', 'max' => 2048, 'default' => ''],
				],
				// Five reference-shaped groups (§3/§6); titles are editable
				// defaults pending reference-fixture confirmation.
				'default' => array_map(
					static fn(string $t): array => ['title' => $t],
					['گوشی موبایل', 'لپ‌تاپ و مک‌بوک', 'ساعت هوشمند', 'لوازم جانبی', 'مجله']
				)],
		]);

		// Tab 4 — home builder, 8 sections (§6).
		$sections = ['hero', 'side_banners', 'category_orbs', 'rail_1', 'dual_banners', 'brands', 'rail_2', 'magazine_benefits'];
		$add([
			'home_sections' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'ترتیب و فعال‌بودن بخش‌های صفحه اصلی', 'max_items' => 8,
				'item' => ['key' => ['type' => 'enum', 'label' => 'بخش', 'choices' => [
					'hero' => 'اسلایدر هیرو', 'side_banners' => 'بنرهای کنار اسلایدر',
					'category_orbs' => 'گوی‌های دسته‌بندی', 'rail_1' => 'ریل اول محصولات',
					'dual_banners' => 'بنرهای دوگانه', 'brands' => 'خرید بر اساس برند',
					'rail_2' => 'ریل دوم محصولات',
					'magazine_benefits' => 'تازه‌های مجله و مزیت‌ها'],
				'default' => 'hero'],
					'enabled' => ['type' => 'bool', 'label' => 'فعال', 'default' => true]],
				'default' => array_map(static fn(string $k): array => ['key' => $k, 'enabled' => true], $sections)],
			'hero_slides' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'اسلایدهای هیرو', 'max_items' => 6,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان', 'max' => 64, 'default' => ''],
					'subtitle' => ['type' => 'string', 'label' => 'زیرعنوان', 'max' => 120, 'default' => ''],
					'button_text' => ['type' => 'string', 'label' => 'متن دکمه', 'max' => 24, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'لینک', 'max' => 2048, 'default' => ''],
					'icon' => ['type' => 'string', 'label' => 'آیکون', 'max' => 64, 'default' => ''],
					'background_color' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه', 'default' => ''],
					'image' => ['type' => 'image', 'label' => 'تصویر', 'default' => $img]],
				'default' => []],
			'hero_side_banners' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'بنرهای کنار اسلایدر', 'max_items' => 2,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان', 'max' => 48, 'default' => ''],
					'subtitle' => ['type' => 'string', 'label' => 'زیرعنوان', 'max' => 96, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'لینک', 'max' => 2048, 'default' => ''],
					'image' => ['type' => 'image', 'label' => 'تصویر', 'default' => $img]],
				'default' => []],
			'category_orbs' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'گوی‌های دسته‌بندی', 'max_items' => 12,
				'item' => ['label' => ['type' => 'string', 'label' => 'عنوان', 'max' => 48, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'لینک', 'max' => 2048, 'default' => ''],
					'category_id' => ['type' => 'int', 'label' => 'دسته', 'min' => 0, 'default' => 0],
					'cable_complement' => ['type' => 'bool', 'label' => 'گزینه کابل مکمل', 'default' => false],
					'image' => ['type' => 'image', 'label' => 'تصویر', 'default' => $img]],
				'default' => []],
			'home_rails' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'ریل‌های محصولات صفحه اصلی', 'max_items' => 12,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان ریل', 'max' => 48, 'default' => ''],
					'mode' => ['type' => 'enum', 'label' => 'منبع', 'choices' => ['manual' => 'دستی (محصول‌ها را خودم انتخاب می‌کنم)', 'featured' => 'محصول‌های ویژه', 'sale' => 'محصول‌های تخفیف‌دار', 'newest_category' => 'جدیدترین‌های یک دسته'], 'default' => 'featured'],
					'category_id' => ['type' => 'int', 'label' => 'دسته', 'min' => 0, 'default' => 0],
					'product_ids' => ['type' => 'repeater', 'label' => 'محصول‌های دستی', 'max_items' => 48, 'default' => [],
						'item' => ['product_id' => ['type' => 'int', 'label' => 'شناسه محصول', 'min' => 0, 'default' => 0]]]],
				'default' => []],
			'dual_banners' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'بنرهای دوگانه تصمیم‌گیری', 'max_items' => 2,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان', 'max' => 48, 'default' => ''],
					'subtitle' => ['type' => 'string', 'label' => 'زیرعنوان', 'max' => 96, 'default' => ''],
					'button_text' => ['type' => 'string', 'label' => 'متن دکمه', 'max' => 24, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'لینک', 'max' => 2048, 'default' => ''],
					'image' => ['type' => 'image', 'label' => 'تصویر', 'default' => $img]],
				'default' => []],
			'brand_items' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'خرید بر اساس برند', 'max_items' => 8,
				'item' => ['brand_key' => ['type' => 'string', 'label' => 'کلید برند (brand_key)', 'max' => 64, 'default' => '',
						'description' => 'کلید کانونی برند از فست برند (مثل apple)؛ کاشی خانه فقط با همین کلید ساخته می‌شود و به فروشگاه با فیلتر همان برند لینک می‌شود. خالی یعنی این ردیف کاشی نمی‌شود.'],
					'name' => ['type' => 'string', 'label' => 'نام برند', 'max' => 40, 'default' => ''],
					'url' => ['type' => 'url', 'label' => 'لینک', 'max' => 2048, 'default' => ''],
					'image' => ['type' => 'image', 'label' => 'تصویر', 'default' => $img]],
				'default' => []],
			'benefits' => ['type' => 'repeater', 'tab' => 'home', 'label' => 'نوار مزیت‌ها', 'max_items' => 4,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان', 'max' => 48, 'default' => ''],
					'subtitle' => ['type' => 'string', 'label' => 'زیرعنوان', 'max' => 96, 'default' => ''],
					'icon' => ['type' => 'string', 'label' => 'آیکون', 'max' => 64, 'default' => '']],
				'default' => []],
			'magazine_title' => ['type' => 'string', 'tab' => 'home', 'label' => 'عنوان تازه‌های مجله', 'max' => 48, 'default' => 'تازه‌های مجله'],
		]);

		// Tab 5 — shop, attribute mapping, spec groups, daily price (§6).
		$add([
			'attr_brand'   => ['type' => 'string', 'format' => 'attr_slug', 'tab' => 'shop', 'label' => 'ویژگی برند', 'max' => 64, 'default' => ''],
			'attr_storage' => ['type' => 'string', 'format' => 'attr_slug', 'tab' => 'shop', 'label' => 'ویژگی حافظه داخلی', 'max' => 64, 'default' => ''],
			'attr_ram'     => ['type' => 'string', 'format' => 'attr_slug', 'tab' => 'shop', 'label' => 'ویژگی رم', 'max' => 64, 'default' => ''],
			'attr_color'   => ['type' => 'string', 'format' => 'attr_slug', 'tab' => 'shop', 'label' => 'ویژگی رنگ', 'max' => 64, 'default' => ''],
			'filter_attributes' => ['type' => 'repeater', 'tab' => 'shop', 'label' => 'ویژگی‌های فیلترپذیر افزوده', 'max_items' => 8,
				'item' => ['slug' => ['type' => 'string', 'format' => 'filter_slug', 'label' => 'نامک ویژگی', 'max' => 32, 'default' => ''],
					'label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 48, 'default' => '']],
				'default' => []],
			'spec_groups' => ['type' => 'repeater', 'tab' => 'shop', 'label' => 'گروه‌های مشخصات فنی', 'max_items' => 12,
				'item' => ['title' => ['type' => 'string', 'label' => 'عنوان گروه', 'max' => 48, 'default' => ''],
					'attributes' => ['type' => 'repeater', 'label' => 'ویژگی‌ها', 'max_items' => 64, 'default' => [],
						'item' => ['slug' => ['type' => 'string', 'format' => 'attr_slug', 'label' => 'نامک ویژگی', 'max' => 64, 'default' => '']]]],
				'default' => array_map(
					static fn(string $t): array => ['title' => $t, 'attributes' => []],
					['صفحه‌نمایش و طراحی', 'سخت‌افزار و حافظه', 'دوربین', 'باتری و شارژ', 'ارتباطات و امکانات']
				)],
			'spec_aliases' => ['type' => 'repeater', 'tab' => 'shop', 'label' => 'هم‌معناهای مشخصات مقایسه', 'max_items' => 64,
				'item' => ['spec_key' => ['type' => 'string', 'label' => 'کلید مشخصه', 'max' => 64, 'default' => ''],
					'label' => ['type' => 'string', 'label' => 'برچسب نمایش', 'max' => 48, 'default' => ''],
					'group' => ['type' => 'string', 'label' => 'گروه', 'max' => 48, 'default' => ''],
					'slugs' => ['type' => 'repeater', 'label' => 'نامک‌های هم‌معنا', 'max_items' => 16, 'default' => [],
						'item' => ['slug' => ['type' => 'string', 'format' => 'attr_slug', 'label' => 'نامک ویژگی', 'max' => 64, 'default' => '']]],
					'labels' => ['type' => 'repeater', 'label' => 'برچسب‌های هم‌معنا', 'max_items' => 16, 'default' => [],
						'item' => ['label' => ['type' => 'string', 'label' => 'برچسب', 'max' => 48, 'default' => '']]]],
				'default' => []],
			'spec_priority' => ['type' => 'repeater', 'tab' => 'shop', 'label' => 'اولویت منبع مشخصات مقایسه', 'max_items' => 128,
				'item' => ['spec_key' => ['type' => 'string', 'label' => 'کلید مشخصه', 'max' => 64, 'default' => ''],
					'source' => ['type' => 'string', 'label' => 'منبع (woo/panel/metabox)', 'max' => 16, 'default' => '']],
				'default' => []],
			'show_inquiry_filter' => ['type' => 'bool', 'tab' => 'shop', 'label' => 'نمایش فیلتر استعلامی', 'default' => true],
			'daily_price_category_id' => ['type' => 'int', 'tab' => 'shop', 'label' => 'دسته پیش‌فرض لیست قیمت روز', 'min' => 0, 'default' => 0],
			'daily_price_per_page'    => ['type' => 'int', 'tab' => 'shop', 'label' => 'ردیف در صفحه لیست قیمت', 'min' => 10, 'max_int' => 200, 'default' => 100],
			'daily_price_banner'      => ['type' => 'string', 'tab' => 'shop', 'label' => 'متن بنر بالای لیست قیمت روز', 'max' => 160, 'default' => ''],
			'daily_price_stale_hours' => ['type' => 'int', 'tab' => 'shop', 'label' => 'آستانه کهنگی قیمت روز (ساعت)', 'min' => 1, 'max_int' => 720, 'default' => 24],
		]);

		// Tab 6 — orders + notification settings only (§6). Sensitive
		// fields are manage_options-only (§7.1 field-level capability).
		// Notification defaults/caps have ONE source:
		// OrderNotificationSettings (fix round 1 architect A5);
		// the schema mirrors it, never a second definition.
		$notify = class_exists('JaamStoreCore\\Notifications\\OrderNotificationSettings')
			? \JaamStoreCore\Notifications\OrderNotificationSettings::defaults()
			: ['subject' => '', 'body' => ''];
		$notify_max_recipients = class_exists('JaamStoreCore\\Notifications\\OrderNotificationSettings')
			? \JaamStoreCore\Notifications\OrderNotificationSettings::MAX_RECIPIENTS : 10;
		$add([
			'order_mode' => ['type' => 'enum', 'tab' => 'orders', 'label' => 'حالت سفارش', 'choices' => ['inquiry' => 'ثبت درخواست استعلامی (تماس و تأیید فروشگاه)', 'online' => 'پرداخت آنلاین با درگاه ووکامرس'], 'default' => 'inquiry', 'sensitive' => true],
			'buy_box_guide' => ['type' => 'string', 'tab' => 'orders', 'label' => 'راهنمای باکس خرید', 'max' => 240, 'default' => ''],
			'shipping_cost_text' => ['type' => 'string', 'tab' => 'orders', 'label' => 'متن هزینه ارسال', 'max' => 240, 'default' => ''],
			'order_success_message' => ['type' => 'string', 'tab' => 'orders', 'label' => 'پیام موفقیت سفارش', 'max' => 320, 'default' => ''],
			'order_note_enabled' => ['type' => 'bool', 'tab' => 'orders', 'label' => 'یادداشت مشتری در فرم سفارش', 'default' => true],
			'notification_recipients' => ['type' => 'repeater', 'tab' => 'orders', 'label' => 'گیرنده‌های ایمیل سفارش جدید', 'max_items' => $notify_max_recipients, 'sensitive' => true,
				'item' => ['email' => ['type' => 'email', 'label' => 'ایمیل', 'max' => 254, 'default' => '']],
				'default' => []],
			'notify_admin_enabled' => ['type' => 'bool', 'tab' => 'orders', 'label' => 'اعلان ایمیلی مدیر', 'default' => true, 'sensitive' => true],
			'notify_customer_enabled' => ['type' => 'bool', 'tab' => 'orders', 'label' => 'اعلان ایمیلی مشتری', 'default' => true, 'sensitive' => true],
			'notification_subject' => ['type' => 'string', 'tab' => 'orders', 'label' => 'موضوع ایمیل اعلان', 'max' => 120, 'default' => $notify['subject'], 'sensitive' => true],
			// Phase 6 doc 03 §7: expiry + anti-abuse caps (tab 6).
			'order_expiry_hours' => ['type' => 'int', 'tab' => 'orders', 'label' => 'مهلت تأیید سفارش (ساعت)', 'min' => 1, 'max' => 720, 'default' => 48, 'sensitive' => true],
			'order_max_active_per_mobile' => ['type' => 'int', 'tab' => 'orders', 'label' => 'حداکثر سفارش در انتظار برای هر موبایل', 'min' => 1, 'max' => 50, 'default' => 3, 'sensitive' => true],
			'order_max_qty_per_product' => ['type' => 'int', 'tab' => 'orders', 'label' => 'حداکثر تعداد یک محصول برای هر موبایل', 'min' => 1, 'max' => 100, 'default' => 20, 'sensitive' => true],
			'notification_template' => ['type' => 'string', 'tab' => 'orders', 'label' => 'متن ایمیل اعلان', 'max' => 2000, 'default' => $notify['body'], 'sensitive' => true, 'format' => 'notification_template'],
		]);

		// Tab 7 — tools: actions only (export/import/revisions/reset),
		// no stored fields by design (§6 tab 7).
		return self::withDescriptions($f);
	}

	/**
	 * Merchant descriptions in core (schema v2): what to type
	 * and what empty means, per field and repeater subfield.
	 * Exact strings the theme hint map carried, now single-
	 * sourced here; a field without an entry falls back by type
	 * so no field ever renders hint-less.
	 *
	 * @param array<string,array<string,mixed>> $fields
	 * @return array<string,array<string,mixed>>
	 */
	private static function withDescriptions(array $fields): array
	{
		$byKey = [
			'logo_image' => 'از رسانه وردپرس انتخاب کنید؛ خالی یعنی نشان پیش‌فرض قالب.',
			'favicon_image' => 'آیکون کوچک کنار عنوان در مرورگر؛ خالی یعنی پیش‌فرض قالب.',
			'brand_name' => 'کنار لوگو در هدر و فوتر نشان داده می‌شود.',
			'about_text' => 'در فوتر سایت نشان داده می‌شود.',
			'footer_copyright' => 'متن کپی‌رایت پایین فوتر؛ خالی یعنی نشان داده نمی‌شود.',
			'back_to_top_enabled' => 'دکمه شناور بازگشت به بالای صفحه.',
			'catalog_note_enabled' => 'یادداشت زیر فهرست محصولات نشان داده شود یا نه.',
			'catalog_note_text' => 'یادداشت زیر فهرست محصولات؛ مثلاً هشدار استعلام قیمت روز.',
			'consult_mobile' => 'شماره‌ای که مشتری برای مشاوره خرید می‌گیرد؛ خالی یعنی در سایت نشان داده نمی‌شود.',
			'landline_phone' => 'خالی یعنی در سایت نشان داده نمی‌شود.',
			'contact_email' => 'خالی یعنی در سایت نشان داده نمی‌شود.',
			'store_address' => 'نشانی فروشگاه برای صفحه تماس و فوتر.',
			'postal_code' => 'کد پستی ۱۰ رقمی فروشگاه.',
			'map_url' => 'لینک مسیریابی نقشه (https)؛ خالی یعنی دکمه نقشه نشان داده نمی‌شود.',
			'working_hours' => 'مثلاً «شنبه تا پنجشنبه ۹ تا ۱۷»؛ خالی یعنی نشان داده نمی‌شود.',
			'social_instagram' => 'لینک کامل پروفایل اینستاگرام (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.',
			'social_telegram' => 'لینک کامل کانال یا حساب تلگرام (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.',
			'social_whatsapp' => 'لینک کامل واتساپ (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.',
			'social_eitaa' => 'لینک کامل کانال ایتا (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.',
			'social_rubika' => 'لینک کامل کانال روبیکا (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.',
			'search_placeholder' => 'متن راهنمای داخل کادر جستجوی هدر.',
			'search_capsules' => 'پیشنهادهای زیر کادر جستجو؛ هر ردیف یک برچسب.',
			'desktop_nav' => 'لینک‌های نوار بالای سایت در دسکتاپ؛ هر ردیف یک لینک. اگر فهرست کلاسیک «نوار منوی هدر» ساخته‌اید همان مقدم است و این ردیف‌ها فقط وقتی فهرست خالی است دیده می‌شوند.',
			'mobile_shortcuts' => 'میانبرهای دراور موبایل؛ هر ردیف یک میانبر. اگر فهرست کلاسیک میانبرهای موبایل ساخته‌اید همان مقدم است و این ردیف‌ها فقط وقتی فهرست خالی است دیده می‌شوند.',
			'megamenu_empty_badge_enabled' => 'روشن باشد، کنار دسته‌ای که هنوز محصول ندارد برچسب «بدون محصول» می‌آید؛ خاموش یعنی این برچسب هیچ‌جا نشان داده نمی‌شود.',
			'megamenu_groups' => 'گروه‌های منوی بزرگ هدر؛ ستون‌ها خودکار از زیردسته‌ها یا دستی چیده می‌شوند.',
			'home_sections' => 'ترتیب و روشن/خاموش بودن بخش‌های صفحه اصلی.',
			'hero_slides' => 'اسلایدهای بزرگ بالای صفحه اصلی؛ هر ردیف یک اسلاید.',
			'hero_side_banners' => 'دو بنر کنار اسلایدر اصلی؛ هر ردیف یک بنر.',
			'category_orbs' => 'گوی‌های دسته‌بندی زیر اسلایدر؛ هر ردیف یک دسته.',
			'home_rails' => 'ردیف‌های محصول صفحه اصلی؛ هر ریل حداکثر ۱۲ محصول نشان می‌دهد و محصول‌های دستی اضافه‌تر ذخیره‌اند تا جای محصول حذف‌شده یا پیش‌نویس را پر کنند.',
			'dual_banners' => 'دو بنر تصمیم‌گیری وسط صفحه اصلی؛ هر ردیف یک بنر.',
			'brand_items' => 'برندهای بخش خرید بر اساس برند؛ نام، لینک و تصویر هر ردیف روی کاشی همان برند نشان داده می‌شود و خالی یعنی مقدار خودکار برند.',
			'benefits' => 'نوار مزیت‌های فروشگاه؛ هر ردیف یک مزیت.',
			'magazine_title' => 'عنوان بخش تازه‌های مجله در صفحه اصلی.',
			'attr_brand' => 'ویژگی برند را از فهرست انتخاب کنید؛ خالی یعنی تشخیص خودکار.',
			'attr_storage' => 'ویژگی حافظه داخلی را از فهرست انتخاب کنید؛ خالی یعنی تشخیص خودکار.',
			'attr_ram' => 'ویژگی رم را از فهرست انتخاب کنید؛ خالی یعنی تشخیص خودکار.',
			'attr_color' => 'ویژگی رنگ را از فهرست انتخاب کنید؛ خالی یعنی تشخیص خودکار.',
			'filter_attributes' => 'ویژگی‌های افزوده‌ای که در فیلتر فروشگاه می‌آیند؛ هر ردیف یک ویژگی.',
			'spec_groups' => 'گروه‌بندی مشخصات فنی در صفحه محصول؛ هر ردیف یک گروه.',
			'spec_aliases' => 'مشخصه‌های هم‌معنا از منابع مختلف در مقایسه یک ردیف می‌شوند؛ هر ردیف یک کلید.',
			'spec_priority' => 'ترتیب ردیف‌ها برای هر کلید، اولویت منبع را تعیین می‌کند (woo/panel/metabox).',
			'show_inquiry_filter' => 'فیلتر محصولات استعلامی در فروشگاه نشان داده شود یا نه.',
			'daily_price_category_id' => 'دسته‌ای که لیست قیمت روز از آن ساخته می‌شود؛ با جستجو انتخاب کنید.',
			'daily_price_per_page' => 'تعداد ردیف در هر صفحه لیست قیمت روز.',
			'daily_price_banner' => 'متن بالای صفحه لیست قیمت روز؛ خالی یعنی بدون بنر.',
			'daily_price_stale_hours' => 'اگر از آخرین تغییر قیمت بیشتر از این ساعت بگذرد، هشدار کهنگی نشان داده می‌شود.',
			'order_expiry_hours' => 'سفارش در انتظار تأیید پس از این ساعت خودکار لغو و موجودی آزاد می‌شود.',
			'order_max_active_per_mobile' => 'سقف سفارش در انتظار برای هر شماره موبایل.',
			'order_max_qty_per_product' => 'سقف تعداد یک محصول در سفارش‌های در انتظار هر موبایل.',
			'order_note_enabled' => 'فیلد یادداشت در فرم ثبت درخواست نشان داده و ذخیره شود یا نه.',
			'order_mode' => 'حالت استعلامی: مشتری درخواست می‌فرستد و فروشگاه تماس می‌گیرد. حالت آنلاین: پرداخت با درگاه.',
			'buy_box_guide' => 'متن راهنمای باکس خرید محصول؛ خالی یعنی نشان داده نمی‌شود.',
			'shipping_cost_text' => 'توضیح هزینه ارسال؛ خالی یعنی نشان داده نمی‌شود.',
			'order_success_message' => 'پیامی که مشتری پس از ثبت سفارش می‌بیند.',
			'notification_recipients' => 'ایمیل‌هایی که سفارش جدید به آن‌ها خبر داده می‌شود؛ هر ردیف یک ایمیل.',
			'notify_admin_enabled' => 'ارسال ایمیل سفارش جدید به گیرنده‌های بالا.',
			'notify_customer_enabled' => 'ارسال ایمیل تأیید سفارش به مشتری.',
			'notification_subject' => 'موضوع ایمیل اعلان؛ خالی یعنی موضوع پیش‌فرض. جای‌نگهدار مجاز: {name} و {amount} و {tracking_last4}.',
			'notification_template' => 'متن ایمیل اعلان؛ خالی یعنی متن پیش‌فرض. فقط جای‌نگهدارهای {name} (نام)، {amount} (مبلغ) و {tracking_last4} (چهار رقم آخر کد پیگیری) مجاز است؛ کد کامل هرگز در ایمیل نمی‌نشیند.',
			// Repeater subfields.
			'icon' => 'آیکون را از فهرست انتخاب کنید؛ خالی یعنی بدون آیکون.',
			'category_id' => 'با جستجوی نام دسته انتخاب کنید؛ صفر یعنی انتخاب نشده.',
			'product_id' => 'با جستجوی نام یا SKU محصول انتخاب کنید؛ صفر یعنی انتخاب نشده.',
			'slug' => 'ویژگی را از فهرست انتخاب کنید؛ پس از ثبت قابل تغییر نیست.',
			'url' => 'نشانی کامل با https؛ خالی یعنی این مورد لینک ندارد.',
			'view_all_url' => 'لینک «مشاهده همه» این گروه؛ خالی یعنی نشان داده نمی‌شود.',
			'promo_url' => 'لینک کارت پرومو؛ خالی یعنی کارت کلیک‌پذیر نیست.',
			'background_color' => 'رنگ پس‌زمینه اسلاید؛ خالی یعنی رنگ پیش‌فرض.',
			'email' => 'یک نشانی ایمیل کامل.',
			'label' => 'برچسبی که مشتری می‌بیند.',
			'title' => 'عنوانی که مشتری می‌بیند.',
			'subtitle' => 'توضیح کوتاه زیر عنوان؛ خالی یعنی نشان داده نمی‌شود.',
			'button_text' => 'متن دکمه؛ خالی یعنی دکمه نشان داده نمی‌شود.',
			'image' => 'از رسانه وردپرس انتخاب کنید؛ متن جایگزین برای دسترس‌پذیری لازم است مگر تصویر تزئینی باشد.',
			'name' => 'نام برند همان‌طور که مشتری می‌بیند.',
			'key' => 'کدام بخش صفحه اصلی در این ردیف قرار می‌گیرد.',
			'enabled' => 'این بخش در سایت نشان داده شود یا نه.',
			'mode' => 'منبع این ردیف چطور ساخته شود.',
			'promo_label' => 'برچسب کوچک روی کارت پرومو؛ خالی یعنی نشان داده نمی‌شود.',
			'promo_title' => 'عنوان کارت پرومو.',
			'promo_subtitle' => 'توضیح کوتاه کارت پرومو؛ خالی یعنی نشان داده نمی‌شود.',
			'promo_image' => 'تصویر کارت پرومو.',
			'promo_style' => 'ظاهر کارت پرومو.',
			'columns' => 'ستون‌های این گروه؛ هر ردیف یک ستون.',
			'links' => 'لینک‌های این ستون؛ هر ردیف یک لینک.',
			'attributes' => 'ویژگی‌های این گروه مشخصات؛ هر ردیف یک ویژگی.',
			'product_ids' => 'محصول‌های دستی این ردیف؛ ریل حداکثر ۱۲ محصول نشان می‌دهد و بقیه ذخیره‌اند تا جای محصول نامعتبر را پر کنند.',
			'cable_complement' => 'گزینه کابل مکمل برای این دسته نشان داده شود یا نه.',
		];
		$apply = static function (array $defs) use (&$apply, $byKey): array {
			foreach ($defs as $key => $def) {
				if (!is_array($def)) {
					continue;
				}
				if (empty($def['description'])) {
					$def['description'] = $byKey[$key] ?? match ((string) ($def['type'] ?? '')) {
						'repeater' => 'هر مورد یک ردیف است؛ فهرست خالی یعنی این بخش در سایت نشان داده نمی‌شود.',
						'image' => 'از رسانه وردپرس انتخاب کنید؛ متن جایگزین برای دسترس‌پذیری لازم است مگر تصویر تزئینی باشد.',
						'bool' => 'روشن یا خاموش بودن این گزینه.',
						'url' => 'نشانی کامل با https؛ خالی یعنی نشان داده نمی‌شود.',
						default => 'خالی یعنی مقدار پیش‌فرض یا پنهان بودن این مورد.',
					};
				}
				if (isset($def['item']) && is_array($def['item'])) {
					$def['item'] = $apply($def['item']);
				}
				$defs[$key] = $def;
			}
			return $defs;
		};
		return $apply($fields);
	}

	/** @return array<string, mixed> every field at its schema default (repeaters expanded) */
	public static function defaults(): array
	{
		$out = [];
		foreach (self::fields() as $key => $def) {
			$out[$key] = self::expand_default($def);
		}
		return $out;
	}

	/** @param array<string,mixed> $def */
	public static function expand_default(array $def): mixed
	{
		$default = $def['default'] ?? null;
		if ('repeater' === ($def['type'] ?? '') && is_array($default)) {
			return array_map(
				static fn($item): array => self::expand_item($def['item'] ?? [], is_array($item) ? $item : []),
				$default
			);
		}
		return $default;
	}

	/**
	 * @param array<string,array<string,mixed>> $item_schema
	 * @param array<string,mixed> $item
	 * @return array<string,mixed>
	 */
	public static function expand_item(array $item_schema, array $item): array
	{
		$out = [];
		foreach ($item_schema as $key => $def) {
			$out[$key] = array_key_exists($key, $item) ? $item[$key] : self::expand_default($def);
			if ('repeater' === ($def['type'] ?? '') && is_array($out[$key])) {
				$out[$key] = array_map(
					static fn($sub): array => self::expand_item($def['item'] ?? [], is_array($sub) ? $sub : []),
					$out[$key]
				);
			}
		}
		return $out;
	}

	/** @return string[] field keys of one tab, schema order */
	public static function tab_fields(string $tab): array
	{
		$keys = [];
		foreach (self::fields() as $key => $def) {
			if ($tab === $def['tab']) {
				$keys[] = $key;
			}
		}
		return $keys;
	}
}
