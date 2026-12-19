<?php
declare(strict_types=1);
/**
 * Classic checkout, mode 2 (JS-P6-T21, doc 03 §3): standard Woo
 * fields/tax/shipping/coupon/terms/account hooks only — the
 * theme adds presentation, no parallel fields or validation.
 * Mode 1 never reaches this template; endpoints outrank mode.
 *
 * @version 9.4.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_checkout_form', $checkout);
if (!$checkout->is_registration_enabled()
    && $checkout->is_registration_required()
    && !is_user_logged_in()) {
    echo esc_html(apply_filters(
        'woocommerce_checkout_must_be_logged_in_message',
        __('برای ثبت سفارش باید وارد حساب شوید.', 'jaamstore')));
    return;
}
?>
<ol class="order-steps">
    <li class="complete"><span>۱</span> سبد خرید</li>
    <li aria-current="step"><span>۲</span> مشخصات تحویل</li>
    <li><span>۳</span> پرداخت</li>
</ol>
<form name="checkout" method="post" class="checkout woocommerce-checkout form-panel"
      action="<?php echo esc_url(wc_get_checkout_url()); ?>"
      enctype="multipart/form-data">
    <?php if ($checkout->get_checkout_fields()) : ?>
        <?php do_action('woocommerce_checkout_before_customer_details'); ?>
        <div class="col2-set" id="customer_details">
            <div class="col-1"><?php do_action('woocommerce_checkout_billing'); ?></div>
            <div class="col-2"><?php do_action('woocommerce_checkout_shipping'); ?></div>
        </div>
        <?php do_action('woocommerce_checkout_after_customer_details'); ?>
    <?php endif; ?>
    <?php do_action('woocommerce_checkout_before_order_review_heading'); ?>
    <h3 id="order_review_heading"><?php esc_html_e('سفارش شما', 'jaamstore'); ?></h3>
    <?php do_action('woocommerce_checkout_before_order_review'); ?>
    <div id="order_review" class="woocommerce-checkout-review-order">
        <?php do_action('woocommerce_checkout_order_review'); ?>
    </div>
    <?php do_action('woocommerce_checkout_after_order_review'); ?>
</form>
<?php do_action('woocommerce_after_checkout_form', $checkout); ?>
