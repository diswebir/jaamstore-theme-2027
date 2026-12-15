<?php
/**
 * jaamstore — فیلدهای کلاسیک صفحه دسته‌بندی محصول (product_cat)
 *
 * تصویر گرافیکی دسته/گوی، استایل پس‌زمینه گوی، تصویر پیش‌فرض محصولات
 * بدون عکس، عنوان کوتاه نوار فیلتر و تیک نمایش در گوی‌های صفحه اصلی.
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\StudioPresets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CategoryTermMeta {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'add_fields' ), 10, 1 );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'edit_fields' ), 10, 1 );
		add_action( 'edited_product_cat', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'created_product_cat', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * فیلدهای فرم افزودن.
	 */
	public static function add_fields( \WP_Term $term ): void {
		wp_nonce_field( 'jaam_cat_meta', 'jaam_cat_nonce' );
		?>
		<div class="form-field">
			<label><?php esc_html_e( 'تصویر گرافیکی دسته / گوی', 'jaamstore' ); ?></label>
			<div class="jaam-field jaam-image" data-jaam-image data-studio="1">
				<input type="hidden" name="jaam_cat_art" value="">
				<div class="jaam-image-preview"><span class="jaam-image-empty">—</span></div>
				<div class="jaam-image-actions">
					<button type="button" class="button" data-media><?php esc_html_e( 'آپلود / انتخاب از رسانه وردپرس', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-studio-picker><?php esc_html_e( 'انتخاب از گالری استودیویی جم استور', 'jaamstore' ); ?></button>
					<button type="button" class="button jaam-image-clear" data-clear><?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?></button>
				</div>
			</div>
			<p class="description"><?php esc_html_e( '۲۳ آرت‌ورک استودیویی آماده: orange، air، max، blue، galaxy، graphite، buds و…', 'jaamstore' ); ?></p>
		</div>

		<div class="form-field">
			<label><?php esc_html_e( 'استایل پس‌زمینه گوی دسته‌بندی', 'jaamstore' ); ?></label>
			<select name="jaam_orb_style">
				<?php self::orb_options( '' ); ?>
			</select>
			<p><label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="jaam_orb_cord" value="1"> <?php esc_html_e( 'نمایش سیم مکمل شارژر (.cord)', 'jaamstore' ); ?></label></p>
		</div>

		<div class="form-field">
			<label><?php esc_html_e( 'تصویر پیش‌فرض محصولات بدون عکس', 'jaamstore' ); ?></label>
			<div class="jaam-field jaam-image" data-jaam-image data-studio="1" data-fallbacks="1">
				<input type="hidden" name="jaam_fallback_img" value="">
				<div class="jaam-image-preview"><span class="jaam-image-empty">—</span></div>
				<div class="jaam-image-actions">
					<button type="button" class="button" data-media><?php esc_html_e( 'آپلود / انتخاب از رسانه وردپرس', 'jaamstore' ); ?></button>
					<button type="button" class="button" data-studio-picker><?php esc_html_e( 'انتخاب از گالری پیش‌فرض‌ها', 'jaamstore' ); ?></button>
					<button type="button" class="button jaam-image-clear" data-clear><?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?></button>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'product-iphone، product-samsung، product-xiaomi، product-watch، product-buds، product-laptop، product-powerbank و…', 'jaamstore' ); ?></p>
		</div>

		<div class="form-field">
			<label><?php esc_html_e( 'عنوان کوتاه در نوار فیلتر و برندها', 'jaamstore' ); ?></label>
			<input type="text" name="jaam_short_label" value="">
			<p class="description"><?php esc_html_e( 'مثلاً «سامسونگ» برای دسته «گوشی سامسونگ» — در صورت خالی، پیشوند «گوشی » خودکار حذف می‌شود.', 'jaamstore' ); ?></p>
		</div>

		<div class="form-field">
			<label style="display:inline-flex;gap:6px;align-items:center">
				<input type="checkbox" name="jaam_show_home" value="1">
				<?php esc_html_e( 'نمایش در ردیف دسته‌های سریع صفحه اصلی (گوی‌ها)', 'jaamstore' ); ?>
			</label>
			<label style="display:block;margin-top:8px"><?php esc_html_e( 'عدد ترتیب نمایش', 'jaamstore' ); ?>
				<input type="number" name="jaam_home_order" value="0" min="0" style="width:90px">
			</label>
		</div>
		<?php
	}

	/**
	 * فیلدهای فرم ویرایش.
	 */
	public static function edit_fields( \WP_Term $term ): void {
		wp_nonce_field( 'jaam_cat_meta', 'jaam_cat_nonce' );

		$art      = get_term_meta( $term->term_id, '_jaam_cat_art', true );
		$style    = get_term_meta( $term->term_id, '_jaam_orb_style', true );
		$cord     = (bool) get_term_meta( $term->term_id, '_jaam_orb_cord', true );
		$fallback = get_term_meta( $term->term_id, '_jaam_fallback_img', true );
		$label    = get_term_meta( $term->term_id, '_jaam_short_label', true );
		$show     = (bool) get_term_meta( $term->term_id, '_jaam_show_home', true );
		$order    = (int) get_term_meta( $term->term_id, '_jaam_home_order', true );
		?>
		<tr class="form-field">
			<th><?php esc_html_e( 'تصویر گرافیکی دسته / گوی', 'jaamstore' ); ?></th>
			<td>
				<?php self::image_field( 'jaam_cat_art', $art ); ?>
			</td>
		</tr>

		<tr class="form-field">
			<th><?php esc_html_e( 'استایل گوی دسته‌بندی', 'jaamstore' ); ?></th>
			<td>
				<select name="jaam_orb_style"><?php self::orb_options( $style ); ?></select>
				<p><label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="jaam_orb_cord" value="1" <?php checked( $cord ); ?>> <?php esc_html_e( 'نمایش سیم مکمل شارژر (.cord)', 'jaamstore' ); ?></label></p>
			</td>
		</tr>

		<tr class="form-field">
			<th><?php esc_html_e( 'تصویر پیش‌فرض محصولات بدون عکس', 'jaamstore' ); ?></th>
			<td><?php self::image_field( 'jaam_fallback_img', $fallback ); ?></td>
		</tr>

		<tr class="form-field">
			<th><?php esc_html_e( 'عنوان کوتاه در نوار فیلتر و برندها', 'jaamstore' ); ?></th>
			<td>
				<input type="text" name="jaam_short_label" value="<?php echo esc_attr( $label ); ?>">
				<p class="description"><?php esc_html_e( 'مثلاً «سامسونگ» برای «گوشی سامسونگ».', 'jaamstore' ); ?></p>
			</td>
		</tr>

		<tr class="form-field">
			<th><?php esc_html_e( 'گوی صفحه اصلی', 'jaamstore' ); ?></th>
			<td>
				<label style="display:inline-flex;gap:6px;align-items:center">
					<input type="checkbox" name="jaam_show_home" value="1" <?php checked( $show ); ?>>
					<?php esc_html_e( 'نمایش در ردیف دسته‌های سریع صفحه اصلی', 'jaamstore' ); ?>
				</label>
				<p>
					<label><?php esc_html_e( 'ترتیب نمایش', 'jaamstore' ); ?>
						<input type="number" name="jaam_home_order" value="<?php echo (int) $order; ?>" min="0" style="width:90px">
					</label>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * فیلد تصویر مشترک (رسانه + گالری استودیویی).
	 */
	private static function image_field( string $name, string $value ): void {
		?>
		<div class="jaam-field jaam-image" data-jaam-image data-studio="1" data-fallbacks="1">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<div class="jaam-image-preview">
				<?php if ( $value ) : ?>
					<img src="<?php echo esc_url( self::resolve( $value ) ); ?>" alt="">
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
		<?php
	}

	/**
	 * تبدیل مسیر نسبی به URL.
	 */
	private static function resolve( string $value ): string {
		if ( str_starts_with( $value, 'http' ) || str_starts_with( $value, '/' ) ) {
			return $value;
		}

		return StudioPresets::url( $value );
	}

	/**
	 * گزینه‌های استایل گوی.
	 */
	private static function orb_options( string $selected ): void {
		$styles = array(
			''         => '—',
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

		foreach ( $styles as $value => $label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				selected( $selected, $value, false ),
				esc_html( $label )
			);
		}
	}

	/**
	 * ذخیره متادیتای دسته.
	 */
	public static function save( int $term_id, int $tt_id = 0 ): void {
		if ( ! isset( $_POST['jaam_cat_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jaam_cat_nonce'] ) ), 'jaam_cat_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}

		update_term_meta( $term_id, '_jaam_cat_art', sanitize_text_field( wp_unslash( $_POST['jaam_cat_art'] ?? '' ) ) );
		update_term_meta( $term_id, '_jaam_orb_style', sanitize_key( wp_unslash( $_POST['jaam_orb_style'] ?? '' ) ) );
		update_term_meta( $term_id, '_jaam_orb_cord', ! empty( $_POST['jaam_orb_cord'] ) );
		update_term_meta( $term_id, '_jaam_fallback_img', sanitize_text_field( wp_unslash( $_POST['jaam_fallback_img'] ?? '' ) ) );
		update_term_meta( $term_id, '_jaam_short_label', sanitize_text_field( wp_unslash( $_POST['jaam_short_label'] ?? '' ) ) );
		update_term_meta( $term_id, '_jaam_show_home', ! empty( $_POST['jaam_show_home'] ) );
		update_term_meta( $term_id, '_jaam_home_order', (int) ( $_POST['jaam_home_order'] ?? 0 ) );

		delete_transient( 'jaam_category_counts' );
	}
}
