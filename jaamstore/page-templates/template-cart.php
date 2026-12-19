<?php
/**
 * Template Name: سبد خرید
 *
 * صفحه «سبد خرید شما» (CartPage رفرنس — orders.tsx) در دو حالت تب سفارش‌ها:
 *  - request: اقلام از state کلاینت (orders.js)؛
 *  - online: اقلام از سبد ووکامرس سمت سرور با فرم استاندارد update_cart.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\CollectionQuery;
use JaamStore\UI\Icons;

get_header();

$order_mode  = (string) jaam_option( 'orders', 'mode', 'request' );
$online_cart = null;
if ( 'online' === $order_mode && function_exists( 'WC' ) && WC() && isset( WC()->cart ) && WC()->cart ) {
	$online_cart = WC()->cart;
}

$shop_url     = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/shop' );
$checkout_url = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : jaam_page_url( 'checkout', '/checkout' );
$cart_url     = jaam_page_url( 'cart', '/cart' );
if ( '' === $shop_url ) {
	$shop_url = home_url( '/shop' );
}

ob_start();
?>
<a href="<?php echo esc_url( $shop_url ); ?>" class="text-action" data-jaam-cart-continue hidden>
	<?php esc_html_e( 'ادامه خرید', 'jaamstore' ); ?>
	<?php echo Icons::get( 'arrow-left', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
</a>
<?php
$head_actions = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page order-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'سبد خرید', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		if ( null !== $online_cart ) :
			$cart_items = $online_cart->get_cart();
			?>
			<?php if ( $cart_items ) : ?>
				<?php get_template_part( 'template-parts/orders/order-steps', null, array( 'step' => 0 ) ); ?>
			<?php endif; ?>

			<?php
			get_template_part(
				'template-parts/ui/page-head',
				null,
				array(
					'title'        => __( 'سبد خرید شما', 'jaamstore' ),
					'actions_html' => $head_actions,
				)
			);

			if ( ! $cart_items ) :
				get_template_part(
					'template-parts/ui/empty-state',
					null,
					array(
						'icon'  => 'shopping-bag',
						'title' => __( 'سبد خرید شما خالی است', 'jaamstore' ),
						'text'  => __( 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.', 'jaamstore' ),
					)
				);
			else :
				?>
				<form class="woocommerce-cart-form" action="<?php echo esc_url( wc_get_cart_url() ); ?>" method="post">
					<div class="order-layout">
						<div class="cart-items">
							<?php foreach ( $cart_items as $cart_key => $cart_item ) : ?>
								<?php
								$product = isset( $cart_item['data'] ) && $cart_item['data'] ? $cart_item['data'] : null;
								if ( ! $product || ! $product->exists() ) {
									continue;
								}
								$product_url = $product->get_permalink();
								$qty_value   = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
								$line_amount = (float) $product->get_price() * $qty_value;
								$remove_url  = $online_cart->get_remove_url( $cart_key );
								?>
								<article class="cart-item">
									<a class="cart-thumb" href="<?php echo esc_url( $product_url ); ?>">
										<?php echo wp_kses_post( $product->get_image( array( 120, 120 ) ) ); ?>
									</a>
									<div class="cart-description">
										<a href="<?php echo esc_url( $product_url ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
									</div>
									<div class="cart-actions">
										<button
											type="button"
											class="icon-button delete-item"
											onclick="location.href='<?php echo esc_url( $remove_url ); ?>'"
											title="<?php esc_attr_e( 'حذف از سبد', 'jaamstore' ); ?>"
											aria-label="<?php esc_attr_e( 'حذف از سبد', 'jaamstore' ); ?>"
										>
											<?php echo Icons::get( 'trash-2', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
										</button>
									</div>
									<div class="quantity">
										<input
											type="number"
											name="cart[<?php echo esc_attr( $cart_key ); ?>][qty]"
											value="<?php echo esc_attr( $qty_value ); ?>"
											min="0"
											max="20"
											inputmode="numeric"
											aria-label="<?php esc_attr_e( 'تعداد', 'jaamstore' ); ?>"
										>
									</div>
									<?php
									get_template_part(
										'template-parts/ui/money',
										null,
										array( 'amount' => $line_amount )
									);
									?>
								</article>
							<?php endforeach; ?>
						</div>

						<aside class="summary-wrap">
							<div class="summary-box">
								<h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2>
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
								<div class="cost-line">
									<span><?php esc_html_e( 'هزینه ارسال', 'jaamstore' ); ?></span>
									<b><?php echo esc_html( trim( (string) jaam_option( 'orders', 'shipping_note', '' ) ) ? trim( (string) jaam_option( 'orders', 'shipping_note', '' ) ) : __( 'پس از هماهنگی', 'jaamstore' ) ); ?></b>
								</div>
								<button type="submit" class="button outline" name="update_cart" value="<?php esc_attr_e( 'به‌روزرسانی سبد', 'jaamstore' ); ?>">
									<?php esc_html_e( 'به‌روزرسانی سبد', 'jaamstore' ); ?>
								</button>
								<a href="<?php echo esc_url( $checkout_url ); ?>" class="button yellow">
									<?php esc_html_e( 'ادامه و ثبت درخواست', 'jaamstore' ); ?>
									<?php echo Icons::get( 'arrow-left', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
								</a>
							</div>
							<?php get_template_part( 'template-parts/ui/support-link' ); ?>
						</aside>
					</div>
					<?php wp_nonce_field( 'woocommerce-cart' ); ?>
				</form>
			<?php endif; ?>

		<?php else : ?>
			<div data-jaam-cart-steps hidden>
				<?php get_template_part( 'template-parts/orders/order-steps', null, array( 'step' => 0 ) ); ?>
			</div>

			<?php
			get_template_part(
				'template-parts/ui/page-head',
				null,
				array(
					'title'        => __( 'سبد خرید شما', 'jaamstore' ),
					'actions_html' => $head_actions,
				)
			);
			?>

			<div class="wrap inner-page lookup-state" data-jaam-cart-waiting role="status">
				<?php echo Icons::get( 'loader-circle', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'در حال دریافت اطلاعات…', 'jaamstore' ); ?>
			</div>

			<div class="order-layout" data-jaam-cart-content hidden>
				<div class="cart-items" data-jaam-cart-items></div>
				<?php
				get_template_part(
					'template-parts/orders/order-summary',
					null,
					array(
						'checkout'     => false,
						'cart_url'     => $cart_url,
						'checkout_url' => jaam_page_url( 'checkout', '/checkout' ),
					)
				);
				?>
			</div>

			<div data-jaam-cart-empty hidden>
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

				$suggestions_result = CollectionQuery::query(
					array(
						'source' => 'featured',
						'limit'  => 10,
						'page'   => 1,
					)
				);
				$suggestions        = isset( $suggestions_result['products'] ) && is_array( $suggestions_result['products'] )
					? $suggestions_result['products']
					: array();
				get_template_part(
					'template-parts/catalog/product-rail',
					null,
					array(
						'title'    => __( 'محصولات پیشنهادی', 'jaamstore' ),
						'products' => $suggestions,
					)
				);
				?>
			</div>
		<?php endif; ?>
	</div>
</main>

<?php get_footer(); ?>
