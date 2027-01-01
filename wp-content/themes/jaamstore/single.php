<?php
use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Catalog\Normalizer;
use JaamStore\Magazine\{ContentParser, Journal};
use JaamStore\Meta;
use JaamStore\Navigation\MegaMenuResolver as Nav;
if ( ! is_singular( 'post' ) ) {
	get_template_part( 'index' );
	return;
}
get_header(); ?>
<main class="wrap inner-page" id="main">
<?php
while ( have_posts() ) :
	the_post();
	get_template_part( 'template-parts/ui/crumbs' );
	if ( post_password_required() ) {
		the_content();
		continue;
	}
	ob_start();
	the_content();
	$html   = ob_get_clean();
	$parsed = Meta::page( 'enable_toc' ) === '0' ? array(
		'html' => $html,
		'toc'  => array(),
	) : ContentParser::parse( $html );
	$topics = get_the_category();
	?>
<div class="read-layout">
	<aside class="read-sidebar">
		<div class="type-size"><?php echo esc_html( jaam_label( 'journal', 'size' ) ); ?><div>
			<button data-delta="-1" aria-label="<?php esc_attr_e( 'کوچک‌تر', 'jaamstore' ); ?>">−</button><b aria-live="polite">۱۷</b>
			<button data-delta="1" aria-label="<?php esc_attr_e( 'بزرگ‌تر', 'jaamstore' ); ?>">+</button>
		</div></div>
		<?php
		if ( $parsed['toc'] && jaam_settings( 'appearance' )['toc'] ) :
			ob_start();
			?>
		<nav aria-label="<?php esc_attr_e( 'فهرست مطالب', 'jaamstore' ); ?>">
			<?php foreach ( $parsed['toc'] as $entry ) : ?>
			<a class="toc-<?php echo esc_attr( strtolower( $entry['level'] ) ); ?>" href="#<?php echo esc_attr( $entry['id'] ); ?>"><?php echo esc_html( $entry['title'] ); ?></a>
		<?php endforeach; ?>
		</nav>
			<?php $toc = ob_get_clean(); ?>
		<div class="toc"><h3><?php echo esc_html( jaam_label( 'journal', 'toc' ) ); ?></h3><?php echo wp_kses_post( $toc ); ?></div>
		<details class="toc-mobile"><summary><?php echo esc_html( jaam_label( 'journal', 'toc' ) ); ?></summary><?php echo wp_kses_post( $toc ); ?></details>
		<?php endif; ?>
	</aside>
	<article class="article-detail">
		<div class="article-meta">
		<?php
		if ( $topics ) :
			?>
			<a class="article-tag" href="<?php echo esc_url( get_category_link( $topics[0] ) ); ?>"><?php echo esc_html( $topics[0]->name ); ?></a><?php endif; ?>
		<time datetime="<?php echo esc_attr( get_post_time( 'c' ) ); ?>"><?php echo esc_html( Journal::date( get_post_time( 'Y-m-d' ) ) ); ?></time>
		<span><?php echo esc_html( Normalizer::fa( (string) ArticleMetaBox::minutes( get_the_ID() ) ) ); ?> <?php esc_html_e( 'دقیقه مطالعه', 'jaamstore' ); ?></span>
		</div>
		<h1><?php the_title(); ?></h1>
		<?php the_post_thumbnail( 'jaam-article-cover', array( 'class' => 'article-cover' ) ); ?>
		<div class="article-body jaam-entry">
		<?php
		$allowed           = wp_kses_allowed_html( 'post' );
		$allowed['iframe'] = array_fill_keys( array( 'src', 'width', 'height', 'allowfullscreen', 'loading', 'title', 'frameborder', 'sandbox', 'referrerpolicy', 'class', 'id' ), true );
		$safe_html         = wp_kses( $parsed['html'], $allowed );
		if ( str_contains( $safe_html, '<iframe' ) && class_exists( '\WP_HTML_Tag_Processor' ) ) {
			$hosts = array( 'aparat.com', 'youtube.com', 'youtube-nocookie.com', 'google.com', 'neshan.org', 'balad.ir' );
			$tags  = new \WP_HTML_Tag_Processor( $safe_html );
			while ( $tags->next_tag( 'iframe' ) ) {
				$src    = (string) $tags->get_attribute( 'src' );
				$scheme = strtolower( (string) wp_parse_url( $src, PHP_URL_SCHEME ) );
				$host   = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
				$ok     = false;
				if ( 'https' === $scheme && '' !== $host ) {
					foreach ( $hosts as $allowed_host ) {
						if ( $host === $allowed_host || str_ends_with( $host, '.' . $allowed_host ) ) {
							$ok = true;
							break;
						}
					}
				}
				if ( $ok ) {
					$tags->set_attribute( 'sandbox', 'allow-scripts allow-same-origin allow-presentation' );
					$tags->set_attribute( 'referrerpolicy', 'no-referrer' );
					$tags->set_attribute( 'loading', 'lazy' );
				} else {
					$tags->remove_attribute( 'src' );
				}
			}
			$safe_html = $tags->get_updated_html();
		}
		echo $safe_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses and iframe host/sandbox processor above.
		wp_link_pages();
		?>
		</div>
		<div class="article-end"><a href="<?php echo esc_url( Nav::route( 'blog' ) ); ?>"><?php echo esc_html( jaam_label( 'journal', 'all_posts' ) ); ?></a><a href="#jaam-top"><?php echo esc_html( jaam_label( 'general', 'back' ) ); ?></a></div>
		<?php
		jaam_placement( 'article' );
		if ( jaam_settings( 'appearance' )['comments'] && ( comments_open() || get_comments_number() ) ) {
			comments_template();
		}
		?>
	</article>
</div>
	<?php
	$related = $topics && jaam_dimension( 'related_posts' ) ? get_posts(
		array(
			'category__in' => wp_list_pluck( $topics, 'term_id' ),
			'exclude'      => array( get_the_ID() ),
			'numberposts'  => jaam_dimension( 'related_posts' ),
			'has_password' => false,
		)
	) : array();
	if ( $related ) :
		?>
<section class="related-posts"><h2><?php echo esc_html( jaam_label( 'journal', 'related' ) ); ?></h2><div class="article-grid">
		<?php
		foreach ( $related as $item ) {
			get_template_part( 'template-parts/magazine/card', null, array( 'item' => $item ) );
		}
		?>
</div></section>
		<?php
	endif;
endwhile;
?>
</main>
<?php get_footer(); ?>
