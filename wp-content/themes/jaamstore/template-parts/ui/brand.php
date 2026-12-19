<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;
$brand = jaam_settings( 'brand' );
$label = \JaamStore\Meta::populated( $brand['name'] ) ?? get_bloginfo( 'name' );
if ( ! empty( $args['logo'] ) ) {
	$brand['logo'] = $args['logo'];
}
$logo = \JaamStore\Meta::populated( StudioPresets::url( $brand['logo'] ) ) ??
	\JaamStore\Meta::populated( StudioPresets::url( (string) get_theme_mod( 'custom_logo' ) ) ) ??
	(string) get_site_icon_url( 96 );
?>
<a class="brand" aria-label="<?php echo esc_attr( $label ); ?>" href="<?php echo esc_url( home_url( '/' ) ); ?>">
	<?php if ( $logo ) : ?>
		<img src="<?php echo esc_url( $logo ); ?>" width="52" height="47" alt="">
		<?php
	else :
		echo wp_kses( Icons::get( 'brand', 52 ), \JaamStore\UI\Icons::allowed() );
endif;
	?>
	<?php
	if ( $args['show_name'] ?? true ) :
		?>
		<strong><?php echo esc_html( $label ); ?></strong><?php endif; ?>
</a>
