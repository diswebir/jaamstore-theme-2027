<?php
declare(strict_types=1);
/**
 * Account dashboard (JS-P6-T20, doc 03 §2.3): own orders only;
 * guest orders never link to an account in v1 (stated plainly).
 * @version 4.4.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$user = wp_get_current_user();
?>
<?php do_action('woocommerce_before_my_account'); ?>
<div class="account-intro">
    <h1>سلام <?php echo esc_html($user->display_name); ?></h1>
    <p>از اینجا سفارش‌ها، دانلودها و نشانی‌های خودتان را مدیریت کنید.
        سفارش مهمان به حساب متصل نمی‌شود و فقط با کد پیگیری و
        شماره موبایل قابل پیگیری است.</p>
</div>
<div class="account-cards">
    <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">
        <h2>سفارش‌های من</h2><p>وضعیت و جزئیات سفارش‌های شما</p></a>
    <a href="<?php echo esc_url(wc_get_account_endpoint_url('downloads')); ?>">
        <h2>دانلودها</h2><p>فایل‌های قابل دانلود سفارش‌ها</p></a>
    <a href="<?php echo esc_url(wc_get_account_endpoint_url('edit-address')); ?>">
        <h2>نشانی‌ها</h2><p>نشانی صورت‌حساب و ارسال</p></a>
    <a href="<?php echo esc_url(wc_get_account_endpoint_url('edit-account')); ?>">
        <h2>مشخصات حساب</h2><p>نام، ایمیل و رمز عبور</p></a>
</div>
<?php do_action('woocommerce_account_dashboard'); ?>
<?php do_action('woocommerce_after_my_account'); ?>
