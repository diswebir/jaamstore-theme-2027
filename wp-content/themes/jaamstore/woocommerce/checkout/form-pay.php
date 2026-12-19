<?php
declare(strict_types=1);
/**
 * Order-pay (JS-P6-T21/T23): Woo handler + order-key rules run
 * in both panel modes; failed payment keeps the order payable
 * with a Persian retry path. No order data without valid key
 * (Woo enforces before this template).
 *
 * @version 10.9.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$totals = $order->get_order_item_totals();
?>
<form id="order_review" method="post" class="form-panel">
    <h2>پرداخت سفارش</h2>
    <?php if ($order->has_status('failed')) : ?>
    <p class="woocommerce-notice woocommerce-notice--error">
        پرداخت قبلی ناموفق بود؛ سفارش همچنان قابل پرداخت است.
        برای تلاش دوباره پرداخت، روش پرداخت را انتخاب کنید.</p>
    <?php endif; ?>
    <table class="shop_table">
        <thead><tr><th>محصول</th><th>جمع</th></tr></thead>
        <tbody>
        <?php foreach ($order->get_items() as $item_id => $item) : ?>
            <?php
            // Woo item filters + meta (fix3 #10, pinned template):
            // a plugin-hidden item stays hidden on order-pay too.
            if (!apply_filters('woocommerce_order_item_visible', true, $item)) {
                continue;
            }
            ?>
            <tr class="<?php echo esc_attr(apply_filters('woocommerce_order_item_class', 'order_item', $item, $order)); ?>">
                <td><?php echo wp_kses_post(apply_filters('woocommerce_order_item_name', $item->get_name(), $item, false)); ?>
                    <?php echo apply_filters('woocommerce_order_item_quantity_html', ' <strong class="product-quantity">&times;&nbsp;' . esc_html((string) $item->get_quantity()) . '</strong>', $item); // phpcs:ignore ?>
                    <?php do_action('woocommerce_order_item_meta_start', $item_id, $item, $order, false); ?>
                    <?php wc_display_item_meta($item); ?>
                    <?php do_action('woocommerce_order_item_meta_end', $item_id, $item, $order, false); ?>
                </td>
                <td><?php echo $order->get_formatted_line_subtotal($item); // phpcs:ignore ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
        <?php foreach ($totals as $total) : ?>
            <tr><th><?php echo esc_html($total['label']); ?></th>
                <td><?php echo wp_kses_post($total['value']); ?></td></tr>
        <?php endforeach; ?>
        </tfoot>
    </table>
    <?php do_action('woocommerce_pay_order_before_payment'); ?>
    <div id="payment">
        <?php if ($order->needs_payment()) : ?>
            <ul class="wc_payment_methods payment_methods methods">
            <?php
            if (!empty($available_gateways)) {
                foreach ($available_gateways as $gateway) {
                    wc_get_template('checkout/payment-method.php',
                        ['gateway' => $gateway]);
                }
            } else {
                echo '<li>' . esc_html(apply_filters(
                    'woocommerce_no_available_payment_methods_message',
                    __('درگاه پرداختی در دسترس نیست؛ با فروشگاه تماس بگیرید.',
                        'jaamstore'))) . '</li>';
            }
            ?>
            </ul>
        <?php endif; ?>
        <div class="form-row">
            <input type="hidden" name="woocommerce_pay" value="1">
            <?php echo wp_nonce_field('woocommerce-pay', '_wpnonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
            <?php do_action('woocommerce_pay_order_before_submit'); ?>
            <?php echo apply_filters('woocommerce_pay_order_button_html',
                '<button type="submit" class="button alt" id="place_order" value="'
                . esc_attr($order_button_text) . '" data-value="'
                . esc_attr($order_button_text) . '">'
                . esc_html($order_button_text) . '</button>'); // phpcs:ignore ?>
            <?php do_action('woocommerce_pay_order_after_submit'); ?>
        </div>
    </div>
</form>
