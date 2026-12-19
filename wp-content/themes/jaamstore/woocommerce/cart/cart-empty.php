<?php
declare(strict_types=1);
/**
 * Empty cart (JS-P6-T18): standard empty state + shop return.
 *
 * @version 7.0.1
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_cart_is_empty');
get_template_part('template-parts/ui/empty-state', null, [
    'icon' => 'shopping-cart',
    'title' => __('سبد خرید شما خالی است.', 'jaamstore'),
    'action_label' => __('بازگشت به فروشگاه', 'jaamstore'),
    'action_url' => wc_get_page_permalink('shop'),
]);
