<?php
declare(strict_types=1);
/**
 * Edit account (JS-P6-T20): standard Woo fields/hooks.
 * @version 11.0.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_edit_account_form');
?>
<form class="woocommerce-EditAccountForm edit-account form-panel"
      action="" method="post"
      <?php do_action('woocommerce_edit_account_form_tag'); ?>>
    <?php do_action('woocommerce_edit_account_form_start'); ?>
    <p class="form-row form-row-first">
        <label for="account_first_name">نام</label>
        <input type="text" name="account_first_name"
               id="account_first_name" autocomplete="given-name"
               value="<?php echo esc_attr($user->first_name); ?>" required>
    </p>
    <p class="form-row form-row-last">
        <label for="account_last_name">نام خانوادگی</label>
        <input type="text" name="account_last_name"
               id="account_last_name" autocomplete="family-name"
               value="<?php echo esc_attr($user->last_name); ?>" required>
    </p>
    <p class="form-row form-row-wide">
        <label for="account_display_name">نام نمایشی</label>
        <input type="text" name="account_display_name"
               id="account_display_name"
               value="<?php echo esc_attr($user->display_name); ?>" required>
    </p>
    <p class="form-row form-row-wide">
        <label for="account_email">ایمیل</label>
        <input type="email" name="account_email" id="account_email"
               autocomplete="email"
               value="<?php echo esc_attr($user->user_email); ?>" required>
    </p>
    <?php do_action('woocommerce_edit_account_form_fields'); ?>
    <fieldset>
        <legend>تغییر رمز عبور</legend>
        <p class="form-row form-row-wide">
            <label for="password_current">رمز فعلی</label>
            <input type="password" name="password_current"
                   id="password_current" autocomplete="current-password">
        </p>
        <p class="form-row form-row-wide">
            <label for="password_1">رمز تازه</label>
            <input type="password" name="password_1" id="password_1"
                   autocomplete="new-password">
        </p>
        <p class="form-row form-row-wide">
            <label for="password_2">تکرار رمز تازه</label>
            <input type="password" name="password_2" id="password_2"
                   autocomplete="new-password">
        </p>
    </fieldset>
    <?php do_action('woocommerce_edit_account_form'); ?>
    <p>
        <?php echo wp_nonce_field('save_account_details', 'save-account-details-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
        <button type="submit" class="button" name="save_account_details"
            value="ذخیره">ذخیره تغییرات</button>
        <input type="hidden" name="action" value="save_account_details">
    </p>
    <?php do_action('woocommerce_edit_account_form_end'); ?>
</form>
<?php do_action('woocommerce_after_edit_account_form'); ?>
