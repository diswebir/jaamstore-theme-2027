<?php
/**
 * jaamstore — پوستهٔ سربرگ سراسری (هدر، مگامنو، دراور موبایل، نوار پایین)
 *
 * ساختار دقیقاً منطبق بر رفرنس: ۴ جزء masthead + نوار دسکتاپ با مگامنو،
 * دیالوگ دراور موبایل و نوار دسترسی سریع پایین (زیر ۹۶۰px).
 *
 * @package JaamStore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip" href="#content"><?php esc_html_e( 'رفتن به محتوای اصلی', 'jaamstore' ); ?></a>

<div class="mega-shade" data-mega-shade hidden aria-hidden="true"></div>

<header class="site-header">
	<div class="wrap masthead">
		<button
			type="button"
			class="icon-button mobile-menu-button"
			data-modal-open="jaam-phone-drawer"
			aria-label="<?php esc_attr_e( 'باز کردن منو', 'jaamstore' ); ?>"
		>
			<?php echo \JaamStore\UI\Icons::get( 'Menu', 25, array( 'stroke-width' => 2 ) ); // phpcs:ignore -- خروجی SVG امن ?>
		</button>

		<?php get_template_part( 'template-parts/navigation/brand' ); ?>

		<?php get_template_part( 'template-parts/navigation/search-bar' ); ?>

		<div class="header-actions">
			<a href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::url( '/my_account' ) ); ?>" class="account-link">
				<?php echo \JaamStore\UI\Icons::get( 'UserRound', 21 ); // phpcs:ignore -- خروجی SVG امن ?>
				<?php esc_html_e( 'حساب کاربری', 'jaamstore' ); ?>
			</a>
			<span class="action-divider" aria-hidden="true"></span>
			<a
				href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::url( '/wishlist' ) ); ?>"
				aria-label="<?php esc_attr_e( 'علاقه‌مندی‌ها', 'jaamstore' ); ?>"
				title="<?php esc_attr_e( 'علاقه‌مندی‌ها', 'jaamstore' ); ?>"
				class="icon-button counter-link"
			>
				<?php echo \JaamStore\UI\Icons::get( 'Heart', 24 ); // phpcs:ignore -- خروجی SVG امن ?>
				<i data-count="wishlist" hidden></i>
			</a>
			<?php
			$cart_count = 0;
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$cart_count = (int) WC()->cart->get_cart_contents_count();
			}
			?>
			<a
				href="<?php echo esc_url( \JaamStore\Navigation\MegaMenuResolver::url( '/cart' ) ); ?>"
				aria-label="<?php esc_attr_e( 'سبد خرید', 'jaamstore' ); ?>"
				title="<?php esc_attr_e( 'سبد خرید', 'jaamstore' ); ?>"
				class="icon-button counter-link"
			>
				<?php echo \JaamStore\UI\Icons::get( 'ShoppingCart', 24 ); // phpcs:ignore -- خروجی SVG امن ?>
				<i data-count="cart"><?php echo esc_html( \JaamStore\Catalog\Normalizer::fa( $cart_count ) ); ?></i>
			</a>
		</div>
	</div>

	<?php get_template_part( 'template-parts/navigation/desktop-megamenu' ); ?>
</header>

<?php get_template_part( 'template-parts/navigation/mobile-drawer' ); ?>
<?php get_template_part( 'template-parts/navigation/mobile-bottom' ); ?>
