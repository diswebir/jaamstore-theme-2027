<?php
declare(strict_types=1);
/**
 * Cart page (JS-P6-T18, doc 03 §2.1): rendered directly from
 * WC()->cart; quantity 1..20 + stock cap, move-to-wishlist,
 * remove, sticky summary. Totals only from WooCommerce, never
 * computed in the client; mutations go through doc-01 REST
 * points (orders.js) with pending lock + server cart reply.
 *
 * @version 11.3.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
do_action('woocommerce_before_cart');
$cart = WC()->cart;
?>
<ol class="order-steps">
    <li aria-current="step"><span>۱</span> سبد خرید</li>
    <li><span>۲</span> مشخصات تحویل</li>
    <li><span>۳</span> ثبت درخواست</li>
</ol>
<p>موجودی تا لحظه ثبت سفارش رزرو نمی‌شود.</p>
<?php do_action('woocommerce_before_cart_table'); ?>
<div class="order-layout" id="jaam-cart">
    <section class="cart-items" aria-label="اقلام سبد">
    <?php do_action('woocommerce_before_cart_contents'); ?>
    <?php foreach ($cart->get_cart() as $key => $item) :
        $product = $item['data'];
        $max = 20;
        if ($product->managing_stock() && null !== $product->get_stock_quantity()
            && !$product->backorders_allowed()) {
            $max = max(1, min(20, (int) $product->get_stock_quantity()));
        }
        ?>
        <article class="cart-item" data-cart-item="<?php echo esc_attr($key); ?>">
            <a class="cart-thumb" href="<?php echo esc_url($product->get_permalink()); ?>">
                <?php echo $product->get_image('woocommerce_thumbnail'); // phpcs:ignore ?>
            </a>
            <div class="cart-description">
                <a href="<?php echo esc_url($product->get_permalink()); ?>">
                    <?php echo esc_html($product->get_name()); ?></a>
                <?php echo wc_get_formatted_cart_item_data($item); // phpcs:ignore ?>
                <?php do_action('woocommerce_after_cart_item_name', $item, $key); ?>
                <div class="cart-actions">
                    <span class="quantity">
                        <button type="button" data-cart-dec aria-label="کاهش تعداد"
                            <?php disabled($item['quantity'] <= 1); ?>>−</button>
                        <b data-cart-qty><?php echo esc_html((string) $item['quantity']); ?></b>
                        <button type="button" data-cart-inc aria-label="افزایش تعداد"
                            <?php disabled($item['quantity'] >= $max); ?>>+</button>
                    </span>
                    <button type="button" data-cart-wishlist
                        data-product-id="<?php echo (int) ($item['product_id'] ?? 0); ?>">
                        انتقال به علاقه‌مندی</button>
                    <button type="button" class="delete-item" data-cart-remove>حذف</button>
                </div>
                <p class="form-error" data-cart-error role="alert"></p>
            </div>
            <span class="money"><b data-cart-line>
                <?php echo wp_kses_post($cart->get_product_subtotal($product, $item['quantity'])); ?>
            </b></span>
        </article>
    <?php endforeach; ?>
    <?php do_action('woocommerce_cart_contents'); ?>
    <?php do_action('woocommerce_after_cart_contents'); ?>
    </section>
    <aside class="summary-wrap"><div class="summary-box">
        <h2>خلاصه سبد</h2>
        <div class="cost-line"><span>جمع اقلام</span>
            <b data-cart-subtotal><?php echo wp_kses_post(wc_price($cart->get_subtotal())); ?></b></div>
        <?php if ($cart->get_discount_total() > 0) : ?>
        <div class="cost-line"><span>تخفیف کوپن</span>
            <b data-cart-discount><?php echo wp_kses_post(wc_price($cart->get_discount_total())); ?></b></div>
        <?php endif; ?>
        <div class="cost-line total-line"><span>جمع سبد</span>
            <b data-cart-total><?php echo wp_kses_post(wc_price($cart->get_total('edit'))); ?></b></div>
        <p>هزینه ارسال هنگام ثبت سفارش بر اساس نشانی محاسبه می‌شود.</p>
        <?php foreach ($cart->get_applied_coupons() as $appliedCoupon) : ?>
        <div class="cost-line">
            <span>کوپن <?php echo esc_html($appliedCoupon); ?></span>
            <a href="<?php echo esc_url(wc_get_cart_remove_coupon_url($appliedCoupon)); ?>">حذف کوپن</a>
        </div>
        <?php endforeach; ?>
        <?php do_action('woocommerce_cart_coupon'); ?>
        <?php if (wc_coupons_enabled()) : ?>
        <form method="post" action="<?php echo esc_url(wc_get_cart_url()); ?>">
            <label>کد تخفیف
                <input name="coupon_code" dir="ltr" maxlength="64"></label>
            <button class="button" type="submit" name="apply_coupon"
                value="1">اعمال کوپن</button>
            <?php echo wp_nonce_field('woocommerce-cart', '_wpnonce', true, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field HTML. ?>
        </form>
        <?php endif; ?>
        <?php do_action('woocommerce_cart_actions'); ?>
        <a class="button" href="<?php echo esc_url(wc_get_checkout_url()); ?>">
            ادامه و ثبت مشخصات تحویل</a>
        <a class="back-cart" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">
            بازگشت به فروشگاه</a>
    </div></aside>
</div>
<?php do_action('woocommerce_after_cart_table'); ?>
<?php do_action('woocommerce_before_cart_collaterals'); ?>
<?php do_action('woocommerce_cart_collaterals'); ?>
<?php do_action('woocommerce_after_cart'); ?>
