<?php
declare(strict_types=1);

/**
 * Shop sidebar (fix round 4, merchant M1 / WP-woo #2).
 *
 * WooCommerce's woocommerce_sidebar hook calls get_sidebar('shop')
 * by default; this template is what it finds, rendering the
 * classic jaamstore-widgets area below the shop/single main
 * content. A child theme may override this file like any other
 * sidebar template.
 *
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}

get_template_part('template-parts/ui/widget-area');
