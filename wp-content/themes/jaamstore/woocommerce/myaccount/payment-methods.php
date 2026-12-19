<?php
declare(strict_types=1);
/**
 * Payment methods (JS-P6-T20): standard Woo saved methods.
 * @version 11.3.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$saved_methods = wc_get_customer_saved_methods_list(get_current_user_id());
$has_methods = (bool) $saved_methods;
do_action('woocommerce_before_account_payment_methods', $has_methods);
if ($has_methods) : ?>
<table class="woocommerce-MyAccount-paymentMethods shop_table">
    <thead><tr>
        <?php foreach (wc_get_account_payment_methods_columns()
                       as $column_id => $column_name) : ?>
        <th><?php echo esc_html($column_name); ?></th>
        <?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($saved_methods as $methods) :
        foreach ($methods as $method) : ?>
        <tr>
            <?php foreach (wc_get_account_payment_methods_columns()
                           as $column_id => $column_name) : ?>
            <td><?php
                if ('method' === $column_id) {
                    echo esc_html($method['method']['brand'] ?? '');
                    if (!empty($method['method']['last4'])) {
                        echo ' …' . esc_html($method['method']['last4']);
                    }
                } elseif ('expires' === $column_id) {
                    echo esc_html($method['expires'] ?? '');
                } elseif ('actions' === $column_id) {
                    foreach ($method['actions'] as $action) {
                        echo '<a class="button" href="'
                            . esc_url($action['url']) . '">'
                            . esc_html($action['name']) . '</a> ';
                    }
                } else {
                    do_action('woocommerce_account_payment_methods_column_'
                        . $column_id, $method);
                }
            ?></td>
            <?php endforeach; ?>
        </tr>
    <?php endforeach; endforeach; ?>
    </tbody>
</table>
<?php else : ?>
    <p>روش پرداخت ذخیره‌شده‌ای وجود ندارد.</p>
<?php endif;
if (WC()->payment_gateways->get_available_payment_gateways()) : ?>
    <a class="button" href="<?php echo esc_url(
        wc_get_endpoint_url('add-payment-method')); ?>">
        افزودن روش پرداخت</a>
<?php endif;
do_action('woocommerce_after_account_payment_methods', $has_methods);
