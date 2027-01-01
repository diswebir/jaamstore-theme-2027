<?php
use JaamStore\Magazine\Journal;
use JaamStore\UI\Icons;
$item = $args['item'] ?? null;
if ( ! ( $item instanceof \WP_Post ) ) {
	return;
}
$featured = ! empty( $args['featured'] );
$topics   = get_the_category( $item->ID );
?>
<a class="<?php echo $featured ? 'article-card article-feature' : 'article-card'; ?>" href="<?php echo esc_url( get_permalink( $item ) ); ?>">
	<div class="article-image"><?php echo get_the_post_thumbnail( $item, $featured ? 'jaam-article-cover' : 'jaam-article-card' ); ?></div>
	<div class="article-preview">
		<div class="article-meta">
			<?php
			if ( $topics ) :
				?>
				<span class="article-tag"><?php echo esc_html( $topics[0]->name ); ?></span><?php endif; ?>
			<time datetime="<?php echo esc_attr( get_post_time( 'c', false, $item ) ); ?>"><?php echo wp_kses( Icons::get( 'calendar-days', 15 ), \JaamStore\UI\Icons::allowed() ), esc_html( Journal::date( get_post_time( 'Y-m-d', false, $item ) ) ); ?></time>
		</div>
		<h2><?php echo esc_html( get_the_title( $item ) ); ?></h2>
		<p><?php echo esc_html( trim( str_replace( array( '🔥', '✨' ), '', wp_strip_all_tags( get_the_excerpt( $item ) ) ) ) ); ?></p>
		<span class="read-more">
		<?php
		esc_html_e( 'خواندن مقاله', 'jaamstore' );
		echo wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() );
		?>
		</span>
	</div>
</a>
