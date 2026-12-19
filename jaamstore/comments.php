<?php
/**
 * دیدگاه‌های نوشته (فاز ۷ گام ۱) — فقط وقتی دیدگاه باز است یا دیدگاهی هست
 * از single.php صدا زده می‌شود؛ با تایپوگرافی قالب.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;

if ( post_password_required() ) {
	return;
}
?>
<section class="comments-area" id="comments">
	<?php if ( have_comments() ) : ?>
		<h2>
			<?php
			$comments_count = get_comments_number();
			printf(
				/* translators: %s: تعداد دیدگاه‌ها */
				esc_html( _n( '%s دیدگاه', '%s دیدگاه', $comments_count, 'jaamstore' ) ),
				esc_html( Normalizer::fa( (string) $comments_count ) )
			);
			?>
		</h2>

		<ol class="comment-list">
			<?php
			wp_list_comments(
				array(
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 48,
					'format'      => 'html5',
				)
			);
			?>
		</ol>

		<?php
		if ( function_exists( 'paginate_comments_links' ) ) {
			paginate_comments_links(
				array(
					'prev_text' => __( 'دیدگاه‌های قدیمی‌تر', 'jaamstore' ),
					'next_text' => __( 'دیدگاه‌های جدیدتر', 'jaamstore' ),
				)
			);
		}
		?>
	<?php endif; ?>

	<?php
	if ( ! comments_open() && (int) get_comments_number() > 0 ) :
		?>
		<p class="no-comments"><?php esc_html_e( 'دیدگاه‌ها برای این نوشته بسته شده‌اند.', 'jaamstore' ); ?></p>
		<?php
	endif;

	comment_form(
		array(
			'title_reply'       => __( 'دیدگاهتان را بنویسید', 'jaamstore' ),
			/* translators: %s: مقدار جای‌گذاری‌شده در رشته ترجمه */
			'title_reply_to'    => __( 'پاسخ به دیدگاه %s', 'jaamstore' ),
			'cancel_reply_link' => __( 'لغو پاسخ', 'jaamstore' ),
			'label_submit'      => __( 'ثبت دیدگاه', 'jaamstore' ),
			'class_submit'      => 'button yellow',
			'comment_field'     => '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'دیدگاه', 'jaamstore' ) . '</label><textarea id="comment" name="comment" rows="5" required></textarea></p>',
			'logged_in_as'      => '<p class="logged-in-as">' . sprintf(
				/* translators: %s: نام کاربر واردشده */
				esc_html__( 'وارد شده‌اید با نام %s.', 'jaamstore' ),
				'<a href="' . esc_url( admin_url( 'profile.php' ) ) . '">' . esc_html( wp_get_current_user()->display_name ) . '</a>'
			) . '</p>',
			'must_log_in'       => '<p class="must-log-in">' . sprintf(
				/* translators: %s: URL صفحه ورود */
				esc_html__( 'برای دیدگاه گذاشتن باید <a href="%s">وارد شوید</a>.', 'jaamstore' ),
				esc_url( wp_login_url( get_permalink() ) )
			) . '</p>',
			'login_required'    => true,
		)
	);
	?>
</section>
