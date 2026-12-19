<?php
/**
 * Template Name: حساب کاربری
 *
 * صفحه «حساب کاربری» (AccountPage رفرنس — orders.tsx): چهار کارت دسترسی با
 * شمارنده زنده از state (فاز ۶) + لینک ورود فروشگاه اصلی + پشتیبانی.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

get_header();

$wishlist_url = jaam_page_url( 'wishlist', '/wishlist' );
$compare_url  = jaam_page_url( 'compare', '/compare' );
$cart_url     = jaam_page_url( 'cart', '/cart' );
$tracing_url  = jaam_page_url( 'tracing', '/tracing' );

// ورود/ثبت‌نام فروشگاه اصلی (external رفرنس — از تنظیمات تب سفارش‌ها).
$external_url = trim( (string) jaam_option( 'orders', 'main_store_url', 'https://jaamstore.ir/my_account/' ) );
if ( '' === $external_url ) {
	$external_url = 'https://jaamstore.ir/my_account/';
}

$cards = array(
	array(
		'title'  => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
		'href'   => $wishlist_url,
		'icon'   => 'heart',
		'count'  => 'favorites',
		'suffix' => __( 'محصول', 'jaamstore' ),
	),
	array(
		'title'  => __( 'لیست مقایسه', 'jaamstore' ),
		'href'   => $compare_url,
		'icon'   => 'arrow-right-left',
		'count'  => 'compare',
		'suffix' => __( 'محصول', 'jaamstore' ),
	),
	array(
		'title'  => __( 'سبد خرید', 'jaamstore' ),
		'href'   => $cart_url,
		'icon'   => 'shopping-cart',
		'count'  => 'cartQty',
		'suffix' => __( 'کالا', 'jaamstore' ),
	),
	array(
		'title'  => __( 'پیگیری سفارش', 'jaamstore' ),
		'href'   => $tracing_url,
		'icon'   => 'package-check',
		'count'  => '',
		'suffix' => __( 'با کد پیگیری', 'jaamstore' ),
	),
);
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'حساب کاربری', 'jaamstore' ) ),
				'auto'  => false,
			)
		);
		?>
		<div class="account-area">
			<div class="account-intro">
				<span>
					<?php echo Icons::get( 'user-round', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</span>
				<div>
					<h1><?php esc_html_e( 'حساب کاربری', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'انتخاب‌ها و درخواست‌های شما در این مرورگر', 'jaamstore' ); ?></p>
				</div>
			</div>

			<div class="account-cards">
				<?php foreach ( $cards as $card ) : ?>
					<a href="<?php echo esc_url( $card['href'] ); ?>">
						<?php echo Icons::get( $card['icon'], 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						<div>
							<h2><?php echo esc_html( $card['title'] ); ?></h2>
							<p>
								<?php if ( '' !== $card['count'] ) : ?>
									<span data-jaam-account-count="<?php echo esc_attr( $card['count'] ); ?>"><?php echo esc_html( Normalizer::fa( '0' ) ); ?></span>
									<?php echo esc_html( $card['suffix'] ); ?>
								<?php else : ?>
									<?php echo esc_html( $card['suffix'] ); ?>
								<?php endif; ?>
							</p>
						</div>
						<?php echo Icons::get( 'chevron-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					</a>
				<?php endforeach; ?>
			</div>

			<a
				class="account-external"
				href="<?php echo esc_url( $external_url ); ?>"
				target="_blank"
				rel="noreferrer"
			>
				<?php esc_html_e( 'ورود یا ثبت‌نام در فروشگاه اصلی', 'jaamstore' ); ?>
				<?php echo Icons::get( 'external-link', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>

			<?php get_template_part( 'template-parts/ui/support-link' ); ?>
		</div>
	</div>
</main>

<?php get_footer(); ?>
