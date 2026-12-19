<?php
declare(strict_types=1);
/**
 * Order-received (JS-P6-T21/T23): Woo receipt in both modes,
 * valid order key only; failed payment offers retry on the
 * same order; refresh creates no second order/notification.
 *
 * @version 11.2.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
?>
<div class="woocommerce-order">
<?php if ($order) : ?>
    <?php do_action('woocommerce_before_thankyou', $order->get_id()); ?>
    <?php if ($order->has_status('failed')) : ?>
        <p class="woocommerce-notice woocommerce-notice--error">
            پرداخت انجام نشد؛ سفارش شما ثبت شده و قابل پرداخت است.</p>
        <p><a href="<?php echo esc_url($order->get_checkout_payment_url()); ?>"
              class="button pay">تلاش دوباره پرداخت</a>
           <?php if (is_user_logged_in()) : ?>
           <a href="<?php echo esc_url(wc_get_page_permalink('myaccount')); ?>"
              class="button">حساب کاربری</a>
           <?php endif; ?></p>
    <?php else : ?>
        <?php wc_get_template('checkout/order-received.php',
            ['order' => $order]); ?>
        <ul class="woocommerce-order-overview order_details">
            <li>شماره سفارش: <strong>
                <?php echo esc_html($order->get_order_number()); ?></strong></li>
            <li>تاریخ: <strong>
                <?php echo esc_html(wc_format_datetime($order->get_date_created())); ?></strong></li>
            <li>مبلغ: <strong>
                <?php echo wp_kses_post($order->get_formatted_order_total()); ?></strong></li>
            <?php if ($order->get_payment_method_title()) : ?>
            <li>روش پرداخت: <strong>
                <?php echo esc_html($order->get_payment_method_title()); ?></strong></li>
            <?php endif; ?>
        </ul>
    <?php endif; ?>
    <?php do_action('woocommerce_thankyou_' . $order->get_payment_method(),
        $order->get_id()); ?>
    <?php do_action('woocommerce_thankyou', $order->get_id()); ?>
<?php else : ?>
    <?php wc_get_template('checkout/order-received.php', ['order' => false]); ?>
<?php endif; ?>
</div>
