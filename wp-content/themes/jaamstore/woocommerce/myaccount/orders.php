<?php
declare(strict_types=1);
/**
 * Account orders (JS-P6-T20): only the customer's own orders
 * (Woo query); another customer's id never appears here.
 * @version 9.5.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_account_orders', $has_orders);
if ($has_orders) : ?>
<table class="woocommerce-orders-table shop_table">
    <thead><tr>
        <th>سفارش</th><th>تاریخ</th><th>وضعیت</th><th>مبلغ</th><th>اقدام</th>
    </tr></thead>
    <tbody>
    <?php foreach ($customer_orders->orders as $order) :
        if (!is_object($order)) {
            continue; // Woo hands order objects; theme never fetches.
        } ?>
        <tr>
            <td><a href="<?php echo esc_url($order->get_view_order_url()); ?>">
                #<?php echo esc_html($order->get_order_number()); ?></a></td>
            <td><?php echo esc_html(wc_format_datetime($order->get_date_created())); ?></td>
            <td><?php echo esc_html(class_exists('JaamStoreCore\\Orders\\OrderStatusRegistrar')
                ? \JaamStoreCore\Orders\OrderStatusRegistrar::label(
                    (string) $order->get_status())
                : (string) $order->get_status()); ?></td>
            <td><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
            <td><?php foreach (wc_get_account_orders_actions($order) as $action) : ?>
                <a class="button" href="<?php echo esc_url($action['url']); ?>">
                    <?php echo esc_html($action['name']); ?></a>
            <?php endforeach; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php do_action('woocommerce_before_account_orders_pagination'); ?>
<?php if (1 < $customer_orders->max_num_pages) : ?>
    <div class="woocommerce-pagination">
        <?php if (1 !== $current_page) : ?>
        <a class="button" href="<?php echo esc_url(wc_get_endpoint_url(
            'orders', $current_page - 1)); ?>">قبلی</a>
        <?php endif; ?>
        <?php if ((int) $customer_orders->max_num_pages !== $current_page) : ?>
        <a class="button" href="<?php echo esc_url(wc_get_endpoint_url(
            'orders', $current_page + 1)); ?>">بعدی</a>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php else : ?>
    <p>هنوز سفارشی ثبت نکرده‌اید.</p>
    <a class="button" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">
        رفتن به فروشگاه</a>
<?php endif;
do_action('woocommerce_after_account_orders', $has_orders);
