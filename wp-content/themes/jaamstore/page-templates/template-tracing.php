<?php
/* Template Name: پیگیری سفارش */
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
get_header();
$defaultCode = isset($_GET['code']) ? Normalizer::digits(sanitize_text_field((string) wp_unslash($_GET['code']))) : '';
?>
<main class="wrap inner-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => ['پیگیری سفارش']]); ?>
    <div class="tracking-area">
        <div class="tracking-title">
            <div class="empty-symbol"><?php echo Icons::get('package-check', 33); ?></div>
            <h1>پیگیری سفارش</h1>
            <p>کد پیگیری و شماره موبایل زمان ثبت درخواست را وارد کنید.</p>
        </div>
        <form class="form-panel" data-trace-form novalidate>
            <label>
                کد پیگیری
                <input required name="code" placeholder="کد دریافتی پس از ثبت درخواست" dir="ltr" maxlength="32" value="<?php echo esc_attr($defaultCode); ?>" data-initial-focus>
            </label>
            <label>
                شماره موبایل
                <input required name="phone" placeholder="۰۹۱۲۱۲۳۴۵۶۷" type="tel" inputmode="tel" dir="ltr" maxlength="15">
            </label>
            <p class="form-error" data-form-error role="alert" hidden></p>
            <button class="button yellow" data-trace-submit>
                پیگیری درخواست <?php echo Icons::get('arrow-left', 18); ?>
            </button>
        </form>
        <div class="tracking-result" data-trace-result role="status" hidden></div>
        <p>برای پیگیری سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.</p>
        <?php get_template_part('template-parts/orders/support'); ?>
    </div>
</main>
<?php get_footer(); ?>
