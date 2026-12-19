<?php
/**
 * فیلدهای کلاسیک دسته‌بندی محصول ووکامرس (محصولات ← دسته‌بندی‌ها).
 *
 * پلن فاز ۲ گام ۲: تصویر گوی (رسانه + ۲۳ آرت استودیویی)، استایل پس‌زمینه گوی
 * (کلاس‌های orb-* موجود در storefront.css) + سیم مکمل، تصویر پیش‌فرض محصولات
 * بدون عکس، عنوان کوتاه و تیک نمایش در گوی‌های صفحه اصلی + ترتیب.
 *
 * @package JaamStore
 * @subpackage Admin\MetaBoxes
 */

declare( strict_types=1 );

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;

/**
 * Category term meta.
 */
class CategoryTermMeta {

	use FieldRenderer;

	/**
	 * استایل‌های orb پشتیبانی‌شده توسط storefront.css => برچسب فارسی.
	 *
	 * @return array<mixed>
	 */
	public static function orb_styles(): array {
		return array(
			'orange'   => 'نارنجی موبایل (orange)',
			'air'      => 'آبی مک‌بوک (air)',
			'graphite' => 'تیره ساعت (graphite)',
			'buds'     => 'کرم هندزفری (buds)',
			'speaker'  => 'اسپیکر (speaker)',
			'battery'  => 'پاوربانک (battery)',
			'plug'     => 'کابل و شارژر (plug)',
			'blue'     => 'آبی کارکرده (blue)',
		);
	}

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'render_add' ) );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'render_edit' ), 10, 2 );
		add_action( 'created_product_cat', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'edited_product_cat', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Meta.
	 *
	 * @param int    $term_id Term id.
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function meta( int $term_id, string $key ) {
		if ( ! function_exists( 'get_term_meta' ) ) {
			return '';
		}
		$value = get_term_meta( $term_id, $key, true );
		return false === $value ? '' : $value;
	}

	/**
	 * Fields html.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	private static function fields_html( int $term_id ): string {
		$i     = new self();
		$html  = '<div class="jaam-metabox">';
		$html .= wp_nonce_field( 'jaam_cat_meta', 'jaam_cat_nonce', true, false );
		$html .= $i->field_image( '_jaam_cat_art', __( 'تصویر گرافیکی دسته / گوی', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_cat_art' ) ), __( 'از رسانه وردپرس یا یکی از ۲۳ آرت‌ورک استودیویی آماده قالب.', 'jaamstore' ) );
		$html .= $i->field_select( '_jaam_orb_style', __( 'استایل پس‌زمینه گوی دسته‌بندی', 'jaamstore' ), self::sanitize_orb_style( self::safe_str( self::meta( $term_id, '_jaam_orb_style' ) ) ), self::orb_styles() );
		$html .= $i->field_toggle( '_jaam_orb_cord', __( 'نمایش سیم مکمل شارژر کنار گوی', 'jaamstore' ), '1' === self::safe_str( self::meta( $term_id, '_jaam_orb_cord' ) ) );
		$html .= $i->field_image( '_jaam_fallback_img', __( 'تصویر پیش‌فرض محصولات بدون عکس در این دسته', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_fallback_img' ) ), __( 'از ۱۰ تصویر جایگزین آماده یا آپلود دلخواه؛ روی کارت محصول و صفحه محصول (با برچسب «تصویر نمایشی است») دیده می‌شود.', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_short_label', __( 'عنوان کوتاه در نوار فیلتر و برندها', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_short_label' ) ), array(), __( 'اختیاری؛ خالی بماند یعنی حذف خودکار پیشوند «گوشی » از نام دسته.', 'jaamstore' ) );
		$html .= $i->field_toggle( '_jaam_show_home_orb', __( 'نمایش در ردیف دسته‌های سریع صفحه اصلی', 'jaamstore' ), '1' === self::safe_str( self::meta( $term_id, '_jaam_show_home_orb' ) ) );
		$html .= $i->field_text(
			'_jaam_orb_order',
			__( 'ترتیب نمایش در ردیف گوی‌ها', 'jaamstore' ),
			self::safe_str( self::meta( $term_id, '_jaam_orb_order' ) ),
			array(
				'type' => 'number',
				'min'  => 0,
			)
		);
		$html .= '</div>';
		return $html;
	}

	/**
	 * Render add.
	 *
	 * @return void
	 */
	public static function render_add(): void {
		echo self::fields_html( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی FieldRenderer داخلی.
	}

	/**
	 * در فرم ویرایش هسته، خروجی داخل یک ردیف جدول قرار می‌گیرد.
	 *
	 * @param mixed $term Term.
	 * @return void
	 */
	public static function render_edit( $term ): void {
		$term_id = is_object( $term ) && isset( $term->term_id ) ? (int) $term->term_id : 0;
		echo '<tr class="form-field jaam-term-fields"><th scope="row">' . esc_html__( 'تنظیمات نمایشی جم استور', 'jaamstore' ) . '</th><td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		echo self::fields_html( $term_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		echo '</td></tr>';
	}

	/**
	 * Sanitize orb style.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function sanitize_orb_style( string $value ): string {
		$value = trim( $value );
		return isset( self::orb_styles()[ $value ] ) ? $value : '';
	}

	/**
	 * Save.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public static function save( int $term_id ): void {
		if ( ! isset( $_POST['jaam_cat_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jaam_cat_nonce'] ) ), 'jaam_cat_meta' ) ) {
			return;
		}
		$allowed = current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_product_terms' ) || current_user_can( 'manage_categories' );
		if ( ! $allowed ) {
			return;
		}
		if ( ! function_exists( 'update_term_meta' ) ) {
			return;
		}

		$cat_art       = isset( $_POST['_jaam_cat_art'] ) && ! is_array( $_POST['_jaam_cat_art'] ) ? OptionsSchema::sanitize_image_value( sanitize_text_field( wp_unslash( $_POST['_jaam_cat_art'] ) ) ) : '';
		$orb_style     = isset( $_POST['_jaam_orb_style'] ) && ! is_array( $_POST['_jaam_orb_style'] ) ? self::sanitize_orb_style( sanitize_text_field( wp_unslash( $_POST['_jaam_orb_style'] ) ) ) : '';
		$fallback_img  = isset( $_POST['_jaam_fallback_img'] ) && ! is_array( $_POST['_jaam_fallback_img'] ) ? OptionsSchema::sanitize_image_value( sanitize_text_field( wp_unslash( $_POST['_jaam_fallback_img'] ) ) ) : '';
		$short_label   = isset( $_POST['_jaam_short_label'] ) && ! is_array( $_POST['_jaam_short_label'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_short_label'] ) ) : '';
		$orb_order_raw = isset( $_POST['_jaam_orb_order'] ) && ! is_array( $_POST['_jaam_orb_order'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_orb_order'] ) ) : '';

		update_term_meta( $term_id, '_jaam_cat_art', $cat_art );
		update_term_meta( $term_id, '_jaam_orb_style', $orb_style );
		update_term_meta( $term_id, '_jaam_orb_cord', isset( $_POST['_jaam_orb_cord'] ) ? '1' : '0' );
		update_term_meta( $term_id, '_jaam_fallback_img', $fallback_img );
		update_term_meta( $term_id, '_jaam_short_label', $short_label );
		update_term_meta( $term_id, '_jaam_show_home_orb', isset( $_POST['_jaam_show_home_orb'] ) ? '1' : '0' );
		update_term_meta( $term_id, '_jaam_orb_order', (string) max( 0, (int) \JaamStore\Catalog\Normalizer::latin_digits( $orb_order_raw ) ) );
	}

	/* ---------------- getterهای مورد استفاده قالب/آداپتر ---------------- */

	/**
	 * Art value.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function art_value( int $term_id ): string {
		return self::safe_str( self::meta( $term_id, '_jaam_cat_art' ) );
	}

	/**
	 * Art url.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function art_url( int $term_id ): string {
		return StudioPresets::resolve_image_value( self::art_value( $term_id ) );
	}

	/**
	 * Orb style.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function orb_style( int $term_id ): string {
		return self::sanitize_orb_style( self::safe_str( self::meta( $term_id, '_jaam_orb_style' ) ) );
	}

	/**
	 * Orb cord.
	 *
	 * @param int $term_id Term id.
	 * @return bool
	 */
	public static function orb_cord( int $term_id ): bool {
		return '1' === self::safe_str( self::meta( $term_id, '_jaam_orb_cord' ) );
	}

	/**
	 * Fallback value.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function fallback_value( int $term_id ): string {
		return self::safe_str( self::meta( $term_id, '_jaam_fallback_img' ) );
	}

	/**
	 * Fallback url.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function fallback_url( int $term_id ): string {
		return StudioPresets::resolve_image_value( self::fallback_value( $term_id ) );
	}

	/**
	 * عنوان کوتاه دسته: متای دستی ← نام دسته بدون پیشوند «گوشی ».
	 *
	 * @param int    $term_id Term id.
	 * @param string $category_name Category name.
	 * @return string
	 */
	public static function short_label( int $term_id, string $category_name = '' ): string {
		$label = trim( self::safe_str( self::meta( $term_id, '_jaam_short_label' ) ) );
		if ( '' !== $label ) {
			return $label;
		}
		return trim( (string) preg_replace( '/^گوشی\s+/u', '', $category_name ) );
	}

	/**
	 * Show home orb.
	 *
	 * @param int $term_id Term id.
	 * @return bool
	 */
	public static function show_home_orb( int $term_id ): bool {
		return '1' === self::safe_str( self::meta( $term_id, '_jaam_show_home_orb' ) );
	}

	/**
	 * Orb order.
	 *
	 * @param int $term_id Term id.
	 * @return int
	 */
	public static function orb_order( int $term_id ): int {
		return max( 0, (int) self::meta( $term_id, '_jaam_orb_order' ) );
	}
}
