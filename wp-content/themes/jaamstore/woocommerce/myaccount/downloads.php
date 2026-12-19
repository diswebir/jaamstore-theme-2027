<?php
declare(strict_types=1);
/**
 * Downloads (JS-P6-T20): Woo download permissions only; no
 * parallel download route, expiry/cap respected by Woo.
 * @version 7.8.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$downloads = WC()->customer->get_downloadable_products();
$has_downloads = (bool) $downloads;
do_action('woocommerce_before_account_downloads', $has_downloads);
if ($has_downloads) {
    do_action('woocommerce_before_available_downloads');
    do_action('woocommerce_available_downloads', $downloads);
    do_action('woocommerce_after_available_downloads');
} else {
    echo '<p>' . esc_html__('دانلودی در دسترس نیست.', 'jaamstore') . '</p>'
        . '<a class="button" href="'
        . esc_url(wc_get_page_permalink('shop')) . '">رفتن به فروشگاه</a>';
}
do_action('woocommerce_after_account_downloads', $has_downloads);
