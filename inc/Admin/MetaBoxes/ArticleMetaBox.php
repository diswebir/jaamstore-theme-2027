<?php
/**
 * jaamstore — متاباکس کلاسیک نوشته‌های مجله جم
 *
 * مقاله ویژه بالای مجله، عنوان کوتاه مگامنو، زمان مطالعه دستی و
 * فعال/غیرفعال‌سازی فهرست مطالب خودکار (TOC از تگ‌های H2/H3).
 *
 * @package JaamStore
 */

namespace JaamStore\Admin\MetaBoxes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ArticleMetaBox {

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_post', array( __CLASS__, 'add' ) );
		add_action( 'save_post_post', array( __CLASS__, 'save' ) );
	}

	/**
	 * افزودن متاباکس در ستون کناری.
	 */
	public static function add( \WP_Post $post ): void {
		add_meta_box(
			'jaam_article_settings',
			__( 'تنظیمات مقاله جم استور', 'jaamstore' ),
			array( __CLASS__, 'render' ),
			'post',
			'side',
			'default'
		);
	}

	/**
	 * رندر متاباکس.
	 */
	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'jaam_article_meta', 'jaam_article_nonce' );

		$featured = (bool) get_post_meta( $post->ID, '_jaam_is_featured_post', true );
		$short    = get_post_meta( $post->ID, '_jaam_menu_short_title', true );
		$reading  = (int) get_post_meta( $post->ID, '_jaam_reading_time', true );
		$toc      = get_post_meta( $post->ID, '_jaam_enable_toc', true );
		$toc      = '' === $toc ? true : (bool) $toc;
		?>
		<div class="jaam-metabox">
			<label class="jaam-check" style="display:flex;margin-bottom:12px">
				<input type="checkbox" name="jaam_is_featured" value="1" <?php checked( $featured ); ?>>
				<span><?php esc_html_e( 'مقاله ویژه بالای مجله (کارت عریض طلایی بالای /blog)', 'jaamstore' ); ?></span>
			</label>

			<label class="jaam-field">
				<span><?php esc_html_e( 'عنوان کوتاه در مگامنو', 'jaamstore' ); ?></span>
				<input type="text" name="jaam_menu_short_title" value="<?php echo esc_attr( $short ); ?>">
				<small><?php esc_html_e( 'اختیاری — برای نمایش خلاصه‌تر در ستون مقالات مگامنو.', 'jaamstore' ); ?></small>
			</label>

			<label class="jaam-field jaam-field-sm">
				<span><?php esc_html_e( 'زمان مطالعه (دقیقه)', 'jaamstore' ); ?></span>
				<input type="number" name="jaam_reading_time" min="0" value="<?php echo $reading ? (int) $reading : ''; ?>">
				<small><?php esc_html_e( 'در صورت خالی، خودکار از تعداد کلمات ÷ ۲۰۰ محاسبه می‌شود.', 'jaamstore' ); ?></small>
			</label>

			<label class="jaam-check" style="display:flex">
				<input type="checkbox" name="jaam_enable_toc" value="1" <?php checked( $toc ); ?>>
				<span><?php esc_html_e( 'فهرست مطالب خودکار (TOC از تگ‌های H2/H3) فعال باشد', 'jaamstore' ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * ذخیره امن.
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jaam_article_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jaam_article_nonce'] ) ), 'jaam_article_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_jaam_is_featured_post', ! empty( $_POST['jaam_is_featured'] ) );
		update_post_meta( $post_id, '_jaam_menu_short_title', sanitize_text_field( wp_unslash( $_POST['jaam_menu_short_title'] ?? '' ) ) );
		update_post_meta( $post_id, '_jaam_reading_time', max( 0, (int) ( $_POST['jaam_reading_time'] ?? 0 ) ) );
		update_post_meta( $post_id, '_jaam_enable_toc', ! empty( $_POST['jaam_enable_toc'] ) );
	}
}
