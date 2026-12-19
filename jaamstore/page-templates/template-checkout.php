<?php
/**
 * Template Name: ثبت سفارش
 *
 * صفحه «ثبت درخواست سفارش» (CheckoutPage رفرنس — orders.tsx) در دو حالت تب
 * سفارش‌ها:
 *  - request: فرم سه‌فیلدی + خلاصه با پیش‌نمایش اقلام (orders.js)؛ موفقیت
 *    با کد JM و دکمه کپی؛ سبد خالی حالت خالی استاندارد.
 *  - online: فرم استاندارد تسویه ووکامرس داخل قاب مراحل + خلاصه سمت سرور؛
 *    در اندپوینت order-received کد پیگیری متای سفارش نمایش داده می‌شود.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

$order_mode = (string) jaam_option( 'orders', 'mode', 'request' );
$cart_url   = jaam_page_url( 'cart', '/cart' );

$success_message = (string) jaam_option( 'orders', 'success_message', '' );
if ( '' === trim( $success_message ) ) {
	$success_message = __( 'درخواست شما ثبت شد؛ کارشناسان جم استور برای تأیید موجودی و هماهنگی ارسال با شما تماس می‌گیرند.', 'jaamstore' );
}

// حالت آنلاین: سفارش برگشتی از درگاه (order-received) کد پیگیری دارد.
$received_code = '';
$online_cart   = null;
if ( 'online' === $order_mode ) {
	if ( function_exists( 'WC' ) && WC() && isset( WC()->cart ) && WC()->cart ) {
		$online_cart = WC()->cart;
	}
	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) && function_exists( 'get_query_var' ) && function_exists( 'wc_get_order' ) ) {
		$received    = get_query_var( 'order-received' );
		$received_id = is_array( $received ) ? (int) ( $received[0] ?? 0 ) : (int) $received;
		if ( $received_id > 0 ) {
			$received_order = wc_get_order( $received_id );
			if ( $received_order && method_exists( $received_order, 'get_meta' ) ) {
				$received_code = (string) $received_order->get_meta( '_jaam_tracking_code' );
			}
		}
	}
}
?>
<main id="main-content">
	<div class="wrap inner-page order-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array(
					array( __( 'سبد خرید', 'jaamstore' ), $cart_url ),
					__( 'ثبت درخواست', 'jaamstore' ),
				),
				'auto'  => false,
			)
		);

		if ( 'online' === $order_mode ) :
			?>
			<?php get_template_part( 'template-parts/orders/order-steps', null, array( 'step' => $received_code ? 2 : 1 ) ); ?>

			<?php if ( '' !== $received_code ) : ?>
				<div class="success-box">
					<?php echo Icons::get( 'circle-check-big', 48 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<h1><?php esc_html_e( 'سفارش شما ثبت شد', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'پرداخت با موفقیت انجام شد. کد پیگیری سفارش:', 'jaamstore' ); ?></p>
					<div class="code-box">
						<span><?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?></span>
						<strong dir="ltr"><?php echo esc_html( $received_code ); ?></strong>
						<button type="button" data-jaam-copy-code="<?php echo esc_attr( $received_code ); ?>" aria-label="<?php esc_attr_e( 'کپی کد پیگیری', 'jaamstore' ); ?>">
							<?php echo Icons::get( 'clipboard', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</button>
					</div>
					<a class="button dark" href="<?php echo esc_url( jaam_page_url( 'tracing', '/tracing' ) ); ?>">
						<?php esc_html_e( 'پیگیری درخواست', 'jaamstore' ); ?>
						<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				</div>

			<?php elseif ( null !== $online_cart && ! $online_cart->is_empty() ) : ?>
				<?php
				get_template_part(
					'template-parts/ui/page-head',
					null,
					array( 'title' => __( 'ثبت سفارش', 'jaamstore' ) )
				);
				?>
				<div class="order-layout">
					<div class="form-panel">
						<?php
						if ( function_exists( 'wc_get_template_part' ) ) {
							wc_get_template_part( 'checkout/form' );
						}
						?>
					</div>
					<aside class="summary-wrap">
						<div class="summary-box">
							<h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2>
							<?php foreach ( $online_cart->get_cart() as $cart_item ) : ?>
								<?php
								$wc_product = isset( $cart_item['data'] ) && $cart_item['data'] ? $cart_item['data'] : null;
								if ( ! $wc_product || ! $wc_product->exists() ) {
									continue;
								}
								$qty_value = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
								?>
								<div class="order-preview">
									<?php echo wp_kses_post( $wc_product->get_image( array( 80, 80 ) ) ); ?>
									<div>
										<b><?php echo esc_html( $wc_product->get_name() ); ?></b>
										<p><?php echo esc_html( Normalizer::fa( (string) $qty_value ) ); ?> <?php esc_html_e( 'عدد', 'jaamstore' ); ?></p>
									</div>
								</div>
							<?php endforeach; ?>
							<div class="cost-line total-line">
								<span><?php esc_html_e( 'جمع جزء', 'jaamstore' ); ?></span>
								<?php
								get_template_part(
									'template-parts/ui/money',
									null,
									array( 'amount' => (float) $online_cart->get_displayed_subtotal() )
								);
								?>
							</div>
							<p>
								<?php echo Icons::get( 'info', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
								<?php esc_html_e( 'هزینه ارسال و مالیات نهایی در مرحله پرداخت مشخص می‌شود.', 'jaamstore' ); ?>
							</p>
						</div>
						<?php get_template_part( 'template-parts/ui/support-link' ); ?>
					</aside>
				</div>

			<?php else : ?>
				<?php
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'  => 'shopping-bag',
						'title' => __( 'سبد خرید شما خالی است', 'jaamstore' ),
						'text'  => __( 'برای ثبت سفارش، ابتدا محصولی به سبد اضافه کنید.', 'jaamstore' ),
					)
				);
				?>
			<?php endif; ?>

		<?php else : ?>
			<div data-jaam-checkout-steps hidden>
				<?php get_template_part( 'template-parts/orders/order-steps', null, array( 'step' => 1 ) ); ?>
			</div>

			<div class="success-box" data-jaam-checkout-success hidden>
				<?php echo Icons::get( 'circle-check-big', 48 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<h1><?php esc_html_e( 'درخواست شما ثبت شد', 'jaamstore' ); ?></h1>
				<p><?php echo esc_html( $success_message ); ?></p>
				<div class="code-box">
					<span><?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?></span>
					<strong dir="ltr" data-jaam-success-code></strong>
					<button type="button" data-jaam-copy-code="" aria-label="<?php esc_attr_e( 'کپی کد پیگیری', 'jaamstore' ); ?>">
						<?php echo Icons::get( 'clipboard', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</button>
				</div>
				<a class="button dark" href="<?php echo esc_url( jaam_page_url( 'tracing', '/tracing' ) ); ?>" data-jaam-success-tracking>
					<?php esc_html_e( 'پیگیری درخواست', 'jaamstore' ); ?>
					<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			</div>

			<div data-jaam-checkout-empty hidden>
				<?php
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'  => 'shopping-bag',
						'title' => __( 'سبد خرید شما خالی است', 'jaamstore' ),
						'text'  => __( 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.', 'jaamstore' ),
					)
				);
				?>
			</div>

			<div class="wrap inner-page lookup-state" data-jaam-checkout-waiting role="status">
				<?php echo Icons::get( 'loader-circle', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'در حال دریافت اطلاعات…', 'jaamstore' ); ?>
			</div>

			<div data-jaam-checkout-main hidden>
				<?php
				get_template_part(
					'template-parts/ui/page-head',
					null,
					array( 'title' => __( 'ثبت درخواست سفارش', 'jaamstore' ) )
				);
				?>
				<div class="order-layout">
					<form id="order" class="form-panel" data-jaam-order-form novalidate>
						<h2><?php esc_html_e( 'مشخصات تحویل‌گیرنده', 'jaamstore' ); ?></h2>
						<div class="form-grid">
							<label>
								<?php esc_html_e( 'نام و نام خانوادگی', 'jaamstore' ); ?>
								<input
									required
									name="name"
									autocomplete="name"
									maxlength="100"
									placeholder="<?php esc_attr_e( 'نام کامل تحویل‌گیرنده', 'jaamstore' ); ?>"
								>
							</label>
							<label>
								<?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
								<input
									required
									name="phone"
									type="tel"
									dir="ltr"
									inputmode="tel"
									autocomplete="tel"
									maxlength="15"
									placeholder="<?php esc_attr_e( '۰۹۱۲۱۲۳۴۵۶۷', 'jaamstore' ); ?>"
								>
							</label>
							<label class="full-field">
								<?php esc_html_e( 'نشانی کامل', 'jaamstore' ); ?>
								<textarea
									required
									name="address"
									autocomplete="street-address"
									maxlength="500"
									rows="4"
									placeholder="<?php esc_attr_e( 'استان، شهر، خیابان، پلاک و واحد', 'jaamstore' ); ?>"
								></textarea>
							</label>
						</div>
						<div class="notice">
							<?php echo Icons::get( 'info', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
							<p>
								<?php
								$notice_text = (string) jaam_option( 'orders', 'checkout_notice_text', '' );
								echo esc_html( '' !== trim( $notice_text ) ? $notice_text : __( 'این فرم فقط برای ثبت درخواست است. در این مرحله پرداخت آنلاین انجام نمی‌شود.', 'jaamstore' ) );
								?>
							</p>
						</div>
						<p class="form-error" role="alert" data-jaam-checkout-error hidden></p>
					</form>

					<?php
					get_template_part(
						'template-parts/orders/order-summary',
						null,
						array(
							'checkout'     => true,
							'cart_url'     => $cart_url,
							'checkout_url' => jaam_page_url( 'checkout', '/checkout' ),
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</main>

<?php get_footer(); ?>
