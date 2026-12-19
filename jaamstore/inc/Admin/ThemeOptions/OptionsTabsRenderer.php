<?php
/**
 * رندر تب‌های پنل تنظیمات قالب جم‌استور (trait مصرف‌شده در OptionsPage).
 *
 * تفکیک‌شده از OptionsPage برای نگهداری بهتر؛ منطق و خروجی دقیقاً همان قبلی است
 * و متدها با self::instance() به فیلدهای OptionsPage دسترسی دارند.
 *
 * همهٔ echoهای این trait خروجی متدهای FieldRenderer/OptionsPage هستند که
 * escape کامل را داخل خودشان انجام می‌دهند (esc_html/esc_attr/esc_url/
 * esc_textarea/cast عددی) و بدنه‌های عبوری (repeater/subsection) فقط از
 * همین متدها ساخته می‌شوند؛ بدنهٔ همهٔ متدهای فیلد ممیزی شده است. sniff
 * زنجیرهٔ self::instance()->method() را نمی‌شناسد، پس هر echo یک
 * phpcs:ignore خطی دارد.
 *
 * @package JaamStore
 *
 * @subpackage Admin\ThemeOptions
 */

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

/**
 * Options tabs renderer.
 */
trait OptionsTabsRenderer {
	/**
	 * Render general tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_general_tab( array $o ): void {
		self::open_form( 'general', __( 'هویت برند و تنظیمات عمومی', 'jaamstore' ), __( 'لوگو، فاوآیکون، متن فوتر و یادداشت زیر کاتالوگ. اگر لوگویی آپلود نکنید، نشان چندضلعی زردرنگ پیش‌فرض جم استور نمایش داده می‌شود.', 'jaamstore' ) );
		$p = 'jaam_options[general]';
		echo self::instance()->field_text( $p . '[brand_name]', __( 'نام برند کنار لوگو', 'jaamstore' ), self::safe_str( $o['brand_name'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_image( $p . '[logo_url]', __( 'لوگوی سایت', 'jaamstore' ), self::safe_str( $o['logo_url'] ?? '' ), __( 'تصویر یا SVG دلخواه از رسانه وردپرس یا گالری استودیویی؛ خالی یعنی لوگوی پیش‌فرض برداری قالب.', 'jaamstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_image( $p . '[favicon_url]', __( 'فاوآیکون (Favicon)', 'jaamstore' ), self::safe_str( $o['favicon_url'] ?? '' ), __( 'خالی یعنی فاوآیکون الماس پیش‌فرض قالب.', 'jaamstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_textarea( $p . '[footer_about]', __( 'متن «درباره فروشگاه» در ستون اول فوتر', 'jaamstore' ), self::safe_str( $o['footer_about'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_text( $p . '[copyright_text]', __( 'متن کپی‌رایت پایین فوتر', 'jaamstore' ), self::safe_str( $o['copyright_text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_toggle( $p . '[back_to_top]', __( 'نمایش دکمه «بازگشت به بالا» در فوتر', 'jaamstore' ), ! empty( $o['back_to_top'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_toggle( $p . '[catalog_note_enabled]', __( 'نمایش یادداشت زیر کاتالوگ (زیر ریل محصولات)', 'jaamstore' ), ! empty( $o['catalog_note_enabled'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo self::instance()->field_text( $p . '[catalog_note_text]', __( 'متن یادداشت زیر کاتالوگ', 'jaamstore' ), self::safe_str( $o['catalog_note_text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		self::close_form();
	}

	/* ---------------- تب ۲: تماس ---------------- */

	/**
	 * Render contact tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_contact_tab( array $o ): void {
		self::open_form( 'contact', __( 'اطلاعات تماس، مشاوره و شبکه‌های اجتماعی', 'jaamstore' ), __( 'این اطلاعات در نوار منو، باکس خرید محصول، سبد خرید، دراور موبایل، فوتر و صفحه «ارتباط با ما» نمایش داده می‌شود.', 'jaamstore' ) );
		$p = 'jaam_options[contact]';
		$i = self::instance();
		echo $i->field_text( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[mobile]',
			__( 'شماره موبایل مشاوره خرید', 'jaamstore' ),
			self::safe_str( $o['mobile'] ?? '' ),
			array(
				'type' => 'tel',
				'dir'  => 'ltr',
			)
		);
		echo $i->field_text( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[phone]',
			__( 'شماره تلفن ثابت دفتر فروش', 'jaamstore' ),
			self::safe_str( $o['phone'] ?? '' ),
			array(
				'type' => 'tel',
				'dir'  => 'ltr',
			)
		);
		echo $i->field_text( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[email]',
			__( 'آدرس ایمیل فروشگاه', 'jaamstore' ),
			self::safe_str( $o['email'] ?? '' ),
			array(
				'type' => 'email',
				'dir'  => 'ltr',
			)
		);
		echo $i->field_textarea( $p . '[address]', __( 'نشانی فیزیکی فروشگاه', 'jaamstore' ), self::safe_str( $o['address'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_text( $p . '[postal_code]', __( 'کد پستی', 'jaamstore' ), self::safe_str( $o['postal_code'] ?? '' ), array( 'dir' => 'ltr' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_text( $p . '[maps_url]', __( 'لینک مسیریابی (Google Maps)', 'jaamstore' ), self::safe_str( $o['maps_url'] ?? '' ), array( 'type' => 'url' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			__( 'شبکه‌های اجتماعی', 'jaamstore' ),
			$i->field_text( $p . '[social_instagram]', __( 'اینستاگرام', 'jaamstore' ), self::safe_str( $o['social_instagram'] ?? '' ), array( 'type' => 'url' ) )
			. $i->field_text( $p . '[social_telegram]', __( 'تلگرام', 'jaamstore' ), self::safe_str( $o['social_telegram'] ?? '' ), array( 'type' => 'url' ) )
			. $i->field_text( $p . '[social_whatsapp]', __( 'واتساپ', 'jaamstore' ), self::safe_str( $o['social_whatsapp'] ?? '' ), array( 'type' => 'url' ) )
			. $i->field_text( $p . '[social_eita]', __( 'ایتا', 'jaamstore' ), self::safe_str( $o['social_eita'] ?? '' ), array( 'type' => 'url' ) )
			. $i->field_text( $p . '[social_rubika]', __( 'روبیکا', 'jaamstore' ), self::safe_str( $o['social_rubika'] ?? '' ), array( 'type' => 'url' ) )
		);
		self::close_form();
	}

	/* ---------------- تب ۳: هدر و مگامنو ---------------- */

	/**
	 * Render header tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_header_tab( array $o ): void {
		self::open_form( 'header', __( 'هدر، جستجوی زنده و مگامنو ساز کلاسیک', 'jaamstore' ), __( 'گروه‌ها را به دسته‌بندی‌های واقعی خودتان وصل کنید: در حالت خودکار، زیردسته‌های دسته مادر انتخاب‌شده در ستون‌ها چیده می‌شوند؛ در حالت دستی ستون‌ها و لینک‌ها را خودتان می‌چینید.', 'jaamstore' ) );
		$p = 'jaam_options[header]';
		$i = self::instance();

		echo $i->field_text( $p . '[search_placeholder]', __( 'متن راهنمای باکس جستجوی هدر', 'jaamstore' ), self::safe_str( $o['search_placeholder'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-search-suggestions',
			__( 'جستجوهای پیشنهادی (کپسول‌های زیر باکس جستجو)', 'jaamstore' ),
			(array) ( $o['search_suggestions'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[search_suggestions][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان کپسول', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[query]', __( 'عبارت جستجو', 'jaamstore' ), self::safe_str( $row['query'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد (خالی = جستجوی عبارت)', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) );
			},
			__( 'افزودن پیشنهاد', 'jaamstore' )
		);

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-desktop-bar',
			__( 'آیتم‌های نوار منوی دسکتاپ', 'jaamstore' ),
			(array) ( $o['desktop_bar_items'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[desktop_bar_items][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) )
					. $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $row['enabled'] ) );
			},
			__( 'افزودن آیتم منو', 'jaamstore' ),
			array( 'enabled' => 1 )
		);

		echo $i->subsection( __( 'مگامنو ساز کلاسیک', 'jaamstore' ), '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-megamenu-groups',
			__( 'گروه‌های مگامنو', 'jaamstore' ),
			(array) ( $o['megamenu'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base    = $p . '[megamenu][' . $idx . ']';
				$promo   = isset( $row['promo'] ) && is_array( $row['promo'] ) ? $row['promo'] : array();
				$auto_id = isset( $row['auto_category_id'] ) ? (int) $row['auto_category_id'] : 0;

				$html  = $i->field_toggle( $base . '[enabled]', __( 'نمایش این گروه در مگامنو و دراور موبایل', 'jaamstore' ), ! empty( $row['enabled'] ) );
				$html .= $i->repeater_text( $base . '[title]', __( 'عنوان گروه', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ), true );
				$html .= $i->field_icon_picker( $base . '[icon]', __( 'آیکون گروه', 'jaamstore' ), self::safe_str( $row['icon'] ?? '' ) );
				$html .= $i->field_text( $base . '[href]', __( 'لینک «مشاهده همه» بالای پنل (خالی = خودکار از دسته)', 'jaamstore' ), self::safe_str( $row['href'] ?? '' ) );
				$html .= $i->field_select(
					$base . '[mode]',
					__( 'حالت تولید ستون‌ها', 'jaamstore' ),
					self::safe_str( $row['mode'] ?? 'auto' ),
					array(
						'auto'   => 'خودکار هوشمند (زیردسته‌های دسته مادر)',
						'manual' => 'چیدمان دستی کلاسیک',
					)
				);
				$html .= $i->field_ajax_select( $base . '[auto_category_id]', __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), 'categories', $auto_id, self::term_title( $auto_id ) );

				$html .= $i->repeater(
					'jaam-megamenu-cols-' . $idx,
					__( 'ستون‌های دستی مگامنو', 'jaamstore' ),
					isset( $row['columns'] ) && is_array( $row['columns'] ) ? $row['columns'] : array(),
					static function ( string $cidx, array $column ) use ( $i, $base ): string {
						$cbase = $base . '[columns][' . $cidx . ']';
						$col   = $i->repeater_text( $cbase . '[title]', __( 'عنوان ستون', 'jaamstore' ), self::safe_str( $column['title'] ?? '' ), true );
						$col  .= $i->repeater(
							'jaam-megamenu-links-' . $cidx,
							__( 'لینک‌های ستون', 'jaamstore' ),
							isset( $column['links'] ) && is_array( $column['links'] ) ? $column['links'] : array(),
							static function ( string $lidx, array $link_row ) use ( $i, $cbase ): string {
								$lbase = $cbase . '[links][' . $lidx . ']';
								return $i->repeater_text( $lbase . '[label]', __( 'عنوان لینک', 'jaamstore' ), self::safe_str( $link_row['label'] ?? '' ), true )
									. $i->field_text( $lbase . '[url]', __( 'مقصد (دسته، برگه یا فیلتردار مثل ?min=50000000)', 'jaamstore' ), self::safe_str( $link_row['url'] ?? '' ) );
							},
							__( 'افزودن لینک', 'jaamstore' ),
							array(),
							true
						);
						return $col;
					},
					__( 'افزودن ستون', 'jaamstore' ),
					array(),
					true
				);

				$html .= '<div class="jaam-subsection"><h3>' . esc_html__( 'کارت پرومو تصویری سمت چپ مگامنو', 'jaamstore' ) . '</h3>';
				$html .= $i->field_text( $base . '[promo][label]', __( 'برچسب بالای کارت', 'jaamstore' ), self::safe_str( $promo['label'] ?? '' ) );
				$html .= $i->field_text( $base . '[promo][title]', __( 'عنوان بولد کارت', 'jaamstore' ), self::safe_str( $promo['title'] ?? '' ) );
				$html .= $i->field_image( $base . '[promo][image]', __( 'تصویر کارت پرومو', 'jaamstore' ), self::safe_str( $promo['image'] ?? '' ) );
				$html .= $i->field_select(
					$base . '[promo][style]',
					__( 'استایل رنگ پس‌زمینه کارت', 'jaamstore' ),
					self::safe_str( $promo['style'] ?? 'promo-phones' ),
					array(
						'promo-phones'  => 'promo-phones (گوشی)',
						'promo-gear'    => 'promo-gear (لوازم جانبی)',
						'promo-mac'     => 'promo-mac (مک‌بوک)',
						'promo-used'    => 'promo-used (کارکرده)',
						'promo-journal' => 'promo-journal (مجله)',
					)
				);
				$html .= $i->field_text( $base . '[promo][href]', __( 'لینک مقصد کارت', 'jaamstore' ), self::safe_str( $promo['href'] ?? '' ) );
				$html .= '</div>';

				return $html;
			},
			__( 'افزودن گروه مگامنو', 'jaamstore' ),
			array( 'enabled' => 1 )
		);

		self::close_form();
	}

	/* ---------------- تب ۴: صفحه اصلی ---------------- */

	/**
	 * Rail fields.
	 *
	 * @param mixed        $i Value.
	 * @param string       $base Base.
	 * @param array<mixed> $rail Rail.
	 * @param string       $repeater_id Repeater id.
	 *
	 * @return string
	 */
	private static function rail_fields( $i, string $base, array $rail, string $repeater_id ): string {
		$html   = $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $rail['enabled'] ) );
		$html  .= $i->repeater_text( $base . '[title]', __( 'عنوان ریل', 'jaamstore' ), self::safe_str( $rail['title'] ?? '' ), true );
		$html  .= $i->field_icon_picker( $base . '[icon]', __( 'آیکون کنار عنوان', 'jaamstore' ), self::safe_str( $rail['icon'] ?? '' ) );
		$html  .= $i->field_text( $base . '[url]', __( 'لینک «مشاهده همه»', 'jaamstore' ), self::safe_str( $rail['url'] ?? '' ) );
		$html  .= '<div class="jaam-field-row">';
		$html  .= $i->field_text(
			$base . '[count]',
			__( 'تعداد محصول', 'jaamstore' ),
			self::safe_str( $rail['count'] ?? 12 ),
			array(
				'type' => 'number',
				'min'  => 1,
				'max'  => 50,
			)
		);
		$html  .= $i->field_select(
			$base . '[source]',
			__( 'منبع محصولات', 'jaamstore' ),
			self::safe_str( $rail['source'] ?? 'featured' ),
			array(
				'manual'          => 'انتخاب دستی محصول‌ها',
				'featured'        => 'محصولات ویژه ووکامرس (ستاره‌دار)',
				'sale'            => 'محصولات دارای تخفیف',
				'latest_category' => 'جدیدترین محصولات یک دسته‌بندی',
			)
		);
		$html  .= '</div>';
		$cat_id = isset( $rail['category_id'] ) && is_scalar( $rail['category_id'] ) ? (int) $rail['category_id'] : 0;
		$html  .= $i->field_ajax_select( $base . '[category_id]', __( 'دسته‌بندی (برای حالت جدیدترین‌های دسته)', 'jaamstore' ), 'categories', $cat_id, self::term_title( $cat_id ) );

		$manual_rows = array();
		foreach ( (array) ( $rail['manual_ids'] ?? array() ) as $pid ) {
			$manual_rows[] = array( 'product_id' => is_scalar( $pid ) ? (int) $pid : 0 );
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

	/**
	 * Render homepage tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_homepage_tab( array $o ): void {
		self::open_form( 'homepage', __( 'صفحه اصلی ساز کلاسیک', 'jaamstore' ), __( 'هر ۸ بخش صفحه اصلی از همین‌جا مدیریت می‌شود؛ ترتیب بخش‌ها را با درگ‌کردن عنوان‌ها عوض کنید.', 'jaamstore' ) );
		$p = 'jaam_options[homepage]';
		$i = self::instance();

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-home-sections-order',
			__( 'ترتیب و فعال‌سازی بخش‌های صفحه اصلی', 'jaamstore' ),
			(array) ( $o['sections_order'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[sections_order][' . $idx . ']';
				return $i->field_text( $base . '[key]', __( 'کلید بخش', 'jaamstore' ), self::safe_str( $row['key'] ?? '' ), array( 'readonly' => 'readonly' ) )
					. $i->repeater_text( $base . '[label]', __( 'عنوان بخش', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_toggle( $base . '[enabled]', __( 'فعال', 'jaamstore' ), ! empty( $row['enabled'] ) );
			},
			__( 'افزودن بخش', 'jaamstore' ),
			array( 'enabled' => 1 )
		);

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-home-slides',
			__( 'اسلایدر اصلی هیرو', 'jaamstore' ),
			(array) ( $o['slides'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[slides][' . $idx . ']';
				return $i->repeater_text( $base . '[title]', __( 'عنوان اسلاید', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ), true )
					. $i->field_text( $base . '[subtitle]', __( 'زیرعنوان', 'jaamstore' ), self::safe_str( $row['subtitle'] ?? '' ) )
					. $i->field_text( $base . '[button_text]', __( 'متن دکمه', 'jaamstore' ), self::safe_str( $row['button_text'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) )
					. $i->field_icon_picker( $base . '[icon]', __( 'آیکون بالای تیتر', 'jaamstore' ), self::safe_str( $row['icon'] ?? '' ) )
					. $i->field_image( $base . '[image]', __( 'تصویر پس‌زمینه اسلاید', 'jaamstore' ), self::safe_str( $row['image'] ?? '' ) )
					. $i->field_text( $base . '[background]', __( 'رنگ پس‌زمینه اسلاید (hex، اختیاری)', 'jaamstore' ), self::safe_str( $row['background'] ?? '' ) )
					. $i->field_text( $base . '[alt]', __( 'متن جایگزین تصویر', 'jaamstore' ), self::safe_str( $row['alt'] ?? '' ) );
			},
			__( 'افزودن اسلاید', 'jaamstore' )
		);

		$side          = isset( $o['side_banners'] ) && is_array( $o['side_banners'] ) ? $o['side_banners'] : array();
		$banner_fields = static function ( string $which, string $heading ) use ( $i, $p, $side ): string {
			$row          = isset( $side[ $which ] ) && is_array( $side[ $which ] ) ? $side[ $which ] : array();
			$base         = $p . '[side_banners][' . $which . ']';
			return '<div class="jaam-subsection"><h3>' . esc_html( $heading ) . '</h3>'
				. $i->field_text( $base . '[title]', __( 'عنوان دسکتاپ', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ) )
				. $i->field_text( $base . '[mobile_label]', __( 'برچسب کوتاه موبایل', 'jaamstore' ), self::safe_str( $row['mobile_label'] ?? '' ) )
				. $i->field_image( $base . '[image]', __( 'تصویر بنر', 'jaamstore' ), self::safe_str( $row['image'] ?? '' ) )
				. $i->field_text( $base . '[background]', __( 'رنگ پس‌زمینه (hex، اختیاری)', 'jaamstore' ), self::safe_str( $row['background'] ?? '' ) )
				. $i->field_text( $base . '[url]', __( 'لینک مقصد', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) )
				. '</div>';
		};
		echo $banner_fields( 'top', __( 'بنر تبلیغاتی بالایی کنار اسلایدر', 'jaamstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $banner_fields( 'bottom', __( 'بنر تبلیغاتی پایینی کنار اسلایدر', 'jaamstore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).

		$cat_row = isset( $o['category_row'] ) && is_array( $o['category_row'] ) ? $o['category_row'] : array();
		echo $i->subsection( __( 'ردیف گوی‌های دسته‌بندی سریع', 'jaamstore' ), '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_toggle( $p . '[category_row][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $cat_row['enabled'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_select( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[category_row][mode]',
			__( 'حالت گوی‌ها', 'jaamstore' ),
			self::safe_str( $cat_row['mode'] ?? 'auto' ),
			array(
				'auto'   => 'خودکار (دسته‌های تیک‌خورده در متاباکس دسته)',
				'manual' => 'چیدمان دستی گوی‌ها',
			),
			__( 'در حالت خودکار، دسته‌هایی نمایش داده می‌شوند که در صفحه ویرایش دسته، تیک «نمایش در گوی‌های صفحه اصلی» خورده باشد.', 'jaamstore' )
		);
		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-home-catrow',
			__( 'گوی‌های دستی', 'jaamstore' ),
			isset( $cat_row['items'] ) && is_array( $cat_row['items'] ) ? $cat_row['items'] : array(),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[category_row][items][' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان گوی', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[url]', __( 'لینک / دسته مقصد', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) )
					. $i->field_image( $base . '[image]', __( 'تصویر گوی', 'jaamstore' ), self::safe_str( $row['image'] ?? '' ) )
					. $i->field_select(
						$base . '[style]',
						__( 'استایل رنگ گوی', 'jaamstore' ),
						self::safe_str( $row['style'] ?? 'orange' ),
						array(
							'orange'   => 'نارنجی موبایل (orange)',
							'air'      => 'آبی مک‌بوک (air)',
							'graphite' => 'تیره ساعت (graphite)',
							'buds'     => 'کرم هندزفری (buds)',
							'speaker'  => 'اسپیکر (speaker)',
							'battery'  => 'پاوربانک (battery)',
							'plug'     => 'کابل و شارژر (plug)',
							'blue'     => 'آبی کارکرده (blue)',
						)
					)
					. $i->field_toggle( $base . '[cord]', __( 'نمایش سیم مکمل شارژر', 'jaamstore' ), ! empty( $row['cord'] ) );
			},
			__( 'افزودن گوی', 'jaamstore' )
		);

		echo $i->subsection( __( 'ریل اول محصولات', 'jaamstore' ), self::rail_fields( $i, $p . '[rail1]', (array) ( $o['rail1'] ?? array() ), 'jaam-home-rail1-manual' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).

		$dec     = isset( $o['decision'] ) && is_array( $o['decision'] ) ? $o['decision'] : array();
		$compare = isset( $dec['compare'] ) && is_array( $dec['compare'] ) ? $dec['compare'] : array();
		$price   = isset( $dec['price'] ) && is_array( $dec['price'] ) ? $dec['price'] : array();
		echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			__( 'بنرهای دوگانه تصمیم‌گیری', 'jaamstore' ),
			$i->field_toggle( $p . '[decision][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $dec['enabled'] ) )
			. $i->field_text( $p . '[decision][compare][title]', __( 'عنوان کارت مقایسه', 'jaamstore' ), self::safe_str( $compare['title'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][text]', __( 'زیرعنوان کارت مقایسه', 'jaamstore' ), self::safe_str( $compare['text'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][link_text]', __( 'متن لینک مقایسه', 'jaamstore' ), self::safe_str( $compare['link_text'] ?? '' ) )
			. $i->field_image( $p . '[decision][compare][image1]', __( 'تصویر اول کارت مقایسه', 'jaamstore' ), self::safe_str( $compare['image1'] ?? '' ) )
			. $i->field_image( $p . '[decision][compare][image2]', __( 'تصویر دوم کارت مقایسه', 'jaamstore' ), self::safe_str( $compare['image2'] ?? '' ) )
			. $i->field_text( $p . '[decision][compare][url]', __( 'مقصد کارت مقایسه', 'jaamstore' ), self::safe_str( $compare['url'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][title]', __( 'عنوان کارت لیست قیمت', 'jaamstore' ), self::safe_str( $price['title'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][text]', __( 'زیرعنوان کارت لیست قیمت', 'jaamstore' ), self::safe_str( $price['text'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][link_text]', __( 'متن لینک لیست قیمت', 'jaamstore' ), self::safe_str( $price['link_text'] ?? '' ) )
			. $i->field_image( $p . '[decision][price][image]', __( 'تصویر کارت لیست قیمت', 'jaamstore' ), self::safe_str( $price['image'] ?? '' ) )
			. $i->field_text( $p . '[decision][price][url]', __( 'مقصد کارت لیست قیمت', 'jaamstore' ), self::safe_str( $price['url'] ?? '' ) )
		);

		$brands    = isset( $o['brands'] ) && is_array( $o['brands'] ) ? $o['brands'] : array();
		$parent_id = isset( $brands['parent_category_id'] ) ? (int) $brands['parent_category_id'] : 0;
		echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			__( 'خرید بر اساس برند', 'jaamstore' ),
			$i->field_toggle( $p . '[brands][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $brands['enabled'] ) )
			. $i->field_text( $p . '[brands][title]', __( 'عنوان بخش', 'jaamstore' ), self::safe_str( $brands['title'] ?? '' ) )
			. $i->field_text( $p . '[brands][url]', __( 'لینک «مشاهده همه»', 'jaamstore' ), self::safe_str( $brands['url'] ?? '' ) )
			. $i->field_select(
				$p . '[brands][mode]',
				__( 'حالت انتخاب برندها', 'jaamstore' ),
				self::safe_str( $brands['mode'] ?? 'auto' ),
				array(
					'auto'   => 'خودکار (زیردسته‌های دسته مادر)',
					'manual' => 'انتخاب دستی برندها',
				)
			)
			. $i->field_ajax_select( $p . '[brands][parent_category_id]', __( 'دسته مادر (حالت خودکار)', 'jaamstore' ), 'categories', $parent_id, self::term_title( $parent_id ) )
		);
		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-home-brands',
			__( 'برندهای دستی', 'jaamstore' ),
			isset( $brands['items'] ) && is_array( $brands['items'] ) ? $brands['items'] : array(),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base         = $p . '[brands][items][' . $idx . ']';
				$brand_cat_id = isset( $row['category_id'] ) ? (int) $row['category_id'] : 0;
				return $i->repeater_text( $base . '[label]', __( 'عنوان برند', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_ajax_select( $base . '[category_id]', __( 'دسته ووکامرس (اختیاری؛ از نام دسته پر می‌شود)', 'jaamstore' ), 'categories', $brand_cat_id, self::term_title( $brand_cat_id ) )
					. $i->field_text( $base . '[url]', __( 'لینک مقصد (خالی = لینک دسته انتخاب‌شده)', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) );
			},
			__( 'افزودن برند', 'jaamstore' )
		);

		echo $i->subsection( __( 'ریل دوم محصولات', 'jaamstore' ), self::rail_fields( $i, $p . '[rail2]', (array) ( $o['rail2'] ?? array() ), 'jaam-home-rail2-manual' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).

		$mag = isset( $o['magazine'] ) && is_array( $o['magazine'] ) ? $o['magazine'] : array();
		echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			__( 'تازه‌های مجله جم', 'jaamstore' ),
			$i->field_toggle( $p . '[magazine][enabled]', __( 'فعال', 'jaamstore' ), ! empty( $mag['enabled'] ) )
			. $i->field_text( $p . '[magazine][title]', __( 'عنوان بخش', 'jaamstore' ), self::safe_str( $mag['title'] ?? '' ) )
			. '<div class="jaam-field-row">'
			. $i->field_text(
				$p . '[magazine][count]',
				__( 'تعداد مقاله نمایشی', 'jaamstore' ),
				self::safe_str( $mag['count'] ?? 3 ),
				array(
					'type' => 'number',
					'min'  => 1,
					'max'  => 12,
				)
			)
			. $i->field_ajax_select( $p . '[magazine][category_id]', __( 'دسته نوشته (خالی = همه دسته‌ها)', 'jaamstore' ), 'post_categories', isset( $mag['category_id'] ) ? (int) $mag['category_id'] : 0, self::term_title( isset( $mag['category_id'] ) ? (int) $mag['category_id'] : 0, 'category' ) )
			. '</div>'
			. $i->field_text( $p . '[magazine][url]', __( 'لینک «همه مقاله‌ها»', 'jaamstore' ), self::safe_str( $mag['url'] ?? '' ) )
		);

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-home-benefits',
			__( 'نوار ۴ مزیت پایانی صفحه', 'jaamstore' ),
			(array) ( $o['benefits'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base = $p . '[benefits][' . $idx . ']';
				return $i->field_icon_picker( $base . '[icon]', __( 'آیکون مزیت', 'jaamstore' ), self::safe_str( $row['icon'] ?? '' ) )
					. $i->repeater_text( $base . '[title]', __( 'عنوان بولد', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ), true )
					. $i->field_text( $base . '[text]', __( 'توضیح کوتاه', 'jaamstore' ), self::safe_str( $row['text'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک باکس', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) );
			},
			__( 'افزودن مزیت', 'jaamstore' )
		);

		self::close_form();
	}

	/* ---------------- تب ۵: فروشگاه ---------------- */

	/**
	 * Render shop tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_shop_tab( array $o ): void {
		self::open_form( 'shop', __( 'تنظیمات فروشگاه، نگاشت ویژگی‌ها و لیست قیمت', 'jaamstore' ), __( 'اگر ویژگی‌هایتان نام استاندارد فارسی داشته باشند (برند، حافظه داخلی، رم، رنگ) خودکار شناخته می‌شوند؛ این نگاشت فقط برای نام‌های سفارشی لازم است.', 'jaamstore' ) );
		$p = 'jaam_options[shop]';
		$i = self::instance();

		$map_options = array( '' => 'خودکار (تشخیص هوشمند فارسی)' );
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( (array) wc_get_attribute_taxonomies() as $attr ) {
				$tax   = isset( $attr->attribute_name ) ? 'pa_' . $attr->attribute_name : '';
				$label = isset( $attr->attribute_label ) ? (string) $attr->attribute_label : $tax;
				if ( '' !== $tax ) {
					$map_options[ $tax ] = $label . ' (' . $tax . ')';
				}
			}
		}
		$map = isset( $o['attribute_map'] ) && is_array( $o['attribute_map'] ) ? $o['attribute_map'] : array();
		// مقدار ذخیره‌شده نام نمایشی (نه تاکسونومی) هم باید در select دیده شود.
		foreach ( array( 'brand', 'storage', 'ram', 'color' ) as $field_name ) {
			$val = isset( $map[ $field_name ] ) ? self::safe_str( $map[ $field_name ] ?? '' ) : '';
			if ( '' !== $val && ! isset( $map_options[ $val ] ) ) {
				$map_options[ $val ] = $val;
			}
		}

		echo $i->subsection( __( 'نگاشت ویژگی‌های ووکامرس به نقش‌های قالب', 'jaamstore' ), '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_select( $p . '[attribute_map][brand]', __( 'ویژگی برند سازنده', 'jaamstore' ), self::safe_str( $map['brand'] ?? '' ), $map_options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_select( $p . '[attribute_map][storage]', __( 'ویژگی حافظه داخلی (برای فیلتر سایدبار و زیرعنوان کارت)', 'jaamstore' ), self::safe_str( $map['storage'] ?? '' ), $map_options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_select( $p . '[attribute_map][ram]', __( 'ویژگی حافظه رم (برای فیلتر سایدبار و زیرعنوان کارت)', 'jaamstore' ), self::safe_str( $map['ram'] ?? '' ), $map_options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_select( $p . '[attribute_map][color]', __( 'ویژگی رنگ‌بندی (برای دایره‌های رنگ کارت و صفحه محصول)', 'jaamstore' ), self::safe_str( $map['color'] ?? '' ), $map_options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).

		echo $i->repeater( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			'jaam-spec-groups',
			__( 'گروه‌های مشخصات فنی صفحه محصول و جدول مقایسه', 'jaamstore' ),
			(array) ( $o['spec_groups'] ?? array() ),
			static function ( string $idx, array $row ) use ( $i, $p ): string {
				$base      = $p . '[spec_groups][' . $idx . ']';
				$keys_text = '';
				if ( isset( $row['keys_text'] ) ) {
					$keys_text = self::safe_str( $row['keys_text'] );
				} elseif ( isset( $row['keys'] ) && is_array( $row['keys'] ) ) {
					$keys_text = implode( "\n", array_map( static fn( $k ) => self::safe_str( $k ), $row['keys'] ) );
				}
				return $i->repeater_text( $base . '[name]', __( 'عنوان گروه', 'jaamstore' ), self::safe_str( $row['name'] ?? '' ), true )
					. $i->field_textarea( $base . '[keys_text]', __( 'کلیدهای ویژگی این گروه (هر خط یک ویژگی)', 'jaamstore' ), $keys_text );
			},
			__( 'افزودن گروه مشخصات', 'jaamstore' )
		);
		echo '<p class="description">' . esc_html__( 'هر ویژگی جدیدی که بسازید و در هیچ گروهی نباشد، خودکار در گروه «سایر مشخصات» نمایش داده می‌شود و هرگز گم نمی‌شود.', 'jaamstore' ) . '</p>';

		$daily     = isset( $o['daily_price'] ) && is_array( $o['daily_price'] ) ? $o['daily_price'] : array();
		$daily_cat = isset( $daily['category_id'] ) && is_scalar( $daily['category_id'] ) ? (int) $daily['category_id'] : 0;
		echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			__( 'لیست قیمت روز (/daily-price)', 'jaamstore' ),
			$i->field_ajax_select( $p . '[daily_price][category_id]', __( 'دسته‌بندی پیش‌فرض لیست قیمت', 'jaamstore' ), 'categories', $daily_cat, self::term_title( $daily_cat ) )
			. $i->field_text(
				$p . '[daily_price][per_page]',
				__( 'تعداد ردیف در هر صفحه', 'jaamstore' ),
				self::safe_str( $daily['per_page'] ?? 100 ),
				array(
					'type' => 'number',
					'min'  => 1,
					'max'  => 500,
				)
			)
			. $i->field_text( $p . '[daily_price][banner_text]', __( 'متن بنر بالای جدول', 'jaamstore' ), self::safe_str( $daily['banner_text'] ?? '' ) )
		);

		self::close_form();
	}

	/* ---------------- تب ۶: سفارش‌ها ---------------- */

	/**
	 * Render orders tab.
	 *
	 * @param array<mixed> $o Array value.
	 *
	 * @return void
	 */
	private static function render_orders_tab( array $o ): void {
		self::open_form( 'orders', __( 'تنظیمات سبد خرید، ثبت سفارش و پیگیری', 'jaamstore' ), __( 'حالت پیش‌فرض دقیقاً مثل رفرنس است: ثبت درخواست بدون پرداخت آنلاین با کد پیگیری JM… و ثبت سفارش واقعی در ووکامرس با وضعیت «در انتظار تماس و تأیید».', 'jaamstore' ) );
		$p = 'jaam_options[orders]';
		$i = self::instance();
		echo $i->field_select( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[mode]',
			__( 'حالت عملکرد سفارش در سایت', 'jaamstore' ),
			self::safe_str( $o['mode'] ?? '' ),
			array(
				'request' => 'ثبت درخواست سفارش استعلامی (بدون درگاه، کد پیگیری JM…)',
				'online'  => 'پرداخت آنلاین با درگاه‌های ووکامرس',
			)
		);
		echo $i->field_text( $p . '[buy_box_note]', __( 'متن راهنمای باکس خرید محصول', 'jaamstore' ), self::safe_str( $o['buy_box_note'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_text( $p . '[shipping_note]', __( 'متن هزینه / شیوه ارسال', 'jaamstore' ), self::safe_str( $o['shipping_note'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_textarea( $p . '[checkout_notice_text]', __( 'متن هشدار بالای فرم ثبت سفارش', 'jaamstore' ), self::safe_str( $o['checkout_notice_text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_textarea( $p . '[success_message]', __( 'پیام موفقیت ثبت سفارش', 'jaamstore' ), self::safe_str( $o['success_message'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
		echo $i->field_text( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
			$p . '[main_store_url]',
			__( 'نشانی ورود / حساب فروشگاه اصلی', 'jaamstore' ),
			self::safe_str( $o['main_store_url'] ?? '' ),
			array(
				'type' => 'url',
				'dir'  => 'ltr',
			)
		);
		self::close_form();
	}

	/* ---------------- تب ۷: ابزارها ---------------- */

	/**
	 * Render tools tab.
	 *
	 * @return void
	 */
	private static function render_tools_tab(): void {
		$i = self::instance();
		?>
		<div class="jaam-tab-panel" id="jaam-tab-tools" role="tabpanel">
			<input type="hidden" id="jaam-options-revision" name="jaam_revision" value="<?php echo esc_attr( (string) OptionsSchema::revision() ); ?>">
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
			echo $i->subsection( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی متد داخلی قالب؛ escape کامل داخل FieldRenderer انجام می‌شود (رجوع به داک‌بلاک فایل).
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
}
