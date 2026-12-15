<?php
/**
 * صفحه تنظیمات کلاسیک «داشبورد جم استور» — منوی سطح اول پیشخوان با ۷ تب.
 *
 * پلن فاز ۲ گام ۱. هر تب یک فرم مجزاست (ذخیره AJAX تبی در admin-panel.js)،
 * تکرارگرها مرتب‌شونده‌اند، فیلدهای تصویر به رسانه وردپرس + گالری استودیویی
 * وصل‌اند و جستجوگر محصول/دسته AJAX دارد.
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\MetaBoxes\FieldRenderer;
use JaamStore\Catalog\AttributeMapper;
use JaamStore\UI\Icons;

class OptionsPage {

	use FieldRenderer;

	const PAGE_SLUG = 'jaamstore-options';

	public static function register(): void {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
	}

	public static function register_menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 54 48"><path fill="#FFD510" d="M13.5 3h29l9.5 14L27 45 2 17z"/><path fill="#FFB800" d="M2 17h16l9 28zM52 17H36L27 45z"/></svg>' );
		add_menu_page(
			__( 'تنظیمات جم استور', 'jaamstore' ),
			__( 'جم استور', 'jaamstore' ),
			'manage_options',
			self::PAGE_SLUG,
			[ __CLASS__, 'render' ],
			$icon,
			58
		);
	}

	private static function term_title( int $id, string $taxonomy = 'product_cat' ): string {
		if ( $id <= 0 || ! function_exists( 'get_term' ) ) {
			return '';
		}
		$term = get_term( $id, $taxonomy );
		if ( $term && ! is_wp_error( $term ) && isset( $term->name ) ) {
			return (string) $term->name;
		}
		return '';
	}

	private static function product_title( int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}
		return function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'jaamstore' ) );
		}

		$options = OptionsSchema::get_options();
		$sections = OptionsSchema::sections();
		$tab_icons = [
			'general' => 'settings',
			'contact' => 'headset',
			'header' => 'layout-grid',
			'homepage' => 'home',
			'shop' => 'shopping-cart',
			'orders' => 'wallet-cards',
			'tools' => 'sliders-horizontal',
		];
		?>
		<div class="wrap jaam-admin" dir="rtl">
			<div class="jaam-admin-head">
				<?php echo Icons::brand_svg( 44 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<div>
					<h1><?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'تنظیمات قالب فروشگاه را بدون کدنویسی تغییر دهید؛ هر تب جداگانه ذخیره می‌شود. محصولات و مقالات را در پیشخوان وردپرس بسازید — قالب به‌صورت پویا روی همان داده‌ها نمایش داده می‌شود.', 'jaamstore' ); ?></p>
				</div>
			</div>

			<div class="jaam-admin-shell">
				<nav class="jaam-tabs" role="tablist" aria-label="<?php esc_attr_e( 'تب‌های تنظیمات جم استور', 'jaamstore' ); ?>">
					<?php foreach ( $sections as $key => $label ) : ?>
						<a href="#jaam-tab-<?php echo esc_attr( $key ); ?>" data-jaam-tab-link="jaam-tab-<?php echo esc_attr( $key ); ?>" role="tab" aria-selected="<?php echo 'general' === $key ? 'true' : 'false'; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>"<?php echo 'general' === $key ? ' class="is-active"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>>
							<?php echo Icons::get( $tab_icons[ $key ] ?? 'settings', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="jaam-tab-panels">
					<?php
					self::render_general_tab( $options['general'] );
					self::render_contact_tab( $options['contact'] );
					self::render_header_tab( $options['header'] );
					self::render_homepage_tab( $options['homepage'] );
					self::render_shop_tab( $options['shop'] );
					self::render_orders_tab( $options['orders'] );
					self::render_tools_tab();
					?>
				</div>
			</div>
		</div>
		<?php
	}

	private static function open_form( string $section, string $title, string $description ): void {
		?>
		<form class="jaam-tab-panel jaam-options-form<?php echo 'general' === $section ? ' is-active' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>" id="jaam-tab-<?php echo esc_attr( $section ); ?>" data-section="<?php echo esc_attr( $section ); ?>" role="tabpanel" method="post">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="jaam-tab-desc"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	private static function close_form(): void {
		?>
			<div class="jaam-form-actions">
				<button type="submit" class="button jaam-primary"><?php esc_html_e( 'ذخیره این تب', 'jaamstore' ); ?></button>
				<button type="button" class="button" data-jaam-reset-section><?php esc_html_e( 'بازنشانی این بخش به پیش‌فرض', 'jaamstore' ); ?></button>
				<span class="jaam-form-status" role="status" aria-live="polite"></span>
			</div>
		</form>
		<?php
	}

	/* ---------------- تب ۱: عمومی ---------------- */

	private static function render_general_tab( array $o ): void {
		self::open_form( 'general', __( 'هویت برند و تنظیمات عمومی', 'jaamstore' ), __( 'لوگو، فاوآیکون، متن فوتر و یادداشت زیر کاتالوگ. اگر لوگویی آپلود نکنید، نشان چندضلعی زردرنگ پیش‌فرض جم استور نمایش داده می‌شود.', 'jaamstore' ) );
		$p = 'jaam_options[general]';
		echo self::instance()->field_text( $p . '[brand_name]', __( 'نام برند کنار لوگو', 'jaamstore' ), (string) $o['brand_name'] );
		echo self::instance()->field_image( $p . '[logo_url]', __( 'لوگوی سایت', 'jaamstore' ), (string) $o['logo_url'], __( 'تصویر یا SVG دلخواه از رسانه وردپرس یا گالری استودیویی؛ خالی یعنی لوگوی پیش‌فرض برداری قالب.', 'jaamstore' ) );
		echo self::instance()->field_image( $p . '[favicon_url]', __( 'فاوآیکون (Favicon)', 'jaamstore' ), (string) $o['favicon_url'], __( 'خالی یعنی فاوآیکون الماس پیش‌فرض قالب.', 'jaamstore' ) );
		echo self::instance()->field_textarea( $p . '[footer_about]', __( 'متن «درباره فروشگاه» در ستون اول فوتر', 'jaamstore' ), (string) $o['footer_about'] );
		echo self::instance()->field_text( $p . '[copyright_text]', __( 'متن کپی‌رایت پایین فوتر', 'jaamstore' ), (string) $o['copyright_text'] );
		echo self::instance()->field_toggle( $p . '[back_to_top]', __( 'نمایش دکمه «بازگشت به بالا» در فوتر', 'jaamstore' ), (bool) $o['back_to_top'] );
		echo self::instance()->field_toggle( $p . '[catalog_note_enabled]', __( 'نمایش یادداشت زیر کاتالوگ (زیر ریل محصولات)', 'jaamstore' ), (bool) $o['catalog_note_enabled'] );
		echo self::instance()->field_text( $p . '[catalog_note_text]', __( 'متن یادداشت زیر کاتالوگ', 'jaamstore' ), (string) $o['catalog_note_text'] );
		self::close_form();
	}

	/* ---------------- تب ۲: تماس ---------------- */

	private static function render_contact_tab( array $o ): void {
		self::open_form( 'contact', __( 'اطلاعات تماس، مشاوره و شبکه‌های اجتماعی', 'jaamstore' ), __( 'این اطلاعات در نوار منو، باکس خرید محصول، سبد خرید، دراور موبایل، فوتر و صفحه «ارتباط با ما» نمایش داده می‌شود.', 'jaamstore' ) );
		$p = 'jaam_options[contact]';
		$i = self::instance();
		echo $i->field_text( $p . '[mobile]', __( 'شماره موبایل مشاوره خرید', 'jaamstore' ), (string) $o['mobile'], [ 'type' => 'tel', 'dir' => 'ltr' ] );
		echo $i->field_text( $p . '[phone]', __( 'شماره تلفن ثابت دفتر فروش', 'jaamstore' ), (string) $o['phone'], [ 'type' => 'tel', 'dir' => 'ltr' ] );
		echo $i->field_text( $p . '[email]', __( 'آدرس ایمیل فروشگاه', 'jaamstore' ), (string) $o['email'], [ 'type' => 'email', 'dir' => 'ltr' ] );
		echo $i->field_textarea( $p . '[address]', __( 'نشانی فیزیکی فروشگاه', 'jaamstore' ), (string) $o['address'] );
		echo $i->field_text( $p . '[postal_code]', __( 'کد پستی', 'jaamstore' ), (string) $o['postal_code'], [ 'dir' => 'ltr' ] );
		echo $i->field_text( $p . '[maps_url]', __( 'لینک مسیریابی (Google Maps)', 'jaamstore' ), (string) $o['maps_url'], [ 'type' => 'url' ] );
		echo $i->subsection(
			__( 'شبکه‌های اجتماعی', 'jaamstore' ),
			$i->field_text( $p . '[social_instagram]', __( 'اینستاگرام', 'jaamstore' ), (string) $o['social_instagram'], [ 'type' => 'url' ] )
			. $i->field_text( $p . '[social_telegram]', __( 'تلگرام', 'jaamstore' ), (string) $o['social_telegram'], [ 'type' => 'url' ] )
			. $i->field_text( $p . '[social_whatsapp]', __( 'واتساپ', 'jaamstore' ), (string) $o['social_whatsapp'], [ 'type' => 'url' ] )
			. $i->field_text( $p . '[social_eita]', __( 'ایتا', 'jaamstore' ), (string) $o['social_eita'], [ 'type' => 'url' ] )
			. $i->field_text( $p . '[social_rubika]', __( 'روبیکا', 'jaamstore' ), (string) $o['social_rubika'], [ 'type' => 'url' ] )
		);
		self::close_form();
	}

	/* ---------------- تب ۳: هدر و مگامنو ---------------- */

	private static function render_header_tab( array $o ): void {
		self::open_form( 'header', __( 'هدر، جستجوی زنده و مگامنو ساز کلاسیک', 'jaamstore' ), __( 'گروه‌ها را به دسته‌بندی‌های واقعی خودتان وصل کنید: در حالت خودکار، زیردسته‌های دسته مادر انتخاب‌شده در ستون‌ها چیده می‌شوند؛ در حالت دستی ستون‌ها و لینک‌ها را خودتان می‌چینید.', 'jaamstore' ) );
		$p = 'jaam_options[header]';
		$i = self::instance();

		echo $i->field_text( $p . '[search_placeholder]', __( 'متن راهنمای باکس جستجوی هدر', 'jaamstore' ), (string) $o['search_placeholder'] );

		echo $i->repeater(
			'jaam-search-suggestions',
			__( 'جستجوهای پیشنهادی (کپسول‌های زیر باکس جستجو)', 'jaamstore' ),
			(array) $o['search_suggestions'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[search_suggestions][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان کپسول', 'jaamstore' ), (string) ( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[query]', __( 'عبارت جستجو', 'jaamstore' ), (string) ( $row['query'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد (خالی = جستجوی عبارت)', 'jaamstore' ), (string) ( $row['url'] ?? '' ) );
			},
			__( 'افزودن پیشنهاد', 'jaamstore' )
		);

		echo $i->repeater(
			'jaam-desktop-bar',
			__( 'آیتم‌های نوار منوی دسکتاپ', 'jaamstore' ),
			(array) $o['desktop_bar_items'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[desktop_bar_items][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان', 'jaamstore' ), (string) ( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), (string) ( $row['url'] ?? '' ) )
					. $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $row['enabled'] ) );
			},
			__( 'افزودن آیتم منو', 'jaamstore' )
		);

		echo $i->subsection( __( 'مگامنو ساز کلاسیک', 'jaamstore' ), '' );
		echo $i->repeater(
			'jaam-megamenu-groups',
			__( 'گروه‌های مگامنو', 'jaamstore' ),
			(array) $o['megamenu'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[megamenu][' . $idx . ']';
				$promo = isset( $row['promo'] ) && is_array( $row['promo'] ) ? $row['promo'] : [];
				$auto_id = isset( $row['auto_category_id'] ) ? (int) $row['auto_category_id'] : 0;

				$html = $i->field_toggle( $base . '[enabled]', __( 'نمایش این گروه در مگامنو و دراور موبایل', 'jaamstore' ), ! empty( $row['enabled'] ) );
				$html .= $i->repeater_text( $base . '[title]', __( 'عنوان گروه', 'jaamstore' ), (string) ( $row['title'] ?? '' ), true );
				$html .= $i->field_icon_picker( $base . '[icon]', __( 'آیکون گروه', 'jaamstore' ), (string) ( $row['icon'] ?? '' ) );
				$html .= $i->field_text( $base . '[href]', __( 'لینک «مشاهده همه» بالای پنل (خالی = خودکار از دسته)', 'jaamstore' ), (string) ( $row['href'] ?? '' ) );
				$html .= $i->field_select(
					$base . '[mode]',
					__( 'حالت تولید ستون‌ها', 'jaamstore' ),
					(string) ( $row['mode'] ?? 'auto' ),
					[
						'auto' => 'خودکار هوشمند (زیردسته‌های دسته مادر)',
						'manual' => 'چیدمان دستی کلاسیک',
					]
				);
				$html .= $i->field_ajax_select( $base . '[auto_category_id]', __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), 'categories', $auto_id, self::term_title( $auto_id ) );

				$html .= $i->repeater(
					'jaam-megamenu-cols-' . $idx,
					__( 'ستون‌های دستی مگامنو', 'jaamstore' ),
					isset( $row['columns'] ) && is_array( $row['columns'] ) ? $row['columns'] : [],
					static function ( string $cidx, array $column ) use ( $i, $base ): string {
						$cbase = $base . '[columns][' . $cidx . ']';
						$col = $i->repeater_text( $cbase . '[title]', __( 'عنوان ستون', 'jaamstore' ), (string) ( $column['title'] ?? '' ), true );
						$col .= $i->repeater(
							'jaam-megamenu-links-' . $cidx,
							__( 'لینک‌های ستون', 'jaamstore' ),
							isset( $column['links'] ) && is_array( $column['links'] ) ? $column['links'] : [],
							static function ( string $lidx, array $link_row ) use ( $i, $cbase ): string {
								$lbase = $cbase . '[links][' . $lidx . ']';
								return $i->repeater_text( $lbase . '[label]', __( 'عنوان لینک', 'jaamstore' ), (string) ( $link_row['label'] ?? '' ), true )
									. $i->field_text( $lbase . '[url]', __( 'مقصد (دسته، برگه یا فیلتردار مثل ?min=50000000)', 'jaamstore' ), (string) ( $link_row['url'] ?? '' ) );
							},
							__( 'افزودن لینک', 'jaamstore' ),
							[],
							true
						);
						return $col;
					},
					__( 'افزودن ستون', 'jaamstore' ),
					[],
					true
				);

				$html .= '<div class="jaam-subsection"><h3>' . esc_html__( 'کارت پرومو تصویری سمت چپ مگامنو', 'jaamstore' ) . '</h3>';
				$html .= $i->field_text( $base . '[promo][label]', __( 'برچسب بالای کارت', 'jaamstore' ), (string) ( $promo['label'] ?? '' ) );
				$html .= $i->field_text( $base . '[promo][title]', __( 'عنوان بولد کارت', 'jaamstore' ), (string) ( $promo['title'] ?? '' ) );
				$html .= $i->field_image( $base . '[promo][image]', __( 'تصویر کارت پرومو', 'jaamstore' ), (string) ( $promo['image'] ?? '' ) );
				$html .= $i->field_select(
					$base . '[promo][style]',
					__( 'استایل رنگ پس‌زمینه کارت', 'jaamstore' ),
					(string) ( $promo['style'] ?? 'promo-phones' ),
					[
						'promo-phones' => 'promo-phones (گوشی)',
						'promo-gear' => 'promo-gear (لوازم جانبی)',
						'promo-mac' => 'promo-mac (مک‌بوک)',
						'promo-used' => 'promo-used (کارکرده)',
						'promo-journal' => 'promo-journal (مجله)',
					]
				);
				$html .= $i->field_text( $base . '[promo][href]', __( 'لینک مقصد کارت', 'jaamstore' ), (string) ( $promo['href'] ?? '' ) );
				$html .= '</div>';

				return $html;
			},
			__( 'افزودن گروه مگامنو', 'jaamstore' )
		);

		self::close_form();
	}

	/* ---------------- تب ۴: صفحه اصلی ---------------- */

	private static function rail_fields( $i, string $base, array $rail, string $repeater_id ): string {
		$html = $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $rail['enabled'] ) );
		$html .= $i->repeater_text( $base . '[title]', __( 'عنوان ریل', 'jaamstore' ), (string) ( $rail['title'] ?? '' ), true );
		$html .= $i->field_icon_picker( $base . '[icon]', __( 'آیکون کنار عنوان', 'jaamstore' ), (string) ( $rail['icon'] ?? '' ) );
		$html .= $i->field_text( $base . '[url]', __( 'لینک «مشاهده همه»', 'jaamstore' ), (string) ( $rail['url'] ?? '' ) );
		$html .= '<div class="jaam-field-row">';
		$html .= $i->field_text( $base . '[count]', __( 'تعداد محصول', 'jaamstore' ), (string) ( $rail['count'] ?? 12 ), [ 'type' => 'number', 'min' => 1, 'max' => 50 ] );
		$html .= $i->field_select(
			$base . '[source]',
			__( 'منبع محصولات', 'jaamstore' ),
			(string) ( $rail['source'] ?? 'featured' ),
			[
				'manual' => 'انتخاب دستی محصول‌ها',
				'featured' => 'محصولات ویژه ووکامرس (ستاره‌دار)',
				'sale' => 'محصولات دارای تخفیف',
				'latest_category' => 'جدیدترین محصولات یک دسته‌بندی',
			]
		);
		$html .= '</div>';
		$cat_id = isset( $rail['category_id'] ) ? (int) $rail['category_id'] : 0;
		$html .= $i->field_ajax_select( $base . '[category_id]', __( 'دسته‌بندی (برای حالت جدیدترین‌های دسته)', 'jaamstore' ), 'categories', $cat_id, self::term_title( $cat_id ) );

		$manual_rows = [];
		foreach ( (array) ( $rail['manual_ids'] ?? [] ) as $pid ) {
			$manual_rows[] = [ 'product_id' => (int) $pid ];
		}
		$html .= $i->repeater(
			$repeater_id,
			__( 'محصولات دستی (چیدمان با درگ)', 'jaamstore' ),
			$manual_rows,
			static function ( string $idx, array $row ) use ( $i, $base ): string {
				$pid = isset( $row['product_id'] ) ? (int) $row['product_id'] : 0;
				return $i->field_ajax_select( $base . '[manual_ids][' . $idx . '][product_id]', __( 'محصول', 'jaamstore' ), 'products', $pid, self::product_title( $pid ) );
			},
			__( 'افزودن محصول دستی', 'jaamstore' )
		);
		return $html;
	}

	private static function render_homepage_tab( array $o ): void {
		self::open_form( 'homepage', __( 'صفحه اصلی ساز کلاسیک', 'jaamstore' ), __( 'هر ۸ بخش صفحه اصلی از همین‌جا مدیریت می‌شود؛ ترتیب بخش‌ها را با درگ‌کردن عنوان‌ها عوض کنید.', 'jaamstore' ) );
		$p = 'jaam_options[homepage]';
		$i = self::instance();

		echo $i->repeater(
			'jaam-home-sections-order',
			__( 'ترتیب و فعال‌سازی بخش‌های صفحه اصلی', 'jaamstore' ),
			(array) $o['sections_order'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[sections_order][' . $idx . ']';
				return $i->field_text( $base . '[key]', __( 'کلید بخش', 'jaamstore' ), (string) ( $row['key'] ?? '' ), [ 'readonly' => 'readonly' ] )
					. $i->repeater_text( $base . '[label]', __( 'عنوان بخش', 'jaamstore' ), (string) ( $row['label'] ?? '' ), true )
					. $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $row['enabled'] ) );
			},
			__( 'افزودن بخش', 'jaamstore' )
		);

		echo $i->repeater(
			'jaam-home-slides',
			__( 'اسلایدر اصلی هیرو', 'jaamstore' ),
			(array) $o['slides'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[slides][' . $idx . ']';
				return $i->repeater_text( $base . '[title]', __( 'عنوان اسلاید', 'jaamstore' ), (string) ( $row['title'] ?? '' ), true )
					. $i->field_text( $base . '[subtitle]', __( 'زیرعنوان', 'jaamstore' ), (string) ( $row['subtitle'] ?? '' ) )
					. $i->field_text( $base . '[button_text]', __( 'متن دکمه', 'jaamstore' ), (string) ( $row['button_text'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), (string) ( $row['url'] ?? '' ) )
					. $i->field_icon_picker( $base . '[icon]', __( 'آیکون بالای تیتر', 'jaamstore' ), (string) ( $row['icon'] ?? '' ) )
					. $i->field_image( $base . '[image]', __( 'تصویر پس‌زمینه اسلاید', 'jaamstore' ), (string) ( $row['image'] ?? '' ) )
					. $i->field_text( $base . '[background]', __( 'رنگ پس‌زمینه اسلاید (hex، اختیاری)', 'jaamstore' ), (string) ( $row['background'] ?? '' ) )
					. $i->field_text( $base . '[alt]', __( 'متن جایگزین تصویر', 'jaamstore' ), (string) ( $row['alt'] ?? '' ) );
			},
			__( 'افزودن اسلاید', 'jaamstore' )
		);

		$side = isset( $o['side_banners'] ) && is_array( $o['side_banners'] ) ? $o['side_banners'] : [];
		$banner_fields = static function ( string $which, string $heading ) use ( $i, $p, $side ): string {
			$row = isset( $side[ $which ] ) && is_array( $side[ $which ] ) ? $side[ $which ] : [];
			$base = $p . '[side_banners][' . $which . ']';
			return '<div class="jaam-subsection"><h3>' . esc_html( $heading ) . '</h3>'
				. $i->field_text( $base . '[title]', __( 'عنوان دسکتاپ', 'jaamstore' ), (string) ( $row['title'] ?? '' ) )
				. $i->field_text( $base . '[mobile_label]', __( 'برچسب کوتاه موبایل', 'jaamstore' ), (string) ( $row['mobile_label'] ?? '' ) )
				. $i->field_image( $base . '[image]', __( 'تصویر بنر', 'jaamstore' ), (string) ( $row['image'] ?? '' ) )
				. $i->field_text( $base . '[background]', __( 'رنگ پس‌زمینه (hex، اختیاری)', 'jaamstore' ), (string) ( $row['background'] ?? '' ) )
				. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), (string) ( $row['url'] ?? '' ) )
				. '</div>';
		};
		echo $banner_fields( 'top', __( 'بنر تبلیغاتی بالایی کنار اسلایدر', 'jaamstore' ) );
		echo $banner_fields( 'bottom', __( 'بنر تبلیغاتی پایینی کنار اسلایدر', 'jaamstore' ) );

		$cat_row = isset( $o['category_row'] ) && is_array( $o['category_row'] ) ? $o['category_row'] : [];
		echo $i->subsection( __( 'ردیف گوی‌های دسته‌بندی سریع', 'jaamstore' ), '' );
		echo $i->field_toggle( $p . '[category_row][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $cat_row['enabled'] ) );
		echo $i->field_select(
			$p . '[category_row][mode]',
			__( 'حالت گوی‌ها', 'jaamstore' ),
			(string) ( $cat_row['mode'] ?? 'auto' ),
			[
				'auto' => 'خودکار (دسته‌های تیک‌خورده در متاباکس دسته)',
				'manual' => 'چیدمان دستی گوی‌ها',
			],
			__( 'در حالت خودکار، دسته‌هایی نمایش داده می‌شوند که در صفحه ویرایش دسته، تیک «نمایش در گوی‌های صفحه اصلی» خورده باشد.', 'jaamstore' )
		);
		echo $i->repeater(
			'jaam-home-catrow',
			__( 'گوی‌های دستی', 'jaamstore' ),
			isset( $cat_row['items'] ) && is_array( $cat_row['items'] ) ? $cat_row['items'] : [],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[category_row][items][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان گوی', 'jaamstore' ), (string) ( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[url]', __( 'لینک / دسته مقصد', 'jaamstore' ), (string) ( $row['url'] ?? '' ) )
					. $i->field_image( $base . '[image]', __( 'تصویر گوی', 'jaamstore' ), (string) ( $row['image'] ?? '' ) )
					. $i->field_select(
						$base . '[style]',
						__( 'استایل رنگ گوی', 'jaamstore' ),
						(string) ( $row['style'] ?? 'orange' ),
						[
							'orange' => 'نارنجی موبایل (orange)',
							'air' => 'آبی مک‌بوک (air)',
							'graphite' => 'تیره ساعت (graphite)',
							'buds' => 'کرم هندزفری (buds)',
							'speaker' => 'اسپیکر (speaker)',
							'battery' => 'پاوربانک (battery)',
							'plug' => 'کابل و شارژر (plug)',
							'blue' => 'آبی کارکرده (blue)',
						]
					)
					. $i->field_toggle( $base . '[cord]', __( 'نمایش سیم مکمل شارژر', 'jaamstore' ), ! empty( $row['cord'] ) );
			},
			__( 'افزودن گوی', 'jaamstore' )
		);

		echo $i->subsection( __( 'ریل اول محصولات', 'jaamstore' ), self::rail_fields( $i, $p . '[rail1]', (array) $o['rail1'], 'jaam-home-rail1-manual' ) );

		$dec = isset( $o['decision'] ) && is_array( $o['decision'] ) ? $o['decision'] : [];
		$compare = isset( $dec['compare'] ) && is_array( $dec['compare'] ) ? $dec['compare'] : [];
		$price = isset( $dec['price'] ) && is_array( $dec['price'] ) ? $dec['price'] : [];
		echo $i->subsection(
			__( 'بنرهای دوگانه تصمیم‌گیری', 'jaamstore' ),
			$i->field_toggle( $p . '[decision][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $dec['enabled'] ) )
			. $i->field_text( $p . '[decision][compare][title]', __( 'عنوان کارت مقایسه', 'jaamstore' ), (string) ( $compare['title'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][text]', __( 'زیرعنوان کارت مقایسه', 'jaamstore' ), (string) ( $compare['text'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][link_text]', __( 'متن لینک مقایسه', 'jaamstore' ), (string) ( $compare['link_text'] ?? '' ) )
			. $i->field_image( $p . '[decision][compare][image1]', __( 'تصویر اول کارت مقایسه', 'jaamstore' ), (string) ( $compare['image1'] ?? '' ) )
			. $i->field_image( $p . '[decision][compare][image2]', __( 'تصویر دوم کارت مقایسه', 'jaamstore' ), (string) ( $compare['image2'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][url]', __( 'مقصد کارت مقایسه', 'jaamstore' ), (string) ( $compare['url'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][title]', __( 'عنوان کارت لیست قیمت', 'jaamstore' ), (string) ( $price['title'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][text]', __( 'زیرعنوان کارت لیست قیمت', 'jaamstore' ), (string) ( $price['text'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][link_text]', __( 'متن لینک لیست قیمت', 'jaamstore' ), (string) ( $price['link_text'] ?? '' ) )
			. $i->field_image( $p . '[decision][price][image]', __( 'تصویر کارت لیست قیمت', 'jaamstore' ), (string) ( $price['image'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][url]', __( 'مقصد کارت لیست قیمت', 'jaamstore' ), (string) ( $price['url'] ?? '' ) )
		);

		$brands = isset( $o['brands'] ) && is_array( $o['brands'] ) ? $o['brands'] : [];
		$parent_id = isset( $brands['parent_category_id'] ) ? (int) $brands['parent_category_id'] : 0;
		echo $i->subsection(
			__( 'خرید بر اساس برند', 'jaamstore' ),
			$i->field_toggle( $p . '[brands][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $brands['enabled'] ) )
			. $i->field_text( $p . '[brands][title]', __( 'عنوان بخش', 'jaamstore' ), (string) ( $brands['title'] ?? '' ) )
			. $i->field_text( $p . '[brands][url]', __( 'لینک «مشاهده همه»', 'jaamstore' ), (string) ( $brands['url'] ?? '' ) )
			. $i->field_select(
				$p . '[brands][mode]',
				__( 'حالت انتخاب برندها', 'jaamstore' ),
				(string) ( $brands['mode'] ?? 'auto' ),
				[
					'auto' => 'خودکار (زیردسته‌های دسته مادر)',
					'manual' => 'انتخاب دستی برندها',
				]
			)
			. $i->field_ajax_select( $p . '[brands][parent_category_id]', __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), 'categories', $parent_id, self::term_title( $parent_id ) )
		);
		echo $i->repeater(
			'jaam-home-brands',
			__( 'برندهای دستی', 'jaamstore' ),
			isset( $brands['items'] ) && is_array( $brands['items'] ) ? $brands['items'] : [],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[brands][items][' . $idx . ']';
				$brand_cat_id = isset( $row['category_id'] ) ? (int) $row['category_id'] : 0;
				return $i->repeater_text( $base . '[label]', __( 'عنوان برند', 'jaamstore' ), (string) ( $row['label'] ?? '' ), true )
					. $i->field_ajax_select( $base . '[category_id]', __( 'دسته ووکامرس (اختیاری؛ از نام دسته پر می‌شود)', 'jaamstore' ), 'categories', $brand_cat_id, self::term_title( $brand_cat_id ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد (خالی = لینک دسته انتخاب‌شده)', 'jaamstore' ), (string) ( $row['url'] ?? '' ) );
			},
			__( 'افزودن برند', 'jaamstore' )
		);

		echo $i->subsection( __( 'ریل دوم محصولات', 'jaamstore' ), self::rail_fields( $i, $p . '[rail2]', (array) $o['rail2'], 'jaam-home-rail2-manual' ) );

		$mag = isset( $o['magazine'] ) && is_array( $o['magazine'] ) ? $o['magazine'] : [];
		echo $i->subsection(
			__( 'تازه‌های مجله جم', 'jaamstore' ),
			$i->field_toggle( $p . '[magazine][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $mag['enabled'] ) )
			. $i->field_text( $p . '[magazine][title]', __( 'عنوان بخش', 'jaamstore' ), (string) ( $mag['title'] ?? '' ) )
			. '<div class="jaam-field-row">'
			. $i->field_text( $p . '[magazine][count]', __( 'تعداد مقاله نمایشی', 'jaamstore' ), (string) ( $mag['count'] ?? 3 ), [ 'type' => 'number', 'min' => 1, 'max' => 12 ] )
			. $i->field_ajax_select( $p . '[magazine][category_id]', __( 'دسته نوشته (خالی = همه دسته‌ها)', 'jaamstore' ), 'post_categories', isset( $mag['category_id'] ) ? (int) $mag['category_id'] : 0, self::term_title( isset( $mag['category_id'] ) ? (int) $mag['category_id'] : 0, 'category' ) )
			. '</div>'
			. $i->field_text( $p . '[magazine][url]', __( 'لینک «همه مقاله‌ها»', 'jaamstore' ), (string) ( $mag['url'] ?? '' ) )
		);

		echo $i->repeater(
			'jaam-home-benefits',
			__( 'نوار ۴ مزیت پایانی صفحه', 'jaamstore' ),
			(array) $o['benefits'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[benefits][' . $idx . ']';
				return $i->field_icon_picker( $base . '[icon]', __( 'آیکون مزیت', 'jaamstore' ), (string) ( $row['icon'] ?? '' ) )
					. $i->repeater_text( $base . '[title]', __( 'عنوان بولد', 'jaamstore' ), (string) ( $row['title'] ?? '' ), true )
					. $i->field_text( $base . '[text]', __( 'توضیح کوتاه', 'jaamstore' ), (string) ( $row['text'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک باکس', 'jaamstore' ), (string) ( $row['url'] ?? '' ) );
			},
			__( 'افزودن مزیت', 'jaamstore' )
		);

		self::close_form();
	}

	/* ---------------- تب ۵: فروشگاه ---------------- */

	private static function render_shop_tab( array $o ): void {
		self::open_form( 'shop', __( 'تنظیمات فروشگاه، نگاشت ویژگی‌ها و لیست قیمت', 'jaamstore' ), __( 'اگر ویژگی‌هایتان نام استاندارد فارسی داشته باشند (برند، حافظه داخلی، رم، رنگ) خودکار شناخته می‌شوند؛ این نگاشت فقط برای نام‌های سفارشی لازم است.', 'jaamstore' ) );
		$p = 'jaam_options[shop]';
		$i = self::instance();

		$map_options = [ '' => 'خودکار (تشخیص هوشمند فارسی)' ];
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( (array) wc_get_attribute_taxonomies() as $attr ) {
				$tax = isset( $attr->attribute_name ) ? 'pa_' . $attr->attribute_name : '';
				$label = isset( $attr->attribute_label ) ? (string) $attr->attribute_label : $tax;
				if ( '' !== $tax ) {
					$map_options[ $tax ] = $label . ' (' . $tax . ')';
				}
			}
		}
		$map = isset( $o['attribute_map'] ) && is_array( $o['attribute_map'] ) ? $o['attribute_map'] : [];
		// مقدار ذخیره‌شده نام نمایشی (نه تاکسونومی) هم باید در select دیده شود.
		foreach ( [ 'brand', 'storage', 'ram', 'color' ] as $field_name ) {
			$val = isset( $map[ $field_name ] ) ? (string) $map[ $field_name ] : '';
			if ( '' !== $val && ! isset( $map_options[ $val ] ) ) {
				$map_options[ $val ] = $val;
			}
		}

		echo $i->subsection( __( 'نگاشت ویژگی‌های ووکامرس به نقش‌های قالب', 'jaamstore' ), '' );
		echo $i->field_select( $p . '[attribute_map][brand]', __( 'ویژگی برند سازنده', 'jaamstore' ), (string) ( $map['brand'] ?? '' ), $map_options );
		echo $i->field_select( $p . '[attribute_map][storage]', __( 'ویژگی حافظه داخلی (برای فیلتر سایدبار و زیرعنوان کارت)', 'jaamstore' ), (string) ( $map['storage'] ?? '' ), $map_options );
		echo $i->field_select( $p . '[attribute_map][ram]', __( 'ویژگی حافظه رم (برای فیلتر سایدبار و زیرعنوان کارت)', 'jaamstore' ), (string) ( $map['ram'] ?? '' ), $map_options );
		echo $i->field_select( $p . '[attribute_map][color]', __( 'ویژگی رنگ‌بندی (برای دایره‌های رنگ کارت و صفحه محصول)', 'jaamstore' ), (string) ( $map['color'] ?? '' ), $map_options );

		echo $i->repeater(
			'jaam-spec-groups',
			__( 'گروه‌های مشخصات فنی صفحه محصول و جدول مقایسه', 'jaamstore' ),
			(array) $o['spec_groups'],
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[spec_groups][' . $idx . ']';
				$keys_text = '';
				if ( isset( $row['keys_text'] ) ) {
					$keys_text = (string) $row['keys_text'];
				} elseif ( isset( $row['keys'] ) && is_array( $row['keys'] ) ) {
					$keys_text = implode( "\n", $row['keys'] );
				}
				return $i->repeater_text( $base . '[name]', __( 'عنوان گروه', 'jaamstore' ), (string) ( $row['name'] ?? '' ), true )
					. $i->field_textarea( $base . '[keys_text]', __( 'کلیدهای ویژگی این گروه (هر خط یک ویژگی)', 'jaamstore' ), $keys_text );
			},
			__( 'افزودن گروه مشخصات', 'jaamstore' )
		);
		echo '<p class="description">' . esc_html__( 'هر ویژگی جدیدی که بسازید و در هیچ گروهی نباشد، خودکار در گروه «سایر مشخصات» نمایش داده می‌شود و هرگز گم نمی‌شود.', 'jaamstore' ) . '</p>';

		$daily = isset( $o['daily_price'] ) && is_array( $o['daily_price'] ) ? $o['daily_price'] : [];
		$daily_cat = isset( $daily['category_id'] ) ? (int) $daily['category_id'] : 0;
		echo $i->subsection(
			__( 'لیست قیمت روز (/daily-price)', 'jaamstore' ),
			$i->field_ajax_select( $p . '[daily_price][category_id]', __( 'دسته‌بندی پیش‌فرض لیست قیمت', 'jaamstore' ), 'categories', $daily_cat, self::term_title( $daily_cat ) )
			. $i->field_text( $p . '[daily_price][per_page]', __( 'تعداد ردیف در هر صفحه', 'jaamstore' ), (string) ( $daily['per_page'] ?? 100 ), [ 'type' => 'number', 'min' => 1, 'max' => 500 ] )
			. $i->field_text( $p . '[daily_price][banner_text]', __( 'متن بنر بالای جدول', 'jaamstore' ), (string) ( $daily['banner_text'] ?? '' ) )
		);

		self::close_form();
	}

	/* ---------------- تب ۶: سفارش‌ها ---------------- */

	private static function render_orders_tab( array $o ): void {
		self::open_form( 'orders', __( 'تنظیمات سبد خرید، ثبت سفارش و پیگیری', 'jaamstore' ), __( 'حالت پیش‌فرض دقیقاً مثل رفرنس است: ثبت درخواست بدون پرداخت آنلاین با کد پیگیری JM… و ثبت سفارش واقعی در ووکامرس با وضعیت «در انتظار تماس و تأیید».', 'jaamstore' ) );
		$p = 'jaam_options[orders]';
		$i = self::instance();
		echo $i->field_select(
			$p . '[mode]',
			__( 'حالت عملکرد سفارش در سایت', 'jaamstore' ),
			(string) $o['mode'],
			[
				'request' => 'ثبت درخواست سفارش استعلامی (بدون درگاه، کد پیگیری JM…)',
				'online' => 'پرداخت آنلاین با درگاه‌های ووکامرس',
			]
		);
		echo $i->field_text( $p . '[buy_box_note]', __( 'متن راهنمای باکس خرید محصول', 'jaamstore' ), (string) $o['buy_box_note'] );
		echo $i->field_text( $p . '[shipping_note]', __( 'متن هزینه / شیوه ارسال', 'jaamstore' ), (string) $o['shipping_note'] );
		echo $i->field_textarea( $p . '[checkout_notice_text]', __( 'متن هشدار بالای فرم ثبت سفارش', 'jaamstore' ), (string) $o['checkout_notice_text'] );
		echo $i->field_textarea( $p . '[success_message]', __( 'پیام موفقیت ثبت سفارش', 'jaamstore' ), (string) $o['success_message'] );
		self::close_form();
	}

	/* ---------------- تب ۷: ابزارها ---------------- */

	private static function render_tools_tab(): void {
		$i = self::instance();
		?>
		<div class="jaam-tab-panel" id="jaam-tab-tools" role="tabpanel">
			<h2><?php esc_html_e( 'ابزارهای سیستم و پشتیبان‌گیری', 'jaamstore' ); ?></h2>
			<p class="jaam-tab-desc"><?php esc_html_e( 'ساخت برگه‌های سیستمی خالی (بدون هیچ محصول یا مقاله تستی)، بازسازی ایندکس جستجوی فارسی و برون‌بری/درون‌ریزی تنظیمات قالب.', 'jaamstore' ); ?></p>

			<div class="jaam-field-row">
				<div class="jaam-field">
					<span class="jaam-field-label"><?php esc_html_e( 'برگه‌های سیستمی قالب', 'jaamstore' ); ?></span>
					<button type="button" class="button jaam-primary" id="jaam-create-system-pages"><?php esc_html_e( 'ساخت برگه‌های سیستمی خالی', 'jaamstore' ); ?></button>
					<p class="description"><?php esc_html_e( 'برگه‌های فروشگاه، دسته‌بندی‌ها، قیمت، مقایسه، سبد، سفارش، پیگیری، حساب، مجله و خدمات را (اگر نیستند) با قالب درست می‌سازد.', 'jaamstore' ); ?></p>
				</div>
				<div class="jaam-field">
					<span class="jaam-field-label"><?php esc_html_e( 'ایندکس جستجوی فارسی', 'jaamstore' ); ?></span>
					<button type="button" class="button" id="jaam-rebuild-index"><?php esc_html_e( 'بازسازی ایندکس همه محصولات', 'jaamstore' ); ?></button>
					<p class="description"><?php esc_html_e( 'بعد از تغییر نگاشت ویژگی‌ها در تب ۵ اجرا کنید تا فیلترها و جستجو با نگاشت جدید همگام شوند.', 'jaamstore' ); ?></p>
				</div>
			</div>

			<?php
			echo $i->subsection(
				__( 'پشتیبان‌گیری تنظیمات (JSON)', 'jaamstore' ),
				'<div class="jaam-field"><label for="jaam-options-json">' . esc_html__( 'خروجی فعلی تنظیمات / برای درون‌ریزی اینجا بچسبانید', 'jaamstore' ) . '</label>'
				. '<textarea id="jaam-options-json" dir="ltr" style="text-align:left;min-height:180px">' . esc_textarea( OptionsSchema::export_json() ) . '</textarea></div>'
				. '<div class="jaam-image-actions">'
				. '<button type="button" class="button" id="jaam-export-options">' . esc_html__( 'دانلود فایل JSON', 'jaamstore' ) . '</button>'
				. '<label class="button" for="jaam-import-file">' . esc_html__( 'انتخاب فایل درون‌ریزی', 'jaamstore' ) . '</label>'
				. '<input type="file" id="jaam-import-file" accept="application/json,.json" hidden>'
				. '<button type="button" class="button jaam-primary" id="jaam-import-options">' . esc_html__( 'درون‌ریزی و ذخیره', 'jaamstore' ) . '</button>'
				. '</div>'
				. '<span class="jaam-form-status" role="status" aria-live="polite"></span>'
			);
			?>
		</div>
		<?php
	}

	private static function instance(): OptionsPage {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self();
		}
		return $instance;
	}
}
