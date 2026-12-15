<?php
/**
 * صفحه مطالعه مقاله — نسخه کامل مجله (TOC، کنترل سایز فونت) در فاز ۷ ساخته می‌شود.
 *
 * @package JaamStore
 */

get_header();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part(
				'template-parts/ui/crumbs',
				null,
				[ 'items' => [ [ __( 'مجله جم', 'jaamstore' ), home_url( '/blog' ) ], get_the_title() ] ]
			);
			?>
			<article class="article-detail">
				<h1><?php the_title(); ?></h1>
				<?php if ( has_post_thumbnail() ) : ?>
					<?php the_post_thumbnail( 'jaam-article-cover', [ 'class' => 'article-cover', 'alt' => esc_attr( get_the_title() ) ] ); ?>
				<?php endif; ?>
				<div class="article-body">
					<?php the_content(); ?>
				</div>
			</article>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
