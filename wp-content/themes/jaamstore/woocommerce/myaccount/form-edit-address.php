<?php
declare(strict_types=1);
/**
 * Edit address (JS-P6-T20): standard Woo fields/hooks.
 * @version 9.3.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$page_title = ('billing' === $load_address)
    ? __('نشانی صورت‌حساب', 'jaamstore')
    : __('نشانی ارسال', 'jaamstore');
do_action('woocommerce_before_edit_account_address_form');
do_action('woocommerce_before_edit_address_form');
?>
<form method="post" class="form-panel">
    <h2><?php echo esc_html($page_title); ?></h2>
    <?php do_action('woocommerce_before_edit_address_form_' . $load_address); ?>
    <div class="woocommerce-address-fields">
        <?php foreach ($address as $key => $field) {
            woocommerce_form_field($key, $field,
                wc_get_post_data_by_key($key, $field['value']));
        } ?>
        <?php do_action('woocommerce_after_edit_address_form_' . $load_address); ?>
        <p>
            <button type="submit" class="button" name="save_address"
                value="ذخیره">ذخیره نشانی</button>
            <?php echo wp_nonce_field('woocommerce-edit_address', 'woocommerce-edit-address-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
            <input type="hidden" name="action" value="edit_address">
        </p>
    </div>
</form>
<?php do_action('woocommerce_after_edit_address_form'); ?>
<?php do_action('woocommerce_after_edit_account_address_form'); ?>
