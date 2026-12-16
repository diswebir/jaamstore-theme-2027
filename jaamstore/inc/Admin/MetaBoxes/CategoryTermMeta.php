<?php
declare( strict_types=1 );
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

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;

class CategoryTermMeta {

	use FieldRenderer;

	/** استایل‌های orb پشتیبانی‌شده توسط storefront.css => برچسب فارسی. */
	public static function orb_styles(): array {
		return [
			'orange' => 'نارنجی موبایل (orange)',
			'air' => 'آبی مک‌بوک (air)',
			'graphite' => 'تیره ساعت (graphite)',
			'buds' => 'کرم هندزفری (buds)',
			'speaker' => 'اسپیکر (speaker)',
			'battery' => 'پاوربانک (battery)',
			'plug' => 'کابل و شارژر (plug)',
			'blue' => 'آبی کارکرده (blue)',
		];
	}

	public static function register(): void {
		add_action( 'product_cat_add_form_fields', [ __CLASS__, 'render_add' ] );
		add_action( 'product_cat_edit_form_fields', [ __CLASS__, 'render_edit' ], 10, 2 );
		add_action( 'created_product_cat', [ __CLASS__, 'save' ], 10, 2 );
		add_action( 'edited_product_cat', [ __CLASS__, 'save' ], 10, 2 );
	}

	private static function meta( int $term_id, string $key ) {
		if ( ! function_exists( 'get_term_meta' ) ) {
			return '';
		}
		$value = get_term_meta( $term_id, $key, true );
		return false === $value ? '' : $value;
	}

	private static function fields_html( int $term_id ): string {
		$i = new self();
		$html = '<div class="jaam-metabox">';
		$html .= wp_nonce_field( 'jaam_cat_meta', 'jaam_cat_nonce', true, false );
		$html .= $i->field_image( '_jaam_cat_art', __( 'تصویر گرافیکی دسته / گوی', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_cat_art' ) ), __( 'از رسانه وردپرس یا یکی از ۲۳ آرت‌ورک استودیویی آماده قالب.', 'jaamstore' ) );
		$html .= $i->field_select( '_jaam_orb_style', __( 'استایل پس‌زمینه گوی دسته‌بندی', 'jaamstore' ), self::sanitize_orb_style( self::safe_str( self::meta( $term_id, '_jaam_orb_style' ) ) ), self::orb_styles() );
		$html .= $i->field_toggle( '_jaam_orb_cord', __( 'نمایش سیم مکمل شارژر کنار گوی', 'jaamstore' ), '1' === self::safe_str( self::meta( $term_id, '_jaam_orb_cord' ) ) );
		$html .= $i->field_image( '_jaam_fallback_img', __( 'تصویر پیش‌فرض محصولات بدون عکس در این دسته', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_fallback_img' ) ), __( 'از ۱۰ تصویر جایگزین آماده یا آپلود دلخواه؛ روی کارت محصول و صفحه محصول (با برچسب «تصویر نمایشی است») دیده می‌شود.', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_short_label', __( 'عنوان کوتاه در نوار فیلتر و برندها', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_short_label' ) ), [], __( 'اختیاری؛ خالی بماند یعنی حذف خودکار پیشوند «گوشی » از نام دسته.', 'jaamstore' ) );
		$html .= $i->field_toggle( '_jaam_show_home_orb', __( 'نمایش در ردیف دسته‌های سریع صفحه اصلی', 'jaamstore' ), '1' === self::safe_str( self::meta( $term_id, '_jaam_show_home_orb' ) ) );
		$html .= $i->field_text( '_jaam_orb_order', __( 'ترتیب نمایش در ردیف گوی‌ها', 'jaamstore' ), self::safe_str( self::meta( $term_id, '_jaam_orb_order' ) ), [ 'type' => 'number', 'min' => 0 ] );
		$html .= '</div>';
		return $html;
	}

	public static function render_add(): void {
		echo self::fields_html( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی FieldRenderer داخلی.
	}

	/** در فرم ویرایش هسته، خروجی داخل یک ردیف جدول قرار می‌گیرد. */
	public static function render_edit( $term, $taxonomy = '' ): void {
		$term_id = is_object( $term ) && isset( $term->term_id ) ? (int) $term->term_id : 0;
		echo '<tr class="form-field jaam-term-fields"><th scope="row">' . esc_html__( 'تنظیمات نمایشی جم استور', 'jaamstore' ) . '</th><td>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::fields_html( $term_id ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</td></tr>';
	}

	public static function sanitize_orb_style( string $value ): string {
		$value = trim( $value );
		return isset( self::orb_styles()[ $value ] ) ? $value : '';
	}

	public static function save( int $term_id ): void {
		$nonce_raw = isset( $_POST['jaam_cat_nonce'] ) ? wp_unslash( $_POST['jaam_cat_nonce'] ) : null;
		if ( ! is_scalar( $nonce_raw ) || ! wp_verify_nonce( sanitize_text_field( (string) $nonce_raw ), 'jaam_cat_meta' ) ) {
			return;
		}
		$allowed = current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_product_terms' ) || current_user_can( 'manage_categories' );
		if ( ! $allowed ) {
			return;
		}
		if ( ! function_exists( 'update_term_meta' ) ) {
			return;
		}

		$text = static function ( string $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				return '';
			}
			$value = wp_unslash( $_POST[ $key ] );
			return is_scalar( $value ) ? ( function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $value ) : trim( strip_tags( (string) $value ) ) ) : '';
		};
		$image = static function ( string $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				return '';
			}
			return OptionsSchema::sanitize_image_value( wp_unslash( $_POST[ $key ] ) );
		};

		update_term_meta( $term_id, '_jaam_cat_art', $image( '_jaam_cat_art' ) );
		update_term_meta( $term_id, '_jaam_orb_style', self::sanitize_orb_style( $text( '_jaam_orb_style' ) ) );
		update_term_meta( $term_id, '_jaam_orb_cord', isset( $_POST['_jaam_orb_cord'] ) ? '1' : '0' );
		update_term_meta( $term_id, '_jaam_fallback_img', $image( '_jaam_fallback_img' ) );
		update_term_meta( $term_id, '_jaam_short_label', $text( '_jaam_short_label' ) );
		update_term_meta( $term_id, '_jaam_show_home_orb', isset( $_POST['_jaam_show_home_orb'] ) ? '1' : '0' );
		update_term_meta( $term_id, '_jaam_orb_order', (string) max( 0, (int) \JaamStore\Catalog\Normalizer::latin_digits( $text( '_jaam_orb_order' ) ) ) );
	}

	/* ---------------- getterهای مورد استفاده قالب/آداپتر ---------------- */

	public static function art_value( int $term_id ): string {
		return self::safe_str( self::meta( $term_id, '_jaam_cat_art' ) );
	}

	public static function art_url( int $term_id ): string {
		return StudioPresets::resolve_image_value( self::art_value( $term_id ) );
	}

	public static function orb_style( int $term_id ): string {
		return self::sanitize_orb_style( self::safe_str( self::meta( $term_id, '_jaam_orb_style' ) ) );
	}

	public static function orb_cord( int $term_id ): bool {
		return '1' === self::safe_str( self::meta( $term_id, '_jaam_orb_cord' ) );
	}

	public static function fallback_value( int $term_id ): string {
		return self::safe_str( self::meta( $term_id, '_jaam_fallback_img' ) );
	}

	public static function fallback_url( int $term_id ): string {
		return StudioPresets::resolve_image_value( self::fallback_value( $term_id ) );
	}

	/** عنوان کوتاه دسته: متای دستی ← نام دسته بدون پیشوند «گوشی ». */
	public static function short_label( int $term_id, string $category_name = '' ): string {
		$label = trim( self::safe_str( self::meta( $term_id, '_jaam_short_label' ) ) );
		if ( '' !== $label ) {
			return $label;
		}
		return trim( (string) preg_replace( '/^گوشی\s+/u', '', $category_name ) );
	}

	public static function show_home_orb( int $term_id ): bool {
		return '1' === self::safe_str( self::meta( $term_id, '_jaam_show_home_orb' ) );
	}

	public static function orb_order( int $term_id ): int {
		return max( 0, (int) self::meta( $term_id, '_jaam_orb_order' ) );
	}
}
