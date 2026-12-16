<?php
/**
 * Template Name: ثبت سفارش جم استور
 *
 * jaamstore — ثبت سفارش دوحالته (فاز ۶):
 * حالت `request` (پیش‌فرض، بدون پرداخت) و حالت `online` (درگاه بانکی
 * ووکامرس). اعتبارسنجی و ثبت با `orders.js` → `POST /jaamstore/v1/orders`.
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\REST\OrdersEndpoint;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$mode      = (string) OptionsSchema::get( 'orders.mode', 'request' );
$online    = 'online' === $mode;
$cart_url  = MegaMenuResolver::url( '/cart' );
$gateways  = $online ? OrdersEndpoint::available_gateways() : array();
$success   = (string) OptionsSchema::get( 'orders.success_text', '' );
$hint      = (string) OptionsSchema::get( 'orders.shipping_text', '' );
?>
<div class="wrap inner-page order-page" data-checkout-page data-mode="<?php echo esc_attr( $mode ); ?>">
	<?php
	get_template_part(
		'template-parts/ui/crumbs',
		null,
		array(
			'items' => array(
				array( __( 'سبد خرید', 'jaamstore' ), $cart_url ),
				__( 'ثبت درخواست', 'jaamstore' ),
			),
		)
	);
	?>

	<ol class="order-steps" data-order-steps data-step="1">
		<li class="complete"><span>۱</span><?php esc_html_e( 'سبد خرید', 'jaamstore' ); ?></li>
		<li class="complete" aria-current="step"><span>۲</span><?php esc_html_e( 'مشخصات تحویل', 'jaamstore' ); ?></li>
		<li><span>۳</span><?php esc_html_e( 'ثبت درخواست', 'jaamstore' ); ?></li>
	</ol>

	<div data-checkout-success hidden></div>

	<div data-checkout-form>
		<?php
		get_template_part(
			'template-parts/ui/page-head',
			null,
			array( 'title' => __( 'ثبت درخواست سفارش', 'jaamstore' ) )
		);
		?>

		<div class="order-layout">
			<form id="order" class="form-panel" novalidate data-order-form>
				<h2><?php esc_html_e( 'مشخصات تحویل‌گیرنده', 'jaamstore' ); ?></h2>
				<div class="form-grid">
					<label>
						<?php esc_html_e( 'نام و نام خانوادگی', 'jaamstore' ); ?>
						<input required name="name" autocomplete="name" maxlength="100" placeholder="<?php esc_attr_e( 'نام کامل تحویل‌گیرنده', 'jaamstore' ); ?>">
					</label>
					<label>
						<?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
						<input required name="phone" type="tel" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="15" placeholder="۰۹۱۲۱۲۳۴۵۶۷">
					</label>
					<label class="full-field">
						<?php esc_html_e( 'نشانی کامل', 'jaamstore' ); ?>
						<textarea required name="address" autocomplete="street-address" maxlength="500" rows="4" placeholder="<?php esc_attr_e( 'استان، شهر، خیابان، پلاک و واحد', 'jaamstore' ); ?>"></textarea>
					</label>
				</div>

				<?php if ( $online && $gateways ) : ?>
					<div class="gateway-list" data-gateway-list>
						<h3><?php esc_html_e( 'روش پرداخت', 'jaamstore' ); ?></h3>
						<?php $first = true; ?>
						<?php foreach ( $gateways as $gateway_id => $gateway ) : ?>
							<label class="gateway-option">
								<input type="radio" name="gateway" value="<?php echo esc_attr( (string) $gateway_id ); ?>"<?php checked( $first ); ?>>
								<span><?php echo esc_html( $gateway->get_title() ); ?></span>
							</label>
							<?php $first = false; ?>
						<?php endforeach; ?>
					</div>
				<?php elseif ( $online ) : ?>
					<p class="form-error" role="alert"><?php esc_html_e( 'درگاه پرداخت آنلاین فعال نیست؛ لطفاً با پشتیبانی تماس بگیرید.', 'jaamstore' ); ?></p>
				<?php endif; ?>

				<div class="notice">
					<?php echo Icons::get( 'Info', 19 ); // phpcs:ignore ?>
					<?php echo $online ? esc_html( $hint ) : esc_html__( 'این فرم فقط برای ثبت درخواست است. در این مرحله پرداخت آنلاین انجام نمی‌شود.', 'jaamstore' ); ?>
				</div>
				<p class="form-error" role="alert" data-order-error hidden></p>
			</form>

			<aside class="summary-wrap">
				<div class="summary-box">
					<h2><?php esc_html_e( 'خلاصه سفارش', 'jaamstore' ); ?></h2>
					<div data-checkout-preview></div>
					<div class="cost-line">
						<span><?php esc_html_e( 'تعداد کالاها', 'jaamstore' ); ?></span>
						<b data-checkout-qty>۰ عدد</b>
					</div>
					<div class="cost-line">
						<span><?php esc_html_e( 'هزینه ارسال', 'jaamstore' ); ?></span>
						<b><?php esc_html_e( 'پس از هماهنگی', 'jaamstore' ); ?></b>
					</div>
					<div class="cost-line total-line">
						<span><?php esc_html_e( 'جمع تقریبی', 'jaamstore' ); ?></span>
						<b class="money" data-checkout-total><b>۰</b> <small>تومان</small></b>
					</div>
					<p class="summary-note"><?php echo Icons::get( 'Info', 17 ); // phpcs:ignore ?> <?php esc_html_e( 'به دلیل تغییرات قیمت و موجودی، مبلغ نهایی پس از استعلام مشخص می‌شود.', 'jaamstore' ); ?></p>
					<button type="submit" form="order" class="button yellow" data-order-submit>
						<?php esc_html_e( 'ثبت درخواست سفارش', 'jaamstore' ); ?>
						<?php echo Icons::get( 'ArrowLeft', 19 ); // phpcs:ignore ?>
					</button>
					<a class="back-cart" href="<?php echo esc_url( $cart_url ); ?>">
						<?php echo Icons::get( 'ArrowRight', 16 ); // phpcs:ignore ?>
						<?php esc_html_e( 'بازگشت به سبد خرید', 'jaamstore' ); ?>
					</a>
				</div>
			</aside>
		</div>
	</div>

	<div class="cart-empty" data-checkout-empty hidden>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'   => 'ShoppingBag',
				'title'  => __( 'سبد خرید شما خالی است', 'jaamstore' ),
				'text'   => __( 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.', 'jaamstore' ),
				'href'   => MegaMenuResolver::url( '/shop' ),
				'action' => __( 'مشاهده محصولات', 'jaamstore' ),
			)
		);
		?>
	</div>

	<script type="application/json" class="page-config"><?php echo wp_json_encode(
		array(
			'success_text' => $success,
			'mode'         => $mode,
		)
	); // phpcs:ignore ?></script>
</div>
<?php
get_footer();
