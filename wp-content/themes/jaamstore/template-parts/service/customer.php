<?php
use JaamStore\Commerce\Orders;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
$page   = $args['page'];
$config = jaam_settings( 'orders' );
get_header(); ?>
<main class="wrap inner-page order-page" id="main">
<?php get_template_part( 'template-parts/ui/crumbs' ); ?>
<h1><?php the_title(); ?></h1>
<?php if ( ! function_exists( 'WC' ) ) : ?>
<p><?php esc_html_e( 'فروشگاه در دسترس نیست.', 'jaamstore' ); ?></p>
<?php elseif ( 'account' === $page ) : ?>
<section class="account-area"><div class="account-cards">
	<?php
	foreach ( array(
		'wishlist' => array( 'heart', esc_html__( 'علاقه‌مندی‌ها', 'jaamstore' ) ),
		'compare'  => array( 'arrow-right-left', esc_html__( 'مقایسه', 'jaamstore' ) ),
		'cart'     => array( 'shopping-cart', esc_html__( 'سبد خرید', 'jaamstore' ) ),
		'tracing'  => array( 'package-check', esc_html__( 'پیگیری سفارش', 'jaamstore' ) ),
	) as $key => [$icon, $title] ) :
		?>
<a href="<?php echo esc_url( Nav::route( $key ) ); ?>"><?php echo wp_kses( Icons::get( $icon ), \JaamStore\UI\Icons::allowed() ); ?><strong><?php echo esc_html( $title ); ?></strong><i hidden data-count="<?php echo esc_attr( $key ); ?>"></i></a>
	<?php endforeach; ?></div>
	<?php if ( is_user_logged_in() && ! is_wc_endpoint_url() ) : ?>
<h2><?php esc_html_e( 'سفارش‌های من', 'jaamstore' ); ?></h2>
		<?php
		$history = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'limit'       => 20,
				'page'        => max( 1, (int) JaamStore\Catalog\Storefront::input( 'history' ) ),
				'paginate'    => true,
			)
		);
		foreach ( $history->orders as $order ) :
			$summary = Orders::summary( $order );
			?>
<a class="cost-line" href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><bdi dir="ltr"><?php echo esc_html( $summary['code'] ); ?></bdi><span><?php echo esc_html( $summary['status'] ); ?></span></a>
			<?php
	endforeach;
		JaamStore\Catalog\Storefront::pagination( max( 1, (int) JaamStore\Catalog\Storefront::input( 'history' ) ), $history->max_num_pages, 'history' );
endif;
	?>
	<?php echo do_shortcode( '[woocommerce_my_account]' ); ?></section>
<?php elseif ( 'tracing' === $page ) : ?>
<section class="tracking-area"><p><?php echo esc_html( $config['tracking'] ); ?></p>
<form class="form-panel" id="tracking"><label><?php esc_html_e( 'کد پیگیری یا شماره سفارش', 'jaamstore' ); ?><input required name="code" dir="ltr" maxlength="32"></label>
<label><?php esc_html_e( 'موبایل', 'jaamstore' ); ?><input required name="mobile" type="tel" dir="ltr" maxlength="13"></label><button class="button yellow"><?php esc_html_e( 'پیگیری سفارش', 'jaamstore' ); ?></button></form>
<div class="tracking-result" aria-live="polite"></div></section>
<?php else : ?>
<ol class="order-steps">
	<?php
	foreach ( array( esc_html__( 'سبد خرید', 'jaamstore' ), esc_html__( 'مشخصات تحویل', 'jaamstore' ), esc_html__( 'ثبت درخواست', 'jaamstore' ) ) as $i => $label ) :
		?>
	<li
		<?php
		if ( ( 'cart' === $page ? 0 : 1 ) === $i ) {
			echo 'aria-current="step"';
		}
		?>
><span><?php echo esc_html( JaamStore\Catalog\Normalizer::fa( (string) ( $i + 1 ) ) ); ?></span><?php echo esc_html( $label ); ?></li><?php endforeach; ?></ol>
	<?php if ( 'checkout' === $page && ( 'online' === $config['mode'] || is_wc_endpoint_url() ) ) : ?>
		<?php echo do_shortcode( '[woocommerce_checkout]' ); ?>
		<?php
	else :
		woocommerce_output_all_notices();
		?>
		<?php if ( 'cart' === $page ) : ?>
<div data-empty-cart hidden role="status">
			<?php
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				array(
					'icon'        => 'shopping-cart',
					'title'       => esc_html__( 'سبد خرید خالی است', 'jaamstore' ),
					'description' => esc_html__( 'برای افزودن کالا به فروشگاه بروید.', 'jaamstore' ),
					'label'       => esc_html__( 'مشاهده فروشگاه', 'jaamstore' ),
					'url'         => Nav::route( 'shop' ),
				)
			);
			?>
</div>
	<?php endif; ?>
<div class="order-layout" data-order-page="<?php echo esc_attr( $page ); ?>">
		<?php
		if ( 'cart' === $page ) :
			?>
			<section class="cart-items" aria-live="polite"></section>
	<?php else : ?>
<form id="inquiry" class="form-panel"><h2><?php esc_html_e( 'مشخصات تحویل', 'jaamstore' ); ?></h2>
<label><?php esc_html_e( 'نام و نام خانوادگی', 'jaamstore' ); ?><input required autocomplete="name" minlength="3" maxlength="100" name="name"></label>
<label><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?><input required type="tel" autocomplete="tel" dir="ltr" name="mobile" maxlength="13"></label>
<label><?php esc_html_e( 'نشانی کامل', 'jaamstore' ); ?><textarea required autocomplete="street-address" name="address" minlength="10" maxlength="500"></textarea></label>
<button class="button yellow" disabled><?php esc_html_e( 'ثبت درخواست سفارش', 'jaamstore' ); ?></button></form>
	<?php endif; ?>
<aside class="summary-wrap"><div class="summary-box"><h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2><div data-total></div><p><?php echo esc_html( $config['shipping'] ); ?></p><p><?php echo esc_html( $config['guide'] ); ?></p>
		<?php
		if ( 'cart' === $page ) :
			?>
			<a hidden class="button yellow" data-next href="<?php echo esc_url( Nav::route( 'checkout' ) ); ?>"><?php esc_html_e( 'ادامه خرید و تسویه', 'jaamstore' ); ?></a>
			<?php
	else :
		?>
		<a class="back-cart" href="<?php echo esc_url( Nav::route( 'cart' ) ); ?>"><?php esc_html_e( 'بازگشت به سبد خرید', 'jaamstore' ); ?></a><?php endif; ?></div></aside></div>
<div class="success-box" hidden><h2><?php echo esc_html( $config['success'] ); ?></h2><div class="code-box"><bdi dir="ltr"></bdi><button><?php esc_html_e( 'کپی کد پیگیری', 'jaamstore' ); ?></button></div><a href="<?php echo esc_url( Nav::route( 'tracing' ) ); ?>"><?php esc_html_e( 'پیگیری سفارش', 'jaamstore' ); ?></a></div>
		<?php
	endif;
endif;
?>
</main><?php get_footer(); ?>
