<?php
/**
 * نوار ناوبری پایین موبایل (فاز ۴ گام ۳): خانه، دسته‌بندی، مقایسه، سبد، حساب.
 *
 * بج‌ها با `data-jaam-count` توسط navigation.js به‌روزرسانی می‌شوند و
 * `aria-current` بر اساس بافت صفحه جاری سمت سرور ست می‌شود.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$is_home       = is_front_page();
$is_browse     = ( function_exists( 'is_shop' ) && is_shop() ) || is_tax( 'product_cat' );
$is_compare    = is_page( 'compare' );
$is_cart       = is_page( array( 'cart', 'checkout' ) );
$is_account    = is_page( 'my_account' );
?>
<nav class="mobile-bottom" aria-label="<?php esc_attr_e( 'دسترسی سریع', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>" <?php echo $is_home ? 'aria-current="page"' : ''; ?>>
		<?php echo Icons::get( 'home', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'خانه', 'jaamstore' ); ?>
	</a>
	<button type="button" data-jaam-open="jaam-drawer" aria-label="<?php esc_attr_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?>" <?php echo $is_browse ? 'aria-current="page"' : ''; ?>>
		<?php echo Icons::get( 'layout-grid', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'دسته‌بندی', 'jaamstore' ); ?>
	</button>
	<a href="<?php echo esc_url( jaam_page_url( 'compare', '/compare' ) ); ?>" <?php echo $is_compare ? 'aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get( 'arrow-right-left', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<i data-jaam-count="compare" hidden>۰</i>
		</span>
		<?php esc_html_e( 'مقایسه', 'jaamstore' ); ?>
	</a>
	<a href="<?php echo esc_url( jaam_page_url( 'cart', '/cart' ) ); ?>" <?php echo $is_cart ? 'aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get( 'shopping-cart', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<i data-jaam-count="cart" hidden>۰</i>
		</span>
		<?php esc_html_e( 'سبد خرید', 'jaamstore' ); ?>
	</a>
	<a href="<?php echo esc_url( jaam_page_url( 'account', '/my-account' ) ); ?>" <?php echo $is_account ? 'aria-current="page"' : ''; ?>>
		<?php echo Icons::get( 'user-round', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'حساب من', 'jaamstore' ); ?>
	</a>
</nav>
