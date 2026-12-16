<?php
/**
 * jaamstore — نوار دسترسی سریع پایین موبایل (زیر ۹۶۰px)
 *
 * ۵ دکمه با نشانگر خط زرد بالای تب فعال (`aria-current="page"` سمت سرور)
 * و بج‌های زندهٔ مقایسه/سبد که با `JaamNav.setCounts()` به‌روز می‌شوند.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_home     = is_front_page();
$is_shop     = function_exists( 'is_shop' ) && is_shop();
$is_cat      = function_exists( 'is_product_category' ) && is_product_category();
$is_product  = function_exists( 'is_product' ) && is_product();
$template    = is_singular() ? (string) get_post_meta( get_the_ID(), '_wp_page_template', true ) : '';
$is_compare  = 'page-templates/template-compare.php' === $template;
$is_cart     = 'page-templates/template-cart.php' === $template || ( function_exists( 'is_cart' ) && is_cart() );
$is_checkout = function_exists( 'is_checkout' ) && is_checkout();
$is_account  = 'page-templates/template-account.php' === $template || ( function_exists( 'is_account_page' ) && is_account_page() );
?>
<nav class="mobile-bottom" aria-label="<?php esc_attr_e( 'دسترسی سریع', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>"<?php echo $is_home ? ' aria-current="page"' : ''; ?>>
		<?php echo Icons::get( 'Home', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
		<?php esc_html_e( 'خانه', 'jaamstore' ); ?>
	</a>
	<button
		type="button"
		data-modal-open="jaam-phone-drawer"
		aria-label="<?php esc_attr_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?>"
		<?php echo ( $is_shop || $is_cat || $is_product ) ? ' aria-current="page"' : ''; ?>
	>
		<?php echo Icons::get( 'LayoutGrid', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
		<?php esc_html_e( 'دسته‌بندی', 'jaamstore' ); ?>
	</button>
	<a href="<?php echo esc_url( MegaMenuResolver::url( '/compare' ) ); ?>"<?php echo $is_compare ? ' aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get( 'ArrowRightLeft', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
			<i data-count="compare" hidden></i>
		</span>
		<?php esc_html_e( 'مقایسه', 'jaamstore' ); ?>
	</a>
	<a href="<?php echo esc_url( MegaMenuResolver::url( '/cart' ) ); ?>"<?php echo ( $is_cart || $is_checkout ) ? ' aria-current="page"' : ''; ?>>
		<span>
			<?php echo Icons::get( 'ShoppingCart', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
			<?php
			$cart_count = 0;
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$cart_count = (int) WC()->cart->get_cart_contents_count();
			}
			?>
			<i data-count="cart"><?php echo esc_html( \JaamStore\Catalog\Normalizer::fa( $cart_count ) ); ?></i>
		</span>
		<?php esc_html_e( 'سبد خرید', 'jaamstore' ); ?>
	</a>
	<a href="<?php echo esc_url( MegaMenuResolver::url( '/my_account' ) ); ?>"<?php echo $is_account ? ' aria-current="page"' : ''; ?>>
		<?php echo Icons::get( 'UserRound', 22 ); // phpcs:ignore -- خروجی SVG امن ?>
		<?php esc_html_e( 'حساب من', 'jaamstore' ); ?>
	</a>
</nav>
