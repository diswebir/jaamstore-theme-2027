<?php
$image = JaamStore\Admin\ThemeOptions\StudioPresets::url( $args['image'] );
$link  = $args['url'] && $args['button'];
if ( ! $image && ! $args['title'] && ! $args['body'] && ! $link ) {
	return;
}
?>
<div class="jaam-placement jaam-placement-<?php echo esc_attr( $args['position'] ); ?>">
	<?php
	if ( $image ) :
		?>
		<img loading="lazy" src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $args['title'] ); ?>"><?php endif; ?>
	<?php
	if ( $args['title'] ) :
		?>
		<strong><?php echo esc_html( $args['title'] ); ?></strong><?php endif; ?>
	<?php
	if ( $args['body'] ) :
		?>
		<div><?php echo wp_kses_post( wpautop( $args['body'] ) ); ?></div><?php endif; ?>
	<?php
	if ( $link ) :
		?>
		<a class="button yellow" href="<?php echo esc_url( $args['url'] ); ?>"><?php echo esc_html( $args['button'] ); ?></a><?php endif; ?>
</div>
