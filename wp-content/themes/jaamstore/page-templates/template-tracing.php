<?php
declare(strict_types=1);
/**
 * Template Name: پیگیری سفارش
 * Template Post Type: page
 *
 * Order tracing (doc 03 §5): POST only via orders.js to
 * /orders/trace; code+mobile never in the URL. Guest orders
 * are traced here and never linked to an account in v1.
 *
 * @package JaamStore
 */
if (!defined('ABSPATH')) {
    exit;
}
get_header();
?>
<main id="main" class="site-main order-page" tabindex="-1">
    <section class="tracking-area">
        <div class="tracking-title">
            <h1><?php the_title(); ?></h1>
            <p>کد پیگیری و شماره موبایل ثبت‌شده در سفارش را بنویسید.</p>
        </div>
        <form id="jaam-trace-form" class="form-panel" novalidate data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
            <label>کد پیگیری
                <input name="code" dir="ltr" required maxlength="40"
                       autocomplete="off" placeholder="JM…">
            </label>
            <label>شماره موبایل
                <input name="mobile" dir="ltr" required inputmode="tel"
                       maxlength="24" placeholder="09123456789">
            </label>
            <button class="button" type="submit">پیگیری سفارش</button>
            <p class="form-error" data-trace-error role="alert"></p>
        </form>
        <div class="tracking-result" data-trace-result hidden aria-live="polite" tabindex="-1"></div>
        <p>کد پیگیری را گم کرده‌اید؟ با فروشگاه تماس بگیرید تا پس از
            احراز هویت، کد تازه صادر شود؛ کد قبلی باطل می‌شود.</p>
    </section>
</main>
<?php get_template_part('template-parts/ui/widget-area'); ?>
<?php get_footer(); ?>
