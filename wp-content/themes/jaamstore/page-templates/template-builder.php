<?php
/* Template Name: تمام عرض المنتور با هدر و فوتر جم استور */
get_header(); ?>
<main id="main" class="jaam-builder">
<?php
while ( have_posts() ) :
	the_post();
	the_content();
	wp_link_pages();
endwhile;
?>
</main>
<?php get_footer(); ?>
