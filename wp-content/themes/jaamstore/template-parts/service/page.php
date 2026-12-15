<?php get_header(); ?>
<main class="wrap inner-page service-page" id="main">
    <?php while (have_posts()) : the_post(); ?>
        <?php get_template_part('template-parts/ui/crumbs'); ?>
        <?php get_template_part('template-parts/ui/page-head'); ?>
        <div class="service-main">
            <?php if (!post_password_required()) { get_template_part('template-parts/service/'.$args['service']); } ?>
            <?php if ($args['service'] !== 'terms' || post_password_required()) : ?>
                <div class="jaam-entry"><?php the_content(); ?></div>
            <?php endif; ?>
        </div>
    <?php endwhile; ?>
</main>
<?php get_footer(); ?>
