<?php
/**
 * تیزر تازه‌های مجله در صفحه اصلی (mag-tease رفرنس — home.tsx).
 *
 * $args:
 *  - magazine: خروجی HomepageResolver::magazine() — ['title','url','count','category_id']
 *
 * کارت‌ها از پارتی مشترک `magazine/article-card` می‌آیند (فاز ۷)؛ اگر
 * نوشته‌ای نباشد بخش مخفی می‌شود (رفتار خالی ایمن پلن 01).
 *
 * @package JaamStore
 */

$magazine = isset( $args['magazine'] ) && is_array( $args['magazine'] ) ? $args['magazine'] : array();
$count    = isset( $magazine['count'] ) ? max( 1, (int) $magazine['count'] ) : 3;

$query_args = array(
	'post_type'           => 'post',
	'post_status'         => 'publish',
	'posts_per_page'      => $count,
	'ignore_sticky_posts' => true,
);
if ( ! empty( $magazine['category_id'] ) ) {
	$query_args['cat'] = (int) $magazine['category_id'];
}
$teaser_query = new WP_Query( $query_args );
if ( ! $teaser_query->have_posts() ) {
	return;
}
?>
<section class="mag-tease">
	<?php
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title' => isset( $magazine['title'] ) ? (string) $magazine['title'] : __( 'تازه‌های مجله جم', 'jaamstore' ),
			'icon'  => 'book-open',
			'href'  => isset( $magazine['url'] ) ? (string) $magazine['url'] : '',
			'label' => __( 'همه مقاله‌ها', 'jaamstore' ),
		)
	);
	?>
	<div class="article-grid">
		<?php
		while ( $teaser_query->have_posts() ) :
			$teaser_query->the_post();
			get_template_part(
				'template-parts/magazine/article-card',
				null,
				array( 'post_id' => get_the_ID() )
			);
		endwhile;
		?>
	</div>
</section>
<?php wp_reset_postdata(); ?>
