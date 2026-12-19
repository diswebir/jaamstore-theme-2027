<?php
/**
 * کارت مقاله (ArticleCard رفرنس — magazine.tsx).
 *
 * $args:
 *  - post_id: شناسه مقاله (پیش‌فرض: پست جاری حلقه)
 *  - featured: true برای کارت عریض طلایی بالای آرشیو مجله
 *
 * مشترک آرشیو مجله، مطالب مرتبط تک‌مقاله و تیزر صفحه اصلی.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\Magazine\ArticlePresenter;
use JaamStore\UI\Icons;

$card_post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : ( function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0 );
$featured     = ! empty( $args['featured'] );

if ( $card_post_id <= 0 ) {
	return;
}

$permalink  = function_exists( 'get_permalink' ) ? (string) get_permalink( $card_post_id ) : '';
$card_title = function_exists( 'get_the_title' ) ? (string) get_the_title( $card_post_id ) : '';
$category   = ArticlePresenter::primary_category( $card_post_id );
$date_label = ArticlePresenter::date_label( $card_post_id );
$excerpt    = ArticlePresenter::excerpt_for_post( $card_post_id );
$thumb      = '';
if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
	$thumb = (string) get_the_post_thumbnail_url( $card_post_id, 'jaam-article-card' );
	if ( '' === $thumb ) {
		$thumb = (string) get_the_post_thumbnail_url( $card_post_id, 'medium_large' );
	}
}
$search_text = trim( $card_title . ' ' . $category['name'] . ' ' . $excerpt );
?>
<a
	class="article-card<?php echo $featured ? ' article-feature' : ''; ?>"
	href="<?php echo esc_url( $permalink ); ?>"
	data-jaam-article-card
	data-jaam-search-text="<?php echo esc_attr( $search_text ); ?>"
>
	<div class="article-image">
		<?php if ( '' !== $thumb ) : ?>
			<img width="460" height="260" src="<?php echo esc_url( $thumb ); ?>" alt="" loading="<?php echo $featured ? 'eager' : 'lazy'; ?>">
		<?php endif; ?>
	</div>
	<div class="article-preview">
		<div class="article-meta">
			<?php if ( '' !== $category['name'] ) : ?>
				<span class="article-tag"><?php echo esc_html( Normalizer::fa( $category['name'] ) ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $date_label ) : ?>
				<time>
					<?php echo Icons::get( 'calendar-days', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php echo esc_html( $date_label ); ?>
				</time>
			<?php endif; ?>
		</div>
		<h2><?php echo esc_html( Normalizer::fa( $card_title ) ); ?></h2>
		<?php if ( '' !== $excerpt ) : ?>
			<p><?php echo esc_html( $excerpt ); ?>…</p>
		<?php endif; ?>
		<span class="read-more">
			<?php esc_html_e( 'خواندن مقاله', 'jaamstore' ); ?>
			<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</span>
	</div>
</a>
