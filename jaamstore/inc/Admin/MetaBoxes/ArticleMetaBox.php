<?php
declare( strict_types=1 );
/**
 * متاباکس کلاسیک نوشته‌های مجله جم — «تنظیمات مقاله جم استور».
 *
 * پلن فاز ۲ گام ۳: مقاله ویژه بالای مجله، عنوان کوتاه در مگامنو، زمان مطالعه
 * دستی (خالی = خودکار در فاز ۷) و فعال/غیرفعال‌سازی فهرست مطالب خودکار.
 *
 * @package JaamStore
 * @subpackage Admin\MetaBoxes
 */

namespace JaamStore\Admin\MetaBoxes;

class ArticleMetaBox {

	use FieldRenderer;

	public static function register(): void {
		add_action( 'add_meta_boxes_post', [ __CLASS__, 'add_box' ] );
		add_action( 'save_post_post', [ __CLASS__, 'save' ], 10 );
	}

	public static function add_box(): void {
		add_meta_box(
			'jaam-article-settings',
			__( 'تنظیمات مقاله جم استور', 'jaamstore' ),
			[ __CLASS__, 'render' ],
			'post',
			'side',
			'default'
		);
	}

	private static function meta( int $id, string $key ) {
		$value = get_post_meta( $id, $key, true );
		return false === $value ? '' : $value;
	}

	public static function render( $post ): void {
		$id = (int) $post->ID;
		wp_nonce_field( 'jaam_article_meta', 'jaam_article_nonce' );

		$i = new self();
		$html = '<div class="jaam-metabox">';
		$html .= $i->field_toggle( '_jaam_is_featured_post', __( 'مقاله ویژه بالای مجله جم', 'jaamstore' ), '1' === self::safe_str( self::meta( $id, '_jaam_is_featured_post' ) ), __( 'در کارت عریض طلایی بالای صفحه /blog نمایش داده می‌شود.', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_menu_short_title', __( 'عنوان کوتاه در مگامنو', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_menu_short_title' ) ), [], __( 'اختیاری؛ برای نمایش خلاصه‌تر در ستون مقالات مگامنو.', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_reading_time', __( 'زمان مطالعه دستی (دقیقه)', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_reading_time' ) ), [ 'type' => 'number', 'min' => 0 ], __( 'اختیاری؛ خالی بماند یعنی محاسبه خودکار از تعداد کلمات متن (÷ ۲۰۰). دسته‌بندی‌های نوشته در بالای صفحه مجله به‌صورت کپسول موضوعی نمایش داده می‌شوند.', 'jaamstore' ) );
		// فهرست مطالب پیش‌فرض فعال است؛ فقط وقتی صریحاً ۰ ذخیره شده خاموش است.
		$html .= $i->field_toggle( '_jaam_enable_toc', __( 'فهرست مطالب خودکار (TOC)', 'jaamstore' ), '0' !== self::safe_str( self::meta( $id, '_jaam_enable_toc' ) ), __( 'از تیترهای H2/H3 متن ویرایشگر کلاسیک ساخته می‌شود.', 'jaamstore' ) );
		$html .= '</div>';

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی FieldRenderer داخلی قالب.
	}

	public static function sanitize_reading_time( $value ): string {
		// ارقام فارسی/عربی هم عددند (۱۲ ← 12)؛ قبلاً بی‌صدا ۰/خالی می‌شدند.
		if ( is_string( $value ) ) {
			$value = \JaamStore\Catalog\Normalizer::latin_digits( $value );
		}
		$minutes = is_numeric( $value ) ? (int) $value : 0;
		if ( $minutes < 0 ) {
			$minutes = 0;
		}
		if ( $minutes > 999 ) {
			$minutes = 999;
		}
		return $minutes > 0 ? (string) $minutes : '';
	}

	public static function save( int $post_id ): void {
		$nonce_raw = isset( $_POST['jaam_article_nonce'] ) ? wp_unslash( $_POST['jaam_article_nonce'] ) : null;
		if ( ! is_scalar( $nonce_raw ) || ! wp_verify_nonce( sanitize_text_field( (string) $nonce_raw ), 'jaam_article_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_jaam_is_featured_post', isset( $_POST['_jaam_is_featured_post'] ) ? '1' : '0' );

		$short_title_raw = isset( $_POST['_jaam_menu_short_title'] ) ? wp_unslash( $_POST['_jaam_menu_short_title'] ) : '';
		$short_title = is_scalar( $short_title_raw ) ? sanitize_text_field( (string) $short_title_raw ) : '';
		update_post_meta( $post_id, '_jaam_menu_short_title', $short_title );

		$reading = isset( $_POST['_jaam_reading_time'] ) ? self::sanitize_reading_time( wp_unslash( $_POST['_jaam_reading_time'] ) ) : '';
		update_post_meta( $post_id, '_jaam_reading_time', $reading );

		update_post_meta( $post_id, '_jaam_enable_toc', isset( $_POST['_jaam_enable_toc'] ) ? '1' : '0' );
	}

	/* ---------------- getterها ---------------- */

	public static function is_featured( int $post_id ): bool {
		return '1' === self::safe_str( self::meta( $post_id, '_jaam_is_featured_post' ) );
	}

	public static function menu_short_title( int $post_id, string $fallback = '' ): string {
		$value = trim( self::safe_str( self::meta( $post_id, '_jaam_menu_short_title' ) ) );
		return '' !== $value ? $value : $fallback;
	}

	public static function reading_time_value( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_reading_time' ) );
	}

	public static function toc_enabled( int $post_id ): bool {
		return '0' !== self::safe_str( self::meta( $post_id, '_jaam_enable_toc' ) );
	}
}
