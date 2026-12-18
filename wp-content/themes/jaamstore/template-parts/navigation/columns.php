<div class="menu-cols">
<?php foreach ( $args['columns'] as $column ) : ?>
<div class="menu-column">
	<?php
	if ( $column['title'] ) :
		?>
		<h3><?php echo esc_html( $column['title'] ); ?></h3>
		<?php
endif;
	foreach ( $column['links'] as $link ) :
		?>
<a href="<?php echo esc_url( $link['url'] ); ?>">
		<?php
		echo esc_html( $link['title'] ); if ( ! empty( $link['empty'] ) ) :
			?>
	<small><?php esc_html_e( 'بدون محصول', 'jaamstore' ); ?></small><?php endif; ?></a>
	<?php endforeach; ?></div>
<?php endforeach; ?></div>
