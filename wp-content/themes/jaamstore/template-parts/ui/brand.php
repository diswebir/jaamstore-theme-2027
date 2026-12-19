<?php
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;
$brand = jaam_settings( 'brand' );
$logo  = \JaamStore\Meta::populated( StudioPresets::url( $brand['logo'] ) ) ??
	\JaamStore\Meta::populated( StudioPresets::url( (string) get_theme_mod( 'custom_logo' ) ) ) ??
	(string) get_site_icon_url( 96 );
?>
<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
	<?php if ( $logo ) : ?>
		<img src="<?php echo esc_url( $logo ); ?>" width="52" height="47" alt="">
		<?php
	else :
		echo wp_kses( Icons::get( 'brand', 52 ), \JaamStore\UI\Icons::allowed() );
endif;
	?>
	<strong><?php echo esc_html( \JaamStore\Meta::populated( $brand['name'] ) ?? get_bloginfo( 'name' ) ); ?></strong>
</a>
