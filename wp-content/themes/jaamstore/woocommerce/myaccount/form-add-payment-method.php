<?php
declare(strict_types=1);
/**
 * Add payment method (JS-P6-T20): standard Woo gateway form.
 * @version 10.9.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_add_payment_method_form');
?>
<form id="add_payment_method" method="post" class="form-panel">
    <div id="payment" class="woocommerce-Payment">
        <ul class="wc_payment_methods payment_methods methods">
        <?php
        if (!empty($available_gateways)) {
            foreach ($available_gateways as $gateway) {
                wc_get_template('checkout/payment-method.php',
                    ['gateway' => $gateway]);
            }
        } else {
            echo '<li>' . esc_html__(
                'درگاه پرداختی در دسترس نیست.', 'jaamstore') . '</li>';
        }
        ?>
        </ul>
        <div class="form-row">
            <?php echo wp_nonce_field('woocommerce-add-payment-method', 'woocommerce-add-payment-method-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
            <button type="submit" class="button" id="place_order"
                value="افزودن روش پرداخت">افزودن روش پرداخت</button>
            <input type="hidden" name="woocommerce_add_payment_method"
                   value="1">
        </div>
    </div>
<?php do_action('woocommerce_add_payment_method_form_bottom'); ?>
</form>
<?php do_action('woocommerce_after_add_payment_method_form'); ?>
