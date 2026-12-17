<?php
declare(strict_types=1);

/**
 * Classic cart/checkout template (phase 1 interim, step 1 §5.3).
 *
 * WooCompat::template_include() serves this template on the dynamic
 * is_cart()/is_checkout() routes — including order-pay/order-received
 * — so a stock WooCommerce block cart/checkout page never renders its
 * dead block markup. Page content is deliberately NOT rendered here;
 * the classic shortcode handlers run explicitly through
 * WooCompat::render_cart()/render_checkout(). Phase 6 page templates
 * replace this interim shell; the render_* contract stays.
 *
 * @package JaamStore
 */

use JaamStore\Setup\WooCompat;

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
<?php if (have_posts()) : ?>
    <?php while (have_posts()) : the_post(); ?>
        <h1><?php the_title(); ?></h1>
    <?php endwhile; ?>
<?php endif; ?>
<?php
if (WooCompat::is_cart_route()) {
    WooCompat::render_cart();
} else {
    WooCompat::render_checkout();
}
?>
</main>
<?php get_template_part('template-parts/ui/widget-area'); ?>
<?php wp_footer(); ?>
</body>
</html>
