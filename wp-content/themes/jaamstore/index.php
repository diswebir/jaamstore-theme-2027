<?php get_header(); ?><main class="wrap"><?php if (have_posts()) {
    while (have_posts()) {
        the_post();
        get_template_part('template-parts/ui/page-head', null, ['title' => get_the_title()]);
        echo '<article class="jaam-rich">';
        the_content();
        echo '</article>';
    }
    the_posts_navigation();
} else {
    get_template_part('template-parts/ui/empty-state');
} ?></main><?php get_footer();
