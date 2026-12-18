<?php
declare(strict_types=1);

/**
 * Template Name: مجوزهای فروشگاه
 * Template Post Type: page
 *
 * Service page template (JS-P2-T41, phase-3 fix round 1
 * integration): registration is what makes the classic
 * #page_template dropdown render and the service metabox
 * follow the selected template (T47). Front rendering of the
 * structured service data (FAQ accordion/schema, terms
 * clauses, trust badges, contact cards) is phase 7
 * (template-parts/service/); until then this shell renders
 * the page title + content dynamically — no hard-coded page,
 * no fake structured output.
 *
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<?php get_header(); ?>
<main id="main" class="site-main service-page service-page--licenses" tabindex="-1">
<?php if (have_posts()) : ?>
    <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class(); ?>>
            <h1><?php the_title(); ?></h1>
            <div class="entry-content"><?php the_content(); ?></div>
        </article>
    <?php endwhile; ?>
<?php else : ?>
    <?php
    get_template_part('template-parts/ui/empty-state', null, [
        'icon' => 'search-x',
        'title' => __('محتوایی برای نمایش وجود ندارد.', 'jaamstore'),
        'action_label' => __('بازگشت به خانه', 'jaamstore'),
        'action_url' => home_url('/'),
    ]);
    ?>
<?php endif; ?>
</main>
<?php get_template_part('template-parts/ui/widget-area'); ?>
<?php get_footer(); ?>
<?php wp_footer(); ?>
</body>
</html>
