<?php
// With latest posts as the front setting, WordPress treats page_for_posts as an ordinary page.
if ( get_queried_object_id() && get_queried_object_id() === (int) get_option( 'page_for_posts' ) && ! post_password_required() ) {
	get_template_part( 'template-parts/magazine/archive', null, array( 'standalone' => true ) );
	return;
}
get_header(); ?>
<main class="wrap inner-page" id="main">
<?php
while ( have_posts() ) :
	the_post();
	get_template_part( 'template-parts/ui/crumbs' );
	if ( jaam_settings( 'appearance' )['page_title'] ) {
		get_template_part( 'template-parts/ui/page-head' );
	}
	?>
	<article class="jaam-entry classic-page">
	<?php
	the_content();
	wp_link_pages();
	?>
	</article>
<?php endwhile; ?>
</main>
<?php get_footer(); ?>
