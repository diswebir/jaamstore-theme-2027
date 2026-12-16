<?php
/**
 * تیزر تازه‌های مجله در صفحه اصلی (mag-tease رفرنس — home.tsx).
 *
 * $args:
 *  - magazine: خروجی HomepageResolver::magazine() — ['title','url','count','category_id']
 *
 * کارت مقاله کامل در فاز ۷ (مجله) می‌آید؛ این نسخه مینیمال همان ساختار
 * ArticleCard رفرنس را با داده وردپرس پر می‌کند. اگر نوشته‌ای نباشد بخش
 * مخفی می‌شود (رفتار خالی ایمن پلن 01).
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$magazine = isset( $args['magazine'] ) && is_array( $args['magazine'] ) ? $args['magazine'] : [];
$count = isset( $magazine['count'] ) ? max( 1, (int) $magazine['count'] ) : 3;

$query_args = [
	'post_type'           => 'post',
	'post_status'         => 'publish',
	'posts_per_page'      => $count,
	'ignore_sticky_posts' => true,
];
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
		[
			'title' => isset( $magazine['title'] ) ? (string) $magazine['title'] : __( 'تازه‌های مجله جم', 'jaamstore' ),
			'icon'  => 'book-open',
			'href'  => isset( $magazine['url'] ) ? (string) $magazine['url'] : '',
			'label' => __( 'همه مقاله‌ها', 'jaamstore' ),
		]
	);
	?>
	<div class="article-grid">
		<?php
		while ( $teaser_query->have_posts() ) :
			$teaser_query->the_post();
			$terms = get_the_terms( get_the_ID(), 'category' );
			$tag = $terms && ! is_wp_error( $terms ) ? (string) $terms[0]->name : '';
			$thumb = get_the_post_thumbnail_url( get_the_ID(), 'medium_large' );
			$excerpt = wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 18, '…' );
			?>
		<a class="article-card" href="<?php echo esc_url( get_permalink() ); ?>">
			<div class="article-image">
				<?php if ( $thumb ) : ?>
				<img width="460" height="260" src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy">
				<?php endif; ?>
			</div>
			<div class="article-preview">
				<div class="article-meta">
					<?php if ( '' !== $tag ) : ?>
					<span class="article-tag"><?php echo esc_html( $tag ); ?></span>
					<?php endif; ?>
					<time>
						<?php echo Icons::get( 'calendar-days', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<?php echo esc_html( Normalizer::fa( get_the_date() ) ); ?>
					</time>
				</div>
				<h2><?php echo esc_html( Normalizer::fa( get_the_title() ) ); ?></h2>
				<p><?php echo esc_html( Normalizer::fa( $excerpt ) ); ?></p>
				<span class="read-more">
					<?php esc_html_e( 'خواندن مقاله', 'jaamstore' ); ?>
					<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</span>
			</div>
		</a>
		<?php endwhile; ?>
	</div>
</section>
<?php wp_reset_postdata(); ?>
