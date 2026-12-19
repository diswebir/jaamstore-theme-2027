<?php get_header(); ?>
<main class="wrap" id="main">
<?php
if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		?>
	<article <?php post_class(); ?>>
			<?php if ( is_singular() ) : ?>
				<?php
				if ( ! is_front_page() ) {
					get_template_part( 'template-parts/ui/crumbs' );
				}
				?>
				<?php get_template_part( 'template-parts/ui/page-head' ); ?>
		<div class="jaam-entry"><?php the_content(); ?></div>
	<?php else : ?>
		<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
		<?php the_excerpt(); ?>
	<?php endif; ?>
	</article>
		<?php
	endwhile;
	the_posts_pagination(); else :
		?>
		<?php get_template_part( 'template-parts/ui/empty-state' ); ?>
	<?php endif; ?>
</main>
<?php get_footer(); ?>
