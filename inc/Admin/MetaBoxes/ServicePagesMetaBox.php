<?php
/**
 * jaamstore — متاباکس‌های کلاسیک پویا برای برگه‌های خدماتی
 *
 * به محض انتخاب یکی از ۴ قالب برگه خدماتی (FAQ، قوانین، مجوزها، تماس)،
 * متاباکس اختصاصی همان برگه ظاهر می‌شود:
 *
 *  - template-faq.php      → تکرارگر پرسش و پاسخ (بخش‌ها + آکاردئون‌ها)
 *  - template-terms.php    → کادر هشدار زرد + تکرارگر بندهای قوانین
 *  - template-licenses.php → عنوان/توضیح کارت + کدهای HTML نمادها
 *  - template-contact.php  → تصویر کارت فروشگاه + iframe نقشه + کانال‌های بیشتر
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\StudioPresets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ServicePagesMetaBox {

	/**
	 * نگاشت قالب برگه به شناسه متاباکس.
	 */
	private const TEMPLATES = array(
		'page-templates/template-faq.php'      => 'jaam_faq_settings',
		'page-templates/template-terms.php'    => 'jaam_terms_settings',
		'page-templates/template-licenses.php' => 'jaam_licenses_settings',
		'page-templates/template-contact.php'  => 'jaam_contact_settings',
	);

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post_page', array( __CLASS__, 'save' ) );
	}

	/**
	 * قالب برگه جاری.
	 */
	private static function current_template( int $post_id ): string {
		return (string) get_post_meta( $post_id, '_wp_page_template', true );
	}

	/**
	 * افزودن متاباکس متناسب با قالب انتخاب‌شده.
	 */
	public static function add(): void {
		$post = get_post();
		if ( ! $post || 'page' !== $post->post_type ) {
			return;
		}

		$template = self::current_template( $post->ID );
		if ( ! isset( self::TEMPLATES[ $template ] ) ) {
			return;
		}

		$titles = array(
			'jaam_faq_settings'      => __( 'تنظیمات سوالات متداول', 'jaamstore' ),
			'jaam_terms_settings'    => __( 'تنظیمات قوانین و مقررات', 'jaamstore' ),
			'jaam_licenses_settings' => __( 'تنظیمات مجوزهای فروشگاه', 'jaamstore' ),
			'jaam_contact_settings'  => __( 'تنظیمات ارتباط با ما', 'jaamstore' ),
		);

		$box = self::TEMPLATES[ $template ];

		add_meta_box(
			$box,
			$titles[ $box ],
			array( __CLASS__, 'render_' . str_replace( 'jaam_', '', str_replace( '_settings', '', $box ) ) ),
			'page',
			'normal',
			'high'
		);
	}

	/* ==========================================================================
	   الف) سوالات متداول (FAQ Repeater)
	   ========================================================================== */

	/**
	 * رندر تکرارگر پرسش و پاسخ.
	 */
	public static function render_faq( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce' );

		$sections = get_post_meta( $post->ID, '_jaam_faq_sections', true );
		$sections = is_array( $sections ) ? $sections : array();
		?>
		<div class="jaam-metabox" data-jaam-faq>
			<p class="description" style="margin-top:0">
				<?php esc_html_e( 'یک یا چند بخش تعریف کنید؛ در هر بخش، پرسش‌های خود را با «+ افزودن پرسش جدید» اضافه کنید. در فرانت‌اند به آکاردئون‌های .faq-list با جستجوی زنده و اسکیمای FAQPage تبدیل می‌شود.', 'jaamstore' ); ?>
			</p>

			<div class="jaam-faq-sections">
				<?php foreach ( $sections as $s => $section ) : ?>
					<fieldset class="jaam-rep-item" data-index="<?php echo (int) $s; ?>">
						<legend><?php echo esc_html( $section['title'] ?? ( 'بخش ' . ( $s + 1 ) ) ); ?></legend>
						<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
						<label class="jaam-field"><span><?php esc_html_e( 'عنوان بخش', 'jaamstore' ); ?></span>
							<input type="text" name="jaam_faq_sections[<?php echo (int) $s; ?>][title]" value="<?php echo esc_attr( $section['title'] ?? '' ); ?>">
						</label>

						<div class="jaam-faq-items">
							<?php foreach ( ( $section['items'] ?? array() ) as $q => $item ) : ?>
								<div class="jaam-faq-item">
									<label class="jaam-field"><span><?php esc_html_e( 'عنوان پرسش', 'jaamstore' ); ?></span>
										<input type="text" name="jaam_faq_sections[<?php echo (int) $s; ?>][items][<?php echo (int) $q; ?>][q]" value="<?php echo esc_attr( $item['q'] ?? '' ); ?>">
									</label>
									<label class="jaam-field"><span><?php esc_html_e( 'متن پاسخ (قابلیت درج HTML ساده)', 'jaamstore' ); ?></span>
										<textarea rows="3" name="jaam_faq_sections[<?php echo (int) $s; ?>][items][<?php echo (int) $q; ?>][a]"><?php echo esc_textarea( $item['a'] ?? '' ); ?></textarea>
									</label>
									<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="button" data-faq-add>+ <?php esc_html_e( 'افزودن پرسش جدید', 'jaamstore' ); ?></button>
					</fieldset>
				<?php endforeach; ?>
			</div>

			<script type="text/html" class="jaam-tpl-section">
				<fieldset class="jaam-rep-item" data-index="{{i}}">
					<legend><?php esc_html_e( 'بخش جدید', 'jaamstore' ); ?></legend>
					<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
					<label class="jaam-field"><span><?php esc_html_e( 'عنوان بخش', 'jaamstore' ); ?></span>
						<input type="text" name="jaam_faq_sections[{{i}}][title]" value=""></label>
					<div class="jaam-faq-items"></div>
					<button type="button" class="button" data-faq-add>+ <?php esc_html_e( 'افزودن پرسش جدید', 'jaamstore' ); ?></button>
				</fieldset>
			</script>

			<button type="button" class="button" data-faq-section-add>+ <?php esc_html_e( 'افزودن بخش جدید', 'jaamstore' ); ?></button>
		</div>
		<?php
		self::faq_script();
	}

	/**
	 * اسکریپت افزودن بخش/پرسش (شماره‌گذاری نام‌ها).
	 *
	 * نام‌ها پس از هر افزودن/حذف از نو ساخته می‌شوند تا هیچ دو فیلدی
	 * ایندکس تکراری نگیرند (وگرنه PHP آخرین مقدار را نگه می‌دارد).
	 */
	private static function faq_script(): void {
		?>
		<script>
		(function ($) {
			function renumber($root) {
				$root.find('.jaam-faq-sections > .jaam-rep-item').each(function (s) {
					var $sec = $(this).attr('data-index', s);
					$sec.children('label.jaam-field').find('input[name], textarea[name]').each(function () {
						$(this).attr('name', 'jaam_faq_sections[' + s + '][title]');
					});
					$sec.find('.jaam-faq-items > .jaam-faq-item').each(function (q) {
						$(this).find('input[name]').each(function () {
							$(this).attr('name', 'jaam_faq_sections[' + s + '][items][' + q + '][q]');
						});
						$(this).find('textarea[name]').each(function () {
							$(this).attr('name', 'jaam_faq_sections[' + s + '][items][' + q + '][a]');
						});
					});
				});
			}

			// در دسترس اسکریپت مشترک پنل (Drag & Drop و حذف عمومی) قرار می‌گیرد.
			// نکته: JaamAdmin در فوتر با var بازنویسی می‌شود؛ پس فضا JaamAdminFns است.
			window.JaamAdminFns = window.JaamAdminFns || {};
			window.JaamAdminFns.renumberFaq = renumber;

			$(document).on('click', '[data-faq-section-add]', function (e) {
				e.preventDefault();
				var $wrap = $(this).closest('[data-jaam-faq]');
				var n = $wrap.find('.jaam-faq-sections > .jaam-rep-item').length;
				$wrap.find('.jaam-faq-sections').append($wrap.children('script.jaam-tpl-section').html().replace(/\{\{i\}\}/g, n));
				renumber($wrap);
				if (window.JaamAdminFns && window.JaamAdminFns.refreshSortables) {
					window.JaamAdminFns.refreshSortables($wrap);
				}
			});
			$(document).on('click', '[data-faq-add]', function (e) {
				e.preventDefault();
				var $sec = $(this).closest('.jaam-rep-item');
				var $list = $sec.find('.jaam-faq-items');
				var q = $list.children('.jaam-faq-item').length;
				var html = '<div class="jaam-faq-item">' +
					'<label class="jaam-field"><span><?php echo esc_js( __( 'عنوان پرسش', 'jaamstore' ) ); ?></span>' +
					'<input type="text" value=""></label>' +
					'<label class="jaam-field"><span><?php echo esc_js( __( 'متن پاسخ (قابلیت درج HTML ساده)', 'jaamstore' ) ); ?></span>' +
					'<textarea rows="3"></textarea></label>' +
					'<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button></div>';
				$list.append(html);
				renumber($sec.closest('[data-jaam-faq]'));
			});
			$(document).on('click', '[data-jaam-faq] [data-jaam-del]', function (e) {
				e.preventDefault();
				var $target = $(this).closest('.jaam-rep-item, .jaam-faq-item');
				var $wrap = $(this).closest('[data-jaam-faq]');
				$target.remove();
				renumber($wrap);
			});
		})(jQuery);
		</script>
		<?php
	}

	/* ==========================================================================
	   ب) قوانین و مقررات (Notice + Clauses Repeater)
	   ========================================================================== */

	/**
	 * رندر متاباکس قوانین.
	 */
	public static function render_terms( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce' );

		$notice = get_post_meta( $post->ID, '_jaam_notice_text', true );
		$clauses = get_post_meta( $post->ID, '_jaam_term_clauses', true );
		$clauses = is_array( $clauses ) ? $clauses : array();
		?>
		<div class="jaam-metabox" data-jaam-terms>
			<label class="jaam-field">
				<span><?php esc_html_e( 'متن کادر هشدار زرد بالای صفحه (.notice با آیکون ShieldCheck)', 'jaamstore' ); ?></span>
				<textarea rows="2" name="jaam_notice_text"><?php echo esc_textarea( $notice ); ?></textarea>
			</label>

			<div class="jaam-clauses">
				<?php foreach ( $clauses as $i => $clause ) : ?>
					<fieldset class="jaam-rep-item" data-index="<?php echo (int) $i; ?>">
						<legend><?php echo esc_html( $clause['title'] ?? ( 'بند ' . ( $i + 1 ) ) ); ?></legend>
						<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
						<label class="jaam-field"><span><?php esc_html_e( 'عنوان سرفصل قانون', 'jaamstore' ); ?></span>
							<input type="text" name="jaam_term_clauses[<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr( $clause['title'] ?? '' ); ?>">
						</label>
						<label class="jaam-field"><span><?php esc_html_e( 'متن کامل بند', 'jaamstore' ); ?></span>
							<textarea rows="4" name="jaam_term_clauses[<?php echo (int) $i; ?>][text]"><?php echo esc_textarea( $clause['text'] ?? '' ); ?></textarea>
						</label>
					</fieldset>
				<?php endforeach; ?>
			</div>

			<script type="text/html" class="jaam-tpl">
				<fieldset class="jaam-rep-item" data-index="{{i}}">
					<legend><?php esc_html_e( 'بند جدید', 'jaamstore' ); ?></legend>
					<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
					<label class="jaam-field"><span><?php esc_html_e( 'عنوان سرفصل قانون', 'jaamstore' ); ?></span>
						<input type="text" name="jaam_term_clauses[{{i}}][title]" value=""></label>
					<label class="jaam-field"><span><?php esc_html_e( 'متن کامل بند', 'jaamstore' ); ?></span>
						<textarea rows="4" name="jaam_term_clauses[{{i}}][text]"></textarea></label>
				</fieldset>
			</script>

			<button type="button" class="button" data-clause-add>+ <?php esc_html_e( 'افزودن بند قانون', 'jaamstore' ); ?></button>
			<p class="description"><?php esc_html_e( 'اگر تکرارگر خالی باشد، خودکار متن داخل ویرایشگر کلاسیک برگه بر اساس تیترهای H2/H3 به آکاردئون تبدیل می‌شود.', 'jaamstore' ); ?></p>
		</div>
		<script>
		(function ($) {
			function renumber($list) {
				$list.children('.jaam-rep-item').each(function (i) {
					var $item = $(this).attr('data-index', i);
					$item.find('input[name], textarea[name]').each(function () {
						var n = $(this).attr('name') || '';
						$(this).attr('name', n.replace(/jaam_term_clauses\[\d+\]/, 'jaam_term_clauses[' + i + ']'));
					});
				});
			}

			window.JaamAdminFns = window.JaamAdminFns || {};
			window.JaamAdminFns.renumberTerms = renumber;

			$(document).on('click', '[data-clause-add]', function (e) {
				e.preventDefault();
				var $wrap = $(this).closest('[data-jaam-terms]');
				var $list = $wrap.find('.jaam-clauses');
				var n = $list.children('.jaam-rep-item').length;
				$list.append($wrap.children('script.jaam-tpl').html().replace(/\{\{i\}\}/g, n));
				renumber($list);
			});
			$(document).on('click', '[data-jaam-terms] [data-jaam-del]', function (e) {
				e.preventDefault();
				var $item = $(this).closest('.jaam-rep-item');
				var $list = $item.parent();
				$item.remove();
				renumber($list);
			});
		})(jQuery);
		</script>
		<?php
	}

	/* ==========================================================================
	   ج) مجوزهای فروشگاه (HTML نمادها)
	   ========================================================================== */

	/**
	 * رندر متاباکس مجوزها.
	 */
	public static function render_licenses( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce' );

		$title = get_post_meta( $post->ID, '_jaam_licenses_title', true );
		$intro = get_post_meta( $post->ID, '_jaam_licenses_intro', true );
		$html  = get_post_meta( $post->ID, '_jaam_licenses_html', true );
		?>
		<div class="jaam-metabox">
			<label class="jaam-field">
				<span><?php esc_html_e( 'عنوان کارت مجوزها', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_licenses_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'مجوزهای شرکت همراه جم اسپادانا', 'jaamstore' ); ?>">
			</label>

			<label class="jaam-field">
				<span><?php esc_html_e( 'متن توضیحی', 'jaamstore' ); ?></span>
				<textarea rows="2" name="jaam_licenses_intro"><?php echo esc_textarea( $intro ); ?></textarea>
			</label>

			<label class="jaam-field">
				<span><?php esc_html_e( 'کدهای درج نمادها (اینماد، ساماندهی، اتحادیه یا تصاویر مجوزها)', 'jaamstore' ); ?></span>
				<textarea rows="8" name="jaam_licenses_html" dir="ltr" style="font-family:monospace;font-size:12px"><?php echo esc_textarea( $html ); ?></textarea>
				<small><?php esc_html_e( 'کد HTML امن ( iframe / img / a ) در چیدمان استاندارد کارت مجوزها نمایش داده می‌شود.', 'jaamstore' ); ?></small>
			</label>
		</div>
		<?php
	}

	/* ==========================================================================
	   د) ارتباط با ما (تصویر + نقشه + کانال‌ها)
	   ========================================================================== */

	/**
	 * رندر متاباکس تماس.
	 */
	public static function render_contact( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce' );

		$image   = get_post_meta( $post->ID, '_jaam_contact_image', true );
		$map     = get_post_meta( $post->ID, '_jaam_contact_map', true );
		$channels = get_post_meta( $post->ID, '_jaam_contact_channels', true );
		$channels = is_array( $channels ) ? $channels : array();
		?>
		<div class="jaam-metabox">
			<p class="description" style="margin-top:0">
				<?php esc_html_e( 'اطلاعات تماس، آدرس، کد پستی و نقشه به صورت پیش‌فرض از تب ۲ داشبورد جم استور خوانده می‌شود — فقط در صورت نیاز اینجا سفارشی‌سازی کنید.', 'jaamstore' ); ?>
			</p>

			<div class="jaam-field jaam-image" data-jaam-image data-studio="1">
				<span><?php esc_html_e( 'تصویر کارت فروشگاه (پیش‌فرض gear.webp یا عکس واقعی مغازه)', 'jaamstore' ); ?></span>
				<input type="hidden" name="jaam_contact_image" value="<?php echo esc_attr( $image ); ?>">
				<div class="jaam-image-preview">
					<?php if ( $image ) : ?>
						<img src="<?php echo esc_url( str_starts_with( $image, 'http' ) || str_starts_with( $image, '/' ) ? $image : StudioPresets::url( $image ) ); ?>" alt="">
					<?php else : ?>
						<span class="jaam-image-empty">—</span>
					<?php endif; ?>
				</div>
				<div class="jaam-image-actions">
					<button type="button" class="button" data-media><?php esc_html_e( 'رسانه وردپرس', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-studio-picker><?php esc_html_e( 'گالری استودیویی جم استور', 'jaamstore' ); ?></button>
					<button type="button" class="button jaam-image-clear" data-clear><?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?></button>
				</div>
			</div>

			<label class="jaam-field">
				<span><?php esc_html_e( 'کد iframe نقشه (گوگل مپ / نشان / بلد)', 'jaamstore' ); ?></span>
				<textarea rows="4" name="jaam_contact_map" dir="ltr" style="font-family:monospace;font-size:12px"><?php echo esc_textarea( $map ); ?></textarea>
			</label>

			<div data-jaam-channels>
				<strong><?php esc_html_e( 'کانال‌های ارتباطی بیشتر (شعب دیگر، ساعات کاری و…)', 'jaamstore' ); ?></strong>
				<div class="jaam-channel-list">
					<?php foreach ( $channels as $i => $channel ) : ?>
						<div class="jaam-faq-item" data-index="<?php echo (int) $i; ?>">
							<label class="jaam-field jaam-field-sm"><span><?php esc_html_e( 'عنوان', 'jaamstore' ); ?></span>
								<input type="text" name="jaam_contact_channels[<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr( $channel['title'] ?? '' ); ?>"></label>
							<label class="jaam-field jaam-field-sm"><span><?php esc_html_e( 'مقدار / لینک', 'jaamstore' ); ?></span>
								<input type="text" name="jaam_contact_channels[<?php echo (int) $i; ?>][value]" value="<?php echo esc_attr( $channel['value'] ?? '' ); ?>"></label>
							<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
						</div>
					<?php endforeach; ?>
				</div>
				<script type="text/html" class="jaam-tpl">
					<div class="jaam-faq-item" data-index="{{i}}">
						<label class="jaam-field jaam-field-sm"><span><?php esc_html_e( 'عنوان', 'jaamstore' ); ?></span>
							<input type="text" name="jaam_contact_channels[{{i}}][title]" value=""></label>
						<label class="jaam-field jaam-field-sm"><span><?php esc_html_e( 'مقدار / لینک', 'jaamstore' ); ?></span>
							<input type="text" name="jaam_contact_channels[{{i}}][value]" value=""></label>
						<button type="button" class="jaam-rep-del" data-jaam-del>&times;</button>
					</div>
				</script>
				<button type="button" class="button" data-channel-add>+ <?php esc_html_e( 'افزودن کانال', 'jaamstore' ); ?></button>
			</div>
		</div>
		<script>
		(function ($) {
			function renumber($list) {
				$list.children('.jaam-faq-item').each(function (i) {
					var $item = $(this).attr('data-index', i);
					$item.find('input[name]').each(function () {
						var n = $(this).attr('name') || '';
						$(this).attr('name', n.replace(/jaam_contact_channels\[\d+\]/, 'jaam_contact_channels[' + i + ']'));
					});
				});
			}

			window.JaamAdminFns = window.JaamAdminFns || {};
			window.JaamAdminFns.renumberChannels = renumber;

			$(document).on('click', '[data-channel-add]', function (e) {
				e.preventDefault();
				var $wrap = $(this).closest('[data-jaam-channels]');
				var $list = $wrap.find('.jaam-channel-list');
				var n = $list.children('.jaam-faq-item').length;
				$list.append($wrap.children('script.jaam-tpl').html().replace(/\{\{i\}\}/g, n));
				renumber($list);
			});
			$(document).on('click', '[data-jaam-channels] [data-jaam-del]', function (e) {
				e.preventDefault();
				var $item = $(this).closest('.jaam-faq-item');
				var $list = $item.parent();
				$item.remove();
				renumber($list);
			});
		})(jQuery);
		</script>
		<?php
	}

	/* ==========================================================================
	   ذخیره‌سازی مشترک
	   ========================================================================== */

	/**
	 * ذخیره متاباکس برگه‌های خدماتی.
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jaam_service_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jaam_service_nonce'] ) ), 'jaam_service_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$template = self::current_template( $post_id );

		switch ( $template ) {
			case 'page-templates/template-faq.php':
				update_post_meta( $post_id, '_jaam_faq_sections', self::sanitize_sections( $_POST['jaam_faq_sections'] ?? array() ) );
				break;

			case 'page-templates/template-terms.php':
				update_post_meta( $post_id, '_jaam_notice_text', sanitize_textarea_field( wp_unslash( $_POST['jaam_notice_text'] ?? '' ) ) );
				update_post_meta( $post_id, '_jaam_term_clauses', self::sanitize_clauses( $_POST['jaam_term_clauses'] ?? array() ) );
				break;

			case 'page-templates/template-licenses.php':
				update_post_meta( $post_id, '_jaam_licenses_title', sanitize_text_field( wp_unslash( $_POST['jaam_licenses_title'] ?? '' ) ) );
				update_post_meta( $post_id, '_jaam_licenses_intro', sanitize_textarea_field( wp_unslash( $_POST['jaam_licenses_intro'] ?? '' ) ) );
				update_post_meta( $post_id, '_jaam_licenses_html', wp_kses( wp_unslash( $_POST['jaam_licenses_html'] ?? '' ), self::kses_allowed() ) );
				break;

			case 'page-templates/template-contact.php':
				update_post_meta( $post_id, '_jaam_contact_image', sanitize_text_field( wp_unslash( $_POST['jaam_contact_image'] ?? '' ) ) );
				update_post_meta( $post_id, '_jaam_contact_map', wp_kses( wp_unslash( $_POST['jaam_contact_map'] ?? '' ), array( 'iframe' => array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'style'           => true,
					'allowfullscreen' => true,
					'loading'         => true,
					'referrerpolicy'  => true,
					'border'          => true,
					'frameborder'     => true,
				) ) ) );
				update_post_meta( $post_id, '_jaam_contact_channels', self::sanitize_channels( $_POST['jaam_contact_channels'] ?? array() ) );
				break;
		}
	}

	/**
	 * پاک‌سازی ساختار FAQ (بخش‌ها + پرسش‌ها).
	 */
	private static function sanitize_sections( $raw ): array {
		$sections = array();

		foreach ( (array) $raw as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$items = array();
			foreach ( ( $section['items'] ?? array() ) as $item ) {
				if ( ! is_array( $item ) || '' === trim( (string) ( $item['q'] ?? '' ) ) ) {
					continue;
				}
				$items[] = array(
					'q' => sanitize_text_field( wp_unslash( $item['q'] ) ),
					'a' => wp_kses_post( wp_unslash( $item['a'] ?? '' ) ),
				);
			}

			$title = sanitize_text_field( wp_unslash( $section['title'] ?? '' ) );
			if ( '' === $title && empty( $items ) ) {
				continue;
			}

			$sections[] = array(
				'title' => $title,
				'items' => $items,
			);
		}

		return $sections;
	}

	/**
	 * پاک‌سازی بندهای قوانین.
	 */
	private static function sanitize_clauses( $raw ): array {
		$clauses = array();

		foreach ( (array) $raw as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			$title = sanitize_text_field( wp_unslash( $clause['title'] ?? '' ) );
			$text  = sanitize_textarea_field( wp_unslash( $clause['text'] ?? '' ) );
			if ( '' === $title && '' === $text ) {
				continue;
			}
			$clauses[] = array(
				'title' => $title,
				'text'  => $text,
			);
		}

		return $clauses;
	}

	/**
	 * پاک‌سازی کانال‌های ارتباطی.
	 */
	private static function sanitize_channels( $raw ): array {
		$channels = array();

		foreach ( (array) $raw as $channel ) {
			if ( ! is_array( $channel ) ) {
				continue;
			}
			$title = sanitize_text_field( wp_unslash( $channel['title'] ?? '' ) );
			$value = sanitize_text_field( wp_unslash( $channel['value'] ?? '' ) );
			if ( '' === $title && '' === $value ) {
				continue;
			}
			$channels[] = array(
				'title' => $title,
				'value' => $value,
			);
		}

		return $channels;
	}

	/**
	 * تگ‌های مجاز کد مجوزها.
	 */
	private static function kses_allowed(): array {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
				'class'  => true,
			),
			'img'    => array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'class'  => true,
			),
			'iframe' => array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'style'           => true,
				'title'           => true,
				'frameborder'     => true,
				'scrolling'       => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'loading'         => true,
				'referrerpolicy'  => true,
			),
			'div'    => array( 'class' => true ),
			'span'   => array( 'class' => true ),
			'p'      => array( 'class' => true ),
			'br'     => array(),
			'strong' => array(),
			'em'     => array(),
		);
	}
}
