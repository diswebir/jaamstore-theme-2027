<?php
declare(strict_types=1);
/**
 * Template Name: علاقه‌مندی‌ها
 * Template Post Type: page
 *
 * Wishlist (JS-P6-T19, doc 03 §2.2): max 100, Persian counter,
 * empty state + suggestion rail; grid/counter filled by
 * orders.js from GET /state + catalog ids (session truth is
 * core, doc 01). Variable products link to the product page,
 * never straight to cart; deleted items show a status label.
 *
 * @package JaamStore
 */
if (!defined('ABSPATH')) {
    exit;
}
get_header();
?>
<main id="main" class="site-main order-page" tabindex="-1">
    <h1><?php the_title(); ?></h1>
    <p><span data-wishlist-count>۰</span> محصول در علاقه‌مندی‌ها</p>
    <div id="jaam-wishlist" data-rest-base="<?php echo esc_url(rest_url('jaamstore/v1')); ?>" data-nonce="<?php echo esc_attr(
        wp_create_nonce('wp_rest')); ?>">
        <div class="wishlist-grid" data-wishlist-grid></div>
        <div data-wishlist-empty hidden>
            <?php get_template_part('template-parts/ui/empty-state', null, [
                'icon' => 'heart',
                'title' => __('هنوز محصولی به علاقه‌مندی‌ها اضافه نکرده‌اید.',
                    'jaamstore'),
                'action_label' => __('بازگشت به فروشگاه', 'jaamstore'),
                'action_url' => wc_get_page_permalink('shop'),
            ]); ?>
        </div>
        <p class="form-error" data-wishlist-error role="alert"></p>
    </div>
</main>
<?php get_template_part('template-parts/ui/widget-area'); ?>
<?php get_footer(); ?>
