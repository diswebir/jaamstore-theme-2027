<?php
/**
 * jaamstore — رندر پنل تنظیمات کلاسیک ۷ تبی «جم استور» در پیشخوان
 *
 * ناوبری تب‌بندی عمودی کلاسیک، ذخیره آنی AJAX، تکرارگرهای مرتب‌شونده،
 * اتصال بومی wp.media + گالری آماده استودیویی، جستجوگر AJAX محصول/دسته
 * و پشتیبان‌گیری JSON.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OptionsPage {

	/**
	 * تب فعال (بر اساس URL Hash در JS تعیین می‌شود؛ اینجا پیش‌فرض server-side).
	 */
	private static string $active_tab = 'general';

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'hash_init' ) );
	}

	/**
	 * منوی سطح اول «جم استور» با آیکون الماس برند.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'جم استور', 'jaamstore' ),
			__( 'جم استور', 'jaamstore' ),
			'manage_options',
			'jaamstore',
			array( __CLASS__, 'render' ),
			self::brand_icon_url(),
			3.5
		);

		foreach ( OptionsSchema::TABS as $slug => $label ) {
			add_submenu_page(
				'jaamstore',
				$label,
				$label,
				'manage_options',
				'jaamstore&tab=' . $slug,
				array( __CLASS__, 'render' )
			);
		}

		// حذف زیرمنوی اضافه‌شده به صفحه اول (خودِ صفحه منو اصلی است).
		remove_submenu_page( 'jaamstore', 'jaamstore' );
	}

	/**
	 * آیکون منو (SVG دیتای URI از لوگوی آپلودشده یا الماس پیش‌فرض).
	 */
	private static function brand_icon_url(): string {
		$logo = OptionsSchema::get( 'general.logo', '' );

		if ( $logo ) {
			return $logo;
		}

		$svg = Icons::get( 'Brand', 20 );

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore -- SVG داخلی
	}

	/**
	 * قرار دادن تب فعال در Hash (برای بازیابی موقعیت کاربر).
	 */
	public static function hash_init(): void {
		if ( ! isset( $_GET['page'] ) || 'jaamstore' !== $_GET['page'] ) { // phpcs:ignore -- nonce غیرضروری فقط خواندن
			return;
		}
		$tab = isset( $_GET['tab'] ) && isset( OptionsSchema::TABS[ wp_unslash( $_GET['tab'] ) ] )
			? sanitize_key( wp_unslash( $_GET['tab'] ) )
			: 'general';
		self::$active_tab = $tab;
	}
	/**
	 * رندر کامل داشبورد کلاسیک.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'jaamstore' ) );
		}

		$options = OptionsSchema::all();
		$tabs    = OptionsSchema::TABS;
		$active  = self::$active_tab;
		?>
		<div class="wrap jaam-dashboard" dir="rtl">
			<header class="jaam-head">
				<div class="jaam-brand">
					<?php echo Icons::get( 'Brand', 40 ); // phpcs:ignore -- SVG امن ?>
					<div>
						<h1><?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
						<p><?php esc_html_e( 'تنظیمات کلاسیک قالب — بدون گوتنبرگ، کاملاً راست‌چین', 'jaamstore' ); ?></p>
					</div>
				</div>
				<div class="jaam-head-actions">
					<button type="button" class="button" data-jaam-export>
						<?php esc_html_e( 'برون‌بری JSON', 'jaamstore' ); ?>
					</button>
					<label class="button">
						<?php esc_html_e( 'درون‌ریزی JSON', 'jaamstore' ); ?>
						<input type="file" accept="application/json" data-jaam-import hidden>
					</label>
				</div>
			</header>

			<div class="jaam-layout">
				<nav class="jaam-tabs" role="tablist" aria-label="<?php esc_attr_e( 'تب‌های داشبورد', 'jaamstore' ); ?>">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<button type="button"
							class="jaam-tab<?php echo $slug === $active ? ' is-active' : ''; ?>"
							role="tab"
							aria-selected="<?php echo $slug === $active ? 'true' : 'false'; ?>"
							data-tab="<?php echo esc_attr( $slug ); ?>"
							id="jaam-tab-btn-<?php echo esc_attr( $slug ); ?>">
							<?php echo self::tab_icon( $slug ); // phpcs:ignore -- SVG امن ?>
							<span><?php echo esc_html( $label ); ?></span>
						</button>
					<?php endforeach; ?>
				</nav>

				<div class="jaam-panels">
					<form id="jaam-options-form" autocomplete="off">
						<?php wp_nonce_field( 'jaamstore_admin', 'jaam_nonce' ); ?>
						<?php foreach ( $tabs as $slug => $label ) : ?>
							<section class="jaam-panel<?php echo $slug === $active ? ' is-active' : ''; ?>"
								data-panel="<?php echo esc_attr( $slug ); ?>"
								id="jaam-panel-<?php echo esc_attr( $slug ); ?>"
								role="tabpanel"
								aria-labelledby="jaam-tab-btn-<?php echo esc_attr( $slug ); ?>">
								<div class="jaam-panel-head">
									<h2><?php echo esc_html( $label ); ?></h2>
									<div class="jaam-panel-actions">
										<button type="button" class="button jaam-reset" data-jaam-reset="<?php echo esc_attr( $slug ); ?>">
											<?php esc_html_e( 'بازنشانی این بخش', 'jaamstore' ); ?>
										</button>
										<button type="button" class="button primary jaam-save" data-jaam-save="<?php echo esc_attr( $slug ); ?>">
											<?php esc_html_e( 'ذخیره این بخش', 'jaamstore' ); ?>
										</button>
									</div>
								</div>
								<div class="jaam-fields" data-tab="<?php echo esc_attr( $slug ); ?>">
									<?php self::render_tab( $slug, $options[ $slug ] ?? array() ); ?>
								</div>
							</section>
						<?php endforeach; ?>
					</form>
				</div>
			</div>

			<div class="jaam-toast" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
	}

	/**
	 * آیکون تب.
	 */
	private static function tab_icon( string $slug ): string {
		$map = array(
			'general' => 'BadgeCheck',
			'contact' => 'Headset',
			'header'  => 'LayoutGrid',
			'home'    => 'Home',
			'shop'    => 'ShoppingBag',
			'orders'  => 'Truck',
			'tools'   => 'KeyRound',
		);

		return Icons::get( $map[ $slug ] ?? 'Info', 18 );
	}

	/* ==========================================================================
	   رندر تب‌ها
	   ========================================================================== */

	/**
	 * رندر فیلدهای هر تب.
	 *
	 * @param string $tab    شناسه تب.
	 * @param array  $values مقادیر جاری.
	 */
	private static function render_tab( string $tab, array $values ): void {
		switch ( $tab ) {
			case 'general':
				self::tab_general( $values );
				break;
			case 'contact':
				self::tab_contact( $values );
				break;
			case 'header':
				self::tab_header( $values );
				break;
			case 'home':
				self::tab_home( $values );
				break;
			case 'shop':
				self::tab_shop( $values );
				break;
			case 'orders':
				self::tab_orders( $values );
				break;
			case 'tools':
				self::tab_tools();
				break;
		}
	}

	/**
	 * تب ۱: هویت برند و تنظیمات عمومی.
	 */
	private static function tab_general( array $v ): void {
		self::text( 'brand_name', __( 'نام برند کنار لوگو', 'jaamstore' ), $v['brand_name'] ?? '' );
		self::image( 'logo', __( 'لوگوی سایت', 'jaamstore' ), $v['logo'] ?? '', __( 'در صورت خالی بودن، الماس زرد جم استور نمایش داده می‌شود.', 'jaamstore' ), false );
		self::number( 'logo_height', __( 'ارتفاع لوگو (پیکسل)', 'jaamstore' ), $v['logo_height'] ?? 46 );
		self::image( 'favicon', __( 'فاوآیکون (Favicon)', 'jaamstore' ), $v['favicon'] ?? '', __( 'در صورت خالی بودن، آیکون پیش‌فرض قالب استفاده می‌شود.', 'jaamstore' ), false );
		self::textarea( 'footer_about', __( 'متن «درباره فروشگاه» در ستون اول فوتر', 'jaamstore' ), $v['footer_about'] ?? '', true );
		self::text( 'footer_copyright', __( 'متن کپی‌رایت پایین فوتر', 'jaamstore' ), $v['footer_copyright'] ?? '' );
		self::checkbox( 'back_to_top', __( 'نمایش دکمه «بازگشت به بالا»', 'jaamstore' ), ! empty( $v['back_to_top'] ) );
		self::checkbox( 'catalog_note_on', __( 'نمایش یادداشت زیر کاتالوگ (`.catalog-note`)', 'jaamstore' ), ! empty( $v['catalog_note_on'] ) );
		self::textarea( 'catalog_note', __( 'متن یادداشت زیر لیست محصولات', 'jaamstore' ), $v['catalog_note'] ?? '' );
	}

	/**
	 * تب ۲: اطلاعات تماس، مشاوره و شبکه‌های اجتماعی.
	 */
	private static function tab_contact( array $v ): void {
		self::text( 'support_mobile', __( 'شماره موبایل مشاوره خرید', 'jaamstore' ), $v['support_mobile'] ?? '', __( 'نمایش در نوار منو، باکس خرید، سبد خرید، دراور موبایل و فوتر.', 'jaamstore' ), 'ltr' );
		self::text( 'support_label', __( 'نمایش موبایل (با فاصله‌گذاری زیبا)', 'jaamstore' ), $v['support_label'] ?? '', __( 'در صورت خالی بودن خودکار از شماره بالا ساخته می‌شود.', 'jaamstore' ), 'ltr' );
		self::text( 'office_phone', __( 'تلفن ثابت دفتر فروش', 'jaamstore' ), $v['office_phone'] ?? '', '', 'ltr' );
		self::text( 'office_phone_label', __( 'نمایش تلفن ثابت', 'jaamstore' ), $v['office_phone_label'] ?? '', '', 'ltr' );
		self::text( 'email', __( 'ایمیل فروشگاه', 'jaamstore' ), $v['email'] ?? '', '', 'ltr' );
		self::textarea( 'address', __( 'نشانی فیزیکی فروشگاه', 'jaamstore' ), $v['address'] ?? '' );
		self::text( 'postal_code', __( 'کد پستی', 'jaamstore' ), $v['postal_code'] ?? '', '', 'ltr' );
		self::text( 'maps_url', __( 'لینک مسیریابی Google Maps', 'jaamstore' ), $v['maps_url'] ?? '', '', 'ltr' );

		self::heading( __( 'شبکه‌های اجتماعی (نمایش در فوتر چهارم و صفحه تماس)', 'jaamstore' ) );
		$social = $v['social'] ?? array();
		foreach ( array(
			'instagram' => 'اینستاگرام',
			'telegram'  => 'تلگرام',
			'whatsapp'  => 'واتساپ',
			'eitaa'     => 'ایتا',
			'rubika'    => 'روبیکا',
		) as $key => $label ) {
			self::text( 'social.' . $key, $label, $social[ $key ] ?? '', '', 'ltr' );
		}
	}

	/**
	 * تب ۳: هدر، جستجوی زنده و مگامنو ساز.
	 */
	private static function tab_header( array $v ): void {
		self::heading( __( 'جستجوی زنده هدر', 'jaamstore' ) );
		self::text( 'search_placeholder', __( 'متن Placeholder باکس جستجو', 'jaamstore' ), $v['search_placeholder'] ?? '' );

		self::repeater(
			'suggested_searches',
			__( 'جستجوهای پیشنهادی (کپسول‌ها هنگام کلیک روی باکس خالی)', 'jaamstore' ),
			$v['suggested_searches'] ?? array(),
			array(
				'title' => __( 'عنوان کپسول', 'jaamstore' ),
				'query' => __( 'عبارت/لینک جستجو', 'jaamstore' ),
			),
			__( '+ افزودن جستجوی پیشنهادی', 'jaamstore' )
		);

		self::repeater(
			'nav_items',
			__( 'نوار منوی دسکتاپ و میانبرهای موبایل', 'jaamstore' ),
			$v['nav_items'] ?? array(),
			array(
				'title' => __( 'عنوان آیتم', 'jaamstore' ),
				'url'   => __( 'لینک', 'jaamstore' ),
				'on'    => __( 'نمایش', 'jaamstore' ),
			),
			'+ افزودن آیتم منو',
			array( 'on' => 'checkbox' )
		);

		self::heading( __( 'مگامنو ساز کلاسیک (Classic MegaMenu Builder)', 'jaamstore' ) );
		self::checkbox(
			'megamenu_badge',
			__( 'نمایش برچسب «بدون محصول» زیر دسته‌های خالی در مگامنو و دراور', 'jaamstore' ),
			! empty( $v['megamenu_badge'] )
		);
		self::megamenu( $v['megamenu'] ?? array() );
	}

	/**
	 * تب ۴: صفحه اصلی ساز کلاسیک.
	 */
	private static function tab_home( array $v ): void {
		self::heading( __( 'ترتیب و فعال/غیرفعال بخش‌های صفحه اصلی', 'jaamstore' ) );
		self::sections_order( $v['sections'] ?? array() );

		self::heading( __( '۱) اسلایدر اصلی هیرو', 'jaamstore' ) );
		self::repeater(
			'hero',
			__( 'اسلایدها', 'jaamstore' ),
			$v['hero'] ?? array(),
			array(
				'title'  => __( 'عنوان', 'jaamstore' ),
				'line'   => __( 'زیرعنوان', 'jaamstore' ),
				'button' => __( 'متن دکمه', 'jaamstore' ),
				'url'    => __( 'لینک', 'jaamstore' ),
				'icon'   => __( 'آیکون بالای تیتر', 'jaamstore' ),
				'image'  => __( 'تصویر پس‌زمینه', 'jaamstore' ),
				'alt'    => __( 'متن جایگزین تصویر', 'jaamstore' ),
				'color'  => __( 'رنگ پس‌زمینه', 'jaamstore' ),
			),
			'+ افزودن اسلاید',
			array(
				'icon'  => 'icon',
				'image' => 'image',
				'color' => 'color',
			)
		);

		self::heading( __( '۲) بنرهای تبلیغاتی کنار اسلایدر', 'jaamstore' ) );
		$banners = $v['banners'] ?? array();
		foreach ( array( 'a' => __( 'بنر بالا', 'jaamstore' ), 'b' => __( 'بنر پایین', 'jaamstore' ) ) as $slot => $label ) {
			$b = $banners[ $slot ] ?? array();
			echo '<div class="jaam-card"><h3>' . esc_html( $label ) . '</h3>';
			self::image( 'banners.' . $slot . '.image', __( 'تصویر', 'jaamstore' ), $b['image'] ?? '' );
			self::text( 'banners.' . $slot . '.title', __( 'عنوان دسکتاپ', 'jaamstore' ), $b['title'] ?? '' );
			self::text( 'banners.' . $slot . '.title_mobile', __( 'برچسب کوتاه موبایل', 'jaamstore' ), $b['title_mobile'] ?? '' );
			self::text( 'banners.' . $slot . '.url', __( 'لینک مقصد', 'jaamstore' ), $b['url'] ?? '' );
			self::color( 'banners.' . $slot . '.color', __( 'رنگ پس‌زمینه', 'jaamstore' ), $b['color'] ?? '' );
			echo '</div>';
		}

		self::heading( __( '۳) ردیف گوی‌های دسته‌بندی سریع (CategoryRow)', 'jaamstore' ) );
		$row = $v['category_row'] ?? array();
		self::select(
			'category_row.mode',
			__( 'حالت نمایش', 'jaamstore' ),
			$row['mode'] ?? 'auto',
			array(
				'auto'   => __( 'خودکار (دسته‌هایی که تیک «نمایش در گوی‌های صفحه اصلی» دارند)', 'jaamstore' ),
				'manual' => __( 'چیدمان دستی گوی‌ها', 'jaamstore' ),
			)
		);
		self::repeater(
			'category_row.items',
			__( 'گوی‌ها (در حالت دستی)', 'jaamstore' ),
			$row['items'] ?? array(),
			array(
				'title' => __( 'عنوان', 'jaamstore' ),
				'url'   => __( 'لینک/دسته', 'jaamstore' ),
				'image' => __( 'تصویر گوی', 'jaamstore' ),
				'style' => __( 'استایل رنگ گوی', 'jaamstore' ),
				'cord'  => __( 'کابل مکمل', 'jaamstore' ),
			),
			'+ افزودن گوی',
			array(
				'image' => 'image',
				'style' => 'orb',
				'cord'  => 'checkbox',
			)
		);

		self::rail_fields( 'rail_1', __( '۴) ریل اول محصولات', 'jaamstore' ), $v['rail_1'] ?? array() );

		self::heading( __( '۵) بنرهای دوگانه تصمیم‌گیری', 'jaamstore' ) );
		$decision = $v['decision'] ?? array();
		$cmp      = $decision['compare'] ?? array();
		echo '<div class="jaam-card"><h3>' . esc_html__( 'کارت مقایسه محصولات', 'jaamstore' ) . '</h3>';
		self::text( 'decision.compare.title', __( 'عنوان', 'jaamstore' ), $cmp['title'] ?? '' );
		self::text( 'decision.compare.line', __( 'زیرعنوان', 'jaamstore' ), $cmp['line'] ?? '' );
		self::text( 'decision.compare.button', __( 'متن لینک', 'jaamstore' ), $cmp['button'] ?? '' );
		self::text( 'decision.compare.url', __( 'آدرس مقصد', 'jaamstore' ), $cmp['url'] ?? '' );
		self::image( 'decision.compare.image_a', __( 'تصویر اول', 'jaamstore' ), $cmp['image_a'] ?? '' );
		self::image( 'decision.compare.image_b', __( 'تصویر دوم', 'jaamstore' ), $cmp['image_b'] ?? '' );
		echo '</div>';

		$price = $decision['price'] ?? array();
		echo '<div class="jaam-card"><h3>' . esc_html__( 'کارت لیست قیمت موبایل', 'jaamstore' ) . '</h3>';
		self::text( 'decision.price.title', __( 'عنوان', 'jaamstore' ), $price['title'] ?? '' );
		self::text( 'decision.price.line', __( 'زیرعنوان', 'jaamstore' ), $price['line'] ?? '' );
		self::text( 'decision.price.button', __( 'متن لینک', 'jaamstore' ), $price['button'] ?? '' );
		self::text( 'decision.price.url', __( 'آدرس مقصد', 'jaamstore' ), $price['url'] ?? '' );
		self::image( 'decision.price.image', __( 'تصویر', 'jaamstore' ), $price['image'] ?? '' );
		echo '</div>';

		self::heading( __( '۶) بخش «خرید بر اساس برند»', 'jaamstore' ) );
		$brands = $v['brands'] ?? array();
		self::select(
			'brands.mode',
			__( 'حالت', 'jaamstore' ),
			$brands['mode'] ?? 'auto',
			array(
				'auto'   => __( 'خودکار (زیردسته‌های دسته مادر)', 'jaamstore' ),
				'manual' => __( 'انتخاب دستی دسته‌ها/برندها', 'jaamstore' ),
			)
		);
		self::term_search( 'brands.parent', __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), $brands['parent'] ?? '' );
		self::text( 'brands.title', __( 'عنوان بخش', 'jaamstore' ), $brands['title'] ?? '' );
		self::text( 'brands.url', __( 'لینک «مشاهده همه»', 'jaamstore' ), $brands['url'] ?? '' );
		self::repeater(
			'brands.items',
			__( 'دسته‌ها/برندهای دستی', 'jaamstore' ),
			$brands['items'] ?? array(),
			array(
				'title' => __( 'عنوان', 'jaamstore' ),
				'url'   => __( 'لینک', 'jaamstore' ),
			),
			'+ افزودن برند'
		);

		self::rail_fields( 'rail_2', __( '۷) ریل دوم محصولات', 'jaamstore' ), $v['rail_2'] ?? array() );

		self::heading( __( '۸) تازه‌های مجله جم', 'jaamstore' ) );
		$mag = $v['magazine'] ?? array();
		self::text( 'magazine.title', __( 'عنوان', 'jaamstore' ), $mag['title'] ?? '' );
		self::icon_select( 'magazine.icon', __( 'آیکون', 'jaamstore' ), $mag['icon'] ?? 'BookOpen' );
		self::text( 'magazine.url', __( 'لینک «مشاهده همه»', 'jaamstore' ), $mag['url'] ?? '' );
		self::text( 'magazine.label', __( 'متن لینک', 'jaamstore' ), $mag['label'] ?? '' );
		self::number( 'magazine.count', __( 'تعداد مقالات نمایشی', 'jaamstore' ), $mag['count'] ?? 3 );
		self::term_search( 'magazine.category', __( 'فیلتر دسته خاص (اختیاری)', 'jaamstore' ), $mag['category'] ?? '', 'category' );

		self::heading( __( 'نوار ۴ مزیت پایانی صفحه', 'jaamstore' ) );
		self::repeater(
			'benefits',
			__( 'مزایا', 'jaamstore' ),
			$v['benefits'] ?? array(),
			array(
				'icon'  => __( 'آیکون', 'jaamstore' ),
				'title' => __( 'عنوان بولد', 'jaamstore' ),
				'text'  => __( 'توضیح کوتاه', 'jaamstore' ),
				'url'   => __( 'لینک', 'jaamstore' ),
			),
			'+ افزودن مزیت',
			array( 'icon' => 'icon' )
		);
	}

	/**
	 * فیلدهای مشترک یک ریل محصول.
	 */
	private static function rail_fields( string $key, string $heading, array $r ): void {
		self::heading( $heading );
		echo '<div class="jaam-card">';
		self::text( $key . '.title', __( 'عنوان بخش', 'jaamstore' ), $r['title'] ?? '' );
		self::icon_select( $key . '.icon', __( 'آیکون', 'jaamstore' ), $r['icon'] ?? 'Zap' );
		self::text( $key . '.url', __( 'لینک «مشاهده همه»', 'jaamstore' ), $r['url'] ?? '' );
		self::text( $key . '.label', __( 'متن لینک', 'jaamstore' ), $r['label'] ?? '' );
		self::number( $key . '.count', __( 'تعداد محصول', 'jaamstore' ), $r['count'] ?? 12 );
		self::select(
			$key . '.source',
			__( 'منبع محصولات', 'jaamstore' ),
			$r['source'] ?? 'featured',
			array(
				'manual'   => __( 'الف) انتخاب دستی محصولات (با جستجوی AJAX)', 'jaamstore' ),
				'featured' => __( 'ب) محصولات ویژه (ستاره‌دار)', 'jaamstore' ),
				'sale'     => __( 'ج) محصولات دارای تخفیف', 'jaamstore' ),
				'new'      => __( 'د) جدیدترین محصولات', 'jaamstore' ),
				'category' => __( 'ه) جدیدترین محصولات یک دسته‌بندی', 'jaamstore' ),
			)
		);
		self::term_search( $key . '.category', __( 'دسته‌بندی مبدأ (برای حالت دسته/جدیدترین)', 'jaamstore' ), $r['category'] ?? '' );
		self::product_search( $key . '.ids', __( 'محصولات دستی (حالت انتخاب دستی)', 'jaamstore' ), $r['ids'] ?? array() );
		echo '</div>';
	}

	/**
	 * تب ۵: فروشگاه، نگاشت ویژگی‌ها و لیست قیمت.
	 */
	private static function tab_shop( array $v ): void {
		self::heading( __( 'نگاشت ویژگی‌های ووکامرس (Attribute Mapping)', 'jaamstore' ) );
		$attributes = self::attribute_options();

		foreach ( array(
			'map_brand'   => __( 'ویژگی «برند سازنده»', 'jaamstore' ),
			'map_storage' => __( 'ویژگی «حافظه داخلی»', 'jaamstore' ),
			'map_ram'     => __( 'ویژگی «حافظه رم»', 'jaamstore' ),
			'map_color'   => __( 'ویژگی «رنگ‌بندی»', 'jaamstore' ),
		) as $key => $label ) {
			self::select( $key, $label, $v[ $key ] ?? '', array( '' => __( 'تشخیص هوشمند فارسی (پیش‌فرض)', 'jaamstore' ) ) + $attributes );
		}
		self::note( __( 'اگر نام ویژگی را «حافظه داخلی»، «رم»، «برند» یا «رنگ» بگذارید حتی بدون تنظیم دستی هم خودکار شناسایی می‌شود.', 'jaamstore' ) );

		self::heading( __( 'مدیریت گروه‌های مشخصات فنی (Spec Groups Manager)', 'jaamstore' ) );
		self::spec_groups( $v['spec_groups'] ?? array() );

		self::heading( __( 'آرشیو فروشگاه و فیلترها', 'jaamstore' ) );
		self::number( 'per_page', __( 'تعداد محصول در هر صفحهٔ آرشیو', 'jaamstore' ), $v['per_page'] ?? 24 );
		self::text(
			'filter_attrs',
			__( 'ویژگی‌های فیلترپذیر اضافی سایدبار (جداشده با کاما)', 'jaamstore' ),
			$v['filter_attrs'] ?? '',
			__( 'نام taxonomy ویژگی‌ها را بدون پیشوند یا با پیشوند pa_ وارد کنید؛ مثلاً pa_connection,pa_capacity. فقط ویژگی‌های دارای محصول در دستهٔ جاری نمایش داده می‌شوند.', 'jaamstore' ),
			'ltr'
		);

		self::heading( __( 'صفحه لیست قیمت روز (/daily-price)', 'jaamstore' ) );
		self::term_search( 'daily_price_category', __( 'دسته‌بندی پیش‌فرض لیست قیمت', 'jaamstore' ), $v['daily_price_category'] ?? '' );
		self::number( 'daily_price_per_page', __( 'تعداد ردیف در هر صفحه', 'jaamstore' ), $v['daily_price_per_page'] ?? 100 );
		self::textarea( 'daily_price_banner', __( 'متن بنر بالای جدول', 'jaamstore' ), $v['daily_price_banner'] ?? '' );
		self::checkbox( 'daily_price_banner_on', __( 'نمایش بنر اطلاع‌رسانی بالای جدول', 'jaamstore' ), ! empty( $v['daily_price_banner_on'] ) );
	}

	/**
	 * تب ۶: سبد خرید، ثبت سفارش و پیگیری.
	 */
	private static function tab_orders( array $v ): void {
		self::select(
			'mode',
			__( 'حالت عملکرد سفارش در سایت', 'jaamstore' ),
			$v['mode'] ?? 'request',
			array(
				'request' => __( 'حالت ثبت درخواست سفارش استعلامی (پیش‌فرض — ۱۰۰٪ مشابه رفرنس)', 'jaamstore' ),
				'online'  => __( 'حالت پرداخت آنلاین درگاه بانکی ووکامرس', 'jaamstore' ),
			)
		);
		self::text( 'order_prefix', __( 'پیشوند کد پیگیری', 'jaamstore' ), $v['order_prefix'] ?? 'JM', __( 'کد پیگیری سفارش‌ها با این پیشوند صادر می‌شود (مثل JM…).', 'jaamstore' ), 'ltr' );
		self::textarea( 'buy_box_hint', __( 'متن راهنمای باکس خرید', 'jaamstore' ), $v['buy_box_hint'] ?? '', true );
		self::textarea( 'shipping_text', __( 'متن هزینه ارسال', 'jaamstore' ), $v['shipping_text'] ?? '', true );
		self::textarea( 'success_text', __( 'پیام موفقیت ثبت سفارش', 'jaamstore' ), $v['success_text'] ?? '', true );
		self::note( __( 'در حالت «پرداخت آنلاین»، درگاه‌های نصب‌شده در ووکامرس (زرین‌پال، ملت، سامان و…) با استایل جم استور فعال می‌شوند.', 'jaamstore' ) );
	}

	/**
	 * تب ۷: ابزارهای سیستم و پشتیبان‌گیری.
	 */
	private static function tab_tools(): void {
		self::heading( __( 'برگه‌های سیستمی قالب', 'jaamstore' ) );
		self::note( __( 'این دکمه فقط برگه‌های ساختاریافته و خالی را در صورت وجود نداشتن می‌سازد و Page Template صحیح را متصل می‌کند. هیچ محصول، دسته‌بندی یا مقاله‌ای اضافه نمی‌شود.', 'jaamstore' ) );
		?>
		<p>
			<button type="button" class="button primary" data-jaam-build-pages>
				<?php esc_html_e( 'ساخت/تکمیل برگه‌های سیستمی قالب', 'jaamstore' ); ?>
			</button>
			<span class="jaam-build-result" aria-live="polite"></span>
		</p>
		<?php

		self::heading( __( 'کش‌ها و ایندکس جستجوی فارسی', 'jaamstore' ) );
		?>
		<p>
			<button type="button" class="button" data-jaam-rebuild-index>
				<?php esc_html_e( 'پاک‌سازی کش شمارنده‌ها و ایندکس بازسازی جستجوی فارسی', 'jaamstore' ); ?>
			</button>
			<span class="jaam-rebuild-result" aria-live="polite"></span>
		</p>
		<?php

		self::heading( __( 'پشتیبان‌گیری تنظیمات قالب', 'jaamstore' ) );
		?>
		<p class="description">
			<?php esc_html_e( 'برون‌بری و درون‌ریزی فایل JSON کل تنظیمات قالب از دکمه‌های بالای صفحه انجام می‌شود.', 'jaamstore' ); ?>
		</p>
		<?php
	}

	/* ==========================================================================
	   رندرکننده‌های فیلد
	   ========================================================================== */

	private static function path_input( string $path ): string {
		return 'name="' . esc_attr( $path ) . '"';
	}

	private static function heading( string $text ): void {
		echo '<h3 class="jaam-subhead">' . esc_html( $text ) . '</h3>';
	}

	private static function note( string $text ): void {
		echo '<p class="jaam-note">' . esc_html( $text ) . '</p>';
	}

	private static function text( string $path, string $label, string $value, string $hint = '', string $direction = '' ): void {
		printf(
			'<label class="jaam-field"><span>%s</span><input type="text" %s value="%s" %s>%s</label>',
			esc_html( $label ),
			self::path_input( $path ),
			esc_attr( $value ),
			$direction ? 'dir="' . esc_attr( $direction ) . '"' : '',
			$hint ? '<small>' . esc_html( $hint ) . '</small>' : ''
		);
	}

	private static function number( string $path, string $label, $value, string $hint = '' ): void {
		printf(
			'<label class="jaam-field jaam-field-sm"><span>%s</span><input type="number" min="0" %s value="%s">%s</label>',
			esc_html( $label ),
			self::path_input( $path ),
			esc_attr( (string) $value ),
			$hint ? '<small>' . esc_html( $hint ) . '</small>' : ''
		);
	}

	private static function textarea( string $path, string $label, string $value, bool $rich = false ): void {
		printf(
			'<label class="jaam-field"><span>%s</span><textarea rows="3" %s data-rich="%s">%s</textarea></label>',
			esc_html( $label ),
			self::path_input( $path ),
			$rich ? '1' : '0',
			esc_textarea( $value )
		);
	}

	private static function checkbox( string $path, string $label, bool $checked, string $value = '1' ): void {
		printf(
			'<label class="jaam-field jaam-check"><input type="checkbox" %s value="%s" %s><span>%s</span></label>',
			self::path_input( $path ),
			esc_attr( $value ),
			$checked ? 'checked' : '',
			esc_html( $label )
		);
	}

	private static function select( string $path, string $label, $value, array $options, string $hint = '' ): void {
		echo '<label class="jaam-field jaam-field-sm"><span>' . esc_html( $label ) . '</span><select ' . self::path_input( $path ) . '>';
		foreach ( $options as $opt_value => $opt_label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( (string) $opt_value ),
				(string) $value === (string) $opt_value ? 'selected' : '',
				esc_html( (string) $opt_label )
			);
		}
		echo '</select>' . ( $hint ? '<small>' . esc_html( $hint ) . '</small>' : '' ) . '</label>';
	}

	private static function color( string $path, string $label, string $value ): void {
		printf(
			'<label class="jaam-field jaam-field-sm jaam-color"><span>%s</span><span class="jaam-color-wrap"><input type="color" %s value="%s"><input type="text" class="jaam-color-text" value="%s" placeholder="#ffffff"></span></label>',
			esc_html( $label ),
			self::path_input( $path ),
			esc_attr( '' !== $value ? $value : '#ffffff' ),
			esc_attr( $value )
		);
	}

	/**
	 * فیلد تصویر: آپلود از رسانه وردپرس + انتخاب از گالری استودیویی.
	 */
	private static function image( string $path, string $label, string $value, string $hint = '', bool $studio = true ): void {
		printf(
			'<div class="jaam-field jaam-image" data-jaam-image data-studio="%s"><span>%s</span>
				<input type="hidden" %s value="%s">
				<div class="jaam-image-preview">%s</div>
				<div class="jaam-image-actions">
					<button type="button" class="button" data-media>%s</button>
					%s
					<button type="button" class="button jaam-image-clear" data-clear>%s</button>
				</div>
				%s
			</div>',
			$studio ? '1' : '0',
			esc_html( $label ),
			self::path_input( $path ),
			esc_attr( $value ),
			$value ? '<img src="' . esc_url( self::resolve_image( $value ) ) . '" alt="">' : '<span class="jaam-image-empty">—</span>',
			__( 'آپلود / انتخاب از رسانه وردپرس', 'jaamstore' ),
			$studio ? '<button type="button" class="button" data-studio-picker>' . esc_html__( 'انتخاب از گالری استودیویی جم استور', 'jaamstore' ) . '</button>' : '',
			__( 'پاک کردن', 'jaamstore' ),
			$hint ? '<small>' . esc_html( $hint ) . '</small>' : ''
		);
	}

	/**
	 * تبدیل مسیر نسبی ذخیره‌شده (store/x.webp یا fallbacks/x.png) به URL کامل.
	 */
	public static function resolve_image( string $value ): string {
		if ( str_starts_with( $value, 'http' ) || str_starts_with( $value, '/' ) || str_starts_with( $value, 'data:' ) ) {
			return $value;
		}

		return StudioPresets::url( $value );
	}

	/**
	 * انتخابگر آیکون (از Icons::all_choices).
	 */
	private static function icon_select( string $path, string $label, string $value ): void {
		$choices = Icons::all_choices();

		echo '<div class="jaam-field jaam-icons"><span>' . esc_html( $label ) . '</span>';
		echo '<input type="hidden" ' . self::path_input( $path ) . ' value="' . esc_attr( $value ) . '">';
		echo '<div class="jaam-icon-grid">';
		foreach ( $choices as $choice ) {
			printf(
				'<button type="button" class="jaam-icon-pick%s" data-icon="%s" title="%s">%s<em>%s</em></button>',
				$choice['name'] === $value ? ' is-active' : '',
				esc_attr( $choice['name'] ),
				esc_attr( $choice['label'] ),
				$choice['preview'],
				esc_html( $choice['label'] )
			);
		}
		echo '</div></div>';
	}

	/**
	 * تکرارگر مرتب‌شونده عمومی.
	 *
	 * @param string $path    مسیر داده.
	 * @param string $label   عنوان.
	 * @param array  $items   آیتم‌های جاری.
	 * @param array  $fields  نقشه عنوان فیلدها (نام => برچسب).
	 * @param string $add_text متن دکمه افزودن.
	 * @param array  $types   نوع فیلد اختیاری (checkbox|image|icon|color|orb).
	 */
	private static function repeater( string $path, string $label, array $items, array $fields, string $add_text = '+ افزودن', array $types = array() ): void {
		echo '<div class="jaam-field jaam-repeater" data-jaam-repeater data-path="' . esc_attr( $path ) . '">';
		echo '<span class="jaam-repeater-label">' . esc_html( $label ) . '</span>';
		echo '<div class="jaam-repeater-list">';

		foreach ( $items as $index => $item ) {
			self::repeater_item( $path, (int) $index, $item, $fields, $types );
		}

		echo '</div>';
		echo '<script type="text/html" class="jaam-tpl">' . self::repeater_item( $path, '{{i}}', array(), $fields, $types, true ) . '</script>';
		echo '<button type="button" class="button jaam-add" data-jaam-add>' . esc_html( $add_text ) . '</button>';
		echo '</div>';
	}

	/**
	 * یک آیتم تکرارگر.
	 */
	private static function repeater_item( string $path, $index, array $item, array $fields, array $types, bool $template = false ): void {
		$i = $index;
		echo '<fieldset class="jaam-rep-item" data-index="' . esc_attr( (string) $index ) . '">';
		echo '<legend>#' . esc_html( is_numeric( $index ) ? (string) ( (int) $index + 1 ) : 'N' ) . '</legend>';
		echo '<button type="button" class="jaam-rep-del" data-jaam-del title="' . esc_attr__( 'حذف', 'jaamstore' ) . '">&times;</button>';

		foreach ( $fields as $key => $label ) {
			$fpath  = $path . '[' . $i . '][' . $key . ']';
			$type   = $types[ $key ] ?? 'text';
			$value  = $template ? '' : ( $item[ $key ] ?? '' );

			switch ( $type ) {
				case 'checkbox':
					self::checkbox( $fpath, $label, $template ? false : ! empty( $item[ $key ] ) );
					break;
				case 'image':
					self::image( $fpath, $label, (string) $value, '', true );
					break;
				case 'icon':
					self::icon_select( $fpath, $label, (string) $value );
					break;
				case 'color':
					self::color( $fpath, $label, (string) $value );
					break;
				case 'orb':
					self::select( $fpath, $label, $value, self::orb_styles() );
					break;
				default:
					self::text( $fpath, $label, (string) $value );
			}
		}

		echo '</fieldset>';
	}

	/**
	 * استایل‌های آماده گوی دسته‌بندی رفرنس.
	 */
	private static function orb_styles(): array {
		return array(
			'orange'   => 'نارنجی موبایل',
			'air'      => 'آبی مک‌بوک',
			'graphite' => 'تیره ساعت',
			'buds'     => 'کرم هندزفری',
			'speaker'  => 'اسپیکر',
			'battery'  => 'پاوربانک',
			'plug'     => 'شارژر',
			'blue'     => 'آبی',
			'lilac'    => 'یاسی',
			'sage'     => 'سبز',
			'sky'      => 'آسمانی',
			'tower'    => 'برج',
			'midnight' => 'نیمه‌شب',
			'redmi'    => 'ردمی',
			'note'     => 'نوت',
			'a57'      => 'A57',
		);
	}

	/**
	 * فهرست ترتیب بخش‌های صفحه اصلی (جابه‌جایی + کلید روشن/خاموش).
	 */
	private static function sections_order( array $sections ): void {
		$labels = array(
			'hero'         => 'اسلایدر هیرو',
			'banners'      => 'بنرهای کناری',
			'category_row' => 'گوی‌های دسته‌بندی',
			'rail_1'       => 'ریل اول محصولات',
			'decision'     => 'بنرهای تصمیم‌گیری',
			'brands'       => 'خرید بر اساس برند',
			'rail_2'       => 'ریل دوم محصولات',
			'magazine'     => 'تازه‌های مجله جم',
			'benefits'     => 'نوار مزایا',
		);

		echo '<div class="jaam-field jaam-repeater" data-jaam-repeater data-path="sections"><div class="jaam-sections">';

		foreach ( $sections as $index => $section ) {
			$id = $section['id'] ?? '';
			printf(
				'<div class="jaam-section-row" data-index="%d">
					<span class="jaam-handle" title="جابه‌جایی">⠿</span>
					<input type="hidden" name="sections[%d][id]" value="%s">
					<label class="jaam-check"><input type="checkbox" name="sections[%d][on]" value="1" %s><span>%s</span></label>
					<b>%s</b>
					<span class="jaam-sec-tools">
						<button type="button" class="button" data-sec-up>&uarr;</button>
						<button type="button" class="button" data-sec-down>&darr;</button>
					</span>
				</div>',
				(int) $index,
				(int) $index,
				esc_attr( $id ),
				(int) $index,
				! empty( $section['on'] ) ? 'checked' : '',
				esc_html__( 'فعال', 'jaamstore' ),
				esc_html( $labels[ $id ] ?? $id )
			);
		}

		echo '</div></div>';
	}

	/**
	 * ویرایشگر گروه‌های مگامنو (ستون‌ها + لینک‌ها + کارت پرومو).
	 */
	private static function megamenu( array $groups ): void {
		echo '<div class="jaam-field jaam-repeater" data-jaam-repeater data-path="megamenu"><div class="jaam-mega">';

		foreach ( $groups as $g => $group ) {
			self::mega_group( (int) $g, $group );
		}

		echo '</div>';
		echo '<script type="text/html" class="jaam-tpl">' . self::mega_group( '{{g}}', array(), true ) . '</script>';
		echo '<button type="button" class="button jaam-add" data-jaam-mega-add>' . esc_html__( '+ افزودن گروه مگامنو', 'jaamstore' ) . '</button>';
		echo '</div>';
	}

	/**
	 * یک گروه مگامنو (برای رندر و قالب تکرار).
	 *
	 * @param int|string $g    ایندکس گروه.
	 * @param array      $group داده گروه.
	 * @param bool       $template در حالت قالب فقط ساختار خالی رندر می‌شود.
	 */
	private static function mega_group( $g, array $group, bool $template = false ): void {
		$legend = $template ? 'گروه جدید' : ( $group['title'] ?? ( 'گروه ' . ( (int) $g + 1 ) ) );
		$del    = $template ? '&times;' : '<button type="button" class="jaam-rep-del" data-jaam-del title="' . esc_attr__( 'حذف گروه', 'jaamstore' ) . '">&times;</button>';
		?>
		<fieldset class="jaam-rep-item jaam-mega-group" data-index="<?php echo esc_attr( (string) $g ); ?>">
			<legend><?php echo esc_html( $legend ); ?></legend>
			<?php echo $template ? '<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>' : $del; ?>

			<div class="jaam-grid-2">
					<?php
					// شناسه پایدار گروه (برای لینک‌سازی مگامنو در فرانت‌اند) — هنگام ذخیره نباید گم شود.
					printf(
						'<input type="hidden" name="megamenu[%s][id]" value="%s">',
						esc_attr( (string) $g ),
						esc_attr( $group['id'] ?? ( 'group-' . ( is_numeric( $g ) ? (string) ( (int) $g + 1 ) : (string) $g ) ) )
					);
					self::text( "megamenu[$g][title]", __( 'عنوان گروه', 'jaamstore' ), $group['title'] ?? '' );
					self::text( "megamenu[$g][url]", __( 'لینک گروه', 'jaamstore' ), $group['url'] ?? '' );
					self::icon_select( "megamenu[$g][icon]", __( 'آیکون Lucide', 'jaamstore' ), $group['icon'] ?? 'Smartphone' );
					self::text( "megamenu[$g][all]", __( 'لینک «مشاهده همه» بالای پنل', 'jaamstore' ), $group['all'] ?? '' );
					self::select(
						"megamenu[$g][mode]",
						__( 'حالت تولید ستون‌ها', 'jaamstore' ),
						$group['mode'] ?? 'manual',
						array(
							'manual' => __( 'چیدمان دستی کلاسیک', 'jaamstore' ),
							'auto'   => __( 'خودکار هوشمند (زیردسته‌های یک دسته مادر)', 'jaamstore' ),
						)
					);
					self::term_search( "megamenu[$g][auto_parent]", __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), $group['auto_parent'] ?? '' );
					?>
				</div>

				<div class="jaam-mega-cols">
					<strong><?php esc_html_e( 'ستون‌ها', 'jaamstore' ); ?></strong>
					<?php foreach ( ( $group['columns'] ?? array() ) as $c => $column ) : ?>
						<div class="jaam-mega-col" data-col="<?php echo (int) $c; ?>">
							<?php self::text( "megamenu[$g][columns][$c][title]", __( 'عنوان ستون', 'jaamstore' ), $column['title'] ?? '' ); ?>
							<div class="jaam-mega-links">
								<?php foreach ( ( $column['links'] ?? array() ) as $l => $link ) : ?>
									<div class="jaam-mega-link">
										<?php
										self::text( "megamenu[$g][columns][$c][links][$l][title]", __( 'عنوان لینک', 'jaamstore' ), $link['title'] ?? '' );
										self::text( "megamenu[$g][columns][$c][links][$l][url]", __( 'لینک (قابل فیلتردار مثل ?min=…)', 'jaamstore' ), $link['url'] ?? '' );
										?>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="jaam-mega-promo">
					<strong><?php esc_html_e( 'کارت پرومو تصویری سمت چپ مگامنو', 'jaamstore' ); ?></strong>
					<div class="jaam-grid-2">
						<?php
						$promo = $group['promo'] ?? array();
						self::text( "megamenu[$g][promo][label]", __( 'برچسب بالا', 'jaamstore' ), $promo['label'] ?? '' );
						self::text( "megamenu[$g][promo][title]", __( 'عنوان بولد', 'jaamstore' ), $promo['title'] ?? '' );
						self::image( "megamenu[$g][promo][image]", __( 'تصویر', 'jaamstore' ), $promo['image'] ?? '' );
						self::select(
							"megamenu[$g][promo][style]",
							__( 'استایل پس‌زمینه', 'jaamstore' ),
							$promo['style'] ?? 'promo-phones',
							array(
								'promo-phones'  => 'نارنجی موبایل',
								'promo-gear'    => 'کرم لوازم جانبی',
								'promo-mac'     => 'آبی مک‌بوک',
								'promo-used'    => 'آبی کارکرده',
								'promo-journal' => 'کرم مجله',
							)
						);
						self::text( "megamenu[$g][promo][url]", __( 'لینک مقصد', 'jaamstore' ), $promo['url'] ?? '' );
						?>
					</div>
				</div>
			</fieldset>
			<?php
	}

	/**
	 * ویرایشگر گروه‌های مشخصات فنی (سرفصل + کلیدهای جداشده با ویرگول).
	 */
	private static function spec_groups( array $groups ): void {
		echo '<div class="jaam-field jaam-repeater" data-jaam-repeater data-path="spec_groups"><div class="jaam-spec-groups">';

		foreach ( $groups as $i => $group ) {
			printf(
				'<div class="jaam-spec-row" data-index="%d">
					<label class="jaam-field jaam-field-sm"><span>%s</span><input type="text" name="spec_groups[%d][name]" value="%s"></label>
					<label class="jaam-field"><span>%s</span><textarea rows="2" name="spec_groups[%d][keys]">%s</textarea><small>%s</small></label>
					<button type="button" class="jaam-rep-del" data-jaam-del title="%s">&times;</button>
				</div>',
				(int) $i,
				esc_html__( 'سرفصل گروه', 'jaamstore' ),
				(int) $i,
				esc_attr( $group['name'] ?? '' ),
				esc_html__( 'کلیدهای ویژگی (جدا شده با ویرگول)', 'jaamstore' ),
				(int) $i,
				esc_textarea( $group['keys'] ?? '' ),
				esc_html__( 'ویژگی‌های جدید خارج از این فهرست به صورت خودکار در گروه «سایر مشخصات» قرار می‌گیرند.', 'jaamstore' ),
				esc_attr__( 'حذف', 'jaamstore' )
			);
		}

		echo '</div>';
		echo '<script type="text/html" class="jaam-tpl">' . sprintf(
			'<div class="jaam-spec-row" data-index="{{i}}"><label class="jaam-field jaam-field-sm"><span>%s</span><input type="text" name="spec_groups[{{i}}][name]" value=""></label><label class="jaam-field"><span>%s</span><textarea rows="2" name="spec_groups[{{i}}][keys]"></textarea></label><button type="button" class="jaam-rep-del" data-jaam-del>&times;</button></div>',
			esc_html__( 'سرفصل گروه', 'jaamstore' ),
			esc_html__( 'کلیدهای ویژگی (جدا شده با ویرگول)', 'jaamstore' )
		) . '</script>';
		echo '<button type="button" class="button jaam-add" data-jaam-add-spec>' . esc_html__( '+ افزودن گروه', 'jaamstore' ) . '</button>';
		echo '</div>';
	}

	/**
	 * جستجوگر AJAX دسته‌بندی/ویژگی (ذخیره: term id).
	 */
	private static function term_search( string $path, string $label, $value, string $taxonomy = 'product_cat' ): void {
		$term_label = '';
		if ( $value ) {
			$term = get_term( (int) $value, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$term_label = $term->name;
			}
		}

		printf(
			'<div class="jaam-field jaam-ajax" data-jaam-ajax="term" data-taxonomy="%s"><span>%s</span>
				<input type="hidden" %s value="%s">
				<input type="text" class="jaam-ajax-label" value="%s" placeholder="%s" autocomplete="off">
				<div class="jaam-ajax-results" hidden></div>
				<small>%s</small>
			</div>',
			esc_attr( $taxonomy ),
			esc_html( $label ),
			self::path_input( $path ),
			esc_attr( (string) $value ),
			esc_attr( $term_label ),
			esc_attr__( 'تایپ نام دسته…', 'jaamstore' ),
			esc_html__( 'جستجوی زنده دسته‌بندی‌های ووکامرس', 'jaamstore' )
		);
	}

	/**
	 * جستجوگر AJAX محصولات (چندانتخابی برای ریل‌های دستی).
	 *
	 * ورودی هم به صورت آرایه (پس از سریال‌ساز JS) و هم رشته «۱,۲» پشتیبانی می‌شود.
	 */
	private static function product_search( string $path, string $label, $ids ): void {
		if ( is_string( $ids ) ) {
			$ids = array_filter( array_map( 'trim', explode( ',', $ids ) ), 'strlen' );
		}
		$ids = (array) $ids;

		$labels = array();
		foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				$labels[] = array( 'id' => $id, 'name' => $post->post_title );
			}
		}

		printf(
			'<div class="jaam-field jaam-ajax" data-jaam-ajax="product"><span>%s</span>
				<input type="hidden" %s value="%s">
				<div class="jaam-picked">%s</div>
				<input type="text" class="jaam-ajax-label" placeholder="%s" autocomplete="off">
				<div class="jaam-ajax-results" hidden></div>
				<small>%s</small>
			</div>',
			esc_html__( 'محصولات دستی (با تایپ نام اضافه کنید)', 'jaamstore' ),
			self::path_input( $path ),
			esc_attr( implode( ',', array_map( 'intval', $ids ) ) ),
			implode( '', array_map(
				static fn( $item ) => '<span class="jaam-chip" data-id="' . (int) $item['id'] . '">' . esc_html( $item['name'] ) . ' <b data-chip-del>&times;</b></span>',
				$labels
			) ),
			esc_attr__( 'تایپ نام محصول…', 'jaamstore' ),
			esc_html__( 'جستجوی زنده محصولات ووکامرس', 'jaamstore' )
		);
	}

	/**
	 * گزینه‌های ویژگی‌های ووکامرس برای نگاشت.
	 *
	 * مقدار ذخیره‌شده = برچسب فارسی ویژگی (همان کلید «نام => مقدار»
	 * در AttributeMapper::product_attributes) تا نگاشت دستی دقیقاً
	 * با نمایش کارت/جدول منطبق باشد.
	 */
	private static function attribute_options(): array {
		$options = array();

		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $attribute ) {
				$label = $attribute->attribute_label;
				if ( '' === $label && function_exists( 'wc_attribute_label' ) ) {
					$label = wc_attribute_label( wc_attribute_taxonomy_name( $attribute->attribute_name ) );
				}
				if ( '' === $label ) {
					$label = $attribute->attribute_name;
				}

				$options[ $label ] = $label . ' (' . $attribute->attribute_name . ')';
			}
		}

		return $options;
	}
}
