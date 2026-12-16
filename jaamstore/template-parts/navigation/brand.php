<?php
/**
 * برند فروشگاه (لوگو + نام) — مشترک هدر و فوتر.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$brand_name = (string) jaam_option( 'general', 'brand_name', get_bloginfo( 'name' ) );
$logo_url   = jaam_resolve_image( (string) jaam_option( 'general', 'logo_url', '' ) );
?>
<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $brand_name ); ?>">
	<?php if ( '' !== $logo_url ) : ?>
		<img src="<?php echo esc_url( $logo_url ); ?>" alt="" width="52" height="47">
	<?php else : ?>
		<?php echo Icons::brand_svg( 52 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
	<?php endif; ?>
	<strong><?php echo esc_html( $brand_name ); ?></strong>
</a>
