<?php
declare(strict_types=1);

/**
 * Shop / product-category / product-tag archive (phase 1 interim).
 *
 * Without this override WooCommerce serves its own archive template,
 * which has NO skip-link and a #main without tabindex="-1" (audit r3
 * QA live finding on /shop/). This shell keeps the same contract as
 * index.php / woo-classic.php — skip-link to a focusable #main,
 * exactly one <h1> — and renders the classic Woo loop dynamically
 * (no hard-coded product/category). Phase 5 replaces this shell with
 * the real shop design; the skip-link/#main contract stays.
 *
 * Standard WooCommerce hooks fire in the default template's order
 * (fix round 4, WP-woo #2): woocommerce_before_main_content
 * (breadcrumb + structured data; WooCompat removes Woo's duplicate
 * main#main wrapper callbacks), woocommerce_shop_loop_header
 * (page title + archive descriptions), before/after_shop_loop,
 * woocommerce_after_main_content and woocommerce_sidebar (the
 * classic widget area via sidebar-shop.php). Plugins hooked into
 * any of these run here exactly as on the default template.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package JaamStore
 * @version 8.6.0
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
 * @hooked WC_Structured_Data::generate_website_data() - 30
 * (woocommerce_output_content_wrapper is removed by WooCompat:
 * this shell prints its own main#main.)
 */
do_action('woocommerce_before_main_content');

/**
 * Hook: woocommerce_shop_loop_header.
 *
 * @hooked woocommerce_product_taxonomy_archive_header - 10
 * (page <h1> title + taxonomy/product archive descriptions)
 */
do_action('woocommerce_shop_loop_header');

if (function_exists('woocommerce_product_loop') && woocommerce_product_loop()) {
    /**
     * Hook: woocommerce_before_shop_loop.
     *
     * @hooked woocommerce_output_all_notices - 10
     * @hooked woocommerce_result_count - 20
     * @hooked woocommerce_catalog_ordering - 30
     */
    do_action('woocommerce_before_shop_loop');
    woocommerce_product_loop_start();
    if (wc_get_loop_prop('total')) {
        while (have_posts()) {
            the_post();
            /**
             * Hook: woocommerce_shop_loop.
             */
            do_action('woocommerce_shop_loop');
            wc_get_template_part('content', 'product');
        }
    }
    woocommerce_product_loop_end();
    /**
     * Hook: woocommerce_after_shop_loop.
     *
     * @hooked woocommerce_pagination - 10
     */
    do_action('woocommerce_after_shop_loop');
} else {
    if (function_exists('wc_print_notices')) {
        wc_print_notices();
    }
    /**
     * Hook: woocommerce_no_products_found.
     *
     * @hooked wc_no_products_found - 10
     */
    do_action('woocommerce_no_products_found');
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
