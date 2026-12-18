<?php if ( post_password_required() ) {
	return;} ?>
<section id="comments" class="journal-comments">
<?php if ( have_comments() ) : ?>
<h2><?php esc_html_e( 'دیدگاه‌ها', 'jaamstore' ); ?></h2>
<ol>
	<?php
	wp_list_comments(
		array(
			'style'       => 'ol',
			'avatar_size' => 40,
			'short_ping'  => true,
		)
	);
	?>
	</ol>
	<?php
	the_comments_pagination();
endif;
if ( comments_open() ) {
	comment_form(
		array(
			'title_reply'  => esc_html__( 'دیدگاه شما', 'jaamstore' ),
			'label_submit' => esc_html__( 'ارسال دیدگاه', 'jaamstore' ),
			'class_submit' => 'button yellow',
		)
	);
}
?>
</section>
