<?php
// Any future classic page (about, installments, careers…) gets the standard
// shell: crumbs, page head and the Vazirmatn typography box.
get_header();
the_post();
?>
<main class="wrap inner-page">
    <?php get_template_part('template-parts/ui/crumbs'); ?>
    <?php get_template_part('template-parts/ui/page-head', null, ['title' => get_the_title()]); ?>
    <article <?php post_class('jaam-rich'); ?>>
        <?php the_content(); ?>
        <?php wp_link_pages(); ?>
    </article>
</main>
<?php get_footer(); ?>
