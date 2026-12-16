<?php
/**
 * Template Name: حساب کاربری
 *
 * jaamstore — داشبورد حساب کاربری (فاز ۶): ۴ کارت سریع + تاریخچهٔ
 * سفارش‌های کاربر لاگین‌شده با کد پیگیری و وضعیت.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\Setup\OrderStatus;
use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$cards = array(
	array(
		'title'  => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
		'href'   => MegaMenuResolver::url( '/wishlist' ),
		'icon'   => 'Heart',
		'count'  => 'favorites',
	),
	array(
		'title'  => __( 'لیست مقایسه', 'jaamstore' ),
		'href'   => MegaMenuResolver::url( '/compare' ),
		'icon'   => 'ArrowRightLeft',
		'count'  => 'compare',
	),
	array(
		'title'  => __( 'سبد خرید', 'jaamstore' ),
		'href'   => MegaMenuResolver::url( '/cart' ),
		'icon'   => 'ShoppingCart',
		'count'  => 'cart',
	),
	array(
		'title'  => __( 'پیگیری سفارش', 'jaamstore' ),
		'href'   => MegaMenuResolver::url( '/tracing' ),
		'icon'   => 'PackageCheck',
		'count'  => '',
	),
);

// تاریخچهٔ سفارش‌های خود کاربر (فقط لاگین‌شده؛ بدون دسترسی به سفارش دیگران).
$history = array();
if ( is_user_logged_in() && function_exists( 'wc_get_orders' ) ) {
	$orders = wc_get_orders(
		array(
			'customer_id' => get_current_user_id(),
			'limit'       => 10,
			'orderby'     => 'date',
			'order'       => 'DESC',
			'return'      => 'objects',
		)
	);
	foreach ( (array) $orders as $order ) {
		$code = (string) $order->get_meta( OrderStatus::META_TRACKING );
		$date = $order->get_date_created();
		$total = (float) $order->get_total();
		if ( in_array( strtoupper( (string) ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRR' ) ), array( 'IRR', 'RIAL' ), true ) ) {
			$total = $total / 10;
		}
		$history[] = array(
			'code'   => $code,
			'status' => OrderStatus::label_for( 'wc-' . $order->get_status() ),
			'date'   => $date ? HomeBuilder::jalali_date( $date->date( 'Y-m-d' ) ) : '',
			'total'  => $total,
			'url'    => MegaMenuResolver::url( '/tracing' ) . ( $code ? '?code=' . rawurlencode( $code ) : '' ),
		);
	}
}
?>
<div class="wrap inner-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'حساب کاربری', 'jaamstore' ) ) ) ); ?>

	<div class="account-area">
		<div class="account-intro">
			<span><?php echo Icons::get( 'UserRound', 30 ); // phpcs:ignore ?></span>
			<div>
				<h1><?php esc_html_e( 'حساب کاربری', 'jaamstore' ); ?></h1>
				<p><?php esc_html_e( 'انتخاب‌ها و درخواست‌های شما در این مرورگر', 'jaamstore' ); ?></p>
			</div>
		</div>

		<div class="account-cards">
			<?php foreach ( $cards as $card ) : ?>
				<a href="<?php echo esc_url( $card['href'] ); ?>">
					<?php echo Icons::get( $card['icon'], 24 ); // phpcs:ignore ?>
					<div>
						<h2><?php echo esc_html( $card['title'] ); ?></h2>
						<p<?php echo $card['count'] ? ' data-account-count="' . esc_attr( $card['count'] ) . '"' : ''; ?>>
							<?php
							if ( '' === $card['count'] ) {
								esc_html_e( 'با کد پیگیری', 'jaamstore' );
							} else {
								esc_html_e( '۰ محصول', 'jaamstore' );
							}
							?>
						</p>
					</div>
					<?php echo Icons::get( 'ChevronLeft', 20 ); // phpcs:ignore ?>
				</a>
			<?php endforeach; ?>
		</div>

		<?php if ( is_user_logged_in() ) : ?>
			<div class="account-history">
				<h2><?php esc_html_e( 'تاریخچه سفارش‌های من', 'jaamstore' ); ?></h2>
				<?php if ( $history ) : ?>
					<?php foreach ( $history as $row ) : ?>
						<a class="history-row" href="<?php echo esc_url( $row['url'] ); ?>">
							<code dir="ltr"><?php echo esc_html( $row['code'] !== '' ? $row['code'] : '—' ); ?></code>
							<span><?php echo esc_html( $row['date'] ); ?></span>
							<b><?php echo esc_html( Normalizer::fa( number_format( $row['total'], 0, '.', '٬' ) ) . ' تومان' ); ?></b>
							<span class="history-status"><?php echo esc_html( $row['status'] ); ?></span>
						</a>
					<?php endforeach; ?>
				<?php else : ?>
					<p class="lookup-state"><?php esc_html_e( 'هنوز سفارشی با حساب خود ثبت نکرده‌اید.', 'jaamstore' ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( function_exists( 'wc_get_page_permalink' ) ) : ?>
			<a class="account-external" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">
				<?php esc_html_e( 'ورود یا ثبت‌نام در فروشگاه', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ExternalLink', 17 ); // phpcs:ignore ?>
			</a>
		<?php endif; ?>
	</div>
</div>
<?php
get_footer();
