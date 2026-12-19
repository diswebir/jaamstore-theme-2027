<?php
/**
 * هدر قالب جم استور (فاز ۴): masthead کامل، نوار دسکتاپ، مگامنو، دراور موبایل
 * و نوار ناوبری پایین موبایل. داده ناوبری از MegaMenuResolver می‌آید و رفتار
 * تعاملی آن (جستجوی زنده، تایمرهای مگامنو، آکاردئون) در navigation.js است.
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

$favicon_url = jaam_resolve_image( (string) jaam_option( 'general', 'favicon_url', '' ) );
if ( '' === $favicon_url ) {
	$favicon_url = get_template_directory_uri() . '/assets/images/favicon.svg';
}
// نوع MIME بر اساس پسوند واقعی فایل (پنل ممکن است PNG/JPG بگیرد، نه فقط SVG).
$favicon_path = wp_parse_url( $favicon_url, PHP_URL_PATH );
$favicon_ext  = is_string( $favicon_path ) ? strtolower( pathinfo( $favicon_path, PATHINFO_EXTENSION ) ) : '';
$favicon_type = array(
	'svg'  => 'image/svg+xml',
	'png'  => 'image/png',
	'jpg'  => 'image/jpeg',
	'jpeg' => 'image/jpeg',
	'webp' => 'image/webp',
	'ico'  => 'image/x-icon',
)[ $favicon_ext ] ?? '';

$mega          = MegaMenuResolver::resolve();
$bar_items     = isset( $mega['bar'] ) && is_array( $mega['bar'] ) ? $mega['bar'] : array();
$account_url   = jaam_page_url( 'account', '/my-account' );
$wishlist_url  = jaam_page_url( 'wishlist', '/wishlist' );
$cart_url      = jaam_page_url( 'cart', '/cart' );
$support_raw   = (string) jaam_option( 'contact', 'mobile', '' );
$support_label = MegaMenuResolver::phone_label( $support_raw );
$support_href  = MegaMenuResolver::tel_href( $support_raw );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="icon" href="<?php echo esc_url( $favicon_url ); ?>"<?php echo '' !== $favicon_type ? ' type="' . esc_attr( $favicon_type ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی از نگاشت پسوند. ?>>
	<?php wp_head(); ?>
</head>
<body id="top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main-content"><?php esc_html_e( 'پرش به محتوای صفحه', 'jaamstore' ); ?></a>
<div class="mega-shade" data-mega-shade aria-hidden="true" hidden></div>
<header class="site-header">
	<div class="wrap masthead">
		<button class="icon-button mobile-menu-button" type="button" data-jaam-open="jaam-drawer" aria-label="<?php esc_attr_e( 'باز کردن منو', 'jaamstore' ); ?>">
			<?php echo Icons::get( 'menu', 25 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</button>
		<?php get_template_part( 'template-parts/navigation/brand' ); ?>
		<?php get_template_part( 'template-parts/navigation/search-bar' ); ?>
		<div class="header-actions">
			<a class="account-link" href="<?php echo esc_url( $account_url ); ?>">
				<?php echo Icons::get( 'user-round', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php esc_html_e( 'حساب کاربری', 'jaamstore' ); ?>
			</a>
			<span class="action-divider"></span>
			<a class="icon-button counter-link" href="<?php echo esc_url( $wishlist_url ); ?>" aria-label="<?php esc_attr_e( 'علاقه‌مندی‌ها', 'jaamstore' ); ?>" title="<?php esc_attr_e( 'علاقه‌مندی‌ها', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'heart', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<i data-jaam-count="wishlist" hidden>۰</i>
			</a>
			<a class="icon-button counter-link" href="<?php echo esc_url( $cart_url ); ?>" aria-label="<?php esc_attr_e( 'سبد خرید', 'jaamstore' ); ?>" title="<?php esc_attr_e( 'سبد خرید', 'jaamstore' ); ?>">
				<?php echo Icons::get( 'shopping-cart', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<i data-jaam-count="cart" data-jaam-count-always>۰</i>
			</a>
		</div>
	</div>
	<nav class="desktop-nav" aria-label="<?php esc_attr_e( 'منوی اصلی', 'jaamstore' ); ?>" data-mega-nav>
		<div class="wrap nav-inner">
			<div class="nav-row">
				<button class="nav-choice category-trigger" type="button" data-mega-trigger="all" aria-expanded="false" aria-controls="mega-menu">
					<?php echo Icons::get( 'menu', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?>
					<?php echo Icons::get( 'chevron-down', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</button>
				<?php foreach ( $bar_items as $item ) : ?>
					<?php if ( ! is_array( $item ) ) { ?>
						<?php continue; ?>
					<?php } ?>
					<?php if ( 'group' === ( $item['type'] ?? '' ) ) : ?>
						<button class="nav-choice" type="button" data-mega-trigger="<?php echo esc_attr( (string) $item['group_id'] ); ?>" aria-expanded="false" aria-controls="mega-menu">
							<?php echo esc_html( (string) $item['label'] ); ?>
							<?php echo Icons::get( 'chevron-down', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
						</button>
					<?php else : ?>
						<?php $link_class = (string) ( $item['class'] ?? '' ); ?>
						<a class="<?php echo esc_attr( $link_class ); ?>" href="<?php echo esc_url( (string) ( $item['url'] ?? '#' ) ); ?>" data-mega-hover>
							<?php if ( 'compare-nav' === $link_class ) : ?>
								<?php echo Icons::get( 'arrow-right-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
								<?php echo esc_html( (string) $item['label'] ); ?>
								<i data-jaam-count="compare" hidden>۰</i>
							<?php else : ?>
								<?php echo esc_html( (string) $item['label'] ); ?>
							<?php endif; ?>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<?php if ( '' !== $support_href ) : ?>
				<a dir="rtl" class="support" href="tel:<?php echo esc_attr( $support_href ); ?>">
					<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
					<b dir="ltr"><?php echo esc_html( $support_label ); ?></b>
					<?php echo Icons::get( 'headset', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</a>
			<?php endif; ?>
			<?php get_template_part( 'template-parts/navigation/mega-menu', null, array( 'mega' => $mega ) ); ?>
		</div>
	</nav>
</header>
<?php get_template_part( 'template-parts/navigation/mobile-drawer', null, array( 'mega' => $mega ) ); ?>
<?php get_template_part( 'template-parts/navigation/mobile-bottom' ); ?>
