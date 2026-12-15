<?php
/**
 * هدر موقت قالب — پوسته کامل هدر/مگامنو/دراور در فاز ۴ ساخته می‌شود.
 * در فازهای ۱ تا ۳ فقط skip-link، برند و خروجی استاندارد wp_head وردپرس است
 * تا پنل ادمین و کاتالوگ روی سایت زنده بدون خطا بالا بیایند.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$brand_name = (string) jaam_option( 'general', 'brand_name', get_bloginfo( 'name' ) );
$logo_url = jaam_resolve_image( (string) jaam_option( 'general', 'logo_url', '' ) );
$favicon_url = jaam_resolve_image( (string) jaam_option( 'general', 'favicon_url', '' ) );
if ( '' === $favicon_url ) {
	$favicon_url = get_template_directory_uri() . '/assets/images/favicon.svg';
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="icon" href="<?php echo esc_url( $favicon_url ); ?>" type="image/svg+xml">
	<?php wp_head(); ?>
</head>
<body id="top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main-content"><?php esc_html_e( 'پرش به محتوای صفحه', 'jaamstore' ); ?></a>
<header class="site-header">
	<div class="wrap">
		<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $brand_name ); ?>">
			<?php if ( '' !== $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="" width="52" height="47">
			<?php else : ?>
				<?php echo Icons::brand_svg( 52 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php endif; ?>
			<strong><?php echo esc_html( $brand_name ); ?></strong>
		</a>
	</div>
</header>
