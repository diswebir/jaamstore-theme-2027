<?php
declare(strict_types=1);
/**
 * Login/register (JS-P6-T20, doc 03 §2.4): Woo/WP endpoints
 * only, uniform credential error, registration only when Woo
 * enables it, username derived from email (no second
 * enumeration path — field hidden when Woo generates it).
 * @version 9.9.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_customer_login_form');
?>
<div class="u-columns col2-set" id="customer_login">
    <div class="u-column1 col-1">
        <h2>ورود</h2>
        <form class="woocommerce-form woocommerce-form-login login form-panel"
              method="post" novalidate>
            <?php do_action('woocommerce_login_form_start'); ?>
            <p class="form-row form-row-wide">
                <label for="username">نام کاربری یا ایمیل</label>
                <input type="text" name="username" id="username"
                       autocomplete="username" required
                       value="<?php echo isset($_POST['username'])
                           ? esc_attr(wp_unslash($_POST['username'])) : ''; ?>">
            </p>
            <p class="form-row form-row-wide">
                <label for="password">رمز عبور</label>
                <input type="password" name="password" id="password"
                       autocomplete="current-password" required>
            </p>
            <?php do_action('woocommerce_login_form'); ?>
            <p class="form-row">
                <label><input name="rememberme" type="checkbox"
                    id="rememberme" value="forever"> مرا به خاطر بسپار</label>
                <?php echo wp_nonce_field('woocommerce-login', 'woocommerce-login-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
                <button type="submit" class="button" name="login"
                    value="ورود">ورود</button>
            </p>
            <p><a href="<?php echo esc_url(wp_lostpassword_url()); ?>">
                رمز عبور را فراموش کرده‌اید؟</a></p>
            <?php do_action('woocommerce_login_form_end'); ?>
        </form>
    </div>
    <?php if ('yes' === get_option('woocommerce_enable_myaccount_registration')) : ?>
    <div class="u-column2 col-2">
        <h2>ثبت‌نام</h2>
        <form method="post"
              class="woocommerce-form woocommerce-form-register register form-panel"
              <?php do_action('woocommerce_register_form_tag'); ?>>
            <?php do_action('woocommerce_register_form_start'); ?>
            <?php if ('no' === get_option(
                'woocommerce_registration_generate_username')) : ?>
            <p class="form-row form-row-wide">
                <label for="reg_username">نام کاربری</label>
                <input type="text" name="username" id="reg_username"
                       autocomplete="username" required>
            </p>
            <?php endif; ?>
            <p class="form-row form-row-wide">
                <label for="reg_email">ایمیل</label>
                <input type="email" name="email" id="reg_email"
                       autocomplete="email" required>
            </p>
            <?php if ('no' === get_option(
                'woocommerce_registration_generate_password')) : ?>
            <p class="form-row form-row-wide">
                <label for="reg_password">رمز عبور</label>
                <input type="password" name="password" id="reg_password"
                       autocomplete="new-password" required>
            </p>
            <?php endif; ?>
            <?php do_action('woocommerce_register_form'); ?>
            <p class="form-row">
                <?php echo wp_nonce_field('woocommerce-register', 'woocommerce-register-nonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
                <button type="submit" class="button" name="register"
                    value="ثبت‌نام">ثبت‌نام</button>
            </p>
            <?php do_action('woocommerce_register_form_end'); ?>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php do_action('woocommerce_after_customer_login_form'); ?>
