<?php
/**
 * خلاصه سفارش حالت «درخواست» (OrderSummary رفرنس — orders.tsx).
 *
 * $args:
 *  - checkout: true در صفحه تسویه (پیش‌نمایش اقلام + دکمه ثبت فرم #order)
 *  - cart_url / checkout_url: لینک‌های بازگشت و ادامه
 *
 * مقادیر عددی با `assets/js/orders.js` از state پر می‌شوند؛ رندر سرور
 * حالت اولیه صفر است.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$checkout      = ! empty( $args['checkout'] );
$cart_url      = isset( $args['cart_url'] ) ? (string) $args['cart_url'] : home_url( '/cart' );
$checkout_url  = isset( $args['checkout_url'] ) ? (string) $args['checkout_url'] : home_url( '/checkout' );
$shipping_note = trim( (string) jaam_option( 'orders', 'shipping_note', '' ) );
if ( '' === $shipping_note ) {
	$shipping_note = __( 'پس از هماهنگی', 'jaamstore' );
}
?>
<aside class="summary-wrap">
	<div class="summary-box">
		<h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2>

		<?php if ( $checkout ) : ?>
			<div data-jaam-summary-items></div>
		<?php endif; ?>

		<div class="cost-line">
			<span><?php esc_html_e( 'تعداد کالاها', 'jaamstore' ); ?></span>
			<b data-jaam-summary-count><?php echo esc_html( Normalizer::fa( '0' ) ); ?> <?php esc_html_e( 'عدد', 'jaamstore' ); ?></b>
		</div>
		<div class="cost-line">
			<span><?php esc_html_e( 'هزینه ارسال', 'jaamstore' ); ?></span>
			<b><?php esc_html_e( 'پس از هماهنگی', 'jaamstore' ); ?></b>
		</div>
		<div class="cost-line total-line">
			<span><?php esc_html_e( 'جمع تقریبی', 'jaamstore' ); ?></span>
			<span class="money">
				<b data-jaam-summary-total><?php echo esc_html( Normalizer::fa( '0' ) ); ?></b>
				<small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small>
			</span>
		</div>
		<p>
			<?php echo Icons::get( 'info', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php esc_html_e( 'به دلیل تغییرات قیمت و موجودی، مبلغ نهایی پس از استعلام مشخص می‌شود.', 'jaamstore' ); ?>
		</p>

		<?php if ( $checkout ) : ?>
			<button type="submit" form="order" class="button yellow" data-jaam-checkout-submit>
				<span data-jaam-checkout-submit-label><?php esc_html_e( 'ثبت درخواست سفارش', 'jaamstore' ); ?></span>
				<?php echo Icons::get( 'arrow-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</button>
			<a class="back-cart" href="<?php echo esc_url( $cart_url ); ?>">
				<?php echo Icons::get( 'arrow-right', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'بازگشت به سبد خرید', 'jaamstore' ); ?>
			</a>
		<?php else : ?>
			<a href="<?php echo esc_url( $checkout_url ); ?>" class="button yellow">
				<?php esc_html_e( 'ادامه و ثبت درخواست', 'jaamstore' ); ?>
				<?php echo Icons::get( 'arrow-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		<?php endif; ?>
	</div>

	<?php get_template_part( 'template-parts/ui/support-link' ); ?>
</aside>
