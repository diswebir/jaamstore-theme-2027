<?php
declare(strict_types=1);

/**
 * Single product (phase 1 interim).
 *
 * Same reason as archive-product.php: WooCommerce's own template has
 * no skip-link and a #main without tabindex="-1" (audit r3 QA). This
 * shell keeps the index.php / woo-classic.php contract and renders
 * the classic single-product part dynamically. The product title
 * inside content-single-product is the page's single <h1>. Phase 5
 * replaces this shell; the skip-link/#main contract stays.
 *
 * Standard WooCommerce hooks fire in the default template's order
 * (fix round 4, WP-woo #2): woocommerce_before_main_content
 * (breadcrumb; WooCompat removes Woo's duplicate main#main wrapper
 * callbacks), woocommerce_after_main_content and
 * woocommerce_sidebar (the classic widget area via
 * sidebar-shop.php). Notices print through
 * woocommerce_before_single_product inside content-single-product.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package JaamStore
 * @version 1.6.4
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
/**
 * Hook: woocommerce_before_main_content.
 *
 * @hooked woocommerce_breadcrumb - 20
 * (woocommerce_output_content_wrapper is removed by WooCompat:
 * this shell prints its own main#main.)
 */
do_action('woocommerce_before_main_content');

while (have_posts()) {
    the_post();
    wc_get_template_part('content', 'single-product');
}

/**
 * Hook: woocommerce_after_main_content.
 * (woocommerce_output_content_wrapper_end is removed by
 * WooCompat; this shell closes its own main#main below.)
 */
do_action('woocommerce_after_main_content');
?>
</main>
<?php
/**
 * Hook: woocommerce_sidebar.
 *
 * @hooked woocommerce_get_sidebar - 10 (sidebar-shop.php:
 * the classic jaamstore-widgets area)
 */
do_action('woocommerce_sidebar');
wp_footer();
?>
</body>
</html>
