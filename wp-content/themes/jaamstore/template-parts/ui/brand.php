<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;
$brand = jaam_settings( 'brand' );
$label = \JaamStore\Meta::populated( $brand['name'] ) ?? get_bloginfo( 'name' );
if ( ! empty( $args['logo'] ) ) {
	$brand['logo'] = $args['logo'];
}
$logo          = \JaamStore\Meta::populated( StudioPresets::url( $brand['logo'] ) ) ??
	\JaamStore\Meta::populated( StudioPresets::url( (string) get_theme_mod( 'custom_logo' ) ) ) ??
	(string) get_site_icon_url( 96 );
$brand_desktop = (string) ( $args['brand_desktop'] ?? '' );
$brand_mobile  = (string) ( $args['brand_mobile'] ?? '' );
if ( '' === $brand_desktop && '' === $brand_mobile ) {
	$fallback      = ( $args['show_name'] ?? true ) ? 'both' : 'logo';
	$brand_desktop = $fallback;
	$brand_mobile  = $fallback;
}
$allowed_modes = array( 'both', 'logo', 'name' );
$brand_desktop = in_array( $brand_desktop, $allowed_modes, true ) ? $brand_desktop : 'both';
$brand_mobile  = in_array( $brand_mobile, $allowed_modes, true ) ? $brand_mobile : 'both';
$need_logo     = 'name' !== $brand_desktop || 'name' !== $brand_mobile;
$need_name     = 'logo' !== $brand_desktop || 'logo' !== $brand_mobile;
?>
<a class="brand" data-brand-desktop="<?php echo esc_attr( $brand_desktop ); ?>" data-brand-mobile="<?php echo esc_attr( $brand_mobile ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" href="<?php echo esc_url( home_url( '/' ) ); ?>">
	<?php if ( $need_logo ) : ?>
		<?php if ( $logo ) : ?>
			<img class="brand-logo" src="<?php echo esc_url( $logo ); ?>" width="52" height="47" alt="">
		<?php else : ?>
			<span class="brand-logo" aria-hidden="true"><?php echo wp_kses( Icons::get( 'brand', 52 ), \JaamStore\UI\Icons::allowed() ); ?></span>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( $need_name ) : ?>
		<strong class="brand-name"><?php echo esc_html( $label ); ?></strong>
	<?php endif; ?>
</a>
