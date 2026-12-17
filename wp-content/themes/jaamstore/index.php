<?php
declare(strict_types=1);

/**
 * Fallback template. Real page templates land in phases 4–7; this file
 * only guarantees a readable, fully dynamic page (no hard-coded post,
 * product or page) and a standard empty state when there is no content
 * or WooCommerce/core is degraded.
 *
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="<?php echo esc_attr(apply_filters('jaamstore_theme_color', '#ffda20')); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e('پرش به محتوای اصلی', 'jaamstore'); ?></a>
<main id="main" class="site-main" tabindex="-1">
<?php
// Exactly one <h1> per page and excerpts in listings (audit r3 SEO):
// singular = the post title + full content; listing/archive/search/
// home = one page-level <h1>, post titles as <h2>, excerpt only.
$jaam_singular = is_singular();
if (!$jaam_singular) :
    if (is_search()) {
        /* translators: %s: search query. */
        $jaam_page_title = sprintf(__('نتایج جستجو برای: %s', 'jaamstore'), get_search_query());
    } elseif (is_archive()) {
        $jaam_page_title = get_the_archive_title();
    } elseif (is_404()) {
        $jaam_page_title = __('صفحه پیدا نشد', 'jaamstore');
    } else {
        $jaam_page_title = get_bloginfo('name');
    }
    ?>
    <h1><?php echo esc_html($jaam_page_title); ?></h1>
<?php endif; ?>
<?php if (have_posts()) : ?>
    <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class(); ?>>
            <?php if ($jaam_singular) : ?>
                <h1><?php the_title(); ?></h1>
                <div class="entry-content"><?php the_content(); ?></div>
            <?php else : ?>
                <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                <div class="entry-summary"><?php the_excerpt(); ?></div>
            <?php endif; ?>
        </article>
    <?php endwhile; ?>
    <?php the_posts_pagination(); ?>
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
<?php wp_footer(); ?>
</body>
</html>
