<?php
use JaamStore\Commerce\Orders;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
$page   = $args['page'];
$config = jaam_settings( 'orders' );
get_header(); ?>
<main class="wrap inner-page order-page" id="main">
<?php
get_template_part( 'template-parts/ui/crumbs' );
if ( ! in_array( $page, array( 'tracing', 'account' ), true ) ) :
	?>
<h1><?php the_title(); ?></h1>
<?php endif; ?>
<?php if ( ! function_exists( 'WC' ) ) : ?>
<p><?php esc_html_e( 'فروشگاه در دسترس نیست.', 'jaamstore' ); ?></p>
<?php elseif ( 'account' === $page ) : ?>
	<?php
	$current_user = is_user_logged_in() ? wp_get_current_user() : null;
	$display_name = $current_user ? ( \JaamStore\Meta::populated( $current_user->display_name ) ?? $current_user->user_email ) : '';
	$intro_title  = $current_user ? $display_name : get_the_title();
	$intro_text   = $current_user
		? esc_html__( 'پیشخوان حساب کاربری', 'jaamstore' )
		: esc_html__( 'انتخاب‌ها و درخواست‌های شما در فروشگاه', 'jaamstore' );
	?>
<section class="account-area<?php echo $current_user ? ' is-logged-in' : ''; ?>">
	<div class="account-intro">
		<span><?php echo wp_kses( Icons::get( 'user-round', 28 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		<div class="account-intro-copy">
			<h1><?php echo esc_html( $intro_title ); ?></h1>
			<p><?php echo esc_html( $intro_text ); ?></p>
		</div>
		<?php if ( $current_user ) : ?>
		<a class="account-logout" href="<?php echo esc_url( wp_logout_url( Nav::route( 'my_account' ) ) ); ?>"><?php esc_html_e( 'خروج از حساب', 'jaamstore' ); ?></a>
		<?php endif; ?>
	</div>
	<div class="account-cards">
	<?php
	foreach ( array(
		'wishlist' => array( 'heart', esc_html__( 'علاقه‌مندی‌ها', 'jaamstore' ), esc_html__( 'محصولات ذخیره‌شده', 'jaamstore' ) ),
		'compare'  => array( 'arrow-right-left', esc_html__( 'مقایسه', 'jaamstore' ), esc_html__( 'بررسی کنار هم', 'jaamstore' ) ),
		'cart'     => array( 'shopping-cart', esc_html( jaam_label( 'customer', 'cart' ) ), esc_html__( 'ادامه و ثبت سفارش', 'jaamstore' ) ),
		'tracing'  => array( 'package-check', esc_html( jaam_label( 'customer', 'track' ) ), esc_html__( 'با کد پیگیری', 'jaamstore' ) ),
	) as $key => [$icon, $title, $subtitle] ) :
		?>
		<a href="<?php echo esc_url( Nav::route( $key ) ); ?>">
			<span class="account-card-icon"><?php echo wp_kses( Icons::get( $icon, 20 ), \JaamStore\UI\Icons::allowed() ); ?></span>
			<span class="account-card-copy">
				<strong><?php echo esc_html( $title ); ?></strong>
				<small><?php echo esc_html( $subtitle ); ?></small>
			</span>
			<i class="account-badge" hidden data-count="<?php echo esc_attr( $key ); ?>"></i>
			<span class="account-card-arrow"><?php echo wp_kses( Icons::get( 'chevron-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		</a>
	<?php endforeach; ?></div>
	<?php
	$render_account_orders = null;
	if ( $current_user && ! is_wc_endpoint_url() ) {
		$render_account_orders = static function () {
			$history = wc_get_orders(
				array(
					'customer_id' => get_current_user_id(),
					'limit'       => 5,
					'paginate'    => true,
				)
			);
			if ( ! $history->orders ) {
				return;
			}
			?>
	<div class="account-orders">
		<div class="account-orders-head">
			<h2><?php echo esc_html( jaam_label( 'customer', 'orders' ) ); ?></h2>
			<a class="all-link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php esc_html_e( 'همه سفارش‌ها', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></a>
		</div>
			<?php
			foreach ( $history->orders as $order ) :
				$summary = Orders::summary( $order );
				?>
		<a class="account-order-row" href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
			<bdi class="account-order-code" dir="ltr">#<?php echo esc_html( $summary['code'] ); ?></bdi>
				<?php if ( ! empty( $summary['total'] ) ) : ?>
			<span class="account-order-total"><?php echo esc_html( JaamStore\Catalog\Normalizer::fa( number_format( (int) $summary['total'], 0, '', '٬' ) ) ); ?> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
			<?php endif; ?>
			<span class="account-order-status"><?php echo esc_html( $summary['status'] ); ?></span>
			<span class="account-card-arrow"><?php echo wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		</a>
				<?php
			endforeach;
			?>
	</div>
			<?php
		};
		add_action( 'woocommerce_account_dashboard', $render_account_orders );
	}
	?>
	<div class="account-woo"><?php echo do_shortcode( '[woocommerce_my_account]' ); ?></div>
	<?php
	if ( $render_account_orders ) {
		remove_action( 'woocommerce_account_dashboard', $render_account_orders );
	}
	?>
	<div class="account-support"><?php JaamStore\Navigation\Shell::support_banner(); ?></div>
</section>
	<?php
elseif ( 'tracing' === $page ) :
	$tracking_code = JaamStore\PublicQuery::text( 'code' );
	?>
<section class="tracking-area">
	<div class="tracking-title">
		<div class="empty-symbol"><?php echo wp_kses( Icons::get( 'package-check', 28 ), \JaamStore\UI\Icons::allowed() ); ?></div>
		<h1><?php the_title(); ?></h1>
		<p><?php echo esc_html( $config['tracking'] ); ?></p>
	</div>
	<form class="form-panel" id="tracking" novalidate>
		<label><?php echo esc_html( jaam_label( 'customer', 'tracking_code' ) ); ?>
			<input required name="code" dir="ltr" maxlength="32" autocomplete="off" placeholder="JM123456" value="<?php echo esc_attr( $tracking_code ); ?>">
		</label>
		<label><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
			<input required name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="18" placeholder="09121234567">
		</label>
		<button class="button yellow" type="submit"><?php echo esc_html( jaam_label( 'customer', 'track' ) ), wp_kses( Icons::get( 'arrow-left', 18 ), \JaamStore\UI\Icons::allowed() ); ?></button>
	</form>
	<div class="tracking-result" aria-live="polite" hidden></div>
	<div class="tracking-support"><?php JaamStore\Navigation\Shell::support_banner(); ?></div>
</section>
<?php else : ?>
<ol class="order-steps">
	<?php
	foreach ( array( esc_html( jaam_label( 'customer', 'cart' ) ), esc_html( jaam_label( 'customer', 'delivery' ) ), esc_html__( 'ثبت درخواست', 'jaamstore' ) ) as $i => $label ) :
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
					'title'       => esc_html( jaam_label( 'customer', 'empty' ) ),
					'description' => esc_html( jaam_label( 'customer', 'empty_hint' ) ),
					'label'       => esc_html( jaam_label( 'customer', 'store' ) ),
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
<form id="inquiry" class="form-panel"><h2><?php echo esc_html( jaam_label( 'customer', 'delivery' ) ); ?></h2>
<label><?php esc_html_e( 'نام و نام خانوادگی', 'jaamstore' ); ?><input required autocomplete="name" minlength="3" maxlength="100" name="name"></label>
<label><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?><input required type="tel" autocomplete="tel" dir="ltr" name="mobile" maxlength="13"></label>
<label><?php esc_html_e( 'نشانی کامل', 'jaamstore' ); ?><textarea required autocomplete="street-address" name="address" minlength="10" maxlength="500"></textarea></label>
<button class="button yellow" disabled><?php echo esc_html( jaam_label( 'customer', 'submit' ) ); ?></button></form>
	<?php endif; ?>
<aside class="summary-wrap"><div class="summary-box"><h2><?php echo esc_html( jaam_label( 'customer', 'summary' ) ); ?></h2><div data-total></div><p><?php echo esc_html( $config['shipping'] ); ?></p><p><?php echo esc_html( $config['guide'] ); ?></p>
		<?php
		if ( 'cart' === $page ) :
			?>
			<a hidden class="button yellow" data-next href="<?php echo esc_url( Nav::route( 'checkout' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'checkout' ) ); ?></a>
			<?php
	else :
		?>
		<a class="back-cart" href="<?php echo esc_url( Nav::route( 'cart' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'return_cart' ) ); ?></a><?php endif; ?></div></aside></div>
<div class="success-box" hidden><h2><?php echo esc_html( $config['success'] ); ?></h2><div class="code-box"><bdi dir="ltr"></bdi><button><?php echo esc_html( jaam_label( 'customer', 'copy' ) ); ?></button></div><a href="<?php echo esc_url( Nav::route( 'tracing' ) ); ?>"><?php echo esc_html( jaam_label( 'customer', 'track' ) ); ?></a></div>
		<?php
	endif;
endif;
?>
</main><?php get_footer(); ?>
