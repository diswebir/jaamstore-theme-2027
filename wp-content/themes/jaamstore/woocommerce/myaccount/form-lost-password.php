<?php
declare(strict_types=1);
/**
 * Lost password (JS-P6-T20): standard endpoint, uniform answer
 * for existing/missing email (anti-enumeration in core).
 * @version 9.2.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_lost_password_form');
?>
<form method="post" class="woocommerce-ResetPassword lost_reset_password form-panel">
    <p>نام کاربری یا ایمیل را بنویسید؛ اگر حسابی با آن باشد،
        لینک ساخت رمز تازه فرستاده می‌شود.</p>
    <p class="form-row form-row-wide">
        <label for="user_login">نام کاربری یا ایمیل</label>
        <input type="text" name="user_login" id="user_login"
               autocomplete="username" required>
    </p>
    <?php do_action('woocommerce_lostpassword_form'); ?>
    <p class="form-row">
        <input type="hidden" name="wc_reset_password" value="true">
        <button type="submit" class="button" value="فرستادن لینک">
            فرستادن لینک بازیابی</button>
    </p>
    <?php echo wp_nonce_field('lost_password', 'woocommerce-lost-password-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
</form>
<?php do_action('woocommerce_after_lost_password_form'); ?>
